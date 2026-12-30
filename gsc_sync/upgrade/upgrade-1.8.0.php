<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.8.0: states per problem (GSC_STATES) and history (GSC_HISTORY) live in new settings that start empty. Nothing to migrate. */
function upgrade_module_1_8_0($module)
{
    return true;
}
