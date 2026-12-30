<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxSupplierPortalManager.php';
        ZenxSupplierPortalManager::ensureSchema();
        zen_deregister_admin_pages(['toolsZenxSupplierPortal']);
        zen_register_admin_page('toolsZenxSupplierPortal', 'BOX_TOOLS_ZENX_SUPPLIER_PORTAL',
            'FILENAME_ZENX_SUPPLIER_PORTAL', '', 'tools', 'Y', 22);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)
            VALUES (1, 'toolsZenxSupplierPortal')");
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        // Supplier/proposal/tracking/audit data kept on uninstall.
        zen_deregister_admin_pages(['toolsZenxSupplierPortal']);
        parent::executeUninstall();
    }
}
