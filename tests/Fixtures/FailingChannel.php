<?php

namespace Msemeen\ErrorReporter\Tests\Fixtures;

use Msemeen\ErrorReporter\Contracts\ChannelInterface;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use RuntimeException;

class FailingChannel implements ChannelInterface
{
    public function send(ErrorMessage $errorMessage): void
    {
        throw new RuntimeException('Channel is down');
    }
}
