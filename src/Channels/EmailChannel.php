<?php

namespace Msemeen\ErrorReporter\Channels;

use Illuminate\Support\Facades\Mail;
use Msemeen\ErrorReporter\Exceptions\ChannelConfigurationException;
use Msemeen\ErrorReporter\Mail\ErrorReportMail;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Support\Text;

/**
 * Emails the report using your application's mail settings.
 *
 * Config: to (comma separated or array), from, from_name, subject, mailer.
 */
class EmailChannel extends AbstractChannel
{
    public function send(ErrorMessage $errorMessage): void
    {
        $recipients = $this->recipients();
        $mail = new ErrorReportMail($errorMessage, $this->subjectFor($errorMessage));

        if ($from = $this->option('from')) {
            $mail->from((string) $from, $this->option('from_name'));
        }

        $mailerName = $this->option('mailer');
        $mailer = $mailerName ? Mail::mailer((string) $mailerName) : Mail::getFacadeRoot();

        $mailer->to($recipients)->send($mail);
    }

    /**
     * @return string[]
     */
    protected function recipients(): array
    {
        $to = $this->requireOption('to');

        if (is_string($to)) {
            $to = explode(',', $to);
        }

        $recipients = array_values(array_filter(array_map('trim', (array) $to), 'strlen'));

        if (empty($recipients)) {
            throw ChannelConfigurationException::missing($this->name, 'to');
        }

        return $recipients;
    }

    protected function subjectFor(ErrorMessage $errorMessage): string
    {
        $title = $this->titleFor($errorMessage);
        $prefix = $this->option('subject');

        if ($prefix === null) {
            $meta = $errorMessage->getMeta();
            $parts = array_filter([
                isset($meta['application']) ? $meta['application'] : null,
                isset($meta['environment']) ? $meta['environment'] : null,
            ]);
            $prefix = empty($parts) ? null : '['.implode(' ', $parts).']';

            return Text::limit(trim($prefix.' '.$title), 150);
        }

        return Text::limit($prefix.': '.$title, 150);
    }
}
