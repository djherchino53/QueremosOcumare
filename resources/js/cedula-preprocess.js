// Limpieza de la foto de la cédula antes del OCR (función pura, sin DOM, para poder probarla).
//
// El fondo de la cédula tiene el escudo y franjas en amarillo y tonos claros que Tesseract
// confunde con letras. Tomando el canal más claro de cada píxel (máx. de R, G, B) el amarillo
// queda casi blanco y el texto negro sigue oscuro. Después se binariza con un umbral local
// (media de la zona), que aguanta sombras y reflejos del plastificado.

/**
 * @param {Uint8ClampedArray} rgba  píxeles RGBA (ImageData.data); se modifica en el sitio
 * @param {number} width
 * @param {number} height
 * @param {{ window?: number, k?: number }} [options]
 */
export function binarizeCedula(rgba, width, height, { window = 0, k = 0.18 } = {}) {
    const n = width * height;
    const value = new Uint8Array(n);
    for (let i = 0, p = 0; i < n; i++, p += 4) {
        value[i] = Math.max(rgba[p], rgba[p + 1], rgba[p + 2]);
    }

    // Imagen integral para sacar la media de cualquier ventana en tiempo constante.
    const w1 = width + 1;
    const integral = new Float64Array(w1 * (height + 1));
    for (let y = 0; y < height; y++) {
        let row = 0;
        for (let x = 0; x < width; x++) {
            row += value[y * width + x];
            integral[(y + 1) * w1 + x + 1] = integral[y * w1 + x + 1] + row;
        }
    }

    const half = Math.max(8, Math.round((window || width / 30) / 2));
    for (let y = 0; y < height; y++) {
        const y0 = Math.max(0, y - half);
        const y1 = Math.min(height, y + half + 1);
        for (let x = 0; x < width; x++) {
            const x0 = Math.max(0, x - half);
            const x1 = Math.min(width, x + half + 1);
            const sum = integral[y1 * w1 + x1] - integral[y0 * w1 + x1] - integral[y1 * w1 + x0] + integral[y0 * w1 + x0];
            const mean = sum / ((x1 - x0) * (y1 - y0));
            const i = y * width + x;
            const ink = value[i] < mean * (1 - k);
            const p = i * 4;
            rgba[p] = rgba[p + 1] = rgba[p + 2] = ink ? 0 : 255;
            rgba[p + 3] = 255;
        }
    }

    return rgba;
}
