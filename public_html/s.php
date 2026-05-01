<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config.php';
$id = (string) ($_GET['id'] ?? '');
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Secreto · <?= htmlspecialchars($config['site_name']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body data-secret-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
<header class="topbar">
    <span class="brand-mark"><span class="brand-name">Webzi</span><span class="brand-product">Secret</span></span>
    <span class="brand-by">con <span class="heart" aria-hidden="true">&#9829;</span> por <a href="<?= htmlspecialchars($config['brand_url']) ?>" rel="noopener" target="_blank"><?= htmlspecialchars($config['brand']) ?></a></span>
</header>

<main>
    <section class="card" id="confirm-card">
        <h1>Tienes un secreto esperando</h1>
        <p class="lead">Al continuar, el secreto se mostrará y se contará una lectura. Si era de un solo uso, se eliminará al instante.</p>

        <div id="passphrase-block" class="hidden">
            <label class="full">
                <span>Este secreto requiere contraseña adicional</span>
                <input type="password" id="passphrase-input" autocomplete="off" placeholder="Contraseña">
            </label>
            <p class="hint warn">Si introduces una contraseña incorrecta, la lectura se consumirá igualmente y el secreto podría perderse. Verifícala bien.</p>
        </div>

        <div class="actions">
            <button type="button" id="reveal-btn">Revelar secreto</button>
            <button type="button" id="burn-btn" class="ghost">Borrar sin leer</button>
        </div>
    </section>

    <section class="card hidden" id="secret-card" aria-live="polite">
        <h2>Secreto</h2>
        <pre id="secret-output"></pre>
        <div class="actions">
            <button type="button" id="copy-secret-btn">Copiar al portapapeles</button>
            <a href="/" class="btn-link">Crear otro</a>
        </div>
        <p class="hint" id="secret-hint"></p>
    </section>

    <section class="card hidden" id="error-card" aria-live="assertive">
        <h2>No se pudo abrir</h2>
        <p id="error-msg"></p>
        <p><a href="/">Crear un secreto nuevo</a></p>
    </section>
</main>

<footer>
    <a href="/">Crear uno nuevo</a>
    <span class="sep">·</span>
    <a href="<?= htmlspecialchars($config['brand_url']) ?>" target="_blank" rel="noopener">Acerca de <?= htmlspecialchars($config['brand']) ?></a>
    <?php if (!empty($config['project_url'])): ?>
        <span class="sep">·</span>
        <a href="<?= htmlspecialchars($config['project_url']) ?>" target="_blank" rel="noopener">Código fuente</a>
    <?php endif; ?>
</footer>

<script src="/assets/js/view.js"></script>
</body>
</html>
