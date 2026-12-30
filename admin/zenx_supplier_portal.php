<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Tools > zenX Supplier Portal admin. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxSupplierPortalManager.php';
ZenxSupplierPortalManager::ensureSchema();
$e = static fn($v) => ZenxSupplierPortalManager::e($v);
$adminName='admin'; $aid=(int)($_SESSION['admin_id'] ?? 0);
if($aid>0){$r=$db->Execute("SELECT admin_name FROM ".TABLE_ADMIN." WHERE admin_id=$aid LIMIT 1");
  if(!$r->EOF)$adminName=(string)$r->fields['admin_name'];}
$tab=(string)($_GET['tab'] ?? 'dashboard');
if(!in_array($tab,['dashboard','suppliers','proposals','price_sheets','tracking','reports','settings','help'],true))$tab='dashboard';
$settings=ZenxSupplierPortalManager::settings();

if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals((string)($_SESSION['securityToken'] ?? ''),(string)($_POST['securityToken'] ?? ''))){
    $messageStack->add_session('Security token mismatch. Please try again.','error');
    zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab='.$tab));
  }
  $act=(string)($_POST['zsp_action'] ?? '');
  if($act==='preview_supplier' || $act==='preview_mapping'){
    $portalUrl=(defined('HTTP_SERVER')?HTTP_SERVER:'').(defined('DIR_WS_CATALOG')?DIR_WS_CATALOG:'/').'index.php?main_page=zenx_supplier';
    if($act==='preview_supplier'){
      $sup=ZenxSupplierPortalManager::supplier((int)($_POST['supplier_id'] ?? 0));
      if(!$sup){ $messageStack->add_session('Supplier not found.','error'); zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')); }
      $token=ZenxSupplierPortalManager::makePreviewToken(
        ['supplier_id'=>(int)$sup['supplier_id'],'label'=>(string)$sup['company']],$adminName);
    } else {
      $pick=ZenxSupplierPortalManager::resolveSignupChoice((string)($_POST['preview_mapping'] ?? ''));
      if(!$pick || ($pick[0]==='' && (int)$pick[1]<=0)){
        $messageStack->add_session('Pick a vendor or manufacturer to preview.','error');
        zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers'));
      }
      $token=ZenxSupplierPortalManager::makePreviewToken(
        ['supplier_id'=>0,'vendor_name'=>$pick[0],'manufacturers_id'=>(int)$pick[1],'label'=>$pick[2]],$adminName);
    }
    zen_redirect($portalUrl.'&zsp_preview='.urlencode($token));
  }
  if($act==='save_supplier'){
    $id=(int)($_POST['supplier_id'] ?? 0);
    $email=strtolower(trim((string)($_POST['email'] ?? '')));
    $username=strtolower(trim((string)($_POST['username'] ?? '')));
    $company=trim((string)($_POST['company'] ?? ''));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$company===''){
      $messageStack->add_session('Company and a valid email are required.','error');
    } else {
      $dup=$db->Execute("SELECT supplier_id FROM ".ZenxSupplierPortalManager::t('suppliers')
        ." WHERE (email='".zen_db_input($email)."'"
        .($username!==''?" OR username='".zen_db_input($username)."'":'')
        .") AND supplier_id<>$id LIMIT 1");
      if($username!=='' && !preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/',$username)){
        $messageStack->add_session('Username must be 3-32 characters: letters, numbers, dot, dash or underscore.','error');
      } elseif(!$dup->EOF){ $messageStack->add_session('That email or username is already used by another supplier.','error'); }
      else {
        $fields=[
          'company'=>$company,'contact_name'=>trim((string)($_POST['contact_name'] ?? '')),
          'email'=>$email,'username'=>$username!==''?$username:null,
          'phone'=>trim((string)($_POST['phone'] ?? '')),
          'requested_vendor'=>trim((string)($_POST['requested_vendor'] ?? '')),
          'vendor_name'=>trim((string)($_POST['vendor_name'] ?? '')),
          'manufacturers_id'=>(int)($_POST['manufacturers_id'] ?? 0),
          'status'=>in_array((int)($_POST['status'] ?? 0),[0,1,2,3],true)?(int)$_POST['status']:0,
          'can_products'=>!empty($_POST['can_products'])?1:0,'can_orders'=>!empty($_POST['can_orders'])?1:0,
          'can_propose'=>!empty($_POST['can_propose'])?1:0,'can_tracking'=>!empty($_POST['can_tracking'])?1:0,
          'can_reports'=>!empty($_POST['can_reports'])?1:0,'notify_orders'=>!empty($_POST['notify_orders'])?1:0,
          'can_price_sheets'=>!empty($_POST['can_price_sheets'])?1:0,
          'notes'=>trim((string)($_POST['notes'] ?? ''))];
        $pass=(string)($_POST['password'] ?? '');
        if($id===0 && strlen($pass)<10){
          $messageStack->add_session('Set a starting password of at least 10 characters for a new supplier.','error');
          zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers'));
        }
        if($pass!=='' && strlen($pass)<10){
          $messageStack->add_session('Password must be at least 10 characters.','error');
          zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers'));
        }
        $sets=[];
        foreach($fields as $k=>$v) $sets[]=$v===null?"$k=NULL":"$k='".zen_db_input((string)$v)."'";
        if($pass!=='') $sets[]="password_hash='".zen_db_input(password_hash($pass,PASSWORD_DEFAULT))."'";
        if($id>0){
          $db->Execute("UPDATE ".ZenxSupplierPortalManager::t('suppliers')." SET ".implode(',',$sets)
            .",self_mapped=0,last_modified=NOW() WHERE supplier_id=$id");
          ZenxSupplierPortalManager::audit($adminName,'supplier_updated',$id,0,0,$company);
          $messageStack->add_session('Supplier saved.','success');
        } else {
          $db->Execute("INSERT INTO ".ZenxSupplierPortalManager::t('suppliers')." SET ".implode(',',$sets)
            .",date_added=NOW(),last_modified=NOW()");
          $id=(int)$db->insert_ID();
          ZenxSupplierPortalManager::audit($adminName,'supplier_created',$id,0,0,$company);
          $messageStack->add_session('Supplier created — '.ZenxSupplierPortalManager::statusLabel((int)$fields['status']).'.','success');
        }
      }
    }
    $tab='suppliers';
  } elseif($act==='review_signup'){
    [$ok,$m]=ZenxSupplierPortalManager::reviewSignup((int)($_POST['supplier_id'] ?? 0),
      !empty($_POST['approve']),$adminName,trim((string)($_POST['vendor_name'] ?? '')),
      (int)($_POST['manufacturers_id'] ?? 0));
    $messageStack->add_session($m,$ok?'success':'error'); $tab='suppliers';
  } elseif($act==='review_self_map'){
    $id=(int)($_POST['supplier_id'] ?? 0); $sup=ZenxSupplierPortalManager::supplier($id);
    if($sup){
      $db->Execute("UPDATE ".ZenxSupplierPortalManager::t('suppliers')." SET self_mapped=0,last_modified=NOW() WHERE supplier_id=$id");
      ZenxSupplierPortalManager::audit($adminName,'signup_self_map_verified',$id,0,0,(string)$sup['company'].' self-pick verified, access kept');
      $messageStack->add_session('Verified — '.(string)$sup['company'].' keeps their picked access.','success');
    }
    $tab='suppliers';
  } elseif($act==='delete_supplier'){
    $id=(int)($_POST['supplier_id'] ?? 0);
    if($id>0){
      $sup=ZenxSupplierPortalManager::supplier($id);
      $db->Execute("DELETE FROM ".ZenxSupplierPortalManager::t('suppliers')." WHERE supplier_id=$id");
      ZenxSupplierPortalManager::audit($adminName,'supplier_deleted',$id,0,0,(string)($sup['company'] ?? ''));
      $messageStack->add_session('Supplier login deleted. Their proposals/tracking history is kept in the audit log.','success');
    }
    $tab='suppliers';
  } elseif($act==='review_proposal'){
    [$ok,$m]=ZenxSupplierPortalManager::reviewProposal((int)($_POST['proposal_id'] ?? 0),
      !empty($_POST['approve']),$adminName,trim((string)($_POST['review_note'] ?? '')));
    $messageStack->add_session($m,$ok?'success':'error'); $tab='proposals';
  } elseif($act==='review_price_sheet'){
    [$ok,$m]=ZenxSupplierPortalManager::reviewPriceSheet((int)($_POST['sheet_id'] ?? 0),
      (string)($_POST['status'] ?? 'reviewed'),$adminName,trim((string)($_POST['review_note'] ?? '')));
    $messageStack->add_session($m,$ok?'success':'error'); $tab='price_sheets';
  } elseif($act==='delete_price_sheet'){
    [$ok,$m]=ZenxSupplierPortalManager::deletePriceSheet((int)($_POST['sheet_id'] ?? 0),$adminName);
    $messageStack->add_session($m,$ok?'success':'error'); $tab='price_sheets';
  } elseif($act==='admin_upload_price_sheets'){
    $files=$_FILES['price_sheets'] ?? null; $done=0; $failed=[];
    if($files && isset($files['name']) && is_array($files['name'])){
      foreach($files['name'] as $i=>$name){
        if((string)$name==='' || (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) continue;
        $one=['name'=>$name,'type'=>$files['type'][$i] ?? '','tmp_name'=>$files['tmp_name'][$i] ?? '',
          'error'=>$files['error'][$i] ?? UPLOAD_ERR_NO_FILE,'size'=>$files['size'][$i] ?? 0];
        [$ok,$m]=ZenxSupplierPortalManager::storeAdminPriceSheet((int)($_POST['supplier_id'] ?? 0),$one,
          trim((string)($_POST['title'] ?? '')),trim((string)($_POST['note'] ?? '')),
          trim((string)($_POST['effective_date'] ?? '')),!empty($_POST['is_current']),
          trim((string)($_POST['archive_folder'] ?? '')),$adminName);
        if($ok)$done++; else $failed[]=$name.': '.$m;
      }
    }
    if($done)$messageStack->add_session($done.' price list(s) archived on file.','success');
    if($failed)$messageStack->add_session('Not archived: '.implode('; ',$failed),'error');
    if(!$done && !$failed)$messageStack->add_session('Choose at least one price list file.','error');
    $tab='price_sheets';
  } elseif($act==='price_sheet_visibility'){
    [$ok,$m]=ZenxSupplierPortalManager::setPriceSheetVisibility((int)($_POST['sheet_id'] ?? 0),
      !empty($_POST['supplier_visible']),!empty($_POST['is_current']),$adminName);
    $messageStack->add_session($m,$ok?'success':'error'); $tab='price_sheets';
  } elseif($act==='assign_price_sheet'){
    [$ok,$m]=ZenxSupplierPortalManager::assignPriceSheetSupplier((int)($_POST['sheet_id'] ?? 0),
      (int)($_POST['supplier_id'] ?? 0),$adminName);
    $messageStack->add_session($m,$ok?'success':'error'); $tab='price_sheets';
  } elseif($act==='save_settings'){
    $vals=[];
    foreach(array_keys(ZenxSupplierPortalManager::defaults()) as $k) $vals[$k]=(string)($_POST[$k] ?? '');
    foreach(['portal_enabled','proposals_require_approval','notify_admin_proposal','notify_supplier_order',
      'show_customer_address','show_retail_price','allow_price_proposals','allow_stock_proposals',
      'allow_cost_proposals','allow_price_sheet_uploads','notify_admin_price_sheet',
      'allow_signup','notify_admin_signup','allow_signup_self_map'] as $cb) $vals[$cb]=!empty($_POST[$cb])?'1':'0';
    $vals['price_sheet_max_mb']=(string)max(1,min(100,(int)($_POST['price_sheet_max_mb'] ?? 20)));
    ZenxSupplierPortalManager::saveSettings($vals);
    ZenxSupplierPortalManager::audit($adminName,'settings_saved');
    $messageStack->add_session('Settings saved.','success'); $tab='settings';
  }
  zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab='.$tab));
}

