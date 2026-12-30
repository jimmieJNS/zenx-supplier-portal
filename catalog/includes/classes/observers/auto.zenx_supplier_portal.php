<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Supplier Portal: email enabled suppliers when a checkout order
 * contains their products. Wrapped so it can never break checkout.
 * @license GNU General Public License v2.0
 */
class zcObserverZenxSupplierPortal extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_CHECKOUT_PROCESS_AFTER_ORDER_CREATE']);
    }
    public function updateNotifyCheckoutProcessAfterOrderCreate(&$callingClass, $notifier, $paramsArray = [])
    {
        try {
            $oid = 0;
            if (is_array($paramsArray)) {
                $oid = (int)($paramsArray['order_id'] ?? $paramsArray['orders_id'] ?? 0);
            }
            if ($oid <= 0 && isset($GLOBALS['order']) && is_object($GLOBALS['order'])) {
                $oid = (int)($GLOBALS['order']->info['orders_id'] ?? 0);
            }
            if ($oid <= 0) return;
            require_once dirname(__DIR__) . '/ZenxSupplierPortalManager.php';
            ZenxSupplierPortalManager::notifyOrder($oid);
        } catch (Throwable $e) {
        }
    }
}
