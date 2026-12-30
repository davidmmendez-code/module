<?php
/** Common addresses people (and old shops) use for standard shop pages, mapped to the PrestaShop page that replaces them. No PrestaShop dependencies. */
class PageAliases
{
    const MAP = [
        'authentication' => ['login', 'iniciar-sesion', 'iniciarsesion', 'acceso', 'acceder', 'entrar', 'signin', 'sign-in', 'registro', 'registrarse', 'register'],
        'my-account' => ['mi-cuenta', 'micuenta', 'cuenta', 'account', 'my-account', 'myaccount'],
        'cart' => ['carrito', 'cesta', 'cart', 'basket', 'mi-carrito'],
        'contact' => ['contacto', 'contact', 'contactanos', 'contactenos', 'contactar', 'contact-us', 'contactus'],
        'prices-drop' => ['ofertas', 'oferta', 'black-friday', 'blackfriday', 'cyber-monday', 'rebajas', 'promociones', 'promocion', 'descuentos', 'outlet', 'liquidacion', 'saldos', 'sale'],
        'new-products' => ['novedades', 'novedad', 'nuevos', 'nuevos-productos', 'new', 'new-products', 'lo-nuevo'],
        'best-sales' => ['mas-vendidos', 'masvendidos', 'top-ventas', 'best-sellers', 'bestsellers'],
        'manufacturer' => ['marcas', 'fabricantes', 'brands'],
        'sitemap' => ['mapa-del-sitio', 'mapa-web', 'sitemap'],
        'stores' => ['tiendas', 'nuestras-tiendas', 'donde-estamos', 'localizacion', 'stores'],
    ];
    const LABELS = ['authentication' => 'la página de inicio de sesión', 'my-account' => 'Mi cuenta', 'cart' => 'el carrito', 'contact' => 'la página de contacto', 'prices-drop' => 'la página de ofertas (precios rebajados)',
        'new-products' => 'la página de novedades', 'best-sales' => 'la página de más vendidos', 'manufacturer' => 'la página de marcas', 'sitemap' => 'el mapa del sitio', 'stores' => 'la página de tiendas'];

    private static function slug(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $s = preg_replace('/\.(html?|php|aspx?)$/', '', trim($s, "/ ."));
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) $s), '-');
    }

    /** @return string|null the PrestaShop page key (for getPageLink) when the path is a single known alias */
    public static function find(string $path): ?string
    {
        $path = trim($path, '/');
        if ($path === '' || strpos($path, '/') !== false) { // only top-level single segments: «/login», not «/cat/login»
            return null;
        }
        $slug = self::slug($path);
        foreach (self::MAP as $page => $aliases) {
            if (in_array($slug, $aliases, true)) {
                return $page;
            }
        }
        return null;
    }
}
