import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '10s', target: 10 },  // Calentamiento (10 usuarios)
    { duration: '20s', target: 30 },  // Carga alta (30 usuarios)
    { duration: '20s', target: 50 },  // Pico de estrés en producción (50 usuarios)
    { duration: '10s', target: 0 },   // Recuperación
  ],
};

const BASE_URL = __ENV.BASE_URL || 'http://sistema-bastones.test';

export default function () {
  // 1. Visitantes entran masivamente a la Landing Page (carga de carrusel y destacados)
  const resInicio = http.get(`${BASE_URL}/`);
  check(resInicio, { 'Inicio respondió 200': (r) => r.status === 200 });
  
  sleep(1); // Simula el tiempo que el usuario tarda en hacer clic al catálogo

  // 2. Entran al Catálogo Público (Consulta fuerte a la base de datos)
  const resCatalogo = http.get(`${BASE_URL}/catalogo`);
  check(resCatalogo, { 'Catálogo respondió 200': (r) => r.status === 200 });
  
  sleep(2); // Revisan los productos

  // 3. Aplican un filtro por categoría (fuerza una consulta WHERE en Eloquent)
  const resFiltro = http.get(`${BASE_URL}/catalogo?categoria=base_baston`);
  check(resFiltro, { 'Filtro respondió 200': (r) => r.status === 200 });
  
  sleep(1);
}