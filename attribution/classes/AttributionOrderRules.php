<?php
/**
 * Which orders count as sales. Pure logic, no PrestaShop dependencies, so it can be tested on its own.
 */
class AttributionOrderRules
{
    /** Customers whose first or last name contains the word "test" are test orders. */
    public static function isTestCustomer(string $firstname, string $lastname): bool
    {
        return (bool) preg_match('/\btest\b/i', $firstname . ' ' . $lastname);
    }

    /**
     * An order counts only when its state is accounting (paid, preparing, shipped, delivered)
     * and it is not a test order. Cancelled and refunded orders do not count.
     *
     * @param int[] $countableStates
     */
    public static function isCountable(int $stateId, array $countableStates, string $firstname, string $lastname): bool
    {
        return in_array($stateId, $countableStates, true) && !self::isTestCustomer($firstname, $lastname);
    }
}
