<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.6.0: structured data tab, to-do list in the summary. Nothing to migrate: the new settings (GSC_SD_TYPES, GSC_ORG)
 * are created when first saved and default to "everything on, no company data", which keeps the previous behaviour.
 */
function upgrade_module_1_6_0($module)
{
    foreach (require dirname(__DIR__) . '/sql/install.php' as $q) {
        if (!Db::getInstance()->execute(str_replace('PREFIX_', _DB_PREFIX_, $q))) {
            return false;
        }
    }
    return true;
}
