<?php
/** zenX Supplier Portal template. */
$e = static fn($v) => ZenxSupplierPortalManager::e($v);
$money = static fn($v) => '$' . number_format((float)$v, 2);
$base = 'index.php?main_page=zenx_supplier';
?>
<style>
.zsp{max-width:1100px;margin:0 auto;padding:16px;color:inherit}
.zsp .card{border:1px solid #cbd5e1;border-radius:12px;padding:16px;margin:14px 0;background:rgba(148,163,184,.08)}
.zsp .tabs{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}
.zsp .tabs a,.zsp .btn{display:inline-flex;align-items:center;min-height:42px;padding:9px 16px;border:2px solid #0369a1;border-radius:999px;color:#0369a1;background:#fff;font-weight:700;text-decoration:none;cursor:pointer}
.zsp .tabs a.on,.zsp .btn.primary{background:#0369a1;color:#fff}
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
.zsp .pill{display:inline-block;padding:2px 10px;border-radius:999px;background:#e2e8f0;color:#1e293b;font-weight:700}
@media(prefers-color-scheme:dark){.zsp .tabs a,.zsp .btn{background:#0f172a;color:#7dd3fc}.zsp .tabs a.on,.zsp .btn.primary{background:#0369a1;color:#fff}}
</style>
<div class="zsp">
<h1>Supplier Portal</h1>
<?php if ($zspMsg): ?><p class="ok"><?= $e($zspMsg) ?></p><?php endif; ?>
<?php if ($zspErr): ?><p class="err"><?= $e($zspErr) ?></p><?php endif; ?>

<?php if (!$zspSupplier): ?>
  <div class="card" style="max-width:480px">
    <h2>Supplier sign in</h2>
    <?php if (empty($zspSettings['portal_enabled'])): ?><p>The supplier portal is turned off right now.</p><?php endif; ?>
    <form method="post" action="<?= $e($base) ?>">
      <input type="hidden" name="zsp_action" value="login">
      <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
      <label>Email</label><input type="email" name="email" required autocomplete="username" style="width:100%">
      <label>Password</label><input type="password" name="password" required autocomplete="current-password" style="width:100%">
      <p><button class="btn primary" type="submit">Sign in</button></p>
      <p>Accounts are created by the store. You only see products and orders assigned to your company.</p>
    </form>
  </div>
<?php else: ?>
  <p>Signed in as <strong><?= $e($zspSupplier['company'] ?: $zspSupplier['email']) ?></strong>
     (<?= $e($zspSupplier['email']) ?>)</p>
  <nav class="tabs">
    <?php foreach (['dashboard'=>'Dashboard','products'=>'My Products','orders'=>'My Orders',
      'proposals'=>'Proposals','reports'=>'Reports','account'=>'Account'] as $k=>$label): ?>
      <a class="<?= $view===$k?'on':'' ?>" href="<?= $e($base.'&view='.$k) ?>"><?= $e($label) ?></a>
    <?php endforeach; ?>
    <form method="post" action="<?= $e($base) ?>" style="display:inline">
      <input type="hidden" name="zsp_action" value="logout">
      <input type="hidden" name="zsp_token" value="<?= $e($zspToken) ?>">
      <button class="btn" type="submit">Sign out</button>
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

  <?php elseif ($view==='reports'): ?>
    <?php if(empty($zspSupplier['can_reports'])): ?><p>Reports are turned off for your account.</p>
    <?php else: $days=in_array((int)($_GET['days']??90),[30,90,365],true)?(int)$_GET['days']:90;
      $rep=ZenxSupplierPortalManager::report($zspSupplier,$days); ?>
    <nav class="tabs"><?php foreach([30,90,365] as $d): ?>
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
      <p><strong><?= $e($zspSupplier['company']) ?></strong><br><?= $e($zspSupplier['contact_name']) ?><br><?= $e($zspSupplier['email']) ?></p>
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
