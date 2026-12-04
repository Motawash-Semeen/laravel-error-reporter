<?php

namespace Msemeen\ErrorReporter\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Msemeen\ErrorReporter\ErrorReporter;
use Msemeen\ErrorReporter\Support\ErrorMessage;

/**
 * Delivers an error report from a queue worker.
 */
class SendErrorReport implements ShouldQueue
{
    use Queueable;

    /**
     * Only try once: a retry could post the same report twice.
     *
     * @var int
     */
    public $tries = 1;

    /** @var ErrorMessage */
    public $report;

    /** @var string[] */
    public $channels;

    /**
     * @param  string[]  $channels
     */
    public function __construct(ErrorMessage $report, array $channels)
    {
        $this->report = $report;
        $this->channels = $channels;
    }

    public function handle(ErrorReporter $reporter): void
    {
        $reporter->deliver($this->report, $this->channels);
    }
}
