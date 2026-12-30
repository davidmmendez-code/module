<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.14.1: warning when the stored analysis comes from an older version; note for pages that cannot be edited. Nothing to migrate. */
function upgrade_module_1_14_1($module)
{
    return true;
}
