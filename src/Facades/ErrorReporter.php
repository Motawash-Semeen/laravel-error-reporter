<?php

namespace Msemeen\ErrorReporter\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool report(\Throwable $exception, array|callable $context = [])
 * @method static bool send(string $message, string|null $title = null, array|callable $context = [])
 * @method static bool dispatch(\Msemeen\ErrorReporter\Support\ErrorMessage $message, string|string[]|null $channels = null)
 * @method static array deliver(\Msemeen\ErrorReporter\Support\ErrorMessage $message, string|string[]|null $channels = null)
 * @method static bool shouldReport(\Throwable $exception)
 * @method static \Msemeen\ErrorReporter\ErrorReporter ignore(string|string[] $classes)
 * @method static \Msemeen\ErrorReporter\ErrorReporter ignoreExceptions(string[] $classes)
 * @method static \Msemeen\ErrorReporter\ErrorReporter filter(callable $callback)
 * @method static \Msemeen\ErrorReporter\ErrorReporter context(array|callable $context)
 * @method static \Msemeen\ErrorReporter\ErrorReporter extend(string $driver, callable $creator)
 * @method static \Msemeen\ErrorReporter\ErrorReporter enable()
 * @method static \Msemeen\ErrorReporter\ErrorReporter disable()
 * @method static bool isEnabled()
 * @method static \Msemeen\ErrorReporter\ErrorReporter forgetChannels()
 * @method static \Msemeen\ErrorReporter\Contracts\ChannelInterface|null channel(string $channel)
 * @method static array<string, \Msemeen\ErrorReporter\Contracts\ChannelInterface> getChannels()
 * @method static string[] enabledChannelNames()
 * @method static \Msemeen\ErrorReporter\Support\ErrorMessage prepare(\Msemeen\ErrorReporter\Support\ErrorMessage $message, array|callable $context = [])
 *
 * @see \Msemeen\ErrorReporter\ErrorReporter
 */
class ErrorReporter extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'error-reporter';
    }
}
