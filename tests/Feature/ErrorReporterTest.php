<?php

namespace Msemeen\ErrorReporter\Tests\Feature;

use Exception;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use Msemeen\ErrorReporter\Channels\DiscordChannel;
use Msemeen\ErrorReporter\Channels\SlackChannel;
use Msemeen\ErrorReporter\ErrorReporter;
use Msemeen\ErrorReporter\Exceptions\InvalidChannelException;
use Msemeen\ErrorReporter\Facades\ErrorReporter as ErrorReporterFacade;
use Msemeen\ErrorReporter\Jobs\SendErrorReport;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Tests\TestCase;
use RuntimeException;

class ErrorReporterTest extends TestCase
{
    public function test_it_is_registered_as_a_singleton_with_a_facade()
    {
        $this->assertInstanceOf(ErrorReporter::class, $this->app->make('error-reporter'));
        $this->assertSame($this->app->make('error-reporter'), $this->app->make(ErrorReporter::class));
        $this->assertSame($this->reporter(), ErrorReporterFacade::getFacadeRoot());
    }

    public function test_default_config_is_merged()
    {
        $this->assertTrue($this->app['config']->get('error-reporter.enabled'));
        $this->assertSame('Error Reporter', $this->app['config']->get('error-reporter.channels.discord.username'));
        $this->assertIsArray($this->app['config']->get('error-reporter.ignore'));
    }

    public function test_only_enabled_channels_are_returned()
    {
        $this->useChannels(['discord', 'slack']);

        $channels = $this->reporter()->getChannels();

        $this->assertSame(['discord', 'slack'], array_keys($channels));
        $this->assertInstanceOf(DiscordChannel::class, $channels['discord']);
        $this->assertInstanceOf(SlackChannel::class, $channels['slack']);
    }

    public function test_channel_returns_null_for_disabled_or_unknown_channels()
    {
        $this->useChannels(['discord']);

        $this->assertNotNull($this->reporter()->channel('discord'));
        $this->assertNull($this->reporter()->channel('slack'));
        $this->assertNull($this->reporter()->channel('does-not-exist'));
    }

    public function test_an_unknown_driver_throws_when_resolved_directly()
    {
        $this->app['config']->set('error-reporter.channels.weird', ['driver' => 'nope', 'enabled' => true]);

        $this->expectException(InvalidChannelException::class);

        $this->reporter()->channel('weird');
    }

    public function test_an_unknown_driver_does_not_stop_other_channels()
    {
        $this->useChannels(['memory']);
        $this->app['config']->set('error-reporter.channels.weird', ['driver' => 'nope', 'enabled' => true]);

        $this->assertTrue($this->reporter()->report(new RuntimeException('boom')));
        $this->assertCount(1, $this->memory()->messages);
        $this->assertSame(['memory'], array_keys($this->reporter()->getChannels()));
    }

