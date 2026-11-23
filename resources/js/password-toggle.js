/**
 * Menambahkan tombol mata (tampilkan/sembunyikan) ke setiap kolom kata sandi. Berlaku otomatis untuk semua halaman,
 * termasuk kolom yang dibuat komponen Blade; tambahkan data-no-toggle pada input untuk melewatinya.
 */
const EYE = '<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
const EYE_OFF = '<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.2M6.6 6.6A17.3 17.3 0 0 0 2 12s3.5 7 10 7a9.8 9.8 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

function enhance(input) {
    if (input.dataset.toggleReady || input.hasAttribute('data-no-toggle')) {
        return;
    }
    input.dataset.toggleReady = '1';

    const wrap = document.createElement('span');
    wrap.className = 'relative block';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    input.classList.add('w-full', 'pr-12');

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-lg text-stone-500 hover:text-stone-900 focus-visible:outline-2 focus-visible:outline-amber-500';
    button.setAttribute('aria-label', 'Tampilkan kata sandi');
    button.setAttribute('aria-pressed', 'false');
    button.innerHTML = EYE;
    button.addEventListener('click', (event) => {
        event.preventDefault();
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.innerHTML = show ? EYE_OFF : EYE;
        button.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
        input.focus();
    });
    wrap.appendChild(button);

    // Kirim formulir selalu sebagai password agar peramban tidak menyimpan riwayat isian teks biasa.
    input.form?.addEventListener('submit', () => {
        input.type = 'password';
    });
}

export function initPasswordToggles(root = document) {
    root.querySelectorAll('input[type="password"]').forEach(enhance);
}
