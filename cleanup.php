<?php
declare(strict_types=1);

// Cron sugerido (cPanel → Cron jobs):
//   0 * * * * /usr/local/bin/php /home/USUARIO/RUTA/cleanup.php >/dev/null 2>&1
//
// Ejecútalo cada hora; el script borra secretos vencidos y entradas antiguas
// del rate limiter.

require __DIR__ . '/lib/Storage.php';
require __DIR__ . '/lib/Limiter.php';

$config = require __DIR__ . '/config.php';

$storage = new Storage(
    $config['storage_path'],
    $config['max_payload_bytes'],
    $config['max_total_secrets'] ?? 0
);
$limiter = new Limiter($config['rate_path'], $config['rate_limit_creates_per_hour']);

$secrets = $storage->cleanupExpired();
$rates   = $limiter->cleanup();

echo sprintf("[%s] secretos borrados: %d, rate entries limpiadas: %d\n",
    date('c'), $secrets, $rates);
