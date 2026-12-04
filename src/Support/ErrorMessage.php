<?php

namespace Msemeen\ErrorReporter\Support;

use Throwable;

/**
 * One report: a message, an optional exception and extra details.
 *
 * All exception data is copied into plain values when the message is made,
 * so the message can be queued and still render the same way.
 */
class ErrorMessage
{
    /** @var Throwable|null */
    protected $exception;

    /** @var string|null */
    protected $message;

    /** @var string|null */
    protected $title;

    /** @var string */
    protected $level = 'error';

    /** @var string|null */
    protected $exceptionClass;

    /** @var string|null */
    protected $file;

    /** @var int|null */
    protected $line;

    /** @var int|string|null */
    protected $code;

    /** @var string|null */
    protected $trace;

    /** @var array<int, array{class: string, message: string, location: string}> */
    protected $previous = [];

    /** @var array<string, mixed> */
    protected $context = [];

    /** @var array<string, mixed> */
    protected $meta = [];

    /** @var string */
    protected $occurredAt;

    /**
     * Kept for backwards compatibility. Prefer fromException() / fromMessage().
     */
    public function __construct(?Throwable $exception = null, ?string $message = null, ?string $title = null)
    {
        $this->occurredAt = date(DATE_ATOM);
        $this->message = $message;
        $this->title = $title;

        if ($exception !== null) {
            $this->exception = $exception;
            $this->captureException($exception);

            if ($this->message === null || $this->message === '') {
                $this->message = $exception->getMessage();
            }

            if ($this->title === null || $this->title === '') {
                $this->title = get_class($exception);
            }
        }
    }

    public static function fromException(Throwable $exception, ?string $title = null): self
    {
        return new static($exception, null, $title);
    }

    public static function fromMessage(string $message, ?string $title = null): self
    {
        return new static(null, $message, $title);
    }

    protected function captureException(Throwable $exception, int $maxTraceLength = 20000): void
    {
        $this->exceptionClass = get_class($exception);
        $this->file = $exception->getFile();
        $this->line = $exception->getLine();
        $this->code = $exception->getCode();
        $this->trace = Text::limit($exception->getTraceAsString(), $maxTraceLength);
        $this->previous = [];

        $previous = $exception->getPrevious();
        $depth = 0;

        while ($previous !== null && $depth < 5) {
            $this->previous[] = [
                'class' => get_class($previous),
                'message' => Text::limit($previous->getMessage(), 1000),
                'location' => $previous->getFile().':'.$previous->getLine(),
            ];
            $previous = $previous->getPrevious();
            $depth++;
        }
    }

    // ------------------------------------------------------------------
    // Getters
    // ------------------------------------------------------------------

    /**
     * The original exception. Null when the message came from a queue.
     */
    public function getException(): ?Throwable
    {
        return $this->exception;
    }

