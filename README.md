# Webzi Secret

> Comparte contraseñas y datos sensibles con cifrado de extremo a extremo. El servidor jamás ve el contenido y los secretos se autodestruyen tras leerse.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4.svg)](#requisitos)

Herramienta web minimalista, sin dependencias y autohospedable para compartir secretos efímeros. Pensada para que clientes envíen credenciales a equipos de soporte sin que queden expuestas en chats o sistemas de tickets.

**Instancia oficial:** [secret.wbz.mx](https://secret.wbz.mx)

---

## Características

- **Zero-knowledge** — AES-GCM 256 cifrado en navegador con Web Crypto API. La llave viaja en el fragmento (`#`) de la URL y nunca llega al servidor.
- **Autodestrucción real** — sobreescritura en disco antes del `unlink()` cuando se consumen las lecturas o expira el TTL.
- **Contraseña adicional opcional** — derivación con PBKDF2, 250 000 iteraciones, SHA-256.
- **DELETE autenticado** — solo quien tenga la URL completa puede destruir antes de tiempo (proof-of-key vía SHA-256, sin revelar la llave).
- **Sin base de datos** — almacenamiento en archivos planos fuera del document root.
- **Sin dependencias** — PHP vanilla + JS vanilla; no requiere `composer` ni `npm`.
- **Sin cookies, sin trackers, sin logs de IP en plaintext** (rate limiter usa SHA-256 de la IP).
- **CSP estricta**, COOP/COEP/CORP, HSTS, X-Frame-Options DENY.
- **HTTPS forzado** y `noindex` en todas las capas.

## Cómo funciona

1. El usuario pega un secreto en el navegador.
2. El navegador genera una llave aleatoria de 256 bits y cifra el contenido con AES-GCM.
3. Solo el ciphertext + IV viajan al servidor; el servidor los guarda como JSON en disco.
4. La llave queda en el fragmento de la URL: `https://tu-dominio/s/{id}#{llave}`.
5. El destinatario abre el enlace; su navegador descifra todo localmente.
6. Tras el número de lecturas configurado o al expirar, el archivo se sobreescribe y se elimina.

El servidor nunca conoce la llave: los navegadores, por especificación, no transmiten lo que va después de `#`.

## Requisitos

- PHP **8.2** o superior
- Apache con `mod_rewrite` y `mod_headers`
- HTTPS válido (Web Crypto API solo funciona en contextos seguros)

## Instalación

### 1. Regla universal de estructura

El proyecto se divide en dos partes que **deben permanecer separadas**:

- **`public_html/`** → contenido que el servidor web debe servir. El nombre puede ser `public_html`, `public`, `web`, `www`, etc., dependiendo del entorno.
- **Resto del proyecto** (`lib/`, `config.php`, `cleanup.php`, `storage/`) → debe vivir **un nivel arriba** del document root y **nunca** ser accesible vía HTTP. El código PHP los carga con `require __DIR__ . '/../...'`.

```
/ruta/al/proyecto/
├── config.php           ← NO web
├── cleanup.php          ← NO web
├── lib/                 ← NO web
├── storage/             ← NO web (aquí viven los secretos cifrados)
└── public_html/         ← document root del servidor
```

### 2. Descargar y preparar

```bash
git clone https://github.com/webzimx/secret.git webzi-secret
cd webzi-secret
mv public_html/__htaccess public_html/.htaccess
mv storage/__htaccess     storage/.htaccess
```

### 3. Configurar el servidor web

Elige el entorno que se ajuste a tu caso:

#### Opción A — cPanel: subdominio con cuenta propia

Si tu subdominio tiene una cuenta de cPanel dedicada (es decir, su propio home), el `public_html/` automático ya es el document root. Sube el proyecto así:

```
/home/USUARIO_CPANEL/
├── config.php
├── cleanup.php
├── lib/
├── storage/
└── public_html/         ← document root automático del subdominio
```

No requiere configuración adicional de servidor web — los `.htaccess` se aplican al estar en su sitio.

#### Opción B — cPanel: subdominio dentro de cuenta existente

Si el subdominio se crea dentro de una cuenta principal, en cPanel especifica un document root personalizado al crearlo (por ejemplo, `/home/USUARIO/apps/secret/public_html/`). Estructura:

```
/home/USUARIO/apps/secret/
├── config.php
├── cleanup.php
├── lib/
├── storage/
└── public_html/         ← apuntado como document root del subdominio
```

#### Opción C — Apache vanilla (VPS, DigitalOcean, AWS, etc.)

Sube el proyecto a una ruta como `/var/www/secret/`, habilita los módulos necesarios y crea un VirtualHost:

```bash
sudo a2enmod rewrite headers ssl
sudo systemctl reload apache2
```

`/etc/apache2/sites-available/secret.conf`:

```apache
<VirtualHost *:80>
    ServerName secret.tu-dominio.com
    Redirect permanent / https://secret.tu-dominio.com/
</VirtualHost>

<VirtualHost *:443>
    ServerName secret.tu-dominio.com
    DocumentRoot /var/www/secret/public_html

    <Directory /var/www/secret/public_html>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/secret.tu-dominio.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/secret.tu-dominio.com/privkey.pem
</VirtualHost>
```

```bash
sudo a2ensite secret.conf
sudo systemctl reload apache2
```

#### Opción D — Nginx

Nginx **no lee `.htaccess`**, así que las reglas viajan al config del site. Borra (o ignora) los `.htaccess` y usa este vhost en `/etc/nginx/sites-available/secret`:

```nginx
server {
    listen 80;
    server_name secret.tu-dominio.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name secret.tu-dominio.com;
    root /var/www/secret/public_html;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/secret.tu-dominio.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/secret.tu-dominio.com/privkey.pem;

    # Cabeceras de seguridad (equivalentes al .htaccess)
    add_header X-Content-Type-Options            "nosniff" always;
    add_header X-Frame-Options                   "DENY" always;
    add_header Referrer-Policy                   "no-referrer" always;
    add_header Permissions-Policy                "geolocation=(), microphone=(), camera=()" always;
    add_header Strict-Transport-Security         "max-age=31536000; includeSubDomains" always;
    add_header Content-Security-Policy           "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'" always;
    add_header Cross-Origin-Opener-Policy        "same-origin" always;
    add_header Cross-Origin-Embedder-Policy      "require-corp" always;
    add_header Cross-Origin-Resource-Policy      "same-origin" always;
    add_header X-Permitted-Cross-Domain-Policies "none" always;
    add_header X-Robots-Tag                      "noindex, nofollow" always;

    # Rewrites equivalentes
    location ~ ^/s/([A-Za-z0-9_-]+)/?$ {
        rewrite ^ /s.php?id=$1 last;
    }
    location = /api  { rewrite ^ /api.php last; }
    location = /api/ { rewrite ^ /api.php last; }

    # PHP-FPM
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
    }

    # Bloquear archivos ocultos
    location ~ /\. { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/secret /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 4. Permisos del directorio `storage/`

```bash
chmod 700 storage/
```

El subdirectorio `storage/_rate/` se crea solo al primer uso, con el mismo modo.

### 5. Configurar la app

Edita `config.php` — los defaults son razonables; típicamente solo necesitas cambiar `brand`, `contact_email` y `project_url`. Tabla completa de opciones más abajo.

### 6. Cron de limpieza

Ejecuta `cleanup.php` cada hora para borrar secretos vencidos:

```cron
0 * * * * /usr/bin/php /ruta/al/proyecto/cleanup.php >/dev/null 2>&1
```

- **cPanel** → Cron Jobs en el panel.
- **Linux vanilla** → `crontab -e`.
- La ruta a `php` puede ser `/usr/bin/php`, `/usr/local/bin/php` u otra; verifica con `which php`.

### 7. SSL

HTTPS es obligatorio: Web Crypto API solo funciona en contextos seguros (HTTPS o `localhost`). Si no lo configuraste durante el setup del servidor:

- **cPanel** → AutoSSL o Let's Encrypt desde el panel.
- **Linux vanilla** → `certbot --apache` o `certbot --nginx`.

## Configuración

Edita `config.php`. Las opciones relevantes:

| Opción | Default | Descripción |
|---|---|---|
| `site_name` | `Webzi Secret` | Título mostrado en la pestaña del navegador |
| `brand` | `Webzi` | Marca mostrada discretamente en header/footer |
| `brand_url` | `https://webzi.mx` | URL del enlace de marca |
| `contact_email` | `conecta@webzi.mx` | Email mostrado en "¿Cómo funciona?" para reportes |
| `project_url` | `''` | URL del repo (si vacío, no se muestra el enlace) |
| `max_payload_bytes` | `262144` | Tamaño máximo del ciphertext (256 KB) |
| `max_total_secrets` | `50000` | Tope global de secretos almacenados (defensa anti-DoS) |
| `allowed_ttls` | `[300, 3600, 86400, 604800]` | Caducidades permitidas (segundos) |
| `default_ttl` | `86400` | Caducidad seleccionada por defecto |
| `allowed_views` | `[1, 3, 5, 10]` | Lecturas máximas permitidas |
| `rate_limit_creates_per_hour` | `30` | Creaciones por IP por hora |
| `trust_cloudflare` | `false` | Pon `true` si está detrás de Cloudflare (usa `CF-Connecting-IP`) |

## Modelo de seguridad

### Lo que protege

- **Compromiso pasivo del servidor** (lectura de disco, dump de BD si la hubiera): el atacante encuentra solo ciphertext sin la llave.
- **Logs del proveedor** (Apache, panel de hosting): solo registran rutas e IDs, no la llave (que vive en el fragmento `#`).
- **Plataformas de chat/tickets**: el secreto nunca pasa por ahí; solo el enlace.
- **Inyección de payloads**: el contenido se cifra antes de salir del navegador, así que el servidor solo procesa base64 opaco. No hay vector de SQLi/XSS/RCE vía el contenido del secreto.
- **DoS dirigido por borrado**: el endpoint `DELETE` requiere el `auth_hash`, que solo puede calcularse desde la llave del fragmento.

### Lo que NO protege

- **Compromiso activo del servidor**: si un atacante puede modificar el HTML/JS servido, puede inyectar código que exfiltre el plaintext. Es el límite estructural de la cripto en navegador (afecta también a ProtonMail, Bitwarden web, etc.). Mitiga con monitoreo de integridad de archivos y 2FA en el panel de hosting.
- **Logs de Apache**: por defecto registran rutas (`/s/{id}`). El fragmento `#llave` NO se loguea, pero el ID sí. Considera desactivar `CustomLog` para este subdominio.
- **El plaintext en el navegador del receptor**: una vez descifrado, queda en DOM, posiblemente en el portapapeles, capturas de pantalla, etc. Eso ya es responsabilidad del usuario.

## Estructura del proyecto

```
.
├── README.md
├── LICENSE
├── .gitignore
├── config.php           # configuración global
├── cleanup.php          # cron de limpieza (ejecuta horario)
├── lib/
│   ├── Storage.php      # I/O de secretos + autenticación de borrado
│   └── Limiter.php      # rate limit por IP (con SHA-256 de la IP)
├── storage/             # secretos cifrados, fuera del document root
│   └── __htaccess       # deny-all defense in depth
└── public_html/         # document root del subdominio
    ├── index.php        # formulario de creación
    ├── s.php            # visor de secreto
    ├── api.php          # endpoint REST (POST/GET/DELETE)
    ├── robots.txt       # disallow all
    ├── __htaccess       # rewrites + headers de seguridad
    └── assets/
        ├── css/app.css
        └── js/
            ├── app.js   # cifrado + UI de creación
            └── view.js  # descifrado + UI de lectura
```

## API

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| `POST` | `/api` | `{ ct, iv, ttl, views, pw, ah }` | `{ id }` |
| `GET` | `/api?id={id}&meta=1` | — | `{ pw }` (sin consumir lectura) |
| `GET` | `/api?id={id}` | — | `{ ct, iv, pw }` (consume una lectura) |
| `DELETE` | `/api?id={id}` | `{ auth }` | `{ ok: true }` |

Donde:
- `ct`, `iv` = ciphertext y IV en base64 (generados por el cliente)
- `ah` = `SHA-256("burn:" + masterKey)` en base64 (auth para borrado)
- `auth` = mismo valor que `ah`, recalculado para autorizar el `DELETE`

## Contribuir

Pull requests bienvenidos. Si encuentras una vulnerabilidad, repórtala por email a la dirección configurada en `contact_email` antes de publicar.

Para mejoras y bugs no relacionados con seguridad, abre un issue en [GitHub](https://github.com/webzimx/secret/issues).

## Licencia

[MIT](LICENSE) — usa, modifica y redistribuye libremente. Sin garantías.

---

Desarrollado por [Webzi](https://webzi.mx).
