<?php
/** Checks that the module can work on this server and shop. Pure: the module collects the facts, this decides. */
class Diagnostics
{
    const STATUS_ORDER = ['fail' => 0, 'warn' => 1, 'ok' => 2, 'info' => 3];

    /** @param array $f facts gathered by the module (see keys used below; missing keys count as unknown/false) */
    public static function run(array $f): array
    {
        $now = (int) ($f['now'] ?? time());
        $c = [];
        $add = function (string $id, string $status, string $title, string $detail, string $fix = '') use (&$c) {
            $c[] = ['id' => $id, 'status' => $status, 'title' => $title, 'detail' => $detail, 'fix' => $fix];
        };

        $php = (string) ($f['php'] ?? '');
        $add('php', version_compare($php, '7.1.0', '>=') ? 'ok' : 'fail', 'Versión de PHP',
            'Tu servidor usa PHP ' . $php . '.', 'El módulo necesita PHP 7.1 o superior. Pide a tu hosting que lo actualice.');

        $missing = [];
        foreach (['curl' => 'curl (hablar con Google)', 'openssl' => 'openssl (firmar y cifrar la clave)', 'mbstring' => 'mbstring (textos con acentos)', 'json' => 'json'] as $ext => $label) {
            if (empty($f['ext'][$ext])) {
                $missing[] = $label;
            }
        }
        $add('ext', $missing ? 'fail' : 'ok', 'Extensiones de PHP', $missing ? 'Faltan: ' . implode(', ', $missing) . '.' : 'curl, openssl, mbstring y json están disponibles.',
            $missing ? 'Pide a tu hosting que active estas extensiones de PHP.' : '');

        $add('shop_online', !empty($f['shop_online']) ? 'ok' : 'fail', 'Tienda abierta al público',
            !empty($f['shop_online']) ? 'La tienda no está en modo mantenimiento.' : 'La tienda está en modo mantenimiento: Google no puede ver las páginas ni el módulo analizarlas.',
            'Desactiva el mantenimiento en Parámetros de la tienda → General → Mantenimiento.');
        $add('ssl', !empty($f['ssl']) ? 'ok' : 'warn', 'Conexión segura (https)',
            !empty($f['ssl']) ? 'La tienda usa https.' : 'PrestaShop no tiene activado https en toda la tienda.',
            'Actívalo en Parámetros de la tienda → General → «Activar SSL en todas las páginas». Google prefiere las páginas seguras.');
        $add('rewriting', !empty($f['rewriting']) ? 'ok' : 'warn', 'URLs amigables',
            !empty($f['rewriting']) ? 'Las URLs de la tienda son legibles.' : 'Las URLs llevan números y parámetros en lugar de palabras.',
            'Actívalas en Parámetros de la tienda → Tráfico y SEO → «Activar URL amigables».');

        // Google connection
        $key = (string) ($f['key_state'] ?? 'none');
        if (empty($f['configured'])) {
            $add('google', $key === 'unreadable' ? 'fail' : 'warn', 'Conexión con Search Console',
                $key === 'unreadable' ? 'La clave guardada no se puede leer (cambió la clave de cookies de PrestaShop o está dañada).' : 'Todavía no está conectada.',
                $key === 'unreadable' ? 'Vuelve a pegar el JSON de la cuenta de servicio en «Ajustes».'
                    : 'En «Ajustes» pega el JSON de la cuenta de servicio, la propiedad de Search Console y la URL del sitemap.');
        } else {
            $add('google', 'ok', 'Conexión con Search Console', 'Configurada para ' . (string) ($f['site_url'] ?? '') . '.', '');
            if (array_key_exists('last_send_ok', $f) && $f['last_send_ok'] !== null) {
                $add('sitemap_send', $f['last_send_ok'] ? 'ok' : 'fail', 'Último envío del sitemap',
                    ($f['last_send_ok'] ? 'Correcto' : 'Falló') . ' el ' . (string) ($f['last_send_date'] ?? '') . '.' . (!$f['last_send_ok'] && !empty($f['last_send_message']) ? ' Google respondió: ' . $f['last_send_message'] : ''),
                    $f['last_send_ok'] ? '' : 'Comprueba que el email de la cuenta de servicio es «Propietario» de la propiedad y que la API de Search Console está habilitada en su proyecto de Google Cloud.');
            }
        }

        // Audit freshness
        $audit = (string) ($f['last_audit'] ?? '');
        $age = $audit !== '' ? ($now - (int) strtotime($audit)) / 86400 : null;
        $add('audit', $audit === '' ? 'warn' : ($age > 30 ? 'warn' : 'ok'), 'Último análisis SEO',
            $audit === '' ? 'Todavía no se ha ejecutado ninguno.' : 'Hecho el ' . $audit . ($age > 30 ? ' (hace más de un mes).' : '.'),
            $audit === '' || $age > 30 ? 'Pulsa «Analizar ahora» arriba a la derecha.' : '');

        // Weekly report
        if (!empty($f['digest_email'])) {
            $add('mail', !empty($f['mail_disabled']) ? 'fail' : 'ok', 'Correo de PrestaShop',
                !empty($f['mail_disabled']) ? 'El envío de correo está desactivado en PrestaShop: el informe semanal no llegará.' : 'El envío de correo está activo.',
                'Actívalo en Parámetros avanzados → E-mail.');
            $last = (int) ($f['last_cron'] ?? 0);
            $stale = $last === 0 || ($now - $last) > 10 * 86400;
            $add('cron', $stale ? 'warn' : 'ok', 'Tarea programada (cron) del informe',
                $last === 0 ? 'Nunca se ha ejecutado.' : 'Última ejecución: ' . gmdate('Y-m-d H:i', $last) . ' UTC.' . ($stale ? ' Hace más de 10 días.' : ''),
                $stale ? 'Programa en tu hosting la tarea con la dirección que aparece en «Informe semanal».' : '');
        } else {
            $add('mail', 'info', 'Informe semanal', 'No hay destinatario configurado, así que no se envía.', 'Si lo quieres, indícalo en «Informe semanal».');
        }

        if (!empty($f['tables_missing'])) {
            $add('tables', 'fail', 'Tablas del módulo', 'Faltan: ' . implode(', ', $f['tables_missing']) . '.', 'Abre esta pantalla otra vez: el módulo intenta crearlas sin tocar tus datos. Si sigue fallando, el usuario de la base de datos no puede crear tablas: pide a tu hosting que lo permita.');
        } else {
            $add('tables', 'ok', 'Tablas del módulo', 'Todas existen.', '');
        }
        if (!empty($f['multishop'])) {
            $add('multishop', 'info', 'Varias tiendas', 'Este módulo analiza la tienda y el idioma por defecto de la tienda activa.', 'Configúralo por separado en cada tienda.');
        }
        usort($c, function ($a, $b) { return self::STATUS_ORDER[$a['status']] <=> self::STATUS_ORDER[$b['status']]; });
        return $c;
    }

