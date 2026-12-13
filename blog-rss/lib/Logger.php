<?php

class Logger
{
    private string $logDir;
    private int $maxSize;

    public function __construct(string $logDir, int $maxSize = 10485760)
    {
        $this->logDir = rtrim($logDir, DIRECTORY_SEPARATOR);
        $this->maxSize = $maxSize;
        if (!is_dir($this->logDir)) {
            mkdir($this->logDir, 0775, true);
        }
    }

    public function info(string $file, string $message): void
    {
        $this->write($file, 'INFO', $message);
    }

    public function error(string $file, string $message): void
    {
        $this->write($file, 'ERROR', $message);
    }

    public function factCheck(array $article, array $result): void
    {
        $title = $article['title'] ?? '[no-title]';
        $link = $article['link'] ?? '[no-link]';
        $errors = implode('; ', $result['errors'] ?? []);
        $message = sprintf('BLOCKED: "%s" (%s) -> %s', $title, $link, $errors);
        $this->write('fact-check.log', 'FACT', $message);
    }

    private function write(string $file, string $level, string $message): void
    {
        $path = $this->logDir . DIRECTORY_SEPARATOR . $file;
        $this->rotateIfNeeded($path);
        $line = sprintf('[%s] %s: %s%s', date('Y-m-d H:i:s'), $level, $message, PHP_EOL);
        file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }

    private function rotateIfNeeded(string $path): void
    {
        if (is_file($path) && filesize($path) >= $this->maxSize) {
            $timestamp = date('Ymd_His');
            $rotated = $path . '.' . $timestamp;
            rename($path, $rotated);
        }
    }
}
