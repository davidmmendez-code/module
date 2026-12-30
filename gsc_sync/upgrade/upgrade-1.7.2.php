<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.7.2: only changes screens (clickable 404 links, «Dónde» guidance in the audit). Nothing to migrate. */
function upgrade_module_1_7_2($module)
{
    return true;
}
