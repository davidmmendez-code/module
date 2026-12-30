<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.11.0: hook that redirects a deleted product to its category (off until the option is ticked). */
function upgrade_module_1_11_0($module)
{
    return $module->registerHook('actionObjectProductDeleteBefore');
}
