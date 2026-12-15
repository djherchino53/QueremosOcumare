import './bootstrap';

// Escáner de cédula: se carga solo cuando alguien lo usa.
window.readCedula = async (file, onProgress) => {
    const { default: readCedula } = await import('./cedula-ocr.js');
    return readCedula(file, onProgress);
};
