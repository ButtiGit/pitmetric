// Chunked transfer avoids raising the global PHP/Nginx upload size limit.
document.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('[data-backup-upload]');
    if (!form) return;
    event.preventDefault();
    const file = form.querySelector('input[type="file"]').files[0];
    const button = form.querySelector('button[type="submit"]');
    const message = form.querySelector('[data-message]');
    const progress = form.querySelector('[data-progress]');
    if (!file || button.disabled) return;
    if (file.size < 1 || file.size > 2147483648 || !file.name.toLowerCase().endsWith('.tar')) {
        message.textContent = form.dataset.error;
        return;
    }
    button.disabled = true;
    progress.classList.remove('hidden');
    const headers = { 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value, Accept: 'application/json' };
    async function send(url, data) {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers, body: data });
        if (!response.ok || response.redirected) throw new Error('Transfer failed');
        return response.json();
    }
    try {
        const start = new FormData();
        start.set('total', String(file.size));
        const { id } = await send(form.dataset.start, start);
        if (!/^[a-f0-9]{32}$/.test(id)) throw new Error('Invalid upload');
        for (let offset = 0; offset < file.size;) {
            const chunk = file.slice(offset, Math.min(offset + 8 * 1024 * 1024, file.size));
            const data = new FormData();
            data.set('offset', String(offset));
            data.set('chunk', chunk, 'chunk.bin');
            const next = await send(form.dataset.chunk.replace('0'.repeat(32), id), data);
            if (next.offset !== offset + chunk.size) throw new Error('Invalid offset');
            offset = next.offset;
            progress.value = 100 * offset / file.size;
        }
        window.location.assign(form.dataset.return);
    } catch {
        message.textContent = form.dataset.error;
    }
});
