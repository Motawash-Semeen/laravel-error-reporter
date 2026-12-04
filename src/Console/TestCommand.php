<?php

namespace Msemeen\ErrorReporter\Console;

use Illuminate\Console\Command;
use Msemeen\ErrorReporter\ErrorReporter;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use RuntimeException;

class TestCommand extends Command
{
    /** @var string */
    protected $signature = 'error-reporter:test
                            {--channel=* : Only send to these channels (may be repeated)}
                            {--message= : Custom text for the test exception}';

    /** @var string */
    protected $description = 'Send a test error report to check your channel settings';

    public function handle(ErrorReporter $reporter): int
    {
        $channels = array_values(array_filter((array) $this->option('channel')));
        $names = empty($channels) ? $reporter->enabledChannelNames() : $channels;

        if (empty($names)) {
            $this->error('No channels are enabled. Set ERROR_REPORTER_<CHANNEL>_ENABLED=true in your .env file.');

            return 1;
        }

        $text = (string) ($this->option('message') ?: 'This is a test report from Laravel Error Reporter. If you can read this, it works!');

        $message = ErrorMessage::fromException(new RuntimeException($text), 'Error Reporter Test')
            ->setLevel('info')
            ->addContext('test', true);

        $this->line('Sending a test report to: '.implode(', ', $names));

        $results = $reporter->deliver($reporter->prepare($message), $names);
        $failed = 0;

        foreach ($names as $name) {
            if (! array_key_exists($name, $results)) {
                $this->error("  [{$name}] is not configured in config/error-reporter.php");
                $failed++;
            } elseif ($results[$name] === true) {
                $this->info("  [{$name}] sent");
            } else {
                $this->error("  [{$name}] failed: {$results[$name]}");
                $failed++;
            }
        }

        return $failed === 0 ? 0 : 1;
    }
}
