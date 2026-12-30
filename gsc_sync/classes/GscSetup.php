<?php
/** Checks the data the shop owner types when connecting to Search Console and explains each mistake. No PrestaShop dependencies. */
class GscSetup
{
    /** @return array ok, email, project, error (message for the owner, '' if fine) */
    public static function validateKey(string $json): array
    {
        $r = ['ok' => false, 'email' => '', 'project' => '', 'error' => ''];
        $key = json_decode(trim($json), true);
        if (!is_array($key)) {
            $r['error'] = 'Lo pegado no es un JSON válido. Abre el archivo .json que descargaste de Google Cloud con un editor de texto, copia TODO el contenido (empieza por { y acaba por }) y pégalo aquí.';
            return $r;
        }
        if (isset($key['installed']) || isset($key['web'])) {
            $r['error'] = 'Este archivo es un «ID de cliente de OAuth», no una cuenta de servicio. En Google Cloud elige «Cuenta de servicio» (no «ID de cliente de OAuth») y crea una clave de tipo JSON desde su pestaña «Claves».';
            return $r;
        }
        if (($key['type'] ?? '') !== 'service_account') {
            $r['error'] = 'El JSON no es de una cuenta de servicio (falta «type»: «service_account»). Descarga la clave desde Cuentas de servicio → tu cuenta → Claves → Agregar clave → JSON.';
            return $r;
        }
        $email = (string) ($key['client_email'] ?? '');
        if ($email === '' || strpos($email, '@') === false) {
            $r['error'] = 'Al JSON le falta «client_email». Descarga la clave de nuevo.';
            return $r;
        }
        $pk = (string) ($key['private_key'] ?? '');
        if (strpos($pk, 'BEGIN PRIVATE KEY') === false) {
            $r['error'] = 'Al JSON le falta la clave privada («private_key»). Descarga la clave de nuevo: Google solo permite bajarla en el momento de crearla.';
            return $r;
        }
        if (function_exists('openssl_pkey_get_private') && !@openssl_pkey_get_private($pk)) {
            $r['error'] = 'La clave privada del JSON está dañada (suele pasar al copiarla y perder saltos de línea). Pega el contenido completo del archivo tal cual, o descarga una clave nueva.';
            return $r;
        }
        return ['ok' => true, 'email' => $email, 'project' => (string) ($key['project_id'] ?? ''), 'error' => ''];
    }

    private static function host(string $v): string
    {
        if (strpos($v, 'sc-domain:') === 0) {
            $h = substr($v, 10);
        } else {
            $h = (string) parse_url($v, PHP_URL_HOST);
        }
        return preg_replace('/^www\./i', '', strtolower($h));
    }

