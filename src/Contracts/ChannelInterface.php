<?php

namespace Msemeen\ErrorReporter\Contracts;

use Msemeen\ErrorReporter\Support\ErrorMessage;

interface ChannelInterface
{
    /**
     * Deliver the message. Throw an exception when delivery fails; the
     * reporter catches it, logs it and carries on with the other channels.
     */
    public function send(ErrorMessage $errorMessage): void;
}
