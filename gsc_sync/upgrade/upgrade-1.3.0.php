<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.3.0: 404 monitor table (the install queries are idempotent). */
function upgrade_module_1_3_0($module)
{
    foreach (require dirname(__DIR__) . '/sql/install.php' as $q) {
        if (!Db::getInstance()->execute(str_replace('PREFIX_', _DB_PREFIX_, $q))) {
            return false;
        }
    }
    return true;
}
