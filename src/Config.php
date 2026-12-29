<?php

declare(strict_types=1);

namespace BipSimple;

readonly class Config
{
    public function __construct(
        public string $senderUser,
        public string $senderPass,
        public string $allowedIp = '127.0.0.1',
        public bool $trustProxy = false,
        public string $messageFile = './data/message.json',
    ) {}

    /**
     * Loads configuration with precedence:
     * 1. Process / Apache environment variables (getenv / $_ENV / $_SERVER)
     * 2. Optional .env file in $baseDir
     * 3. Optional config.php returning an associative array in $baseDir
     * 4. Built-in defaults
     */
    public static function load(string $baseDir): self
    {
        $fileConfig = self::loadPhpConfig($baseDir . DIRECTORY_SEPARATOR . 'config.php');
        $dotEnv = self::loadDotEnv($baseDir . DIRECTORY_SEPARATOR . '.env');

        $get = static function (string $key, ?string $default = null) use ($dotEnv, $fileConfig): ?string {
            $envVal = self::readEnv($key);
            if ($envVal !== null && $envVal !== '') {
                return $envVal;
            }
            if (array_key_exists($key, $dotEnv) && $dotEnv[$key] !== '') {
                return $dotEnv[$key];
            }
            if (array_key_exists($key, $fileConfig) && $fileConfig[$key] !== null && $fileConfig[$key] !== '') {
                $val = $fileConfig[$key];
                if (is_bool($val)) {
                    return $val ? 'true' : 'false';
                }
                return (string) $val;
            }
            return $default;
        };

        $senderUser = trim($get('SENDER_USER', '') ?? '');
        $senderPass = $get('SENDER_PASS', '') ?? '';

        if ($senderUser === '' || $senderPass === '') {
            throw new ConfigException('SENDER_USER and SENDER_PASS are required');
        }

        $allowedIp = trim($get('ALLOWED_IP', '127.0.0.1') ?? '127.0.0.1');
        if ($allowedIp === '') {
            $allowedIp = '127.0.0.1';
        }

        $trustProxy = self::parseBool($get('TRUST_PROXY'), false);

        $defaultMessageFile = $baseDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'message.json';
        $messageFile = trim($get('MESSAGE_FILE', $defaultMessageFile) ?? $defaultMessageFile);
        if ($messageFile === '') {
            $messageFile = $defaultMessageFile;
        } elseif (!self::isAbsolutePath($messageFile)) {
            if (str_starts_with($messageFile, './') || str_starts_with($messageFile, '.\\')) {
                $messageFile = substr($messageFile, 2);
            }
            $messageFile = $baseDir . DIRECTORY_SEPARATOR . $messageFile;
        }

        return new self(
            senderUser: $senderUser,
            senderPass: $senderPass,
            allowedIp: $allowedIp,
            trustProxy: $trustProxy,
            messageFile: $messageFile,
        );
    }

    private static function readEnv(string $key): ?string
    {
        $val = getenv($key);
        if (is_string($val)) {
            return $val;
        }
        if (isset($_ENV[$key]) && is_string($_ENV[$key])) {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
            return $_SERVER[$key];
        }
        // Apache mod_rewrite / SetEnv sometimes prefixes redirected env vars with REDIRECT_
        $redirectKey = 'REDIRECT_' . $key;
        if (isset($_SERVER[$redirectKey]) && is_string($_SERVER[$redirectKey])) {
            return $_SERVER[$redirectKey];
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadPhpConfig(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }
        $data = require $path;
        return is_array($data) ? $data : [];
    }

    /**
     * @return array<string, string>
     */
    private static function loadDotEnv(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $vars = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = trim(substr($trimmed, 7));
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            if ($key === '') {
                continue;
            }
            $value = trim(substr($trimmed, $eqPos + 1));
            $len = strlen($value);
            if ($len >= 2) {
                $first = $value[0];
                $last = $value[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }
            $vars[$key] = $value;
        }

        return $vars;
    }

    private static function parseBool(?string $raw, bool $fallback): bool
    {
        if ($raw === null) {
            return $fallback;
        }
        return match (strtolower(trim($raw))) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no' => false,
            default => $fallback,
        };
    }

    private static function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        if ($path[0] === '/' || $path[0] === '\\') {
            return true;
        }
        return (bool) preg_match('/^[A-Za-z]:[\\\\\/]/', $path);
    }
}
