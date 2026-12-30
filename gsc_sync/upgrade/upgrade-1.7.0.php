<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.7.0: guided connection to Google. Nothing to migrate; the connection is tested again the first time (GSC_CONN_OK is created on success). */
function upgrade_module_1_7_0($module)
{
    // Shops that were already connected keep working: mark them as tested so the wizard does not appear.
    if (!Configuration::get('GSC_CONN_OK') && Configuration::get('GSC_SA_JSON') && Configuration::get('GSC_SITE_URL')) {
        Configuration::updateValue('GSC_CONN_OK', time());
    }
    return true;
}
