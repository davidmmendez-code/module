<?php
return [
    // One row per Meta visit (session), with the UTM of its entry click.
    'CREATE TABLE IF NOT EXISTS `PREFIX_analyst_dimension_visit` (
        `id_session` VARCHAR(64) NOT NULL,
        `source` VARCHAR(80) NOT NULL DEFAULT \'\',
        `medium` VARCHAR(80) NOT NULL DEFAULT \'\',
        `campaign` VARCHAR(80) NOT NULL DEFAULT \'\',
        `content` VARCHAR(80) NOT NULL DEFAULT \'\',
        `term` VARCHAR(80) NOT NULL DEFAULT \'\',
        `has_fbclid` TINYINT(1) NOT NULL DEFAULT 0,
        `landing_page` VARCHAR(255) NOT NULL DEFAULT \'\',
        `id_order` INT UNSIGNED NOT NULL DEFAULT 0,
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_session`),
        KEY `idx_date` (`date_add`),
        KEY `idx_campaign` (`campaign`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

    // One row per order that came from Meta, with the first and last click.
    'CREATE TABLE IF NOT EXISTS `PREFIX_analyst_dimension_order` (
        `id_order` INT UNSIGNED NOT NULL,
        `id_customer` INT UNSIGNED NOT NULL,
        `id_session` VARCHAR(64) NOT NULL DEFAULT \'\',
        `first_source` VARCHAR(80) NOT NULL DEFAULT \'\',
        `first_medium` VARCHAR(80) NOT NULL DEFAULT \'\',
        `first_campaign` VARCHAR(80) NOT NULL DEFAULT \'\',
        `first_content` VARCHAR(80) NOT NULL DEFAULT \'\',
        `first_term` VARCHAR(80) NOT NULL DEFAULT \'\',
        `last_source` VARCHAR(80) NOT NULL DEFAULT \'\',
        `last_medium` VARCHAR(80) NOT NULL DEFAULT \'\',
        `last_campaign` VARCHAR(80) NOT NULL DEFAULT \'\',
        `last_content` VARCHAR(80) NOT NULL DEFAULT \'\',
        `last_term` VARCHAR(80) NOT NULL DEFAULT \'\',
        `has_fbclid` TINYINT(1) NOT NULL DEFAULT 0,
        `journey` VARCHAR(255) NOT NULL DEFAULT \'\',
        `total_price` DECIMAL(20,6) NOT NULL DEFAULT 0,
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_order`),
        KEY `idx_date` (`date_add`),
        KEY `idx_last_campaign` (`last_campaign`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

    // Which Meta visit a cart belongs to, so orders can be matched without the cookie.
    'CREATE TABLE IF NOT EXISTS `PREFIX_analyst_dimension_cart` (
        `id_cart` INT UNSIGNED NOT NULL,
        `id_session` VARCHAR(64) NOT NULL DEFAULT \'\',
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_cart`),
        KEY `idx_session` (`id_session`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
];