function zsp_count($sql){global $db;$r=$db->Execute($sql);return $r->EOF?0:(int)$r->fields['c'];}
$suppliersTotal=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('suppliers'));
$suppliersOn=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('suppliers')." WHERE status=1");
$pending=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('proposals')." WHERE status='pending'");
$trackingCount=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('shipments'));
$sheetsPending=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('price_sheets')." WHERE status='pending'");
$needMapping=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('suppliers')
  ." WHERE status=1 AND (vendor_name='' OR vendor_name IS NULL) AND manufacturers_id=0");
$selfPicked=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('suppliers')
  ." WHERE status=1 AND self_mapped=1");
if(isset($_GET['download_sheet'])){
  if(!hash_equals((string)($_SESSION['securityToken'] ?? ''),(string)($_GET['securityToken'] ?? ''))){
    $messageStack->add_session('Security token mismatch. Please try again.','error');
    zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets'));
  }
  $row=ZenxSupplierPortalManager::priceSheet((int)$_GET['download_sheet']);
  if($row){
    ZenxSupplierPortalManager::audit($adminName,'price_sheet_downloaded',(int)$row['supplier_id'],0,0,(string)$row['original_name']);
    ZenxSupplierPortalManager::sendPriceSheetDownload($row);
  }
  $messageStack->add_session('Price sheet not found.','error');
  zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets'));
}
$portalUrl=(defined('HTTP_SERVER')?HTTP_SERVER:'').(defined('DIR_WS_CATALOG')?DIR_WS_CATALOG:'/').'index.php?main_page=zenx_supplier';
?>
<!doctype html>
<html <?= defined('HTML_PARAMS') ? HTML_PARAMS : '' ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
/* zenX Supplier Portal v1.5.1 admin: proper admin_html_head integration
   (v1.0.0 omitted it, so no admin/zenX CSS loaded and the header rendered
   unstyled white) + explicit light/dark colours, Quote/Fraud Guard style. */
