# Laravel Error Reporter

**Never miss a critical error again.** Get instant notifications on Discord, Slack, Telegram, Email or any webhook when your Laravel application throws an exception.

[![Latest Version](https://img.shields.io/packagist/v/msemeen/laravel-error-reporter?style=flat-square&label=release)](https://packagist.org/packages/msemeen/laravel-error-reporter)
[![Tests](https://img.shields.io/github/actions/workflow/status/Motawash-Semeen/laravel-error-reporter/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Motawash-Semeen/laravel-error-reporter/actions/workflows/tests.yml)
[![Laravel](https://img.shields.io/badge/laravel-8%20%E2%80%93%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white)](#compatibility)
[![PHP](https://img.shields.io/badge/php-7.3%20%E2%80%93%208.5-777BB4?style=flat-square&logo=php&logoColor=white)](#compatibility)
[![Total Downloads](https://img.shields.io/packagist/dt/msemeen/laravel-error-reporter?style=flat-square)](https://packagist.org/packages/msemeen/laravel-error-reporter)
[![License](https://img.shields.io/github/license/Motawash-Semeen/laravel-error-reporter?style=flat-square)](LICENSE)

> **Version 2 is here.** Laravel 13 support, automatic reporting, Telegram and webhook channels, smart grouping and queue support. Coming from 1.x? Read the [upgrade guide](UPGRADE.md).

## Features

- **Automatic**: every exception Laravel reports is sent. No changes to your exception handler.
- **Many channels**: Discord, Slack, Telegram, Email and generic webhooks, plus your own drivers.
- **Smart grouping**: the same error is sent once per time window, and the repeat count is added to the next report.
- **Safe**: reporting never throws. If a channel is down, the failure goes to your log and your app keeps running.
- **Useful details**: environment, URL, method, signed-in user ID, artisan command, hostname, stack trace and the "caused by" chain.
- **Queue support**: optionally send reports from a queue worker so slow webhooks never slow down requests.
- **Wide compatibility**: Laravel 8, 9, 10, 11, 12 and 13 on PHP 7.3 to 8.5.

## Compatibility

| Package | Laravel     | PHP       |
|---------|-------------|-----------|
| **2.x** | 8.x – 13.x  | 7.3 – 8.5 |
| 1.x     | 8.x – 12.x  | 8.1+      |

Version 2 is tested in CI on every pair below:

| Laravel | PHP       |
|---------|-----------|
| 13.x    | 8.3 – 8.5 |
| 12.x    | 8.2 – 8.5 |
| 11.x    | 8.2 – 8.4 |
| 10.x    | 8.1 – 8.3 |
| 9.x     | 8.0 – 8.2 |
| 8.x     | 7.3 – 8.1 |

## Installation

**1. Install the package**

```bash
composer require msemeen/laravel-error-reporter:^2.0
```

The service provider and the `ErrorReporter` facade are registered automatically.

**2. Enable a channel** in your `.env` file. For example, Discord:

```env
ERROR_REPORTER_DISCORD_ENABLED=true
ERROR_REPORTER_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
```

See [Channels](#channels) for Slack, Telegram, Email and webhooks.

**3. Send a test report**

```bash
php artisan error-reporter:test
```

It prints the result for each channel. That's it: from now on every exception Laravel reports is sent automatically.

**Optional: publish the config file and email templates**

```bash
php artisan vendor:publish --tag=error-reporter-config
php artisan vendor:publish --tag=error-reporter-views
```

### Upgrading from 1.x

```bash
composer require msemeen/laravel-error-reporter:^2.0
php artisan config:clear
```

Most apps need no other changes. Your existing `.env` settings keep working. Read [UPGRADE.md](UPGRADE.md) for the details, mainly: SSL verification is now on, automatic reporting and grouping are on by default, and `ChannelType` is now a class of constants.

## Usage

### Automatic reporting

With `ERROR_REPORTER_AUTO_REPORT=true` (the default), every exception that Laravel reports is sent to your enabled channels. Exceptions that Laravel doesn't report (validation errors, 404s and anything in your handler's `dontReport` list) are skipped.

This works with the classic `app/Exceptions/Handler.php` and with `bootstrap/app.php` on Laravel 11+.

If you set it up by hand in an older version (`$this->reportable(...)` in your handler), you can keep that code: the same exception is never sent twice.

### Report an exception yourself

```php
use Msemeen\ErrorReporter\Facades\ErrorReporter;

try {
    $payment->charge();
} catch (\Throwable $e) {
    ErrorReporter::report($e);
}
```

Add context as an array:

```php
ErrorReporter::report($e, ['order_id' => $order->id]);
```

Or customise the message with a callback:

```php
use Msemeen\ErrorReporter\Support\ErrorMessage;

ErrorReporter::report($e, function (ErrorMessage $message) {
    return $message->setTitle('Payment failed')
        ->setLevel('critical')
        ->addContext('user_id', auth()->id());
});
```

`report()` returns `true` when the report was sent or queued.

### Send a custom message

```php
ErrorReporter::send('Payment service is down!', 'Critical Service Alert');

ErrorReporter::send('Disk usage at 91%', 'Server warning', ['server' => 'web-1']);
```

### Context for every report

Add these in a service provider's `boot()` method:

```php
ErrorReporter::context(['release' => config('app.version')]);

ErrorReporter::context(function (ErrorMessage $message) {
    return ['tenant' => optional(tenant())->id];
});
```

### Ignore exceptions

List exceptions in `ignore` in the config file, or add them at runtime:

```php
ErrorReporter::ignore(\App\Exceptions\PaymentDeclined::class);

ErrorReporter::ignoreExceptions([
    \Illuminate\Validation\ValidationException::class,
    \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
]);

// Or decide case by case. Return false to skip.
ErrorReporter::filter(function (\Throwable $e) {
    return strpos($e->getMessage(), 'timeout') === false;
});
```

Subclasses are ignored too.

### Turn it off at runtime

```php
ErrorReporter::disable();
ErrorReporter::enable();
```

## Channels

### Discord

```env
ERROR_REPORTER_DISCORD_ENABLED=true
ERROR_REPORTER_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
ERROR_REPORTER_DISCORD_USERNAME="Error Bot"
# Optional
ERROR_REPORTER_DISCORD_MENTION="@here"
ERROR_REPORTER_DISCORD_THREAD_ID=
ERROR_REPORTER_DISCORD_AVATAR=
```

Reports are sent as a colored embed with the full stack trace attached as `stacktrace.txt`.

To get a webhook URL: open **Server Settings → Integrations → Webhooks → New Webhook**, pick a channel and click **Copy Webhook URL**.

### Slack

```env
ERROR_REPORTER_SLACK_ENABLED=true
ERROR_REPORTER_SLACK_WEBHOOK=https://hooks.slack.com/services/...
# Optional
ERROR_REPORTER_SLACK_USERNAME="Error Bot"
ERROR_REPORTER_SLACK_ICON=":fire:"
ERROR_REPORTER_SLACK_CHANNEL="#errors"
ERROR_REPORTER_SLACK_MENTION="<!channel>"
```

To get a webhook URL: go to <https://api.slack.com/apps>, click **Create New App → From scratch**, open **Incoming Webhooks**, turn it on, then click **Add New Webhook to Workspace** and pick a channel.

### Telegram

```env
ERROR_REPORTER_TELEGRAM_ENABLED=true
ERROR_REPORTER_TELEGRAM_BOT_TOKEN=123456:ABC-DEF...
ERROR_REPORTER_TELEGRAM_CHAT_ID=-1001234567890
# Optional, for forum topics
ERROR_REPORTER_TELEGRAM_THREAD_ID=
# Optional, for a self-hosted Bot API server or a proxy
ERROR_REPORTER_TELEGRAM_API_URL=https://api.telegram.org
```

Create a bot with [@BotFather](https://t.me/BotFather), add it to your group, and use the group's chat ID.

### Email

```env
ERROR_REPORTER_EMAIL_ENABLED=true
ERROR_REPORTER_EMAIL_TO="admin@example.com, oncall@example.com"
# Optional
ERROR_REPORTER_EMAIL_FROM=alerts@example.com
ERROR_REPORTER_EMAIL_FROM_NAME="Error Reporter"
ERROR_REPORTER_EMAIL_SUBJECT="Application Error"
ERROR_REPORTER_EMAIL_MAILER=smtp
```

Email uses your application's mail settings. Publish the views to change the template.

### Generic webhook

Sends the whole report as JSON to any URL, such as your own service, Zapier, n8n, Make or a Microsoft Teams workflow.

```env
ERROR_REPORTER_WEBHOOK_ENABLED=true
ERROR_REPORTER_WEBHOOK_URL=https://example.com/hooks/errors
ERROR_REPORTER_WEBHOOK_SECRET=some-long-random-string
```

When a secret is set, every request has an `X-Error-Reporter-Signature` header: the HMAC-SHA256 hex digest of the raw body. Check it like this:

```php
hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $request->header('X-Error-Reporter-Signature'));
```

### Several channels of the same type

Each channel has a `driver`, so you can add more than one of a type in `config/error-reporter.php`:

```php
'channels' => [
    'slack' => [...],

    'slack-payments' => [
        'driver' => 'slack',
        'enabled' => true,
        'webhook_url' => env('PAYMENTS_SLACK_WEBHOOK'),
    ],
],
```

### Custom channels

Implement `ChannelInterface` and register it in a service provider:

```php
use Msemeen\ErrorReporter\Contracts\ChannelInterface;
use Msemeen\ErrorReporter\Support\ErrorMessage;

class PagerChannel implements ChannelInterface
{
    public function __construct(private array $config) {}

    public function send(ErrorMessage $message): void
    {
        // Throw on failure. The reporter logs it and carries on.
    }
}

// AppServiceProvider::boot()
ErrorReporter::extend('pager', function (array $config, string $name, $app) {
    return new PagerChannel($config);
});
```

```php
// config/error-reporter.php
'channels' => [
    'pager' => ['driver' => 'pager', 'enabled' => true, 'key' => env('PAGER_KEY')],
],
```

`ErrorMessage` gives you `getTitle()`, `getMessage()`, `getLevel()`, `getExceptionClass()`, `getLocation()`, `getTrace()`, `getPrevious()`, `getDetails()`, `getContext()`, `getMeta()` and `toArray()`.

## Configuration

| Variable | Default | What it does |
|----------|---------|--------------|
| `ERROR_REPORTER_ENABLED` | `true` | Master switch. |
| `ERROR_REPORTER_ENVIRONMENTS` | all | Comma-separated list, e.g. `production,staging`. |
| `ERROR_REPORTER_AUTO_REPORT` | `true` | Send every exception Laravel reports. |
| `ERROR_REPORTER_THROTTLE_ENABLED` | `true` | Group repeats of the same error. |
| `ERROR_REPORTER_THROTTLE_SECONDS` | `300` | Time window for grouping. |
| `ERROR_REPORTER_THROTTLE_STORE` | default | Cache store used for grouping. |
| `ERROR_REPORTER_QUEUE_ENABLED` | `false` | Send reports from a queue worker. |
| `ERROR_REPORTER_QUEUE_CONNECTION` | default | Queue connection. |
| `ERROR_REPORTER_QUEUE` | default | Queue name. |
| `ERROR_REPORTER_HTTP_TIMEOUT` | `10` | Seconds before an HTTP request gives up. |
| `ERROR_REPORTER_VERIFY_SSL` | `true` | Only set this to `false` on a local machine with a broken CA bundle ("cURL error 60"). |
| `ERROR_REPORTER_HTTP_PROXY` | none | Proxy URL for outgoing requests. |
| `ERROR_REPORTER_LOG_CHANNEL` | default | Log channel for delivery failures. |

Publish the config file to change the ignore list, which details are collected (`context`), relative paths and the trace length.

## Troubleshooting

- **Nothing arrives**: run `php artisan error-reporter:test`. It prints the result for each channel.
- **`cURL error 60: SSL certificate problem`** (often on Windows): fix PHP's CA bundle (`curl.cainfo` in `php.ini`), or set `ERROR_REPORTER_VERIFY_SSL=false` for local development only.
- **Delivery failures** are written to your log with the prefix `[error-reporter]`.
- **Config changes have no effect**: run `php artisan config:clear`.

## Testing

```bash
composer install
composer test
```

## Upgrading

See [UPGRADE.md](UPGRADE.md) and [CHANGELOG.md](CHANGELOG.md).

## License

Open-source software licensed under the [MIT license](LICENSE).
