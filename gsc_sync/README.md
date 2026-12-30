# SEOrganic (carpeta `gsc_sync`) – PrestaShop 1.7.8, 8 y 9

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

## Fase 3 (parte 1) – Datos de Search Console y recomendaciones de contenido
Si la conexión está configurada, «Analizar ahora» descarga los últimos 28 días de Search Console (con un retraso de 3 días, que es lo que tarda Google)
y los compara con los 28 anteriores. Se muestran clics, impresiones, CTR y posición media con su variación, y las principales búsquedas y páginas. Recomendaciones:
- **Primera página con pocos clics:** posición 1–10 y CTR menos de la mitad de lo normal para esa posición (reescribir título y descripción).
- **A un paso de la primera página:** posiciones 9–20.
- **La búsqueda principal no está en el título** de la página (solo páginas de la tienda).
- **Canibalización:** varias páginas compiten por la misma búsqueda.
- **Páginas que Google no ha mostrado** en 28 días (productos y categorías).
- **Caída de clics** de más del 25 % frente al periodo anterior.
Se analizan las 5.000 combinaciones búsqueda-página con más impresiones. Si Search Console falla, el resto de la auditoría sigue funcionando.

## Fase 3 (parte 2) – Monitor de 404 y redirecciones
- Registra las URLs inexistentes que reciben visitas (visitas, última vez, y si llegan desde un enlace de otra web). Ignora el ruido de bots
  (`wp-login`, `.env`, imágenes, etc.) y guarda como máximo 5.000 URLs; las que no tienen redirección se borran a los 90 días.
- Panel «Monitor de 404»: las URLs con enlaces externos y más visitas salen primero. Para cada una, **redirigir** (301 permanente o 302 temporal) a una
  ruta de la tienda, **marcar como eliminada (410)** o **ignorar**. El destino se sugiere por parecido entre la URL antigua y los productos y categorías activos.
- Solo se admiten destinos de esta tienda (ruta o URL del mismo dominio), nunca de otras webs.
- La auditoría incluye un problema «Páginas que dan error 404 y reciben visitas» (prioridad alta si hay enlaces externos) con su recomendación.
- Funciona en cualquier página que devuelva 404, también un producto desactivado.

## Fase 3 (parte 3) – Velocidad, indexación, estructura e informe semanal
- **Velocidad (Core Web Vitals):** «Medir velocidad ahora» pasa inicio, un producto y una categoría por Google PageSpeed Insights (móvil). Muestra puntuación, LCP, CLS e INP
  (datos reales de usuarios si Google los tiene; si no, de laboratorio, con TBT en lugar de INP) y las mejoras de mayor ahorro. Funciona sin clave, pero Google limita
  mucho las peticiones: una clave de API gratuita (se guarda cifrada) evita los errores de cuota. La tienda debe ser pública.
- **Indexación:** «Comprobar indexación» pregunta a Google (URL Inspection API) por las páginas clave y las 6 últimas fichas: si están indexadas y por qué no, bloqueos de
  robots.txt y canonical que Google no respeta. Cuota de Google: 2.000 consultas al día; cada pulsación usa unas 10.
- **Canonical y filtros:** comprueba que las URLs ordenadas o filtradas no se indexen como duplicadas y que `robots.txt` las bloquee.
- **Estructura:** productos que no están en ninguna categoría activa y categorías activas vacías.
- **Informe semanal por email:** resumen de puntuación, problemas nuevos y resueltos, clics de Search Console y prioridades altas. Se envía con el correo de PrestaShop
  (Parámetros avanzados → E-mail). Para que sea automático, programa en el hosting una tarea (cron) con la dirección que muestra el panel (lleva un código secreto).
- Velocidad e indexación se miden con sus botones (son lentas) y la auditoría usa el último resultado, indicando la fecha de la medición.

