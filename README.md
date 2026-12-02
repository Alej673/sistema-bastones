# Sistema ERP & Cotizador BTO — Taller Arte Titi_Val

![CI - Arte Titi_Val](https://github.com/Alej673/sistema-bastones/actions/workflows/ci.yml/badge.svg)

Plataforma web integral bajo modelo Built-to-Order (BTO) para la gestión operativa y manufactura a medida de bastones institucionales y manualidades. Centraliza desde el catálogo público de captación y el cotizador reactivo hasta el control de inventario (Kardex) y el módulo de despacho.

🌐 **En producción:** [artetitival.com](https://artetitival.com) · **Versión:** 2.1

---

## 📖 Contexto y Reto de Negocio

El taller operaba con estimaciones empíricas de insumos (lana, elásticos, bases pre-cortadas), sin trazabilidad de mermas ni control digital de inventario. Esto derivaba en paros imprevistos de producción y presupuestos inexactos.

**Solución:** Un sistema web separado en dos capas:

- **Capa Pública / BTO:** Catálogo dinámico que genera prospectos sin exponer la lógica de costos ni los márgenes del taller.
- **Capa ERP Interna:** Panel administrativo con motor de cálculo reactivo, control de inventario en unidades mínimas de consumo (gramos/metros/unidades) y módulo de despacho con tolerancia a deuda de stock.

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8.3 / Laravel 13 (MVC, Eloquent ORM, capa de servicios en `app/Services/`)
- **Base de Datos:** MySQL 8.4 (InnoDB, transacciones ACID, Soft Deletes) · SQLite en CI/PHPUnit
- **Frontend:** Blade, JavaScript ES6 modular (Vite), Bootstrap 5
- **Componentes UI:** Select2 (AJAX), SweetAlert2, Fetch API
- **Infraestructura:** Docker + Docker Compose (Nginx, PHP 8.3-FPM, MySQL 8.4), VPS Linux, HTTPS con Let's Encrypt
- **Utilidades:** `barryvdh/laravel-dompdf` (PDFs en memoria), Compressor.js (optimización de imágenes en cliente), `spatie/laravel-sitemap`
- **Seguridad:** Google Socialite (OAuth 2.0), Google reCAPTCHA v3, Laravel Breeze
- **Calidad y Rendimiento:** GitHub Actions CI, PHPUnit, Grafana k6

---

## 🏗️ Decisiones Arquitectónicas Clave

### 1. Capa de servicios desacoplada (`app/Services/`)
La lógica operativa y de dominio vive fuera de los controladores:
- **`FinanzasTallerService`:** Calcula ingresos, costo de insumos y margen/mano de obra bajo el modelo híbrido.
- **`KardexService`:** Centraliza equivalencias comerciales (`mapaCategorias()`), normalización de nombres, resolución de insumos en 3 niveles (`resolverInsumo()`), CRUD transaccional y descuentos por pedido (`descontarPorPedido()`).
- **`CotizacionPedidoService`:** Orquesta la persistencia de pedidos rápidos y de bastones, la sincronización con `QuoteRequest` y la preparación de datos para los PDFs de receta y nota de venta.
- **`ImagenStorageService`:** Gestiona almacenamiento en disco público, compresión opcional a WebP vía GD, eliminación segura y resolución de rutas absolutas para DomPDF con validación anti *path traversal*.

### 2. Descuento de inventario transaccional e idempotente
El cotizador y el guardado de pedidos registran los materiales requeridos sin alterar el stock físico. El descuento en bodega se ejecuta únicamente cuando el pedido pasa a estado `realizado` dentro de `DB::transaction(..., 3)` con bloqueo pesimista `lockForUpdate()` (ordenando ascendentemente los IDs de insumos para evitar *deadlocks*), bandera de idempotencia `inventario_descontado` y marca temporal de corte contable `fecha_realizado`.

### 3. Resolución tolerante y deuda controlada de inventario
`KardexService::resolverInsumo()` busca el material por enlace directo (`insumo_id`), coincidencia flexible (`LIKE`) y categoría/variante. Si el stock físico no alcanza, permite saldos negativos controlados y genera alertas visibles en el panel sin detener el despacho.

### 4. Reglas centralizadas en tabla `ajustes`
Los parámetros operativos (gramos por madeja, metros por rollo, precios base, tarifas de diseño, umbrales de mayoreo, margen de ganancia y datos de contacto) se almacenan en la tabla `ajustes` y se consumen de forma unificada en PHP, vistas Blade, PDFs y JavaScript (`CONFIG_NEGOCIO` en `resources/js/cotizador/configNegocio.js`).

### 5. Exclusiones de inventario en `MaterialesIgnorables`
Las líneas que no corresponden a insumos físicos descontables (apliques, diseños, `[COTI-RÁPIDA]`, `[SIN-BASTÓN]`) se centralizan en `App\Support\MaterialesIgnorables` (`MaterialesIgnorables::FRAGMENTOS`) para mantener la misma regla en despacho, alertas del Dashboard y reporte mensual.

### 6. Perímetro de seguridad por roles y propiedad
Aislamiento mediante middlewares por rol (`admin`, `super_admin`) para el ERP interno, verificación explícita de propiedad (`user_id`) en la descarga de PDFs privados (`QuoteRequestController::descargarPDF()` y `CotizadorController::generarPdfNota()`), escape de salida en vistas y comprobantes PDF, y enmascaramiento de excepciones cuando `APP_DEBUG=false` (registrando el detalle real con `Log::error()`).

### 7. Modularización frontend con Vite
El cotizador se organiza en módulos ES6 independientes bajo `resources/js/cotizador/` (`configNegocio.js`, `moduloLana.js`, `moduloCortinas.js`, `moduloCintas.js`, `moduloDiseno.js`, `utilsSelect2.js`), orquestados por `cotizador.js` y `cotizador_rapido.js` y compilados con Vite.

---

## 🧩 Módulos del Sistema

| Módulo | Responsabilidad |
|--------|-----------------|
| **Kardex** | Registro continuo de entradas/salidas en unidad mínima. Traductor visual de presentaciones (madejas/rollos/paquetes en UI a gramos/metros/unidades en BD), restauración segura de insumos eliminados y precio comercial histórico. |
| **Cotizador** | Motor de cálculo reactivo con costeo fraccional, reglas dinámicas desde `ajustes`, modo Rápido y modo Bastones, imagen de referencia, modalidad "Sin bastón" y bloqueo de interfaz tras guardar (*UI Freeze*). |
| **Puente BTO** | Sincronización transaccional bidireccional entre solicitudes web (`quote_requests`) y órdenes de producción (`pedidos`). |
| **Ventas y Despacho** | Historial con filtros AJAX, vista rápida de materiales, gestión posterior de imagen de referencia, despacho transaccional con descuento en Kardex, envío de nota de venta por correo y reporte mensual gerencial en PDF. |
| **Catálogo y Reseñas** | Landing page B2C, filtros por categoría, favoritos, sistema de reseñas con carga incremental AJAX, respuestas del taller e integración con WhatsApp. |
| **Configuración Global** | Panel SuperAdmin para ajustar márgenes, precios base, rendimientos de insumos, estado del taller y contacto sin modificar código fuente. |

---

## ✨ Novedades de la v2.1

### 📦 Inventario (Kardex)
- **Migraciones estabilizadas:** `php artisan migrate:fresh --seed` corre limpio de principio a fin.
- **Restauración de insumos eliminados:** registrar un insumo que está en papelera lo restaura (`withTrashed()` + `restore()`), conservando su historial y registrando el movimiento en el Kardex.
- **Precio comercial inmutable:** se guarda el precio comercial pagado (`precio_comercial`) junto al costo unitario calculado, evitando que cambios posteriores en reglas globales alteren el valor histórico mostrado.
- **Categorías parametrizables:** el mapeo categoría → regla se lee desde `ajustes` mediante `KardexService::mapaCategorias()`.

### 🧮 Cotizador y Ventas
- **Imagen de referencia** en modo Bastones y modo Rápido, resuelta físicamente en los PDFs mediante `ImagenStorageService`.
- **Modalidad "Sin bastón":** el cliente aporta su propia base; se calcula lana, elástico y cinchos, sin cobrar ni descontar el tubo del Kardex.
- **UI Freeze:** tras guardar, el formulario queda bloqueado en solo lectura hasta iniciar un nuevo pedido.
- **Corte contable consistente:** los KPIs y reportes mensuales usan `COALESCE(fecha_realizado, updated_at)` sobre pedidos en estado `realizado`.

### 🔐 Seguridad y Rendimiento
- Validación estricta de imágenes por módulo (formatos `jpg`, `jpeg`, `png`, `webp`; entre 2 MB y 8 MB según flujo), montos, líneas de carrito y categorías.
- Escape de comodines `LIKE`, validación de rutas contra *path traversal*, bloqueo pesimista `lockForUpdate()`, prevención de consultas `N+1` en Ventas, Buzón de Solicitudes y Reseñas, y escape de salida en PDFs.

### 🔎 SEO y Visibilidad
- Dominio verificado en Google Search Console.
- Sitemap dinámico con `spatie/laravel-sitemap` (`php artisan sitemap:generate`).
- Auditoría Lighthouse en producción:

| Best Practices | SEO | Accesibilidad | Rendimiento |
|:---:|:---:|:---:|:---:|
| **100** | **92** | **86** | **70** |

---

## 🧪 Pruebas Automatizadas y Benchmarks de Rendimiento

### Integración Continua (GitHub Actions) y PHPUnit
El repositorio cuenta con un pipeline CI en [`.github/workflows/ci.yml`](.github/workflows/ci.yml) que se ejecuta automáticamente en cada `push` y `pull_request` hacia `main` (PHP 8.3 + Node.js 22):

1. Instalación de dependencias (`composer install`, `npm ci`) y compilación de assets con Vite (`npm run build`).
2. Linter de sintaxis PHP (`php -l`) sobre `app/`, `routes/`, `database/` y `tests/`.
3. Ejecución de pruebas automatizadas en PHPUnit con base de datos SQLite (`RefreshDatabase`):
   - **`CoreServiciosTest` (`tests/Feature/CoreServiciosTest.php`):** valida el cálculo de márgenes en `FinanzasTallerService` y la resolución de insumos con prefijos + descuento permitiendo deuda en `KardexService` (**2 passed, 6 assertions**).
   - **`RendimientoConsultasTest` (`tests/Feature/RendimientoConsultasTest.php`):** audita `/catalogo` (30 ítems activos) y `/ventas` (25 pedidos realizados) en **~110 ms** combinados, imponiendo un presupuesto estricto de **menos de 15 consultas SQL por vista** para prevenir regresiones `N+1`.

### Benchmarks con Grafana k6 (Producción Real)
Evaluación ejecutada contra `https://artetitival.com` (Docker + Nginx + PHP 8.3-FPM + MySQL 8.4) utilizando los scripts en `benchmarks/k6/`:

| Escenario | Script / Parámetros | Resultado verificado |
|---|---|---|
| **Carga normal** | `benchmarks/k6/prueba_catalogo.js` (5 VUs, 40s) | `p(95) = 386.26 ms` (mediana `190.40 ms`), **100%** éxito en `GET` y bloqueo automático **HTTP 429** por `throttle` tras 20 envíos `POST` desde la misma IP. |
| **Estrés sostenido** | `benchmarks/k6/stress_catalogo.js` (50 VUs, 60s, 903 peticiones) | **0.00% fallos** (`903/903 OK`), mediana `= 390.42 ms`, `p(95) = 588.15 ms`, pico máximo `= 925.61 ms` (frente a `33.93 s` previos en entorno local monohilo con `php artisan serve` a 200 VUs). |

---

## 📸 Capturas de Pantalla

| Kardex / Inventario | Cotizador Reactivo |
| :---: | :---: |
| *Trazabilidad de insumos en tiempo real* | *Cálculo de costos con costeo fraccional* |
| ![Kardex](docs/screenshots/InventarioKardex.png) | ![Cotizador](docs/screenshots/Calculadora.png) |

| Panel de Control | Catálogo Público BTO |
| :---: | :---: |
| *KPIs, centro de alertas y gestión de ventas* | *Vitrinas interactivas y solicitudes de cotización* |
| ![Dashboard](docs/screenshots/GestionVentas.png) | ![Catalogo](docs/screenshots/Catalogo.png) |

---

## 🚀 Instalación Local

Flujo limpio para desarrollo local en Windows/Linux/macOS (Laragon, XAMPP o PHP 8.3 nativo + MySQL + Composer + Node.js):

```bash
git clone https://github.com/Alej673/sistema-bastones.git
cd sistema-bastones
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configura tu base de datos local en el archivo `.env`. De forma opcional, agrega tus credenciales de `MAIL_` (Mailtrap), `GOOGLE_CLIENT_ID` (OAuth) y `RECAPTCHA_SITE_KEY`.

Luego crea el enlace simbólico de almacenamiento, migra y puebla la base de datos, compila los assets y levanta el servidor local:

```bash
# Enlace simbólico obligatorio para visualizar las imágenes del catálogo
php artisan storage:link

# Migrar y poblar la base de datos
php artisan migrate --seed

# Compilar los assets del frontend con Vite
npm run build

# Iniciar el servidor local
php artisan serve
```

> Si existe el archivo `public/hot` (generado por `npm run dev`), elimínalo antes de compilar o probar el build estático, ya que hace que Laravel busque el servidor de Vite en el puerto 5173.

---

## 🌍 Despliegue en Producción (VPS con Docker)

El entorno productivo corre en VPS Linux sobre Docker Compose (`arte_titival-web-1` con Nginx + certificados Let's Encrypt, `arte_titival-app-1` con PHP 8.3-FPM y contenedor de MySQL 8.4 con volumen persistente).

El despliegue se ejecuta mediante `./deploy.sh`:

```bash
./deploy.sh
```

`deploy.sh` automatiza:
1. Respaldo de `docker-compose.yml` y `docker/nginx/default.conf` del servidor.
2. Sincronización del código con `origin/main` y restauración de la configuración SSL local del VPS.
3. Instalación de paquetes Node y compilación frontend (`npm install && npm run build`).
4. Actualización de dependencias Composer, `php artisan migrate --force`, `php artisan storage:link` y limpieza de cachés (`optimize:clear`, `view:clear`, `config:clear`, `route:clear`) dentro de `arte_titival-app-1`.
5. Ajuste de permisos de `storage/` y `bootstrap/cache/`, validación de configuración (`nginx -t`) y reinicio de `arte_titival-app-1` y `arte_titival-web-1`.

---

### 🔑 Credenciales de Acceso (Demo Local)

Al ejecutar las migraciones con `--seed`, el sistema genera dos cuentas de prueba para evaluar los distintos perímetros de seguridad:

**1. Super Administrador (Acceso total y Configuración Global)**
- **Correo:** `admin@demo.com`
- **Contraseña:** `admin123`

**2. Administrador de Taller (Kardex, Cotizador y Despachos)**
- **Correo:** `taller@demo.com`
- **Contraseña:** `admin123`

*(Para probar una cuenta con rol de "Cliente", utiliza el flujo de registro normal en la pantalla de inicio).*

---

## 🗺️ Próximos Pasos (Fase 2)

- Margen separado para cotizaciones rápidas (manualidades/encargos sin solicitud web vinculada).
- Fecha estimada de entrega en solicitudes de cotización.
- Copias de seguridad automáticas de la base de datos.
- Optimización de rendimiento: imágenes WebP y cabeceras de caché en Nginx (meta: Performance > 85).

---

## 🔗 Enlaces del Proyecto

- **Sitio en producción:** [artetitival.com](https://artetitival.com)
- **Repositorio:** [github.com/Alej673/sistema-bastones](https://github.com/Alej673/sistema-bastones)
- **Video Demostración Técnica:** [Ver en YouTube (Arquitectura y Módulos)](https://www.youtube.com/watch?v=OHmGes--sms)
- **Manual / Guía de Usuario:** [Enlace Drive](https://drive.google.com/file/d/1ENVcdZkvP_v1N2SrP-pfbQPsirlW1aK3/view?usp=sharing)
- **Caso de estudio (portafolio):** [Análisis técnico y arquitectura](https://alej673.github.io/proyecto-bastones.html)

---

**Autor:** Alejandro Larco
[LinkedIn](https://www.linkedin.com/in/alejandro-larco-03297b42a/) · [GitHub](https://github.com/Alej673)

Desarrollo e implementación a medida para el taller Arte Titi_Val (Quito, Ecuador).
