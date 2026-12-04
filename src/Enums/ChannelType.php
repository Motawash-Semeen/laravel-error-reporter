<?php

namespace Msemeen\ErrorReporter\Enums;

/**
 * Names of the built-in channel drivers.
 *
 * This is a class of constants instead of a native enum so the package also
 * runs on PHP 7.3 - 8.0 (Laravel 8).
 */
final class ChannelType
{
    public const DISCORD = 'discord';
    public const EMAIL = 'email';
    public const SLACK = 'slack';
    public const TELEGRAM = 'telegram';
    public const WEBHOOK = 'webhook';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::DISCORD, self::EMAIL, self::SLACK, self::TELEGRAM, self::WEBHOOK];
    }

    public static function isBuiltIn(string $driver): bool
    {
        return in_array($driver, self::all(), true);
    }
}
