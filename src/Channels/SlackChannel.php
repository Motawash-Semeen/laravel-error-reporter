<?php

namespace Msemeen\ErrorReporter\Channels;

use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Support\Text;

/**
 * Posts a Block Kit message to a Slack incoming webhook.
 *
 * Config: webhook_url, username, icon_emoji, icon_url, channel, mention.
 */
class SlackChannel extends AbstractChannel
{
    const HEADER_LIMIT = 150;
    const SECTION_LIMIT = 2900;
    const FIELD_LIMIT = 1900;
    const MAX_FIELDS = 10;
    const TRACE_LIMIT = 2800;

    public function send(ErrorMessage $errorMessage): void
    {
        $url = (string) $this->requireOption(['webhook_url', 'webhook', 'url']);

        $this->ensureSuccessful(
            $this->http()->post($url, $this->buildPayload($errorMessage))
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(ErrorMessage $errorMessage): array
    {
        $title = $this->titleFor($errorMessage);
        $fallback = $title;

        if ($message = trim((string) $errorMessage->getMessage())) {
            $fallback .= ': '.$message;
        }

        $text = $this->escape(Text::limit($fallback, 300));

        if ($mention = $this->option('mention')) {
            $text = $mention.' '.$text;
        }

        $payload = [
            'text' => $text,
            'attachments' => [
                [
                    'color' => $this->colorFor($errorMessage),
                    'blocks' => $this->buildBlocks($errorMessage),
                ],
            ],
        ];

        if ($username = $this->option('username')) {
            $payload['username'] = $username;
        }

        if ($iconUrl = $this->option('icon_url')) {
            $payload['icon_url'] = $iconUrl;
        } elseif ($icon = $this->option(['icon_emoji', 'icon'])) {
            $payload['icon_emoji'] = $icon;
        }

        if ($channel = $this->option('channel')) {
            $payload['channel'] = $channel;
        }

        return $payload;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildBlocks(ErrorMessage $errorMessage): array
    {
        $blocks = [[
            'type' => 'header',
            'text' => [
                'type' => 'plain_text',
                'text' => Text::limit($this->titleFor($errorMessage), self::HEADER_LIMIT),
                'emoji' => true,
            ],
        ]];

        $body = [];
        $message = trim((string) $errorMessage->getMessage());

        if ($message !== '') {
            $body[] = $this->escape(Text::limit($message, 2000));
        }

        if ($location = $errorMessage->getLocation()) {
            $body[] = '*File:* `'.$this->escape(str_replace('`', "'", $location)).'`';
        }

        foreach ($errorMessage->getPrevious() as $previous) {
            $body[] = '*Caused by:* `'.$this->escape($previous['class']).'` '.$this->escape(Text::limit($previous['message'], 200));
            break;
        }

        if (! empty($body)) {
            $blocks[] = [
                'type' => 'section',
                'text' => ['type' => 'mrkdwn', 'text' => Text::limit(implode("\n", $body), self::SECTION_LIMIT)],
            ];
        }

        $fields = [];

        foreach ($errorMessage->getDetails() as $label => $value) {
            if (count($fields) >= self::MAX_FIELDS) {
                break;
            }

            $fields[] = [
                'type' => 'mrkdwn',
                'text' => Text::limit('*'.$this->escape((string) $label)."*\n".$this->escape($value), self::FIELD_LIMIT),
            ];
        }

        if (! empty($fields)) {
            $blocks[] = ['type' => 'section', 'fields' => $fields];
        }

        $trace = $errorMessage->getTrace();

        if ($trace !== null && $trace !== '') {
            $blocks[] = [
                'type' => 'section',
                'text' => [
                    'type' => 'mrkdwn',
                    'text' => "```".str_replace('```', "'''", Text::limit($trace, self::TRACE_LIMIT))."```",
                ],
            ];
        }

        $blocks[] = [
            'type' => 'context',
            'elements' => [[
                'type' => 'mrkdwn',
                'text' => $this->escape(Text::limit($this->applicationName($errorMessage), 100)).' | '.$errorMessage->getOccurredAt(),
            ]],
        ];

        return $blocks;
    }

    /**
     * Slack needs &, < and > escaped in mrkdwn text.
     */
    protected function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
