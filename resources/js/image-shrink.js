/**
 * Memperkecil foto di perangkat sebelum diunggah. Foto HP umumnya 2–12 MB (iPhone 48 MP bisa lebih); untuk web cukup
 * sisi terpanjang 2000 px dengan JPEG kualitas 0,86 (± 300 KB–1 MB). Server tetap memeriksa isi berkas, membuang
 * EXIF/GPS, dan memperkecil lagi ke 1600 px (PhotoService), jadi ini murni untuk mempercepat unggahan dan
 * menghemat kuota. Bila peramban tidak mendukung atau gagal, berkas asli dikirim apa adanya.
 */
const MAX_SIDE = 2000;
const QUALITY = 0.86;
const SHRINK_ABOVE_BYTES = 1.5 * 1024 * 1024;
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** Batas berkas yang boleh dipilih (sebelum diperkecil) dan batas server setelah diperkecil. */
export const MAX_PICK_BYTES = 25 * 1024 * 1024;
export const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

export async function shrinkImage(file) {
    if (!IMAGE_TYPES.includes(file.type) || typeof createImageBitmap !== 'function') { return file; }
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        if (scale === 1 && file.size <= SHRINK_ABOVE_BYTES) { bitmap.close?.(); return file; }
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));
        // Hasil yang malah lebih besar (mis. PNG kecil berwarna sedikit) diabaikan.
        if (!blob || blob.size >= file.size) { return file; }
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified });
    } catch {
        return file;
    }
}

/**
 * Formulir biasa (tanpa unggah bertahap), mis. foto resmi tempat: <input type="file" data-shrink-images>.
 * Setelah pengguna memilih foto, berkas di input diganti versi yang sudah diperkecil (DataTransfer), dan tombol
 * kirim formulirnya dinonaktifkan sebentar selama proses berjalan.
 */
export function initShrinkInputs(root = document) {
    for (const input of root.querySelectorAll('input[type=file][data-shrink-images]')) {
        if (input.dataset.shrinkReady) { continue; }
        input.dataset.shrinkReady = '1';
        input.addEventListener('change', async () => {
            if (!input.files?.length || typeof DataTransfer !== 'function') { return; }
            const submit = input.form?.querySelector('button[type=submit], button:not([type])');
            submit?.setAttribute('disabled', '');
            try {
                const transfer = new DataTransfer();
                for (const file of Array.from(input.files)) { transfer.items.add(await shrinkImage(file)); }
                input.files = transfer.files;
            } catch {
                // Berkas asli tetap terpasang; server yang memeriksa ukurannya.
            }
            submit?.removeAttribute('disabled');
        });
    }
}
