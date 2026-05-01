<?php
declare(strict_types=1);

final class Storage
{
    private const ID_REGEX = '/^[A-Za-z0-9_-]{20,30}$/';

    public function __construct(
        private string $path,
        private int $maxBytes,
        private int $maxTotal = 0
    ) {
        if (!is_dir($this->path)) {
            mkdir($this->path, 0700, true);
        }
    }

    public function create(array $data, int $ttl, int $views): string
    {
        if ($this->maxTotal > 0 && $this->countActive() >= $this->maxTotal) {
            throw new RuntimeException('Capacidad temporal alcanzada. Intenta más tarde.');
        }

        $payload = [
            'ct'   => (string) $data['ct'],
            'iv'   => (string) $data['iv'],
            'exp'  => time() + $ttl,
            'left' => $views,
            'pw'   => !empty($data['pw']) ? 1 : 0,
            'ah'   => (string) ($data['ah'] ?? ''),
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > $this->maxBytes) {
            throw new RuntimeException('Payload inválido o demasiado grande.');
        }

        // Reintentos por colisión (extremadamente improbable).
        for ($i = 0; $i < 5; $i++) {
            $id = $this->generateId();
            $file = $this->fileFor($id);
            if (file_exists($file)) continue;

            $tmp = $file . '.tmp';
            if (file_put_contents($tmp, $json, LOCK_EX) === false) {
                throw new RuntimeException('No se pudo escribir.');
            }
            if (!rename($tmp, $file)) {
                @unlink($tmp);
                throw new RuntimeException('No se pudo guardar.');
            }
            chmod($file, 0600);
            return $id;
        }
        throw new RuntimeException('No se pudo generar un ID único.');
    }

    /**
     * Devuelve metadatos sin consumir lecturas.
     */
    public function peek(string $id): ?array
    {
        if (!preg_match(self::ID_REGEX, $id)) return null;
        $file = $this->fileFor($id);
        if (!file_exists($file)) return null;

        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
            @unlink($file);
            return null;
        }

        return ['pw' => (int) ($data['pw'] ?? 0)];
    }

    /**
     * Lee y consume (decrementa lecturas; elimina si llega a 0).
     */
    public function fetch(string $id): ?array
    {
        if (!preg_match(self::ID_REGEX, $id)) return null;
        $file = $this->fileFor($id);
        if (!file_exists($file)) return null;

        $fp = fopen($file, 'r+');
        if (!$fp) return null;

        try {
            if (!flock($fp, LOCK_EX)) return null;

            $contents = stream_get_contents($fp);
            $data = json_decode((string) $contents, true);

            if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
                $this->wipeAndDelete($fp, $file);
                return null;
            }

            $data['left'] = (int) $data['left'] - 1;

            $result = [
                'ct' => $data['ct'],
                'iv' => $data['iv'],
                'pw' => (int) ($data['pw'] ?? 0),
            ];

            if ($data['left'] <= 0) {
                $this->wipeAndDelete($fp, $file);
            } else {
                $newJson = json_encode($data, JSON_UNESCAPED_SLASHES);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, $newJson);
                fflush($fp);
            }

            return $result;
        } finally {
            if (is_resource($fp)) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    public function burn(string $id, string $authHash): bool
    {
        if (!preg_match(self::ID_REGEX, $id)) return false;
        if ($authHash === '') return false;

        $file = $this->fileFor($id);
        if (!file_exists($file)) return false;

        // Lock para evitar carrera entre comprobación de auth y unlink.
        $fp = fopen($file, 'r+');
        if (!$fp) return false;

        try {
            if (!flock($fp, LOCK_EX)) return false;

            $contents = stream_get_contents($fp);
            $data = json_decode((string) $contents, true);
            if (!is_array($data)) return false;

            $stored = (string) ($data['ah'] ?? '');
            // Comparación en tiempo constante.
            if ($stored === '' || !hash_equals($stored, $authHash)) {
                return false;
            }

            // Sobreescribir y borrar.
            $size = ftell($fp);
            ftruncate($fp, 0);
            rewind($fp);
            if ($size > 0) {
                fwrite($fp, str_repeat("\0", $size));
                fflush($fp);
            }
            return @unlink($file);
        } finally {
            if (is_resource($fp)) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    public function cleanupExpired(): int
    {
        $count = 0;
        foreach (glob($this->path . '/*.json') ?: [] as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
                if (@unlink($file)) $count++;
            }
        }
        return $count;
    }

    public function countActive(): int
    {
        return count(glob($this->path . '/*.json') ?: []);
    }

    private function fileFor(string $id): string
    {
        return $this->path . '/' . $id . '.json';
    }

    private function generateId(): string
    {
        // 16 bytes = 128 bits de entropía; ~22 chars en base64url.
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    private function wipeAndDelete($fp, string $file): void
    {
        $size = ftell($fp);
        ftruncate($fp, 0);
        rewind($fp);
        if ($size > 0) {
            fwrite($fp, str_repeat("\0", $size));
            fflush($fp);
        }
        @unlink($file);
    }
}