## Versión 1.6.0 – Panel, arreglos desde el análisis, datos estructurados y actualización segura
- **Panel con pestañas:** Resumen (bloques con puntuación, Search Console, velocidad, 404, indexación y prioridades), Auditoría, Search Console, Velocidad, Errores 404, Informe semanal, Diagnóstico y Ajustes.
- **Listas agrupadas por página:** varias búsquedas de una misma página aparecen juntas; se ven de 10 en 10 con filtro. Se conservan hasta 200 elementos por problema (antes 15).
- **Arreglar desde el análisis:** cada página afectada enlaza a su edición en el administrador. Los problemas de título SEO y meta descripción (también los que vienen de Search Console)
  muestran una propuesta generada con el texto de la propia página y la búsqueda a cubrir, con contador de caracteres y vista previa tipo Google. Se puede editar y guardar en la tienda
  (idioma por defecto). Cada cambio guarda el valor anterior en «Cambios aplicados desde el análisis», con botón **Deshacer** (no pisa un texto editado después a mano).
  Las propuestas se hacen con reglas: son un borrador que hay que revisar.
- **Diagnóstico:** comprueba PHP, extensiones, https, modo mantenimiento, conexión con Google, último envío del sitemap, correo, cron y tablas, y dice qué hacer en cada caso.
- **Actualizar sin perder nada:** al subir el zip encima del módulo instalado, PrestaShop lo actualiza y ejecuta `upgrade/upgrade-1.5.0.php`. Los scripts solo crean lo que falta
  (`CREATE TABLE IF NOT EXISTS`) y nunca sobrescriben ajustes, clave de Google, registros, redirecciones 404 ni informes (lo comprueba `tests/UpgradeTest.php`). Si la actualización no se ejecutara,
  al abrir la configuración el módulo crea las tablas que falten. **No desinstales el módulo para actualizarlo**: al desinstalar se borran los ajustes (las tablas se conservan).

- **Datos estructurados (pestaña propia):** para la portada, un producto, una categoría y la página de contacto muestra qué declara cada una (JSON-LD completo, plegable), qué le falta según
  la documentación de Google (obligatorio o recomendado: marca, referencia, valoraciones, envío y devoluciones, logotipo, redes, contacto…) y un enlace a la prueba de resultados enriquecidos.
  Detecta JSON-LD con errores de sintaxis, tipos duplicados (tema y módulo a la vez), producto en JSON-LD y microdatos a la vez, rutas de navegación incompletas y negocio local sin dirección, teléfono u horario.
  Puedes elegir qué tipos añade el módulo (producto, ruta, empresa, tiendas, Open Graph) y completar los datos de la empresa (logotipo, perfiles en redes, teléfono y email de atención) que usará en el schema.
  No inventa valoraciones. Las estrellas solo salen si hay un módulo de opiniones que las publique.
- **Qué hacer primero:** el Resumen ordena las 5 tareas más rentables por prioridad, número de páginas, esfuerzo y, en Search Console, una estimación de clics (alcanzar el 60 % del CTR habitual
  de cada posición). Es orientativa, no una promesa.

## Pendiente
Asistente de conexión con Google, historial y estados por problema, seguimiento de posiciones, medición del resultado de los cambios, textos de categoría, enlaces internos, texto alternativo
automático, estrellas de valoración desde un módulo de opiniones y feed para Merchant Center.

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
`php tests/GscClientTest.php` · `php tests/GscSitemapTest.php` · `php tests/SeoAuditTest.php` · `php tests/GscInsightsTest.php` · `php tests/Monitor404Test.php` · `php tests/PsiTest.php` · `php tests/ReportsTest.php` · `php tests/ModuleWiringTest.php` · `php tests/DiagnosticsTest.php` · `php tests/FixAdvisorTest.php` · `php tests/UpgradeTest.php` · `php tests/SchemaTest.php` · `php tests/ActionPlanTest.php` (sin PrestaShop)

## 1.8.0: estados por problema e historial

- Cada problema de la auditoría se puede marcar «Ya lo he arreglado» (se oculta hasta el próximo análisis; si sigue ahí vuelve como «Reabierto») o «Ignorar» (se oculta hasta que lo reabras). Los ocultos están en listas plegables con botón «Reabrir». El resumen y «Qué hacer primero» no cuentan los ocultos.
- Cada análisis guarda puntuación, problemas por prioridad, clics de 28 días y problemas resueltos (últimos 26). El panel «Evolución» lo resume en una frase.
- Datos en los ajustes `GSC_STATES` y `GSC_HISTORY` (se crean vacíos; no hay tablas nuevas).

## 1.9.0: análisis automático y alerta de tráfico

