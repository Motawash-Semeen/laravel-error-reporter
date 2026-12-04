<?php

namespace Msemeen\ErrorReporter\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Msemeen\ErrorReporter\Channels\DiscordChannel;
use Msemeen\ErrorReporter\Channels\SlackChannel;
use Msemeen\ErrorReporter\Channels\TelegramChannel;
use Msemeen\ErrorReporter\Channels\WebhookChannel;
use Msemeen\ErrorReporter\Exceptions\ChannelConfigurationException;
use Msemeen\ErrorReporter\Mail\ErrorReportMail;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Tests\TestCase;
use RuntimeException;

class ChannelsTest extends TestCase
{
    protected function exceptionMessage(string $text = 'Database <down> & out'): ErrorMessage
    {
        $previous = new \LogicException('root cause');

        return $this->reporter()->prepare(
            ErrorMessage::fromException(new RuntimeException($text, 0, $previous)),
            ['order_id' => 99]
        );
    }

    public function test_discord_sends_an_embed_with_the_trace_attached()
    {
        Http::fake();

        $this->reporter()->resolveChannel('discord')->send($this->exceptionMessage());

        Http::assertSent(function ($request) {
            $payload = $this->payloadOf($request);
            $embed = $payload['embeds'][0];

            return $request->url() === 'https://discord.test/api/webhooks/1/token'
                && $request->isMultipart()
                && strpos($request->body(), 'stacktrace.txt') !== false
                && $payload['username'] === 'Error Reporter'
                && $embed['title'] === RuntimeException::class
                && strpos($embed['description'], 'Database <down> & out') !== false
                && strpos($embed['description'], 'root cause') !== false
                && $embed['color'] === hexdec('dc2626');
        });
    }

