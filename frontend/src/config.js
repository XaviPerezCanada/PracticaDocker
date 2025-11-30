// config.js
// Configuración de la URL del backend

// El navegador siempre accede desde localhost, por lo que usamos localhost:8000
// Esto funciona tanto en desarrollo local como en Docker (ambos servicios están expuestos en el host)
// El proxy de Vue CLI solo funciona en desarrollo local sin Docker

const API_BASE_URL = process.env.VUE_APP_API_URL || 'http://localhost:8000/api';

export const API_URL = API_BASE_URL;

