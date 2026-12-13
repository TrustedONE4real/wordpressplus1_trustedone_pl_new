<?php

class Cache
{
    private string $cacheDir;

    public function __construct(string $cacheDir)
    {
        $this->cacheDir = rtrim($cacheDir, DIRECTORY_SEPARATOR);
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0775, true);
        }
    }

    public function get(string $key): mixed
    {
        $path = $this->getFilePath($key);
        if (!is_file($path)) {
            return false;
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            return false;
        }

        $payload = json_decode($contents, true);
        if (!is_array($payload) || !isset($payload['expires'])) {
            return false;
        }

        if ($payload['expires'] < time()) {
            $this->delete($key);
            return false;
        }

        return $payload['data'] ?? false;
    }

    public function set(string $key, mixed $value, int $ttl = 3600): void
    {
        $path = $this->getFilePath($key);
        $payload = [
            'data' => $value,
            'expires' => time() + $ttl,
        ];

        $handle = fopen($path, 'c+');
        if (!$handle) {
            throw new RuntimeException('Unable to write cache file: ' . $path);
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire cache lock: ' . $path);
            }
            ftruncate($handle, 0);
            fwrite($handle, json_encode($payload, JSON_UNESCAPED_UNICODE));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    public function delete(string $key): void
    {
        $path = $this->getFilePath($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function clear(): void
    {
        foreach (glob($this->cacheDir . DIRECTORY_SEPARATOR . '*.cache') as $file) {
            @unlink($file);
        }
    }

    private function getFilePath(string $key): string
    {
        $safeKey = md5($key);
        return $this->cacheDir . DIRECTORY_SEPARATOR . $safeKey . '.cache';
    }
}
