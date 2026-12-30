<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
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
// Admin vendor preview (v1.4.0): signed token from admin opens the exact
// portal read-only for 30 minutes. Token is stripped from the URL at once.
$zspPreview = false; $zspPreviewExp = 0;
if (!empty($_GET['zsp_preview'])) {
    if (session_status() !== PHP_SESSION_ACTIVE && function_exists('zen_session_start')) zen_session_start();
    $payload = ZenxSupplierPortalManager::verifyPreviewToken((string)$_GET['zsp_preview']);
    if ($payload) {
        $_SESSION['zenx_supplier_preview'] = $payload;
        $pv = ZenxSupplierPortalManager::previewSupplier($payload);
        ZenxSupplierPortalManager::audit((string)($payload['admin'] ?? 'admin'),
            'admin_preview_started', (int)($payload['supplier_id'] ?? 0), 0, 0,
            'Preview as ' . (string)($pv['company'] ?? ($payload['label'] ?? '')));
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header('Location: index.php?main_page=zenx_supplier&view=dashboard');
    exit;
}
if (!empty($_SESSION['zenx_supplier_preview']) && is_array($_SESSION['zenx_supplier_preview'])) {
    $payload = $_SESSION['zenx_supplier_preview'];
    if ((int)($payload['exp'] ?? 0) >= time()) {
        $pv = ZenxSupplierPortalManager::previewSupplier($payload);
        if ($pv) { $zspSupplier = $pv; $zspPreview = true; $zspPreviewExp = (int)$payload['exp']; }
    } else {
        unset($_SESSION['zenx_supplier_preview']);
        $zspErr = 'Admin preview expired (30 minutes). Start it again from Admin > Tools > zenX Supplier Portal.';
    }
}
$view = (string)($_GET['view'] ?? 'dashboard');
if (!in_array($view, ['dashboard','products','orders','proposals','price_sheets','reports','account'], true)) $view='dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['zsp_action'] ?? '');
    if (!hash_equals($zspToken, (string)($_POST['zsp_token'] ?? ''))) {
        $zspErr = 'Session timed out. Please try again.';
    } elseif ($act === 'login') {
        if (empty($zspSettings['portal_enabled'])) { $zspErr='Supplier portal is turned off.'; }
        else {
            $ident = strtolower(trim((string)($_POST['email'] ?? '')));
            $email = $ident;
            $pass = (string)($_POST['password'] ?? '');
            $max = max(3,(int)$zspSettings['login_max_attempts']);
            $r = $db->Execute("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('audit')
                ." WHERE action='login_failed' AND actor='".zen_db_input($email)
                ."' AND date_added >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
            if (!$r->EOF && (int)$r->fields['c'] >= $max) {
                $zspErr = 'Too many failed sign-ins. Wait 15 minutes and try again.';
            } else {
                $q = $db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')
                    ." WHERE email='".zen_db_input($ident)."' OR username='".zen_db_input($ident)."' LIMIT 1");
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
                } elseif ($row && (int)$row['status']===2 && $row['password_hash']!==''
                        && password_verify($pass,(string)$row['password_hash'])) {
                    ZenxSupplierPortalManager::audit($email,'login_pending',(int)$row['supplier_id']);
                    $zspErr='Your account is not enabled yet. Please contact the store.';
                } else {
                    ZenxSupplierPortalManager::audit($email,'login_failed',(int)($row['supplier_id'] ?? 0));
                    $zspErr='Sign-in failed. Check your username/email and password, or ask the store to enable your account.';
                }
            }
        }
    } elseif ($act === 'signup') {
        if (!empty($_POST['website'])) { // honeypot: bots fill it, people never see it
            $zspMsg='Account created — you can sign in now.';
        } else {
            [$ok,$m]=ZenxSupplierPortalManager::registerSupplier($_POST);
            if($ok) $zspMsg=$m; else $zspErr=$m;
        }
    } elseif ($act === 'logout' || $act === 'exit_preview') {
        if ($zspPreview) {
            unset($_SESSION['zenx_supplier_preview']);
            $zspPreview=false; $zspSupplier=null; $zspMsg='Admin preview ended.';
        } else {
            if ($zspSupplier) ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'logout',(int)$zspSupplier['supplier_id']);
            unset($_SESSION['zenx_supplier_id'],$_SESSION['zenx_supplier_last']);
            $zspSupplier=null; $zspMsg='Signed out.';
        }
    } elseif ($zspPreview) {
        $zspErr='Admin preview is read-only — proposals, tracking, price-sheet uploads and password changes are blocked here. The vendor sees these same screens and can use them when signed in.';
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
    } elseif ($act === 'price_sheet') {
        if (empty($zspSupplier['can_price_sheets'])) $zspErr='Price sheet uploads are turned off for your account.';
        elseif (empty($zspSettings['allow_price_sheet_uploads'])) $zspErr='Price sheet uploads are turned off right now.';
        else {
            [$ok,$m]=ZenxSupplierPortalManager::storePriceSheet($zspSupplier, $_FILES['price_sheet'] ?? [],
                trim((string)($_POST['title']??'')), trim((string)($_POST['note']??'')),
                trim((string)($_POST['effective_date']??'')));
            if($ok){$zspMsg=$m;$view='price_sheets';}else{$zspErr=$m;$view='price_sheets';}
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

// Price sheet download (own sheets only; never in admin preview)
if ($zspSupplier && $zspPreview && (isset($_GET['download_sheet']) || isset($_GET['csv']))) {
    $zspErr = 'Downloads are blocked in admin preview (read-only).';
}
if ($zspSupplier && !$zspPreview && isset($_GET['download_sheet'])) {
    $row = ZenxSupplierPortalManager::priceSheet((int)$_GET['download_sheet']);
    if ($row && (int)$row['supplier_id'] === (int)$zspSupplier['supplier_id']
        && !empty($row['supplier_visible'])
        && !empty($zspSupplier['can_price_sheets'])) {
        ZenxSupplierPortalManager::audit((string)$zspSupplier['email'],'price_sheet_downloaded',
            (int)$zspSupplier['supplier_id'],0,0,(string)$row['original_name']);
        ZenxSupplierPortalManager::sendPriceSheetDownload($row);
    }
    $zspErr = 'That price sheet was not found on your account.';
    $view = 'price_sheets';
}
// CSV downloads (own data only)
if ($zspSupplier && !$zspPreview && isset($_GET['csv'])) {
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
$zspSignupOld = ($_SERVER['REQUEST_METHOD']==='POST' && (string)($_POST['zsp_action']??'')==='signup')
    ? array_intersect_key($_POST, array_flip(['company','contact_name','email','username','phone','requested_vendor','signup_mapping']))
    : [];
$zspSearch = trim((string)($_GET['q'] ?? ''));
$zspPage = max(1,(int)($_GET['page'] ?? 1));
$zspPerPage = 50;