    public function test_report_sends_to_every_enabled_channel()
    {
        Http::fake();
        $this->useChannels(['discord', 'slack']);

        $this->assertTrue(ErrorReporterFacade::report(new RuntimeException('Something broke')));

        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            return strpos($request->url(), 'discord.test') !== false;
        });
        Http::assertSent(function ($request) {
            return strpos($request->url(), 'hooks.slack.test') !== false;
        });
    }

    public function test_report_never_throws_when_channels_fail()
    {
        Http::fake(['*' => Http::response('down', 500)]);
        $this->useChannels(['discord', 'broken']);

        $this->assertFalse($this->reporter()->report(new RuntimeException('boom')));
    }

    public function test_one_failing_channel_does_not_stop_the_others()
    {
        $this->useChannels(['broken', 'memory']);

        $this->assertTrue($this->reporter()->report(new RuntimeException('boom')));
        $this->assertCount(1, $this->memory()->messages);

        $results = $this->reporter()->deliver(ErrorMessage::fromMessage('hi'));
        $this->assertTrue($results['memory']);
        $this->assertStringContainsString('Channel is down', $results['broken']);
    }

    public function test_nothing_is_sent_when_disabled()
    {
        $this->useChannels(['memory']);

        $this->app['config']->set('error-reporter.enabled', false);
        $this->assertFalse($this->reporter()->report(new RuntimeException('a')));
        $this->assertFalse($this->reporter()->send('b'));

        $this->app['config']->set('error-reporter.enabled', true);
        $this->reporter()->disable();
        $this->assertFalse($this->reporter()->report(new RuntimeException('c')));

        $this->reporter()->enable();
        $this->assertTrue($this->reporter()->report(new RuntimeException('d')));
        $this->assertCount(1, $this->memory()->messages);
    }

    public function test_environment_filter()
    {
        $this->useChannels(['memory']);

        $this->app['config']->set('error-reporter.environments', ['production']);
        $this->assertFalse($this->reporter()->report(new RuntimeException('a')));

        $this->app['config']->set('error-reporter.environments', 'production, testing');
        $this->assertTrue($this->reporter()->report(new RuntimeException('b')));
    }

    public function test_ignored_exceptions_are_skipped()
    {
        $this->useChannels(['memory']);
        $this->app['config']->set('error-reporter.ignore', [LogicException::class]);
        $this->reporter()->ignore(RuntimeException::class);

        // InvalidArgumentException extends LogicException
        $this->assertFalse($this->reporter()->report(new InvalidArgumentException('x')));
        $this->assertFalse($this->reporter()->report(new RuntimeException('y')));
        $this->assertTrue($this->reporter()->report(new Exception('z')));
        $this->assertCount(1, $this->memory()->messages);
    }

    public function test_filter_callbacks_can_skip_exceptions()
    {
        $this->useChannels(['memory']);
        $this->reporter()->filter(function ($e) {
            return $e->getMessage() !== 'skip me';
        });

        $this->assertFalse($this->reporter()->report(new RuntimeException('skip me')));
        $this->assertTrue($this->reporter()->report(new RuntimeException('keep me')));
    }

    public function test_the_same_exception_object_is_only_reported_once()
    {
        $this->useChannels(['memory']);
        $exception = new RuntimeException('once');

        $this->assertTrue($this->reporter()->report($exception));
        $this->assertFalse($this->reporter()->report($exception));
        $this->assertCount(1, $this->memory()->messages);
    }

    public function test_throttling_groups_repeats_and_counts_them()
    {
        $this->useChannels(['memory']);
        $this->app['config']->set('error-reporter.throttle.enabled', true);
        $this->app['config']->set('error-reporter.throttle.seconds', 60);

        $exceptions = [];
        for ($i = 0; $i < 4; $i++) {
            $exceptions[] = new RuntimeException("Repeat {$i}"); // same file and line
        }

        $this->assertTrue($this->reporter()->report($exceptions[0]));
        $this->assertFalse($this->reporter()->report($exceptions[1]));
        $this->assertFalse($this->reporter()->report($exceptions[2]));

        // Simulate the window expiring.
        Cache::forget('error-reporter:throttle:'.$this->memory()->messages[0]->getSignature());

        $this->assertTrue($this->reporter()->report($exceptions[3]));
        $this->assertCount(2, $this->memory()->messages);
        $this->assertSame('2 more times since the last report', $this->memory()->messages[1]->getMeta()['repeated']);
    }

    public function test_a_broken_cache_never_hides_errors()
    {
        $this->useChannels(['memory']);
        $this->app['config']->set('error-reporter.throttle.enabled', true);
        $this->app['config']->set('error-reporter.throttle.store', 'store-that-does-not-exist');

        $this->assertTrue($this->reporter()->report(new RuntimeException('still sent')));
    }

    public function test_context_can_be_added_per_report_and_globally()
    {
        $this->useChannels(['memory']);

        $this->reporter()->context(['tenant' => 'acme']);
        $this->reporter()->context(function (ErrorMessage $message) {
            return ['release' => 'v2'];
        });

        $this->reporter()->report(new RuntimeException('a'), ['order_id' => 42]);
        $this->reporter()->report(new RuntimeException('b'), function (ErrorMessage $message) {
            return $message->setTitle('Custom title')->setLevel('critical')->addContext('user', 7);
        });

        list($first, $second) = $this->memory()->messages;

        $this->assertSame(['tenant' => 'acme', 'release' => 'v2', 'order_id' => 42], $first->getContext());
        $this->assertSame('Custom title', $second->getTitle());
        $this->assertSame('critical', $second->getLevel());
        $this->assertSame(7, $second->getContext()['user']);
    }

    public function test_reports_include_environment_details_and_relative_paths()
    {
        $this->useChannels(['memory']);
        $this->reporter()->report(new RuntimeException('boom'));

        $message = $this->memory()->messages[0];
        $meta = $message->getMeta();

        $this->assertSame('testing', $meta['environment']);
        $this->assertSame('Testing App', $meta['application']);
        $this->assertArrayHasKey('hostname', $meta);
        $this->assertArrayHasKey('command', $meta);
        $this->assertSame(RuntimeException::class, $message->getExceptionClass());

        $this->app['config']->set('error-reporter.relative_paths', false);
        $this->reporter()->report(new RuntimeException('absolute'));
        $this->assertSame(__FILE__, $this->memory()->messages[1]->getFile());
    }

    public function test_send_delivers_a_custom_message()
    {
        $this->useChannels(['memory']);

        $this->assertTrue(ErrorReporterFacade::send('Payment service is down!', 'Critical Service Alert', ['gateway' => 'stripe']));

        $message = $this->memory()->messages[0];
        $this->assertFalse($message->hasException());
        $this->assertSame('Critical Service Alert', $message->getTitle());
        $this->assertSame('Payment service is down!', $message->getMessage());
        $this->assertSame('stripe', $message->getContext()['gateway']);
    }

    public function test_nothing_is_sent_without_enabled_channels()
    {
        $this->useChannels([]);

        $this->assertFalse($this->reporter()->report(new RuntimeException('nobody listens')));
    }

    public function test_custom_drivers_receive_their_config()
    {
        $this->app['config']->set('error-reporter.channels.second-memory', [
            'driver' => 'collect',
            'enabled' => true,
            'room' => 'ops',
        ]);

        $channel = $this->reporter()->channel('second-memory');

        $this->assertSame('ops', $channel->config['room']);
        $this->assertSame(10, $channel->config['timeout']); // global http defaults are merged in
    }

    public function test_custom_driver_must_return_a_channel()
    {
        $this->reporter()->extend('bad', function () {
            return new \stdClass();
        });
        $this->app['config']->set('error-reporter.channels.bad', ['driver' => 'bad', 'enabled' => true]);

        $this->expectException(InvalidChannelException::class);

        $this->reporter()->channel('bad');
    }

    public function test_reports_can_be_queued()
    {
        Bus::fake();
        $this->useChannels(['memory']);
        $this->app['config']->set('error-reporter.queue.enabled', true);
        $this->app['config']->set('error-reporter.queue.name', 'alerts');

        $this->assertTrue($this->reporter()->report(new RuntimeException('queued')));
        $this->assertCount(0, $this->memory()->messages);

        Bus::assertDispatched(SendErrorReport::class, function ($job) {
            return $job->channels === ['memory']
                && $job->queue === 'alerts'
                && $job->report->getException() === null
                && $job->report->getExceptionClass() === RuntimeException::class;
        });
    }

    public function test_the_queued_job_survives_serialization_and_delivers()
    {
        $this->useChannels(['memory']);

        $job = new SendErrorReport(
            $this->reporter()->prepare(ErrorMessage::fromException(new RuntimeException('serialize me')))->withoutException(),
            ['memory']
        );

        /** @var SendErrorReport $restored */
        $restored = unserialize(serialize($job));
        $restored->handle($this->reporter());

        $message = $this->memory()->messages[0];
        $this->assertSame('serialize me', $message->getMessage());
        $this->assertTrue($message->hasException());
        $this->assertNotEmpty($message->getTrace());
    }

    public function test_exceptions_reported_by_laravel_are_sent_automatically()
    {
        $this->useChannels(['memory']);

        $this->app->make(ExceptionHandler::class)->report(new RuntimeException('auto reported'));

        $this->assertCount(1, $this->memory()->messages);
        $this->assertSame('auto reported', $this->memory()->messages[0]->getMessage());
    }

    public function test_manual_and_automatic_reporting_do_not_duplicate()
    {
        $this->useChannels(['memory']);
        $exception = new RuntimeException('report me once');

        ErrorReporterFacade::report($exception);
        $this->app->make(ExceptionHandler::class)->report($exception);

        $this->assertCount(1, $this->memory()->messages);
    }
}
