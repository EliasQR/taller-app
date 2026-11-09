/* Taller App – comportamiento común de la zona privada.
   La configuración llega en los atributos data-* de <body> (preferencias del usuario). */
(() => {
    const body = document.body;
    const cfg = {
        user: body.dataset.user,
        sound: body.dataset.notifySound || 'none',
        desktop: body.dataset.notifyDesktop === '1',
        interval: Math.max(1, parseInt(body.dataset.notifyInterval || '2', 10)),
        endpoint: body.dataset.notifyEndpoint,
        autoHide: body.dataset.autoHide === '1',
    };

    /* ---------- Sonidos (Web Audio, sin archivos) ---------- */
    let audio;
    function tone(freq, start, duration, volume = 0.18, type = 'sine') {
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        osc.type = type;
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, audio.currentTime + start);
        gain.gain.exponentialRampToValueAtTime(volume, audio.currentTime + start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + start + duration);
        osc.connect(gain).connect(audio.destination);
        osc.start(audio.currentTime + start);
        osc.stop(audio.currentTime + start + duration + 0.05);
    }
    window.tallerSound = (name) => {
        if (!name || name === 'none') return;
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
            if (name === 'soft') tone(660, 0, 0.35);
            if (name === 'bell') { tone(880, 0, 1.2, 0.2); tone(1760, 0, 0.8, 0.06); tone(1320, 0.02, 0.9, 0.05); }
            if (name === 'double') { tone(740, 0, 0.18, 0.2, 'triangle'); tone(988, 0.22, 0.25, 0.2, 'triangle'); }
        } catch (e) { /* el navegador no permite sonido todavía */ }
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
        window.tallerSound(cfg.sound);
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
