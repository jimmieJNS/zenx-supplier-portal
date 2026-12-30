<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Supplier Portal template. */
$e = static fn($v) => ZenxSupplierPortalManager::e($v);
$money = static fn($v) => '$' . number_format((float)$v, 2);
$base = 'index.php?main_page=zenx_supplier';
?>
<style>
.zsp{max-width:1100px;margin:0 auto;padding:16px;color:inherit}
.zsp .card{border:1px solid #cbd5e1;border-radius:12px;padding:16px;margin:14px 0;background:rgba(148,163,184,.08)}
.zsp .zsp-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}
.zsp .zsp-tabs a,.zsp .btn{display:inline-flex;align-items:center;min-height:42px;padding:9px 16px;border:2px solid #0369a1;border-radius:999px;color:#0369a1;background:#fff;font-weight:700;text-decoration:none;cursor:pointer}
.zsp .zsp-tabs a.on,.zsp .btn.primary{background:#0369a1;color:#fff}
.zsp .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
.zsp .stat{border:1px solid #cbd5e1;border-radius:12px;padding:14px}
.zsp .stat b{font-size:28px;display:block}
.zsp table{width:100%;border-collapse:collapse;min-width:680px}
.zsp .wrap{overflow-x:auto}
.zsp th,.zsp td{padding:9px;border-bottom:1px solid #cbd5e1;text-align:left;vertical-align:top}
.zsp input,.zsp select,.zsp textarea{max-width:100%;padding:9px;border:1px solid #94a3b8;border-radius:8px}
.zsp label{display:block;font-weight:700;margin:10px 0 4px}
.zsp .ok{background:#dcfce7;color:#14532d;padding:12px;border-radius:10px}
.zsp .err{background:#fee2e2;color:#7f1d1d;padding:12px;border-radius:10px}
.zsp .split{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}
.zsp .split .card{margin:0}
.zsp .hp{position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden}
@media(max-width:820px){.zsp .split{grid-template-columns:1fr}}
.zsp .previewbar{background:#fef3c7;color:#713f12;border:2px solid #d97706;border-radius:12px;padding:14px 16px;margin:14px 0;font-weight:600}
@media(prefers-color-scheme:dark){.zsp .previewbar{background:#451a03;color:#fde68a;border-color:#d97706}}
.zsp .pill{display:inline-block;padding:2px 10px;border-radius:999px;background:#e2e8f0;color:#1e293b;font-weight:700}
@media(prefers-color-scheme:dark){.zsp .zsp-tabs a,.zsp .btn{background:#0f172a;color:#7dd3fc}.zsp .zsp-tabs a.on,.zsp .btn.primary{background:#0369a1;color:#fff}}
</style>
<div class="zsp">
<h1>Supplier Portal</h1>
<?php if ($zspMsg): ?><p class="ok"><?= $e($zspMsg) ?></p><?php endif; ?>
<?php if ($zspErr): ?><p class="err"><?= $e($zspErr) ?></p><?php endif; ?>
<?php if (!empty($zspPreview) && $zspSupplier): ?>
<div class="previewbar">👁 <strong>Admin preview — this is exactly what <?= $e($zspSupplier['company'] ?: $zspSupplier['email']) ?> sees.</strong>
Read-only: proposals, tracking, uploads, downloads and password changes are blocked in preview.
Preview ends <?= $e(date('g:i A', (int)$zspPreviewExp)) ?>.
<form method="post" action="<?= $e($base) ?>" style="display:inline">
<input type="hidden" name="zsp_action" value="exit_preview">
<input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
<button class="btn primary" type="submit">Exit preview</button></form></div>
<script>(function(){document.querySelectorAll('.zsp form').forEach(function(f){
 var a=f.querySelector('input[name="zsp_action"]');
 if(a && a.value!=='exit_preview' && a.value!=='logout'){
   f.querySelectorAll('button[type="submit"],input[type="submit"]').forEach(function(b){
     b.disabled=true;b.title='Blocked in admin preview (read-only)';b.style.opacity='.55';});
 }});})();</script>
<?php endif; ?>

<?php if (!$zspSupplier): ?>
  <?php $old = static fn($k) => $e($zspSignupOld[$k] ?? ''); ?>
  <div class="split">
  <div class="card">
    <h2>Supplier sign in</h2>
    <?php if (empty($zspSettings['portal_enabled'])): ?><p>The supplier portal is turned off right now.</p><?php endif; ?>
    <form method="post" action="<?= $e($base) ?>">
      <input type="hidden" name="zsp_action" value="login">
      <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
      <label>Username or email</label><input type="text" name="email" required autocomplete="username" style="width:100%">
      <label>Password</label><input type="password" name="password" required autocomplete="current-password" style="width:100%">
      <p><button class="btn primary" type="submit">Sign in</button></p>
      <p>Already have an account? Sign in here. You only see products and orders assigned to your company.</p>
    </form>
  </div>
  <div class="card">
    <h2>New supplier? Sign up</h2>
    <?php if (empty($zspSettings['portal_enabled'])): ?><p>The supplier portal is turned off right now.</p>
    <?php elseif (empty($zspSettings['allow_signup'])): ?><p>Sign-up is turned off right now. Please contact the store for an account.</p>
    <?php else: ?>
    <?php $selfMap=!empty($zspSettings['allow_signup_self_map']);
      $choices=$selfMap?ZenxSupplierPortalManager::signupChoices():['vendors'=>[],'manufacturers'=>[]]; ?>
    <p>Create your own username and password and sign in right away.
    <?php if($selfMap): ?><strong>Pick your vendor or manufacturer below and your
    products and orders show up immediately.</strong> Pick only your own company —
    the store is notified of every pick and checks it.
    <?php else: ?><strong>Your products and orders appear once the store assigns your company</strong> —
    until then your account shows no products, for everyone's security.<?php endif; ?></p>
    <form method="post" action="<?= $e($base) ?>">
      <input type="hidden" name="zsp_action" value="signup">
      <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
      <div class="hp" aria-hidden="true"><label>Website</label><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
      <label>Company</label><input type="text" name="company" required value="<?= $old('company') ?>" autocomplete="organization" style="width:100%">
      <label>Your name</label><input type="text" name="contact_name" required value="<?= $old('contact_name') ?>" autocomplete="name" style="width:100%">
      <label>Email</label><input type="email" name="email" required value="<?= $old('email') ?>" autocomplete="email" style="width:100%">
      <label>Choose a username</label><input type="text" name="username" required value="<?= $old('username') ?>"
        pattern="[A-Za-z0-9][A-Za-z0-9._-]{2,31}" autocomplete="username" style="width:100%"
        title="3-32 characters: letters, numbers, dot, dash or underscore">
      <label>Phone (optional)</label><input type="tel" name="phone" value="<?= $old('phone') ?>" autocomplete="tel" style="width:100%">
      <?php if($selfMap): ?>
      <label>Your vendor / manufacturer — pick yours</label>
      <select name="signup_mapping" required style="width:100%">
        <option value="">— pick your vendor or manufacturer —</option>
        <?php if($choices['vendors']): ?><optgroup label="Vendors">
        <?php foreach($choices['vendors'] as $v): $val='vendor:'.rawurlencode((string)$v['vendor']); ?>
        <option value="<?= $e($val) ?>" <?= ($zspSignupOld['signup_mapping']??'')===$val?'selected':'' ?>><?= $e($v['vendor'].' ('.(int)$v['c'].' products)') ?></option>
        <?php endforeach; ?></optgroup><?php endif; ?>
        <?php if($choices['manufacturers']): ?><optgroup label="Manufacturers">
        <?php foreach($choices['manufacturers'] as $mf): $val='mfr:'.(int)$mf['manufacturers_id']; ?>
        <option value="<?= $e($val) ?>" <?= ($zspSignupOld['signup_mapping']??'')===$val?'selected':'' ?>><?= $e($mf['manufacturers_name'].' ('.(int)$mf['c'].' products)') ?></option>
        <?php endforeach; ?></optgroup><?php endif; ?>
        <option value="none" <?= ($zspSignupOld['signup_mapping']??'')==='none'?'selected':'' ?>>Not listed / not sure — store will assign me</option>
      </select>
      <label>If not listed, vendor name you supply under</label>
      <input type="text" name="requested_vendor" value="<?= $old('requested_vendor') ?>" style="width:100%"
        placeholder="Helps the store assign your products">
      <?php else: ?>
      <label>Vendor name you supply under (if known)</label>
      <input type="text" name="requested_vendor" value="<?= $old('requested_vendor') ?>" style="width:100%"
        placeholder="Helps the store assign your products">
      <?php endif; ?>
      <label>Choose a password (10+ characters)</label>
      <input type="password" name="password" required minlength="10" autocomplete="new-password" style="width:100%">
      <label>Confirm password</label>
      <input type="password" name="password_confirm" required minlength="10" autocomplete="new-password" style="width:100%">
      <p><button class="btn primary" type="submit">Sign up</button></p>
    </form>
    <?php endif; ?>
  </div>
  </div>
<?php else: ?>
  <p>Signed in as <strong><?= $e($zspSupplier['company'] ?: $zspSupplier['email']) ?></strong>
     (<?= $e($zspSupplier['email']) ?>)</p>
  <nav class="zsp-tabs">
    <?php foreach (['dashboard'=>'Dashboard','products'=>'My Products','orders'=>'My Orders',
      'proposals'=>'Proposals','price_sheets'=>'Price Sheets','reports'=>'Reports','account'=>'Account'] as $k=>$label): ?>
      <a class="<?= $view===$k?'on':'' ?>" href="<?= $e($base.'&view='.$k) ?>"><?= $e($label) ?></a>
    <?php endforeach; ?>
    <form method="post" action="<?= $e($base) ?>" style="display:inline">
      <input type="hidden" name="zsp_action" value="logout">
      <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
      <button class="btn" type="submit"><?= !empty($zspPreview)?'Exit preview':'Sign out' ?></button>
    </form>
  </nav>

  <?php if ($view==='dashboard'):
      $pc = ZenxSupplierPortalManager::productCount($zspSupplier);
      $orders = !empty($zspSupplier['can_orders']) ? ZenxSupplierPortalManager::orders($zspSupplier,10) : [];
      $rep = ZenxSupplierPortalManager::report($zspSupplier,30); ?>
    <div class="stats">
      <div class="stat"><b><?= (int)$pc ?></b>My products</div>
      <div class="stat"><b><?= (int)($rep['summary']['orders_count'] ?? 0) ?></b>Orders (30 days)</div>
      <div class="stat"><b><?= $e(number_format((float)($rep['summary']['units'] ?? 0))) ?></b>Units (30 days)</div>
      <div class="stat"><b><?= $e($money($rep['summary']['revenue'] ?? 0)) ?></b>My line sales (30 days)</div>
    </div>
    <div class="card"><h2>Recent orders with my products</h2>
    <?php if (!$orders): ?><p>No orders yet.</p><?php else: ?><div class="wrap"><table>
      <tr><th>Order</th><th>Date</th><th>Status</th><th>My lines</th><th>Ship to</th></tr>
      <?php foreach ($orders as $o): ?><tr>
        <td>#<?= (int)$o['orders_id'] ?></td><td><?= $e($o['date_purchased']) ?></td>
        <td><span class="pill"><?= $e($o['orders_status_name']) ?></span></td>
        <td><?= count($o['lines']) ?></td>
        <td><?= $e(trim($o['delivery_city'].', '.$o['delivery_state'].' '.$o['delivery_postcode'])) ?></td>
      </tr><?php endforeach; ?></table></div><?php endif; ?></div>

  <?php elseif ($view==='products'): ?>
    <?php if (empty($zspSupplier['can_products'])): ?><p>Products are turned off for your account.</p>
    <?php else:
      $total = ZenxSupplierPortalManager::productCount($zspSupplier,$zspSearch);
      $rows = ZenxSupplierPortalManager::products($zspSupplier,$zspSearch,$zspPerPage,($zspPage-1)*$zspPerPage);
      $pages = max(1,(int)ceil($total/$zspPerPage)); ?>
    <form method="get" action="index.php">
      <input type="hidden" name="main_page" value="zenx_supplier"><input type="hidden" name="view" value="products">
      <input type="search" name="q" value="<?= $e($zspSearch) ?>" placeholder="Search name or model">
      <button class="btn" type="submit">Search</button>
      <a class="btn" href="<?= $e($base.'&csv=products') ?>">Download CSV</a>
    </form>
    <p><?= (int)$total ?> product(s) assigned to you. Page <?= (int)$zspPage ?> of <?= (int)$pages ?>.</p>
    <div class="wrap"><table>
      <tr><th>Model</th><th>Product</th><th>Stock</th><th>Cost</th>
      <?php if(!empty($zspSettings['show_retail_price'])): ?><th>Retail</th><?php endif; ?>
      <th>Status</th><th>Propose a change</th></tr>
      <?php foreach ($rows as $p): ?><tr>
        <td><?= $e($p['products_model']) ?></td><td><?= $e($p['products_name']) ?></td>
        <td><?= $e($p['products_quantity']) ?></td><td><?= $e($money($p['products_cost'])) ?></td>
        <?php if(!empty($zspSettings['show_retail_price'])): ?><td><?= $e($money($p['products_price'])) ?></td><?php endif; ?>
        <td><?= (int)$p['products_status']?'Active':'Inactive' ?></td>
        <td><?php if(!empty($zspSupplier['can_propose'])): ?>
          <form method="post" action="<?= $e($base.'&view=products') ?>">
            <input type="hidden" name="zsp_action" value="propose">
            <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
            <input type="hidden" name="products_id" value="<?= (int)$p['products_id'] ?>">
            <select name="field_name">
              <?php if(!empty($zspSettings['allow_stock_proposals'])): ?><option value="products_quantity">Stock quantity</option><?php endif; ?>
              <?php if(!empty($zspSettings['allow_cost_proposals'])): ?><option value="products_cost">Cost</option><?php endif; ?>
              <?php if(!empty($zspSettings['allow_price_proposals'])): ?><option value="products_price">Retail price</option><?php endif; ?>
            </select>
            <input type="number" step="0.0001" min="0" name="new_value" required style="width:110px" placeholder="New value">
            <input type="text" name="note" placeholder="Note (optional)">
            <button class="btn" type="submit">Send for approval</button>
          </form><?php else: ?>—<?php endif; ?></td>
      </tr><?php endforeach; ?>
    </table></div>
    <p><?php if($zspPage>1): ?><a class="btn" href="<?= $e($base.'&view=products&page='.($zspPage-1).'&q='.urlencode($zspSearch)) ?>">Previous</a><?php endif; ?>
    <?php if($zspPage<$pages): ?><a class="btn" href="<?= $e($base.'&view=products&page='.($zspPage+1).'&q='.urlencode($zspSearch)) ?>">Next</a><?php endif; ?></p>
    <?php endif; ?>

  <?php elseif ($view==='orders'): ?>
    <?php if (empty($zspSupplier['can_orders'])): ?><p>Orders are turned off for your account.</p>
    <?php else: $orders=ZenxSupplierPortalManager::orders($zspSupplier,100); ?>
    <p><a class="btn" href="<?= $e($base.'&csv=orders') ?>">Download orders CSV</a></p>
    <?php if(!$orders): ?><p>No orders with your products yet.</p><?php endif; ?>
    <?php foreach ($orders as $o): ?><div class="card">
      <h2>Order #<?= (int)$o['orders_id'] ?> <span class="pill"><?= $e($o['orders_status_name']) ?></span></h2>
      <p><?= $e($o['date_purchased']) ?> · Ship to
        <?= !empty($zspSettings['show_customer_address']) ? $e($o['delivery_name']).', ' : '' ?>
        <?= $e(trim($o['delivery_city'].', '.$o['delivery_state'].' '.$o['delivery_postcode'].' '.$o['delivery_country'])) ?></p>
      <div class="wrap"><table><tr><th>Model</th><th>Product</th><th>Qty</th><th>Line price</th></tr>
      <?php foreach($o['lines'] as $l): ?><tr><td><?= $e($l['products_model']) ?></td>
        <td><?= $e($l['products_name']) ?></td><td><?= $e($l['products_quantity']) ?></td>
        <td><?= $e($money($l['final_price'])) ?></td></tr><?php endforeach; ?></table></div>
      <?php foreach($o['shipments'] as $s): ?><p>Tracking: <strong><?= $e(trim($s['carrier'].' '.$s['tracking_number'])) ?></strong>
        <?php if($s['tracking_url']): ?><a href="<?= $e($s['tracking_url']) ?>" target="_blank" rel="noopener">Track</a><?php endif; ?>
        <?= $s['note']?'— '.$e($s['note']):'' ?> <small>(<?= $e($s['date_added']) ?>)</small></p><?php endforeach; ?>
      <?php if(!empty($zspSupplier['can_tracking'])): ?>
      <form method="post" action="<?= $e($base.'&view=orders') ?>">
        <input type="hidden" name="zsp_action" value="tracking">
        <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
        <input type="hidden" name="orders_id" value="<?= (int)$o['orders_id'] ?>">
        <input type="text" name="carrier" placeholder="Carrier (UPS, FedEx, freight…)">
        <input type="text" name="tracking_number" required placeholder="Tracking / PRO number">
        <input type="url" name="tracking_url" placeholder="Tracking link (optional)">
        <input type="text" name="note" placeholder="Note (optional)">
        <button class="btn primary" type="submit">Add tracking</button>
      </form><?php endif; ?>
    </div><?php endforeach; endif; ?>

  <?php elseif ($view==='proposals'):
      global $db;
      $r=$db->Execute("SELECT pr.*,pd.products_name,p.products_model FROM ".ZenxSupplierPortalManager::t('proposals')
        ." pr LEFT JOIN ".ZenxSupplierPortalManager::p()."products p ON p.products_id=pr.products_id "
        ."LEFT JOIN ".ZenxSupplierPortalManager::p()."products_description pd ON pd.products_id=pr.products_id AND pd.language_id=1 "
        ."WHERE pr.supplier_id=".(int)$zspSupplier['supplier_id']." ORDER BY pr.proposal_id DESC LIMIT 100"); ?>
    <div class="wrap"><table><tr><th>Date</th><th>Product</th><th>Field</th><th>Old → New</th><th>Status</th><th>Store note</th></tr>
    <?php $any=false; while(!$r->EOF){$any=true;$pr=$r->fields; ?>
      <tr><td><?= $e($pr['date_added']) ?></td><td><?= $e($pr['products_model'].' '.$pr['products_name']) ?></td>
      <td><?= $e(ZenxSupplierPortalManager::fieldLabel($pr['field_name'])) ?></td>
      <td><?= $e($pr['old_value'].' → '.$pr['new_value']) ?></td>
      <td><span class="pill"><?= $e(ucfirst($pr['status'])) ?></span></td><td><?= $e($pr['review_note']) ?></td></tr>
    <?php $r->MoveNext();} if(!$any): ?><tr><td colspan="6">No proposals yet. Send one from My Products.</td></tr><?php endif; ?>
    </table></div>


  <?php elseif ($view==='price_sheets'): ?>
    <?php if(empty($zspSupplier['can_price_sheets']) || empty($zspSettings['allow_price_sheet_uploads'])): ?>
      <p>Price sheet uploads are turned off for your account.</p>
    <?php else: $sheets=ZenxSupplierPortalManager::priceSheets((int)$zspSupplier['supplier_id'],500,0,'',true); ?>
    <div class="card"><h2>Upload a price sheet</h2>
      <p>Send the store your current price sheet (PDF, Excel, CSV/TSV, ODS, TXT, JPG or PNG,
      up to <?= (int)$zspSettings['price_sheet_max_mb'] ?> MB). It goes to the store for review —
      <strong>nothing changes automatically</strong>.</p>
      <form method="post" enctype="multipart/form-data" action="<?= $e($base.'&view=price_sheets') ?>">
        <input type="hidden" name="zsp_action" value="price_sheet">
        <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
        <label>Title</label><input type="text" name="title" placeholder="e.g. 2027 dealer price list" style="width:100%">
        <label>Effective date (optional)</label><input type="date" name="effective_date">
        <label>Price sheet file</label>
        <input type="file" name="price_sheet" required accept=".pdf,.xlsx,.xls,.xlsm,.csv,.tsv,.ods,.txt,.jpg,.jpeg,.png">
        <label>Note (optional)</label><textarea name="note" rows="3" style="width:100%" placeholder="What changed?"></textarea>
        <p><button class="btn primary" type="submit">Upload price sheet</button></p>
      </form>
    </div>
    <div class="card"><h2>Current price list on file</h2><p>These are the current list(s) the store has on file for you, plus any sheets you uploaded. Older historical lists are kept by the store and are not shown here.</p>
    <?php if(!$sheets): ?><p>No price sheets uploaded yet.</p><?php else: ?>
    <div class="wrap"><table><tr><th>On file</th><th>Title / file</th><th>Effective</th><th>Size</th><th>Status</th><th>Store note</th><th></th></tr>
    <?php foreach($sheets as $sh): ?><tr>
      <td><?= $e($sh['date_added']) ?></td>
      <td><strong><?= $e($sh['title']) ?></strong><br><?= $e($sh['original_name']) ?></td>
      <td><?= $e($sh['effective_date'] ?: '—') ?></td>
      <td><?= $e(number_format((int)$sh['file_size']/1024,1)) ?> KB</td>
      <td><span class="pill"><?= !empty($sh['is_current']) ? 'Current' : $e(ucfirst($sh['status'])) ?></span></td>
      <td><?= $e($sh['review_note']) ?></td>
      <td><a class="btn" href="<?= $e($base.'&download_sheet='.(int)$sh['sheet_id']) ?>">Download</a></td>
    </tr><?php endforeach; ?></table></div><?php endif; ?></div>
    <?php endif; ?>

  <?php elseif ($view==='reports'): ?>
    <?php if(empty($zspSupplier['can_reports'])): ?><p>Reports are turned off for your account.</p>
    <?php else: $days=(int)($_GET['days']??90); if(!in_array($days,[30,90,365],true))$days=90;
      $rep=ZenxSupplierPortalManager::report($zspSupplier,$days); ?>
    <nav class="zsp-tabs"><?php foreach([30,90,365] as $d): ?>
      <a class="<?= $days===$d?'on':'' ?>" href="<?= $e($base.'&view=reports&days='.$d) ?>"><?= $d ?> days</a><?php endforeach; ?></nav>
    <div class="stats">
      <div class="stat"><b><?= (int)($rep['summary']['orders_count']??0) ?></b>Orders</div>
      <div class="stat"><b><?= $e(number_format((float)($rep['summary']['units']??0))) ?></b>Units</div>
      <div class="stat"><b><?= $e($money($rep['summary']['revenue']??0)) ?></b>My line sales</div>
    </div>
    <div class="card"><h2>Top products</h2><div class="wrap"><table>
      <tr><th>Model</th><th>Product</th><th>Units</th><th>Sales</th></tr>
      <?php foreach($rep['top'] as $t): ?><tr><td><?= $e($t['products_model']) ?></td>
      <td><?= $e($t['products_name']) ?></td><td><?= $e($t['units']) ?></td><td><?= $e($money($t['revenue'])) ?></td></tr><?php endforeach; ?>
    </table></div></div><?php endif; ?>

  <?php elseif ($view==='account'): ?>
    <div class="card" style="max-width:520px"><h2>Account</h2>
      <p><strong><?= $e($zspSupplier['company']) ?></strong><br><?= $e($zspSupplier['contact_name']) ?><br><?= $e($zspSupplier['email']) ?><?php if(!empty($zspSupplier['username'])): ?><br>Username: <?= $e($zspSupplier['username']) ?><?php endif; ?></p>
      <form method="post" action="<?= $e($base.'&view=account') ?>">
        <input type="hidden" name="zsp_action" value="password">
        <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
        <label>Current password</label><input type="password" name="current_password" required style="width:100%">
        <label>New password (10+ characters)</label><input type="password" name="new_password" required minlength="10" style="width:100%">
        <p><button class="btn primary" type="submit">Change password</button></p>
      </form>
    </div>
  <?php endif; ?>
<?php endif; ?>
</div>
<script>(function(){document.querySelectorAll('.zsp .zsp-tabs a').forEach(function(a){a.addEventListener('click',function(ev){if(ev.metaKey||ev.ctrlKey||ev.shiftKey||ev.altKey||a.target)return;ev.preventDefault();window.location.href=a.href;});});})();</script>
