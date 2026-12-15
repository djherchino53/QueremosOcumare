// Lectura de la cédula en el navegador con Tesseract.js.
// La foto no se envía a ningún servidor: se procesa aquí y se descarta.
// Solo el texto reconocido se manda a Livewire para separar los campos.
import { createWorker } from 'tesseract.js';
import { binarizeCedula } from './cedula-preprocess.js';

let workerPromise = null;
let progressCallback = null;

function getWorker() {
    workerPromise ??= createWorker('spa', 1, {
        logger: (m) => {
            if (m.status === 'recognizing text' && progressCallback) {
                progressCallback(Math.round(m.progress * 100));
            }
        },
    });
    return workerPromise;
}

// Tamaño adecuado para el OCR y limpieza del fondo amarillo de la cédula (ver cedula-preprocess.js):
// sin esto Tesseract confunde el escudo con letras y pierde los nombres.
async function preprocess(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(3, 2000 / Math.max(bitmap.width, bitmap.height)) || 1;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
    binarizeCedula(image.data, canvas.width, canvas.height);
    ctx.putImageData(image, 0, 0);
    return canvas;
}

export default async function readCedula(file, onProgress = null) {
    progressCallback = onProgress;
    const canvas = await preprocess(file);
    try {
        const worker = await getWorker();
        const { data } = await worker.recognize(canvas);
        return data.text || '';
    } finally {
        progressCallback = null;
        canvas.width = canvas.height = 0; // libera la imagen
    }
}
