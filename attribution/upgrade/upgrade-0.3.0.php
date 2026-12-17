<?php
/**
 * Upgrade to 0.3.0: adds the "valid" mark to orders and sets it for the orders already stored.
 * Runs from the back office when the module is updated. No order data is removed.
 */
require_once __DIR__ . '/../classes/AttributionOrderRules.php';

function upgrade_module_0_3_0($module)
{
    $db = Db::getInstance();
    $p = _DB_PREFIX_;

    if (!$db->executeS("SHOW COLUMNS FROM `{$p}attribution_order` LIKE 'valid'")) {
        if (!$db->execute("ALTER TABLE `{$p}attribution_order` ADD COLUMN `valid` TINYINT(1) NOT NULL DEFAULT 1")) {
            return false;
        }
    }

    $states = array_map('intval', [
        Configuration::get('PS_OS_PAYMENT'),
        Configuration::get('PS_OS_PREPARATION'),
        Configuration::get('PS_OS_SHIPPING'),
        Configuration::get('PS_OS_DELIVERED'),
    ]);

    $rows = $db->executeS(
        "SELECT a.id_order, o.current_state, c.firstname, c.lastname
         FROM `{$p}attribution_order` a
         INNER JOIN `{$p}orders` o ON o.id_order = a.id_order
         LEFT JOIN `{$p}customer` c ON c.id_customer = o.id_customer"
    ) ?: [];

    foreach ($rows as $r) {
        $valid = AttributionOrderRules::isCountable(
            (int) $r['current_state'],
            $states,
            (string) $r['firstname'],
            (string) $r['lastname']
        ) ? 1 : 0;
        $db->update('attribution_order', ['valid' => $valid], 'id_order = ' . (int) $r['id_order']);
    }

    return true;
}
