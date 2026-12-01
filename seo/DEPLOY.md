# Usar SEO Analyzer en internet

La herramienta analiza **cualquier web**. Hay dos formas de usarla sin instalar nada en tu ordenador.

## Opción 0 – GitHub Actions (la más sencilla, sin servidor)
GitHub ejecuta el análisis por ti y te entrega un informe en HTML. No hace falta hosting, contraseña ni instalar PHP.

1. Fusiona (*Merge*) el pull request en `main`: GitHub solo muestra el botón para ejecutar flujos que están en `main`.
2. En el repositorio, pestaña **Actions** → **Análisis SEO** → **Run workflow**.
3. Escribe tu web, los competidores (separados por espacios o comas) y el número de páginas. Pulsa **Run workflow**.
4. Cuando termine (unos minutos; más si un sitio pide esperar entre peticiones), abre la ejecución:
   arriba verás un **resumen** con las puntuaciones y abajo, en **Artifacts**, el archivo `informe-seo` (un zip con `informe-seo.html`).
5. Descomprime y abre `informe-seo.html` con doble clic.

Los informes se guardan 30 días. Cada ejecución es un análisis nuevo.

## Panel web propio (para análisis continuos con historial)
Para tener el panel con proyectos e historial hay que publicarlo en un servidor. Elige una opción.

> **Imprescindible:** define una contraseña (`SEO_PASSWORD`). Sin ella el panel se niega a abrirse desde internet.
> Usa una contraseña larga (12+ caracteres), porque la herramienta hace peticiones a otras webs en tu nombre.

## Requisitos
PHP 8.1 o superior con `curl`, `dom`, `mbstring`, `pdo_sqlite` y `zlib` (vienen con casi cualquier PHP).

## Opción A – Docker (Render, Railway, Fly.io, un VPS…)
La carpeta `seo/` incluye un `Dockerfile`.

1. Crea un servicio web a partir del repositorio, con **directorio raíz `seo`** y tipo **Docker**.
2. Variables de entorno: `SEO_PASSWORD` = tu contraseña.
3. Añade un **disco persistente** montado en `/data` (ahí se guardan la base de datos y los informes).
   Sin disco, los datos se pierden en cada reinicio.
4. Abre la URL que te da el servicio e inicia sesión.

En un VPS propio:
```bash
docker build -t seo-analyzer .
docker run -d --restart unless-stopped -p 8080:8080 -e SEO_PASSWORD='tu-clave-larga' -v seo-data:/data seo-analyzer
```
Pon delante un proxy con HTTPS (Caddy, Nginx o Cloudflare) para que la contraseña no viaje en claro.

## Opción B – Hosting compartido con PHP (cPanel, Plesk…)
1. Sube la carpeta `seo/` completa por FTP o por el administrador de archivos.
2. Apunta el dominio o subdominio a **`seo/public`** (es la única carpeta que debe ser pública).
3. Copia `config.example.php` a `config.php` y escribe tu contraseña en `SEO_PASSWORD`.
4. Asegúrate de que `seo/var/` se puede escribir (permisos 775).
5. Si el hosting no permite procesos en segundo plano, el panel te avisará. En ese caso crea una
   **tarea cron cada minuto**:
   ```
   * * * * * /usr/bin/php /ruta/a/seo/bin/seo worker
   ```
   Los análisis largos pueden cortarse en hostings con límite de tiempo; si pasa, usa la opción A.

## Seguridad incluida
- Contraseña y sesión con cookie protegida; protección CSRF en todos los formularios.
- Sin contraseña, el panel solo abre desde la misma máquina.
- Solo se rastrean puertos 80/443 y direcciones públicas: no puede usarse para llegar a redes internas del servidor.
- Respeta robots.txt y su `Crawl-delay`. Máximo configurable de páginas por sitio (`SEO_MAX_PAGES_LIMIT`, 500 por defecto).
- Analiza solo webs que tengas derecho a analizar con fines de SEO; no lo uses para sobrecargar sitios ajenos.

## Ajustes (variables de entorno o `config.php`)
| Nombre | Para qué |
|---|---|
| `SEO_PASSWORD` / `SEO_PASSWORD_HASH` | Contraseña (o su hash) |
| `SEO_DATA_DIR` | Dónde se guardan datos e informes (fuera de la carpeta pública) |
| `SEO_MAX_PAGES_LIMIT` | Tope de páginas por sitio |
| `SEO_PHP_BIN` | Ruta del PHP de línea de comandos, si no se detecta |
