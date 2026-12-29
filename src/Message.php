<?php

declare(strict_types=1);

namespace BipSimple;

use JsonSerializable;

readonly class Message implements JsonSerializable
{
    public function __construct(
        public Priority $priority,
        public string $title,
        public string $body,
        public int $createdAt,
        public string $target,
    ) {}

    /**
     * Normalizes and validates raw input fields from an API request.
     *
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public static function fromInput(array $input, ?int $createdAt = null): self
    {
        $title = self::extractString($input, 'title');
        $body = self::extractString($input, 'body');
        $target = self::extractString($input, 'target');
        $priorityRaw = self::extractString($input, 'priority');

        $title = self::trimUtf8($title);
        $body = self::trimUtf8($body);
        $target = self::trimUtf8($target);

        if ($target === '') {
            $target = 'Todos';
        }
        if (self::utf8Length($target) > 80) {
            throw new ValidationException('validation error: target max 80 chars');
        }
        if ($title === '' || self::utf8Length($title) > 120) {
            throw new ValidationException('validation error: title is required (max 120 chars)');
        }
        if ($body === '' || self::utf8Length($body) > 1000) {
            throw new ValidationException('validation error: body is required (max 1000 chars)');
        }

        if ($priorityRaw === '') {
            $priority = Priority::Normal;
        } else {
            $priority = Priority::tryFrom($priorityRaw);
            if ($priority === null) {
                throw new ValidationException('validation error: invalid priority');
            }
        }

        return new self(
            priority: $priority,
            title: $title,
            body: $body,
            createdAt: $createdAt ?? time(),
            target: $target,
        );
    }

    /**
     * Hydrates a persisted message from decoded JSON data.
     *
     * @param array<string, mixed> $data
     * @throws StoreException
     */
    public static function fromStoredArray(array $data): self
    {
        $priorityRaw = is_string($data['priority'] ?? null) ? $data['priority'] : '';
        $priority = Priority::tryFrom($priorityRaw);
        if ($priority === null) {
            throw new StoreException('invalid priority in stored message');
        }

        if (!is_string($data['title'] ?? null) || !is_string($data['body'] ?? null) || !is_string($data['target'] ?? null)) {
            throw new StoreException('invalid fields in stored message');
        }

        $createdAt = $data['created_at'] ?? null;
        if (!is_int($createdAt)) {
            throw new StoreException('invalid created_at in stored message');
        }

        return new self(
            priority: $priority,
            title: $data['title'],
            body: $data['body'],
            createdAt: $createdAt,
            target: $data['target'],
        );
    }

    /**
     * @return array{priority: string, title: string, body: string, created_at: int, target: string}
     */
    public function toArray(): array
    {
        return [
            'priority' => $this->priority->value,
            'title' => $this->title,
            'body' => $this->body,
            'created_at' => $this->createdAt,
            'target' => $this->target,
        ];
    }

    /**
     * @return array{priority: string, title: string, body: string, created_at: int, target: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function extractString(array $input, string $key): string
    {
        if (!array_key_exists($key, $input) || $input[$key] === null) {
            return '';
        }
        if (!is_string($input[$key])) {
            throw new ValidationException("validation error: {$key} must be a string");
        }
        return $input[$key];
    }

    private static function trimUtf8(string $value): string
    {
        if (function_exists('mb_trim')) {
            return mb_trim($value);
        }
        return trim($value);
    }

    private static function utf8Length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value);
        return $count === false ? strlen($value) : $count;
    }
}
