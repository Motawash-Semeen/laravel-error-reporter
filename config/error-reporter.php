<?php

$csv = static function ($value) {
    if ($value === null || $value === '') {
        return null;
    }

    return array_values(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen'));
};

return [

    /*
    |--------------------------------------------------------------------------
    | Master Switch
    |--------------------------------------------------------------------------
    |
    | Turn the whole reporter on or off. When disabled nothing is sent.
    |
    */

    'enabled' => env('ERROR_REPORTER_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Environments
    |--------------------------------------------------------------------------
    |
    | Only report when the application runs in one of these environments.
    | Leave empty (null) to report in every environment.
    | Example: ERROR_REPORTER_ENVIRONMENTS=production,staging
    |
    */

    'environments' => $csv(env('ERROR_REPORTER_ENVIRONMENTS')),

    /*
    |--------------------------------------------------------------------------
    | Automatic Reporting
    |--------------------------------------------------------------------------
    |
    | Hook into Laravel's exception handler so every reported exception is
    | sent automatically. Exceptions in the handler's "dontReport" list are
    | skipped by Laravel before they reach us. You don't need to change your
    | exception handler. If you also call ErrorReporter::report() yourself,
    | the same exception is only sent once.
    |
    */

    'auto_report' => env('ERROR_REPORTER_AUTO_REPORT', true),

    /*
    |--------------------------------------------------------------------------
    | Ignored Exceptions
    |--------------------------------------------------------------------------
    |
    | Exceptions of these classes (or their subclasses) are never reported.
    | Class names are given as strings, so missing classes are harmless.
    |
    */

    'ignore' => [
        'Illuminate\Auth\AuthenticationException',
        'Illuminate\Auth\Access\AuthorizationException',
        'Illuminate\Database\Eloquent\ModelNotFoundException',
        'Illuminate\Session\TokenMismatchException',
        'Illuminate\Validation\ValidationException',
        'Symfony\Component\HttpKernel\Exception\NotFoundHttpException',
        'Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException',
    ],

    /*
    |--------------------------------------------------------------------------
    | Throttling (Smart Grouping)
    |--------------------------------------------------------------------------
    |
    | The same exception (same class, file and line) is sent at most once per
    | "seconds". Repeats in that window are counted and the count is added to
    | the next report. Uses your cache; pick a store with "store" (null means
    | the default store). If the cache fails, the report is sent anyway.
    |
    */

    'throttle' => [
        'enabled' => env('ERROR_REPORTER_THROTTLE_ENABLED', true),
        'seconds' => (int) env('ERROR_REPORTER_THROTTLE_SECONDS', 300),
        'store' => env('ERROR_REPORTER_THROTTLE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Send reports from a queue worker so a slow webhook never slows down
    | your requests. If dispatching fails, the report is sent right away.
    |
    */

    'queue' => [
        'enabled' => env('ERROR_REPORTER_QUEUE_ENABLED', false),
        'connection' => env('ERROR_REPORTER_QUEUE_CONNECTION'),
        'name' => env('ERROR_REPORTER_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Report Details
    |--------------------------------------------------------------------------
    |
    | Choose what extra information goes with each report.
    |
    */

    'context' => [
        'request' => true,      // URL and HTTP method
        'user' => true,         // ID of the signed-in user (if already resolved)
        'ip' => false,          // client IP address (personal data, off by default)
        'command' => true,      // artisan command name in the console
        'hostname' => true,     // server hostname
    ],

    // Show file paths relative to your project root.
    'relative_paths' => true,

    // Largest stack trace (in characters) kept per report.
    'trace_max_length' => 20000,

    /*
    |--------------------------------------------------------------------------
    | HTTP Options
    |--------------------------------------------------------------------------
    |
    | Used by the Discord, Slack, Telegram and webhook channels. Each channel
    | can override these with its own "timeout", "verify_ssl" or "proxy".
    | Keep SSL verification on in production. Only turn it off on a local
    | machine with a broken CA bundle (for example "cURL error 60").
    |
    */

    'http' => [
        'timeout' => (int) env('ERROR_REPORTER_HTTP_TIMEOUT', 10),
        'connect_timeout' => (int) env('ERROR_REPORTER_HTTP_CONNECT_TIMEOUT', 5),
        'verify_ssl' => env('ERROR_REPORTER_VERIFY_SSL', true),
        'proxy' => env('ERROR_REPORTER_HTTP_PROXY'),
    ],

    // Log channel used to record delivery failures (null means the default).
    'log_channel' => env('ERROR_REPORTER_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Channels
    |--------------------------------------------------------------------------
    |
    | Each key is a channel name. "driver" defaults to the key, so you can add
    | a second Slack channel like: 'slack-ops' => ['driver' => 'slack', ...].
    | Built-in drivers: discord, slack, email, telegram, webhook.
    | Register your own with ErrorReporter::extend('name', $callback).
    |
    */

    'channels' => [

        'discord' => [
            'driver' => 'discord',
            'enabled' => env('ERROR_REPORTER_DISCORD_ENABLED', false),
            'webhook_url' => env('ERROR_REPORTER_DISCORD_WEBHOOK'),
            'username' => env('ERROR_REPORTER_DISCORD_USERNAME', 'Error Reporter'),
            'avatar_url' => env('ERROR_REPORTER_DISCORD_AVATAR'),
            'mention' => env('ERROR_REPORTER_DISCORD_MENTION'), // e.g. "@here" or "<@&ROLE_ID>"
            'thread_id' => env('ERROR_REPORTER_DISCORD_THREAD_ID'),
            'attach_trace' => true, // send the full stack trace as stacktrace.txt
        ],

        'slack' => [
            'driver' => 'slack',
            'enabled' => env('ERROR_REPORTER_SLACK_ENABLED', false),
            'webhook_url' => env('ERROR_REPORTER_SLACK_WEBHOOK'),
            'username' => env('ERROR_REPORTER_SLACK_USERNAME', 'Error Reporter'),
            'icon_emoji' => env('ERROR_REPORTER_SLACK_ICON', ':warning:'),
            'channel' => env('ERROR_REPORTER_SLACK_CHANNEL'),
            'mention' => env('ERROR_REPORTER_SLACK_MENTION'), // e.g. "<!channel>"
        ],

        'email' => [
            'driver' => 'email',
            'enabled' => env('ERROR_REPORTER_EMAIL_ENABLED', false),
            'to' => env('ERROR_REPORTER_EMAIL_TO'), // comma separated list
            'from' => env('ERROR_REPORTER_EMAIL_FROM'),
            'from_name' => env('ERROR_REPORTER_EMAIL_FROM_NAME'),
            'subject' => env('ERROR_REPORTER_EMAIL_SUBJECT'),
            'mailer' => env('ERROR_REPORTER_EMAIL_MAILER'),
        ],

        'telegram' => [
            'driver' => 'telegram',
            'enabled' => env('ERROR_REPORTER_TELEGRAM_ENABLED', false),
            'bot_token' => env('ERROR_REPORTER_TELEGRAM_BOT_TOKEN'),
            'chat_id' => env('ERROR_REPORTER_TELEGRAM_CHAT_ID'),
            'thread_id' => env('ERROR_REPORTER_TELEGRAM_THREAD_ID'),
            'api_url' => env('ERROR_REPORTER_TELEGRAM_API_URL', 'https://api.telegram.org'), // self-hosted Bot API server or proxy
        ],

        'webhook' => [
            'driver' => 'webhook',
            'enabled' => env('ERROR_REPORTER_WEBHOOK_ENABLED', false),
            'url' => env('ERROR_REPORTER_WEBHOOK_URL'),
            'secret' => env('ERROR_REPORTER_WEBHOOK_SECRET'), // signs the body (X-Error-Reporter-Signature)
            'headers' => [],
        ],

    ],

];
