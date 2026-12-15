// Lectura de la cédula en el navegador con Tesseract.js.
// La foto no se envía a ningún servidor: se procesa aquí y se descarta.
// Solo el texto reconocido se manda a Livewire para separar los campos.
import { createWorker } from 'tesseract.js';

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

// Escala de grises, más contraste y tamaño adecuado: mejora mucho la lectura de fotos de celular.
async function preprocess(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(2, 1800 / Math.max(bitmap.width, bitmap.height)) || 1;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext('2d');
    ctx.filter = 'grayscale(1) contrast(1.5)';
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();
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
