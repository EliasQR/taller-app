/* Taller App – Fotos y documentos:
   reducción de fotos en el navegador, subida con progreso, arrastrar y soltar,
   cámara dentro de la página y visor de fotos. */
(() => {
    const MAX_SIDE = 1600, THUMB_SIDE = 420, QUALITY = 0.85;

    // Reduce una foto a 1600 px como máximo, la gira según la cámara y crea su miniatura (JPEG).
    async function processImage(file) {
        if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type)) return { file, thumb: null };
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const toJpeg = (side) => new Promise((resolve) => {
                const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(resolve, 'image/jpeg', QUALITY);
            });
            const [full, thumb] = await Promise.all([toJpeg(MAX_SIDE), toJpeg(THUMB_SIDE)]);
            if (!full) return { file, thumb: null };
            const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
            return { file: new File([full], name, { type: 'image/jpeg' }), thumb };
        } catch (e) {
            return { file, thumb: null }; // el navegador no sabe leerla: se sube tal cual
        }
    }

    function upload(panel, file, thumb, caption, onProgress) {
        return new Promise((resolve) => {
            const data = new FormData();
            data.append('csrf_token', panel.dataset.csrf);
            data.append('action', 'upload');
            data.append('entity_type', panel.dataset.entityType);
            data.append('entity_id', panel.dataset.entityId);
            data.append('files[]', file, file.name);
            if (thumb) data.append('thumbs[]', thumb, 'miniatura.jpg');
            if (caption) data.append('caption', caption);
            const xhr = new XMLHttpRequest();
            xhr.open('POST', panel.dataset.uploadUrl);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); };
            xhr.onload = () => {
                let res = { ok: false, message: 'No se pudo subir el archivo.' };
                try { res = JSON.parse(xhr.responseText); } catch (e) { /* respuesta inesperada */ }
                resolve(res);
            };
            xhr.onerror = () => resolve({ ok: false, message: 'Sin conexión con el servidor.' });
            xhr.send(data);
        });
    }

    async function uploadAll(panel, files, caption = '') {
        const status = panel.querySelector('.js-status');
        const max = parseInt(panel.dataset.maxBytes, 10);
        const errors = [];
        let done = 0;
        status.hidden = false;
        status.classList.remove('error');
        for (const original of files) {
            status.textContent = 'Preparando ' + original.name + '…';
            const { file, thumb } = await processImage(original);
            if (file.size > max) { errors.push('«' + original.name + '» supera el tamaño máximo.'); continue; }
            const res = await upload(panel, file, thumb, caption, (p) => {
                const label = document.createElement('span');
                label.textContent = 'Subiendo ' + (done + 1) + ' de ' + files.length + ': ' + original.name;
                const bar = document.createElement('progress');
                bar.max = 1;
                bar.value = p;
                status.replaceChildren(label, bar);
            });
            if (res.ok) done++; else errors.push(res.message);
        }
        if (errors.length) {
            status.textContent = errors.join(' ');
            status.classList.add('error');
            if (done) setTimeout(() => location.reload(), 3000);
        } else {
            status.textContent = done === 1 ? 'Archivo subido.' : done + ' archivos subidos.';
            location.hash = 'archivos';
            location.reload();
        }
    }

    document.querySelectorAll('.files-panel').forEach((panel) => {
        const picker = panel.querySelector('.js-file');
        const capture = panel.querySelector('.js-capture');
        const drop = panel.querySelector('.js-drop');

        picker.addEventListener('change', () => { if (picker.files.length) uploadAll(panel, [...picker.files]); });
        capture.addEventListener('change', () => { if (capture.files.length) uploadAll(panel, [...capture.files]); });

        // Arrastrar y soltar sobre el panel
        ['dragenter', 'dragover'].forEach((type) => panel.addEventListener(type, (e) => { e.preventDefault(); drop.classList.add('over'); }));
        panel.addEventListener('dragleave', (e) => { if (!panel.contains(e.relatedTarget)) drop.classList.remove('over'); });
        panel.addEventListener('drop', (e) => {
            e.preventDefault();
            drop.classList.remove('over');
            const files = [...(e.dataTransfer ? e.dataTransfer.files : [])];
            if (files.length) uploadAll(panel, files);
        });
        drop.addEventListener('click', () => picker.click());

        panel.querySelectorAll('.js-file-delete').forEach((form) => form.addEventListener('submit', (e) => {
            if (!confirm('¿Eliminar este archivo? No se puede deshacer.')) e.preventDefault();
        }));

        // Cámara dentro de la página
        const dialog = panel.querySelector('.js-camera-dialog');
        const video = dialog.querySelector('.js-video');
        const shot = dialog.querySelector('.js-shot');
        const error = dialog.querySelector('.js-camera-error');
        const btn = (cls) => dialog.querySelector(cls);
        let stream = null;
        let facing = 'environment';
        let blob = null;

        const stop = () => { if (stream) stream.getTracks().forEach((t) => t.stop()); stream = null; };
        const showLive = (live) => {
            video.hidden = !live;
            shot.hidden = live;
            btn('.js-shoot').hidden = !live;
            btn('.js-switch').hidden = !live;
            btn('.js-retake').hidden = live;
            btn('.js-use').hidden = live;
        };
        async function start() {
            stop();
            error.hidden = true;
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: facing, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false,
                });
                video.srcObject = stream;
                showLive(true);
            } catch (e) {
                error.textContent = e.name === 'NotAllowedError'
                    ? 'El navegador no tiene permiso para usar la cámara. Permítelo en el icono del candado de la barra de direcciones.'
                    : 'No se encontró ninguna cámara. Puedes usar «Subir archivos».';
                error.hidden = false;
                btn('.js-shoot').hidden = true;
            }
        }

        panel.querySelector('.js-camera').addEventListener('click', () => {
            // Sin cámara en la página (p. ej. desde el móvil sin HTTPS): se abre la cámara del propio teléfono.
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.isSecureContext) {
                capture.click();
                return;
            }
            dialog.querySelector('.js-caption').value = '';
            dialog.showModal();
            start();
        });
        btn('.js-switch').addEventListener('click', () => { facing = facing === 'environment' ? 'user' : 'environment'; start(); });
        btn('.js-shoot').addEventListener('click', () => {
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            canvas.toBlob((b) => {
                blob = b;
                shot.src = URL.createObjectURL(b);
                showLive(false);
            }, 'image/jpeg', 0.92);
        });
        btn('.js-retake').addEventListener('click', () => showLive(true));
        btn('.js-use').addEventListener('click', () => {
            if (!blob) return;
            const caption = dialog.querySelector('.js-caption').value.trim();
            const stamp = new Date().toISOString().slice(0, 16).replace(/[T:]/g, '-');
            stop();
            dialog.close();
            uploadAll(panel, [new File([blob], 'foto-' + stamp + '.jpg', { type: 'image/jpeg' })], caption);
        });
        btn('.js-close').addEventListener('click', () => { stop(); dialog.close(); });
        dialog.addEventListener('close', stop);
    });

    // Visor de fotos a pantalla completa, con flechas para pasar de una a otra
    const links = [...document.querySelectorAll('.js-lightbox')];
    if (!links.length) return;
    const box = document.createElement('dialog');
    box.className = 'lightbox';
    const img = document.createElement('img');
    const text = document.createElement('p');
    const make = (cls, label, symbol) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.setAttribute('aria-label', label);
        b.textContent = symbol;
        return b;
    };
    const prev = make('lb-prev', 'Anterior', '‹');
    const next = make('lb-next', 'Siguiente', '›');
    const close = make('lb-close', 'Cerrar', '✕');
    box.append(img, text, prev, next, close);
    document.body.append(box);
    let index = 0;
    const show = (i) => {
        index = (i + links.length) % links.length;
        img.src = links[index].dataset.full;
        img.alt = links[index].dataset.caption;
        text.textContent = links[index].dataset.caption;
    };
    links.forEach((a, i) => a.addEventListener('click', (e) => { e.preventDefault(); show(i); box.showModal(); }));
    prev.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    close.addEventListener('click', () => box.close());
    box.addEventListener('click', (e) => { if (e.target === box) box.close(); });
    box.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') show(index - 1);
        if (e.key === 'ArrowRight') show(index + 1);
    });
})();
