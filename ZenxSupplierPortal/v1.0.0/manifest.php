<?php
return [
    'pluginVersion' => 'v1.0.0',
    'pluginName' => 'zenX Supplier Portal',
    'pluginDescription' => 'Modern drop-ship / supplier interface for Zen Cart: each supplier gets their own sign-in at index.php?main_page=zenx_supplier and sees only products mapped to them (by vendor name and/or manufacturer) and orders containing their products. Suppliers can propose stock, cost and retail price changes (nothing changes until the store approves in Tools > zenX Supplier Portal), add carrier tracking to their orders, download product/order CSVs, and view sales reports for their own lines. New supplier accounts are created disabled; per-supplier permissions, order notification emails, login rate limiting, audit log and tabbed admin included.',
    'pluginAuthor' => 'zenX',
    'pluginId' => '0',
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2', 'v2.2.3'],
    'changelog' => 'v1.0.0 2026-12-22: initial release - supplier login limited to own products/orders (vendor/manufacturer mapping), stock/cost/price proposals with admin approval, tracking entry written to order history, CSV downloads, own-line sales reports, per-supplier permissions, new-order notification emails, tabbed admin (Dashboard/Suppliers/Proposals/Tracking/Reports/Settings/Help), accounts disabled by default.',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-supplier-portal',
    'pluginGroups' => [],
];
