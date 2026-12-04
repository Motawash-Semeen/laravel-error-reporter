<?php

namespace Msemeen\ErrorReporter\Tests\Fixtures;

use Msemeen\ErrorReporter\Contracts\ChannelInterface;
use Msemeen\ErrorReporter\Support\ErrorMessage;

class CollectingChannel implements ChannelInterface
{
    /** @var ErrorMessage[] */
    public $messages = [];

    /** @var array */
    public $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function send(ErrorMessage $errorMessage): void
    {
        $this->messages[] = $errorMessage;
    }
}
