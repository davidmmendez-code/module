<?php
return [
    // Every notification sent to Google, with its result.
    'CREATE TABLE IF NOT EXISTS `PREFIX_gsc_sync_log` (
        `id_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `type` VARCHAR(20) NOT NULL DEFAULT \'\',
        `target` VARCHAR(255) NOT NULL DEFAULT \'\',
        `ok` TINYINT(1) NOT NULL DEFAULT 0,
        `message` VARCHAR(255) NOT NULL DEFAULT \'\',
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_log`),
        KEY `idx_date` (`date_add`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

    // Last audit report (one row).
    'CREATE TABLE IF NOT EXISTS `PREFIX_gsc_sync_report` (
        `id_report` TINYINT UNSIGNED NOT NULL,
        `data` MEDIUMTEXT NOT NULL,
        PRIMARY KEY (`id_report`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

    // URLs that returned 404, with the redirect chosen for them (code 0 = none, 301/302/410).
    // Texts changed from the audit, with the previous value so each change can be undone.
    'CREATE TABLE IF NOT EXISTS `PREFIX_gsc_sync_fix` (
        `id_fix` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `type` VARCHAR(10) NOT NULL DEFAULT \'\',
        `id_object` INT UNSIGNED NOT NULL,
        `id_lang` INT UNSIGNED NOT NULL,
        `field` VARCHAR(20) NOT NULL DEFAULT \'\',
        `old_value` TEXT NOT NULL,
        `new_value` TEXT NOT NULL,
        `code` VARCHAR(40) NOT NULL DEFAULT \'\',
        `undone` TINYINT(1) NOT NULL DEFAULT 0,
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_fix`),
        KEY `idx_object` (`type`, `id_object`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
    'CREATE TABLE IF NOT EXISTS `PREFIX_gsc_sync_404` (
        `id_404` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `path_hash` CHAR(32) NOT NULL,
        `path` VARCHAR(500) NOT NULL,
        `hits` INT UNSIGNED NOT NULL DEFAULT 1,
        `referer` VARCHAR(255) NOT NULL DEFAULT \'\',
        `external_ref` TINYINT(1) NOT NULL DEFAULT 0,
        `target` VARCHAR(500) NOT NULL DEFAULT \'\',
        `code` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        `served` INT UNSIGNED NOT NULL DEFAULT 0,
        `ignored` TINYINT(1) NOT NULL DEFAULT 0,
        `first_seen` DATETIME NOT NULL,
        `last_seen` DATETIME NOT NULL,
        PRIMARY KEY (`id_404`),
        UNIQUE KEY `uq_path` (`path_hash`),
        KEY `idx_last` (`last_seen`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
];
