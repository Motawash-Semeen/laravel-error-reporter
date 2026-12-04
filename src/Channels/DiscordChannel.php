<?php

namespace Msemeen\ErrorReporter\Channels;

use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Support\Text;

/**
 * Posts a rich embed to a Discord webhook, with the stack trace attached
 * as stacktrace.txt.
 *
 * Config: webhook_url, username, avatar_url, mention, thread_id, attach_trace.
 */
class DiscordChannel extends AbstractChannel
{
    // Discord limits (we stay below the 6000-character embed total).
    const TITLE_LIMIT = 256;
    const DESCRIPTION_LIMIT = 1800;
    const FIELD_NAME_LIMIT = 64;
    const FIELD_VALUE_LIMIT = 200;
    const MAX_FIELDS = 10;
    const CONTENT_LIMIT = 2000;

    public function send(ErrorMessage $errorMessage): void
    {
        $url = $this->webhookUrl();
        $payload = $this->buildPayload($errorMessage);
        $trace = $errorMessage->getTrace();

        if ($trace !== null && $trace !== '' && $this->boolOption('attach_trace', true)) {
            $response = $this->http()
                ->attach('files[0]', $trace, 'stacktrace.txt')
                ->post($url, ['payload_json' => json_encode($payload)]);
        } else {
            $response = $this->http()->post($url, $payload);
        }

        $this->ensureSuccessful($response);
    }

    protected function webhookUrl(): string
    {
        $url = (string) $this->requireOption(['webhook_url', 'webhook', 'url']);
        $threadId = $this->option('thread_id');

        if ($threadId !== null) {
            $url .= (strpos($url, '?') === false ? '?' : '&').'thread_id='.rawurlencode((string) $threadId);
        }

        return $url;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(ErrorMessage $errorMessage): array
    {
        $embed = [
            'title' => Text::limit($this->titleFor($errorMessage), self::TITLE_LIMIT),
            'description' => $this->buildDescription($errorMessage),
            'color' => hexdec(ltrim($this->colorFor($errorMessage), '#')),
            'fields' => $this->buildFields($errorMessage),
            'footer' => ['text' => Text::limit($this->applicationName($errorMessage), 100)],
            'timestamp' => $errorMessage->getOccurredAt(),
        ];

        if (empty($embed['fields'])) {
            unset($embed['fields']);
        }

        $payload = [
            'username' => Text::limit((string) $this->option('username', 'Error Reporter'), 80),
            'embeds' => [$embed],
        ];

        if ($avatar = $this->option('avatar_url')) {
            $payload['avatar_url'] = $avatar;
        }

        if ($mention = $this->option('mention')) {
            $payload['content'] = Text::limit((string) $mention, self::CONTENT_LIMIT);
        }

        return $payload;
    }

    protected function buildDescription(ErrorMessage $errorMessage): string
    {
        $parts = [];
        $message = trim((string) $errorMessage->getMessage());

        if ($message !== '') {
            $parts[] = Text::limit($message, 1200);
        }

        if ($location = $errorMessage->getLocation()) {
            $parts[] = '**File:** `'.Text::limit(str_replace('`', "'", $location), 300).'`';
        }

        foreach ($errorMessage->getPrevious() as $previous) {
            $parts[] = '**Caused by:** `'.$previous['class'].'` '.Text::limit($previous['message'], 150);
            break; // first cause is enough for the embed; the rest is in the trace
        }

        return Text::limit(implode("\n\n", $parts), self::DESCRIPTION_LIMIT);
    }

    /**
     * @return array<int, array{name: string, value: string, inline: bool}>
     */
    protected function buildFields(ErrorMessage $errorMessage): array
    {
        $fields = [];

        foreach ($errorMessage->getDetails() as $label => $value) {
            if (count($fields) >= self::MAX_FIELDS) {
                break;
            }

            $value = trim($value);

            $fields[] = [
                'name' => Text::limit((string) $label, self::FIELD_NAME_LIMIT),
                'value' => Text::limit($value === '' ? '-' : $value, self::FIELD_VALUE_LIMIT),
                'inline' => Text::length($value) <= 40,
            ];
        }

        return $fields;
    }
}
