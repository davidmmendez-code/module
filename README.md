# PrestaShop Attribution

Módulo para medir de qué canal llegan visitas y pedidos (campañas de pago, orgánico, social, email, directo…).

## Qué hace (v0.2.0, PrestaShop 8.x)

- **Visitas (sesiones):** cada visita se registra con su canal de entrada. Una visita termina tras 30 min sin actividad.
- **Captura:** UTM, click IDs (`gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `ttclid`) y referrer. Historial de touchpoints en cookie propia (90 días).
- **Pedidos:** primer y último clic, touchpoints completos y la visita que originó el pedido.
- **Panel:** Estadísticas → Attribution. KPIs de visitas, pedidos, ingresos y tasa de conversión; tabla por canal (visitas, pedidos, conversión, ingresos, ticket medio) y últimos pedidos. Filtro por fechas.
- **Tests:** `php tests/ChannelClassifierTest.php` (sin PrestaShop).

## Cómo se calcula la conversión

Las visitas se agrupan por su canal de entrada. Cada pedido se asigna a la visita que lo originó. Tasa de conversión = pedidos / visitas del mismo canal. Los pedidos sin visita asociada (cookies deshabilitadas) aparecen como `sin_sesion`.

## Limitaciones conocidas

- Sin consentimiento de cookies no hay visita asociada: los números son una estimación por debajo de la realidad.
- Safari/Firefox acortan las cookies: las visitas recurrentes pueden contarse como nuevas.
- Sin ROAS todavía (falta importar el gasto de las campañas).
- Sin Consent Mode v2 ni integración con CMP.

## Estructura

```
attribution/
├── attribution.php                      # Módulo: hooks, sesiones y guardado de pedidos
├── classes/ChannelClassifier.php        # Reglas de canal (sin dependencias de PS)
├── classes/AttributionReport.php        # Consultas del panel
├── controllers/admin/AdminAttributionController.php  # Página del admin
└── sql/install.php | uninstall.php      # Tablas attribution_session y attribution_order
tests/ChannelClassifierTest.php
```

## Actualizar y desinstalar

- **Actualizar:** sube el zip nuevo sobre la versión instalada. Los datos se conservan.
- **Desinstalar:** quita el módulo y su menú, pero **conserva las tablas y los datos**. Al reinstalarlo, el historial sigue ahí.
- Los cambios de esquema futuros deben llevar un script en `upgrade/`.

## Pendiente

- [ ] Consent Mode v2 / integración con CMP
- [ ] Reembolsos y cancelaciones (ingresos netos)
- [ ] Importación de costes (Windsor.ai) y ROAS
- [ ] PrestaShop 1.7
- [ ] Export a GA4 (Measurement Protocol)

## 1.14.2 — correcciones encontradas al probar en un PrestaShop 8.2.3 real

El módulo se instaló en un PrestaShop 8.2.3 con base de datos MariaDB y se usó con el navegador (inicio de sesión de administrador incluido). Resultado:

- **Guardar desde el editor llevaba al panel principal.** PrestaShop reserva el campo `back` para «a dónde volver»; el módulo usaba ese nombre y PrestaShop redirigía a una dirección inválida. El campo ahora se llama `gsd_back`. El texto sí se guardaba, pero no se veía.
- **El sitemap daba error 500** al pedir las categorías (columna inexistente en la tabla de tiendas). Corregido.
- **Redirección automática al borrar un producto** guardaba la dirección sin la categoría, que no es la que Google conoce. Ahora guarda las dos.

Comprobado en real: instalación, tablas y hooks, auditoría, guardar y deshacer títulos y descripciones, texto de categoría (con bloqueo de marcas `[COMPLETAR]` y limpieza de `<script>`), alt de imágenes y deshacer, captura de 404, redirección 301 en la tienda, redirección al borrar un producto, cron con token, y el marcado schema en la ficha de producto.

No comprobado: llamadas reales a Google (Search Console, PageSpeed), envío de email, PrestaShop 9 y 1.7.8.

## 1.14.3 — los 404 de la auditoría se pueden resolver ahí mismo

- Cada URL 404 de la auditoría tiene su campo de destino y los botones Redirigir (301), Eliminada (410) e Ignorar, sin cambiar de pestaña.
- La lista de 404 del análisis guardado se sincroniza con el Monitor: lo que ya redirigiste o ignoraste desaparece al momento, sin volver a analizar. Antes seguía apareciendo hasta el siguiente análisis.

## 1.14.4 — te quedas donde hiciste el cambio

- Al guardar (texto, redirección, alt…) la página se recarga, pero vuelve a la misma pestaña, deja desplegado el mismo problema y te lleva a la zona donde estabas. Además muestra el resultado («Guardado…») en un aviso flotante abajo, sin tener que subir.
- Las propuestas de título ya no añaden «| Nombre de la tienda» y las de descripción ya no terminan con «Descúbrelo en …»: gastaban caracteres y muchas plantillas ya añaden el nombre solas.
- Los consejos del editor explican la razón SEO de cada punto (clics, peso de las palabras, búsqueda real) y, cuando se conoce la búsqueda de Search Console, piden incluirla. Se quitó la frase de relleno «Consulta características y precio»: si la ficha no tiene texto, la propuesta queda corta y el consejo lo avisa en vez de inventar.
