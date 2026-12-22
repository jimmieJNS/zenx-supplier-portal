<?php
/** zenX Supplier Portal storefront controller. */
require_once dirname(__DIR__, 3) . '/classes/ZenxSupplierPortalManager.php';
global $db;
ZenxSupplierPortalManager::ensureSchema();
$zspSettings = ZenxSupplierPortalManager::settings();
$zspMsg = ''; $zspErr = '';
if (empty($_SESSION['zenx_supplier_token'])) $_SESSION['zenx_supplier_token'] = bin2hex(random_bytes(16));
$zspToken = $_SESSION['zenx_supplier_token'];
$zspSupplier = null;
$sid = (int)($_SESSION['zenx_supplier_id'] ?? 0);
$last = (int)($_SESSION['zenx_supplier_last'] ?? 0);
if ($sid > 0) {
    if ($last > 0 && time() - $last > max(5,(int)$zspSettings['session_minutes']) * 60) {
        unset($_SESSION['zenx_supplier_id'], $_SESSION['zenx_supplier_last']);
    } else {
        $cand = ZenxSupplierPortalManager::supplier($sid);
        if ($cand && (int)$cand['status'] === 1 && !empty($zspSettings['portal_enabled'])) {
            $zspSupplier = $cand; $_SESSION['zenx_supplier_last'] = time();
        } else { unset($_SESSION['zenx_supplier_id'], $_SESSION['zenx_supplier_last']); }
    }
}
$view = (string)($_GET['view'] ?? 'dashboard');
if (!in_array($view, ['dashboard','products','orders','proposals','reports','account'], true)) $view='dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['zsp_action'] ?? '');
    if (!hash_equals($zspToken, (string)($_POST['zsp_token'] ?? ''))) {
        $zspErr = 'Session timed out. Please try again.';
    } elseif ($act === 'login') {
        if (empty($zspSettings['portal_enabled'])) { $zspErr='Supplier portal is turned off.'; }
        else {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $pass = (string)($_POST['password'] ?? '');
            $max = max(3,(int)$zspSettings['login_max_attempts']);
            $r = $db->Execute("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('audit')
                ." WHERE action='login_failed' AND actor='".zen_db_input($email)
                ."' AND date_added >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
            if (!$r->EOF && (int)$r->fields['c'] >= $max) {
                $zspErr = 'Too many failed sign-ins. Wait 15 minutes and try again.';
            } else {
                $q = $db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')
                    ." WHERE email='".zen_db_input($email)."' LIMIT 1");
                $row = $q->EOF ? null : $q->fields;
                if ($row && (int)$row['status']===1 && $row['password_hash']!=='' && password_verify($pass,(string)$row['password_hash'])) {
                    if (session_status()===PHP_SESSION_ACTIVE) @session_regenerate_id(true);
                    $_SESSION['zenx_supplier_id']=(int)$row['supplier_id'];
                    $_SESSION['zenx_supplier_last']=time();
                    $_SESSION['zenx_supplier_token']=bin2hex(random_bytes(16)); $zspToken=$_SESSION['zenx_supplier_token'];
                    $zspSupplier=$row;
                    $db->Execute("UPDATE ".ZenxSupplierPortalManager::t('suppliers')
                        ." SET last_login=NOW() WHERE supplier_id=".(int)$row['supplier_id']);
                    ZenxSupplierPortalManager::audit($email,'login',(int)$row['supplier_id']);
                    $zspMsg='Welcome back.';
                } else {
                    ZenxSupplierPortalManager::audit($email,'login_failed',(int)($row['supplier_id'] ?? 0));
                    $zspErr='Sign-in failed. Check your email and password, or ask the store to enable your account.';
                }
            }
        }
    } elseif ($act === 'logout') {
        if ($zspSupplier) ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'logout',(int)$zspSupplier['supplier_id']);
        unset($_SESSION['zenx_supplier_id'],$_SESSION['zenx_supplier_last']);
        $zspSupplier=null; $zspMsg='Signed out.';
    } elseif (!$zspSupplier) {
        $zspErr='Please sign in first.';
    } elseif ($act === 'propose') {
        if (empty($zspSupplier['can_propose'])) $zspErr='Proposals are turned off for your account.';
        else {
            [$ok,$m]=ZenxSupplierPortalManager::createProposal($zspSupplier,(int)($_POST['products_id']??0),
                (string)($_POST['field_name']??''),(string)($_POST['new_value']??''),trim((string)($_POST['note']??'')));
            if($ok){$zspMsg=$m;$view='proposals';}else $zspErr=$m;
        }
    } elseif ($act === 'tracking') {
        if (empty($zspSupplier['can_tracking'])) $zspErr='Tracking is turned off for your account.';
        else {
            [$ok,$m]=ZenxSupplierPortalManager::addTracking($zspSupplier,(int)($_POST['orders_id']??0),
                trim((string)($_POST['carrier']??'')),trim((string)($_POST['tracking_number']??'')),
                trim((string)($_POST['tracking_url']??'')),trim((string)($_POST['note']??'')));
            if($ok){$zspMsg=$m;$view='orders';}else $zspErr=$m;
        }
    } elseif ($act === 'password') {
        $cur=(string)($_POST['current_password']??''); $new=(string)($_POST['new_password']??'');
        if (!password_verify($cur,(string)$zspSupplier['password_hash'])) $zspErr='Current password is wrong.';
        elseif (strlen($new)<10) $zspErr='New password must be at least 10 characters.';
        else {
            $db->Execute("UPDATE ".ZenxSupplierPortalManager::t('suppliers')." SET password_hash='"
                .zen_db_input(password_hash($new,PASSWORD_DEFAULT))."',last_modified=NOW() WHERE supplier_id="
                .(int)$zspSupplier['supplier_id']);
            ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'password_changed',(int)$zspSupplier['supplier_id']);
            $zspMsg='Password changed.'; $view='account';
        }
    }
}

// CSV downloads (own data only)
if ($zspSupplier && isset($_GET['csv'])) {
    $kind=(string)$_GET['csv'];
    if ($kind==='products' && !empty($zspSupplier['can_products'])) {
        $rows=[];
        foreach (ZenxSupplierPortalManager::products($zspSupplier,'',1000) as $p) {
            $rows[]=[$p['products_id'],$p['products_model'],$p['products_name'],$p['products_quantity'],
                $p['products_cost'],$p['products_price'],(int)$p['products_status']?'Active':'Inactive'];
        }
        ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'csv_products',(int)$zspSupplier['supplier_id']);
        ZenxSupplierPortalManager::sendCsv('supplier-products.csv',
            ['Product ID','Model','Name','Stock quantity','Cost','Retail price','Status'],$rows);
    }
    if ($kind==='orders' && !empty($zspSupplier['can_orders'])) {
        $rows=[];
        foreach (ZenxSupplierPortalManager::orders($zspSupplier,500) as $o) {
            foreach ($o['lines'] as $l) {
                $rows[]=[$o['orders_id'],$o['date_purchased'],$o['orders_status_name'],$l['products_model'],
                    $l['products_name'],$l['products_quantity'],$l['final_price'],
                    $o['delivery_city'],$o['delivery_state'],$o['delivery_postcode']];
            }
        }
        ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'csv_orders',(int)$zspSupplier['supplier_id']);
        ZenxSupplierPortalManager::sendCsv('supplier-orders.csv',
            ['Order','Date','Status','Model','Product','Qty','Line price','City','State','ZIP'],$rows);
    }
}
$zspSearch = trim((string)($_GET['q'] ?? ''));
$zspPage = max(1,(int)($_GET['page'] ?? 1));
$zspPerPage = 50;
