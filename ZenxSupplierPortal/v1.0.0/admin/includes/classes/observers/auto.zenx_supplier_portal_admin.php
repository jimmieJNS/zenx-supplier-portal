<?php
/**
 * zenX Supplier Portal admin: pending-proposal badge on the orders page.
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
            if ($n <= 0) return;
            $url = zen_href_link('zenx_supplier_portal', 'tab=proposals');
            echo '<div style="position:fixed;left:16px;bottom:16px;z-index:9999;background:#0369a1;color:#fff;'
                . 'padding:10px 14px;border-radius:999px;font-weight:700;box-shadow:0 4px 16px rgba(0,0,0,.35)">'
                . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="color:#fff;text-decoration:none">'
                . 'Supplier Portal: ' . $n . ' proposal' . ($n === 1 ? '' : 's') . ' waiting</a></div>';
        } catch (Throwable $e) {
        }
    }
}
