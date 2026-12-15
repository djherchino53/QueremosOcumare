import './bootstrap';

// Escáner de cédula: se carga solo cuando alguien lo usa.
window.readCedula = async (file, onProgress) => {
    const { default: readCedula } = await import('./cedula-ocr.js');
    return readCedula(file, onProgress);
};

// Chart.js solo se descarga en las pantallas con gráficas (Reportes), en su propio archivo.
window.loadChartJs = () => import('chart.js/auto');
