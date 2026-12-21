# Search Console Sync (PrestaShop 1.7 / 8)

Mantiene informado a Google Search Console y audita el SEO de la tienda.

## Fase 1 – Sitemap y aviso a Google
- Sitemap propio con la fecha real de modificación (`lastmod`) de productos y categorías:
  `index.php?fc=module&module=gsc_sync&controller=sitemap`. Las páginas CMS no tienen fecha y no llevan `lastmod`.
- Al guardar un producto, categoría o página CMS se reenvía el sitemap a Search Console (mínimo N minutos entre envíos).
- Botones «Probar conexión» y «Enviar sitemap ahora». Registro de envíos.

## Puesta en marcha
1. En Google Cloud: crear una cuenta de servicio y activar la API «Google Search Console». Descargar su JSON.
2. En Search Console → Configuración → Usuarios y permisos: añadir el email de la cuenta como **propietario**.
3. Pegar el JSON en el módulo. Se guarda cifrado con la clave de cookies de PrestaShop
   (si esa clave cambia, hay que volver a pegarlo).
4. «Probar conexión».

## Tests
`php tests/GscClientTest.php` · `php tests/GscSitemapTest.php` (sin PrestaShop)
