<?php
/**
 * Upgrade to 0.3.1: adds the amounts without tax and without shipping to each order and fills
 * them for the orders already stored. Idempotent. No order data is removed.
 */
function upgrade_module_0_3_1($module)
{
    $db = Db::getInstance();
    $p = _DB_PREFIX_;

    foreach (['total_excl', 'products_excl'] as $column) {
        if (!$db->executeS("SHOW COLUMNS FROM `{$p}attribution_order` LIKE '$column'")) {
            if (!$db->execute("ALTER TABLE `{$p}attribution_order` ADD COLUMN `$column` DECIMAL(20,6) NOT NULL DEFAULT 0")) {
                return false;
            }
        }
    }

    return (bool) $db->execute(
        "UPDATE `{$p}attribution_order` a
         INNER JOIN `{$p}orders` o ON o.id_order = a.id_order
         SET a.total_excl = ROUND(o.total_paid_tax_excl / CASE WHEN o.conversion_rate > 0 THEN o.conversion_rate ELSE 1 END, 6),
             a.products_excl = ROUND((o.total_paid_tax_excl - o.total_shipping_tax_excl) / CASE WHEN o.conversion_rate > 0 THEN o.conversion_rate ELSE 1 END, 6)
         WHERE a.total_excl = 0"
    );
}
