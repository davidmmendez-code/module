<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.12.0: alternative texts of images and internal link suggestions. No new settings or tables (batches go to the existing history table). */
function upgrade_module_1_12_0($module)
{
    return true;
}
