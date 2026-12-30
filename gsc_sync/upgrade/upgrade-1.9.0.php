<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.9.0: alert on drops of clicks (GSC_ALERT_DROP, GSC_ALERT) and cron that audits even without email. New settings start empty (default 30 %). */
function upgrade_module_1_9_0($module)
{
    return true;
}
