<?php
namespace Seo;

/**
 * Builds a single self-contained HTML report (no server needed to read it) from a finished run.
 * It renders the web panel's own pages on a throwaway local server and stitches them together,
 * so the report always looks exactly like the panel.
 */
final class StaticReport
{
    /** @param string[] $competitors */
    public static function build(Storage $store, int $projectId, int $runId, string $mainSite, array $competitors): string
    {
        $port = random_int(20000, 40000);
        $env = ['SEO_DATA_DIR' => $store->dir, 'SEO_PASSWORD' => '', 'SEO_PASSWORD_HASH' => ''] + getenv();
        $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/public'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
        try {
            for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
                usleep(100000);
            }
            $get = function (string $q) use ($port): string {
                $ctx = stream_context_create(['http' => ['timeout' => 60, 'ignore_errors' => true]]);
                return (string) file_get_contents("http://127.0.0.1:$port/?" . $q, false, $ctx);
            };
            $base = "p=$projectId&run=$runId";
            $analyses = $store->analyses($runId);
            $sections = [['resumen', 'Resumen y comparativa', self::main($get("$base&tab=resumen"))]];
            if ($competitors) {
                $gap = self::main($get("$base&tab=gap"));
                $sections[] = ['gap', 'Gap de contenido', preg_replace('/^.*?(<h2>Temas que no trabajas)/s', '$1', $gap, 1)];
            }
            foreach ($analyses as $a) {
                $name = Url::site($a['site_url']) . ($a['is_main'] ? ' (tu web)' : '');
                $html = self::main($get("$base&a={$a['id']}&tab=auditoria"));
                $html = str_contains($html, 'card site-head')
                    ? preg_replace('/^.*?(<div class="card site-head">)/s', '$1', $html, 1)
                    : preg_replace('/^.*?(<div class="card">No hay datos)/s', '$1', $html, 1);
                $sections[] = ['aud' . $a['id'], 'Auditoría: ' . $name, preg_replace('#<a class="btn"[^>]*>Exportar CSV</a>#', '', $html)];
            }
            foreach ($analyses as $a) {
                if ($a['status'] !== 'done') {
                    continue;
                }
                $html = self::main($get("$base&a={$a['id']}&tab=keywords"));
                $html = preg_replace('/^.*?(<div class="row" style="margin-bottom:12px">)/s', '$1', $html, 1);
                $sections[] = ['kw' . $a['id'], 'Palabras clave: ' . Url::site($a['site_url']) . ($a['is_main'] ? ' (tu web)' : ''),
                    preg_replace('#<a class="btn"[^>]*>Exportar CSV</a>#', '', $html)];
            }
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $toc = implode('', array_map(fn($s) => '<a class="site-chip" href="#' . $s[0] . '">' . $h($s[1]) . '</a>', $sections));
        $body = implode('', array_map(fn($s) => '<section id="' . $s[0] . '" style="margin-top:48px;border-top:2px solid var(--border);padding-top:8px">'
            . '<h1 style="margin-top:16px">' . $h($s[1]) . '</h1>' . $s[2] . '</section>', $sections));
        $rivals = $competitors ? ' Competidores: ' . $h(implode(', ', array_map([Url::class, 'site'], $competitors))) . '.' : ' Sin competidores.';

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Informe SEO · ' . $h(Url::site($mainSite)) . '</title><style>' . file_get_contents(__DIR__ . '/style.css') . 'html{scroll-behavior:smooth}</style></head><body>'
            . '<header class="top"><span class="logo">SEO<span>Analyzer</span></span><span class="muted small">Informe estático (instantánea, solo lectura)</span></header>'
            . '<main><h1>Informe SEO: ' . $h(Url::site($mainSite)) . '</h1>'
            . '<p class="muted">Instantánea del ' . date('d/m/Y H:i') . '. Tu web: <b>' . $h(Url::site($mainSite)) . '</b>.' . $rivals
            . ' Las direcciones de páginas abren las webs reales.</p><div style="margin:16px 0">' . $toc . '</div>' . $body . '</main></body></html>';
    }

    /** The <main> content of a panel page without navigation, forms or scripts. */
    private static function main(string $page): string
    {
        if (!preg_match('#<main>(.*)</main>#s', $page, $m)) {
            return '<div class="card">No se pudo generar esta sección.</div>';
        }
        $s = $m[1];
        $s = preg_replace('#<script>.*?</script>#s', '', $s);
        $s = preg_replace('#<nav class="tabs">.*?</nav>#s', '', $s);
        $s = preg_replace('#<form method="post"><input type="hidden" name="csrf"[^>]*><input type="hidden" name="action" value="analyze">.*?</form>#s', '', $s);
        $s = preg_replace('#<div class="row small" style="margin:-8px 0 16px">.*?</div>\s*(?=<)#s', '', $s, 1);
        $s = preg_replace('#<div class="small"><a href="[^"]*">← Proyectos</a></div>#', '', $s);
        $s = preg_replace('#href="\?[^"]*"#', 'href="#"', $s);
        $s = preg_replace('#<p class="small"><a href="\#">[^<]*</a></p>#', '', $s);
        return $s;
    }
}
