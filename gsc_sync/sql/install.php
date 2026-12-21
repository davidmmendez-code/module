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
];
