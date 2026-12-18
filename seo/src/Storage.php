<?php
namespace Seo;

/**
 * SQLite storage: projects (your site + competitors), runs (one analysis batch) and
 * per-site analyses. Full reports are stored as JSON files next to the database.
 */
class Storage
{
    public \PDO $db;
    public string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? (Config::get('SEO_DATA_DIR') ?: dirname(__DIR__) . '/var');
        if (!is_dir($this->dir . '/reports')) {
            mkdir($this->dir . '/reports', 0775, true);
        }
        $this->db = new \PDO('sqlite:' . $this->dir . '/seo.sqlite', null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
        $this->db->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS project (
                id INTEGER PRIMARY KEY, name TEXT NOT NULL, domain TEXT NOT NULL,
                competitors TEXT NOT NULL DEFAULT '[]', max_pages INTEGER NOT NULL DEFAULT 100,
                created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS run (
                id INTEGER PRIMARY KEY, project_id INTEGER NOT NULL, status TEXT NOT NULL,
                message TEXT, created_at TEXT NOT NULL, finished_at TEXT
            );
            CREATE TABLE IF NOT EXISTS analysis (
                id INTEGER PRIMARY KEY, run_id INTEGER NOT NULL, site_url TEXT NOT NULL,
                is_main INTEGER NOT NULL, status TEXT NOT NULL, progress INTEGER NOT NULL DEFAULT 0,
                max_pages INTEGER NOT NULL, current_url TEXT, error TEXT,
                health INTEGER, pages INTEGER, errors INTEGER, warnings INTEGER, notices INTEGER,
                started_at TEXT, finished_at TEXT
            );
        SQL);
    }

    public function createProject(string $name, string $domain, array $competitors, int $maxPages): int
    {
        $st = $this->db->prepare('INSERT INTO project (name, domain, competitors, max_pages, created_at) VALUES (?,?,?,?,?)');
        $st->execute([$name, $domain, json_encode(array_values($competitors)), $maxPages, date('c')]);
        return (int) $this->db->lastInsertId();
    }

    public function updateProject(int $id, string $name, string $domain, array $competitors, int $maxPages): void
    {
        $this->db->prepare('UPDATE project SET name=?, domain=?, competitors=?, max_pages=? WHERE id=?')
            ->execute([$name, $domain, json_encode(array_values($competitors)), $maxPages, $id]);
    }

    public function deleteProject(int $id): void
    {
        foreach ($this->runs($id) as $run) {
            foreach ($this->analyses($run['id']) as $a) {
                @unlink($this->reportPath($a['id']));
            }
            $this->db->prepare('DELETE FROM analysis WHERE run_id=?')->execute([$run['id']]);
        }
        $this->db->prepare('DELETE FROM run WHERE project_id=?')->execute([$id]);
        $this->db->prepare('DELETE FROM project WHERE id=?')->execute([$id]);
    }

    public function project(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM project WHERE id=?');
        $st->execute([$id]);
        $p = $st->fetch();
        if ($p) {
            $p['competitors'] = json_decode($p['competitors'], true) ?: [];
        }
        return $p ?: null;
    }

    public function projects(): array
    {
        $rows = $this->db->query('SELECT * FROM project ORDER BY id DESC')->fetchAll();
        foreach ($rows as &$r) {
            $r['competitors'] = json_decode($r['competitors'], true) ?: [];
            $r['last_run'] = $this->lastRun((int) $r['id']);
        }
        return $rows;
    }

    /** Creates a run with one queued analysis per site (main first). */
    public function createRun(array $project): int
    {
        $this->db->beginTransaction();
        $this->db->prepare('INSERT INTO run (project_id, status, created_at) VALUES (?, ?, ?)')
            ->execute([$project['id'], 'queued', date('c')]);
        $runId = (int) $this->db->lastInsertId();
        $st = $this->db->prepare('INSERT INTO analysis (run_id, site_url, is_main, status, max_pages) VALUES (?,?,?,?,?)');
        $st->execute([$runId, $project['domain'], 1, 'queued', $project['max_pages']]);
        foreach ($project['competitors'] as $c) {
            $st->execute([$runId, $c, 0, 'queued', $project['max_pages']]);
        }
        $this->db->commit();
        return $runId;
    }

    public function run(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM run WHERE id=?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function nextQueuedRun(): ?array
    {
        return $this->db->query("SELECT * FROM run WHERE status='queued' ORDER BY id LIMIT 1")->fetch() ?: null;
    }

    /** Marks runs left in 'running' as failed. Only call while holding the worker lock. */
    public function failInterrupted(): int
    {
        $now = date('c');
        $this->db->prepare("UPDATE analysis SET status='error', error='Interrumpido', finished_at=? WHERE status IN ('running','queued') AND run_id IN (SELECT id FROM run WHERE status='running')")->execute([$now]);
        $st = $this->db->prepare("UPDATE run SET status='error', message='Interrumpido: el proceso se detuvo', finished_at=? WHERE status='running'");
        $st->execute([$now]);
        return $st->rowCount();
    }

    public function runs(int $projectId): array
    {
        $st = $this->db->prepare('SELECT * FROM run WHERE project_id=? ORDER BY id DESC');
        $st->execute([$projectId]);
        return $st->fetchAll();
    }

    public function lastRun(int $projectId, bool $finishedOnly = false): ?array
    {
        $sql = 'SELECT * FROM run WHERE project_id=?' . ($finishedOnly ? " AND status='done'" : '') . ' ORDER BY id DESC LIMIT 1';
        $st = $this->db->prepare($sql);
        $st->execute([$projectId]);
        return $st->fetch() ?: null;
    }

    public function setRun(int $id, string $status, ?string $message = null): void
    {
        $finished = in_array($status, ['done', 'error'], true) ? date('c') : null;
        $this->db->prepare('UPDATE run SET status=?, message=?, finished_at=COALESCE(?, finished_at) WHERE id=?')
            ->execute([$status, $message, $finished, $id]);
    }

    public function analyses(int $runId): array
    {
        $st = $this->db->prepare('SELECT * FROM analysis WHERE run_id=? ORDER BY is_main DESC, id');
        $st->execute([$runId]);
        return $st->fetchAll();
    }

    public function updateAnalysis(int $id, array $fields): void
    {
        $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
        $this->db->prepare("UPDATE analysis SET $sets WHERE id = :id")->execute($fields + ['id' => $id]);
    }

    public function reportPath(int $analysisId): string
    {
        return $this->dir . '/reports/' . $analysisId . '.json';
    }

    public function saveReport(int $analysisId, array $report): void
    {
        file_put_contents($this->reportPath($analysisId), json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function report(int $analysisId): ?array
    {
        $f = $this->reportPath($analysisId);
        return is_file($f) ? json_decode(file_get_contents($f), true) : null;
    }

    public function comparisonPath(int $runId): string
    {
        return $this->dir . '/reports/run-' . $runId . '.json';
    }
}