.zsp-admin{--zsp-card:#fff;--zsp-text:#1c2733;--zsp-muted:#5b6b7d;--zsp-border:#dbe3ec;
 --zsp-soft:#f4f6f9;--zsp-input:#fff;--zsp-accent:#0369a1;--zsp-accent-text:#0369a1;
 --zsp-link:#175cd3;--zsp-danger:#b42318;
 max-width:1200px;padding:18px 22px 60px;color:var(--zsp-text);position:relative;z-index:1}
body.zenx-admin-skin.zenx-dark .zsp-admin,body.zenx-dark .zsp-admin,
[data-bs-theme="dark"] .zsp-admin,body.dark .zsp-admin,html[data-theme="dark"] .zsp-admin{
 --zsp-card:#1e242e;--zsp-text:#e8edf3;--zsp-muted:#9aa7b5;--zsp-border:#39424f;
 --zsp-soft:#161b22;--zsp-input:#161b22;--zsp-accent-text:#7dd3fc;--zsp-link:#8fc1f0;
 --zsp-danger:#f0a49c}
.zsp-admin *{box-sizing:border-box}
.zsp-admin h1{font-weight:700;margin:0 0 4px;color:var(--zsp-text)}
.zsp-admin h2,.zsp-admin h3,.zsp-admin label,.zsp-admin th,.zsp-admin td{color:var(--zsp-text)}
.zsp-admin p{color:var(--zsp-text)}
.zsp-admin a{color:var(--zsp-link)}
.zsp-admin .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:14px 0}
.zsp-admin .stat,.zsp-admin .card{background:var(--zsp-card);border:1px solid var(--zsp-border);
 border-radius:12px;padding:16px 18px;margin:12px 0;color:var(--zsp-text);box-shadow:0 1px 4px rgba(0,0,0,.06)}
.zsp-admin .stat{border-top:4px solid var(--zsp-accent);margin:0;color:var(--zsp-muted);font-weight:700}
.zsp-admin .stat b{font-size:30px;display:block;line-height:1.1;color:var(--zsp-text)}
.zsp-admin .card h2{margin-top:0}
.zsp-admin .zsp-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0;position:sticky;top:0;z-index:30;
 padding:10px 0;background:var(--zsp-soft)}
.zsp-admin .zsp-tabs a,.zsp-admin .btn{display:inline-flex;align-items:center;min-height:40px;
 padding:8px 18px;border:2px solid var(--zsp-accent-text);border-radius:999px;
 color:var(--zsp-accent-text);background:var(--zsp-card);font-weight:700;text-decoration:none;cursor:pointer;pointer-events:auto;position:relative;z-index:31}
