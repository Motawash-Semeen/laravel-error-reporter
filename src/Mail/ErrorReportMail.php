<?php

namespace Msemeen\ErrorReporter\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Msemeen\ErrorReporter\Support\ErrorMessage;

class ErrorReportMail extends Mailable
{
    use Queueable;

    /** @var ErrorMessage */
    public $error;

    /** @var string|null */
    protected $reportSubject;

    public function __construct(ErrorMessage $error, ?string $subject = null)
    {
        $this->error = $error;
        $this->reportSubject = $subject;
    }

    /**
     * Uses build() rather than envelope()/content() so it works on every
     * Laravel version from 8 to 13.
     *
     * @return $this
     */
    public function build()
    {
        $subject = $this->reportSubject ?: ($this->error->getTitle() ?: 'Error Report');

        return $this->subject($subject)
            ->view('error-reporter::error-template')
            ->text('error-reporter::error-template-text')
            ->with(['error' => $this->error]);
    }
}
