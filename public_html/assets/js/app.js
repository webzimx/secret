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

    const form        = $('secret-form');
    const formCard    = $('form-card');
    const resultCard  = $('result-card');
    const errorCard   = $('error-card');
    const submitBtn   = $('submit-btn');

    $('new-btn').addEventListener('click', () => location.reload());
    $('retry-btn').addEventListener('click', () => {
        errorCard.classList.add('hidden');
        formCard.classList.remove('hidden');
    });
    $('copy-btn').addEventListener('click', () => copyText($('result-link'), $('copy-btn')));

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        submitBtn.disabled = true;
        const originalLabel = submitBtn.textContent;
        submitBtn.textContent = 'Cifrando…';

        try {
            const plaintext  = $('secret').value;
            const ttl        = parseInt($('ttl').value, 10);
            const views      = parseInt($('views').value, 10);
            const passphrase = $('passphrase').value;

            if (!plaintext) throw new Error('Falta el contenido.');

            const masterKey = crypto.getRandomValues(new Uint8Array(32));
            const iv        = crypto.getRandomValues(new Uint8Array(12));

            // Si hay passphrase, derivamos una segunda llave (PBKDF2) usando
            // la masterKey como sal. La masterKey va en la URL; la passphrase
            // se transmite por canal aparte. Sin ambas, no se puede descifrar.
            const cryptoKey = await deriveCryptoKey(masterKey, passphrase, ['encrypt']);

            const ctBuffer = await crypto.subtle.encrypt(
                { name: 'AES-GCM', iv },
                cryptoKey,
                new TextEncoder().encode(plaintext)
            );

            // Hash de autenticación para permitir DELETE solo a quien tenga
            // la masterKey. El servidor no puede recuperar la masterKey desde
            // este hash (preimage-resistance de SHA-256).
            const authHash = await computeAuthHash(masterKey);

            const payload = {
                ct: bytesToB64(new Uint8Array(ctBuffer)),
                iv: bytesToB64(iv),
                ttl,
                views,
                pw: !!passphrase,
                ah: authHash,
            };

            const resp = await fetch('/api', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });

            if (!resp.ok) {
                const err = await safeJson(resp);
                throw new Error(err.error || 'Error del servidor.');
            }

            const { id } = await resp.json();
            const url = `${location.origin}/s/${id}#${bytesToB64Url(masterKey)}`;

            $('result-link').value = url;
            const ttlText   = $('ttl').selectedOptions[0].textContent;
            const viewsText = $('views').value;
            $('result-hint').textContent =
                `Caduca en ${ttlText}. Permite hasta ${viewsText} lectura(s).` +
                (passphrase ? ' Recuerda compartir la contraseña por un canal distinto al del enlace.' : '');

            // Limpiar campos sensibles.
            $('secret').value = '';
            $('passphrase').value = '';

            formCard.classList.add('hidden');
            resultCard.classList.remove('hidden');
            $('result-link').focus();
            $('result-link').select();
        } catch (err) {
            $('error-msg').textContent = err.message || 'Error desconocido.';
            formCard.classList.add('hidden');
            errorCard.classList.remove('hidden');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = originalLabel;
        }
    });

    async function computeAuthHash(masterKey) {
        const prefix = new TextEncoder().encode('burn:');
        const buf = new Uint8Array(prefix.length + masterKey.length);
        buf.set(prefix, 0);
        buf.set(masterKey, prefix.length);
        const hashBuf = await crypto.subtle.digest('SHA-256', buf);
        return bytesToB64(new Uint8Array(hashBuf));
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

    async function copyText(input, btn) {
        const original = btn.textContent;
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (_) {
            input.select();
            try { document.execCommand('copy'); } catch (_) {}
        }
        btn.textContent = 'Copiado';
        setTimeout(() => (btn.textContent = original), 1500);
    }

    async function safeJson(resp) {
        try { return await resp.json(); } catch (_) { return {}; }
    }

    function bytesToB64(bytes) {
        let s = '';
        for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
        return btoa(s);
    }
    function bytesToB64Url(bytes) {
        return bytesToB64(bytes).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
})();
