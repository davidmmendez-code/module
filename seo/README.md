# SEO Analyzer

Herramienta de análisis SEO propio y de la competencia (estilo Semrush), en PHP 8 sin dependencias.
Fase 1: **gratuita**. Todo sale del rastreo de las páginas públicas; no necesita claves de API.

## Qué hace

| Módulo | Qué obtiene |
|---|---|
| **Rastreador** | Recorre el sitio desde la portada (y el sitemap), respeta robots.txt y su `Crawl-delay` |
| **Auditoría** | ~40 comprobaciones en errores / avisos / notas, con URLs afectadas y cómo arreglarlas. Puntuación de salud 0-100 |
| **Páginas** | Estado HTTP, profundidad, title, palabras, enlaces entrantes, tiempo de respuesta |
| **Palabras clave** | Temas que trabaja cada sitio, ponderados por title > H1 > H2/descripción > texto |
| **Competencia** | Tabla comparativa (salud, contenido, velocidad, schema, plataforma…) |
| **Gap de contenido** | Temas que la competencia trabaja y tú no, temas débiles, compartidos y exclusivos tuyos |
| **Historial** | Salud de cada sitio en cada análisis |
| **Exportar** | CSV de problemas, páginas y palabras clave |

### Comprobaciones
- **Rastreo:** 4xx, 5xx, timeouts, cadenas de redirecciones, páginas profundas
- **Indexación:** robots.txt, sitemap, noindex, canonical roto, URLs del sitemap que fallan o no están
- **On-page:** title y meta description (faltan, duplicados, longitud), H1 ausente o múltiple
- **Contenido:** poco texto, contenido duplicado
- **Enlaces:** internos rotos, a redirecciones, nofollow internos, páginas huérfanas
- **Otros:** HTTPS, HSTS, contenido mixto, viewport, lang, alt e imágenes sin dimensiones, schema, Open Graph, rendimiento

## Uso

**Sin instalar nada: GitHub Actions.** Pestaña *Actions* → *Análisis SEO* → *Run workflow* (ver [DEPLOY.md](DEPLOY.md)).

**Panel web**

```bash
php -S localhost:8080 -t public
```

Abre http://localhost:8080, crea un proyecto (tu web y competidores) y pulsa *Analizar ahora*.
El análisis corre en segundo plano y la página muestra el progreso.

**Línea de comandos**

```bash
php bin/seo audit tutienda.es --max=50                       # auditoría rápida en la terminal
php bin/seo project "Mi tienda" tutienda.es rival1.com rival2.com --max=100
php bin/seo analyze 1                                         # analiza el proyecto 1
php bin/seo report tutienda.es rival1.com rival2.com --out=informe.html   # informe HTML de un solo archivo
```

**Tests** (sin red): `php tests/run.php`

Los análisis se ponen en cola y los procesa un *worker* en segundo plano (`php bin/seo worker`, también válido desde cron).

Los datos se guardan en `var/` (SQLite + informes JSON). Se puede cambiar con `SEO_DATA_DIR`.

**Publicarlo en internet:** mira [DEPLOY.md](DEPLOY.md) (Docker o hosting con PHP). Con contraseña, protección CSRF
y bloqueo de direcciones internas. Sin contraseña, el panel solo abre desde localhost.

## Limitaciones de la fase gratuita

- **Las palabras clave no son volúmenes de búsqueda.** Son los temas que trabaja cada web en sus páginas.
  Volumen, posiciones reales y tráfico estimado necesitan Search Console (tu web) o un proveedor (competencia).
- **Sin backlinks:** requieren un índice de enlaces de toda la web (proveedor de pago).
- No ejecuta JavaScript: en webs que pintan el contenido solo con JS se verá menos texto.
- Algunos sitios bloquean rastreadores o servidores de centros de datos. Si un sitio da error de conexión, prueba desde otro servidor.
- Un rastreo de N páginas con `Crawl-delay: 10` tarda N × 10 s.

## Próximas fases

- [ ] Search Console: consultas, posiciones, clics e impresiones reales de tu web
- [ ] PageSpeed Insights: Core Web Vitals (necesita clave gratuita de Google)
- [ ] DataForSEO (opcional, de pago): palabras clave de la competencia, keyword gap real, backlinks, rank tracking
- [ ] Análisis programados y alertas cuando empeore la salud
