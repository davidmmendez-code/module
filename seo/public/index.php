<?php
/**
 * SEO Analyzer – web panel.  Run with:  php -S localhost:8080 -t public
 */
require __DIR__ . '/../src/autoload.php';

use Seo\{Auditor, Storage, Url};

$store = new Storage();
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$self = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');

function parse_sites(string $raw): array
{
    $out = [];
    foreach (preg_split('/[\s,;]+/', $raw) as $s) {
        if ($u = Url::fromInput($s)) {
            $out[Url::site($u)] = $u;
        }
    }
    return array_values($out);
}

function start_run(Storage $store, array $project): int
{
    $runId = $store->createRun($project);
    $php = getenv('SEO_PHP_BIN') ?: (PHP_BINARY && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : 'php');
    $log = $store->dir . '/run-' . $runId . '.log';
    exec(escapeshellarg($php) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/seo') . ' run ' . $runId . ' > ' . escapeshellarg($log) . ' 2>&1 &');
    return $runId;
}

// ---------- JSON status for polling ----------
if (($_GET['api'] ?? '') === 'status') {
    header('Content-Type: application/json');
    $run = $store->run((int) $_GET['run']);
    echo json_encode(['run' => $run, 'analyses' => $run ? $store->analyses((int) $run['id']) : []]);
    exit;
}

// ---------- CSV export ----------
if (($_GET['export'] ?? '') !== '') {
    $report = $store->report((int) $_GET['a']) ?? exit('Informe no encontrado');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="seo-' . $report['crawl']['site'] . '-' . $_GET['export'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    if ($_GET['export'] === 'issues') {
        fputcsv($out, ['Gravedad', 'Categoría', 'Problema', 'URL', 'Detalle', 'Cómo solucionarlo']);
        foreach ($report['audit']['issues'] as $i) {
            foreach ($i['urls'] ?: [['url' => $report['crawl']['origin'], 'detail' => '']] as $u) {
                fputcsv($out, [$i['sev'], $i['cat'], $i['title'], $u['url'], $u['detail'], $i['advice']]);
            }
        }
    } elseif ($_GET['export'] === 'pages') {
        fputcsv($out, ['URL', 'Estado', 'Profundidad', 'Title', 'Meta description', 'H1', 'Palabras', 'Enlaces entrantes', 'Tiempo ms', 'Indexable', 'Schema']);
        foreach ($report['crawl']['pages'] as $p) {
            fputcsv($out, [$p['url'], $p['status'], $p['depth'] ?? 'sitemap', $p['title'], $p['meta_description'], $p['h1'][0] ?? '', $p['word_count'], $p['inlinks'], $p['time_ms'], Auditor::isNoindex($p) ? 'no' : 'sí', implode(' ', $p['schema_types'])]);
        }
    } elseif ($_GET['export'] === 'keywords') {
        fputcsv($out, ['Término', 'Puntuación', 'Páginas', 'En title', 'En H1', 'URL principal']);
        foreach ($report['keywords'] as $k) {
            fputcsv($out, [$k['term'], $k['score'], $k['pages'], $k['in_title'], $k['in_h1'], $k['top_url']]);
        }
    }
    exit;
}

// ---------- Actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'save') {
        $domain = parse_sites($_POST['domain'] ?? '')[0] ?? null;
        $comps = array_values(array_filter(parse_sites($_POST['competitors'] ?? ''), fn($c) => !$domain || !Url::sameSite($c, $domain)));
        $max = max(10, min(2000, (int) ($_POST['max_pages'] ?? 100)));
        $name = trim($_POST['name'] ?? '') ?: ($domain ? Url::site($domain) : '');
        if ($domain) {
            if ($id) {
                $store->updateProject($id, $name, $domain, array_slice($comps, 0, 10), $max);
            } else {
                $id = $store->createProject($name, $domain, array_slice($comps, 0, 10), $max);
                if (!empty($_POST['run_now'])) {
                    start_run($store, $store->project($id));
                }
            }
        }
    } elseif ($action === 'analyze' && ($p = $store->project($id))) {
        $last = $store->lastRun($id);
        if (!$last || !in_array($last['status'], ['queued', 'running'], true)) {
            start_run($store, $p);
        }
    } elseif ($action === 'delete') {
        $store->deleteProject($id);
        $id = 0;
    }
    header('Location: ' . $self . ($id ? '?p=' . $id : ''));
    exit;
}

