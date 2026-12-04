<?php

namespace Msemeen\ErrorReporter\Channels;

use Msemeen\ErrorReporter\Support\ErrorMessage;
use Msemeen\ErrorReporter\Support\Text;

/**
 * Sends an HTML message through the Telegram Bot API.
 *
 * Config: bot_token, chat_id, thread_id, api_url.
 */
class TelegramChannel extends AbstractChannel
{
    const MESSAGE_LIMIT = 4096;

    public function send(ErrorMessage $errorMessage): void
    {
        $token = (string) $this->requireOption(['bot_token', 'token']);
        $base = rtrim((string) $this->option('api_url', 'https://api.telegram.org'), '/');

        $this->ensureSuccessful(
            $this->http()->post($base.'/bot'.$token.'/sendMessage', $this->buildPayload($errorMessage))
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(ErrorMessage $errorMessage): array
    {
        $payload = [
            'chat_id' => $this->requireOption('chat_id'),
            'text' => $this->buildText($errorMessage),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($threadId = $this->option(['thread_id', 'message_thread_id'])) {
            $payload['message_thread_id'] = $threadId;
        }

        return $payload;
    }

    protected function buildText(ErrorMessage $errorMessage): string
    {
        // Escaping can make text several times longer, so shrink the raw
        // parts until the escaped result fits. We never cut escaped HTML.
        for ($limit = 1200; $limit >= 75; $limit = intdiv($limit, 2)) {
            $lines = $this->buildLines($errorMessage, $limit);
            $text = implode("\n\n", $lines);

            if (Text::length($text) <= self::MESSAGE_LIMIT) {
                return $this->appendTrace($text, $errorMessage->getTrace());
            }
        }

        return '<b>'.$this->e(Text::limit($this->titleFor($errorMessage), 250)).'</b>';
    }

    /**
     * @return string[]
     */
    protected function buildLines(ErrorMessage $errorMessage, int $limit): array
    {
        $lines = ['<b>'.$this->e(Text::limit($this->titleFor($errorMessage), 250)).'</b>'];
        $message = trim((string) $errorMessage->getMessage());

        if ($message !== '') {
            $lines[] = $this->e(Text::limit($message, $limit));
        }

        if ($location = $errorMessage->getLocation()) {
            $lines[] = '<b>File:</b> <code>'.$this->e(Text::limit($location, 300)).'</code>';
        }

        $details = [];

        foreach ($errorMessage->getDetails() as $label => $value) {
            $details[] = '<b>'.$this->e(Text::limit((string) $label, 60)).':</b> '.$this->e(Text::limit($value, (int) ($limit / 6)));
        }

        if (! empty($details)) {
            $lines[] = implode("\n", $details);
        }

        return $lines;
    }

    protected function appendTrace(string $text, ?string $trace): string
    {
        if ($trace === null || $trace === '') {
            return $text;
        }

        $room = self::MESSAGE_LIMIT - Text::length($text) - 20;

        for ($size = $room; $size > 200; $size = (int) ($size * 0.7)) {
            $block = "\n\n<pre>".$this->e(Text::limit($trace, $size)).'</pre>';

            if (Text::length($text.$block) <= self::MESSAGE_LIMIT) {
                return $text.$block;
            }
        }

        return $text;
    }

    protected function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }
}
