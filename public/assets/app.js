/* Taller App – comportamiento común de la zona privada.
   La configuración llega en los atributos data-* de <body> (preferencias del usuario). */
(() => {
    const body = document.body;
    const cfg = {
        user: body.dataset.user,
        sounds: (() => { try { return JSON.parse(body.dataset.notifySounds || '{}'); } catch (e) { return {}; } })(),
        desktop: body.dataset.notifyDesktop === '1',
        interval: Math.max(1, parseInt(body.dataset.notifyInterval || '2', 10)),
        endpoint: body.dataset.notifyEndpoint,
        autoHide: body.dataset.autoHide === '1',
    };

    /* ---------- Sonidos: archivos de assets/sounds con el volumen elegido (0–100) ---------- */
    let player;
    window.tallerPlay = (url, volume = 80) => {
        if (!url) return;
        try {
            if (player) player.pause();
            player = new Audio(url);
            player.volume = Math.max(0, Math.min(1, Number(volume) / 100));
            const p = player.play();
            if (p && p.catch) p.catch(() => { /* el navegador bloquea el sonido hasta que se interactúa con la página */ });
        } catch (e) { /* sin audio */ }
    };

    /* ---------- Avisos que desaparecen solos ---------- */
    if (cfg.autoHide) {
        document.querySelectorAll('.content > .alert-ok').forEach(el => {
            setTimeout(() => { el.classList.add('hide'); setTimeout(() => el.remove(), 450); }, 5000);
        });
    }

    /* ---------- Campana de avisos ---------- */
    const bell = document.getElementById('bell');
    if (!bell || !cfg.endpoint) return;
    const countEl = bell.querySelector('.bell-count');
    const listEl = bell.querySelector('#bell-items');
    const storeKey = 'taller_bell_' + cfg.user;

    function render(items) {
        const total = items.reduce((sum, i) => sum + i.count, 0);
        countEl.textContent = total > 99 ? '99+' : String(total);
        countEl.hidden = total === 0;
        listEl.replaceChildren(...(items.length ? items.map(i => {
            const a = document.createElement('a');
            a.href = i.url;
            a.textContent = i.label;
            return a;
        }) : [Object.assign(document.createElement('p'), { className: 'empty', textContent: 'Todo al día. No hay avisos.' })]));
    }

    function readSeen() { try { return JSON.parse(localStorage.getItem(storeKey) || '{}'); } catch (e) { return {}; } }
    function writeSeen(map) { try { localStorage.setItem(storeKey, JSON.stringify(map)); } catch (e) { /* sin almacenamiento */ } }

    // Avisa (sonido, animación, notificación de Windows) solo cuando algún aviso aumenta.
    function check(items) {
        const seen = readSeen();
        const grown = items.filter(i => i.count > (seen[i.type] || 0));
        const map = {};
        items.forEach(i => { map[i.type] = i.count; });
        writeSeen(map);
        if (!grown.length) return;
        bell.classList.remove('ring');
        void bell.offsetWidth;
        bell.classList.add('ring');
        // Suena el nivel más importante de lo que ha llegado: urgente > importante > informativo.
        const level = ['urgent', 'important', 'info'].find(l => grown.some(i => i.level === l)) || 'info';
        const sound = cfg.sounds[level] || {};
        window.tallerPlay(sound.url, sound.volume);
        if (cfg.desktop && 'Notification' in window && Notification.permission === 'granted') {
            try { new Notification(document.querySelector('.brand')?.textContent || 'Taller', { body: grown.map(i => i.label).join('\n') }); } catch (e) { /* no disponible */ }
        }
    }

    const initial = JSON.parse(bell.dataset.items || '[]');
    render(initial);
    check(initial);

    setInterval(async () => {
        try {
            const r = await fetch(cfg.endpoint, { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const data = await r.json();
            render(data.items);
            check(data.items);
        } catch (e) { /* sin conexión: se reintenta en el siguiente ciclo */ }
    }, cfg.interval * 60 * 1000);

    document.addEventListener('click', e => { if (bell.open && !bell.contains(e.target)) bell.open = false; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') bell.open = false; });
})();
