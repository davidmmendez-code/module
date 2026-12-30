<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.5.0: dashboard, grouped findings, text fixes with undo. Only adds what is missing (the SQL is CREATE TABLE IF NOT EXISTS):
 * settings, Google key, logs, redirections and saved reports are kept as they are.
 */
function upgrade_module_1_5_0($module)
{
    foreach (require dirname(__DIR__) . '/sql/install.php' as $q) {
        if (!Db::getInstance()->execute(str_replace('PREFIX_', _DB_PREFIX_, $q))) {
            return false;
        }
    }
    foreach (Gsc_Sync::HOOKS as $hook) {
        $module->registerHook($hook);
    }
    $module->registerHook('displayHeader');
    if (!Configuration::get('GSC_CRON_TOKEN')) {
        Configuration::updateValue('GSC_CRON_TOKEN', bin2hex(random_bytes(16)));
    }
    return true;
}