.zsp-admin .zsp-tabs a:hover,.zsp-admin .btn:hover{text-decoration:none;filter:brightness(.97)}
.zsp-admin .zsp-tabs a.on,.zsp-admin .btn.primary{background:var(--zsp-accent);border-color:var(--zsp-accent);color:#fff}
.zsp-admin .btn.danger{border-color:var(--zsp-danger);color:var(--zsp-danger);background:var(--zsp-card)}
.zsp-admin .zsp-tabs a:focus-visible,.zsp-admin .btn:focus-visible{outline:3px solid var(--zsp-link);outline-offset:2px}
.zsp-admin table{width:100%;border-collapse:collapse;min-width:720px}
.zsp-admin .wrap{overflow-x:auto}
.zsp-admin th,.zsp-admin td{padding:9px;border-bottom:1px solid var(--zsp-border);text-align:left;vertical-align:top}
.zsp-admin th{background:var(--zsp-soft)}
.zsp-admin .row{display:grid;grid-template-columns:minmax(190px,280px) 1fr;gap:14px;padding:10px 0;
 border-bottom:1px solid var(--zsp-border)}
.zsp-admin input,.zsp-admin select,.zsp-admin textarea{max-width:100%;padding:8px;
 border:1px solid var(--zsp-border);border-radius:8px;background:var(--zsp-input);color:var(--zsp-text)}
.zsp-admin .pill{display:inline-block;vertical-align:4px;padding:2px 11px;border-radius:999px;
 background:#e8eef5;color:#1b3a5c;font-size:13px;font-weight:700}
body.zenx-admin-skin.zenx-dark .zsp-admin .pill,body.zenx-dark .zsp-admin .pill,
[data-bs-theme="dark"] .zsp-admin .pill,body.dark .zsp-admin .pill{background:#2c3846;color:#c7d5e4}
.zsp-admin .pill.on{background:#bbf7d0;color:#14532d}
.zsp-admin .pill.off{background:#fecaca;color:#7f1d1d}
.zsp-admin .pill.pending{background:#fde68a;color:#78350f}
@media(max-width:700px){.zsp-admin{padding:12px}.zsp-admin .row{grid-template-columns:1fr}}
@media print{.zsp-admin .zsp-tabs,.zsp-admin .btn{display:none!important}
 .zsp-admin .card,.zsp-admin .stat{background:#fff!important;color:#000!important}}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="zsp-admin">
<h1>zenX Supplier Portal <span class="pill">v1.5.2</span></h1>
<p>Suppliers sign in at <a href="<?= $e($portalUrl) ?>" target="_blank" rel="noopener"><?= $e($portalUrl) ?></a>
and only see products/orders assigned to them. <strong>Suppliers sign up themselves, pick their vendor/manufacturer from a dropdown, and see those products/orders immediately — check the Self-picked sign-ups to verify queue on the Suppliers tab and disable/remap anyone who picked wrong.</strong></p>
<nav class="zsp-tabs">
<?php foreach(['dashboard'=>'Dashboard','suppliers'=>'Suppliers'.($selfPicked?" ($selfPicked to verify)":($needMapping?" ($needMapping to map)":'')),'proposals'=>'Proposals'.($pending?" ($pending)":''),
 'price_sheets'=>'Price Sheets'.($sheetsPending?" ($sheetsPending)":''),
 'tracking'=>'Tracking','reports'=>'Reports','settings'=>'Settings','help'=>'Help'] as $k=>$label): ?>
<a class="<?= $tab===$k?'on':'' ?>" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab='.$k)) ?>"><?= $e($label) ?></a>
<?php endforeach; ?></nav>

<?php if($tab==='dashboard'): ?>
<div class="stats">
 <div class="stat"><b><?= $suppliersTotal ?></b>Supplier accounts</div>
 <div class="stat"><b><?= $suppliersOn ?></b>Enabled</div>
 <div class="stat"><b><?= $selfPicked ?></b>Self-picked sign-ups to verify</div>
 <div class="stat"><b><?= $needMapping ?></b>Sign-ups needing mapping</div>
 <div class="stat"><b><?= $pending ?></b>Proposals waiting</div>
 <div class="stat"><b><?= $trackingCount ?></b>Tracking entries</div>
 <div class="stat"><b><?= $sheetsPending ?></b>Price sheets waiting</div>
</div>
<div class="card"><h2>How it works</h2>
<ol><li>Suppliers sign up themselves on the portal (split screen: sign in / sign up), choose their own username/password, and <strong>pick their vendor or manufacturer from a dropdown</strong> — their products/orders show immediately, no waiting for you.</li>
<li><strong>Check every pick:</strong> Suppliers tab &gt; <strong>Self-picked sign-ups to verify</strong>. Anyone could pick another vendor, so you get an email + audit warning on each pick. <strong>Verified — keep access</strong> if it's really them; <strong>Disable</strong> or Edit/remap if not. Sign-ups who picked "Not listed" wait under <strong>New sign-ups needing mapping</strong> for you to map.</li>
<li>You can also still create a supplier yourself on the Suppliers tab.</li>
<li>They see only their products and orders containing their products. Stock/cost/price changes arrive as <strong>proposals</strong> — nothing changes until you approve.</li>
<li>They can add carrier tracking to their orders; it is written to the order history.</li>
<li><strong>See what they see:</strong> Suppliers tab &gt; <strong>Preview as vendor</strong> (per supplier, or pick any vendor/manufacturer) opens their exact portal read-only for 30 minutes — no password needed, nothing can be changed in preview.</li>
<li>They can upload <strong>price sheets</strong> (PDF/Excel/CSV/ODS/TXT) for your review on the Price Sheets tab — download them there; nothing changes automatically.</li></ol></div>

<?php elseif($tab==='suppliers'):
  $editId=(int)($_GET['edit'] ?? 0);
  $edit=$editId?ZenxSupplierPortalManager::supplier($editId):null;
  $vendors=[]; 
  if(ZenxSupplierPortalManager::hasColumn('products','vendor')){
    $vr=$db->Execute("SELECT vendor,COUNT(*) c FROM ".TABLE_PRODUCTS." WHERE vendor IS NOT NULL AND vendor<>'' GROUP BY vendor ORDER BY vendor");
    while(!$vr->EOF){$vendors[]=$vr->fields;$vr->MoveNext();}
  }
  $mfrs=$db->Execute("SELECT manufacturers_id,manufacturers_name FROM ".TABLE_MANUFACTURERS." ORDER BY manufacturers_name");
  $mfrList=[]; while(!$mfrs->EOF){$mfrList[]=$mfrs->fields;$mfrs->MoveNext();}
  $list=$db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')." ORDER BY company,email");
?>
<?php $unmapped=$db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')
  ." WHERE status=1 AND (vendor_name='' OR vendor_name IS NULL) AND manufacturers_id=0 ORDER BY supplier_id DESC"); ?>
<?php $selfQ=$db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')
  ." WHERE status=1 AND self_mapped=1 ORDER BY supplier_id DESC"); ?>
<div class="card"><h2>👁 Preview as vendor — see what they see</h2>
<p>Pick any vendor or manufacturer and open the <strong>exact portal they would see</strong> — their products,
orders, costs and reports — <strong>read-only for 30 minutes</strong>, no supplier password needed.
Proposals, tracking, uploads, downloads and password changes are blocked in preview, and every preview
is written to the audit log. You can also preview a specific supplier account with the
<strong>Preview as vendor</strong> button in the Suppliers list below.</p>
<?php $pvChoices=ZenxSupplierPortalManager::signupChoices(); ?>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>" target="_blank">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="preview_mapping">
<select name="preview_mapping" required style="min-width:340px;max-width:100%">
<option value="">— pick a vendor or manufacturer —</option>
<?php if($pvChoices['vendors']): ?><optgroup label="Vendors">
<?php foreach($pvChoices['vendors'] as $v): ?><option value="<?= $e('vendor:'.rawurlencode((string)$v['vendor'])) ?>"><?= $e($v['vendor'].' ('.(int)$v['c'].' products)') ?></option><?php endforeach; ?>
</optgroup><?php endif; ?>
<?php if($pvChoices['manufacturers']): ?><optgroup label="Manufacturers">
<?php foreach($pvChoices['manufacturers'] as $mf): ?><option value="<?= $e('mfr:'.(int)$mf['manufacturers_id']) ?>"><?= $e($mf['manufacturers_name'].' ('.(int)$mf['c'].' products)') ?></option><?php endforeach; ?>
</optgroup><?php endif; ?>
</select>
<button class="btn primary" type="submit">Preview as vendor</button>
</form></div>

<div class="card" style="border:2px solid #b42318"><h2>⚠ Self-picked sign-ups to verify<?= $selfPicked?" ($selfPicked)":'' ?></h2>
<p>These suppliers <strong>picked their own vendor/manufacturer at sign-up and already have access</strong> to those
products/orders. Verify each one really is that company. <strong>Verified — keep access</strong> clears the warning;
<strong>Disable</strong> cuts them off; <strong>Edit</strong> lets you remap them. Every pick is also in the audit log
(action <code>signup_self_mapped</code>) and emailed to you.</p>
<div class="wrap"><table>
<tr><th>Company</th><th>Contact</th><th>Username</th><th>They picked</th><th>Products visible</th><th>Signed up</th><th>Actions</th></tr>
<?php $anyS=false; while(!$selfQ->EOF){$anyS=true;$s=$selfQ->fields; ?>
<tr><td><strong><?= $e($s['company']) ?></strong></td>
<td><?= $e($s['contact_name']) ?><br><?= $e($s['email']) ?><?= !empty($s['phone'])?'<br>'.$e($s['phone']):'' ?></td>
<td><?= $e($s['username'] ?: '—') ?></td>
<td><strong><?= $e($s['requested_vendor'] ?: trim(($s['vendor_name']?'vendor: '.$s['vendor_name']:'').((int)$s['manufacturers_id']?' manufacturer #'.$s['manufacturers_id']:''))) ?></strong></td>
<td><?= ZenxSupplierPortalManager::productCount($s) ?></td>
<td><?= $e($s['date_added']) ?></td>
<td><form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>">
<button class="btn primary" type="submit" name="zsp_action" value="review_self_map">Verified — keep access</button>
<button class="btn danger" type="submit" name="zsp_action" value="review_signup" onclick="return confirm('Disable this sign-up? They will not be able to sign in.')">Disable</button>
</form>
<a class="btn" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers&edit='.(int)$s['supplier_id'])) ?>">Edit / remap</a></td></tr>
<?php $selfQ->MoveNext();} if(!$anyS): ?><tr><td colspan="7">No self-picked sign-ups waiting. New picks appear here (and in your email) as soon as a supplier signs up.</td></tr><?php endif; ?>
</table></div></div>

<div class="card"><h2>New sign-ups needing mapping<?= $needMapping?" ($needMapping)":'' ?></h2>
<p>These suppliers signed up themselves and can sign in, but see <strong>no products and no orders</strong>
until you map them. Pick the vendor/manufacturer that is really theirs, then <strong>Map &amp; grant access</strong>.
The vendor name they typed is only a hint — it grants nothing by itself.</p>
<div class="wrap"><table>
<tr><th>Company</th><th>Contact</th><th>Username</th><th>They say they supply under</th><th>Signed up</th><th>Map to</th><th>Actions</th></tr>
<?php $anyU=false; while(!$unmapped->EOF){$anyU=true;$s=$unmapped->fields; ?>
<tr><td><strong><?= $e($s['company']) ?></strong></td>
<td><?= $e($s['contact_name']) ?><br><?= $e($s['email']) ?><?= !empty($s['phone'])?'<br>'.$e($s['phone']):'' ?></td>
<td><?= $e($s['username'] ?: '—') ?></td>
<td><?= $e($s['requested_vendor'] ?: '—') ?></td>
<td><?= $e($s['date_added']) ?></td>
<td><form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="review_signup">
<input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>">
<input name="vendor_name" list="zsp-vendors" placeholder="Vendor name" style="width:200px">
<select name="manufacturers_id"><option value="0">— manufacturer —</option>
<?php foreach($mfrList as $m): ?><option value="<?= (int)$m['manufacturers_id'] ?>"><?= $e($m['manufacturers_name']) ?></option><?php endforeach; ?>
</select>
<button class="btn primary" type="submit" name="approve" value="1">Map &amp; grant access</button>
<button class="btn danger" type="submit" name="approve" value="0" onclick="return confirm('Disable this sign-up? They will not be able to sign in.')">Disable</button>
</form></td>
<td><a class="btn" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers&edit='.(int)$s['supplier_id'])) ?>">Edit</a></td></tr>
<?php $unmapped->MoveNext();} if(!$anyU): ?><tr><td colspan="7">No unmapped sign-ups. Everyone who signed up is mapped (or disabled).</td></tr><?php endif; ?>
</table></div></div>

<div class="card"><h2><?= $edit?'Edit supplier':'Add supplier' ?></h2>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="save_supplier">
<input type="hidden" name="supplier_id" value="<?= (int)($edit['supplier_id'] ?? 0) ?>">
<?php $f=static fn($k,$d='')=>$e($edit[$k] ?? $d); ?>
<div class="row"><div><strong>Company</strong></div><div><input name="company" required value="<?= $f('company') ?>" style="width:420px"></div></div>
<div class="row"><div><strong>Contact name</strong></div><div><input name="contact_name" value="<?= $f('contact_name') ?>" style="width:420px"></div></div>
<div class="row"><div><strong>Sign-in email</strong></div><div><input type="email" name="email" required value="<?= $f('email') ?>" style="width:420px"></div></div>
<div class="row"><div><strong>Username</strong><br><small>They can sign in with username or email. Self-signups choose their own.</small></div>
<div><input name="username" value="<?= $f('username') ?>" style="width:320px"></div></div>
<div class="row"><div><strong>Phone</strong></div><div><input name="phone" value="<?= $f('phone') ?>" style="width:320px"></div></div>
<div class="row"><div><strong>Vendor they say they supply under</strong><br><small>What they picked/typed at sign-up. Real access is the mapping below — changing it here clears the self-picked warning.</small></div>
<div><input name="requested_vendor" value="<?= $f('requested_vendor') ?>" style="width:320px"></div></div>
<div class="row"><div><strong>Account status</strong></div><div>
<select name="status">
<?php foreach([1=>'Enabled (can sign in)',0=>'Disabled',2=>'Pending approval (legacy)',3=>'Rejected'] as $sv=>$sl): ?>
<option value="<?= $sv ?>" <?= (int)($edit['status'] ?? 0)===$sv?'selected':'' ?>><?= $sl ?></option><?php endforeach; ?>
</select></div></div>
<div class="row"><div><strong><?= $edit?'New password (blank = keep)':'Starting password' ?></strong><br><small>At least 10 characters. Give it to the supplier yourself; they can change it in the portal.</small></div>
<div><input type="password" name="password" autocomplete="new-password" style="width:320px"></div></div>
<div class="row"><div><strong>Vendor name</strong><br><small>Matches products.vendor exactly. Pick from the list or type it.</small></div>
<div><input name="vendor_name" list="zsp-vendors" value="<?= $f('vendor_name') ?>" style="width:320px">
<datalist id="zsp-vendors"><?php foreach($vendors as $v): ?><option value="<?= $e($v['vendor']) ?>"><?= $e($v['vendor'].' ('.$v['c'].' products)') ?></option><?php endforeach; ?></datalist></div></div>
<div class="row"><div><strong>Manufacturer</strong><br><small>Optional. Products match vendor OR manufacturer.</small></div>
<div><select name="manufacturers_id"><option value="0">— none —</option>
<?php foreach($mfrList as $m): ?><option value="<?= (int)$m['manufacturers_id'] ?>" <?= (int)($edit['manufacturers_id']??0)===(int)$m['manufacturers_id']?'selected':'' ?>><?= $e($m['manufacturers_name']) ?></option><?php endforeach; ?>
</select></div></div>
<div class="row"><div><strong>Permissions</strong></div><div>
<?php foreach(['can_products'=>'See my products','can_orders'=>'See my orders',
 'can_propose'=>'Propose stock/cost/price changes','can_tracking'=>'Add tracking','can_reports'=>'See reports',
 'can_price_sheets'=>'Upload price sheets',
 'notify_orders'=>'Email me new orders with my products'] as $k=>$label):
 $checked=$edit ? !empty($edit[$k]) : true; ?>
<label style="display:block;margin:6px 0"><input type="checkbox" name="<?= $k ?>" value="1" <?= $checked?'checked':'' ?>> <?= $e($label) ?></label>
<?php endforeach; ?></div></div>
<div class="row"><div><strong>Notes (internal)</strong></div><div><textarea name="notes" rows="3" style="width:520px"><?= $f('notes') ?></textarea></div></div>
<p><button class="btn primary" type="submit"><?= $edit?'Save supplier':'Create supplier' ?></button>
<?php if($edit): ?><a class="btn" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">Cancel edit</a><?php endif; ?></p>
</form></div>

<div class="card"><h2>Suppliers</h2><div class="wrap"><table>
<tr><th>Company</th><th>Email / username</th><th>Mapped to</th><th>Products</th><th>Status</th><th>Last sign-in</th><th>Actions</th></tr>
<?php $any=false; while(!$list->EOF){$any=true;$s=$list->fields; ?>
<tr><td><strong><?= $e($s['company']) ?></strong><br><?= $e($s['contact_name']) ?></td>
<td><?= $e($s['email']) ?><?= !empty($s['username'])?'<br>'.$e($s['username']):'' ?></td>
<td><?= $e(trim(($s['vendor_name']?'vendor: '.$s['vendor_name']:'').((int)$s['manufacturers_id']?' manufacturer #'.$s['manufacturers_id']:'')) ?: '— not mapped —') ?></td>
<td><?= ZenxSupplierPortalManager::productCount($s) ?></td>
<td><span class="pill <?= (int)$s['status']===1?'on':((int)$s['status']===2?'pending':'off') ?>"><?= $e(ZenxSupplierPortalManager::statusLabel((int)$s['status'])) ?></span></td>
<td><?= $e($s['last_login'] ?: 'never') ?></td>
<td><form method="post" style="display:inline" target="_blank" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="preview_supplier">
<input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>">
<button class="btn primary" type="submit">👁 Preview as vendor</button></form>
<a class="btn" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers&edit='.(int)$s['supplier_id'])) ?>">Edit</a>
<form method="post" style="display:inline" onsubmit="return confirm('Delete this supplier login?')">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="delete_supplier">
<input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>">
<button class="btn danger" type="submit">Delete</button></form></td></tr>
<?php $list->MoveNext();} if(!$any): ?><tr><td colspan="7">No supplier accounts yet. Suppliers can sign up themselves on the portal, or create one above.</td></tr><?php endif; ?>
</table></div></div>

<?php elseif($tab==='proposals'):
  $r=$db->Execute("SELECT pr.*,s.company,s.email,pd.products_name,p.products_model FROM "
    .ZenxSupplierPortalManager::t('proposals')." pr LEFT JOIN ".ZenxSupplierPortalManager::t('suppliers')
    ." s ON s.supplier_id=pr.supplier_id LEFT JOIN ".TABLE_PRODUCTS." p ON p.products_id=pr.products_id "
    ."LEFT JOIN ".TABLE_PRODUCTS_DESCRIPTION." pd ON pd.products_id=pr.products_id AND pd.language_id=1 "
    ."ORDER BY (pr.status='pending') DESC, pr.proposal_id DESC LIMIT 200"); ?>
<div class="card"><h2>Stock / cost / price proposals</h2>
<p>Approving applies the new value to the product immediately. Rejecting changes nothing.</p>
<div class="wrap"><table><tr><th>Date</th><th>Supplier</th><th>Product</th><th>Field</th><th>Old → New</th><th>Note</th><th>Status</th><th>Review</th></tr>
<?php $any=false; while(!$r->EOF){$any=true;$pr=$r->fields; ?>
<tr><td><?= $e($pr['date_added']) ?></td><td><?= $e($pr['company'] ?: $pr['email']) ?></td>
<td><?= $e($pr['products_model'].' '.$pr['products_name']) ?></td>
<td><?= $e(ZenxSupplierPortalManager::fieldLabel($pr['field_name'])) ?></td>
<td><strong><?= $e($pr['old_value'].' → '.$pr['new_value']) ?></strong></td>
<td><?= $e($pr['note']) ?></td>
<td><span class="pill <?= $pr['status']==='pending'?'pending':($pr['status']==='approved'?'on':'off') ?>"><?= $e(ucfirst($pr['status'])) ?></span>
<?php if($pr['reviewed_by']): ?><br><small><?= $e($pr['reviewed_by']) ?></small><?php endif; ?></td>
<td><?php if($pr['status']==='pending'): ?>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=proposals')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="review_proposal">
<input type="hidden" name="proposal_id" value="<?= (int)$pr['proposal_id'] ?>">
<input type="text" name="review_note" placeholder="Note to supplier">
<button class="btn primary" type="submit" name="approve" value="1" onclick="return confirm('Approve and apply this change to the product?')">Approve &amp; apply</button>
<button class="btn danger" type="submit" name="approve" value="0">Reject</button>
</form><?php else: ?><?= $e($pr['review_note']) ?><?php endif; ?></td></tr>
<?php $r->MoveNext();} if(!$any): ?><tr><td colspan="8">No proposals yet.</td></tr><?php endif; ?>
</table></div></div>


<?php elseif($tab==='price_sheets'):
  // Param is 'search', not 'q': Zen Cart strict-sanitizes unknown params and
  // strips symbols (A&M became AM); 'search' is WORDS_AND_SYMBOLS, keeps &.
  $sheetSearch=trim((string)($_GET['search'] ?? $_GET['q'] ?? ''));
  $sheetSupplier=(int)($_GET['supplier_id'] ?? 0);
  $sheetPage=max(1,(int)($_GET['page'] ?? 1)); $sheetPer=100;
  $sheets=ZenxSupplierPortalManager::priceSheets($sheetSupplier,$sheetPer,($sheetPage-1)*$sheetPer,$sheetSearch);
  $sheetMatches=ZenxSupplierPortalManager::priceSheetsCount($sheetSupplier,$sheetSearch);
  $sheetTotal=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('price_sheets'));
  $sheetCurrent=zsp_count("SELECT COUNT(*) c FROM ".ZenxSupplierPortalManager::t('price_sheets')." WHERE is_current=1 AND supplier_visible=1");
  $sheetSuppliers=[]; $sr=$db->Execute("SELECT supplier_id,company,email,status FROM ".ZenxSupplierPortalManager::t('suppliers')." ORDER BY company,email");
  while(!$sr->EOF){$sheetSuppliers[]=$sr->fields;$sr->MoveNext();}
?>
<div class="card"><h2>Price lists on file</h2>
<p><strong><?= (int)$sheetTotal ?> files kept on file</strong> in the Supplier Portal archive;
<strong><?= (int)$sheetCurrent ?> marked Current</strong> and visible to their supplier.
Historical lists stay admin-only unless you tick Supplier can see. Nothing is imported or repriced automatically.
Files are stored under random non-executable names in a deny-all folder; downloads only work here or in that supplier's portal.</p>
<?php /* GET forms discard the action URL query string, so cmd+tab MUST be hidden
   fields or the search lands on admin home (v1.5.0 bug: no cmd field). */ ?>
<form method="get" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">
<input type="hidden" name="cmd" value="<?= $e(FILENAME_ZENX_SUPPLIER_PORTAL) ?>">
<input type="hidden" name="tab" value="price_sheets">
<input type="search" name="search" value="<?= $e($sheetSearch) ?>" placeholder="Search supplier, file or folder" style="min-width:300px">
<select name="supplier_id"><option value="0">All suppliers / archive folders</option>
<?php foreach($sheetSuppliers as $sup): ?><option value="<?= (int)$sup['supplier_id'] ?>" <?= $sheetSupplier===(int)$sup['supplier_id']?'selected':'' ?>><?= $e($sup['company']) ?></option><?php endforeach; ?>
</select><button class="btn primary" type="submit">Search</button>
<?php if($sheetSearch!==''||$sheetSupplier>0): ?><a class="btn" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">Clear</a><?php endif; ?>
</form>
<p><small><?php if($sheetSearch!==''||$sheetSupplier>0): ?><?= (int)$sheetMatches ?> matching price list(s)<?php if($sheetSearch!==''): ?> for &ldquo;<?= $e($sheetSearch) ?>&rdquo;<?php endif; ?> &mdash; <?php endif; ?>Showing <?= count($sheets) ?> on page <?= (int)$sheetPage ?> of <?= max(1,(int)ceil($sheetMatches/$sheetPer)) ?>.
<?php if($sheetPage>1): ?><a href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets&page='.($sheetPage-1).'&search='.urlencode($sheetSearch).'&supplier_id='.$sheetSupplier)) ?>">Previous</a><?php endif; ?>
<?php if($sheetPage*$sheetPer<$sheetMatches): ?> <a href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets&page='.($sheetPage+1).'&search='.urlencode($sheetSearch).'&supplier_id='.$sheetSupplier)) ?>">Next</a><?php endif; ?>
</small></p>
<div class="wrap"><table><tr><th>On file</th><th>Supplier / archive folder</th><th>Title / file</th><th>Effective</th><th>Size</th><th>Note</th><th>Supplier sees</th><th>Review / assign</th></tr>
<?php $any=false; foreach($sheets as $sh){$any=true; ?>
<tr><td><?= $e($sh['date_added']) ?><br><small><?= $e($sh['source'] ?: 'supplier') ?></small></td>
<td><strong><?= $e($sh['company'] ?: ($sh['archive_folder'] ?: 'Unassigned')) ?></strong>
<?php if($sh['archive_folder'] && $sh['company']): ?><br><small><?= $e($sh['archive_folder']) ?></small><?php endif; ?>
<?php if($sh['email']): ?><br><?= $e($sh['email']) ?><?php endif; ?></td>
<td><strong><?= $e($sh['title']) ?></strong><br><?= $e($sh['original_name']) ?><br>
<a class="btn primary" href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets&download_sheet='.(int)$sh['sheet_id'].'&securityToken='.urlencode((string)($_SESSION['securityToken'] ?? '')))) ?>">Download</a></td>
<td><?= $e($sh['effective_date'] ?: '—') ?></td>
<td><?= $e(number_format((int)$sh['file_size']/1024,1)) ?> KB<br><small><?= $e(strtoupper((string)$sh['extension'])) ?></small></td>
<td><?= $e($sh['note']) ?><?php if($sh['review_note']): ?><br><small>Review: <?= $e($sh['review_note']) ?></small><?php endif; ?></td>
<td><?php if(!empty($sh['is_current'])): ?><span class="pill on">Current</span>
<?php elseif(!empty($sh['supplier_visible'])): ?><span class="pill on">Visible</span>
<?php else: ?><span class="pill off">Admin only</span><?php endif; ?>
<br><small><?= $e(ucfirst($sh['status'])) ?></small>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="price_sheet_visibility">
<input type="hidden" name="sheet_id" value="<?= (int)$sh['sheet_id'] ?>">
<label style="display:block"><input type="checkbox" name="supplier_visible" value="1" <?= !empty($sh['supplier_visible'])?'checked':'' ?>> Supplier can see</label>
<label style="display:block"><input type="checkbox" name="is_current" value="1" <?= !empty($sh['is_current'])?'checked':'' ?>> Current price list</label>
<button class="btn" type="submit">Save visibility</button></form></td>
<td><form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="review_price_sheet">
<input type="hidden" name="sheet_id" value="<?= (int)$sh['sheet_id'] ?>">
<select name="status">
<?php foreach(['pending'=>'Pending','reviewed'=>'Reviewed','rejected'=>'Rejected','archived'=>'Archived'] as $k=>$label): ?>
<option value="<?= $k ?>" <?= $sh['status']===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
</select>
<input type="text" name="review_note" placeholder="Note to supplier" value="<?= $e($sh['review_note']) ?>">
<button class="btn primary" type="submit">Save review</button></form>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="assign_price_sheet">
<input type="hidden" name="sheet_id" value="<?= (int)$sh['sheet_id'] ?>">
<select name="supplier_id"><option value="0">Unassigned archive</option>
<?php foreach($sheetSuppliers as $sup): ?><option value="<?= (int)$sup['supplier_id'] ?>" <?= (int)$sh['supplier_id']===(int)$sup['supplier_id']?'selected':'' ?>><?= $e($sup['company']) ?></option><?php endforeach; ?>
</select><button class="btn" type="submit">Assign supplier</button></form>
<form method="post" style="display:inline" onsubmit="return confirm('Delete this price sheet file?')">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="delete_price_sheet">
<input type="hidden" name="sheet_id" value="<?= (int)$sh['sheet_id'] ?>">
<button class="btn danger" type="submit">Delete</button></form></td></tr>
<?php } if(!$any): ?><tr><td colspan="8"><?php if($sheetSearch!==''||$sheetSupplier>0): ?>No price lists match<?php if($sheetSearch!==''): ?> &ldquo;<?= $e($sheetSearch) ?>&rdquo;<?php endif; ?>. <a href="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">Clear the search</a> to see all <?= (int)$sheetTotal ?> on file.<?php else: ?>No price lists on file yet. Upload lists below, or suppliers can upload from their portal.<?php endif; ?></td></tr><?php endif; ?>
</table></div></div>

<div class="card"><h2>Add price lists to the archive</h2>
<p>Upload one or more lists and keep them on file here. Tick <strong>Current</strong> only for the list(s) that supplier should see in their portal; leave it unticked for historical/admin-only copies.</p>
<form method="post" enctype="multipart/form-data" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=price_sheets')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="admin_upload_price_sheets">
<div class="row"><div><strong>Supplier</strong></div><div><select name="supplier_id">
<option value="0">Unassigned archive folder</option>
<?php foreach($sheetSuppliers as $sup): ?><option value="<?= (int)$sup['supplier_id'] ?>"><?= $e($sup['company']) ?></option><?php endforeach; ?>
</select></div></div>
<div class="row"><div><strong>Archive folder / brand</strong><br><small>Used when there is no supplier account yet, or to label the brand.</small></div>
<div><input name="archive_folder" style="width:360px" placeholder="e.g. Diamond Surfaces"></div></div>
<div class="row"><div><strong>Title</strong><br><small>Blank uses each filename.</small></div><div><input name="title" style="width:420px"></div></div>
<div class="row"><div><strong>Effective date</strong></div><div><input type="date" name="effective_date"></div></div>
<div class="row"><div><strong>Files</strong><br><small>PDF, Excel, CSV/TSV, ODS, TXT/Markdown/JSON, JPG/PNG, ZIP, DOCX or EML.</small></div>
<div><input type="file" name="price_sheets[]" multiple required accept=".pdf,.xlsx,.xls,.xlsm,.csv,.tsv,.ods,.txt,.md,.json,.jpg,.jpeg,.png,.zip,.docx,.eml"></div></div>
<div class="row"><div><strong>Note</strong></div><div><textarea name="note" rows="3" style="width:520px"></textarea></div></div>
<div class="row"><div><strong>Current</strong></div><div><label><input type="checkbox" name="is_current" value="1"> Current price list — supplier can see/download it</label></div></div>
<p><button class="btn primary" type="submit">Archive price list(s)</button></p>
</form></div>

<?php elseif($tab==='tracking'):
  $r=$db->Execute("SELECT sh.*,s.company FROM ".ZenxSupplierPortalManager::t('shipments')
    ." sh LEFT JOIN ".ZenxSupplierPortalManager::t('suppliers')." s ON s.supplier_id=sh.supplier_id "
    ."ORDER BY sh.shipment_id DESC LIMIT 200"); ?>
<div class="card"><h2>Supplier tracking entries</h2><div class="wrap"><table>
<tr><th>Date</th><th>Supplier</th><th>Order</th><th>Carrier</th><th>Tracking</th><th>Note</th></tr>
<?php $any=false; while(!$r->EOF){$any=true;$s=$r->fields; ?>
<tr><td><?= $e($s['date_added']) ?></td><td><?= $e($s['company']) ?></td>
<td><a href="<?= (zen_href_link(FILENAME_ORDERS,'oID='.(int)$s['orders_id'].'&action=edit')) ?>">#<?= (int)$s['orders_id'] ?></a></td>
<td><?= $e($s['carrier']) ?></td>
<td><?= $e($s['tracking_number']) ?><?php if($s['tracking_url']): ?> <a href="<?= $e($s['tracking_url']) ?>" target="_blank" rel="noopener">Track</a><?php endif; ?></td>
<td><?= $e($s['note']) ?></td></tr>
<?php $r->MoveNext();} if(!$any): ?><tr><td colspan="6">No tracking entered yet.</td></tr><?php endif; ?>
</table></div></div>

<?php elseif($tab==='reports'):
  $list=$db->Execute("SELECT * FROM ".ZenxSupplierPortalManager::t('suppliers')." ORDER BY company"); ?>
<div class="card"><h2>Supplier sales (last 90 days, their lines only)</h2><div class="wrap"><table>
<tr><th>Supplier</th><th>Products</th><th>Orders</th><th>Units</th><th>Line sales</th></tr>
<?php $any=false; while(!$list->EOF){$any=true;$s=$list->fields;$rep=ZenxSupplierPortalManager::report($s,90); ?>
<tr><td><?= $e($s['company']) ?></td><td><?= ZenxSupplierPortalManager::productCount($s) ?></td>
<td><?= (int)($rep['summary']['orders_count']??0) ?></td><td><?= $e(number_format((float)($rep['summary']['units']??0))) ?></td>
<td>$<?= $e(number_format((float)($rep['summary']['revenue']??0),2)) ?></td></tr>
<?php $list->MoveNext();} if(!$any): ?><tr><td colspan="5">No suppliers yet.</td></tr><?php endif; ?>
</table></div></div>

<?php elseif($tab==='settings'): ?>
<div class="card"><h2>Settings</h2>
<form method="post" action="<?= (zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=settings')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="save_settings">
<?php $checks=[
 'portal_enabled'=>'Supplier portal is on (accounts still need Enabled individually)',
 'proposals_require_approval'=>'Proposals require my approval before anything changes',
 'notify_admin_proposal'=>'Email me when a proposal arrives',
 'notify_supplier_order'=>'Email suppliers when an order contains their products',
 'show_customer_address'=>'Show customer name/address to suppliers (off = city/state/ZIP only)',
 'show_retail_price'=>'Show retail price to suppliers',
 'allow_stock_proposals'=>'Allow stock quantity proposals',
 'allow_cost_proposals'=>'Allow cost proposals',
 'allow_price_proposals'=>'Allow retail price proposals',
 'allow_signup'=>'Allow suppliers to sign up themselves (immediate sign-in)',
 'allow_signup_self_map'=>'Sign-up dropdown: suppliers pick their vendor/manufacturer and get immediate access (WARNING: anyone can pick another vendor — you get an email + audit warning and a verify queue; turn off to make sign-ups wait for you to map them)',
 'notify_admin_signup'=>'Email me when a supplier signs up'];
foreach($checks as $k=>$label): ?>
<div class="row"><div><strong><?= $e($label) ?></strong></div>
<div><label><input type="checkbox" name="<?= $k ?>" value="1" <?= !empty($settings[$k])?'checked':'' ?>> Yes</label></div></div>
<?php endforeach; ?>
<div class="row"><div><strong>Proposal alert email</strong><br><small>Blank = store owner email.</small></div>
<div><input type="email" name="admin_email" value="<?= $e($settings['admin_email']) ?>" style="width:360px"></div></div>
<div class="row"><div><strong>Price sheet max size (MB)</strong></div>
<div><input type="number" name="price_sheet_max_mb" min="1" max="100" value="<?= $e($settings['price_sheet_max_mb']) ?>"></div></div>
<div class="row"><div><strong>Session minutes</strong></div>
<div><input type="number" name="session_minutes" min="5" max="1440" value="<?= $e($settings['session_minutes']) ?>"></div></div>
<div class="row"><div><strong>Max failed sign-ins / 15 min</strong></div>
<div><input type="number" name="login_max_attempts" min="3" max="50" value="<?= $e($settings['login_max_attempts']) ?>"></div></div>
<p><button class="btn primary" type="submit">Save settings</button></p>
</form></div>

<?php else: ?>
<div class="card"><h2>Help</h2>
<p><strong>Portal address:</strong> <?= $e($portalUrl) ?></p>
<p><strong>Preview as vendor:</strong> Suppliers tab &gt; pick a vendor/manufacturer (or the button on a supplier account) to open their exact portal read-only for 30 minutes. No supplier password is needed or shown; proposals/tracking/uploads/downloads/password changes are blocked in preview; the preview is audit-logged (<code>admin_preview_started</code>) and ends with Exit preview or after 30 minutes. Previewing a bare vendor/manufacturer shows all permissions on; previewing an account shows that account's own permissions and mapping, even if the account is disabled.</p>
<p><strong>Mapping:</strong> a supplier sees a product when the product's vendor name matches theirs, or the product's manufacturer is the one you picked. No mapping = they see nothing.</p>
<p><strong>Self-signup:</strong> the portal sign-in page is split screen — sign in on the left, sign up on the right. Suppliers choose their own username/password and <strong>pick their vendor or manufacturer from a dropdown</strong>; that mapping applies immediately so they see their products/orders right away. Picking "Not listed" leaves them unmapped until you map them under Suppliers &gt; New sign-ups needing mapping.</p>
<p><strong>Safety / risk:</strong> because the pick is self-service, <strong>anyone could pick another vendor</strong> and see that vendor's products, costs and order lines until you act. Every pick emails you, writes an audit warning (<code>signup_self_mapped</code>), and lands in Suppliers &gt; Self-picked sign-ups to verify — verify, disable, or remap there. Turn off "Sign-up dropdown" in Settings to go back to sign-ups seeing nothing until you map them, or turn sign-up off entirely for store-created accounts only. Unmapped accounts see nothing. Proposals never change a product until you approve (unless you turn approval off in Settings). Suppliers never see other suppliers' products, customer payment details, or full order totals — only their own lines.</p>
<p><strong>Tracking:</strong> supplier tracking is saved here and written to the order's history comments. It does not change order status.</p>
<p><strong>CSV:</strong> suppliers can download their product list and their order lines from the portal.</p>
<p><strong>Price sheets:</strong> suppliers upload PDF/Excel/CSV/ODS/TXT price sheets from their portal; review and download them on the Price Sheets tab. Files are type-checked, stored under random non-executable names in a deny-all folder, and only downloadable here or by that supplier. Nothing is imported automatically.</p>
<p><strong>Reports:</strong> line sales count only that supplier's lines on non-cancelled orders.</p>
</div>
<?php endif; ?>
</div>
<script>(function(){document.querySelectorAll('.zsp-admin .zsp-tabs a').forEach(function(a){
a.addEventListener('click',function(ev){
  if(ev.metaKey||ev.ctrlKey||ev.shiftKey||ev.altKey||a.target)return;
  ev.preventDefault();window.location.href=a.href;
});});})();</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
