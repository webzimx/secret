(function () {
    'use strict';

    if (!window.crypto || !window.crypto.subtle) {
        document.body.innerHTML =
            '<main><section class="card"><h1>Navegador no compatible</h1>' +
            '<p>Esta herramienta requiere Web Crypto API (HTTPS y un navegador moderno).</p>' +
            '</section></main>';
        return;
    }

    const $ = (id) => document.getElementById(id);

    const id              = document.body.dataset.secretId || '';
    const confirmCard     = $('confirm-card');
    const secretCard      = $('secret-card');
    const errorCard       = $('error-card');
    const passphraseBlock = $('passphrase-block');
    const passphraseInput = $('passphrase-input');
    const revealBtn       = $('reveal-btn');
    const burnBtn         = $('burn-btn');

    const fragment = location.hash.replace(/^#/, '');
    if (!id || !fragment) {
        return showError('Falta la llave en el enlace. Verifica que copiaste la URL completa, incluyendo lo que va después del #.');
    }

    let masterKey;
    try {
        masterKey = b64UrlToBytes(fragment);
        if (masterKey.length !== 32) throw new Error('len');
    } catch (_) {
        return showError('Llave inválida.');
    }

    // Sondeo (no consume) para saber si requiere passphrase.
    fetch(`/api?id=${encodeURIComponent(id)}&meta=1`)
        .then(async (r) => {
            if (!r.ok) {
                const err = await safeJson(r);
                throw new Error(err.error || 'Secreto no encontrado.');
            }
            return r.json();
        })
        .then((meta) => {
            if (meta.pw) passphraseBlock.classList.remove('hidden');
        })
        .catch((e) => showError(e.message));

    revealBtn.addEventListener('click', async () => {
        const needsPw = !passphraseBlock.classList.contains('hidden');
        if (needsPw && !passphraseInput.value) {
            passphraseInput.focus();
            return;
        }

        revealBtn.disabled = true;
        const originalLabel = revealBtn.textContent;
        revealBtn.textContent = 'Descifrando…';

        try {
            const resp = await fetch(`/api?id=${encodeURIComponent(id)}`);
            if (!resp.ok) {
                const err = await safeJson(resp);
                throw new Error(err.error || 'No disponible.');
            }
            const { ct, iv } = await resp.json();

            const cryptoKey = await deriveCryptoKey(masterKey, passphraseInput.value, ['decrypt']);

            let plainBuf;
            try {
                plainBuf = await crypto.subtle.decrypt(
                    { name: 'AES-GCM', iv: b64ToBytes(iv) },
                    cryptoKey,
                    b64ToBytes(ct)
                );
            } catch (_) {
                throw new Error('No se pudo descifrar. Si usaste contraseña, probablemente sea incorrecta. La lectura ya fue consumida; pide al remitente que te genere uno nuevo.');
            }

            $('secret-output').textContent = new TextDecoder().decode(plainBuf);
            confirmCard.classList.add('hidden');
            secretCard.classList.remove('hidden');
            $('secret-hint').textContent =
                'Si recargas la página, este contenido podría no estar disponible (depende del límite de lecturas que eligió el remitente).';
        } catch (err) {
            showError(err.message);
        } finally {
            revealBtn.disabled = false;
            revealBtn.textContent = originalLabel;
        }
    });

    burnBtn.addEventListener('click', async () => {
        if (!confirm('¿Borrar el secreto sin leerlo? Esta acción es irreversible.')) return;
        burnBtn.disabled = true;
        try {
            const authHash = await computeAuthHash(masterKey);
            const resp = await fetch(`/api?id=${encodeURIComponent(id)}`, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ auth: authHash }),
            });
            if (!resp.ok) throw new Error('No se pudo borrar.');
            confirmCard.innerHTML =
                '<h2>Secreto borrado</h2>' +
                '<p class="lead">Ya no es accesible para nadie.</p>' +
                '<p><a href="/" class="btn-link">Crear uno nuevo</a></p>';
        } catch (_) {
            burnBtn.disabled = false;
            showError('No se pudo borrar.');
        }
    });

    $('copy-secret-btn').addEventListener('click', async () => {
        const btn  = $('copy-secret-btn');
        const text = $('secret-output').textContent;
        const original = btn.textContent;
        try {
            await navigator.clipboard.writeText(text);
        } catch (_) {
            const range = document.createRange();
            range.selectNode($('secret-output'));
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
            try { document.execCommand('copy'); } catch (_) {}
            window.getSelection().removeAllRanges();
        }
        btn.textContent = 'Copiado';
        setTimeout(() => (btn.textContent = original), 1500);
    });

    async function computeAuthHash(masterKey) {
        const prefix = new TextEncoder().encode('burn:');
        const buf = new Uint8Array(prefix.length + masterKey.length);
        buf.set(prefix, 0);
        buf.set(masterKey, prefix.length);
        const hashBuf = await crypto.subtle.digest('SHA-256', buf);
        return bytesToB64(new Uint8Array(hashBuf));
    }

    function bytesToB64(bytes) {
        let s = '';
        for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
        return btoa(s);
    }

    async function deriveCryptoKey(masterKey, passphrase, usage) {
        if (!passphrase) {
            return crypto.subtle.importKey('raw', masterKey, 'AES-GCM', false, usage);
        }
        const baseKey = await crypto.subtle.importKey(
            'raw',
            new TextEncoder().encode(passphrase),
            'PBKDF2',
            false,
            ['deriveKey']
        );
        return crypto.subtle.deriveKey(
            { name: 'PBKDF2', salt: masterKey, iterations: 250000, hash: 'SHA-256' },
            baseKey,
            { name: 'AES-GCM', length: 256 },
            false,
            usage
        );
    }

    async function safeJson(resp) {
        try { return await resp.json(); } catch (_) { return {}; }
    }

    function showError(msg) {
        confirmCard.classList.add('hidden');
        secretCard.classList.add('hidden');
        $('error-msg').textContent = msg || 'Error desconocido.';
        errorCard.classList.remove('hidden');
    }

    function b64ToBytes(s) {
        const bin = atob(s);
        const out = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
        return out;
    }
    function b64UrlToBytes(s) {
        s = s.replace(/-/g, '+').replace(/_/g, '/');
        while (s.length % 4) s += '=';
        return b64ToBytes(s);
    }
})();
