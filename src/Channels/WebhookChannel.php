<?php

namespace Msemeen\ErrorReporter\Channels;

use Msemeen\ErrorReporter\Support\ErrorMessage;

/**
 * POSTs the whole report as JSON to any URL. Useful for your own services,
 * Zapier, n8n, Make, Microsoft Teams workflows, and so on.
 *
 * Config: url, secret, headers.
 *
 * When "secret" is set, the raw body is signed with HMAC-SHA256 and the
 * hex digest is sent in the X-Error-Reporter-Signature header.
 */
class WebhookChannel extends AbstractChannel
{
    const SIGNATURE_HEADER = 'X-Error-Reporter-Signature';

    public function send(ErrorMessage $errorMessage): void
    {
        $url = (string) $this->requireOption(['url', 'webhook_url', 'webhook']);
        $body = (string) json_encode(
            $this->buildPayload($errorMessage),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        $headers = [];

        foreach ((array) $this->option('headers', []) as $name => $value) {
            $headers[(string) $name] = (string) $value;
        }

        if ($secret = $this->option('secret')) {
            $headers[self::SIGNATURE_HEADER] = hash_hmac('sha256', $body, (string) $secret);
        }

        $this->ensureSuccessful(
            $this->http()
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($url)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(ErrorMessage $errorMessage): array
    {
        $payload = $errorMessage->toArray();

        // Keep these keys JSON objects ({}) even when empty, so typed consumers can rely on the shape.
        foreach (['context', 'meta'] as $key) {
            if (empty($payload[$key])) {
                $payload[$key] = new \stdClass();
            }
        }

        return $payload;
    }
}
