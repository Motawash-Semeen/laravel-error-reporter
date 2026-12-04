<?php

namespace Msemeen\ErrorReporter\Tests;

use Illuminate\Http\Client\Request;
use Msemeen\ErrorReporter\ErrorReporter;
use Msemeen\ErrorReporter\ErrorReporterServiceProvider;
use Msemeen\ErrorReporter\Facades\ErrorReporter as ErrorReporterFacade;
use Msemeen\ErrorReporter\Tests\Fixtures\CollectingChannel;
use Msemeen\ErrorReporter\Tests\Fixtures\FailingChannel;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [ErrorReporterServiceProvider::class];
    }

    protected function getPackageAliases($app)
    {
        return ['ErrorReporter' => ErrorReporterFacade::class];
    }

    protected function defineEnvironment($app)
    {
        $config = $app['config'];

        $config->set('app.name', 'Testing App');
        $config->set('cache.default', 'array');
        $config->set('mail.default', 'array');
        $config->set('queue.default', 'sync');

        $config->set('error-reporter.throttle.enabled', false);
        $config->set('error-reporter.channels.discord.webhook_url', 'https://discord.test/api/webhooks/1/token');
        $config->set('error-reporter.channels.slack.webhook_url', 'https://hooks.slack.test/services/T/B/X');
        $config->set('error-reporter.channels.email.to', 'dev@example.com, ops@example.com');
        $config->set('error-reporter.channels.telegram.bot_token', '123:ABC');
        $config->set('error-reporter.channels.telegram.chat_id', '-1001');
        $config->set('error-reporter.channels.webhook.url', 'https://hooks.example.test/errors');

        // In-memory channels used by most tests.
        $config->set('error-reporter.channels.memory', ['driver' => 'collect', 'enabled' => false]);
        $config->set('error-reporter.channels.broken', ['driver' => 'failing', 'enabled' => false]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->reporter()
            ->extend('collect', function (array $config) {
                return new CollectingChannel($config);
            })
            ->extend('failing', function () {
                return new FailingChannel();
            });
    }

    protected function reporter(): ErrorReporter
    {
        return $this->app->make(ErrorReporter::class);
    }

    /**
     * Enable exactly these channels.
     *
     * @param  string[]  $names
     */
    protected function useChannels(array $names): void
    {
        foreach (array_keys($this->app['config']->get('error-reporter.channels')) as $channel) {
            $this->app['config']->set("error-reporter.channels.{$channel}.enabled", in_array($channel, $names, true));
        }

        $this->reporter()->forgetChannels();
    }

    protected function memory(): CollectingChannel
    {
        return $this->reporter()->resolveChannel('memory');
    }

    /**
     * The payload of an HTTP client request, for JSON and multipart bodies,
     * across all supported Laravel versions.
     */
    protected function payloadOf(Request $request): array
    {
        $data = [];

        try {
            $data = (array) $request->data();
        } catch (\Throwable $e) {
            // fall back to parsing the body below
        }

        if (isset($data[0]) && is_array($data[0]) && isset($data[0]['name'])) {
            $flat = [];
            foreach ($data as $part) {
                $flat[$part['name']] = is_string($part['contents']) ? $part['contents'] : '';
            }
            $data = $flat;
        }

        if (! isset($data['payload_json']) && $request->isMultipart()
            && preg_match('/name="payload_json"\r\n(?:[^\r\n]+\r\n)*\r\n(.*?)\r\n--/s', $request->body(), $m)) {
            $data['payload_json'] = $m[1];
        }

        if (isset($data['payload_json'])) {
            return (array) json_decode($data['payload_json'], true);
        }

        return $data;
    }
}
