<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** 1.14.2: fixes found on a real PrestaShop (saving no longer redirects to the dashboard, sitemap category dates, automatic redirect of deleted products). Nothing to migrate. */
function upgrade_module_1_14_2($module)
{
    return true;
}
