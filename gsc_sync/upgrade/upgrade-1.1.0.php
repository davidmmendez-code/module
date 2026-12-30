<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.1.0: SEO audit (report table, header hook, auto-add switch). */
function upgrade_module_1_1_0($module)
{
    $queries = require dirname(__DIR__) . '/sql/install.php';
    foreach ($queries as $q) {
        if (!Db::getInstance()->execute(str_replace('PREFIX_', _DB_PREFIX_, $q))) {
            return false;
        }
    }
    if (Configuration::get('GSC_SD_AUTO') === false || Configuration::get('GSC_SD_AUTO') === null) { // never overwrite a choice already made
        Configuration::updateValue('GSC_SD_AUTO', 1);
    }
    return $module->registerHook('displayHeader');
}
