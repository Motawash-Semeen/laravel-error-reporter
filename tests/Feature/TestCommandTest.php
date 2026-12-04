<?php

namespace Msemeen\ErrorReporter\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Msemeen\ErrorReporter\Tests\TestCase;

class TestCommandTest extends TestCase
{
    public function test_it_sends_a_test_report_to_enabled_channels()
    {
        Http::fake();
        $this->useChannels(['discord', 'memory']);

        $this->artisan('error-reporter:test')->assertExitCode(0);

        Http::assertSentCount(1);
        $message = $this->memory()->messages[0];
        $this->assertSame('Error Reporter Test', $message->getTitle());
        $this->assertSame('info', $message->getLevel());
    }

    public function test_it_can_target_a_single_channel_even_if_disabled()
    {
        $this->useChannels([]);

        $this->artisan('error-reporter:test', ['--channel' => ['memory'], '--message' => 'Hello'])->assertExitCode(0);

        $this->assertSame('Hello', $this->memory()->messages[0]->getMessage());
    }

    public function test_it_fails_when_no_channel_is_enabled()
    {
        $this->useChannels([]);

        $this->artisan('error-reporter:test')->assertExitCode(1);
    }

    public function test_it_fails_when_a_channel_fails()
    {
        $this->useChannels(['broken']);

        $this->artisan('error-reporter:test')->assertExitCode(1);
    }

    public function test_it_fails_for_unknown_channels()
    {
        $this->artisan('error-reporter:test', ['--channel' => ['nope']])->assertExitCode(1);
    }
}