    /** @return array [normalized value, error message or ''] */
    public static function normalizeProperty(string $v): array
    {
        $v = trim($v);
        if ($v === '') {
            return ['', ''];
        }
        if (stripos($v, 'sc-domain:') === 0) {
            $h = strtolower(trim(substr($v, 10)));
            $h = preg_replace('~^https?://~', '', $h);              // «sc-domain:https://tutienda.es/» is a common slip
            $h = preg_replace('~^www\.~', '', explode('/', $h, 2)[0]);
            if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $h)) {
                return [$v, 'Una propiedad de dominio se escribe así: sc-domain:tutienda.es (sin https:// ni barras).'];
            }
            return ['sc-domain:' . $h, ''];
        }
        if (!preg_match('~^https?://[^/\s]+~i', $v)) {
            return [$v, 'Escribe la propiedad igual que aparece en Search Console: sc-domain:tutienda.es (dominio) o https://www.tutienda.es/ (prefijo de URL).'];
        }
        $p = parse_url($v);
        $path = $p['path'] ?? '/';
        return [strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') . (substr($path, -1) === '/' ? $path : $path . '/'), ''];
    }

    /** Error when the sitemap is not on the property's domain (Google rejects it), '' if fine. */
    public static function checkSitemap(string $sitemap, string $property): string
    {
        $sitemap = trim($sitemap);
        if ($sitemap === '') {
            return '';
        }
        if (!preg_match('~^https?://[^/\s]+~i', $sitemap)) {
            return 'La URL del sitemap debe empezar por https://';
        }
        if ($property !== '' && self::host($sitemap) !== self::host($property)) {
            return 'El sitemap (' . self::host($sitemap) . ') no está en el dominio de la propiedad (' . self::host($property) . '). Google solo acepta sitemaps del mismo sitio.';
        }
        return '';
    }

    /** Property values the owner is most likely to have, from the shop address. */
    public static function suggestProperties(string $baseUrl): array
    {
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        if ($host === '') {
            return [];
        }
        $bare = preg_replace('/^www\./', '', $host);
        $scheme = (string) parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
        return array_values(array_unique(['sc-domain:' . $bare, $scheme . '://' . $host . '/']));
    }

    /** @return array [id, title, done] */
    public static function steps(array $s): array
    {
        return [
            ['key', 'Cuenta de servicio y clave', !empty($s['has_key'])],
            ['perm', 'Dar permiso en Search Console', !empty($s['connected'])],
            ['site', 'Indicar la propiedad y el sitemap', !empty($s['has_site']) && !empty($s['has_sitemap'])],
            ['test', 'Probar la conexión', !empty($s['connected'])],
        ];
    }

    private static function h(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }

    /** Guided card: four steps with what to do in Google, ticked as they are completed. */
    public static function wizard(array $st): string
    {
        $steps = self::steps($st);
        $email = (string) ($st['email'] ?? '');
        $body = [
            'key' => '<ol><li>Entra en <a href="https://console.cloud.google.com" target="_blank" rel="noopener">console.cloud.google.com</a> con tu cuenta de Google y crea un proyecto (por ejemplo «SEOrganic»).</li>'
                . '<li>En <b>APIs y servicios → Biblioteca</b> busca <b>Google Search Console API</b> y pulsa <b>Habilitar</b>.</li>'
                . '<li>En <b>IAM y administración → Cuentas de servicio</b> pulsa <b>Crear cuenta de servicio</b>, ponle un nombre y termina sin asignar ningún rol.</li>'
                . '<li>Abre la cuenta → pestaña <b>Claves</b> → <b>Agregar clave → Crear clave nueva → JSON</b>. Se descarga un archivo.</li>'
                . '<li>Ábrelo con un editor de texto, copia todo su contenido y pégalo en «Cuenta de servicio (JSON)» más abajo.</li></ol>',
            'perm' => '<ol><li>' . ($email !== '' ? 'Copia este email: <b>' . self::h($email) . '</b> <a class="gsd-link" onclick="navigator.clipboard&&navigator.clipboard.writeText(\'' . self::h(addslashes($email)) . '\');this.textContent=\'¡Copiado!\'">Copiar</a>'
                    : 'Cuando hayas guardado la clave, aquí aparecerá el email de la cuenta para copiarlo.') . '</li>'
                . '<li>Abre <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a> y elige la propiedad de tu tienda.</li>'
                . '<li><b>Configuración → Usuarios y permisos → Agregar usuario</b>: pega el email y dale permiso <b>Propietario</b> (con otro permiso no puede enviar sitemaps).</li></ol>',
            'site' => '<p>Escribe la propiedad <b>tal como aparece en Search Console</b>: <code>sc-domain:tutienda.es</code> si es de dominio, o <code>https://www.tutienda.es/</code> si es de prefijo de URL.'
                . (!empty($st['suggestions']) ? ' Sugerencias para tu tienda: ' . implode(' · ', array_map(function ($v) {
                    return '<a class="gsd-link" onclick="var i=document.querySelector(\'[name=site_url]\');i.value=this.textContent;i.focus()">' . self::h($v) . '</a>';
                }, $st['suggestions'])) : '') . '</p><p>El sitemap debe ser de ese mismo sitio. Por defecto se usa el del módulo, con la fecha real de cambio de cada página.</p>',
            'test' => '<p>Pulsa <b>Probar conexión</b> más abajo. Si falla, el mensaje dice qué falta (permiso, API sin habilitar o propiedad mal escrita).</p>',
        ];
        $done = count(array_filter($steps, function ($s) { return $s[2]; }));
        $html = '<div class="gsd-grid"><div class="gsd-block wide"><span class="gsd-pill blue">CONECTAR CON GOOGLE · ' . $done . ' DE ' . count($steps) . '</span><ol class="gsd-plan">';
        foreach ($steps as $i => [$id, $title, $ok]) {
            $html .= '<li><div class="t"><details' . (!$ok && $done === $i ? ' open' : '') . '><summary><b>' . self::h($title) . '</b> '
                . ($ok ? '<span class="gsd-chip" style="background:#dcfce7;color:#15803d">Hecho</span>' : '<span class="gsd-chip low">Pendiente</span>') . '</summary>'
                . '<div style="margin-top:8px">' . $body[$id] . '</div></details></div></li>';
        }
        return $html . '</ol></div></div>';
    }
}
