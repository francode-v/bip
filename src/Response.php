<?php

declare(strict_types=1);

namespace BipSimple;

use JsonException;

readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers = [],
    ) {}

    /**
     * @param array<string, string> $extraHeaders
     */
    public static function json(int $status, mixed $data, array $extraHeaders = []): self
    {
        try {
            $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $encoded = '{"error":"json encoding failed"}';
            $status = 500;
        }

        return new self(
            status: $status,
            body: $encoded . "\n",
            headers: array_merge(['Content-Type' => 'application/json; charset=utf-8'], $extraHeaders),
        );
    }

    /**
     * @param array<string, string> $extraHeaders
     */
    public static function error(int $status, string $message, array $extraHeaders = []): self
    {
        return self::json($status, ['error' => $message], $extraHeaders);
    }

    /**
     * @param array<string, string> $extraHeaders
     */
    public static function html(int $status, string $html, array $extraHeaders = []): self
    {
        return new self(
            status: $status,
            body: $html,
            headers: array_merge(['Content-Type' => 'text/html; charset=utf-8'], $extraHeaders),
        );
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo $this->body;
    }
}