    public static function problems(array $checks): int
    {
        return count(array_filter($checks, function ($x) { return $x['status'] === 'fail' || $x['status'] === 'warn'; }));
    }

    public static function render(array $checks): string
    {
        $icon = ['ok' => ['✔', '#16a34a'], 'warn' => ['!', '#d97706'], 'fail' => ['✖', '#dc2626'], 'info' => ['i', '#2563eb']];
        $h = function (string $s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
        $html = '<div class="gsd-grid"><div class="gsd-block wide"><span class="gsd-pill">DIAGNÓSTICO DEL SISTEMA</span><ul class="gsd-list">';
        foreach ($checks as $x) {
            [$sym, $col] = $icon[$x['status']];
            $html .= '<li style="align-items:flex-start"><span style="flex:none;width:22px;height:22px;border-radius:50%;background:' . $col . '1a;color:' . $col . ';font-weight:700;text-align:center;line-height:22px">' . $sym . '</span>'
                . '<span class="t"><b>' . $h($x['title']) . '</b><br><span class="n">' . $h($x['detail']) . '</span>'
                . ($x['fix'] !== '' && $x['status'] !== 'ok' ? '<br><span style="color:#374151">→ ' . $h($x['fix']) . '</span>' : '') . '</span></li>';
        }
        return $html . '</ul></div></div>';
    }
}
