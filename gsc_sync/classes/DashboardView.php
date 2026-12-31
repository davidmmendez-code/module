<?php
/** Semrush-style dashboard: blocks with a coloured label and metric columns, plus horizontal tabs. No PrestaShop dependencies. */
class DashboardView
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    public static function styles(): string
    {
        return '<style>
.gsd{--p:#6d28d9;--ink:#111827;--mut:#6b7280;--line:#e5e7eb;font-family:inherit;color:var(--ink);margin:-4px 0 20px}
.gsd *{box-sizing:border-box}
.gsd-head{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:0 0 14px}
.gsd-head h2{margin:0;font-size:22px;font-weight:700}.gsd-head .dom{color:var(--mut);font-size:15px}
.gsd-head .sp{flex:1}.gsd-head .when{color:var(--mut);font-size:12px}
.gsd-tabs{display:flex;gap:2px;border-bottom:1px solid var(--line);margin-bottom:18px;overflow-x:auto}
.gsd-tabs a{padding:10px 16px;color:var(--mut);font-weight:600;text-decoration:none;border-bottom:3px solid transparent;white-space:nowrap;cursor:pointer}
.gsd-tabs a:hover{color:var(--ink)}.gsd-tabs a.on{color:var(--p);border-bottom-color:var(--p)}
.gsd-tabs .bd{display:inline-block;min-width:20px;padding:0 6px;margin-left:6px;border-radius:10px;background:#ede9fe;color:var(--p);font-size:11px;text-align:center}
.gsd-tab{display:none}.gsd-tab.on{display:block}
.gsd-grid{display:flex;gap:16px;flex-wrap:wrap;margin-bottom:16px}
.gsd-block{background:#fff;border:1px solid var(--line);border-radius:12px;padding:0 0 16px;flex:1 1 320px;min-width:300px;box-shadow:0 1px 2px #0000000a}
.gsd-block.wide{flex:2 1 640px}
.gsd-pill{display:inline-block;margin:0 0 12px;padding:5px 14px;border-radius:0 0 10px 0;font-size:12px;font-weight:700;letter-spacing:.03em;background:#ede9fe;color:var(--p)}
.gsd-pill.green{background:#dcfce7;color:#15803d}.gsd-pill.blue{background:#dbeafe;color:#1d4ed8}.gsd-pill.amber{background:#fef3c7;color:#b45309}.gsd-pill.pink{background:#fce7f3;color:#be185d}
.gsd-cols{display:flex;padding:0 16px}
.gsd-col{flex:1;padding:0 14px;border-left:1px solid var(--line);min-width:0}.gsd-col:first-child{padding-left:0;border-left:0}
.gsd-k{font-size:12px;color:var(--mut);white-space:nowrap}.gsd-v{font-size:26px;font-weight:700;line-height:1.2}
.gsd-d{font-size:12px;font-weight:600}.gsd-up{color:#16a34a}.gsd-down{color:#dc2626}
.gsd-ring{display:flex;align-items:center;gap:16px;padding:0 16px}.gsd-ring svg{width:96px;height:96px;flex:none}
.gsd-sev{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
.gsd-chip{padding:2px 10px;border-radius:12px;font-size:12px;font-weight:600}
.gsd-chip.high{background:#fee2e2;color:#b91c1c}.gsd-chip.medium{background:#fef3c7;color:#b45309}.gsd-chip.low{background:#f3f4f6;color:#4b5563}
.gsd-list{list-style:none;margin:0;padding:0 16px}.gsd-list li{display:flex;gap:10px;align-items:center;padding:9px 0;border-top:1px solid #f3f4f6}
.gsd-list li:first-child{border-top:0}.gsd-dot{width:9px;height:9px;border-radius:50%;flex:none}
.gsd-list .t{flex:1;font-size:13px}.gsd-list .n{color:var(--mut);font-size:12px}
.gsd-empty{padding:0 16px;color:var(--mut);font-size:13px}
.gsd-link{cursor:pointer;color:var(--p);font-weight:600;font-size:12px}
.gsd-f{background:#fff;border:1px solid var(--line);border-left:4px solid #9ca3af;border-radius:8px;padding:10px 14px;margin-bottom:8px}
.gsd-f.high{border-left-color:#dc2626}.gsd-f.medium{border-left-color:#d97706}
.gsd-f summary{cursor:pointer;display:flex;gap:8px;align-items:center;flex-wrap:wrap}.gsd-f p{margin:10px 0 0;color:var(--ink)}
.gsd-filter{max-width:320px;margin:12px 0 6px}
.gsd-rows{margin-top:8px;border-top:1px solid #f3f4f6}.gsd-row{padding:8px 0;border-bottom:1px solid #f3f4f6}.gsd-row.hid{display:none}
.gsd-rt a{color:var(--ink);font-weight:600;text-decoration:none}.gsd-rt a:hover{color:var(--p);text-decoration:underline}
.gsd-rl{font-size:12px;color:var(--mut);padding-left:12px}.gsd-f .gsd-link{display:inline-block;margin-top:10px}.gsd-state{margin-top:10px}.gsd-hist td,.gsd-hist th{padding:5px 12px;font-size:13px}.gsd-where{margin-top:10px;padding:9px 12px;background:#eef2ff;border-radius:8px;font-size:13px;line-height:2}
.gsd-ra{padding:2px 0 0 12px}.gsd-act{font-size:12px;font-weight:600;color:var(--p);cursor:pointer;text-decoration:none;margin-right:12px}
.gsd-edit{padding:4px 0 0 12px}.gsd-edit form{background:#f9fafb;border:1px solid var(--line);border-radius:8px;padding:12px;margin-top:6px}
.gsd-edit label{display:block;font-weight:600;margin:10px 0 4px}.gsd-edit label .gsd-k{font-weight:400}.gsd-why{margin:0!important;color:#374151;font-size:13px}
.gsd-edit .form-control,.gsd-block .form-control{width:100%;box-sizing:border-box}
.gsd-json pre{background:#111827;color:#e5e7eb;border-radius:8px;padding:10px;max-height:260px;overflow:auto;font-size:12px;margin-top:6px}
.gsd-block label{display:block;font-weight:600;margin:10px 0 4px}
.gsd-cnt{font-size:12px;color:var(--mut);margin-top:2px}.gsd-cnt.ok{color:#16a34a}.gsd-cnt.bad{color:#d97706}
.gsd-serp{background:#fff;border:1px solid var(--line);border-radius:8px;padding:10px 14px;margin:12px 0;font-family:Arial,sans-serif}
.gsd-serp-u{font-size:12px;color:#202124;white-space:nowrap;overflow:hidden}.gsd-serp-t{font-size:20px;color:#1a0dab;line-height:1.3;margin:2px 0}
.gsd-serp-d{font-size:14px;color:#4d5156;line-height:1.5}
.gsd-plan{list-style:none;counter-reset:p;margin:0;padding:0 16px}.gsd-plan li{counter-increment:p;display:flex;gap:12px;align-items:center;padding:10px 0;border-top:1px solid #f3f4f6}
.gsd-plan li:first-child{border-top:0}.gsd-plan li:before{content:counter(p);flex:none;width:28px;height:28px;border-radius:50%;background:#ede9fe;color:var(--p);font-weight:700;text-align:center;line-height:28px}
.gsd-plan .t{flex:1}.gsd-go{flex:none;padding:6px 14px;border-radius:6px;background:var(--p);color:#fff!important;font-weight:600;font-size:12px;cursor:pointer;text-decoration:none}
.gsd .panel{border:1px solid var(--line);border-radius:12px;box-shadow:none}
.gsd .btn-primary{background:var(--p);border-color:var(--p)}
@media(max-width:700px){.gsd-cols{flex-wrap:wrap;row-gap:12px}.gsd-col{flex:1 1 40%}}
</style>';
    }

    public static function script(): string
    {
        return '<script>(function(){var r=document.querySelector(".gsd");if(!r)return;
function go(id){var t=r.querySelectorAll(".gsd-tabs a"),s=r.querySelectorAll(".gsd-tab"),i;
for(i=0;i<t.length;i++){t[i].className=t[i].getAttribute("data-tab")===id?"on":"";}
for(i=0;i<s.length;i++){s[i].className="gsd-tab"+(s[i].getAttribute("data-tab")===id?" on":"");}}
r.addEventListener("click",function(e){var a=e.target;while(a&&a!==r&&!a.getAttribute("data-tab")&&!a.getAttribute("data-goto")){a=a.parentNode;}
if(!a||a===r)return;var id=a.getAttribute("data-goto")||(a.parentNode.className.indexOf("gsd-tabs")>-1?a.getAttribute("data-tab"):null);
if(id){e.preventDefault();go(id);}});
var K="gsdState";
function key(d){var f=d.closest?d.closest(".gsd-f"):null,w=d.closest?d.closest(".gsd-row"):null,sm=function(x){var y=x&&x.querySelector("summary");return y?y.textContent.replace(/[0-9]+/g,"").replace(/\s+/g," ").trim():"";};
return (w?w.getAttribute("data-q")+"|":"")+(f&&f!==d?sm(f)+"|":"")+sm(d);}
function save(e){var o=[],d=r.querySelectorAll("details"),i,a=r.querySelector(".gsd-tabs a.on"),w=e&&e.target&&e.target.closest?e.target.closest(".gsd-row"):null;
for(i=0;i<d.length;i++){if(d[i].open)o.push(key(d[i]));}
try{sessionStorage.setItem(K,JSON.stringify({t:Date.now(),y:window.pageYOffset,q:w?w.getAttribute("data-q"):"",top:w?w.getBoundingClientRect().top:0,tab:a?a.getAttribute("data-tab"):"",o:o}));}catch(x){}}
r.addEventListener("submit",save,true);
var st=null;try{st=JSON.parse(sessionStorage.getItem(K)||"null");sessionStorage.removeItem(K);}catch(x){}
if(st&&Date.now()-st.t>60000){st=null;}
go((st&&st.tab)||r.getAttribute("data-active")||"summary");
if(st){var dd=r.querySelectorAll("details"),j;for(j=0;j<dd.length;j++){if(st.o.indexOf(key(dd[j]))>-1){dd[j].open=true;}}
setTimeout(function(){var rows=r.querySelectorAll(".gsd-row"),k,row=null,y=st.y;
if(st.q){for(k=0;k<rows.length;k++){if(rows[k].getAttribute("data-q")===st.q){row=rows[k];break;}}}
if(row){if(row.className.indexOf("hid")>-1){row.className="gsd-row";}y=row.getBoundingClientRect().top+window.pageYOffset-st.top;}
window.scrollTo(0,y);
var n=r.previousElementSibling,g=0;while(n&&g<6&&!(n.className&&String(n.className).indexOf("alert")>-1)){n=n.previousElementSibling;g++;}if(n&&n.className&&String(n.className).indexOf("alert")>-1){var t=document.createElement("div");
t.style.cssText="position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;max-width:560px;padding:10px 16px;border-radius:6px;color:#fff;font-size:13px;box-shadow:0 4px 14px rgba(0,0,0,.25);background:"+(n.className.indexOf("danger")>-1?"#dc2626":"#16a34a");
t.textContent=n.textContent.replace(/\s+/g," ").trim().slice(0,200);document.body.appendChild(t);setTimeout(function(){t.parentNode&&t.parentNode.removeChild(t);},5000);}
},0);}
var cv=document.createElement("canvas").getContext("2d");
function px(t,f){cv.font=f;return cv.measureText(t).width}
function fit(t,f,m){if(px(t,f)<=m)return t;var lo=0,hi=t.length,k;while(lo<hi){k=Math.ceil((lo+hi)/2);if(px(t.slice(0,k)+"\u2026",f)<=m)lo=k;else hi=k-1}return t.slice(0,lo).replace(/\s+\S*$/,"")+"\u2026"}
function upd(f){var t=f.querySelector("[name=fix_title]"),d=f.querySelector("[name=fix_desc]"),c=f.querySelectorAll(".gsd-cnt"),i,v,e,n,ok;
for(i=0;i<c.length;i++){e=f.querySelector("[name="+c[i].getAttribute("data-for")+"]");n=e.value.length;ok=n>=+c[i].getAttribute("data-min")&&n<=+c[i].getAttribute("data-max");
c[i].className="gsd-cnt "+(ok?"ok":"bad");c[i].textContent=n+" caracteres \u00b7 recomendado "+c[i].getAttribute("data-min")+" a "+c[i].getAttribute("data-max")+(ok?" \u2714":"");}
f.querySelector(".gsd-serp-t").textContent=fit(t.value||"(sin t\u00edtulo)","20px Arial",580);
f.querySelector(".gsd-serp-d").textContent=fit(d.value||"(sin descripci\u00f3n: Google elegir\u00e1 un fragmento de la p\u00e1gina)","14px Arial",920);
f.querySelector(".gsd-serp-u").textContent=f.getAttribute("data-host");}
r.addEventListener("input",function(e){var f=e.target.form;if(f&&f.querySelector(".gsd-serp"))upd(f);});
r.addEventListener("toggle",function(e){var f=e.target.querySelector&&e.target.querySelector("form[data-host]");if(f)upd(f);},true);
})();</script>';
    }

    /** @param array $tabs id => [label, html, badge|null] */
    public static function layout(string $title, string $domain, string $when, string $headerForm, array $tabs, string $active): string
    {
        $nav = '';
        $body = '';
        foreach ($tabs as $id => [$label, $html, $badge]) {
            $nav .= '<a data-tab="' . self::h($id) . '">' . self::h($label) . ($badge ? '<span class="bd">' . self::h((string) $badge) . '</span>' : '') . '</a>';
            $body .= '<section class="gsd-tab" data-tab="' . self::h($id) . '">' . $html . '</section>';
        }
        return self::styles() . '<div class="gsd" data-active="' . self::h($active) . '"><div class="gsd-head"><h2>' . self::h($title) . '</h2>'
            . '<span class="dom">' . self::h($domain) . '</span><span class="sp"></span>'
            . '<span class="when">' . self::h($when) . '</span>' . $headerForm . '</div>'
            . '<div class="gsd-tabs">' . $nav . '</div>' . $body . '</div>' . self::script();
    }

    private static function col(string $k, string $v, string $delta = ''): string
    {
        return '<div class="gsd-col"><div class="gsd-k">' . self::h($k) . '</div><div class="gsd-v">' . $v . '</div>' . $delta . '</div>';
    }

    private static function block(string $pill, string $color, string $inner, string $class = ''): string
    {
        return '<div class="gsd-block ' . $class . '"><span class="gsd-pill ' . $color . '">' . self::h($pill) . '</span>' . $inner . '</div>';
    }

    private static function delta(float $cur, float $prev): string
    {
        if ($prev <= 0) {
            return '';
        }
        $d = ($cur / $prev - 1) * 100;
        return '<div class="gsd-d ' . ($d >= 0 ? 'gsd-up' : 'gsd-down') . '">' . ($d >= 0 ? '▲ +' : '▼ ') . number_format($d, 0, ',', '') . '%</div>';
    }

    private static function ring(int $score): string
    {
        $c = $score >= 80 ? '#16a34a' : ($score >= 50 ? '#d97706' : '#dc2626');
        $len = 2 * M_PI * 42;
        return '<svg viewBox="0 0 100 100"><circle cx="50" cy="50" r="42" fill="none" stroke="#f3f4f6" stroke-width="10"/>'
            . '<circle cx="50" cy="50" r="42" fill="none" stroke="' . $c . '" stroke-width="10" stroke-linecap="round" transform="rotate(-90 50 50)" '
            . 'stroke-dasharray="' . round($len, 1) . '" stroke-dashoffset="' . round($len * (1 - $score / 100), 1) . '"/>'
            . '<text x="50" y="57" text-anchor="middle" font-size="26" font-weight="700" fill="' . $c . '">' . $score . '</text></svg>';
    }

    /**
     * Summary blocks.
     * @param array $net pending404 (int), redirects (int), idx (array|null: label => index result)
     */
    public static function overview(?array $report, ?array $psi, array $net): string
    {
        $none = function (string $msg, string $goto, string $link) {
            return '<div class="gsd-empty">' . self::h($msg) . ' <a class="gsd-link" data-goto="' . $goto . '">' . self::h($link) . '</a></div>';
        };

        // Score
        if ($report) {
            $n = ['high' => 0, 'medium' => 0, 'low' => 0];
            foreach ($report['findings'] as $f) {
                $n[$f['severity']]++;
            }
            $score = '<div class="gsd-ring">' . self::ring((int) $report['score']) . '<div><div class="gsd-k">Problemas detectados</div><div class="gsd-v">' . count($report['findings']) . '</div>'
                . '<div class="gsd-sev"><span class="gsd-chip high">' . $n['high'] . ' alta</span><span class="gsd-chip medium">' . $n['medium'] . ' media</span><span class="gsd-chip low">' . $n['low'] . ' baja</span></div></div></div>';
        } else {
            $score = $none('Aún no hay análisis.', 'audit', 'Analizar ahora');
        }

        // Search Console
        $g = $report['gsc'] ?? null;
        if ($g) {
            $c = $g['cur'];
            $p = $g['prev'];
            $gsc = '<div class="gsd-cols">' . self::col('Clics', number_format($c['clicks'], 0, ',', '.'), self::delta($c['clicks'], $p['clicks']))
                . self::col('Impresiones', number_format($c['impressions'], 0, ',', '.'), self::delta($c['impressions'], $p['impressions']))
                . self::col('CTR medio', number_format($c['ctr'] * 100, 1, ',', '') . '%')
                . self::col('Posición media', number_format($c['position'], 1, ',', '')) . '</div>';
        } else {
            $gsc = $none('Sin datos de Search Console.', 'settings', 'Conectar');
        }

        // Speed
        $ok = $psi ? array_filter($psi['pages'], function ($r) { return !isset($r['error']) && $r['score'] !== null; }) : [];
        if ($ok) {
            $avg = (int) round(array_sum(array_column($ok, 'score')) / count($ok));
            $worstLcp = null;
            foreach ($ok as $r) {
                if (!empty($r['lcp'])) {
                    $worstLcp = max((float) $worstLcp, $r['lcp']['value']);
                }
            }
            $speed = '<div class="gsd-cols">' . self::col('Puntuación móvil', (string) $avg . '<span style="font-size:13px;color:#6b7280">/100</span>')
                . ($worstLcp !== null ? self::col('LCP más lento', PsiRules::format('lcp', $worstLcp)) : '') . '</div>';
        } else {
            $speed = $none('Velocidad sin medir.', 'speed', 'Medir');
        }

        // 404
        $e404 = '<div class="gsd-cols">' . self::col('URLs rotas pendientes', (string) (int) $net['pending404'])
            . self::col('Redirecciones activas', (string) (int) $net['redirects']) . '</div>';

        // Index
        $idx = $net['idx'] ?? null;
        if ($idx) {
            $valid = array_filter($idx, function ($r) { return !isset($r['error']); });
            $pass = count(array_filter($valid, function ($r) { return $r['verdict'] === 'PASS'; }));
            $index = '<div class="gsd-cols">' . self::col('Páginas indexadas', $pass . '<span style="font-size:13px;color:#6b7280"> de ' . count($valid) . '</span>') . '</div>';
        } else {
            $index = $none('Indexación sin comprobar.', 'gsc', 'Comprobar');
        }

        // What to do first
        if ($report && $report['findings']) {
            $eff = ['rapido' => ['Rápido', '#15803d'], 'medio' => ['Con algo de trabajo', '#b45309'], 'tecnico' => ['Técnico', '#6b7280']];
            $top = '<ol class="gsd-plan">';
            foreach (ActionPlan::build($report['findings'], 5) as $t) {
                $gain = $t['gain'] ? '<span class="gsd-chip" style="background:#dbeafe;color:#1d4ed8">≈ +' . number_format($t['gain'], 0, ',', '.') . ' clics cada 28 días</span>' : '';
                $top .= '<li><div class="t"><b>' . self::h($t['title']) . '</b><div class="gsd-k">' . (int) $t['count'] . ' afectad' . ($t['count'] == 1 ? 'a' : 'as') . '</div>'
                    . '<div class="gsd-sev"><span class="gsd-chip ' . $t['severity'] . '">Prioridad ' . ['high' => 'alta', 'medium' => 'media', 'low' => 'baja'][$t['severity']] . '</span>'
                    . '<span class="gsd-chip" style="background:#f3f4f6;color:' . $eff[$t['effort']][1] . '">' . $eff[$t['effort']][0] . '</span>' . $gain . '</div></div>'
                    . '<a class="gsd-go" data-goto="' . self::h($t['tab']) . '">Empezar →</a></li>';
            }
            $top .= '</ol><div class="gsd-empty" style="margin-top:6px">Las estimaciones de clics son orientativas: suponen alcanzar solo el 60 % del CTR habitual de cada posición.</div>';
        } elseif ($report) {
            $top = '<div class="gsd-empty">No hay problemas pendientes.</div>';
        } else {
            $top = $none('Ejecuta el primer análisis para ver qué hacer primero.', 'audit', 'Analizar ahora');
        }

        return '<div class="gsd-grid">' . self::block('PUNTUACIÓN SEO', '', $score) . self::block('SEARCH CONSOLE · 28 DÍAS', 'blue', $gsc, 'wide') . '</div>'
            . '<div class="gsd-grid">' . self::block('VELOCIDAD', 'green', $speed) . self::block('ERRORES 404', 'amber', $e404)
            . self::block('INDEXACIÓN', 'pink', $index) . '</div>'
            . '<div class="gsd-grid">' . self::block('QUÉ HACER PRIMERO', '', $top, 'wide') . '</div>';
    }
}