    public function hasException(): bool
    {
        return $this->exceptionClass !== null;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getLevel(): string
    {
        return $this->level;
    }

    public function getExceptionClass(): ?string
    {
        return $this->exceptionClass;
    }

    public function getFile(): ?string
    {
        return $this->file;
    }

    public function getLine(): ?int
    {
        return $this->line;
    }

    /**
     * "path/to/file.php:42", or null for plain messages.
     */
    public function getLocation(): ?string
    {
        if ($this->file === null || $this->file === '') {
            return null;
        }

        return $this->file.($this->line ? ':'.$this->line : '');
    }

    /**
     * @return int|string|null
     */
    public function getCode()
    {
        return $this->code;
    }

    public function getTrace(): ?string
    {
        return $this->trace;
    }

    /**
     * @return array<int, array{class: string, message: string, location: string}>
     */
    public function getPrevious(): array
    {
        return $this->previous;
    }

    /**
     * Context you added with addContext() / withContext().
     *
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Details collected by the reporter (environment, URL, user...).
     *
     * @return array<string, mixed>
     */
    public function getMeta(): array
    {
        return $this->meta;
    }

    public function getOccurredAt(): string
    {
        return $this->occurredAt;
    }

    /**
     * Meta and context as "Label" => "printable value", ready to display.
     *
     * @return array<string, string>
     */
    public function getDetails(): array
    {
        $details = [];

        foreach ($this->meta as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $details[$this->labelFor((string) $key)] = Text::stringify($value);
        }

        if ($this->exceptionClass !== null) {
            $details['Exception'] = $this->exceptionClass;

            if ($this->code !== null && $this->code !== 0 && $this->code !== '0' && $this->code !== '') {
                $details['Code'] = (string) $this->code;
            }
        }

        foreach ($this->context as $key => $value) {
            $details[$this->labelFor((string) $key)] = Text::stringify($value);
        }

        return $details;
    }

    /**
     * Stable fingerprint used to group repeats of the same error.
     */
    public function getSignature(): string
    {
        if ($this->exceptionClass !== null) {
            return sha1($this->exceptionClass.'|'.$this->file.'|'.$this->line);
        }

        return sha1('message|'.$this->title.'|'.$this->message);
    }

    // ------------------------------------------------------------------
    // Setters (fluent)
    // ------------------------------------------------------------------

    /**
     * @return $this
     */
    public function setTitle(?string $title)
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @return $this
     */
    public function setMessage(?string $message)
    {
        $this->message = $message;

        return $this;
    }

    /**
     * @param  string  $level  emergency, alert, critical, error, warning, notice, info or debug
     * @return $this
     */
    public function setLevel(string $level)
    {
        $this->level = strtolower($level);

        return $this;
    }

    /**
     * @param  mixed  $value
     * @return $this
     */
    public function addContext(string $key, $value)
    {
        $this->context[$key] = $value;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return $this
     */
    public function withContext(array $context)
    {
        foreach ($context as $key => $value) {
            $this->context[(string) $key] = $value;
        }

        return $this;
    }

    /**
     * @param  mixed  $value
     * @return $this
     */
    public function addMeta(string $key, $value)
    {
        $this->meta[$key] = $value;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return $this
     */
    public function withMeta(array $meta)
    {
        foreach ($meta as $key => $value) {
            $this->meta[(string) $key] = $value;
        }

        return $this;
    }

    /**
     * Cut the stored stack trace down to $length characters.
     *
     * @return $this
     */
    public function limitTrace(int $length)
    {
        if ($this->trace !== null) {
            $this->trace = Text::limit($this->trace, $length);
        }

        return $this;
    }

    /**
     * Strip the project root from file paths so they are short and don't
     * expose the server layout.
     *
     * @return $this
     */
    public function relativizePaths(string $basePath)
    {
        $basePath = rtrim($basePath, '\\/');

        if ($basePath === '') {
            return $this;
        }

        $prefixes = [$basePath.DIRECTORY_SEPARATOR, $basePath.'/', $basePath.'\\'];

        if ($this->file !== null) {
            $this->file = str_replace($prefixes, '', $this->file);
        }

        if ($this->trace !== null) {
            $this->trace = str_replace($prefixes, '', $this->trace);
        }

        foreach ($this->previous as $i => $previous) {
            $this->previous[$i]['location'] = str_replace($prefixes, '', $previous['location']);
        }

        return $this;
    }

    /**
     * A copy without the live exception object, safe to serialize.
     *
     * @return static
     */
    public function withoutException()
    {
        $copy = clone $this;
        $copy->exception = null;

        return $copy;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'level' => $this->level,
            'exception' => $this->exceptionClass === null ? null : [
                'class' => $this->exceptionClass,
                'code' => $this->code,
                'file' => $this->file,
                'line' => $this->line,
                'trace' => $this->trace,
                'previous' => $this->previous,
            ],
            'context' => $this->context,
            'meta' => $this->meta,
            'signature' => $this->getSignature(),
            'occurred_at' => $this->occurredAt,
        ];
    }

    protected function labelFor(string $key): string
    {
        $known = [
            'environment' => 'Environment',
            'application' => 'Application',
            'hostname' => 'Hostname',
            'url' => 'URL',
            'method' => 'Method',
            'ip' => 'IP',
            'user_id' => 'User ID',
            'command' => 'Command',
            'repeated' => 'Repeated',
        ];

        if (isset($known[$key])) {
            return $known[$key];
        }

        return ucwords(str_replace(['_', '-'], ' ', $key));
    }
}
