<?php

namespace Msemeen\ErrorReporter;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Arr;
use Msemeen\ErrorReporter\Channels\DiscordChannel;
use Msemeen\ErrorReporter\Channels\EmailChannel;
use Msemeen\ErrorReporter\Channels\SlackChannel;
use Msemeen\ErrorReporter\Channels\TelegramChannel;
use Msemeen\ErrorReporter\Channels\WebhookChannel;
use Msemeen\ErrorReporter\Contracts\ChannelInterface;
use Msemeen\ErrorReporter\Enums\ChannelType;
use Msemeen\ErrorReporter\Exceptions\InvalidChannelException;
use Msemeen\ErrorReporter\Jobs\SendErrorReport;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use SplObjectStorage;
use Throwable;

/**
 * Builds error reports and sends them to every enabled channel.
 *
 * Reporting never throws: if something goes wrong while sending, the
 * failure is written to your log and your application keeps running.
 */
class ErrorReporter
{
    /** How many exception objects we remember to avoid sending one twice. */
    const REMEMBER_LIMIT = 50;

    /** @var \Illuminate\Contracts\Container\Container|\ArrayAccess|array */
    protected $app;

    /** @var array<string, ChannelInterface> */
    protected $channels = [];

    /** @var array<string, callable> */
    protected $customCreators = [];

    /** @var string[] */
    protected $ignored = [];

    /** @var callable[] */
    protected $filters = [];

    /** @var array<int, array|callable> */
    protected $globalContext = [];

    /** @var SplObjectStorage */
    protected $reported;

    /** @var bool */
    protected $reporting = false;

    /** @var bool|null */
    protected $enabledOverride;

    /** @var array<string, class-string<ChannelInterface>> */
    protected $drivers = [
        ChannelType::DISCORD => DiscordChannel::class,
        ChannelType::EMAIL => EmailChannel::class,
        ChannelType::SLACK => SlackChannel::class,
        ChannelType::TELEGRAM => TelegramChannel::class,
        ChannelType::WEBHOOK => WebhookChannel::class,
    ];

    /**
     * @param  \Illuminate\Contracts\Container\Container|\ArrayAccess|array  $app
     */
    public function __construct($app)
    {
        $this->app = $app;
        $this->reported = new SplObjectStorage();
    }

    // ------------------------------------------------------------------
    // Reporting
    // ------------------------------------------------------------------

    /**
     * Report an exception to every enabled channel.
     *
     * @param  array<string, mixed>|callable  $context  extra details, or a callback that receives the ErrorMessage
     * @return bool true when the report was sent or queued
     */
    public function report(Throwable $exception, $context = []): bool
    {
        if ($this->reporting || ! $this->shouldReport($exception)) {
            return false;
        }

        $this->reporting = true;

        try {
            $this->remember($exception);

            $message = $this->prepare(ErrorMessage::fromException($exception), $context);

            if (! $this->passesThrottle($message)) {
                return false;
            }

            return $this->dispatch($message);
        } catch (Throwable $e) {
            $this->logFailure('Could not report exception', $e);

            return false;
        } finally {
            $this->reporting = false;
        }
    }

    /**
     * Send a custom message (not tied to an exception).
     *
     * @param  array<string, mixed>|callable  $context
     */
    public function send(string $message, ?string $title = null, $context = []): bool
    {
        if ($this->reporting || ! $this->isEnabled() || ! $this->runsInReportableEnvironment()) {
            return false;
        }

        $this->reporting = true;

        try {
            return $this->dispatch($this->prepare(ErrorMessage::fromMessage($message, $title), $context));
        } catch (Throwable $e) {
            $this->logFailure('Could not send message', $e);

            return false;
        } finally {
            $this->reporting = false;
        }
    }

