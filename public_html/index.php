<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config.php';
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="Comparte contraseñas e información sensible con cifrado de extremo a extremo.">
    <title><?= htmlspecialchars($config['site_name']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="topbar">
    <span class="brand-mark"><span class="brand-name">Webzi</span><span class="brand-product">Secret</span></span>
    <span class="brand-by">con <span class="heart" aria-hidden="true">&#9829;</span> por <a href="<?= htmlspecialchars($config['brand_url']) ?>" rel="noopener" target="_blank"><?= htmlspecialchars($config['brand']) ?></a></span>
</header>

<main>
    <section class="card" id="form-card">
        <h1>Comparte un secreto</h1>
        <p class="lead">Cifrado en tu navegador antes de enviarlo. El servidor nunca ve el contenido.</p>

        <form id="secret-form" autocomplete="off">
            <textarea id="secret"
                      placeholder="Pega aquí la contraseña, token o información sensible…"
                      required
                      maxlength="100000"
                      spellcheck="false"
                      autocapitalize="off"
                      autocorrect="off"></textarea>

            <div class="options">
                <label>
                    <span>Caduca en</span>
                    <select id="ttl">
                        <?php foreach ($config['allowed_ttls'] as $sec => $label): ?>
                            <option value="<?= (int) $sec ?>" <?= $sec === $config['default_ttl'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    <span>Lecturas máximas</span>
                    <select id="views">
                        <?php foreach ($config['allowed_views'] as $v): ?>
                            <option value="<?= (int) $v ?>"><?= (int) $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="full">
                    <span>Contraseña adicional (opcional)</span>
                    <input type="password" id="passphrase"
                           autocomplete="new-password"
                           placeholder="Si la usas, compártela por un canal aparte">
                </label>
            </div>

            <button type="submit" id="submit-btn">Generar enlace seguro</button>
        </form>
    </section>

    <section class="card hidden" id="result-card" aria-live="polite">
        <h2>Enlace generado</h2>
        <p class="lead">Quien tenga este enlace completo podrá leer el secreto. Compártelo por un canal confiable.</p>
        <div class="result-url">
            <input type="text" id="result-link" readonly>
            <button type="button" id="copy-btn">Copiar</button>
        </div>
        <p class="hint" id="result-hint"></p>
        <button type="button" id="new-btn" class="ghost">Crear otro</button>
    </section>

    <section class="card hidden" id="error-card" aria-live="assertive">
        <h2>No fue posible generar el enlace</h2>
        <p id="error-msg"></p>
        <button type="button" id="retry-btn" class="ghost">Reintentar</button>
    </section>

    <section class="info">
        <details>
            <summary>¿Cómo funciona y por qué puedes confiar?</summary>
            <div class="info-body">
                <h3>Cifrado en tu navegador</h3>
                <p>Cuando creas un secreto, tu navegador genera una llave aleatoria de 256 bits y cifra el contenido con <strong>AES-GCM</strong>, el mismo estándar de cifrado que usan bancos y gobiernos. Lo que viaja al servidor ya es texto cifrado ilegible: ninguna parte del servicio ve el contenido en claro.</p>

                <h3>La llave nunca llega al servidor</h3>
                <p>La llave de descifrado se incluye en el enlace, después del símbolo <code>#</code>. Por especificación de los navegadores, esa parte de la URL <strong>nunca se transmite al servidor</strong>. Aunque alguien obtuviera acceso completo al disco del servicio, solo encontraría datos cifrados que no podría abrir, porque la llave nunca pasó por ahí.</p>

                <h3>Contraseña adicional (opcional)</h3>
                <p>Si activas una contraseña, la llave del enlace se combina con tu contraseña usando <strong>PBKDF2 con 250&nbsp;000 iteraciones SHA-256</strong>. Sin ambas piezas no hay manera de descifrar. La práctica recomendada es enviar el enlace por un canal (correo, chat) y la contraseña por otro distinto (teléfono, mensaje de voz).</p>

                <h3>Autodestrucción real</h3>
                <p>Cada secreto se elimina del servidor cuando se alcanza el número de lecturas que elegiste o cuando vence el tiempo definido, lo que ocurra primero. La eliminación no es solo una marca: el contenido se sobreescribe en disco y el archivo se borra inmediatamente.</p>

                <h3>Lo que <em>no</em> hacemos</h3>
                <ul>
                    <li>No registramos las direcciones IP de quien crea o lee secretos.</li>
                    <li>No usamos cookies de sesión, ni rastreo, ni analítica de terceros.</li>
                    <li>No tenemos forma de recuperar un secreto perdido — y eso es a propósito.</li>
                    <li>No conservamos copias de respaldo de los secretos.</li>
                </ul>

                <h3>Recomendaciones de uso</h3>
                <ul>
                    <li>Usa la menor cantidad de lecturas posible (idealmente <strong>1</strong>).</li>
                    <li>Elige la caducidad más corta que te sea práctica.</li>
                    <li>Si compartes credenciales, considera <strong>rotarlas</strong> después de usarlas.</li>
                    <li>Verifica que el enlace siempre empiece con <code>https://</code>.</li>
                </ul>

                <h3>Auditable y verificable</h3>
                <p>Todo el código que cifra los datos en tu navegador puede inspeccionarse desde las herramientas de desarrollador (F12 → pestaña Sources/Fuentes). Te invitamos a abrirlo y revisarlo.<?php if (!empty($config['project_url'])): ?> El código fuente completo del proyecto está disponible en <a href="<?= htmlspecialchars($config['project_url']) ?>" target="_blank" rel="noopener">nuestro repositorio público</a>.<?php endif; ?></p>

                <h3>¿Encontraste un problema o tienes dudas?</h3>
                <p>Si descubres un fallo, reporta una vulnerabilidad o quieres preguntar algo, escríbenos a <a href="mailto:<?= htmlspecialchars($config['contact_email']) ?>"><?= htmlspecialchars($config['contact_email']) ?></a>. Atendemos los reportes de seguridad con prioridad.</p>
            </div>
        </details>
    </section>
</main>

<footer>
    <a href="<?= htmlspecialchars($config['brand_url']) ?>" target="_blank" rel="noopener">Acerca de <?= htmlspecialchars($config['brand']) ?></a>
    <?php if (!empty($config['project_url'])): ?>
        <span class="sep">·</span>
        <a href="<?= htmlspecialchars($config['project_url']) ?>" target="_blank" rel="noopener">Código fuente</a>
    <?php endif; ?>
</footer>

<script src="/assets/js/app.js"></script>
</body>
</html>
