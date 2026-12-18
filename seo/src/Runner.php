<?php
namespace Seo;

/**
 * Executes a run: crawls and audits each site, then builds the competitor comparison.
 * Meant to be launched in the background by the web UI (bin/seo run <id>).
 */
class Runner
{
    public function __construct(private Storage $store) {}

    public function execute(int $runId): void
    {
        $run = $this->store->run($runId) ?? throw new \RuntimeException("Run $runId no existe");
        $this->store->setRun($runId, 'running');
        $profiles = [];
        $metrics = [];
        $mainSite = null;

        try {
            foreach ($this->store->analyses($runId) as $a) {
                $id = (int) $a['id'];
                $this->store->updateAnalysis($id, ['status' => 'running', 'started_at' => date('c')]);
                try {
                    $crawler = new Crawler();
                    $crawler->maxPages = (int) $a['max_pages'];
                    $last = 0;
                    $crawler->onProgress = function (int $done, int $max, string $url) use ($id, &$last) {
                        if (microtime(true) - $last > 1) { // don't hammer SQLite
                            $this->store->updateAnalysis($id, ['progress' => $done, 'current_url' => $url]);
                            $last = microtime(true);
                        }
                    };
                    $crawl = $crawler->crawl($a['site_url']);
                    $report = self::buildReport($crawl);
                    $this->store->saveReport($id, $report);
                    $this->store->updateAnalysis($id, [
                        'status' => 'done', 'progress' => count($crawl['pages']), 'current_url' => null,
                        'health' => $report['audit']['health'], 'pages' => count($crawl['pages']),
                        'errors' => $report['audit']['counts']['error'], 'warnings' => $report['audit']['counts']['warning'],
                        'notices' => $report['audit']['counts']['notice'], 'finished_at' => date('c'),
                    ]);
                    $metrics[$crawl['site']] = $report['metrics'];
                    $profiles[$crawl['site']] = $report['keywords'];
                    if ($a['is_main']) {
                        $mainSite = $crawl['site'];
                    }
                } catch (\Throwable $e) {
                    $this->store->updateAnalysis($id, ['status' => 'error', 'error' => $e->getMessage(), 'finished_at' => date('c')]);
                }
            }

            $comparison = ['main' => $mainSite, 'metrics' => $metrics, 'gap' => null];
            if ($mainSite !== null && count($profiles) > 1) {
                $rivals = $profiles;
                unset($rivals[$mainSite]);
                $comparison['gap'] = Competitors::keywordGap($profiles[$mainSite], $rivals);
            }
            file_put_contents($this->store->comparisonPath($runId), json_encode($comparison, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $failed = count(array_filter($this->store->analyses($runId), fn($a) => $a['status'] === 'error'));
            $this->store->setRun($runId, 'done', $failed ? "$failed sitio(s) no se pudieron analizar" : null);
        } catch (\Throwable $e) {
            $this->store->setRun($runId, 'error', $e->getMessage());
        }
    }

    /** Turns a crawl into the stored report (drops page text to keep files small). */
    public static function buildReport(array $crawl): array
    {
        $audit = Auditor::audit($crawl);
        $keywords = Keywords::profile($crawl['pages']);
        $metrics = Competitors::metrics($crawl, $audit);
        $pages = array_map(function ($p) {
            unset($p['text'], $p['external_links']);
            $p['internal_links'] = count($p['internal_links']);
            return $p;
        }, $crawl['pages']);
        $crawl['pages'] = $pages;
        return ['crawl' => $crawl, 'audit' => $audit, 'keywords' => $keywords, 'metrics' => $metrics];
    }
}
