<?php

namespace Msemeen\ErrorReporter\Exceptions;

use RuntimeException;

class ChannelConfigurationException extends RuntimeException
{
    public static function missing(string $channel, string $key): self
    {
        return new static("Error reporter channel [{$channel}] is missing the [{$key}] setting.");
    }
}
