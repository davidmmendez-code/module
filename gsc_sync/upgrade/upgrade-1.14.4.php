<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.14.4: the panel stays where the change was made; proposals no longer add the shop name. Nothing to migrate. */
function upgrade_module_1_14_4($module)
{
    return true;
}
