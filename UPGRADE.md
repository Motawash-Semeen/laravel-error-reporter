# Upgrade Guide

## From 1.x to 2.0

Most apps need no changes. Check these points:

### SSL verification is on

Version 1 turned off SSL verification for Discord and Slack. It is now on. If you see `cURL error 60` on a local machine, fix PHP's CA bundle, or set this for local development only:

```env
ERROR_REPORTER_VERIFY_SSL=false
```

### Automatic reporting is on

Exceptions reported by Laravel are now sent automatically. If you added `ErrorReporter::report($e)` to your exception handler, you can remove it or keep it: the same exception is never sent twice. To turn automatic reporting off:

```env
ERROR_REPORTER_AUTO_REPORT=false
```

### Grouping is on

The same error (same class, file and line) is sent at most once every 5 minutes. To change it:

```env
ERROR_REPORTER_THROTTLE_SECONDS=60
# or
ERROR_REPORTER_THROTTLE_ENABLED=false
```

### Default ignore list

Authentication, authorization, validation, CSRF, "model not found", 404 and 405 exceptions are ignored by default. Edit `ignore` in the published config to change this.

### Published config

If you published `config/error-reporter.php`, new top-level options use their defaults automatically. To get Telegram, the generic webhook and the new channel options, re-publish and copy your settings over:

```bash
php artisan vendor:publish --tag=error-reporter-config --force
```

### Published email template

The old `error-template.blade.php` still works. If you turn on queueing, note that `$error->getException()` is `null` inside a queued report. Use `$error->getExceptionClass()`, `$error->getLocation()` and `$error->getTrace()` instead, as the new template does.

### `ChannelType` enum

`Msemeen\ErrorReporter\Enums\ChannelType` is now a class of constants. Replace `ChannelType::DISCORD->value` with `ChannelType::DISCORD`.

### Custom code calling channels directly

Channels now throw an exception when delivery fails. The reporter catches it. If you call `$channel->send()` yourself, wrap it in `try`/`catch`.