    /**
     * Send a ready-made message, on the queue when queueing is enabled.
     * No filters or throttling are applied here.
     *
     * @param  string|string[]|null  $channels  channel names, or null for all enabled channels
     */
    public function dispatch(ErrorMessage $message, $channels = null): bool
    {
        $names = $this->resolveChannelNames($channels);

        if (empty($names)) {
            return false;
        }

        if ($this->toBool($this->config('queue.enabled'), false) && $this->canQueue()) {
            try {
                $job = new SendErrorReport($message->withoutException(), $names);

                if ($connection = $this->config('queue.connection')) {
                    $job->onConnection($connection);
                }

                if ($queue = $this->config('queue.name')) {
                    $job->onQueue($queue);
                }

                $this->app->make(Dispatcher::class)->dispatch($job);

                return true;
            } catch (Throwable $e) {
                $this->logFailure('Could not queue the error report, sending it now', $e);
            }
        }

        return in_array(true, $this->deliver($message, $names), true);
    }

    /**
     * Send a message right away and return the result per channel:
     * true on success, or the error message on failure.
     *
     * @param  string|string[]|null  $channels
     * @return array<string, true|string>
     */
    public function deliver(ErrorMessage $message, $channels = null): array
    {
        $wasReporting = $this->reporting;
        $this->reporting = true;
        $results = [];

        try {
            foreach ($this->resolveChannelNames($channels) as $name) {
                try {
                    $this->resolveChannel($name)->send($message);
                    $results[$name] = true;
                } catch (Throwable $e) {
                    $results[$name] = get_class($e).': '.$e->getMessage();
                    $this->logFailure("Channel [{$name}] failed", $e);
                }
            }
        } finally {
            $this->reporting = $wasReporting;
        }

        return $results;
    }

