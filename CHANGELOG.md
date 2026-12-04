# Changelog

All notable changes to this project are documented here.

## 2.0.1 - 2026-12-05

### Added
- `ERROR_REPORTER_TELEGRAM_API_URL` to use a self-hosted Telegram Bot API server or a proxy.

### Fixed
- The webhook channel now sends empty `context` and `meta` as JSON objects (`{}`) instead of arrays (`[]`).

## 2.0.0 - 2026-12-05

### Added
- Support for **Laravel 13**, and PHP 7.3 to 8.5 (Laravel 8 to 13).
- **Automatic reporting** through Laravel's exception handler (`auto_report`). No handler changes needed.
- **Telegram** and generic **webhook** channels (signed with HMAC-SHA256 when `secret` is set).
- **Smart grouping**: the same error is sent once per `throttle.seconds`, and the repeat count is added to the next report.
- **Queue support** (`queue.enabled`), which falls back to sending right away if dispatching fails.
- `ignore` config list, plus `ErrorReporter::ignore()`, `ignoreExceptions()` and `filter()`.
- `environments` setting to report only in chosen environments.
- Context per report (`report($e, [...])` or a callback) and for every report (`ErrorReporter::context()`).
- Automatic details: environment, app name, URL, HTTP method, user ID, artisan command, hostname, and the "caused by" chain.
- Custom drivers with `ErrorReporter::extend()`. Several channels of one type through the `driver` key.
- `php artisan error-reporter:test` command.
- `ErrorReporter::enable()`, `disable()`, `deliver()`, `dispatch()`, `prepare()`, `enabledChannelNames()`.
- Discord: rich embeds, mentions, forum thread support, avatar.
- Slack: Block Kit layout, `channel`, `mention`, `icon_url`.
- Email: plain-text part, `from`, `from_name`, `subject`, `mailer`, several recipients.
- Global HTTP options: `timeout`, `connect_timeout`, `verify_ssl`, `proxy`.

### Changed
- **SSL verification is now on** for all HTTP channels (it was off for Discord and Slack). Set `ERROR_REPORTER_VERIFY_SSL=false` only for local development.
- HTTP channels use Laravel's HTTP client, so `Http::fake()` works in your tests.
- A failing channel never throws or stops other channels. Failures are logged with the `[error-reporter]` prefix.
- A channel with a broken config no longer breaks app boot. It is logged and skipped.
- `report()` and `send()` now return `bool`.
- Long text is cut without breaking multibyte (UTF-8) characters.
- Discord stack traces are attached from memory (no temp file or leaked file handle).
- File paths are shown relative to the project root (`relative_paths`).
- `Enums\ChannelType` is now a class of constants so it works on PHP < 8.1.
- `InvalidChannelException` now extends `InvalidArgumentException`.

### Fixed
- `ERROR_REPORTER_EMAIL_FROM`, `ERROR_REPORTER_EMAIL_SUBJECT` and `ERROR_REPORTER_SLACK_CHANNEL` were documented but ignored.
- The `webhook` config key from the README now works next to `webhook_url`.
- The email template was rendered as Markdown by the unused mailable.
- The composer constraint `^12.0|^12.1` duplicate.

## 1.1 and earlier

Initial releases with Discord, Slack and Email channels.
