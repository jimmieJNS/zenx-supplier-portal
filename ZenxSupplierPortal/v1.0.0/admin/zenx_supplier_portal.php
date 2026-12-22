<?php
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
if(!in_array($tab,['dashboard','suppliers','proposals','tracking','reports','settings','help'],true))$tab='dashboard';
$settings=ZenxSupplierPortalManager::settings();

if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals((string)($_SESSION['securityToken'] ?? ''),(string)($_POST['securityToken'] ?? ''))){
    $messageStack->add_session('Security token mismatch. Please try again.','error');
    zen_redirect(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab='.$tab));
  }
  $act=(string)($_POST['zsp_action'] ?? '');
  if($act==='save_supplier'){
    $id=(int)($_POST['supplier_id'] ?? 0);
    $email=strtolower(trim((string)($_POST['email'] ?? '')));
    $company=trim((string)($_POST['company'] ?? ''));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$company===''){
      $messageStack->add_session('Company and a valid email are required.','error');
    } else {
      $dup=$db->Execute("SELECT supplier_id FROM ".ZenxSupplierPortalManager::t('suppliers')
        ." WHERE email='".zen_db_input($email)."' AND supplier_id<>$id LIMIT 1");
      if(!$dup->EOF){ $messageStack->add_session('That email is already used by another supplier.','error'); }
      else {
        $fields=[
          'company'=>$company,'contact_name'=>trim((string)($_POST['contact_name'] ?? '')),
          'email'=>$email,'vendor_name'=>trim((string)($_POST['vendor_name'] ?? '')),
          'manufacturers_id'=>(int)($_POST['manufacturers_id'] ?? 0),
          'status'=>!empty($_POST['status'])?1:0,
          'can_products'=>!empty($_POST['can_products'])?1:0,'can_orders'=>!empty($_POST['can_orders'])?1:0,
          'can_propose'=>!empty($_POST['can_propose'])?1:0,'can_tracking'=>!empty($_POST['can_tracking'])?1:0,
          'can_reports'=>!empty($_POST['can_reports'])?1:0,'notify_orders'=>!empty($_POST['notify_orders'])?1:0,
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
        foreach($fields as $k=>$v) $sets[]="$k='".zen_db_input((string)$v)."'";
        if($pass!=='') $sets[]="password_hash='".zen_db_input(password_hash($pass,PASSWORD_DEFAULT))."'";
        if($id>0){
          $db->Execute("UPDATE ".ZenxSupplierPortalManager::t('suppliers')." SET ".implode(',',$sets)
            .",last_modified=NOW() WHERE supplier_id=$id");
          ZenxSupplierPortalManager::audit($adminName,'supplier_updated',$id,0,0,$company);
          $messageStack->add_session('Supplier saved.','success');
        } else {
          $db->Execute("INSERT INTO ".ZenxSupplierPortalManager::t('suppliers')." SET ".implode(',',$sets)
            .",date_added=NOW(),last_modified=NOW()");
          $id=(int)$db->insert_ID();
          ZenxSupplierPortalManager::audit($adminName,'supplier_created',$id,0,0,$company);
          $messageStack->add_session('Supplier created'.($fields['status']?' and enabled.':' — disabled until you enable it.'),'success');
        }
      }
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
  } elseif($act==='save_settings'){
    $vals=[];
    foreach(array_keys(ZenxSupplierPortalManager::defaults()) as $k) $vals[$k]=(string)($_POST[$k] ?? '');
    foreach(['portal_enabled','proposals_require_approval','notify_admin_proposal','notify_supplier_order',
      'show_customer_address','show_retail_price','allow_price_proposals','allow_stock_proposals',
      'allow_cost_proposals'] as $cb) $vals[$cb]=!empty($_POST[$cb])?'1':'0';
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
$portalUrl=(defined('HTTP_SERVER')?HTTP_SERVER:'').(defined('DIR_WS_CATALOG')?DIR_WS_CATALOG:'/').'index.php?main_page=zenx_supplier';
require DIR_WS_INCLUDES . 'header.php';
?>
<style>
.zsp-admin{max-width:1200px}.zsp-admin .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:14px 0}
.zsp-admin .stat,.zsp-admin .card{border:1px solid #cbd5e1;border-radius:12px;padding:16px;margin:12px 0;background:rgba(148,163,184,.07)}
.zsp-admin .stat b{font-size:30px;display:block}.zsp-admin .tabs{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0;position:sticky;top:0;z-index:5;padding:8px 0}
.zsp-admin .tabs a,.zsp-admin .btn{display:inline-flex;align-items:center;min-height:40px;padding:8px 15px;border:2px solid #0369a1;border-radius:999px;color:#0369a1;background:#fff;font-weight:700;text-decoration:none;cursor:pointer}
.zsp-admin .tabs a.on,.zsp-admin .btn.primary{background:#0369a1;color:#fff}.zsp-admin .btn.danger{border-color:#b91c1c;color:#b91c1c}
.zsp-admin table{width:100%;border-collapse:collapse;min-width:720px}.zsp-admin .wrap{overflow-x:auto}
.zsp-admin th,.zsp-admin td{padding:9px;border-bottom:1px solid #cbd5e1;text-align:left;vertical-align:top}
.zsp-admin .row{display:grid;grid-template-columns:minmax(190px,280px) 1fr;gap:14px;padding:10px 0;border-bottom:1px solid #e2e8f0}
.zsp-admin input,.zsp-admin select,.zsp-admin textarea{max-width:100%;padding:8px;border:1px solid #94a3b8;border-radius:8px}
.zsp-admin .pill{display:inline-block;padding:2px 10px;border-radius:999px;background:#e2e8f0;color:#1e293b;font-weight:700}
.zsp-admin .pill.on{background:#bbf7d0;color:#14532d}.zsp-admin .pill.off{background:#fecaca;color:#7f1d1d}
.zsp-admin .pill.pending{background:#fde68a;color:#78350f}
html[data-theme="dark"] .zsp-admin,.dark .zsp-admin{color:#e2e8f0}
@media(max-width:700px){.zsp-admin .row{grid-template-columns:1fr}}
</style>
<div class="zsp-admin">
<h1>zenX Supplier Portal <span class="pill">v1.0.0</span></h1>
<p>Suppliers sign in at <a href="<?= $e($portalUrl) ?>" target="_blank" rel="noopener"><?= $e($portalUrl) ?></a>
and only see products/orders assigned to them. <strong>No supplier account is enabled until you create and enable one here.</strong></p>
<nav class="tabs">
<?php foreach(['dashboard'=>'Dashboard','suppliers'=>'Suppliers','proposals'=>'Proposals'.($pending?" ($pending)":''),
 'tracking'=>'Tracking','reports'=>'Reports','settings'=>'Settings','help'=>'Help'] as $k=>$label): ?>
<a class="<?= $tab===$k?'on':'' ?>" href="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab='.$k)) ?>"><?= $e($label) ?></a>
<?php endforeach; ?></nav>

<?php if($tab==='dashboard'): ?>
<div class="stats">
 <div class="stat"><b><?= $suppliersTotal ?></b>Supplier accounts</div>
 <div class="stat"><b><?= $suppliersOn ?></b>Enabled</div>
 <div class="stat"><b><?= $pending ?></b>Proposals waiting</div>
 <div class="stat"><b><?= $trackingCount ?></b>Tracking entries</div>
</div>
<div class="card"><h2>How it works</h2>
<ol><li>Create a supplier on the Suppliers tab and map them to a <strong>vendor name</strong> (the products.vendor value) and/or a <strong>manufacturer</strong>.</li>
<li>Set their starting password and tick <strong>Enabled</strong> when you are ready for them to sign in.</li>
<li>They see only their products and orders containing their products. Stock/cost/price changes arrive as <strong>proposals</strong> — nothing changes until you approve.</li>
<li>They can add carrier tracking to their orders; it is written to the order history.</li></ol></div>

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
<div class="card"><h2><?= $edit?'Edit supplier':'Add supplier' ?></h2>
<form method="post" action="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="save_supplier">
<input type="hidden" name="supplier_id" value="<?= (int)($edit['supplier_id'] ?? 0) ?>">
<?php $f=static fn($k,$d='')=>$e($edit[$k] ?? $d); ?>
<div class="row"><div><strong>Company</strong></div><div><input name="company" required value="<?= $f('company') ?>" style="width:420px"></div></div>
<div class="row"><div><strong>Contact name</strong></div><div><input name="contact_name" value="<?= $f('contact_name') ?>" style="width:420px"></div></div>
<div class="row"><div><strong>Sign-in email</strong></div><div><input type="email" name="email" required value="<?= $f('email') ?>" style="width:420px"></div></div>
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
<?php foreach(['status'=>'Enabled (can sign in)','can_products'=>'See my products','can_orders'=>'See my orders',
 'can_propose'=>'Propose stock/cost/price changes','can_tracking'=>'Add tracking','can_reports'=>'See reports',
 'notify_orders'=>'Email me new orders with my products'] as $k=>$label):
 $checked=$edit ? !empty($edit[$k]) : ($k!=='status'); ?>
<label style="display:block;margin:6px 0"><input type="checkbox" name="<?= $k ?>" value="1" <?= $checked?'checked':'' ?>> <?= $e($label) ?></label>
<?php endforeach; ?></div></div>
<div class="row"><div><strong>Notes (internal)</strong></div><div><textarea name="notes" rows="3" style="width:520px"><?= $f('notes') ?></textarea></div></div>
<p><button class="btn primary" type="submit"><?= $edit?'Save supplier':'Create supplier' ?></button>
<?php if($edit): ?><a class="btn" href="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers')) ?>">Cancel edit</a><?php endif; ?></p>
</form></div>

<div class="card"><h2>Suppliers</h2><div class="wrap"><table>
<tr><th>Company</th><th>Email</th><th>Mapped to</th><th>Products</th><th>Status</th><th>Last sign-in</th><th>Actions</th></tr>
<?php $any=false; while(!$list->EOF){$any=true;$s=$list->fields; ?>
<tr><td><strong><?= $e($s['company']) ?></strong><br><?= $e($s['contact_name']) ?></td>
<td><?= $e($s['email']) ?></td>
<td><?= $e(trim(($s['vendor_name']?'vendor: '.$s['vendor_name']:'').((int)$s['manufacturers_id']?' manufacturer #'.$s['manufacturers_id']:'')) ?: '— not mapped —') ?></td>
<td><?= ZenxSupplierPortalManager::productCount($s) ?></td>
<td><span class="pill <?= (int)$s['status']?'on':'off' ?>"><?= (int)$s['status']?'Enabled':'Disabled' ?></span></td>
<td><?= $e($s['last_login'] ?: 'never') ?></td>
<td><a class="btn" href="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=suppliers&edit='.(int)$s['supplier_id'])) ?>">Edit</a>
<form method="post" style="display:inline" onsubmit="return confirm('Delete this supplier login?')">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="delete_supplier">
<input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>">
<button class="btn danger" type="submit">Delete</button></form></td></tr>
<?php $list->MoveNext();} if(!$any): ?><tr><td colspan="7">No supplier accounts yet. Create the first one above — it stays disabled until you tick Enabled.</td></tr><?php endif; ?>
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
<form method="post" action="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=proposals')) ?>">
<input type="hidden" name="securityToken" value="<?= $e($_SESSION['securityToken'] ?? '') ?>">
<input type="hidden" name="zsp_action" value="review_proposal">
<input type="hidden" name="proposal_id" value="<?= (int)$pr['proposal_id'] ?>">
<input type="text" name="review_note" placeholder="Note to supplier">
<button class="btn primary" type="submit" name="approve" value="1" onclick="return confirm('Approve and apply this change to the product?')">Approve &amp; apply</button>
<button class="btn danger" type="submit" name="approve" value="0">Reject</button>
</form><?php else: ?><?= $e($pr['review_note']) ?><?php endif; ?></td></tr>
<?php $r->MoveNext();} if(!$any): ?><tr><td colspan="8">No proposals yet.</td></tr><?php endif; ?>
</table></div></div>

<?php elseif($tab==='tracking'):
  $r=$db->Execute("SELECT sh.*,s.company FROM ".ZenxSupplierPortalManager::t('shipments')
    ." sh LEFT JOIN ".ZenxSupplierPortalManager::t('suppliers')." s ON s.supplier_id=sh.supplier_id "
    ."ORDER BY sh.shipment_id DESC LIMIT 200"); ?>
<div class="card"><h2>Supplier tracking entries</h2><div class="wrap"><table>
<tr><th>Date</th><th>Supplier</th><th>Order</th><th>Carrier</th><th>Tracking</th><th>Note</th></tr>
<?php $any=false; while(!$r->EOF){$any=true;$s=$r->fields; ?>
<tr><td><?= $e($s['date_added']) ?></td><td><?= $e($s['company']) ?></td>
<td><a href="<?= $e(zen_href_link(FILENAME_ORDERS,'oID='.(int)$s['orders_id'].'&action=edit')) ?>">#<?= (int)$s['orders_id'] ?></a></td>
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
<form method="post" action="<?= $e(zen_href_link(FILENAME_ZENX_SUPPLIER_PORTAL,'tab=settings')) ?>">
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
 'allow_price_proposals'=>'Allow retail price proposals'];
foreach($checks as $k=>$label): ?>
<div class="row"><div><strong><?= $e($label) ?></strong></div>
<div><label><input type="checkbox" name="<?= $k ?>" value="1" <?= !empty($settings[$k])?'checked':'' ?>> Yes</label></div></div>
<?php endforeach; ?>
<div class="row"><div><strong>Proposal alert email</strong><br><small>Blank = store owner email.</small></div>
<div><input type="email" name="admin_email" value="<?= $e($settings['admin_email']) ?>" style="width:360px"></div></div>
<div class="row"><div><strong>Session minutes</strong></div>
<div><input type="number" name="session_minutes" min="5" max="1440" value="<?= $e($settings['session_minutes']) ?>"></div></div>
<div class="row"><div><strong>Max failed sign-ins / 15 min</strong></div>
<div><input type="number" name="login_max_attempts" min="3" max="50" value="<?= $e($settings['login_max_attempts']) ?>"></div></div>
<p><button class="btn primary" type="submit">Save settings</button></p>
</form></div>

<?php else: ?>
<div class="card"><h2>Help</h2>
<p><strong>Portal address:</strong> <?= $e($portalUrl) ?></p>
<p><strong>Mapping:</strong> a supplier sees a product when the product's vendor name matches theirs, or the product's manufacturer is the one you picked. No mapping = they see nothing.</p>
<p><strong>Safety:</strong> new accounts start disabled. Proposals never change a product until you approve (unless you turn approval off in Settings). Suppliers never see other suppliers' products, customer payment details, or full order totals — only their own lines.</p>
<p><strong>Tracking:</strong> supplier tracking is saved here and written to the order's history comments. It does not change order status.</p>
<p><strong>CSV:</strong> suppliers can download their product list and their order lines from the portal.</p>
<p><strong>Reports:</strong> line sales count only that supplier's lines on non-cancelled orders.</p>
</div>
<?php endif; ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
