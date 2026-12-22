<?php
/** zenX Supplier Portal manager. @license GPL v2.0 */
class ZenxSupplierPortalManager
{
    public static function p(): string { return defined('DB_PREFIX') ? (string)DB_PREFIX : ''; }
    public static function t(string $n): string { return self::p() . 'zenx_supplier_' . $n; }
    public static function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
    public static function defaults(): array {
        return ['portal_enabled'=>'1','proposals_require_approval'=>'1','notify_admin_proposal'=>'1',
            'notify_supplier_order'=>'1','show_customer_address'=>'0','show_retail_price'=>'1',
            'allow_price_proposals'=>'1','allow_stock_proposals'=>'1','allow_cost_proposals'=>'1',
            'session_minutes'=>'120','login_max_attempts'=>'8','admin_email'=>''];
    }
    public static function ensureSchema(): void {
        global $db; static $done=false; if($done) return; $done=true;
        $s=self::t('suppliers'); $pr=self::t('proposals'); $sh=self::t('shipments');
        $au=self::t('audit'); $se=self::t('settings');
        $db->Execute("CREATE TABLE IF NOT EXISTS $s (
          supplier_id int NOT NULL AUTO_INCREMENT, company varchar(128) NOT NULL DEFAULT '',
          contact_name varchar(128) NOT NULL DEFAULT '', email varchar(190) NOT NULL DEFAULT '',
          password_hash varchar(255) NOT NULL DEFAULT '', vendor_name varchar(128) NOT NULL DEFAULT '',
          manufacturers_id int NOT NULL DEFAULT 0, status tinyint NOT NULL DEFAULT 0,
          can_products tinyint NOT NULL DEFAULT 1, can_orders tinyint NOT NULL DEFAULT 1,
          can_propose tinyint NOT NULL DEFAULT 1, can_tracking tinyint NOT NULL DEFAULT 1,
          can_reports tinyint NOT NULL DEFAULT 1, notify_orders tinyint NOT NULL DEFAULT 1,
          notes text, last_login datetime NULL, date_added datetime NULL, last_modified datetime NULL,
          PRIMARY KEY (supplier_id), UNIQUE KEY email (email), KEY vendor_name (vendor_name),
          KEY manufacturers_id (manufacturers_id)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $pr (
          proposal_id int NOT NULL AUTO_INCREMENT, supplier_id int NOT NULL DEFAULT 0,
          products_id int NOT NULL DEFAULT 0, field_name varchar(32) NOT NULL DEFAULT '',
          old_value varchar(64) NOT NULL DEFAULT '', new_value varchar(64) NOT NULL DEFAULT '',
          note text, status varchar(16) NOT NULL DEFAULT 'pending', reviewed_by varchar(128) NOT NULL DEFAULT '',
          review_note text, date_added datetime NULL, date_reviewed datetime NULL,
          PRIMARY KEY (proposal_id), KEY supplier_id (supplier_id), KEY status (status),
          KEY products_id (products_id)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $sh (
          shipment_id int NOT NULL AUTO_INCREMENT, supplier_id int NOT NULL DEFAULT 0,
          orders_id int NOT NULL DEFAULT 0, carrier varchar(64) NOT NULL DEFAULT '',
          tracking_number varchar(128) NOT NULL DEFAULT '', tracking_url varchar(255) NOT NULL DEFAULT '',
          note text, date_added datetime NULL, PRIMARY KEY (shipment_id),
          KEY supplier_id (supplier_id), KEY orders_id (orders_id)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $au (
          audit_id int NOT NULL AUTO_INCREMENT, actor varchar(190) NOT NULL DEFAULT '',
          action varchar(64) NOT NULL DEFAULT '', supplier_id int NOT NULL DEFAULT 0,
          orders_id int NOT NULL DEFAULT 0, products_id int NOT NULL DEFAULT 0,
          detail text, ip_address varchar(64) NOT NULL DEFAULT '', date_added datetime NULL,
          PRIMARY KEY (audit_id), KEY action (action), KEY supplier_id (supplier_id)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $se (
          setting_key varchar(64) NOT NULL, setting_value text, PRIMARY KEY (setting_key)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        foreach (self::defaults() as $k=>$v) {
            $db->Execute("INSERT IGNORE INTO $se (setting_key, setting_value) VALUES ('"
                . zen_db_input($k) . "','" . zen_db_input($v) . "')");
        }
    }
    public static function settings(): array {
        global $db; self::ensureSchema(); $out=self::defaults();
        $r=$db->Execute("SELECT setting_key, setting_value FROM ".self::t('settings'));
        while(!$r->EOF){ $out[(string)$r->fields['setting_key']]=(string)$r->fields['setting_value']; $r->MoveNext(); }
        return $out;
    }
    public static function saveSettings(array $vals): void {
        global $db; self::ensureSchema();
        foreach (self::defaults() as $k=>$d) {
            $v=(string)($vals[$k] ?? $d);
            $db->Execute("INSERT INTO ".self::t('settings')." (setting_key,setting_value) VALUES ('"
                .zen_db_input($k)."','".zen_db_input($v)."') ON DUPLICATE KEY UPDATE setting_value='".zen_db_input($v)."'");
        }
    }
    public static function audit(string $actor,string $action,int $sid=0,int $oid=0,int $pid=0,string $detail=''): void {
        global $db; try { self::ensureSchema();
            $ip=(string)($_SERVER['REMOTE_ADDR'] ?? '');
            $db->Execute("INSERT INTO ".self::t('audit')." (actor,action,supplier_id,orders_id,products_id,detail,ip_address,date_added) VALUES ('"
              .zen_db_input($actor)."','".zen_db_input($action)."',$sid,$oid,$pid,'".zen_db_input($detail)."','"
              .zen_db_input($ip)."',NOW())");
        } catch (Throwable $e) {}
    }
    public static function supplier(int $id): ?array {
        global $db; self::ensureSchema();
        $r=$db->Execute("SELECT * FROM ".self::t('suppliers')." WHERE supplier_id=".(int)$id." LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }
    /** SQL condition limiting products p to this supplier. Empty = matches nothing. */
    public static function productWhere(array $sup, string $alias='p'): string {
        $parts=[];
        $vendor=trim((string)($sup['vendor_name'] ?? ''));
        $mid=(int)($sup['manufacturers_id'] ?? 0);
        // vendor column exists on this store family; guard for vanilla installs.
        if ($vendor!=='' && self::hasColumn('products','vendor')) {
            $parts[]="$alias.vendor='".zen_db_input($vendor)."'";
        }
        if ($mid>0) $parts[]="$alias.manufacturers_id=$mid";
        if (!$parts) return '1=0';
        return '(' . implode(' OR ', $parts) . ')';
    }
    public static function hasColumn(string $table,string $col): bool {
        global $db; static $cache=[];
        $k="$table.$col"; if(isset($cache[$k])) return $cache[$k];
        $r=$db->Execute("SHOW COLUMNS FROM ".self::p().zen_db_input($table)." LIKE '".zen_db_input($col)."'");
        return $cache[$k]=!$r->EOF;
    }
    public static function ownsProduct(array $sup,int $pid): bool {
        global $db;
        $r=$db->Execute("SELECT p.products_id FROM ".self::p()."products p WHERE p.products_id=".(int)$pid
            ." AND ".self::productWhere($sup)." LIMIT 1");
        return !$r->EOF;
    }
    public static function products(array $sup,string $search='',int $limit=200,int $offset=0): array {
        global $db; $limit=max(1,min(1000,$limit)); $offset=max(0,$offset);
        $cost=self::hasColumn('products','products_cost') ? 'p.products_cost' : '0 AS products_cost';
        $vendor=self::hasColumn('products','vendor') ? 'p.vendor' : "'' AS vendor";
        $where=self::productWhere($sup);
        if ($search!=='') {
            $q=zen_db_input($search);
            $where.=" AND (pd.products_name LIKE '%$q%' OR p.products_model LIKE '%$q%')";
        }
        $r=$db->Execute("SELECT p.products_id,p.products_model,p.products_price,p.products_quantity,"
            ."p.products_status,p.manufacturers_id,$cost,$vendor,pd.products_name "
            ."FROM ".self::p()."products p LEFT JOIN ".self::p()."products_description pd "
            ."ON pd.products_id=p.products_id AND pd.language_id=1 WHERE $where "
            ."ORDER BY pd.products_name LIMIT $limit OFFSET $offset");
        $out=[]; while(!$r->EOF){$out[]=$r->fields;$r->MoveNext();} return $out;
    }
    public static function productCount(array $sup,string $search=''): int {
        global $db; $where=self::productWhere($sup);
        if ($search!=='') { $q=zen_db_input($search);
            $where.=" AND (pd.products_name LIKE '%$q%' OR p.products_model LIKE '%$q%')"; }
        $r=$db->Execute("SELECT COUNT(*) c FROM ".self::p()."products p LEFT JOIN "
            .self::p()."products_description pd ON pd.products_id=p.products_id AND pd.language_id=1 WHERE $where");
        return $r->EOF?0:(int)$r->fields['c'];
    }
    /** Orders containing at least one of supplier's products; only own lines returned. */
    public static function orders(array $sup,int $limit=100): array {
        global $db; $limit=max(1,min(500,$limit));
        $r=$db->Execute("SELECT o.orders_id,o.date_purchased,o.orders_status,o.delivery_name,"
            ."o.delivery_city,o.delivery_state,o.delivery_postcode,o.delivery_country,"
            ."os.orders_status_name FROM ".self::p()."orders o "
            ."LEFT JOIN ".self::p()."orders_status os ON os.orders_status_id=o.orders_status AND os.language_id=1 "
            ."WHERE o.orders_id IN (SELECT op.orders_id FROM ".self::p()."orders_products op "
            ."JOIN ".self::p()."products p ON p.products_id=op.products_id WHERE ".self::productWhere($sup).") "
            ."ORDER BY o.orders_id DESC LIMIT $limit");
        $out=[];
        while(!$r->EOF){ $o=$r->fields; $o['lines']=self::orderLines($sup,(int)$o['orders_id']);
            $o['shipments']=self::shipments((int)$sup['supplier_id'],(int)$o['orders_id']);
            $out[]=$o; $r->MoveNext(); }
        return $out;
    }
    public static function orderLines(array $sup,int $oid): array {
        global $db;
        $r=$db->Execute("SELECT op.products_id,op.products_model,op.products_name,op.products_quantity,"
            ."op.final_price FROM ".self::p()."orders_products op JOIN ".self::p()."products p "
            ."ON p.products_id=op.products_id WHERE op.orders_id=".(int)$oid." AND ".self::productWhere($sup));
        $out=[]; while(!$r->EOF){$out[]=$r->fields;$r->MoveNext();} return $out;
    }
    public static function shipments(int $sid,int $oid=0): array {
        global $db; self::ensureSchema();
        $w="supplier_id=".(int)$sid; if($oid>0)$w.=" AND orders_id=".(int)$oid;
        $r=$db->Execute("SELECT * FROM ".self::t('shipments')." WHERE $w ORDER BY shipment_id DESC LIMIT 100");
        $out=[]; while(!$r->EOF){$out[]=$r->fields;$r->MoveNext();} return $out;
    }
    public static function report(array $sup,int $days=365): array {
        global $db; $days=max(1,min(3650,$days));
        $r=$db->Execute("SELECT COUNT(DISTINCT op.orders_id) orders_count, COALESCE(SUM(op.products_quantity),0) units,"
            ."COALESCE(SUM(op.final_price*op.products_quantity),0) revenue FROM ".self::p()."orders_products op "
            ."JOIN ".self::p()."products p ON p.products_id=op.products_id "
            ."JOIN ".self::p()."orders o ON o.orders_id=op.orders_id "
            ."WHERE ".self::productWhere($sup)." AND o.date_purchased >= DATE_SUB(NOW(), INTERVAL $days DAY) "
            ."AND o.orders_status NOT IN (8,9,12)");
        $top=$db->Execute("SELECT op.products_model,op.products_name,SUM(op.products_quantity) units,"
            ."SUM(op.final_price*op.products_quantity) revenue FROM ".self::p()."orders_products op "
            ."JOIN ".self::p()."products p ON p.products_id=op.products_id "
            ."JOIN ".self::p()."orders o ON o.orders_id=op.orders_id WHERE ".self::productWhere($sup)
            ." AND o.date_purchased >= DATE_SUB(NOW(), INTERVAL $days DAY) AND o.orders_status NOT IN (8,9,12) "
            ."GROUP BY op.products_id,op.products_model,op.products_name ORDER BY units DESC LIMIT 20");
        $rows=[]; while(!$top->EOF){$rows[]=$top->fields;$top->MoveNext();}
        return ['summary'=>$r->EOF?[]:$r->fields,'top'=>$rows,'days'=>$days];
    }
    public static function fieldLabel(string $f): string {
        return ['products_quantity'=>'Stock quantity','products_cost'=>'Cost','products_price'=>'Retail price'][$f] ?? $f;
    }
    public static function currentValue(int $pid,string $field): ?string {
        global $db;
        if(!in_array($field,['products_quantity','products_cost','products_price'],true)) return null;
        if($field==='products_cost' && !self::hasColumn('products','products_cost')) return null;
        $r=$db->Execute("SELECT $field v FROM ".self::p()."products WHERE products_id=".(int)$pid." LIMIT 1");
        return $r->EOF?null:(string)$r->fields['v'];
    }
    public static function createProposal(array $sup,int $pid,string $field,string $new,string $note): array {
        global $db; self::ensureSchema(); $set=self::settings();
        $map=['products_quantity'=>'allow_stock_proposals','products_cost'=>'allow_cost_proposals',
              'products_price'=>'allow_price_proposals'];
        if(!isset($map[$field]) || empty($set[$map[$field]])) return [false,'That proposal type is turned off.'];
        if(!self::ownsProduct($sup,$pid)) return [false,'That product is not assigned to your account.'];
        if(!is_numeric($new) || (float)$new<0) return [false,'Enter a number 0 or higher.'];
        $old=self::currentValue($pid,$field);
        if($old===null) return [false,'That field is not available on this store.'];
        $db->Execute("INSERT INTO ".self::t('proposals')
          ." (supplier_id,products_id,field_name,old_value,new_value,note,status,date_added) VALUES ("
          .(int)$sup['supplier_id'].",".(int)$pid.",'".zen_db_input($field)."','".zen_db_input($old)."','"
          .zen_db_input(number_format((float)$new,4,'.',''))."','".zen_db_input($note)."','pending',NOW())");
        $id=(int)$db->insert_ID();
        self::audit((string)$sup['email'],'proposal_created',(int)$sup['supplier_id'],0,$pid,
            self::fieldLabel($field).": $old -> $new");
        if(!empty($set['notify_admin_proposal'])) {
            $to=trim((string)$set['admin_email']);
            if($to==='' && defined('STORE_OWNER_EMAIL_ADDRESS')) $to=STORE_OWNER_EMAIL_ADDRESS;
            if($to!=='' && function_exists('zen_mail')) {
                @zen_mail('Store owner',$to,'Supplier proposal waiting review',
                    ($sup['company'] ?: $sup['email']).' proposed '.self::fieldLabel($field)
                    ." for product #$pid: $old -> $new\nReview in Admin > Tools > zenX Supplier Portal > Proposals.",
                    defined('STORE_NAME')?STORE_NAME:'Store',
                    defined('EMAIL_FROM')?EMAIL_FROM:$to,[],'zenx_supplier_portal');
            }
        }
        // Auto-apply only when approval is explicitly turned off in settings.
        if(empty($set['proposals_require_approval'])) {
            self::reviewProposal($id,true,'system (auto-apply)','Approval not required by settings.');
            return [true,'Proposal applied.'];
        }
        return [true,'Proposal sent for approval. Nothing changes until the store approves it.'];
    }
    public static function reviewProposal(int $id,bool $approve,string $by,string $note=''): array {
        global $db; self::ensureSchema();
        $r=$db->Execute("SELECT * FROM ".self::t('proposals')." WHERE proposal_id=".(int)$id." LIMIT 1");
        if($r->EOF) return [false,'Proposal not found.'];
        $pr=$r->fields;
        if($pr['status']!=='pending') return [false,'Proposal already '.$pr['status'].'.'];
        if($approve){
            $field=(string)$pr['field_name'];
            if(!in_array($field,['products_quantity','products_cost','products_price'],true))
                return [false,'Unknown field.'];
            if($field==='products_cost' && !self::hasColumn('products','products_cost'))
                return [false,'Cost field not available.'];
            $val=number_format((float)$pr['new_value'],4,'.','');
            $db->Execute("UPDATE ".self::p()."products SET $field='".zen_db_input($val)
                ."', products_last_modified=NOW() WHERE products_id=".(int)$pr['products_id']);
            $db->Execute("DELETE FROM ".self::p()."db_cache");
        }
        $status=$approve?'approved':'rejected';
        $db->Execute("UPDATE ".self::t('proposals')." SET status='$status',reviewed_by='"
            .zen_db_input($by)."',review_note='".zen_db_input($note)."',date_reviewed=NOW() WHERE proposal_id=".(int)$id);
        self::audit($by,'proposal_'.$status,(int)$pr['supplier_id'],0,(int)$pr['products_id'],
            self::fieldLabel((string)$pr['field_name']).' '.$pr['old_value'].' -> '.$pr['new_value']);
        return [true,'Proposal '.$status.'.'];
    }
    public static function addTracking(array $sup,int $oid,string $carrier,string $num,string $url,string $note): array {
        global $db; self::ensureSchema();
        if(trim($num)==='') return [false,'Enter a tracking number.'];
        if(!self::orderLines($sup,$oid)) return [false,'That order has none of your products.'];
        if($url!=='' && !preg_match('#^https?://#i',$url)) return [false,'Tracking link must start with http:// or https://'];
        $db->Execute("INSERT INTO ".self::t('shipments')
          ." (supplier_id,orders_id,carrier,tracking_number,tracking_url,note,date_added) VALUES ("
          .(int)$sup['supplier_id'].",".(int)$oid.",'".zen_db_input($carrier)."','".zen_db_input($num)."','"
          .zen_db_input($url)."','".zen_db_input($note)."',NOW())");
        $db->Execute("INSERT INTO ".self::p()."orders_status_history (orders_id,orders_status_id,date_added,customer_notified,comments) "
          ."SELECT orders_id,orders_status,NOW(),0,'".zen_db_input('Supplier tracking: '.trim($carrier.' '.$num)
          .($note!==''?' - '.$note:''))."' FROM ".self::p()."orders WHERE orders_id=".(int)$oid);
        self::audit((string)$sup['email'],'tracking_added',(int)$sup['supplier_id'],$oid,0,trim($carrier.' '.$num));
        return [true,'Tracking saved to order #'.$oid.'.'];
    }
    public static function csvCell($v): string {
        $v=(string)$v;
        if($v!=='' && str_contains("=+-@\t\r",$v[0])) $v="'".$v;
        return '"'.str_replace('"','""',$v).'"';
    }
    public static function sendCsv(string $filename,array $header,array $rows): void {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Cache-Control: no-store');
        echo implode(',',array_map([self::class,'csvCell'],$header))."\r\n";
        foreach($rows as $row) echo implode(',',array_map([self::class,'csvCell'],$row))."\r\n";
        exit;
    }
    /** Notify enabled suppliers whose products are on a new order. */
    public static function notifyOrder(int $oid): void {
        global $db; try {
            self::ensureSchema(); $set=self::settings();
            if(empty($set['portal_enabled'])||empty($set['notify_supplier_order'])) return;
            if(!function_exists('zen_mail')) return;
            $r=$db->Execute("SELECT * FROM ".self::t('suppliers')." WHERE status=1 AND notify_orders=1 AND can_orders=1");
            while(!$r->EOF){ $sup=$r->fields;
                $lines=self::orderLines($sup,$oid);
                if($lines){
                    $txt="Order #$oid includes your products:\n";
                    foreach($lines as $l) $txt.='- '.$l['products_quantity'].' x '.$l['products_name']
                        .' ('.$l['products_model'].")\n";
                    $txt.="\nSign in to the supplier portal to view the order and add tracking.";
                    @zen_mail((string)($sup['contact_name']?:$sup['company']),(string)$sup['email'],
                        'New order #'.$oid.' with your products',$txt,
                        defined('STORE_NAME')?STORE_NAME:'Store',
                        defined('EMAIL_FROM')?EMAIL_FROM:(string)$sup['email'],[],'zenx_supplier_portal');
                    self::audit('system','supplier_notified',(int)$sup['supplier_id'],$oid,0,count($lines).' line(s)');
                }
                $r->MoveNext();
            }
        } catch (Throwable $e) {}
    }
}
