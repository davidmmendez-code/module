<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.10.0: position snapshots (GSC_POS) and measured results of changes (GSC_IMPACT) start empty. Nothing to migrate. */
function upgrade_module_1_10_0($module)
{
    return true;
}
