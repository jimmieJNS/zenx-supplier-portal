<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Supplier Portal admin: pending proposal / price-sheet badge on the orders page.
 * @license GNU General Public License v2.0
 */
class zcObserverZenxSupplierPortalAdmin extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }
    public function updateNotifyAdminFooterEnd(&$callingClass, $notifier)
    {
        if (empty($_SESSION['admin_id'])) return;
        $cmd = (string)($_GET['cmd'] ?? '');
        if ($cmd !== 'orders' && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'orders.php') return;
        global $db;
        try {
            $p = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
            $r = $db->Execute("SELECT COUNT(*) AS c FROM " . $p . "zenx_supplier_proposals WHERE status = 'pending'");
            $n = $r->EOF ? 0 : (int)$r->fields['c'];
            $sheets = 0;
            try {
                $r2 = $db->Execute("SELECT COUNT(*) AS c FROM " . $p . "zenx_supplier_price_sheets WHERE status = 'pending'");
                $sheets = $r2->EOF ? 0 : (int)$r2->fields['c'];
            } catch (Throwable $e) {}
            $unmapped = 0;
            try {
                $r3 = $db->Execute("SELECT COUNT(*) AS c FROM " . $p . "zenx_supplier_suppliers"
                    . " WHERE status = 1 AND (vendor_name = '' OR vendor_name IS NULL) AND manufacturers_id = 0");
                $unmapped = $r3->EOF ? 0 : (int)$r3->fields['c'];
            } catch (Throwable $e) {}
            $selfPicked = 0;
            try {
                $r4 = $db->Execute("SELECT COUNT(*) AS c FROM " . $p . "zenx_supplier_suppliers"
                    . " WHERE status = 1 AND self_mapped = 1");
                $selfPicked = $r4->EOF ? 0 : (int)$r4->fields['c'];
            } catch (Throwable $e) {}
            if ($n <= 0 && $sheets <= 0 && $unmapped <= 0 && $selfPicked <= 0) return;
            $url = zen_href_link('zenx_supplier_portal',
                ($selfPicked > 0 || $unmapped > 0) ? 'tab=suppliers' : ($n > 0 ? 'tab=proposals' : 'tab=price_sheets'));
            $parts = [];
            if ($selfPicked > 0) $parts[] = '⚠ ' . $selfPicked . ' self-picked sign-up' . ($selfPicked === 1 ? '' : 's') . ' to verify';
            if ($unmapped > 0) $parts[] = $unmapped . ' sign-up' . ($unmapped === 1 ? '' : 's') . ' to map';
            if ($n > 0) $parts[] = $n . ' proposal' . ($n === 1 ? '' : 's') . ' waiting';
            if ($sheets > 0) $parts[] = $sheets . ' price sheet' . ($sheets === 1 ? '' : 's') . ' waiting';
            $label = 'Supplier Portal: ' . implode(' · ', $parts);
            echo '<div style="position:fixed;left:16px;bottom:16px;z-index:9999;background:#0369a1;color:#fff;'
                . 'padding:10px 14px;border-radius:999px;font-weight:700;box-shadow:0 4px 16px rgba(0,0,0,.35)">'
                . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="color:#fff;text-decoration:none">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></div>';
        } catch (Throwable $e) {
        }
    }
}
