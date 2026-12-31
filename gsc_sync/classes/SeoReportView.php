<?php
/** Renders the audit report as HTML for the module page. No PrestaShop dependencies. */
require_once __DIR__ . "/FixAdvisor.php";

class SeoReportView
{
    const LABEL = ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja'];
    const COLOR = ['high' => '#dc2626', 'medium' => '#d97706', 'low' => '#6b7280'];

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function delta(float $cur, float $prev): string
    {
        if ($prev <= 0) {
            return '';
        }
        $d = ($cur / $prev - 1) * 100;
        return ' <span style="font-size:12px;color:' . ($d >= 0 ? '#16a34a' : '#dc2626') . '">' . ($d >= 0 ? '+' : '') . number_format($d, 0, ',', '') . '%</span>';
    }

    /** Search Console summary, or a hint when it is not connected / failed. */
    public static function renderGsc(?array $g, string $error): string
    {
        if (!$g) {
            if ($error === 'not_configured' || $error === '') {
                return '<div class="alert alert-info">Conecta Search Console (más abajo) para ver clics, impresiones y recomendaciones basadas en búsquedas reales.</div>';
            }
            return '<div class="alert alert-warning">No se pudieron leer los datos de Search Console: ' . self::h($error) . '</div>';
        }
        $c = $g['cur'];
        $p = $g['prev'];
        $cell = function (string $label, string $value, string $delta) {
            return '<div style="background:#f9fafb;padding:10px 16px;border-radius:6px;min-width:130px"><div style="font-size:12px;color:#6b7280">' . $label
                . '</div><div style="font-size:22px;font-weight:600">' . $value . $delta . '</div></div>';
        };
        $html = '<h4 style="margin:18px 0 8px">Search Console · ' . self::h($g['period']) . '</h4><div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">'
            . $cell('Clics', number_format($c['clicks'], 0, ',', '.'), self::delta($c['clicks'], $p['clicks']))
            . $cell('Impresiones', number_format($c['impressions'], 0, ',', '.'), self::delta($c['impressions'], $p['impressions']))
            . $cell('CTR', number_format($c['ctr'] * 100, 1, ',', '') . '%', '')
            . $cell('Posición media', number_format($c['position'], 1, ',', ''), '') . '</div>';
        $table = function (string $title, array $rows, bool $isPage) {
            $t = '<div style="flex:1;min-width:300px"><b>' . $title . '</b><table class="table" style="font-size:12px"><thead><tr><th></th><th>Clics</th><th>Imp.</th><th>Pos.</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $name = $isPage ? preg_replace('#^https?://[^/]+#', '', $r['name']) : $r['name'];
                $t .= '<tr><td style="max-width:260px;overflow:hidden;text-overflow:ellipsis">' . self::h((string) $name) . '</td><td>' . $r['clicks'] . '</td><td>' . $r['impressions']
                    . '</td><td>' . number_format($r['position'], 1, ',', '') . '</td></tr>';
            }
            return $t . '</tbody></table></div>';
        };
        $html .= '<details style="margin-bottom:14px"><summary style="cursor:pointer">Principales búsquedas y páginas</summary><div style="display:flex;gap:20px;flex-wrap:wrap">'
            . $table('Búsquedas', $g['top_queries'], false) . $table('Páginas', $g['top_pages'], true) . '</div>'
            . (!empty($g['truncated']) ? '<p class="text-muted" style="font-size:12px">Se analizan las 5.000 combinaciones búsqueda-página con más impresiones.</p>' : '') . '</details>';
        return $html;
    }

    public static function render(?array $report): string
    {
        if (!$report) {
            return '<p class="text-muted">Todavía no hay ningún análisis. Pulsa «Analizar ahora».</p>';
        }
        $f = $report['findings'];
        $gscBlock = self::renderGsc($report['gsc'] ?? null, (string) ($report['gsc_error'] ?? ''));
        $n = ['high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($f as $x) {
            $n[$x['severity']]++;
        }
        $score = (int) $report['score'];
        $color = $score >= 80 ? '#16a34a' : ($score >= 50 ? '#d97706' : '#dc2626');
        $html = '<div style="display:flex;gap:24px;align-items:center;margin:8px 0 16px">'
            . '<div style="font-size:42px;font-weight:700;color:' . $color . '">' . $score . '<span style="font-size:16px;color:#6b7280">/100</span></div>'
            . '<div>Analizado el ' . self::h((string) $report['generated']) . '<br>'
            . '<b style="color:' . self::COLOR['high'] . '">' . $n['high'] . ' prioridad alta</b> · '
            . '<b style="color:' . self::COLOR['medium'] . '">' . $n['medium'] . ' media</b> · '
            . '<span style="color:' . self::COLOR['low'] . '">' . $n['low'] . ' baja</span>'
            . ' · ' . (int) ($report['pages_ok'] ?? 0) . ' páginas de muestra y ' . (int) ($report['entities'] ?? 0) . ' fichas revisadas</div></div>';
        $html .= $gscBlock;
        if (!$f) {
            return $html . '<div class="alert alert-success">No se han encontrado problemas.</div>';
        }
        return $html . self::findings($f);
    }

    const PAGE_SIZE = 10;

    /** Affected items grouped by page: [[title, url, lines[]]]. Items of the same page (e.g. several searches) share one entry. */
    public static function groupItems(array $items): array
    {
        $groups = [];
        foreach ($items as $it) {
            $key = ($it['url'] ?? '') !== '' && isset($it['detail']) ? $it['url'] : 'i' . count($groups);
            if (!isset($groups[$key])) {
                $groups[$key] = ['title' => (string) ($it['page_label'] ?? $it['label']), 'url' => (string) ($it['url'] ?? ''), 'lines' => [],
                    'edit_url' => (string) ($it['edit_url'] ?? ''), 'fix' => $it['fix'] ?? null, 'text' => $it['text'] ?? null, 'r404' => (int) ($it['r404'] ?? 0)];
            }
            if (isset($it['detail'])) {
                $groups[$key]['lines'][] = (string) $it['detail'];
            }
        }
        return array_values($groups);
    }

    /** «Editar en PrestaShop» link and, for text findings, the draft of title and description to review, edit and save. */
    /** «Qué conviene hacer» checklist: ticked when the draft already meets it. */
    private static function tips(array $tips): string
    {
        if (!$tips) {
            return '';
        }
        $li = '';
        foreach ($tips as [$done, $text]) {
            $li .= '<li style="display:block;font-size:12.5px;line-height:1.6"><span style="color:' . ($done ? '#16a34a' : '#b45309') . ';font-weight:700">' . ($done ? '✔' : '○') . '</span> ' . self::h($text) . '</li>';
        }
        return '<div class="gsd-where" style="margin:8px 0"><b>Qué conviene hacer</b> <span class="gsd-k">(✔ ya lo cumple el borrador · ○ revísalo tú)</span><ul class="gsd-list" style="margin:6px 0 0">' . $li . '</ul></div>';
    }

    public static function editor(array $g, string $action, string $back): string
    {
        $links = $g['edit_url'] !== '' ? '<a class="gsd-act" href="' . self::h($g['edit_url']) . '" target="_blank" rel="noopener">Editar en PrestaShop ↗</a>' : '';
        $fix = $g['fix'];
        if (!empty($g['r404']) && $action !== '') {
            $f = function (string $do, string $label, string $cls) use ($g, $action, $back) {
                return '<form method="post" action="' . self::h($action) . '" style="display:inline"><input type="hidden" name="r404_id" value="' . (int) $g['r404'] . '"><input type="hidden" name="gsd_back" value="' . self::h($back) . '">'
                    . '<button class="btn ' . $cls . ' btn-sm" name="r404_action" value="' . $do . '">' . $label . '</button></form> ';
            };
            return '<div class="gsd-ra"><form method="post" action="' . self::h($action) . '" style="display:inline-flex;gap:6px;flex-wrap:wrap;align-items:center"><input type="hidden" name="r404_id" value="' . (int) $g['r404'] . '"><input type="hidden" name="gsd_back" value="' . self::h($back) . '">'
                . '<input class="form-control" style="width:280px;display:inline-block" name="r404_target" placeholder="Destino: /categoria o URL de tu tienda">'
                . '<button class="btn btn-primary btn-sm" name="r404_action" value="redirect">Redirigir (301)</button></form> '
                . $f('gone', 'Eliminada (410)', 'btn-default') . $f('ignore', 'Ignorar', 'btn-default') . '</div>';
        }
        if (!empty($g['text']) && $action !== '') {
            $x = $g['text'];
            $now = trim(strip_tags((string) $x['current']));
            return '<div class="gsd-ra">' . $links . '</div><details class="gsd-edit"><summary class="gsd-act">' . ($x['saved'] ? '✔ Guardado · ver o cambiar de nuevo' : 'Ver borrador del texto y editar') . '</summary>'
                . '<form method="post" action="' . self::h($action) . '"><input type="hidden" name="text_save" value="1"><input type="hidden" name="text_id" value="' . (int) $x['id'] . '"><input type="hidden" name="gsd_back" value="' . self::h($back) . '">'
                . '<p class="gsd-why">Borrador con datos reales de tu tienda (productos, marcas, subcategorías). Lo que solo tú sabes está marcado como «[COMPLETAR: …]»: sustitúyelo por tu texto; mientras queden marcas no se puede guardar. '
                . 'Etiquetas permitidas: &lt;p&gt; &lt;h2&gt; &lt;h3&gt; &lt;ul&gt; &lt;ol&gt; &lt;li&gt; &lt;strong&gt; &lt;em&gt;. Apunta a 100–300 palabras.</p>'
                . '<label>Texto de la categoría <span class="gsd-k">Ahora: ' . ($now === '' ? '<i>vacío</i>' : '«' . self::h(mb_substr($now, 0, 120)) . (mb_strlen($now) > 120 ? '…' : '') . '»') . '</span></label>'
                . '<textarea class="form-control" name="text_html" rows="10">' . self::h((string) $x['draft']) . '</textarea>'
                . '<button class="btn btn-primary btn-sm" type="submit" style="margin-top:8px">Guardar en la tienda</button> <span class="gsd-k">Se puede deshacer después.</span></form></details>';
        }
        if (!$fix || $action === '') {
            return $links !== '' ? '<div class="gsd-ra">' . $links . '</div>' : '';
        }
        $cur = function (string $v) { return $v === '' ? '<i>vacío (Google usa el nombre de la página)</i>' : '«' . self::h($v) . '» · ' . mb_strlen($v) . ' caracteres'; };
        $host = (string) parse_url($g['url'], PHP_URL_HOST) . (string) parse_url($g['url'], PHP_URL_PATH);
        $form = '<details class="gsd-edit"><summary class="gsd-act">' . ($fix['saved'] ? '✔ Guardado · ver o cambiar de nuevo' : 'Ver propuesta y editar') . '</summary>'
            . '<form method="post" action="' . self::h($action) . '" data-host="' . self::h($host) . '">'
            . '<input type="hidden" name="fix_save" value="1"><input type="hidden" name="fix_type" value="' . self::h($fix['type']) . '"><input type="hidden" name="fix_id" value="' . (int) $fix['id'] . '">'
            . '<input type="hidden" name="fix_code" value="' . self::h($fix['code']) . '"><input type="hidden" name="gsd_back" value="' . self::h($back) . '">'
            . '<p class="gsd-why">' . self::h($fix['why']) . '</p>'
            . self::tips($fix['tips'] ?? [])
            . '<label>Título SEO <span class="gsd-k">Ahora: ' . $cur($fix['current_title']) . '</span></label>'
            . '<input class="form-control" name="fix_title" maxlength="' . FixAdvisor::TITLE_FIELD_MAX . '" value="' . self::h($fix['title']) . '"><div class="gsd-cnt" data-for="fix_title" data-min="20" data-max="' . FixAdvisor::TITLE_MAX . '"></div>'
            . '<label>Meta descripción <span class="gsd-k">Ahora: ' . $cur($fix['current_description']) . '</span></label>'
            . '<textarea class="form-control" name="fix_desc" rows="3" maxlength="' . FixAdvisor::DESC_FIELD_MAX . '">' . self::h($fix['description']) . '</textarea><div class="gsd-cnt" data-for="fix_desc" data-min="' . FixAdvisor::DESC_MIN . '" data-max="160"></div>'
            . '<div class="gsd-serp"><div class="gsd-serp-u"></div><div class="gsd-serp-t"></div><div class="gsd-serp-d"></div><div class="gsd-k">Así se vería en Google (aproximado)</div></div>'
            . '<button class="btn btn-primary btn-sm" type="submit">Guardar en la tienda</button> <span class="gsd-k">Se puede deshacer después.</span>'
            . '</form></details>';
        return '<div class="gsd-ra">' . $links . '</div>' . $form;
    }

    /** The list of findings: what, why, how, and the affected pages grouped, 10 at a time, with a filter. */
    /**
     * Where a problem gets fixed: [place in words, tab to jump to or '', button label]. Items with an editor are fixed in the list itself.
     */
    public static function where(string $code, bool $editable): array
    {
        $map = [
            '404_pending' => ['En la pestaña «Errores 404»: cada URL tiene un campo para su destino y los botones Redirigir, Eliminada o Ignorar. Pulsa el enlace ↗ para ver qué encuentra el visitante.', '404', 'Ir a Errores 404'],
            'gsc_' => ['En cada fila: pulsa el enlace ↗ para ver la página y usa «Editar» para cambiar su título o descripción sin salir de aquí.', '', ''],
            'psi_' => ['En la pestaña «Velocidad» verás cada recomendación de Google con la página afectada.', 'speed', 'Ir a Velocidad'],
            'idx_' => ['En la pestaña «Search Console», sección de indexación, ves qué páginas Google no indexa y por qué.', 'gsc', 'Ir a Search Console'],
            'sd_' => ['En la pestaña «Datos estructurados»: cada página dice qué tiene, qué añade SEOrganic y qué falta.', 'schema', 'Ir a Datos estructurados'],
            'robots_' => ['En el archivo robots.txt de tu tienda (Parámetros de la tienda › Tráfico y SEO › SEO y URLs, o en la raíz del servidor).', '', ''],
            'filters_' => ['En el módulo de filtros de tu tienda y en robots.txt: se bloquean las combinaciones de filtros para que Google no las rastree.', '', ''],
            'struct_' => ['En el catálogo de PrestaShop (Catálogo › Productos / Categorías): usa los enlaces ↗ de la lista para abrir cada elemento.', '', ''],
            'page_unreachable' => ['En tu servidor o hosting: la página no respondió. Ábrela con el enlace ↗ para comprobarlo.', '', ''],
        ];
        foreach ($map as $prefix => $w) {
            if (strpos($code, $prefix) === 0) {
                return $w;
            }
        }
        return [$editable ? 'En cada fila: usa «Editar» para cambiar el texto aquí mismo, o el enlace ↗ para abrir la página.' : 'Abre cada página con el enlace ↗ y aplica la solución de arriba.', '', ''];
    }

    public static function findings(array $f, string $action = '', string $back = 'audit', string $mode = ''): string
    {
        $html = '';
        foreach ($f as $x) {
            $sev = in_array($x['severity'], ['high', 'medium', 'low'], true) ? $x['severity'] : 'low';
            $html .= '<details class="gsd-f ' . $sev . '"><summary><span class="gsd-chip ' . $sev . '">' . self::LABEL[$sev] . '</span> <b>' . self::h($x['title']) . '</b> '
                . (!empty($x['reopened']) ? '<span class="gsd-chip" style="background:#fef3c7;color:#b45309">Reabierto: sigue apareciendo</span> ' : '')
                . '<span class="gsd-k">' . (int) $x['count'] . ' afectad' . ($x['count'] == 1 ? 'a' : 'as') . '</span>'
                . ($x['auto'] ? ' <span class="label label-success">se corrige solo</span>' : '') . '</summary>'
                . '<p><b>Por qué importa:</b> ' . self::h($x['why']) . '</p>'
                . '<p><b>Cómo arreglarlo:</b> ' . self::h($x['fix']) . '</p>';
            $groups = self::groupItems($x['items']);
            if ($mode !== '' && $action !== '' && !empty($x['code'])) {
                $html .= '<form method="post" action="' . self::h($action) . '" class="gsd-state"><input type="hidden" name="finding_code" value="' . self::h((string) $x['code']) . '">'
                    . ($mode === 'open'
                        ? '<button class="btn btn-default btn-sm" name="finding_state" value="resolved" title="Se oculta hasta el próximo análisis; si sigue ahí, volverá a salir">✔ Ya lo he arreglado</button> '
                          . '<button class="btn btn-default btn-sm" name="finding_state" value="ignored" title="No me interesa: se oculta hasta que lo reabras">Ignorar este problema</button>'
                        : '<button class="btn btn-default btn-sm" name="finding_state" value="open">Reabrir</button>')
                    . '</form>';
            }
            [$place, $tab, $btn] = self::where((string) ($x['code'] ?? ''), (bool) array_filter($groups, function ($g) { return !empty($g['fix']); }));
            $html .= '<div class="gsd-where"><b>Dónde:</b> ' . self::h($place) . ($tab !== '' ? ' <a class="gsd-go" data-goto="' . self::h($tab) . '">' . self::h($btn) . ' →</a>' : '') . '</div>';
            if ($groups) {
                if (count($groups) > self::PAGE_SIZE) {
                    $html .= '<input type="search" class="form-control gsd-filter" placeholder="Filtrar la lista…" '
                        . 'oninput="var v=this.value.toLowerCase(),r=this.parentNode.querySelectorAll(\'.gsd-row\'),i;for(i=0;i<r.length;i++){r[i].style.display=v?(r[i].getAttribute(\'data-q\').indexOf(v)>-1?\'block\':\'none\'):\'\';}">';
                }
                $html .= '<div class="gsd-rows">';
                foreach ($groups as $i => $g) {
                    $q = mb_strtolower($g['title'] . ' ' . implode(' ', $g['lines']));
                    $title = $g['url'] !== '' ? '<a href="' . self::h($g['url']) . '" target="_blank" rel="noopener">' . self::h($g['title']) . ' ↗</a>' : self::h($g['title']);
                    $html .= '<div class="gsd-row' . ($i >= self::PAGE_SIZE ? ' hid' : '') . '" data-q="' . self::h($q) . '"><div class="gsd-rt">' . $title
                        . (count($g['lines']) > 1 ? ' <span class="gsd-k">' . count($g['lines']) . ' búsquedas</span>' : '') . '</div>';
                    foreach ($g['lines'] as $l) {
                        $html .= '<div class="gsd-rl">' . self::h($l) . '</div>';
                    }
                    $html .= self::editor($g, $action, $back);
                    if ($action !== '' && $g['fix'] === null && empty($g['text']) && $g['edit_url'] === '' && FixAdvisor::editable((string) ($x['code'] ?? '')) && empty($g['r404'])) {
                        $html .= '<div class="gsd-ra"><span class="gsd-k">No se puede editar desde aquí: no es un producto, una categoría ni una página de contenido de PrestaShop (por ejemplo la portada, una marca o una dirección con filtros). Ábrela con el enlace ↗ y cámbiala en PrestaShop.</span></div>';
                    }
                    $html .= '</div>';
                }
                $html .= '</div>';
                if (count($groups) > self::PAGE_SIZE) {
                    $html .= '<a class="gsd-link" onclick="var p=this.parentNode,r=p.querySelectorAll(\'.gsd-row.hid\'),i;for(i=0;i<' . self::PAGE_SIZE . '&&i<r.length;i++){r[i].className=\'gsd-row\';}'
                        . 'if(!p.querySelector(\'.gsd-row.hid\')){this.style.display=\'none\';}">Mostrar ' . self::PAGE_SIZE . ' más (quedan ' . (count($groups) - self::PAGE_SIZE) . ')</a>';
                }
                if ($x['count'] > count($x['items'])) {
                    $html .= '<p class="text-muted" style="margin-top:8px">Se muestran los ' . count($x['items']) . ' de mayor impacto de ' . (int) $x['count'] . '.</p>';
                }
            }
            $html .= '</details>';
        }
        return $html;
    }
}
