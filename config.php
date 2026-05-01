<?php
declare(strict_types=1);

return [
    'site_name' => 'Webzi Secret',
    'brand'     => 'Webzi',
    'brand_url' => 'https://webzi.mx',

    'contact_email' => 'conecta@webzi.mx',

    // Si el proyecto está publicado, agrega aquí la URL del repositorio.
    // Déjalo vacío para ocultar el enlace en el footer.
    'project_url' => '',

    // Rutas (fuera de public_html).
    'storage_path' => __DIR__ . '/storage',
    'rate_path'    => __DIR__ . '/storage/_rate',

    // Tamaño máximo del payload cifrado en bytes (256 KB es de sobra para texto/credenciales).
    'max_payload_bytes' => 256 * 1024,

    // Tope global de secretos almacenados simultáneamente. Defensa contra
    // un atacante que intente llenar el disco. Cuando se alcanza, las
    // creaciones nuevas devuelven 503 hasta que el cron limpie expirados
    // o se consuman lecturas.
    'max_total_secrets' => 50000,

    // Caducidades permitidas (segundos => etiqueta visible).
    'allowed_ttls' => [
        300     => '5 minutos',
        3600    => '1 hora',
        86400   => '1 día',
        604800  => '7 días',
    ],
    'default_ttl' => 86400,

    // Lecturas máximas permitidas.
    'allowed_views' => [1, 3, 5, 10],

    // Rate limit por IP.
    'rate_limit_creates_per_hour' => 30,

    // Si el dominio se sirve detrás de Cloudflare (u otro proxy que envíe
    // CF-Connecting-IP), pon esto en true. Por defecto false: se usa
    // REMOTE_ADDR directamente, que es lo correcto cuando no hay proxy.
    'trust_cloudflare' => false,
];
