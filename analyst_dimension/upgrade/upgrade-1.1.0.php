<?php
/**
 * Upgrade to 1.1.0: adds the journey column to orders. Runs from the back office when the
 * module is updated. Adds the column only if it is missing and removes no data.
 */
function upgrade_module_1_1_0($module)
{
    $table = _DB_PREFIX_ . 'analyst_dimension_order';
    $db = Db::getInstance();
    $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'journey\'');
    if (!$exists) {
        return (bool) $db->execute("ALTER TABLE `$table` ADD COLUMN `journey` VARCHAR(255) NOT NULL DEFAULT ''");
    }
    return true;
}