- La tarea (cron) del «Informe semanal» ahora hace siempre un análisis completo (alimenta el historial), aunque no haya email. Con email envía además el resumen.
- Si los clics de 28 días bajan más del porcentaje elegido (30 % por defecto, 0 = nunca; mínimo 50 clics para evitar ruido) respecto al análisis anterior, se muestra un aviso rojo en Resumen y Auditoría y, con email, se envía un correo aparte.
- El panel indica cuándo se ejecutó por última vez el cron y avisa si pasaron más de 9 días.

## 1.10.0: posiciones, resultado de los cambios y duplicados explicados

- Pestaña «Search Console»: tabla con la posición media de tus 25 búsquedas con más clics y su subida/bajada respecto al análisis anterior (una foto por análisis, últimas 10).
- «Medir el resultado de los cambios» (en Auditoría): para cada título/descripción cambiado desde el módulo compara los clics, impresiones y posición de esa página antes y después (ventanas iguales de hasta 28 días; hacen falta 14). Máximo 10 páginas por pulsación.
- «Páginas con el mismo título / misma descripción»: cada página muestra ahora el texto repetido y cuántas páginas lo comparten (se compara el título SEO, no el nombre).

## 1.11.0: textos de categoría y redirección al borrar productos

- «Categorías sin texto descriptivo»: cada categoría ofrece un borrador con datos reales de la tienda (nº de productos activos, marcas más frecuentes, subcategorías). Lo que solo el dueño sabe va como «[COMPLETAR: …]» y no se puede guardar mientras queden marcas ni con menos de 60 palabras. Se guarda en la descripción de la categoría (solo etiquetas simples, sin atributos) y se puede deshacer en «Cambios aplicados».
- Opción en «Errores 404»: al borrar un producto, su dirección se redirige con un 301 a su categoría principal (desactivada por defecto; no actúa si la categoría principal es Inicio). Los productos solo desactivados siguen apareciendo en el monitor de 404.

## 1.12.0: texto alternativo de imágenes y enlaces internos

- «Imágenes de producto sin texto alternativo»: el panel de la Auditoría rellena (hasta 3000 por pulsación) solo los textos vacíos con el nombre del producto («… - vista 2» en las siguientes fotos). Se registra el lote y «Deshacer» vacía solo los que siguen siendo lo que escribió el módulo; los que cambiaste a mano se respetan. Solo idioma por defecto.
- «Textos que mencionan una categoría sin enlazarla»: detecta en descripciones de productos, categorías y páginas de contenido el nombre de una categoría (palabra completa, mínimo 5 letras, la más larga primero) sin un enlace a ella, y dice a qué dirección enlazar. Máximo 3 por página. Solo analiza el texto guardado en PrestaShop: los textos hechos con constructores de páginas (p. ej. Creative Elements) no se ven.

## 1.13.0: ideas para el blog y recomendaciones en el editor

- «Ideas para el blog»: preguntas y guías (cómo, qué es, mejores, X vs Y…) con al menos 10 impresiones en las que la tienda sale pero por debajo de la posición 6. Cada idea trae el título propuesto, la búsqueda, las impresiones, la página que Google muestra hoy y las búsquedas relacionadas que el artículo debe responder. Las formulaciones parecidas se agrupan en una sola idea. Máximo 20. Requiere Search Console conectada.
- Editor de títulos y descripciones: ahora muestra «Qué conviene hacer», una lista de recomendaciones (longitud, nombre al principio, dato concreto, beneficio real, llamada a la acción) marcada con ✔ lo que el borrador ya cumple y ○ lo que debes revisar tú. Si la página no tiene título SEO propio se propone uno (ya no aparece «sin título» en la vista previa). La descripción empieza por el nombre cuando el texto de la ficha no lo menciona.

## 1.14.0: más sugerencias de redirección

El monitor de 404 sugiere el destino en tres niveles: (1) parecido con el nombre de un producto o categoría; (2) direcciones habituales de páginas estándar (`/login`, `/black-friday`, `/carrito`, `/contacto`, `/novedades`, `/mas-vendidos`, `/marcas`…) hacia su página actual; (3) palabra suelta que empieza como una única categoría (`/doméstico`), marcada como «posible». Nunca redirige sola: siempre queda el botón «Ver destino» y «Redirigir».