    /**
     * Would this exception be reported right now?
     */
    public function shouldReport(Throwable $exception): bool
    {
        if (! $this->isEnabled() || ! $this->runsInReportableEnvironment()) {
            return false;
        }

        if ($this->reported->contains($exception)) {
            return false;
        }

        foreach ($this->ignoredClasses() as $class) {
            if ($exception instanceof $class) {
                return false;
            }
        }

        foreach ($this->filters as $filter) {
            try {
                if (call_user_func($filter, $exception) === false) {
                    return false;
                }
            } catch (Throwable $e) {
                $this->logFailure('A report filter failed', $e);
            }
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Configuration API
    // ------------------------------------------------------------------

    /**
     * Never report exceptions of these classes (or subclasses).
     *
     * @param  string|string[]  $classes
     * @return $this
     */
    public function ignore($classes)
    {
        foreach ((array) $classes as $class) {
            $class = ltrim((string) $class, '\\');

            if ($class !== '' && ! in_array($class, $this->ignored, true)) {
                $this->ignored[] = $class;
            }
        }

        return $this;
    }

    /**
     * Alias of ignore().
     *
     * @param  string[]  $classes
     * @return $this
     */
    public function ignoreExceptions(array $classes)
    {
        return $this->ignore($classes);
    }

    /**
     * Add a callback that decides if an exception is reported.
     * Return false from the callback to skip the exception.
     *
     * @param  callable(Throwable): bool  $callback
     * @return $this
     */
    public function filter(callable $callback)
    {
        $this->filters[] = $callback;

        return $this;
    }

    /**
     * Add context to every report: an array, or a callback that receives the
     * ErrorMessage (and may return an array to merge).
     *
     * @param  array<string, mixed>|callable  $context
     * @return $this
     */
    public function context($context)
    {
        $this->globalContext[] = $context;

        return $this;
    }

    /**
     * Register a custom channel driver.
     *
     * The callback receives (array $config, string $channelName, $app) and must
     * return a ChannelInterface.
     *
     * @return $this
     */
    public function extend(string $driver, callable $creator)
    {
        $this->customCreators[$driver] = $creator;
        $this->channels = [];

        return $this;
    }

    /**
     * @return $this
     */
    public function enable()
    {
        $this->enabledOverride = true;

        return $this;
    }

    /**
     * @return $this
     */
    public function disable()
    {
        $this->enabledOverride = false;

        return $this;
    }

    public function isEnabled(): bool
    {
        if ($this->enabledOverride !== null) {
            return $this->enabledOverride;
        }

        return $this->toBool($this->config('enabled', true), true);
    }

    /**
     * Drop cached channel instances (e.g. after changing config at runtime).
     *
     * @return $this
     */
    public function forgetChannels()
    {
        $this->channels = [];

        return $this;
    }

    // ------------------------------------------------------------------
    // Channels
    // ------------------------------------------------------------------

    /**
     * An enabled channel by name, or null when it is not configured or not enabled.
     *
     * @throws InvalidChannelException when the channel uses an unknown driver
     */
    public function channel(string $channel): ?ChannelInterface
    {
        if (! in_array($channel, $this->enabledChannelNames(), true)) {
            return null;
        }

        return $this->resolveChannel($channel);
    }

    /**
     * All enabled channels, keyed by name. Broken channels are logged and skipped.
     *
     * @return array<string, ChannelInterface>
     */
    public function getChannels(): array
    {
        $channels = [];

        foreach ($this->enabledChannelNames() as $name) {
            try {
                $channels[$name] = $this->resolveChannel($name);
            } catch (Throwable $e) {
                $this->logFailure("Channel [{$name}] could not be created", $e);
            }
        }

        return $channels;
    }

    /**
     * Names of all enabled channels.
     *
     * @return string[]
     */
    public function enabledChannelNames(): array
    {
        $names = [];

        foreach ((array) $this->config('channels', []) as $name => $settings) {
            if (is_array($settings) && $this->toBool(isset($settings['enabled']) ? $settings['enabled'] : false, false)) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /**
     * Build (or return the cached) channel instance for a configured channel.
     *
     * @throws InvalidChannelException
     */
    public function resolveChannel(string $name): ChannelInterface
    {
        if (isset($this->channels[$name])) {
            return $this->channels[$name];
        }

        $settings = $this->config('channels.'.$name);

        if (! is_array($settings)) {
            throw new InvalidChannelException("Error reporter channel [{$name}] is not configured.");
        }

        $driver = isset($settings['driver']) && $settings['driver'] !== '' ? (string) $settings['driver'] : $name;

        foreach ((array) $this->config('http', []) as $key => $value) {
            if (! isset($settings[$key])) {
                $settings[$key] = $value;
            }
        }

        if (isset($this->customCreators[$driver])) {
            $channel = call_user_func($this->customCreators[$driver], $settings, $name, $this->app);
        } elseif (isset($this->drivers[$driver])) {
            $class = $this->drivers[$driver];
            $channel = new $class($settings, $name);
        } else {
            throw InvalidChannelException::unknownDriver($name, $driver);
        }

        if (! $channel instanceof ChannelInterface) {
            throw InvalidChannelException::invalidInstance($name);
        }

        return $this->channels[$name] = $channel;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Add paths, request/user details and context to a fresh message.
     *
     * @param  array<string, mixed>|callable  $context
     */
    public function prepare(ErrorMessage $message, $context = []): ErrorMessage
    {
        if ($this->toBool($this->config('relative_paths', true), true) && ($basePath = $this->basePath())) {
            $message->relativizePaths($basePath);
        }

        $message->limitTrace(max(1000, (int) $this->config('trace_max_length', 20000)));
        $message->withMeta($this->collectMeta());

        foreach ($this->globalContext as $global) {
            $message = $this->applyContext($message, $global);
        }

        return $this->applyContext($message, $context);
    }

    /**
     * @param  array<string, mixed>|callable|null  $context
     */
    protected function applyContext(ErrorMessage $message, $context): ErrorMessage
    {
        if (is_array($context)) {
            return $message->withContext($context);
        }

        if (is_callable($context)) {
            try {
                $result = call_user_func($context, $message);
            } catch (Throwable $e) {
                $this->logFailure('A context callback failed', $e);

                return $message;
            }

            if ($result instanceof ErrorMessage) {
                return $result;
            }

            if (is_array($result)) {
                return $message->withContext($result);
            }
        }

        return $message;
    }

    /**
     * Environment, request, user and server details. Each piece is optional
     * and failures are ignored, because we may be running inside a broken app.
     *
     * @return array<string, mixed>
     */
    protected function collectMeta(): array
    {
        $meta = [
            'environment' => $this->environment(),
            'application' => $this->config('name', null, 'app'),
        ];

        if ($this->contextEnabled('hostname', true)) {
            $hostname = function_exists('gethostname') ? gethostname() : false;
            $meta['hostname'] = $hostname === false ? null : $hostname;
        }

        $console = is_object($this->app) && method_exists($this->app, 'runningInConsole') && $this->app->runningInConsole();

        if ($console) {
            if ($this->contextEnabled('command', true)) {
                $meta['command'] = $this->consoleCommand();
            }
        } elseif ($request = $this->currentRequest()) {
            try {
                if ($this->contextEnabled('request', true)) {
                    $meta['url'] = $request->fullUrl();
                    $meta['method'] = $request->getMethod();
                }

                if ($this->contextEnabled('ip', false)) {
                    $meta['ip'] = $request->ip();
                }
            } catch (Throwable $e) {
                // ignore: request details are optional
            }
        }

        if ($this->contextEnabled('user', true)) {
            $meta['user_id'] = $this->currentUserId();
        }

        return $meta;
    }

    /**
     * @return \Illuminate\Http\Request|null
     */
    protected function currentRequest()
    {
        try {
            if ($this->isBound('request')) {
                $request = $this->app->make('request');

                return $request instanceof \Illuminate\Http\Request ? $request : null;
            }
        } catch (Throwable $e) {
            // ignore
        }

        return null;
    }

    /**
     * The signed-in user's ID, only when a guard has already been used, so
     * we never trigger a fresh session or database lookup.
     *
     * @return int|string|null
     */
    protected function currentUserId()
    {
        try {
            if (! $this->isBound('auth')) {
                return null;
            }

            $auth = $this->app->make('auth');

            if (method_exists($auth, 'hasResolvedGuards') && ! $auth->hasResolvedGuards()) {
                return null;
            }

            $guard = $auth->guard();

            if (method_exists($guard, 'hasUser') && ! $guard->hasUser()) {
                return null;
            }

            return $guard->id();
        } catch (Throwable $e) {
            return null;
        }
    }

    protected function consoleCommand(): ?string
    {
        $argv = isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? $_SERVER['argv'] : [];

        if (empty($argv)) {
            return null;
        }

        $command = basename((string) $argv[0]);

        if (isset($argv[1]) && is_string($argv[1]) && strpos($argv[1], '-') !== 0) {
            $command .= ' '.$argv[1];
        }

        return $command;
    }

    /**
     * Once per "throttle.seconds" per error signature. Repeats in between are
     * counted and the count is attached to the next report.
     */
    protected function passesThrottle(ErrorMessage $message): bool
    {
        if (! $this->toBool($this->config('throttle.enabled', true), true)) {
            return true;
        }

        $seconds = (int) $this->config('throttle.seconds', 300);

        if ($seconds <= 0) {
            return true;
        }

        try {
            $cache = $this->cacheStore();

            if ($cache === null) {
                return true;
            }

            $signature = $message->getSignature();
            $lockKey = 'error-reporter:throttle:'.$signature;
            $countKey = 'error-reporter:repeats:'.$signature;

            if ($cache->add($lockKey, time(), $seconds)) {
                $repeats = (int) $cache->pull($countKey, 0);

                if ($repeats > 0) {
                    $message->addMeta('repeated', $repeats.' more time'.($repeats === 1 ? '' : 's').' since the last report');
                }

                return true;
            }

            if (! $cache->add($countKey, 1, $seconds * 12)) {
                $cache->increment($countKey);
            }

            return false;
        } catch (Throwable $e) {
            return true; // a broken cache must never hide errors
        }
    }

    /**
     * @return \Illuminate\Contracts\Cache\Repository|null
     */
    protected function cacheStore()
    {
        if (! $this->isBound('cache')) {
            return null;
        }

        $store = $this->config('throttle.store');

        return $this->app->make('cache')->store($store ? (string) $store : null);
    }

    protected function remember(Throwable $exception): void
    {
        $this->reported->attach($exception);

        if ($this->reported->count() <= self::REMEMBER_LIMIT) {
            return;
        }

        // Keep the newest half so long-running workers don't grow forever.
        $keep = new SplObjectStorage();
        $skip = $this->reported->count() - (int) (self::REMEMBER_LIMIT / 2);
        $index = 0;

        foreach ($this->reported as $object) {
            if ($index++ >= $skip) {
                $keep->attach($object);
            }
        }

        $this->reported = $keep;
    }

    /**
     * @param  string|string[]|null  $channels
     * @return string[]
     */
    protected function resolveChannelNames($channels): array
    {
        if ($channels === null) {
            return $this->enabledChannelNames();
        }

        $configured = array_map('strval', array_keys((array) $this->config('channels', [])));

        return array_values(array_unique(array_filter(array_map('strval', (array) $channels), function ($name) use ($configured) {
            return in_array($name, $configured, true) || isset($this->channels[$name]);
        })));
    }

    /**
     * @return string[]
     */
    protected function ignoredClasses(): array
    {
        $classes = $this->ignored;

        foreach ((array) $this->config('ignore', []) as $class) {
            if (is_string($class) && $class !== '') {
                $classes[] = ltrim($class, '\\');
            }
        }

        return $classes;
    }

    protected function runsInReportableEnvironment(): bool
    {
        $environments = $this->config('environments');

        if (is_string($environments)) {
            $environments = array_map('trim', explode(',', $environments));
        }

        $environments = array_filter((array) $environments, 'strlen');

        if (empty($environments)) {
            return true;
        }

        return in_array($this->environment(), $environments, true);
    }

    protected function environment(): ?string
    {
        if (is_object($this->app) && method_exists($this->app, 'environment')) {
            try {
                return (string) $this->app->environment();
            } catch (Throwable $e) {
                // fall through to config
            }
        }

        $env = $this->config('env', null, 'app');

        return $env === null ? null : (string) $env;
    }

    protected function basePath(): ?string
    {
        if (is_object($this->app) && method_exists($this->app, 'basePath')) {
            try {
                return (string) $this->app->basePath();
            } catch (Throwable $e) {
                return null;
            }
        }

        return null;
    }

    protected function canQueue(): bool
    {
        return interface_exists('Illuminate\Contracts\Queue\ShouldQueue')
            && trait_exists('Illuminate\Bus\Queueable')
            && $this->isBound(Dispatcher::class);
    }

    protected function contextEnabled(string $key, bool $default): bool
    {
        return $this->toBool($this->config('context.'.$key, $default), $default);
    }

    protected function isBound(string $abstract): bool
    {
        return is_object($this->app) && method_exists($this->app, 'bound') && $this->app->bound($abstract);
    }

    /**
     * Read a value from config/error-reporter.php (or another config file).
     *
     * @param  mixed  $default
     * @return mixed
     */
    protected function config(string $key, $default = null, string $file = 'error-reporter')
    {
        try {
            $config = is_array($this->app) || $this->app instanceof \ArrayAccess
                ? (isset($this->app['config']) ? $this->app['config'] : null)
                : null;

            if ($config === null) {
                return $default;
            }

            $value = Arr::get($config, $file.'.'.$key, $default);

            return $value === null ? $default : $value;
        } catch (Throwable $e) {
            return $default;
        }
    }

    /**
     * @param  mixed  $value
     */
    protected function toBool($value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed === null ? $default : $parsed;
    }

    protected function logFailure(string $message, Throwable $e): void
    {
        try {
            if (! $this->isBound('log')) {
                return;
            }

            $log = $this->app->make('log');
            $channel = $this->config('log_channel');

            if ($channel && method_exists($log, 'channel')) {
                $log = $log->channel((string) $channel);
            }

            // Log a string only (no exception object) so other error tools
            // listening to the log don't feed the failure back to us.
            $log->warning('[error-reporter] '.$message.': '.get_class($e).': '.$e->getMessage());
        } catch (Throwable $ignored) {
            // Nothing else we can safely do.
        }
    }
}
