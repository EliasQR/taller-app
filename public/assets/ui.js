/* Taller App – detalles de uso: tablas en tarjetas para el móvil, cifras animadas,
   botones «ocupado» al enviar, acciones rápidas y cabecera que se oculta al bajar. */
(() => {
    const reduceMotion = document.documentElement.dataset.motion === 'reduce'
        || window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* 1. Tablas → tarjetas en el móvil: cada celda recibe el nombre de su columna. */
    document.querySelectorAll('.table-wrap table, .doc table').forEach((table) => {
        const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent.trim());
        if (!heads.length) return;
        table.classList.add('stack');
        table.querySelectorAll('tbody tr, tfoot tr').forEach((tr) => {
            let col = 0;
            [...tr.children].forEach((td) => {
                if (!td.hasAttribute('data-label')) td.setAttribute('data-label', heads[col] || '');
                col += td.colSpan || 1;
            });
        });
    });

    /* 2. Las filas con enlace se pueden abrir con el teclado (Intro) además de con un clic. */
    document.querySelectorAll('tr.row-link').forEach((tr) => {
        const link = tr.querySelector('a[href]');
        if (!link) return;
        tr.tabIndex = 0;
        tr.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target === tr) link.click(); });
    });

    /* 3. Cifras de los indicadores que suben al cargar la página. */
    if (!reduceMotion) {
        document.querySelectorAll('.metric').forEach((el) => {
            const text = el.textContent.trim();
            if (!/^\d{1,6}$/.test(text)) return; // solo números enteros (no importes)
            const target = parseInt(text, 10);
            if (target < 2) return;
            const start = performance.now();
            const duration = Math.min(900, 350 + target * 40);
            const tick = (now) => {
                const p = Math.min(1, (now - start) / duration);
                el.textContent = String(Math.round(target * (1 - Math.pow(1 - p, 3))));
                if (p < 1) requestAnimationFrame(tick);
            };
            el.textContent = '0';
            requestAnimationFrame(tick);
        });
    }

    /* 4. Al enviar un formulario, el botón muestra que está trabajando y no se puede pulsar dos veces. */
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form.dataset.busy === '1') { e.preventDefault(); return; }
        setTimeout(() => {
            if (e.defaultPrevented) return; // p. ej. se canceló un «¿Seguro?»
            form.dataset.busy = '1';
            const btn = e.submitter || form.querySelector('button:not([type=button])');
            if (btn && form.method.toLowerCase() === 'post') btn.classList.add('is-busy');
            // Si el navegador vuelve atrás con la página en memoria, se reactiva.
            setTimeout(() => { form.dataset.busy = ''; btn?.classList.remove('is-busy'); }, 8000);
        }, 0);
    });
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) document.querySelectorAll('form[data-busy="1"]').forEach((f) => { f.dataset.busy = ''; });
        document.querySelectorAll('.is-busy').forEach((b) => b.classList.remove('is-busy'));
    });

    /* 5. Botón «+» de la barra inferior: hoja de acciones rápidas. */
    const sheet = document.querySelector('.js-quick-sheet');
    const plus = document.querySelector('.js-quick');
    if (sheet && plus) {
        plus.setAttribute('aria-expanded', 'false');
        plus.addEventListener('click', () => { sheet.showModal(); plus.setAttribute('aria-expanded', 'true'); });
        sheet.querySelector('.js-quick-close').addEventListener('click', () => sheet.close());
        sheet.addEventListener('click', (e) => { if (e.target === sheet) sheet.close(); });
        sheet.addEventListener('close', () => plus.setAttribute('aria-expanded', 'false'));
    }

    /* 6. Menú lateral del móvil: se cierra con Escape y al elegir una página. */
    const toggle = document.getElementById('nav-toggle');
    if (toggle) {
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') toggle.checked = false; });
        document.querySelectorAll('aside a').forEach((a) => a.addEventListener('click', () => { toggle.checked = false; }));
    }

    /* 6b. Menú de la cuenta (avatar): se cierra al pulsar fuera o con Escape, y no se abre a la vez que la campana. */
    const userMenu = document.getElementById('user-menu');
    if (userMenu) {
        const bell = document.getElementById('bell');
        document.addEventListener('click', (e) => { if (userMenu.open && !userMenu.contains(e.target)) userMenu.open = false; });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') userMenu.open = false; });
        userMenu.addEventListener('toggle', () => { if (userMenu.open && bell) bell.open = false; });
        bell?.addEventListener('toggle', () => { if (bell.open) userMenu.open = false; });
    }

    /* 7. En el móvil la cabecera se esconde al bajar y vuelve al subir. */
    const header = document.querySelector('main > header');
    if (header && window.matchMedia('(max-width: 800px)').matches) {
        let last = window.scrollY;
        window.addEventListener('scroll', () => {
            const y = window.scrollY;
            const bellOpen = document.getElementById('bell')?.open;
            header.classList.toggle('hide', y > last && y > 80 && !bellOpen);
            last = y;
        }, { passive: true });
    }

    /* 8. El filtro activo se ve aunque la fila de filtros se deslice. */
    document.querySelectorAll('.chips').forEach((strip) => {
        const chip = strip.querySelector('.chip.active');
        if (chip && strip.scrollWidth > strip.clientWidth) {
            strip.scrollLeft = chip.offsetLeft - (strip.clientWidth - chip.offsetWidth) / 2;
        }
    });
})();