    public function test_discord_sends_json_for_plain_messages_and_supports_threads_and_mentions()
    {
        Http::fake();

        $channel = new DiscordChannel([
            'webhook' => 'https://discord.test/hook', // old config key still works
            'thread_id' => '555',
            'mention' => '@here',
        ]);
        $channel->send(ErrorMessage::fromMessage('Queue is backed up', 'Heads up')->setLevel('warning'));

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->url() === 'https://discord.test/hook?thread_id=555'
                && ! $request->isMultipart()
                && $payload['content'] === '@here'
                && $payload['embeds'][0]['title'] === 'Heads up'
                && $payload['embeds'][0]['color'] === hexdec('f59e0b');
        });
    }

    public function test_discord_respects_its_length_limits()
    {
        $payload = (new DiscordChannel(['webhook_url' => 'x']))->buildPayload(
            ErrorMessage::fromMessage(str_repeat('é', 10000), str_repeat('T', 1000))
        );

        $this->assertLessThanOrEqual(256, mb_strlen($payload['embeds'][0]['title']));
        $this->assertLessThanOrEqual(1800, mb_strlen($payload['embeds'][0]['description']));
        $this->assertSame(1, preg_match('//u', $payload['embeds'][0]['description'])); // still valid UTF-8
    }

    public function test_slack_sends_block_kit_with_escaped_text()
    {
        Http::fake();
        $this->app['config']->set('error-reporter.channels.slack.channel', '#errors');

        $this->reporter()->resolveChannel('slack')->send($this->exceptionMessage());

        Http::assertSent(function ($request) {
            $payload = $request->data();
            $blocks = $payload['attachments'][0]['blocks'];
            $encoded = json_encode($blocks);

            return $request->url() === 'https://hooks.slack.test/services/T/B/X'
                && $payload['channel'] === '#errors'
                && $payload['icon_emoji'] === ':warning:'
                && $blocks[0]['type'] === 'header'
                && strpos($payload['text'], 'Database &lt;down&gt; &amp; out') !== false
                && strpos($encoded, 'Order Id') !== false
                && strpos($encoded, '```') !== false;
        });
    }

    public function test_telegram_sends_html_to_the_bot_api()
    {
        Http::fake();

        $this->reporter()->resolveChannel('telegram')->send($this->exceptionMessage());

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->url() === 'https://api.telegram.org/bot123:ABC/sendMessage'
                && $payload['chat_id'] === '-1001'
                && $payload['parse_mode'] === 'HTML'
                && strpos($payload['text'], 'Database &lt;down&gt; &amp; out') !== false
                && strpos($payload['text'], '<pre>') !== false
                && mb_strlen($payload['text']) <= 4096;
        });
    }

    public function test_telegram_keeps_long_messages_within_limits()
    {
        $channel = new TelegramChannel(['bot_token' => 't', 'chat_id' => 1]);

        $short = $channel->buildPayload(ErrorMessage::fromMessage(str_repeat('<b>', 5000)));
        $this->assertLessThanOrEqual(4096, mb_strlen($short['text']));

        // "&" grows five times when escaped; the text must still fit without broken entities.
        $long = $channel->buildPayload(
            $this->reporter()->prepare(ErrorMessage::fromException(new RuntimeException(str_repeat('&', 5000))))
        );
        $this->assertLessThanOrEqual(4096, mb_strlen($long['text']));
        $this->assertSame(0, preg_match('/&(?!amp;|lt;|gt;|quot;|#039;)/', $long['text']));
        $this->assertSame(substr_count($long['text'], '<pre>'), substr_count($long['text'], '</pre>'));
    }

    public function test_webhook_posts_signed_json()
    {
        Http::fake();
        $this->app['config']->set('error-reporter.channels.webhook.secret', 's3cret');
        $this->app['config']->set('error-reporter.channels.webhook.headers', ['X-Team' => 'core']);

        $this->reporter()->resolveChannel('webhook')->send($this->exceptionMessage());

        Http::assertSent(function ($request) {
            // Decode the raw body: on Laravel 8, data() runs raw string bodies through parse_str().
            $data = json_decode($request->body(), true);
            $contentType = $request->header('Content-Type');

            return is_array($data)
                && isset($contentType[0]) && strpos($contentType[0], 'application/json') === 0
                && $request->url() === 'https://hooks.example.test/errors'
                && $request->hasHeader('X-Team', 'core')
                && $request->hasHeader(WebhookChannel::SIGNATURE_HEADER, hash_hmac('sha256', $request->body(), 's3cret'))
                && $data['exception']['class'] === RuntimeException::class
                && $data['context']['order_id'] === 99
                && $data['meta']['environment'] === 'testing';
        });
    }

    public function test_webhook_sends_empty_context_and_meta_as_objects()
    {
        Http::fake();

        $this->reporter()->resolveChannel('webhook')->send(ErrorMessage::fromMessage('plain'));

        Http::assertSent(function ($request) {
            return strpos($request->body(), '"context":{}') !== false
                && strpos($request->body(), '"meta":{}') !== false;
        });
    }

    public function test_telegram_api_url_can_be_changed()
    {
        Http::fake();
        $this->app['config']->set('error-reporter.channels.telegram.api_url', 'https://bot-api.internal/');

        $this->reporter()->resolveChannel('telegram')->send(ErrorMessage::fromMessage('x'));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://bot-api.internal/bot123:ABC/sendMessage';
        });
    }

    public function test_http_failures_are_thrown_to_the_reporter()
    {
        Http::fake(['*' => Http::response('rate limited', 429)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);

        $this->reporter()->resolveChannel('slack')->send(ErrorMessage::fromMessage('x'));
    }

    public function test_missing_settings_raise_a_clear_error()
    {
        $this->expectException(ChannelConfigurationException::class);
        $this->expectExceptionMessage('webhook_url');

        (new SlackChannel([], 'slack'))->send(ErrorMessage::fromMessage('x'));
    }

    public function test_email_is_sent_to_every_recipient()
    {
        Mail::fake();
        $this->app['config']->set('error-reporter.channels.email.from', 'alerts@example.com');

        $this->reporter()->resolveChannel('email')->send($this->exceptionMessage());

        Mail::assertSent(ErrorReportMail::class, function (ErrorReportMail $mail) {
            $mail->build();

            return $mail->hasTo('dev@example.com')
                && $mail->hasTo('ops@example.com')
                && $mail->hasFrom('alerts@example.com')
                && $mail->subject === '[Testing App testing] '.RuntimeException::class;
        });
    }

    public function test_email_templates_render()
    {
        $mail = new ErrorReportMail($this->exceptionMessage(), 'Subject');

        $html = $mail->render();

        $this->assertStringContainsString('Database &lt;down&gt; &amp; out', $html);
        $this->assertStringContainsString('Order Id', $html);
        $this->assertStringContainsString('root cause', $html);

        $text = view('error-reporter::error-template-text', ['error' => $this->exceptionMessage()])->render();
        $this->assertStringContainsString('Database <down> & out', $text);
    }

    public function test_ssl_verification_is_on_by_default_and_configurable()
    {
        $channel = new class(['webhook_url' => 'x']) extends SlackChannel {
            public function options()
            {
                return ChannelsTest::optionsOf($this->http());
            }
        };

        $this->assertTrue($channel->options()['verify']);

        $insecure = new class(['webhook_url' => 'x', 'verify_ssl' => 'false', 'proxy' => 'http://proxy:8080']) extends SlackChannel {
            public function options()
            {
                return ChannelsTest::optionsOf($this->http());
            }
        };

        $this->assertFalse($insecure->options()['verify']);
        $this->assertSame('http://proxy:8080', $insecure->options()['proxy']);
    }

    /**
     * PendingRequest::getOptions() is missing in some older Laravel versions.
     */
    public static function optionsOf($pending): array
    {
        if (method_exists($pending, 'getOptions')) {
            return $pending->getOptions();
        }

        $property = new \ReflectionProperty($pending, 'options');
        $property->setAccessible(true);

        return $property->getValue($pending);
    }
}
