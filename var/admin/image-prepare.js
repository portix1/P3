/*
 * P3 — préparer une image avant l'envoi (1.7.4).
 *
 * Une photo de téléphone dépasse souvent les limites du serveur (8 Mio, 16 mégapixels). Au-delà de
 * 2560 pixels ou de 6 Mio, elle est redessinée droite et réduite dans le navigateur. Le serveur garde
 * tous ses contrôles : ceci aide, ne protège pas. Si le navigateur ne sait pas lire le fichier, il part
 * tel quel.
 */
(() => {
    'use strict';
    const MAX_SIDE = 2560;
    const MAX_BYTES = 6 * 1024 * 1024;
    const TYPES = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' };

    const toBlob = (canvas, type, quality) => new Promise((resolve) => canvas.toBlob(resolve, type, quality));

    window.p3PrepareImage = async function (file) {
        if (!file || !TYPES[file.type] || typeof createImageBitmap !== 'function') return file;
        let bitmap;
        try { bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (error) { return file; }
        try {
            const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            if (scale === 1 && file.size <= MAX_BYTES) return file;
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            const context = canvas.getContext('2d');
            context.imageSmoothingQuality = 'high';
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            // Une image PNG peut être transparente : WebP quand le navigateur sait l'écrire, sinon PNG.
            const wanted = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
            const blob = await toBlob(canvas, wanted, 0.92);
            if (!blob || !TYPES[blob.type]) return file;
            const name = file.name.replace(/\.[^.]*$/, '') + '.' + TYPES[blob.type];
            return new File([blob], name, { type: blob.type });
        } catch (error) {
            return file;
        } finally {
            bitmap.close();
        }
    };
})();
