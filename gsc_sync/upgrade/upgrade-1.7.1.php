<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.7.1: fixes a wrongly written property («sc-domain:https://…») and stops automatic sending until the connection has been tested. */
function upgrade_module_1_7_1($module)
{
    $site = (string) Configuration::get('GSC_SITE_URL');
    if (stripos($site, 'sc-domain:') === 0) {
        $h = preg_replace('~^https?://~', '', strtolower(trim(substr($site, 10))));
        $h = preg_replace('~^www\.~', '', explode('/', $h, 2)[0]);
        Configuration::updateValue('GSC_SITE_URL', 'sc-domain:' . $h);
    }
    // 1.7.0 marked every shop with a key as "tested"; only keep that if the last attempt did not fail.
    $rows = Db::getInstance()->executeS('SELECT ok FROM `' . _DB_PREFIX_ . 'gsc_sync_log` ORDER BY id_log DESC LIMIT 1');
    if ($rows && !(int) $rows[0]['ok']) {
        Configuration::updateValue('GSC_CONN_OK', 0);
    }
    return true;
}
