<?php
/** Structured data tab: what each sample page declares, what is missing, and the forms for what this module adds. No PrestaShop dependencies. */
class SchemaView
{
    const TYPES = [
        'product' => ['Producto', 'Precio, disponibilidad, marca y referencia reales de cada ficha (Product + Offer).'],
        'breadcrumb' => ['Ruta de navegación', 'Inicio › Categoría › Producto en fichas y categorías (BreadcrumbList).'],
        'organization' => ['Empresa y sitio web', 'Nombre, logotipo, redes y contacto en la portada (Organization y WebSite).'],
        'local' => ['Tiendas físicas', 'Dirección, teléfono y horario de tus tiendas (LocalBusiness), si tienes tiendas configuradas.'],
        'og' => ['Open Graph', 'Título, descripción e imagen al compartir en redes y mensajería.'],
    ];

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** What every sample page declares. */
    public static function pages(?array $schema): string
    {
        if (!$schema) {
            return '<div class="alert alert-info">Todavía no hay datos: pulsa «Analizar ahora» para leer los datos estructurados de tu portada, un producto, una categoría y la página de contacto.</div>';
        }
        $html = '<div class="gsd-grid">';
        foreach ($schema as $kind => $p) {
            $rows = '';
            $nodes = array_values(array_filter($p['nodes'], function ($n) { return $n['top']; }));
            foreach ($nodes as $n) {
                $ok = !$n['missing_required'] && !$n['missing_recommended'];
                $state = $n['missing_required'] ? '<span class="gsd-chip high">Faltan obligatorios: ' . self::h(implode(', ', $n['missing_required'])) . '</span>'
                    : ($n['missing_recommended'] ? '<span class="gsd-chip medium">Recomendado: ' . self::h(implode(', ', $n['missing_recommended'])) . '</span>'
                        : ($n['known'] ? '<span class="gsd-chip" style="background:#dcfce7;color:#15803d">Completo</span>' : '<span class="gsd-chip low">Sin reglas propias</span>'));
                $rows .= '<li style="display:block"><b>' . self::h($n['type']) . '</b> ' . $state
                    . ($n['json'] !== '' ? '<details class="gsd-json"><summary class="gsd-link">Ver JSON-LD</summary><pre>' . self::h($n['json']) . '</pre></details>' : '') . '</li>';
            }
            $micro = $p['microdata'] ? '<div class="gsd-k" style="margin-top:6px">Microdatos del tema: ' . self::h(implode(', ', $p['microdata'])) . '</div>' : '';
            $err = $p['errors'] ? '<div class="gsd-chip high" style="margin:0 16px 8px;display:inline-block">' . (int) $p['errors'] . ' bloque(s) con errores de sintaxis</div>' : '';
            $test = 'https://search.google.com/test/rich-results?url=' . rawurlencode($p['url']);
            $html .= '<div class="gsd-block wide"><span class="gsd-pill blue">' . self::h(mb_strtoupper($p['label'])) . '</span>'
                . '<div class="gsd-empty" style="margin-bottom:8px"><a href="' . self::h($p['url']) . '" target="_blank" rel="noopener">' . self::h($p['url']) . ' ↗</a> · '
                . '<a href="' . self::h($test) . '" target="_blank" rel="noopener">Probar en Google ↗</a></div>' . $err
                . ($rows !== '' ? '<ul class="gsd-list">' . $rows . '</ul>' : '<div class="gsd-empty">No declara ningún dato estructurado.</div>') . $micro . '</div>';
        }
        return $html . '</div>';
    }

    /** Switches for what the module adds and the company data it uses. */
    public static function settings(array $types, array $org, string $action, array $autoOn, array $hints): string
    {
        $boxes = '';
        foreach (self::TYPES as $k => [$label, $desc]) {
            $boxes .= '<div class="checkbox"><label><input type="checkbox" name="sd_type[]" value="' . $k . '"' . (!empty($types[$k]) ? ' checked' : '') . '> <b>' . self::h($label) . '</b> '
                . '<span class="text-muted">' . self::h($desc) . '</span></label></div>';
        }
        $same = implode("\n", (array) ($org['sameas'] ?? []));
        return '<div class="gsd-grid"><div class="gsd-block"><span class="gsd-pill">LO QUE AÑADE EL MÓDULO</span><div style="padding:0 16px">'
            . '<p class="text-muted" style="margin-top:0">Solo añade lo que la página no tenga ya (lo comprueba el análisis) y nunca inventa valoraciones. '
            . (!empty($autoOn['auto']) ? '' : '<b>Ahora está desactivado en la pestaña Auditoría.</b> ') . '</p>'
            . '<form method="post" action="' . self::h($action) . '">' . $boxes
            . '<button class="btn btn-primary" name="sd_types_save" value="1">Guardar</button></form></div></div>'
            . '<div class="gsd-block"><span class="gsd-pill green">DATOS DE TU EMPRESA</span><div style="padding:0 16px">'
            . '<form method="post" action="' . self::h($action) . '">'
            . '<label>Logotipo (URL)</label><input class="form-control" name="org_logo" value="' . self::h((string) ($org['logo'] ?? '')) . '" placeholder="' . self::h((string) ($hints['logo'] ?? '')) . '">'
            . '<div class="gsd-k">Vacío: se usa el logotipo de la tienda.</div>'
            . '<label>Perfiles oficiales en redes (uno por línea)</label><textarea class="form-control" rows="4" name="org_sameas" placeholder="https://www.facebook.com/tutienda">' . self::h($same) . '</textarea>'
            . '<label>Teléfono de atención al cliente</label><input class="form-control" name="org_phone" value="' . self::h((string) ($org['phone'] ?? '')) . '" placeholder="+34 600 000 000">'
            . '<label>Email de atención al cliente</label><input class="form-control" name="org_email" value="' . self::h((string) ($org['email'] ?? '')) . '" placeholder="info@tutienda.es">'
            . '<p style="margin-top:12px"><button class="btn btn-primary" name="sd_org_save" value="1">Guardar datos</button></p></form></div></div></div>';
    }
}
