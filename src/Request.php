<?php

declare(strict_types=1);

namespace BipSimple;

readonly class Request
{
    /**
     * @param array<string, string> $headers Lowercased header names -> values
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $headers = [],
        public string $remoteAddr = '',
        public string $body = '',
        public bool $bodyTooLarge = false,
        public ?string $phpAuthUser = null,
        public ?string $phpAuthPass = null,
    ) {}

    public static function fromGlobals(int $maxBodyBytes = 16384): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $rawPath = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($rawPath) ? $rawPath : '/';

        // Support deployment in a subdirectory (e.g. /bip/index.php -> strip /bip prefix)
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (str_ends_with($scriptName, '/index.php')) {
            $baseDir = rtrim(dirname($scriptName), '/');
            if ($baseDir !== '' && $baseDir !== '.') {
                if ($path === $baseDir) {
                    $path = '/';
                } elseif (str_starts_with($path, $baseDir . '/')) {
                    $path = substr($path, strlen($baseDir));
                }
            }
        }

        if ($path === '' || $path === '/index.php') {
            $path = '/';
        }

        $headers = self::collectHeaders();
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        $body = '';
        $bodyTooLarge = false;
        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $contentLength = $_SERVER['CONTENT_LENGTH'] ?? ($headers['content-length'] ?? null);
            if ($contentLength !== null && is_numeric($contentLength) && (int) $contentLength > $maxBodyBytes) {
                $bodyTooLarge = true;
            } else {
                $stream = fopen('php://input', 'rb');
                if ($stream !== false) {
                    $chunk = stream_get_contents($stream, $maxBodyBytes + 1);
                    fclose($stream);
                    if (is_string($chunk)) {
                        if (strlen($chunk) > $maxBodyBytes) {
                            $bodyTooLarge = true;
                        } else {
                            $body = $chunk;
                        }
                    }
                }
            }
        }

        $phpAuthUser = isset($_SERVER['PHP_AUTH_USER']) && is_string($_SERVER['PHP_AUTH_USER'])
            ? $_SERVER['PHP_AUTH_USER']
            : null;
        $phpAuthPass = isset($_SERVER['PHP_AUTH_PW']) && is_string($_SERVER['PHP_AUTH_PW'])
            ? $_SERVER['PHP_AUTH_PW']
            : null;

        return new self(
            method: $method,
            path: $path,
            headers: $headers,
            remoteAddr: $remoteAddr,
            body: $body,
            bodyTooLarge: $bodyTooLarge,
            phpAuthUser: $phpAuthUser,
            phpAuthPass: $phpAuthPass,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Extracts HTTP Basic Auth credentials from PHP_AUTH_* or Authorization header.
     *
     * @return array{0: string, 1: string}|null
     */
    public function basicAuth(): ?array
    {
        if ($this->phpAuthUser !== null) {
            return [$this->phpAuthUser, $this->phpAuthPass ?? ''];
        }

        $authHeader = $this->header('authorization');
        if ($authHeader === null) {
            return null;
        }

        $trimmed = trim($authHeader);
        if (!str_starts_with(strtolower($trimmed), 'basic ')) {
            return null;
        }

        $encoded = trim(substr($trimmed, 6));
        if ($encoded === '') {
            return null;
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            return null;
        }

        $colonPos = strpos($decoded, ':');
        if ($colonPos === false) {
            return null;
        }

        return [
            substr($decoded, 0, $colonPos),
            substr($decoded, $colonPos + 1),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function collectHeaders(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $rawHeaders = getallheaders();
            if (is_array($rawHeaders)) {
                foreach ($rawHeaders as $k => $v) {
                    if (is_string($k) && is_string($v)) {
                        $headers[strtolower($k)] = $v;
                    }
                }
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] ??= $value;
            }
        }

        // Apache CGI/FastCGI/PHP-FPM often places Authorization in REDIRECT_HTTP_AUTHORIZATION
        if (!isset($headers['authorization'])) {
            foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $authKey) {
                if (isset($_SERVER[$authKey]) && is_string($_SERVER[$authKey]) && $_SERVER[$authKey] !== '') {
                    $headers['authorization'] = $_SERVER[$authKey];
                    break;
                }
            }
        }

        return $headers;
    }
}
