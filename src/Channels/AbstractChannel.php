<?php

namespace Msemeen\ErrorReporter\Channels;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Msemeen\ErrorReporter\Contracts\ChannelInterface;
use Msemeen\ErrorReporter\Exceptions\ChannelConfigurationException;
use Msemeen\ErrorReporter\Support\ErrorMessage;

/**
 * Shared helpers for the built-in channels.
 */
abstract class AbstractChannel implements ChannelInterface
{
    /** @var array<string, mixed> */
    protected $config;

    /** @var string */
    protected $name;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(array $config = [], ?string $name = null)
    {
        $this->config = $config;
        $this->name = $name !== null ? $name : static::defaultName();
    }

    abstract public function send(ErrorMessage $errorMessage): void;

    protected static function defaultName(): string
    {
        $class = substr((string) strrchr(static::class, '\\'), 1);

        return strtolower((string) preg_replace('/Channel$/', '', $class));
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Read the first non-empty value among $keys (lets old and new config
     * key names both work, e.g. "webhook_url" and "webhook").
     *
     * @param  string|string[]  $keys
     * @param  mixed  $default
     * @return mixed
     */
    protected function option($keys, $default = null)
    {
        foreach ((array) $keys as $key) {
            if (array_key_exists($key, $this->config) && $this->config[$key] !== null && $this->config[$key] !== '') {
                return $this->config[$key];
            }
        }

        return $default;
    }

    /**
     * Like option() but throws when no value is set.
     *
     * @param  string|string[]  $keys
     * @return mixed
     */
    protected function requireOption($keys)
    {
        $value = $this->option($keys);

        if ($value === null) {
            $keys = (array) $keys;

            throw ChannelConfigurationException::missing($this->name, (string) reset($keys));
        }

        return $value;
    }

    /**
     * @param  string|string[]  $keys
     */
    protected function boolOption($keys, bool $default): bool
    {
        $value = $this->option($keys);

        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed === null ? $default : $parsed;
    }

    /**
     * A pre-configured HTTP request (timeouts, SSL, proxy).
     */
    protected function http(): PendingRequest
    {
        $options = [
            'connect_timeout' => max(1, (int) $this->option('connect_timeout', 5)),
            'verify' => $this->boolOption(['verify_ssl', 'verify'], true),
        ];

        $proxy = $this->option('proxy');

        if ($proxy !== null) {
            $options['proxy'] = $proxy;
        }

        return Http::withOptions($options)->timeout(max(1, (int) $this->option('timeout', 10)));
    }

    /**
     * Throw a RequestException for 4xx/5xx responses.
     */
    protected function ensureSuccessful(Response $response): Response
    {
        $response->throw();

        return $response;
    }

    /**
     * Colour for the message level as a hex string ("#dc2626").
     */
    protected function colorFor(ErrorMessage $errorMessage): string
    {
        switch ($errorMessage->getLevel()) {
            case 'warning':
                return '#f59e0b';
            case 'notice':
            case 'info':
                return '#3b82f6';
            case 'debug':
                return '#6b7280';
            default:
                return '#dc2626';
        }
    }

    protected function titleFor(ErrorMessage $errorMessage): string
    {
        $title = trim((string) $errorMessage->getTitle());

        return $title !== '' ? $title : 'Error Report';
    }

    protected function applicationName(ErrorMessage $errorMessage): string
    {
        $meta = $errorMessage->getMeta();

        if (! empty($meta['application'])) {
            return (string) $meta['application'];
        }

        return 'Laravel';
    }
}
