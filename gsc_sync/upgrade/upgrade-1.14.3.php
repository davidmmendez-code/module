<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.14.3: the 404 list in the audit can be acted on and follows the monitor. Nothing to migrate. */
function upgrade_module_1_14_3($module)
{
    return true;
}
