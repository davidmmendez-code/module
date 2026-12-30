<?php
require_once __DIR__ . '/Rules404.php';

/** Database access for the 404 monitor. */
class Monitor404
{
    const MAX_ROWS = 5000;

    private static function t(): string
    {
        return _DB_PREFIX_ . 'gsc_sync_404';
    }

    public static function find(string $path): ?array
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . self::t() . "` WHERE path_hash = '" . pSQL(md5($path)) . "'");
        return $row ?: null;
    }

    /** Counts one more visit to a missing URL (creates the row the first time). */
    public static function log(string $path, string $referer, bool $external): void
    {
        $db = Db::getInstance();
        $now = date('Y-m-d H:i:s');
        $referer = mb_substr($referer, 0, 255);
        // New rows are capped so a bot crawling random URLs cannot fill the database.
        if (!self::find($path) && (int) $db->getValue('SELECT COUNT(*) FROM `' . self::t() . '`') >= self::MAX_ROWS) {
            return;
        }
        $db->execute('INSERT INTO `' . self::t() . '` (path_hash, path, hits, referer, external_ref, first_seen, last_seen) VALUES ('
            . "'" . pSQL(md5($path)) . "', '" . pSQL($path) . "', 1, '" . pSQL($referer) . "', " . (int) $external . ", '$now', '$now')
            ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = '$now',
            referer = IF('" . pSQL($referer) . "' <> '', '" . pSQL($referer) . "', referer),
            external_ref = GREATEST(external_ref, " . (int) $external . ')');
    }

    public static function served(int $id): void
    {
        Db::getInstance()->execute('UPDATE `' . self::t() . '` SET served = served + 1, last_seen = NOW() WHERE id_404 = ' . $id);
    }

    /** 404s of the last $days days with no redirect and not ignored: links from other sites first, then most visited. */
    public static function pending(int $limit, int $days = 30): array
    {
        return Db::getInstance()->executeS('SELECT * FROM `' . self::t() . '` WHERE code = 0 AND ignored = 0
            AND last_seen >= DATE_SUB(NOW(), INTERVAL ' . (int) $days . ' DAY) ORDER BY external_ref DESC, hits DESC LIMIT ' . (int) $limit) ?: [];
    }

    public static function redirects(): array
    {
        return Db::getInstance()->executeS('SELECT * FROM `' . self::t() . '` WHERE code > 0 ORDER BY served DESC, id_404 DESC') ?: [];
    }

    /** Creates (or replaces) the redirect of a path that is known to disappear, without waiting for the first visit. */
    public static function upsertRedirect(string $path, string $target, int $code): void
    {
        $now = date('Y-m-d H:i:s');
        Db::getInstance()->execute('INSERT INTO `' . self::t() . '` (path_hash, path, hits, target, code, first_seen, last_seen) VALUES ('
            . "'" . pSQL(md5($path)) . "', '" . pSQL($path) . "', 0, '" . pSQL($target) . "', " . (int) $code . ", '$now', '$now')
            ON DUPLICATE KEY UPDATE target = '" . pSQL($target) . "', code = " . (int) $code . ', ignored = 0');
    }

    public static function save(int $id, string $target, int $code): void
    {
        Db::getInstance()->execute('UPDATE `' . self::t() . "` SET target = '" . pSQL($code === 410 ? '' : $target) . "', code = " . (int) $code
            . ', ignored = 0 WHERE id_404 = ' . $id);
    }

    /** Marks as ignored the logged paths that are only bot probes or files (the rules got stricter since they were logged). Returns how many. */
    public static function ignoreNoise(): int
    {
        $n = 0;
        foreach (self::pending(2000) as $r) {
            if (Rules404::isNoise((string) $r['path'])) {
                self::ignore((int) $r['id_404']);
                $n++;
            }
        }
        return $n;
    }

    public static function ignore(int $id): void
    {
        Db::getInstance()->execute('UPDATE `' . self::t() . '` SET ignored = 1 WHERE id_404 = ' . $id);
    }

    /** Removes the redirect; the URL goes back to the pending list and keeps its visits. */
    public static function clearRedirect(int $id): void
    {
        Db::getInstance()->execute('UPDATE `' . self::t() . "` SET target = '', code = 0 WHERE id_404 = " . $id);
    }

    /** Old, redirect-less rows are dropped after 90 days. */
    public static function purge(): void
    {
        Db::getInstance()->execute('DELETE FROM `' . self::t() . '` WHERE code = 0 AND last_seen < DATE_SUB(NOW(), INTERVAL 90 DAY)');
    }
}
