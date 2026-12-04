<?php

namespace Msemeen\ErrorReporter\Exceptions;

use InvalidArgumentException;

class InvalidChannelException extends InvalidArgumentException
{
    public static function unknownDriver(string $channel, string $driver): self
    {
        return new static("Error reporter channel [{$channel}] uses unknown driver [{$driver}].");
    }

    public static function invalidInstance(string $channel): self
    {
        return new static("The creator for error reporter channel [{$channel}] must return a ChannelInterface instance.");
    }
}
