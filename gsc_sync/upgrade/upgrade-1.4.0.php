<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.4.0: speed, index status, weekly report. Creates the token that protects the cron URL. */
function upgrade_module_1_4_0($module)
{
    if (!Configuration::get('GSC_CRON_TOKEN')) {
        Configuration::updateValue('GSC_CRON_TOKEN', bin2hex(random_bytes(16)));
    }
    return true;
}
