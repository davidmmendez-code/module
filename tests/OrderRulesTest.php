<?php
/**
 * Run with: php tests/OrderRulesTest.php
 * Checks which orders count as sales. Pure PHP.
 */
require __DIR__ . '/../attribution/classes/AttributionOrderRules.php';

$failures = 0;
$check = function (string $name, bool $expected, bool $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n";
    } else {
        echo "ok:   $name\n";
    }
};

$countable = [2, 3, 4, 5]; // paid, preparing, shipped, delivered
$check('paid order counts', true, AttributionOrderRules::isCountable(2, $countable, 'Ana', 'Pérez'));
$check('shipped order counts', true, AttributionOrderRules::isCountable(4, $countable, 'Ana', 'Pérez'));
$check('cancelled order does not count', false, AttributionOrderRules::isCountable(6, $countable, 'Ana', 'Pérez'));
$check('refunded order does not count', false, AttributionOrderRules::isCountable(7, $countable, 'Ana', 'Pérez'));
$check('awaiting payment does not count', false, AttributionOrderRules::isCountable(1, $countable, 'Ana', 'Pérez'));
$check('test customer by last name does not count', false, AttributionOrderRules::isCountable(2, $countable, 't.', 'test'));
$check('test customer by first name does not count', false, AttributionOrderRules::isCountable(2, $countable, 'Test', 'Pérez'));
$check('name containing "test" as part of a word still counts', true, AttributionOrderRules::isCountable(2, $countable, 'Testigo', 'Pérez'));

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
