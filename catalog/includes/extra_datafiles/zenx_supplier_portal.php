<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Supplier Portal: filenames + tables. */
if (!defined('FILENAME_ZENX_SUPPLIER_PORTAL')) define('FILENAME_ZENX_SUPPLIER_PORTAL', 'zenx_supplier_portal');
if (!defined('FILENAME_ZENX_SUPPLIER')) define('FILENAME_ZENX_SUPPLIER', 'zenx_supplier');
if (!defined('TABLE_ZENX_SUPPLIER_SUPPLIERS')) define('TABLE_ZENX_SUPPLIER_SUPPLIERS', DB_PREFIX . 'zenx_supplier_suppliers');
if (!defined('TABLE_ZENX_SUPPLIER_PROPOSALS')) define('TABLE_ZENX_SUPPLIER_PROPOSALS', DB_PREFIX . 'zenx_supplier_proposals');
if (!defined('TABLE_ZENX_SUPPLIER_SHIPMENTS')) define('TABLE_ZENX_SUPPLIER_SHIPMENTS', DB_PREFIX . 'zenx_supplier_shipments');
if (!defined('TABLE_ZENX_SUPPLIER_AUDIT')) define('TABLE_ZENX_SUPPLIER_AUDIT', DB_PREFIX . 'zenx_supplier_audit');
if (!defined('TABLE_ZENX_SUPPLIER_SETTINGS')) define('TABLE_ZENX_SUPPLIER_SETTINGS', DB_PREFIX . 'zenx_supplier_settings');
if (!defined('TABLE_ZENX_SUPPLIER_PRICE_SHEETS')) define('TABLE_ZENX_SUPPLIER_PRICE_SHEETS', DB_PREFIX . 'zenx_supplier_price_sheets');
