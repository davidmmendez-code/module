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

    const STATUS = [
        'ok' => ['Ya lo tiene', '#dcfce7', '#15803d'],
        'auto' => ['Lo añade SEOrganic', '#dbeafe', '#1d4ed8'],
        'todo' => ['Falta', '#fee2e2', '#b91c1c'],
        'info' => ['Aviso', '#fef3c7', '#b45309'],
    ];

    /** Plain-language explanation of the tab. */
    public static function intro(): string
    {
        return '<div class="alert alert-info" style="margin-bottom:14px"><b>¿Qué es esto?</b> Los <b>datos estructurados</b> (schema) son información que se añade a cada página, invisible para el cliente, '
            . 'para que Google entienda qué es (un producto, su precio, tu empresa…) y pueda mostrar más datos en los resultados: precio, estrellas, ruta de navegación, logotipo… '
            . 'Abajo ves, <b>página por página</b>, lo que Google puede mostrar, lo que ya tienes, lo que añade SEOrganic por ti y lo que falta, con qué hacer en cada caso.</div>';
    }

    /**
     * What every sample page declares and what to do about it.
     * @param array $ctx on (type switches), auto, replace, org: what the module will publish (see SchemaAdvisor)
     */
    public static function pages(?array $schema, array $ctx = []): string
    {
        if (!$schema) {
            return self::intro() . '<div class="alert alert-warning">Todavía no hay datos: pulsa «Analizar ahora» (arriba a la derecha) para leer los datos estructurados de tu portada, un producto, una categoría y la página de contacto.</div>';
        }
        $html = self::intro() . '<div class="gsd-grid">';
        foreach ($schema as $kind => $p) {
            $advice = SchemaAdvisor::advise($kind, $p, ['kind' => $kind] + $ctx);
            $color = $advice['problems'] ? '#b91c1c' : (strpos($advice['summary'], 'Faltan') === 0 ? '#b45309' : '#15803d');
            $problems = '';
            foreach ($advice['problems'] as $pr) {
                $problems .= '<li style="display:block;color:#b91c1c">⚠ ' . self::h($pr) . '</li>';
            }
            $checks = '';
            foreach ($advice['checks'] as $c) {
                [$label, $bg, $fg] = self::STATUS[$c['status']];
                $checks .= '<li style="align-items:flex-start"><span class="gsd-chip" style="flex:none;min-width:130px;text-align:center;background:' . $bg . ';color:' . $fg . '">' . $label . '</span>'
                    . '<span class="t"><b>' . self::h($c['label']) . '</b><br><span class="n">' . self::h($c['detail']) . '</span></span></li>';
            }
            $detail = '';
            foreach (array_values(array_filter($p['nodes'], function ($n) { return $n['top']; })) as $n) {
                $state = $n['missing_required'] ? 'faltan datos obligatorios: ' . implode(', ', $n['missing_required'])
                    : ($n['missing_recommended'] ? 'se recomienda añadir: ' . implode(', ', $n['missing_recommended']) : ($n['known'] ? 'completo' : 'no requiere nada'));
                $detail .= '<li style="display:block"><b>' . self::h(SchemaAdvisor::name($n['type'])) . '</b> <span class="gsd-k">(' . self::h($n['type']) . ') · ' . self::h($state) . '</span>'
                    . ($n['json'] !== '' ? '<details class="gsd-json"><summary class="gsd-link">Ver código</summary><pre>' . self::h($n['json']) . '</pre></details>' : '') . '</li>';
            }
            $test = 'https://search.google.com/test/rich-results?url=' . rawurlencode($p['url']);
            $html .= '<div class="gsd-block wide"><span class="gsd-pill blue">' . self::h(mb_strtoupper($p['label'])) . '</span>'
                . '<div class="gsd-empty" style="margin-bottom:6px"><a href="' . self::h($p['url']) . '" target="_blank" rel="noopener">' . self::h($p['url']) . ' ↗</a> · '
                . '<a href="' . self::h($test) . '" target="_blank" rel="noopener">Comprobar en Google ↗</a></div>'
                . '<div class="gsd-empty" style="margin-bottom:8px;font-weight:600;color:' . $color . '">' . self::h($advice['summary']) . '</div>'
                . ($problems !== '' ? '<ul class="gsd-list">' . $problems . '</ul>' : '')
                . ($checks !== '' ? '<ul class="gsd-list">' . $checks . '</ul>' : '<div class="gsd-empty">Esta página no tiene recomendaciones específicas.</div>')
                . '<div class="gsd-empty" style="margin-top:8px"><details><summary class="gsd-link">Detalle técnico: qué declara esta página (' . count($p['nodes']) . ' elementos)</summary>'
                . ($detail !== '' ? '<ul class="gsd-list">' . $detail . '</ul>' : '<p>No declara ningún dato estructurado.</p>')
                . ($p['microdata'] ? '<p class="gsd-k">Microdatos del tema: ' . self::h(implode(', ', $p['microdata'])) . '</p>' : '') . '</details></div></div>';
        }
        return $html . '</div>';
    }

    /** Switches for what the module adds and the company data it uses. */
    public static function settings(array $types, array $org, string $action, array $autoOn, array $hints, bool $replace = false): string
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
            . '<hr><div class="checkbox"><label><input type="checkbox" name="sd_replace" value="1"' . ($replace ? ' checked' : '') . '> <b>Usar los datos de SEOrganic en lugar de los del tema</b> '
            . '<span class="text-muted">Quita de la portada la «empresa» y el «sitio web» que publica el tema (incompletos o repetidos) y publica los de SEOrganic, con tus redes y contacto. Solo afecta a esos dos tipos en la portada.</span></label></div>'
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