// ---------- View helpers ----------
$sevLabel = ['error' => 'Errores', 'warning' => 'Avisos', 'notice' => 'Notas'];
$ring = function (?int $v, int $size = 96) use ($h): string {
    if ($v === null) {
        return '<div class="ring empty" style="width:' . $size . 'px;height:' . $size . 'px">—</div>';
    }
    $r = 42;
    $c = 2 * M_PI * $r;
    $cls = $v >= 80 ? 'good' : ($v >= 60 ? 'mid' : 'bad');
    return '<svg class="ring ' . $cls . '" viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '" role="img" aria-label="Salud ' . $v . ' de 100">'
        . '<circle cx="50" cy="50" r="' . $r . '" class="track"/>'
        . '<circle cx="50" cy="50" r="' . $r . '" class="val" stroke-dasharray="' . round($c * $v / 100, 1) . ' ' . round($c, 1) . '" transform="rotate(-90 50 50)"/>'
        . '<text x="50" y="50" dy=".35em" text-anchor="middle">' . $v . '</text></svg>';
};
$short = fn(string $url) => preg_replace('#^https?://(www\.)?[^/]+#', '', $url) ?: '/';

$projectId = (int) ($_GET['p'] ?? 0);
$project = $projectId ? $store->project($projectId) : null;
$tab = $_GET['tab'] ?? 'resumen';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $project ? $h($project['name']) . ' · ' : '' ?>SEO Analyzer</title>
<style>
:root{--bg:#f6f7f9;--surface:#fff;--surface2:#f0f2f5;--text:#16181d;--muted:#5d6472;--border:#e2e5ea;--accent:#2f6fed;--accent-ink:#fff;
--good:#1f9d55;--mid:#d68a00;--bad:#d64545;--error-bg:#fdecec;--warning-bg:#fff4dc;--notice-bg:#e8f0fe;--shadow:0 1px 2px rgba(16,24,40,.06)}
@media (prefers-color-scheme:dark){:root{--bg:#0f1115;--surface:#171a21;--surface2:#1f232c;--text:#e7e9ee;--muted:#9aa2b1;--border:#2a2f3a;--accent:#5b8dff;
--good:#3cc47c;--mid:#f0a92e;--bad:#f06a6a;--error-bg:#3a1e21;--warning-bg:#3a2f17;--notice-bg:#1c2a45;--shadow:none}}
*{box-sizing:border-box}body{margin:0;font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--text)}
a{color:var(--accent);text-decoration:none}a:hover{text-decoration:underline}
header.top{background:var(--surface);border-bottom:1px solid var(--border);padding:12px 24px;display:flex;align-items:center;gap:16px}
header.top .logo{font-weight:700;font-size:16px;color:var(--text)}header.top .logo span{color:var(--accent)}
main{max-width:1240px;margin:0 auto;padding:24px 16px 64px}
h1{font-size:22px;margin:0 0 4px}h2{font-size:17px;margin:28px 0 12px}h3{font-size:15px;margin:0 0 8px}
.muted{color:var(--muted)}.small{font-size:12px}
.card{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:16px;box-shadow:var(--shadow)}
.grid{display:grid;gap:16px}.g2{grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}.g4{grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}
.btn{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--border);background:var(--surface);color:var(--text);border-radius:8px;padding:7px 14px;font:inherit;cursor:pointer}
.btn.primary{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)}.btn.danger{color:var(--bad)}.btn:disabled{opacity:.5;cursor:default}
input,textarea{font:inherit;color:var(--text);background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:8px 10px;width:100%}
label{display:block;font-weight:600;margin:12px 0 4px}label .muted{font-weight:400}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px 10px;border-bottom:1px solid var(--border);vertical-align:top}
th{font-size:12px;color:var(--muted);font-weight:600;background:var(--surface2);position:sticky;top:0}
td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
.table-wrap{overflow:auto;max-height:640px;border:1px solid var(--border);border-radius:10px;background:var(--surface)}
.tabs{display:flex;gap:4px;border-bottom:1px solid var(--border);margin:20px 0;overflow-x:auto}
.tabs a{padding:10px 14px;color:var(--muted);border-bottom:2px solid transparent;white-space:nowrap}.tabs a.on{color:var(--text);border-color:var(--accent);font-weight:600}.tabs a:hover{text-decoration:none;color:var(--text)}
.ring .track{fill:none;stroke:var(--surface2);stroke-width:10}.ring .val{fill:none;stroke-width:10;stroke-linecap:round}
.ring.good .val{stroke:var(--good)}.ring.mid .val{stroke:var(--mid)}.ring.bad .val{stroke:var(--bad)}
.ring text{font-size:26px;font-weight:700;fill:var(--text)}.ring.empty{display:grid;place-items:center;border-radius:50%;border:10px solid var(--surface2);color:var(--muted)}
.pill{display:inline-block;border-radius:999px;padding:1px 8px;font-size:12px;font-weight:600}
.pill.error{background:var(--error-bg);color:var(--bad)}.pill.warning{background:var(--warning-bg);color:var(--mid)}.pill.notice{background:var(--notice-bg);color:var(--accent)}
.pill.ok{background:var(--surface2);color:var(--good)}
.stat{display:flex;flex-direction:column}.stat b{font-size:24px;font-variant-numeric:tabular-nums}
.site-head{display:flex;align-items:center;gap:20px;flex-wrap:wrap}
details.issue{border-bottom:1px solid var(--border)}details.issue summary{display:flex;gap:12px;align-items:center;padding:10px 4px;cursor:pointer;list-style:none}
details.issue summary::-webkit-details-marker{display:none}details.issue summary .t{flex:1}details.issue .body{padding:0 4px 14px 4px}
details.issue ul{margin:8px 0 0;padding-left:18px;max-height:280px;overflow:auto}details.issue li{word-break:break-all}
.bar{height:8px;border-radius:4px;background:var(--surface2);overflow:hidden;min-width:60px}.bar i{display:block;height:100%;background:var(--accent)}
.progress{height:6px;background:var(--surface2);border-radius:3px;overflow:hidden;margin-top:6px}.progress i{display:block;height:100%;background:var(--accent);transition:width .5s}
.main-row td{background:color-mix(in srgb,var(--accent) 7%,transparent)}
.best{color:var(--good);font-weight:700}.worst{color:var(--bad)}
.site-chip{display:inline-block;padding:2px 8px;border-radius:6px;background:var(--surface2);margin:2px 4px 2px 0;font-size:12px}
.empty-state{text-align:center;padding:48px 16px}
.row{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.spacer{flex:1}
.url{word-break:break-all}
.cmp td:first-child{white-space:nowrap}
@media (max-width:640px){header.top{padding:12px 16px}th,td{padding:6px}}
</style>
</head>
<body>
<header class="top"><a class="logo" href="<?= $h($self) ?>">SEO<span>Analyzer</span></a><span class="muted small">Auditoría y competencia</span></header>
<main>
<?php if (!$project): ?>
    <?php $projects = $store->projects(); ?>
    <div class="grid g2">
        <div>
            <h1>Proyectos</h1>
            <p class="muted">Cada proyecto es tu web más los competidores con los que te comparas.</p>
            <?php if (!$projects): ?>
                <div class="card empty-state muted">Aún no hay proyectos. Crea el primero →</div>
            <?php endif; ?>
            <?php foreach ($projects as $p): $lr = $p['last_run']; $an = $lr ? $store->analyses((int) $lr['id']) : []; $main = $an[0] ?? null; ?>
                <a class="card row" style="margin-bottom:12px;color:inherit;text-decoration:none" href="?p=<?= $p['id'] ?>">
                    <?= $ring($main && $main['status'] === 'done' ? (int) $main['health'] : null, 64) ?>
                    <div style="flex:1;min-width:0">
                        <h3><?= $h($p['name']) ?></h3>
                        <div class="muted small url"><?= $h($p['domain']) ?></div>
                        <div class="small" style="margin-top:4px"><?php foreach ($p['competitors'] as $c): ?><span class="site-chip"><?= $h(Url::site($c)) ?></span><?php endforeach; ?></div>
                    </div>
                    <div class="small muted"><?= $lr ? $h($lr['status'] === 'done' ? date('d/m/Y H:i', strtotime($lr['finished_at'] ?? $lr['created_at'])) : 'Analizando…') : 'Sin analizar' ?></div>
                </a>
            <?php endforeach; ?>
        </div>
        <form class="card" method="post" style="align-self:start">
            <h2 style="margin-top:0">Nuevo proyecto</h2>
            <input type="hidden" name="action" value="save">
            <label>Tu web</label><input name="domain" placeholder="tutienda.es" required>
            <label>Competidores <span class="muted">(uno por línea, máx. 10)</span></label>
            <textarea name="competitors" rows="4" placeholder="competidor1.com&#10;competidor2.com"></textarea>
            <label>Nombre <span class="muted">(opcional)</span></label><input name="name">
            <label>Páginas a rastrear por sitio</label><input name="max_pages" type="number" value="100" min="10" max="2000">
            <p class="small muted">Se respeta robots.txt y su Crawl-delay: los sitios que lo piden se rastrean más despacio.</p>
            <label class="row" style="font-weight:400"><input type="checkbox" name="run_now" value="1" checked style="width:auto"> Analizar al crear</label>
            <p><button class="btn primary">Crear proyecto</button></p>
        </form>
    </div>
<?php else:
    $runs = $store->runs($projectId);
    $current = $runs[0] ?? null;
    $busy = $current && in_array($current['status'], ['queued', 'running'], true);
    $viewRunId = (int) ($_GET['run'] ?? 0);
    $viewRun = null;
    foreach ($runs as $r) {
        if (($viewRunId && (int) $r['id'] === $viewRunId) || (!$viewRunId && $r['status'] === 'done')) {
            $viewRun = $r;
            break;
        }
    }
    $analyses = $viewRun ? $store->analyses((int) $viewRun['id']) : [];
    $comparison = $viewRun && is_file($store->comparisonPath((int) $viewRun['id'])) ? json_decode(file_get_contents($store->comparisonPath((int) $viewRun['id'])), true) : null;
    $mainA = $analyses[0] ?? null;
    $siteA = null;
    foreach ($analyses as $a) {
        if ((int) ($_GET['a'] ?? 0) === (int) $a['id']) {
            $siteA = $a;
        }
    }
    $siteA ??= $mainA;
    $report = $siteA && $siteA['status'] === 'done' ? $store->report((int) $siteA['id']) : null;
    $baseQuery = array_filter(['p' => $projectId, 'run' => $viewRunId ?: null, 'a' => $siteA && $siteA !== $mainA ? $siteA['id'] : null, 'tab' => $tab], fn($v) => $v !== null);
    $q = fn(array $extra) => '?' . http_build_query(array_merge($baseQuery, $extra));
?>
    <div class="row">
        <div style="min-width:0">
            <div class="small"><a href="<?= $h($self) ?>">← Proyectos</a></div>
            <h1><?= $h($project['name']) ?></h1>
            <div class="muted small url"><?= $h($project['domain']) ?> · vs <?= $h(implode(', ', array_map([Url::class, 'site'], $project['competitors'])) ?: 'sin competidores') ?> · <?= (int) $project['max_pages'] ?> págs/sitio</div>
        </div>
        <span class="spacer"></span>
        <form method="post"><input type="hidden" name="action" value="analyze"><input type="hidden" name="id" value="<?= $projectId ?>">
            <button class="btn primary" <?= $busy ? 'disabled' : '' ?>><?= $busy ? 'Analizando…' : 'Analizar ahora' ?></button></form>
    </div>

    <?php if ($busy): ?>
        <div class="card" id="live" data-run="<?= (int) $current['id'] ?>" style="margin-top:16px">
            <h3>Análisis en curso</h3>
            <div id="live-rows" class="grid g4"></div>
            <p class="small muted" style="margin-bottom:0">Puedes cerrar esta página: el análisis sigue en segundo plano.</p>
        </div>
    <?php elseif ($current && $current['status'] === 'error'): ?>
        <div class="card" style="margin-top:16px;border-color:var(--bad)">El último análisis falló: <?= $h($current['message']) ?></div>
    <?php endif; ?>

    <?php if (!$viewRun): ?>
        <?php if (!$busy): ?><div class="card empty-state muted" style="margin-top:16px">Este proyecto aún no se ha analizado. Pulsa <b>Analizar ahora</b>.</div><?php endif; ?>
    <?php else: ?>
        <?php if ($viewRun['message']): ?><p class="small" style="color:var(--mid)">⚠ <?= $h($viewRun['message']) ?></p><?php endif; ?>
        <nav class="tabs">
            <?php foreach (['resumen' => 'Resumen', 'auditoria' => 'Auditoría', 'paginas' => 'Páginas', 'keywords' => 'Palabras clave', 'gap' => 'Gap de contenido', 'historial' => 'Historial', 'ajustes' => 'Ajustes'] as $k => $label): ?>
                <a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= $h($q(['tab' => $k])) ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if (in_array($tab, ['auditoria', 'paginas', 'keywords'], true)): ?>
            <div class="row small" style="margin:-8px 0 16px">Sitio:
                <?php foreach ($analyses as $a): ?>
                    <a class="site-chip" style="<?= $a === $siteA ? 'background:var(--accent);color:var(--accent-ink)' : '' ?>" href="<?= $h('?' . http_build_query(['p' => $projectId, 'run' => $viewRunId ?: null, 'a' => $a['id'], 'tab' => $tab])) ?>"><?= $h(Url::site($a['site_url'])) ?><?= $a['is_main'] ? ' (tu web)' : '' ?></a>
                <?php endforeach; ?>
            </div>
            <?php if (!$report): ?><div class="card">No hay datos de este sitio: <?= $h($siteA['error'] ?? $siteA['status']) ?></div><?php endif; ?>
        <?php endif; ?>

        <?php if ($tab === 'resumen'): ?>
            <div class="grid g4">
                <?php foreach ($analyses as $a): ?>
                    <a class="card" href="<?= $h('?' . http_build_query(['p' => $projectId, 'run' => $viewRunId ?: null, 'a' => $a['id'], 'tab' => 'auditoria'])) ?>" style="color:inherit;text-decoration:none<?= $a['is_main'] ? ';border-color:var(--accent)' : '' ?>">
                        <div class="row"><?= $ring($a['status'] === 'done' ? (int) $a['health'] : null, 72) ?>
                            <div style="min-width:0"><b class="url"><?= $h(Url::site($a['site_url'])) ?></b><div class="small muted"><?= $a['is_main'] ? 'Tu web' : 'Competidor' ?></div>
                            <?php if ($a['status'] === 'done'): ?><div class="small" style="margin-top:4px"><span class="pill error"><?= (int) $a['errors'] ?></span> <span class="pill warning"><?= (int) $a['warnings'] ?></span> <span class="pill notice"><?= (int) $a['notices'] ?></span></div>
                            <?php else: ?><div class="small" style="color:var(--bad)"><?= $h($a['error'] ?: $a['status']) ?></div><?php endif; ?></div></div>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($comparison && $comparison['metrics']):
                $rows = [
                    'health' => ['Salud del sitio', true, ''], 'errors' => ['Errores', false, ''], 'warnings' => ['Avisos', false, ''],
                    'pages_crawled' => ['Páginas rastreadas', null, ''], 'sitemap_urls' => ['URLs en el sitemap', null, ''],
                    'avg_words' => ['Palabras por página (media)', true, ''], 'pct_thin' => ['Páginas con poco contenido', false, '%'],
                    'avg_response_ms' => ['Tiempo de respuesta (media)', false, ' ms'], 'avg_internal_links' => ['Enlaces internos por página', null, ''],
                    'pct_with_description' => ['Con meta description', true, '%'], 'pct_with_schema' => ['Con datos estructurados', true, '%'],
                    'pct_images_alt' => ['Imágenes con alt', true, '%'],
                ];
                $sites = array_keys($comparison['metrics']); ?>
                <h2>Comparativa</h2>
                <div class="table-wrap"><table class="cmp">
                    <tr><th>Métrica</th><?php foreach ($sites as $s): ?><th class="num"><?= $h($s) ?><?= $s === $comparison['main'] ? ' ★' : '' ?></th><?php endforeach; ?></tr>
                    <?php foreach ($rows as $k => [$label, $higherBetter, $unit]):
                        $vals = array_map(fn($s) => $comparison['metrics'][$s][$k], $sites);
                        $best = $higherBetter === null ? null : ($higherBetter ? max($vals) : min($vals));
                        $worst = $higherBetter === null ? null : ($higherBetter ? min($vals) : max($vals)); ?>
                        <tr><td><?= $label ?></td><?php foreach ($sites as $s): $v = $comparison['metrics'][$s][$k]; ?>
                            <td class="num <?= count($sites) > 1 && $v === $best ? 'best' : (count($sites) > 1 && $v === $worst ? 'worst' : '') ?>"><?= $h(number_format((float) $v, 0, ',', '.') . $unit) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                    <tr><td>Plataforma</td><?php foreach ($sites as $s): ?><td class="num"><?= $h($comparison['metrics'][$s]['cms']) ?></td><?php endforeach; ?></tr>
                    <tr><td>Tipos de schema</td><?php foreach ($sites as $s): ?><td class="num small"><?= $h(implode(', ', $comparison['metrics'][$s]['schema_types']) ?: '—') ?></td><?php endforeach; ?></tr>
                </table></div>
                <p class="small muted">Verde = mejor valor, rojo = peor. Datos de las páginas rastreadas (hasta <?= (int) $project['max_pages'] ?> por sitio).</p>
            <?php endif; ?>

            <?php if ($comparison && $comparison['gap']): $gap = $comparison['gap']; ?>
                <h2>Oportunidades principales</h2>
                <div class="grid g2">
                    <div class="card"><h3>Temas que trabaja la competencia y tú no</h3>
                        <?php foreach (array_slice($gap['missing'], 0, 10) as $g): ?>
                            <div class="row small" style="padding:4px 0;border-bottom:1px solid var(--border)"><b style="flex:1"><?= $h($g['term']) ?></b><span class="muted"><?= $g['competitors'] ?> competidor<?= $g['competitors'] > 1 ? 'es' : '' ?></span></div>
                        <?php endforeach; ?>
                        <p class="small"><a href="<?= $h($q(['tab' => 'gap'])) ?>">Ver el gap completo →</a></p></div>
                    <div class="card"><h3>Problemas más graves de tu web</h3>
                        <?php $mr = $mainA && $mainA['status'] === 'done' ? $store->report((int) $mainA['id']) : null;
                        foreach (array_slice(array_filter($mr['audit']['issues'] ?? [], fn($i) => $i['sev'] !== 'notice'), 0, 10) as $i): ?>
                            <div class="row small" style="padding:4px 0;border-bottom:1px solid var(--border)"><span class="pill <?= $i['sev'] ?>"><?= $i['count'] ?></span><span style="flex:1"><?= $h($i['title']) ?></span></div>
                        <?php endforeach; ?>
                        <p class="small"><a href="<?= $h('?' . http_build_query(['p' => $projectId, 'tab' => 'auditoria'])) ?>">Ver auditoría completa →</a></p></div>
                </div>
            <?php endif; ?>

        <?php elseif ($tab === 'auditoria' && $report): $audit = $report['audit']; $crawl = $report['crawl']; ?>
            <div class="card site-head">
                <?= $ring($audit['health']) ?>
                <div class="stat"><span class="muted small">Páginas rastreadas</span><b><?= count($crawl['pages']) ?></b></div>
                <div class="stat"><span class="muted small">Errores</span><b style="color:var(--bad)"><?= $audit['counts']['error'] ?></b></div>
                <div class="stat"><span class="muted small">Avisos</span><b style="color:var(--mid)"><?= $audit['counts']['warning'] ?></b></div>
                <div class="stat"><span class="muted small">Notas</span><b style="color:var(--accent)"><?= $audit['counts']['notice'] ?></b></div>
                <span class="spacer"></span>
                <div class="small muted">robots.txt: <?= $crawl['robots']['exists'] ? 'sí' : 'no' ?><?= $crawl['robots']['crawl_delay'] ? ' (Crawl-delay ' . $h($crawl['robots']['crawl_delay']) . ' s)' : '' ?><br>
                    Sitemap: <?= $crawl['sitemap']['found'] ? number_format($crawl['sitemap']['url_count'], 0, ',', '.') . ' URLs' : 'no encontrado' ?><br>
                    <?= $crawl['uncrawled_queue'] ? number_format($crawl['uncrawled_queue'], 0, ',', '.') . ' URLs sin rastrear (límite de páginas)' : 'Sitio rastreado completo' ?></div>
                <a class="btn" href="<?= $h('?export=issues&a=' . $siteA['id']) ?>">Exportar CSV</a>
            </div>
            <?php foreach (['error', 'warning', 'notice'] as $sev): $list = array_filter($audit['issues'], fn($i) => $i['sev'] === $sev); ?>
                <h2><?= $sevLabel[$sev] ?> <span class="pill <?= $sev ?>"><?= count($list) ?> tipos</span></h2>
                <div class="card" style="padding:4px 12px">
                    <?php if (!$list): ?><p class="muted">Ninguno. 👍</p><?php endif; ?>
                    <?php foreach ($list as $i): ?>
                        <details class="issue"><summary><span class="pill <?= $sev ?>"><?= $i['site_wide'] ? 'sitio' : $i['count'] ?></span><span class="t"><?= $h($i['title']) ?></span><span class="small muted"><?= $h($i['cat']) ?></span></summary>
                            <div class="body"><div class="small">💡 <?= $h($i['advice']) ?></div>
                            <?php if ($i['urls']): ?><ul class="small"><?php foreach (array_slice($i['urls'], 0, 200) as $u): ?>
                                <li><a href="<?= $h($u['url']) ?>" target="_blank" rel="noopener"><?= $h($short($u['url'])) ?></a><?= $u['detail'] !== '' ? ' <span class="muted">— ' . $h(mb_strimwidth($u['detail'], 0, 160, '…')) . '</span>' : '' ?></li>
                            <?php endforeach; ?></ul><?php endif; ?></div></details>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        <?php elseif ($tab === 'paginas' && $report): ?>
            <div class="row" style="margin-bottom:12px"><span class="muted"><?= count($report['crawl']['pages']) ?> páginas</span><span class="spacer"></span><a class="btn" href="<?= $h('?export=pages&a=' . $siteA['id']) ?>">Exportar CSV</a></div>
            <div class="table-wrap"><table>
                <tr><th>URL</th><th class="num">Estado</th><th class="num">Prof.</th><th>Title</th><th class="num">Palabras</th><th class="num">Enl. entrantes</th><th class="num">ms</th></tr>
                <?php foreach ($report['crawl']['pages'] as $p): ?>
                    <tr><td class="url small"><a href="<?= $h($p['url']) ?>" target="_blank" rel="noopener"><?= $h($short($p['url'])) ?></a><?= Auditor::isNoindex($p) ? ' <span class="pill warning">noindex</span>' : '' ?></td>
                        <td class="num"><span class="pill <?= $p['status'] === 200 && !$p['redirects'] ? 'ok' : ($p['status'] >= 400 || $p['status'] === 0 ? 'error' : 'warning') ?>"><?= $p['redirects'] ? '3xx' : $p['status'] ?></span></td>
                        <td class="num"><?= $p['depth'] ?? '<span class="muted small">sitemap</span>' ?></td>
                        <td class="small"><?= $h(mb_strimwidth((string) $p['title'], 0, 90, '…')) ?></td>
                        <td class="num"><?= $p['word_count'] ?></td><td class="num"><?= $p['inlinks'] ?></td><td class="num"><?= $p['time_ms'] ?></td></tr>
                <?php endforeach; ?>
            </table></div>

        <?php elseif ($tab === 'keywords' && $report): $kw = array_slice($report['keywords'], 0, 150); $maxScore = $kw ? max(array_column($kw, 'score')) : 1; ?>
            <div class="row" style="margin-bottom:12px"><p class="muted small" style="margin:0;flex:1">Términos que trabaja el sitio en sus páginas, ponderados por dónde aparecen (title &gt; H1 &gt; H2/descripción &gt; texto). No son volúmenes de búsqueda: eso necesita Search Console o un proveedor de datos.</p><a class="btn" href="<?= $h('?export=keywords&a=' . $siteA['id']) ?>">Exportar CSV</a></div>
            <div class="table-wrap"><table>
                <tr><th>Término</th><th>Peso</th><th class="num">Páginas</th><th class="num">En title</th><th class="num">En H1</th><th>Página principal</th></tr>
                <?php foreach ($kw as $k): ?>
                    <tr><td><b><?= $h($k['term']) ?></b></td><td><div class="bar"><i style="width:<?= round(100 * $k['score'] / $maxScore) ?>%"></i></div></td>
                        <td class="num"><?= $k['pages'] ?></td><td class="num"><?= $k['in_title'] ?></td><td class="num"><?= $k['in_h1'] ?></td>
                        <td class="small url"><a href="<?= $h($k['top_url']) ?>" target="_blank" rel="noopener"><?= $h($short($k['top_url'])) ?></a></td></tr>
                <?php endforeach; ?>
            </table></div>

        <?php elseif ($tab === 'gap'): ?>
            <?php if (!$comparison || !$comparison['gap']): ?>
                <div class="card muted">Hace falta tu web y al menos un competidor analizados correctamente.</div>
            <?php else: $gap = $comparison['gap'];
                $sections = [
                    'missing' => ['Temas que no trabajas', 'Los competidores los tienen en titles/H1 y tu web no los menciona. Candidatos a nuevas categorías, landings o artículos.'],
                    'weak' => ['Temas débiles', 'Los mencionas, pero con mucho menos peso que la competencia (no están en tus titles/H1 o salen poco).'],
                    'shared' => ['Temas compartidos', 'Los trabajáis tanto tú como la competencia.'],
                ];
                foreach ($sections as $key => [$title, $desc]): ?>
                    <h2><?= $title ?> <span class="pill notice"><?= count($gap[$key]) ?></span></h2>
                    <p class="small muted"><?= $desc ?></p>
                    <div class="table-wrap" style="max-height:420px"><table>
                        <tr><th>Tema</th><th class="num">Competidores</th><?php if ($key !== 'missing'): ?><th>Tu página</th><?php endif; ?><th>Páginas de la competencia</th></tr>
                        <?php foreach ($gap[$key] as $g): ?>
                            <tr><td><b><?= $h($g['term']) ?></b></td><td class="num"><?= $g['competitors'] ?></td>
                                <?php if ($key !== 'missing'): ?><td class="small url"><?= $g['main_url'] ? '<a href="' . $h($g['main_url']) . '" target="_blank" rel="noopener">' . $h($short($g['main_url'])) . '</a>' : '—' ?></td><?php endif; ?>
                                <td class="small"><?php foreach ($g['sites'] as $s => $info): ?><div class="url"><span class="muted"><?= $h($s) ?></span> <a href="<?= $h($info['url']) ?>" target="_blank" rel="noopener"><?= $h($short($info['url'])) ?></a></div><?php endforeach; ?></td></tr>
                        <?php endforeach; ?>
                    </table></div>
                <?php endforeach; ?>
                <h2>Tus temas exclusivos <span class="pill ok"><?= count($gap['unique']) ?></span></h2>
                <p class="small muted">Temas que trabajas y ningún competidor cubre: tu diferenciación.</p>
                <div class="card small"><?php foreach ($gap['unique'] as $u): ?><span class="site-chip"><?= $h($u['term']) ?></span><?php endforeach; ?><?= $gap['unique'] ? '' : '<span class="muted">Ninguno</span>' ?></div>
            <?php endif; ?>

        <?php elseif ($tab === 'historial'): ?>
            <div class="table-wrap"><table>
                <tr><th>Fecha</th><th>Estado</th><?php foreach (array_merge([$project['domain']], $project['competitors']) as $s): ?><th class="num"><?= $h(Url::site($s)) ?></th><?php endforeach; ?><th></th></tr>
                <?php foreach ($runs as $r): $ra = []; foreach ($store->analyses((int) $r['id']) as $a) { $ra[Url::site($a['site_url'])] = $a; } ?>
                    <tr><td><?= $h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td><td><?= $h($r['status']) ?></td>
                        <?php foreach (array_merge([$project['domain']], $project['competitors']) as $s): $a = $ra[Url::site($s)] ?? null; ?>
                            <td class="num"><?= $a && $a['status'] === 'done' ? (int) $a['health'] . ' <span class="muted small">(' . (int) $a['errors'] . ' err)</span>' : '—' ?></td>
                        <?php endforeach; ?>
                        <td><?= $r['status'] === 'done' ? '<a href="?p=' . $projectId . '&run=' . $r['id'] . '">Ver</a>' : '' ?></td></tr>
                <?php endforeach; ?>
            </table></div>
            <p class="small muted">Salud de cada sitio en cada análisis. Analiza periódicamente para ver la evolución.</p>

        <?php elseif ($tab === 'ajustes'): ?>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($tab === 'ajustes' || !$viewRun): ?>
        <div class="grid g2" style="margin-top:16px">
            <form class="card" method="post">
                <h3>Editar proyecto</h3>
                <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $projectId ?>">
                <label>Nombre</label><input name="name" value="<?= $h($project['name']) ?>">
                <label>Tu web</label><input name="domain" value="<?= $h($project['domain']) ?>" required>
                <label>Competidores</label><textarea name="competitors" rows="4"><?= $h(implode("\n", $project['competitors'])) ?></textarea>
                <label>Páginas por sitio</label><input name="max_pages" type="number" min="10" max="2000" value="<?= (int) $project['max_pages'] ?>">
                <p><button class="btn primary">Guardar</button></p>
            </form>
            <form class="card" method="post" onsubmit="return confirm('¿Borrar el proyecto y todos sus análisis?')" style="align-self:start">
                <h3>Borrar proyecto</h3><p class="small muted">Elimina el proyecto y su historial.</p>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $projectId ?>">
                <button class="btn danger">Borrar</button>
            </form>
        </div>
    <?php endif; ?>
<?php endif; ?>
</main>
<script>
(function () {
  var live = document.getElementById('live');
  if (!live) return;
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };
  function poll() {
    fetch('?api=status&run=' + live.dataset.run).then(function (r) { return r.json(); }).then(function (d) {
      var html = '';
      d.analyses.forEach(function (a) {
        var pct = a.status === 'done' ? 100 : Math.round(100 * a.progress / a.max_pages);
        var label = { queued: 'En cola', running: 'Rastreando', done: 'Terminado', error: 'Error' }[a.status];
        html += '<div><b>' + esc(a.site_url.replace(/^https?:\/\//, '')) + '</b><div class="small muted">' + label + (a.status === 'running' ? ' · ' + a.progress + '/' + a.max_pages : '') + (a.error ? ' · ' + esc(a.error) : '') + '</div>'
          + '<div class="progress"><i style="width:' + pct + '%"></i></div>'
          + (a.current_url ? '<div class="small muted url" style="margin-top:4px">' + esc(a.current_url) + '</div>' : '') + '</div>';
      });
      document.getElementById('live-rows').innerHTML = html;
      if (d.run && (d.run.status === 'done' || d.run.status === 'error')) location.reload();
      else setTimeout(poll, 2000);
    }).catch(function () { setTimeout(poll, 5000); });
  }
  poll();
})();
</script>
</body>
</html>
