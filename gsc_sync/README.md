# Search Dimension (carpeta `gsc_sync`) – PrestaShop 1.7.8, 8 y 9

Mantiene informado a Google Search Console y audita el SEO de la tienda.

## Fase 1 – Sitemap y aviso a Google
- Sitemap propio con la fecha real de modificación (`lastmod`) de productos y categorías:
  `index.php?fc=module&module=gsc_sync&controller=sitemap`. Las páginas CMS no tienen fecha y no llevan `lastmod`.
- Al guardar un producto, categoría o página CMS se reenvía el sitemap a Search Console (mínimo N minutos entre envíos).
- Botones «Probar conexión» y «Enviar sitemap ahora». Registro de envíos.

## Fase 2 – Auditoría SEO con recomendaciones
Botón «Analizar ahora». Cada problema indica **qué falla, por qué importa, cómo arreglarlo, prioridad y páginas afectadas**.
- **Contenido (todo el catálogo):** productos sin imagen, títulos duplicados o fuera de 20–60 caracteres, meta descripciones
  que faltan, repetidas o fuera de 70–160, fichas y categorías con poco texto.
- **Técnico (páginas de muestra: inicio, categoría, producto, página CMS y contacto):** noindex, título, canonical, H1,
  imágenes sin alt, Open Graph, `robots.txt` (bloqueo total, sin sitemap).
- **Datos estructurados:** detecta JSON-LD y microdatos ya presentes (Product, Offer, BreadcrumbList, Organization,
  WebSite, LocalBusiness) y si están incompletos.
- **Puntuación:** 100 − 12 por problema de prioridad alta − 5 por media − 1 por baja (cada tipo de problema cuenta una vez).
- **Añadir lo que falta** (interruptor, activado por defecto): solo los tipos que el análisis no encontró en el tema, con datos reales
  (sin valoraciones inventadas): Product+Offer, BreadcrumbList, Organization, WebSite, LocalBusiness (tiendas físicas, con horario)
  y las etiquetas Open Graph que falten. Sin análisis previo no se añade nada. Si cambias de tema, vuelve a analizar.
- Las peticiones del análisis llevan `?gsc_scan=1`, que desactiva la inserción del módulo para no ver su propio marcado.
- El análisis revisa hasta 20.000 fichas por tipo.

## Pendiente (fase 3)
Datos de Search Console (consultas, páginas con muchas impresiones y pocos clics), estado de indexación, PageSpeed,
monitor de 404/redirecciones, canonical/noindex de filtros, enlazado interno, informe semanal.

## Puesta en marcha
1. En Google Cloud: crear una cuenta de servicio y activar la API «Google Search Console». Descargar su JSON.
2. En Search Console → Configuración → Usuarios y permisos: añadir el email de la cuenta como **propietario**.
3. Pegar el JSON en el módulo. Se guarda cifrado con la clave de cookies de PrestaShop
   (si esa clave cambia, hay que volver a pegarlo).
4. «Probar conexión».

## Compatibilidad
- PrestaShop **1.7.8** (PHP 7.1–7.4), **8.x** y **9.x** (PHP 8.1–8.4). El código se ha comprobado con PHPCompatibility para PHP 7.1–8.4.
- La clave de Google se cifra con la clave de cookies de la tienda (`_COOKIE_KEY_`).
- Nombre, dirección y horario de las tiendas físicas se leen de `store_lang` si existe y de `store` en caso contrario.

## Tests
`php tests/GscClientTest.php` · `php tests/GscSitemapTest.php` · `php tests/SeoAuditTest.php` (sin PrestaShop)
