<?php
declare(strict_types=1);

final class Limiter
{
    public function __construct(
        private string $path,
        private int $maxPerHour
    ) {
        if (!is_dir($this->path)) {
            mkdir($this->path, 0700, true);
        }
    }

    public function check(string $ip): bool
    {
        if ($ip === '') return true;

        $key  = hash('sha256', $ip);
        $file = $this->path . '/' . $key;
        $now  = time();
        $cutoff = $now - 3600;

        $timestamps = [];
        if (file_exists($file)) {
            $raw = (string) @file_get_contents($file);
            foreach (explode("\n", $raw) as $line) {
                $t = (int) trim($line);
                if ($t > $cutoff) $timestamps[] = $t;
            }
        }

        if (count($timestamps) >= $this->maxPerHour) {
            return false;
        }

        $timestamps[] = $now;
        @file_put_contents($file, implode("\n", $timestamps), LOCK_EX);
        @chmod($file, 0600);
        return true;
    }

    public function cleanup(): int
    {
        $count = 0;
        $cutoff = time() - 3600;
        foreach (glob($this->path . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                if (@unlink($file)) $count++;
            }
        }
        return $count;
    }
}
