<?php

declare(strict_types=1);

namespace BipSimple;

use JsonException;

final class JsonStore
{
    public function __construct(
        private readonly string $path,
    ) {}

    /**
     * @throws NotFoundException
     * @throws StoreException
     */
    public function get(): Message
    {
        if (!is_file($this->path)) {
            throw new NotFoundException('no message yet');
        }

        $lockHandle = $this->openLockFile();
        try {
            if ($lockHandle !== null) {
                flock($lockHandle, LOCK_SH);
            }

            if (!is_file($this->path)) {
                throw new NotFoundException('no message yet');
            }

            $raw = @file_get_contents($this->path);
            if ($raw === false) {
                throw new StoreException('failed to read message file');
            }
        } finally {
            if ($lockHandle !== null) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new StoreException('failed to decode stored message: ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($decoded)) {
            throw new StoreException('stored message must be a JSON object');
        }

        return Message::fromStoredArray($decoded);
    }

    /**
     * @throws StoreException
     */
    public function save(Message $message): Message
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new StoreException('failed to create data directory');
        }

        try {
            $json = json_encode(
                $message->toArray(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . "\n";
        } catch (JsonException $e) {
            throw new StoreException('failed to encode message: ' . $e->getMessage(), 0, $e);
        }

        $lockHandle = $this->openLockFile(createDir: false);
        if ($lockHandle === null) {
            throw new StoreException('failed to open lock file');
        }

        $tmpPath = null;
        try {
            if (!flock($lockHandle, LOCK_EX)) {
                throw new StoreException('failed to acquire write lock');
            }

            $tmp = @tempnam($dir, '.message-');
            if ($tmp === false) {
                throw new StoreException('failed to create temporary file');
            }
            $tmpPath = $tmp;

            $fh = @fopen($tmpPath, 'wb');
            if ($fh === false) {
                throw new StoreException('failed to open temporary file');
            }

            try {
                $written = fwrite($fh, $json);
                if ($written === false || $written !== strlen($json)) {
                    throw new StoreException('failed to write temporary file');
                }
                if (!fflush($fh)) {
                    throw new StoreException('failed to flush temporary file');
                }
                if (function_exists('fsync')) {
                    @fsync($fh);
                }
            } finally {
                fclose($fh);
            }

            @chmod($tmpPath, 0644);

            if (!@rename($tmpPath, $this->path)) {
                // Fallback for filesystems where rename over existing file fails
                if (!@copy($tmpPath, $this->path)) {
                    throw new StoreException('failed to replace message file');
                }
                @unlink($tmpPath);
            }

            $tmpPath = null;
            return $message;
        } finally {
            if ($tmpPath !== null && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * @return resource|null
     */
    private function openLockFile(bool $createDir = false)
    {
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            if (!$createDir) {
                return null;
            }
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return null;
            }
        }

        $lockPath = $this->path . '.lock';
        $handle = @fopen($lockPath, 'c+');
        return $handle === false ? null : $handle;
    }
}
