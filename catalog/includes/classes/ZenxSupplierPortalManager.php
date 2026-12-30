<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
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
            'allow_price_sheet_uploads'=>'1','notify_admin_price_sheet'=>'1','price_sheet_max_mb'=>'20',
            'session_minutes'=>'120','login_max_attempts'=>'8','admin_email'=>'',
            'allow_signup'=>'1','notify_admin_signup'=>'1','allow_signup_self_map'=>'1'];
    }
    public static function ensureSchema(): void {
        global $db; static $done=false; if($done) return; $done=true;
        $s=self::t('suppliers'); $pr=self::t('proposals'); $sh=self::t('shipments');
        $au=self::t('audit'); $se=self::t('settings'); $ps=self::t('price_sheets');
        $db->Execute("CREATE TABLE IF NOT EXISTS $s (
          supplier_id int NOT NULL AUTO_INCREMENT, company varchar(128) NOT NULL DEFAULT '',
          contact_name varchar(128) NOT NULL DEFAULT '', email varchar(190) NOT NULL DEFAULT '',
          username varchar(64) NULL, phone varchar(64) NOT NULL DEFAULT '',
          requested_vendor varchar(128) NOT NULL DEFAULT '', self_mapped tinyint NOT NULL DEFAULT 0,
          password_hash varchar(255) NOT NULL DEFAULT '', vendor_name varchar(128) NOT NULL DEFAULT '',
          manufacturers_id int NOT NULL DEFAULT 0, status tinyint NOT NULL DEFAULT 0,
          can_products tinyint NOT NULL DEFAULT 1, can_orders tinyint NOT NULL DEFAULT 1,
          can_propose tinyint NOT NULL DEFAULT 1, can_tracking tinyint NOT NULL DEFAULT 1,
          can_reports tinyint NOT NULL DEFAULT 1, notify_orders tinyint NOT NULL DEFAULT 1,
          can_price_sheets tinyint NOT NULL DEFAULT 1,
          notes text, last_login datetime NULL, date_added datetime NULL, last_modified datetime NULL,
          PRIMARY KEY (supplier_id), UNIQUE KEY email (email), UNIQUE KEY username (username), KEY vendor_name (vendor_name),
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
        $db->Execute("CREATE TABLE IF NOT EXISTS $ps (
          sheet_id int NOT NULL AUTO_INCREMENT, supplier_id int NOT NULL DEFAULT 0,
          title varchar(190) NOT NULL DEFAULT '', original_name varchar(255) NOT NULL DEFAULT '',
          stored_name varchar(80) NOT NULL DEFAULT '', extension varchar(10) NOT NULL DEFAULT '',
          mime_type varchar(120) NOT NULL DEFAULT '', file_size bigint NOT NULL DEFAULT 0,
          sha256 varchar(64) NOT NULL DEFAULT '', effective_date date NULL, note text,
          status varchar(16) NOT NULL DEFAULT 'pending', reviewed_by varchar(128) NOT NULL DEFAULT '',
          review_note text, supplier_visible tinyint NOT NULL DEFAULT 1,
          is_current tinyint NOT NULL DEFAULT 0, source varchar(32) NOT NULL DEFAULT 'supplier',
          archive_folder varchar(128) NOT NULL DEFAULT '', uploaded_by varchar(128) NOT NULL DEFAULT '',
          date_added datetime NULL, date_reviewed datetime NULL,
          PRIMARY KEY (sheet_id), KEY supplier_id (supplier_id), KEY status (status),
          KEY supplier_visible (supplier_visible), KEY is_current (is_current), KEY archive_folder (archive_folder))
          ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        // v1.2.0 self-signup columns (status: 0 disabled, 1 enabled,
        // 2 pending approval, 3 rejected).
        foreach (['username'=>"username varchar(64) NULL",
                  'phone'=>"phone varchar(64) NOT NULL DEFAULT ''",
                  'requested_vendor'=>"requested_vendor varchar(128) NOT NULL DEFAULT ''",
                  'self_mapped'=>"self_mapped tinyint NOT NULL DEFAULT 0"] as $col=>$def) {
            if (!self::hasColumn('zenx_supplier_suppliers',$col)) {
                $db->Execute("ALTER TABLE $s ADD $def");
            }
        }
        $idx=$db->Execute("SHOW INDEX FROM $s WHERE Key_name='username'");
        if ($idx->EOF) $db->Execute("ALTER TABLE $s ADD UNIQUE KEY username (username)");
        if (!self::hasColumn('zenx_supplier_suppliers','can_price_sheets')) {
            $db->Execute("ALTER TABLE $s ADD can_price_sheets tinyint NOT NULL DEFAULT 1");
        }
        // v1.5.0 admin price-list archive: every historical list can be kept
        // on file, while only current/supplier-visible rows appear in a
        // supplier's portal. Existing supplier uploads remain visible.
        foreach (['supplier_visible'=>"supplier_visible tinyint NOT NULL DEFAULT 1",
                  'is_current'=>"is_current tinyint NOT NULL DEFAULT 0",
                  'source'=>"source varchar(32) NOT NULL DEFAULT 'supplier'",
                  'archive_folder'=>"archive_folder varchar(128) NOT NULL DEFAULT ''",
                  'uploaded_by'=>"uploaded_by varchar(128) NOT NULL DEFAULT ''"] as $col=>$def) {
            if (!self::hasColumn('zenx_supplier_price_sheets',$col)) {
                $db->Execute("ALTER TABLE $ps ADD $def");
            }
        }
        $db->Execute("CREATE TABLE IF NOT EXISTS ".self::t('preview_grants')." (
          code_hash varchar(64) NOT NULL, payload text, expires_at int NOT NULL DEFAULT 0,
          used_at int NOT NULL DEFAULT 0, date_added datetime NULL,
          PRIMARY KEY (code_hash)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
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

    /** ---- Admin vendor preview (v1.4.0) ----
     * Admin clicks Preview as vendor; a short-lived signed token opens the
     * exact supplier portal read-only. One-time code; only its hash is stored server-side. */
    public static function makePreviewToken(array $payload, string $adminName): string {
        // Short one-time code (long signed URLs trip the server WAF);
        // only its hash is stored, payload stays server-side.
        global $db; self::ensureSchema();
        $payload['admin']=$adminName;
        $payload['exp']=time()+1800; // 30 minutes
        $code=bin2hex(random_bytes(16));
        $db->Execute("INSERT INTO ".self::t('preview_grants')
            ." (code_hash,payload,expires_at,used_at,date_added) VALUES ('"
            .hash('sha256',$code)."','".zen_db_input(json_encode($payload))."',"
            .(int)$payload['exp'].",0,NOW())");
        $db->Execute("DELETE FROM ".self::t('preview_grants')." WHERE expires_at<".(time()-86400));
        return $code;
    }
    public static function verifyPreviewToken(string $token): ?array {
        global $db; self::ensureSchema();
        if (!preg_match('/^[a-f0-9]{32}$/',$token)) return null;
        $hash=hash('sha256',$token);
        $r=$db->Execute("SELECT payload,expires_at,used_at FROM ".self::t('preview_grants')
            ." WHERE code_hash='$hash' LIMIT 1");
        if ($r->EOF || (int)$r->fields['used_at']>0 || (int)$r->fields['expires_at']<time()) return null;
        $db->Execute("UPDATE ".self::t('preview_grants')." SET used_at=".time()
            ." WHERE code_hash='$hash' AND used_at=0");
        $payload=json_decode((string)$r->fields['payload'],true);
        return is_array($payload)?$payload:null;
    }
    /** Supplier row (or synthetic all-permissions row for a bare
     *  vendor/manufacturer mapping) that a preview payload sees as. */
    public static function previewSupplier(array $payload): ?array {
        $sid=(int)($payload['supplier_id'] ?? 0);
        if ($sid>0) return self::supplier($sid);
        $vendor=trim((string)($payload['vendor_name'] ?? ''));
        $mid=(int)($payload['manufacturers_id'] ?? 0);
        if ($vendor==='' && $mid<=0) return null;
        return ['supplier_id'=>0,'company'=>(string)($payload['label'] ?? $vendor),
            'contact_name'=>'','email'=>'admin preview','username'=>null,'phone'=>'',
            'requested_vendor'=>'','self_mapped'=>0,'password_hash'=>'',
            'vendor_name'=>$vendor,'manufacturers_id'=>$mid,'status'=>1,
            'can_products'=>1,'can_orders'=>1,'can_propose'=>1,'can_tracking'=>1,
            'can_reports'=>1,'notify_orders'=>0,'can_price_sheets'=>1,
            'notes'=>'','last_login'=>null,'date_added'=>null,'last_modified'=>null];
    }
    public static function statusLabel(int $s): string {
        return [0=>'Disabled',1=>'Enabled',2=>'Pending approval',3=>'Rejected'][$s] ?? 'Disabled';
    }
    /** Vendor/manufacturer choices for the sign-up dropdown, with product counts. */
    public static function signupChoices(): array {
        global $db; self::ensureSchema(); $vendors=[]; $mfrs=[];
        if (self::hasColumn('products','vendor')) {
            $r=$db->Execute("SELECT vendor,COUNT(*) c FROM ".self::p()."products"
                ." WHERE vendor IS NOT NULL AND vendor<>'' GROUP BY vendor ORDER BY vendor");
            while(!$r->EOF){$vendors[]=$r->fields;$r->MoveNext();}
        }
        $r=$db->Execute("SELECT m.manufacturers_id,m.manufacturers_name,COUNT(p.products_id) c"
            ." FROM ".self::p()."manufacturers m LEFT JOIN ".self::p()."products p"
            ." ON p.manufacturers_id=m.manufacturers_id"
            ." GROUP BY m.manufacturers_id,m.manufacturers_name ORDER BY m.manufacturers_name");
        while(!$r->EOF){$mfrs[]=$r->fields;$r->MoveNext();}
        return ['vendors'=>$vendors,'manufacturers'=>$mfrs];
    }
    /** Validate a dropdown pick against the catalog. Returns
     *  [vendor_name, manufacturers_id, label] or null if not a real choice.
     *  'none' = not listed: account stays unmapped until the store maps it. */
    public static function resolveSignupChoice(string $choice): ?array {
        global $db; self::ensureSchema();
        if ($choice==='none') return ['','0',''];
        if (str_starts_with($choice,'vendor:')) {
            $vendor=trim(rawurldecode(substr($choice,7)));
            if ($vendor==='' || !self::hasColumn('products','vendor')) return null;
            $r=$db->Execute("SELECT vendor FROM ".self::p()."products WHERE vendor='"
                .zen_db_input($vendor)."' LIMIT 1");
            return $r->EOF ? null : [(string)$r->fields['vendor'],0,(string)$r->fields['vendor']];
        }
        if (str_starts_with($choice,'mfr:')) {
            $mid=(int)substr($choice,4); if ($mid<=0) return null;
            $r=$db->Execute("SELECT manufacturers_id,manufacturers_name FROM ".self::p()
                ."manufacturers WHERE manufacturers_id=$mid LIMIT 1");
            return $r->EOF ? null : ['',(int)$r->fields['manufacturers_id'],(string)$r->fields['manufacturers_name']];
        }
        return null;
    }
    /** Self-signup: account is ENABLED immediately (status 1). Per store
     *  owner's choice (v1.3.0) the sign-up form has a vendor/manufacturer
     *  DROPDOWN and the pick is mapped immediately, so a real vendor sees
     *  their products/orders right away without waiting for the store.
     *  RISK: anyone can pick another vendor - that is why every self-pick
     *  is audit-logged as signup_self_mapped with a WARNING, flagged
     *  self_mapped=1 for the admin verify queue, and emailed to the store
     *  so it can be disabled/remapped. Settings can turn self-mapping off
     *  (allow_signup_self_map), restoring unmapped-until-store-maps.
     *  Picking "not listed" also leaves the account unmapped. */
    public static function registerSupplier(array $in): array {
        global $db; self::ensureSchema(); $set=self::settings();
        if (empty($set['portal_enabled'])) return [false,'Supplier portal is turned off.'];
        if (empty($set['allow_signup'])) return [false,'Supplier sign-up is turned off. Please contact the store.'];
        $company=substr(trim((string)($in['company']??'')),0,128);
        $contact=substr(trim((string)($in['contact_name']??'')),0,128);
        $email=strtolower(substr(trim((string)($in['email']??'')),0,190));
        $username=strtolower(substr(trim((string)($in['username']??'')),0,64));
        $phone=substr(trim((string)($in['phone']??'')),0,64);
        $reqVendor=substr(trim((string)($in['requested_vendor']??'')),0,128);
        $choice=trim((string)($in['signup_mapping']??''));
        $selfMap=!empty($set['allow_signup_self_map']);
        $pass=(string)($in['password']??''); $pass2=(string)($in['password_confirm']??'');
        // Rate limit sign-ups per IP (audit log).
        $ip=(string)($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip!=='') {
            $r=$db->Execute("SELECT COUNT(*) c FROM ".self::t('audit')
                ." WHERE action IN ('signup_created','signup_failed') AND ip_address='".zen_db_input($ip)
                ."' AND date_added >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
            if (!$r->EOF && (int)$r->fields['c']>=5)
                return [false,'Too many sign-up attempts. Please wait an hour and try again.'];
        }
        $fail=function(string $m) use ($email){ self::audit($email,'signup_failed',0,0,0,$m); return [false,$m]; };
        if ($company==='') return $fail('Enter your company name.');
        if ($contact==='') return $fail('Enter your name.');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) return $fail('Enter a valid email address.');
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/',$username))
            return $fail('Username must be 3-32 characters: letters, numbers, dot, dash or underscore.');
        if (strlen($pass)<10) return $fail('Password must be at least 10 characters.');
        if (!hash_equals($pass,$pass2)) return $fail('Passwords do not match.');
        $dup=$db->Execute("SELECT supplier_id FROM ".self::t('suppliers')
            ." WHERE email='".zen_db_input($email)."' OR username='".zen_db_input($username)."' LIMIT 1");
        if (!$dup->EOF) return $fail('That email or username is already registered. Try signing in, or contact the store.');
        $mapVendor=''; $mapMfr=0; $mapLabel='';
        if ($selfMap) {
            if ($choice==='') return $fail('Pick your vendor or manufacturer from the dropdown (or "Not listed").');
            $resolved=self::resolveSignupChoice($choice);
            if ($resolved===null) return $fail('That vendor/manufacturer choice is not valid. Pick from the dropdown.');
            [$mapVendor,$mapMfr,$mapLabel]=$resolved;
            if ($mapLabel!=='') $reqVendor=$mapLabel;
        }
        $db->Execute("INSERT INTO ".self::t('suppliers')
          ." (company,contact_name,email,username,phone,requested_vendor,password_hash,vendor_name,"
          ."manufacturers_id,status,date_added,last_modified) VALUES ('"
          .zen_db_input($company)."','".zen_db_input($contact)."','".zen_db_input($email)."','"
          .zen_db_input($username)."','".zen_db_input($phone)."','".zen_db_input($reqVendor)."','"
          .zen_db_input(password_hash($pass,PASSWORD_DEFAULT))."','"
          .zen_db_input($mapVendor)."',".(int)$mapMfr.",1,NOW(),NOW())");
        $id=(int)$db->insert_ID();
        $mapped=($mapVendor!==''||$mapMfr>0);
        if ($mapped) $db->Execute("UPDATE ".self::t('suppliers')." SET self_mapped=1 WHERE supplier_id=$id");
        self::audit($email,'signup_created',$id,0,0,$company.' / '.$username
            .($reqVendor!==''?' / requested vendor: '.$reqVendor:''));
        if ($mapped) self::audit($email,'signup_self_mapped',$id,0,0,
            'WARNING: self-selected at sign-up with immediate access: '.$mapLabel
            .' ('.($mapVendor!==''?'vendor='.$mapVendor:'manufacturer #'.$mapMfr).')'
            .' - verify this really is '.$company.'; disable or remap in Admin > Tools > zenX Supplier Portal > Suppliers if not.');
        $from=defined('EMAIL_FROM')?EMAIL_FROM:$email;
        $store=defined('STORE_NAME')?STORE_NAME:'Store';
        if (!empty($set['notify_admin_signup']) && function_exists('zen_mail')) {
            $to=trim((string)$set['admin_email']);
            if ($to==='' && defined('STORE_OWNER_EMAIL_ADDRESS')) $to=STORE_OWNER_EMAIL_ADDRESS;
            if ($to!=='') @zen_mail('Store owner',$to,
                $mapped?'New supplier sign-up - SELF-PICKED '.$mapLabel.' (verify!)':'New supplier sign-up - map their vendor',
                $company.' ('.$contact.', '.$email.', username '.$username.') signed up for the supplier portal and can sign in now.'
                .($reqVendor!==''?"\nVendor they say they supply under: ".$reqVendor:'')
                .($mapped
                    ?"\nWARNING: they picked ".$mapLabel." from the sign-up dropdown and have IMMEDIATE access to those products/orders. Verify this really is them - if not, disable or remap them right away in Admin > Tools > zenX Supplier Portal > Suppliers (Self-picked sign-ups to verify)."
                    :"\nThey see NO products or orders until you map their vendor/manufacturer in Admin > Tools > zenX Supplier Portal > Suppliers (New sign-ups needing mapping)."),
                $store,$from,[],'zenx_supplier_portal');
        }
        if (function_exists('zen_mail')) {
            @zen_mail($contact,$email,'Your supplier account is ready',
                "Thanks for signing up, ".$contact.".\n\nYour supplier account for ".$company
                ." (username ".$username.") is ready - you can sign in right away with the password you chose."
                .($mapped
                    ?"\n\nYou picked ".$mapLabel." - sign in to see those products and orders right away."
                    :"\n\nYour products and orders will appear once the store assigns your company to its catalog."),
                $store,$from,[],'zenx_supplier_portal');
        }
        return [true,$mapped
            ?'Account created — you can sign in now and see the products and orders for '.$mapLabel.'.'
            :'Account created — you can sign in now. Your products and orders will appear once the store assigns your company.'];
    }
    /** Admin maps a self-signup to a vendor/manufacturer (or disables it).
     *  Mapping is the only thing that grants product/order visibility. */
    public static function reviewSignup(int $id,bool $approve,string $by,
            string $vendorName='',int $manufacturersId=0): array {
        global $db; self::ensureSchema();
        $sup=self::supplier($id);
        if (!$sup) return [false,'Supplier not found.'];
        if ((int)$sup['status']===3) return [false,'That account was rejected. Edit it to re-enable.'];
        if ($approve) {
            $db->Execute("UPDATE ".self::t('suppliers')." SET status=1,self_mapped=0,vendor_name='"
                .zen_db_input(trim($vendorName))."',manufacturers_id=".(int)$manufacturersId
                .",last_modified=NOW() WHERE supplier_id=".(int)$id);
            self::audit($by,'signup_mapped',$id,0,0,(string)$sup['company']
                .' mapped vendor='.(trim($vendorName)!==''?trim($vendorName):'(none)')
                .' manufacturer='.(int)$manufacturersId);
            if (function_exists('zen_mail')) {
                @zen_mail((string)($sup['contact_name']?:$sup['company']),(string)$sup['email'],
                    'Your products are now assigned',
                    "Good news — the store has assigned your company, ".(string)$sup['company']
                    .", in the supplier portal. Sign in with username ".(string)($sup['username']?:$sup['email'])
                    ." to see your products and orders.",
                    defined('STORE_NAME')?STORE_NAME:'Store',
                    defined('EMAIL_FROM')?EMAIL_FROM:(string)$sup['email'],[],'zenx_supplier_portal');
            }
            return [true,'Mapped — '.(string)$sup['company'].' can now see their assigned products/orders.'];
        }
        $db->Execute("UPDATE ".self::t('suppliers')." SET status=0,vendor_name='',manufacturers_id=0,last_modified=NOW() WHERE supplier_id=".(int)$id);
        self::audit($by,'signup_disabled',$id,0,0,(string)$sup['company']);
        return [true,'Disabled — '.(string)$sup['company'].' cannot sign in and sees nothing.'];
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

    /** Safe price-sheet types: extension => accepted MIME types. */
    public static function priceSheetTypes(): array {
        return [
            'pdf'  => ['application/pdf'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/octet-stream'],
            'xls'  => ['application/vnd.ms-excel','application/octet-stream','application/x-ole-storage'],
            'csv'  => ['text/csv','text/plain','application/csv','application/octet-stream'],
            'ods'  => ['application/vnd.oasis.opendocument.spreadsheet','application/zip','application/octet-stream'],
            'txt'  => ['text/plain'],
            'tsv'  => ['text/tab-separated-values','text/plain','application/octet-stream'],
            'md'   => ['text/markdown','text/plain','application/octet-stream'],
            'json' => ['application/json','text/plain','application/octet-stream'],
            'xlsm' => ['application/vnd.ms-excel.sheet.macroEnabled.12','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/octet-stream'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'zip'  => ['application/zip','application/octet-stream'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip','application/octet-stream'],
            'eml'  => ['message/rfc822','text/plain','application/octet-stream'],
        ];
    }
    public static function priceSheetDir(): string {
        $base = defined('DIR_FS_CATALOG') ? (string)DIR_FS_CATALOG : (string)getcwd() . '/';
        $dir = rtrim($base,'/') . '/images/zenx_supplier_price_sheets/';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        // Belt and braces: files also get random non-executable names, and
        // downloads only ever go through PHP after a login/permission check.
        if (is_dir($dir) && !file_exists($dir.'.htaccess')) {
            @file_put_contents($dir.'.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
        }
        if (is_dir($dir) && !file_exists($dir.'index.html')) @file_put_contents($dir.'index.html', '');
        if (is_dir($dir) && !file_exists($dir.'web.config')) {
            @file_put_contents($dir.'web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>");
        }
        return $dir;
    }
    /** Validate an uploaded price sheet. Returns [ok, message, ext, mime, size]. */
    public static function validatePriceSheet(array $file, int $maxMb): array {
        $maxMb = max(1, min(100, $maxMb));
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) return [false,'Choose a price sheet file first.','','',0];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)
            return [false,'That file is larger than the server allows.','','',0];
        if ($err !== UPLOAD_ERR_OK) return [false,'Upload failed (error '.$err.'). Please try again.','','',0];
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) return [false,'Upload failed. Please try again.','','',0];
        return self::validatePriceSheetFile($tmp, (string)($file['name'] ?? ''), $maxMb);
    }
    /** Type/size/signature check on a file already on disk (also unit-testable). */
    public static function validatePriceSheetFile(string $tmp, string $name, int $maxMb): array {
        $maxMb = max(1, min(100, $maxMb));
        $size = (int)@filesize($tmp);
        if ($size <= 0) return [false,'That file is empty.','','',0];
        if ($size > $maxMb * 1024 * 1024) return [false,'Price sheet must be '.$maxMb.' MB or smaller.','','',$size];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $types = self::priceSheetTypes();
        if (!isset($types[$ext]))
            return [false,'Only PDF, Excel, CSV/TSV, ODS, TXT/Markdown/JSON, JPG/PNG, ZIP, DOCX or EML price sheets are accepted.','','',$size];
        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) { $mime = (string)finfo_file($fi, $tmp); finfo_close($fi); }
        }
        if ($mime === '' && function_exists('mime_content_type')) $mime = (string)mime_content_type($tmp);
        if ($mime !== '' && !in_array($mime, $types[$ext], true))
            return [false,'That file does not look like a real .'.$ext.' file.','','',$size];
        // Magic-byte check so a renamed script/archive cannot slip through.
        $head = (string)file_get_contents($tmp, false, null, 0, 8192);
        $okMagic = match ($ext) {
            'pdf' => str_starts_with($head, '%PDF'),
            'xlsx','ods','xlsm','zip','docx' => str_starts_with($head, "PK\x03\x04"),
            'xls' => str_starts_with($head, "\xD0\xCF\x11\xE0"),
            'jpg','jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'csv','txt','tsv','md','json','eml' => strpos($head, "\0") === false && stripos($head, '<?php') === false
                && stripos($head, '<script') === false && stripos($head, '<html') === false,
            default => false,
        };
        if (!$okMagic) return [false,'That file does not look like a real .'.$ext.' file.','','',$size];
        return [true,'',$ext,$mime !== '' ? $mime : $types[$ext][0],$size];
    }
    public static function storePriceSheet(array $sup, array $file, string $title, string $note, string $effective): array {
        global $db; self::ensureSchema(); $set = self::settings();
        if (empty($set['allow_price_sheet_uploads'])) return [false,'Price sheet uploads are turned off.'];
        [$ok,$msg,$ext,$mime,$size] = self::validatePriceSheet($file, (int)$set['price_sheet_max_mb']);
        if (!$ok) return [false,$msg];
        $dir = self::priceSheetDir();
        if (!is_dir($dir) || !is_writable($dir)) return [false,'The store cannot save uploads right now. Please tell the store.'];
        $stored = bin2hex(random_bytes(16)) . '.dat';
        if (!move_uploaded_file((string)$file['tmp_name'], $dir.$stored))
            return [false,'Upload could not be saved. Please try again.'];
        @chmod($dir.$stored, 0644);
        $orig = substr(basename((string)($file['name'] ?? 'price-sheet.'.$ext)), 0, 255);
        $title = trim($title) !== '' ? substr(trim($title),0,190) : $orig;
        $eff = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($effective)) ? trim($effective) : null;
        $sha = (string)hash_file('sha256', $dir.$stored);
        $db->Execute("INSERT INTO ".self::t('price_sheets')
          ." (supplier_id,title,original_name,stored_name,extension,mime_type,file_size,sha256,effective_date,note,status,supplier_visible,is_current,source,archive_folder,uploaded_by,date_added) VALUES ("
          .(int)$sup['supplier_id'].",'".zen_db_input($title)."','".zen_db_input($orig)."','".zen_db_input($stored)
          ."','".zen_db_input($ext)."','".zen_db_input($mime)."',".$size.",'".zen_db_input($sha)."',"
          .($eff ? "'".zen_db_input($eff)."'" : 'NULL').",'".zen_db_input($note)."','pending',1,0,'supplier',''"
          .",'".zen_db_input((string)$sup['email'])."',NOW())");
        $id = (int)$db->insert_ID();
        self::audit((string)$sup['email'],'price_sheet_uploaded',(int)$sup['supplier_id'],0,0,$orig.' ('.$size.' bytes)');
        if (!empty($set['notify_admin_price_sheet'])) {
            $to = trim((string)$set['admin_email']);
            if ($to === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) $to = STORE_OWNER_EMAIL_ADDRESS;
            if ($to !== '' && function_exists('zen_mail')) {
                @zen_mail('Store owner',$to,'Supplier price sheet waiting review',
                    ($sup['company'] ?: $sup['email']).' uploaded a price sheet: '.$title.' ('.$orig.')'
                    .($eff ? "\nEffective: ".$eff : '')
                    ."\nReview/download in Admin > Tools > zenX Supplier Portal > Price Sheets.",
                    defined('STORE_NAME')?STORE_NAME:'Store',
                    defined('EMAIL_FROM')?EMAIL_FROM:$to,[],'zenx_supplier_portal');
            }
        }
        return [true,'Price sheet uploaded. The store will review it — nothing changes automatically.'];
    }
    /** Admin archive upload: keep a list on file for a supplier (or an
     *  unassigned archive folder), optionally marking it current and
     *  supplier-visible. Historical rows stay admin-only. */
    public static function storeAdminPriceSheet(int $supplierId, array $file, string $title,
        string $note, string $effective, bool $current, string $archiveFolder, string $by): array {
        global $db; self::ensureSchema();
        [$ok,$msg,$ext,$mime,$size] = self::validatePriceSheet($file, 100);
        if (!$ok) return [false,$msg];
        $dir = self::priceSheetDir();
        if (!is_dir($dir) || !is_writable($dir)) return [false,'The store cannot save uploads right now.'];
        $stored = bin2hex(random_bytes(16)) . '.dat';
        if (!move_uploaded_file((string)$file['tmp_name'], $dir.$stored))
            return [false,'Upload could not be saved. Please try again.'];
        @chmod($dir.$stored, 0644);
        $orig = substr(basename((string)($file['name'] ?? 'price-sheet.'.$ext)), 0, 255);
        $title = trim($title) !== '' ? substr(trim($title),0,190) : $orig;
        $eff = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($effective)) ? trim($effective) : null;
        $sha = (string)hash_file('sha256', $dir.$stored);
        $db->Execute("INSERT INTO ".self::t('price_sheets')
          ." (supplier_id,title,original_name,stored_name,extension,mime_type,file_size,sha256,effective_date,note,status,supplier_visible,is_current,source,archive_folder,uploaded_by,date_added) VALUES ("
          .(int)$supplierId.",'".zen_db_input($title)."','".zen_db_input($orig)."','".zen_db_input($stored)
          ."','".zen_db_input($ext)."','".zen_db_input($mime)."',".$size.",'".zen_db_input($sha)."',"
          .($eff ? "'".zen_db_input($eff)."'" : 'NULL').",'".zen_db_input($note)."','archived',"
          .($current ? '1,1' : '0,0').",'admin_archive','".zen_db_input(substr($archiveFolder,0,128))."'"
          .",'".zen_db_input($by)."',NOW())");
        $id = (int)$db->insert_ID();
        self::audit($by,'price_sheet_admin_uploaded',$supplierId,0,0,$orig.' ('.$size.' bytes)'.($current?' [current]':''));
        return [true,'Price list archived'.($current ? ' and marked current for the supplier.' : ' (admin-only history).')];
    }
    public static function setPriceSheetVisibility(int $id, bool $visible, bool $current, string $by): array {
        global $db; self::ensureSchema();
        $row = self::priceSheet($id);
        if (!$row) return [false,'Price sheet not found.'];
        if ($current) $visible = true;
        $db->Execute("UPDATE ".self::t('price_sheets')." SET supplier_visible=".($visible?1:0)
            .",is_current=".($current?1:0)." WHERE sheet_id=".(int)$id);
        self::audit($by,'price_sheet_visibility',(int)$row['supplier_id'],0,0,
            (string)$row['original_name'].' visible='.($visible?'1':'0').' current='.($current?'1':'0'));
        return [true,'Price list visibility saved.'];
    }
    public static function assignPriceSheetSupplier(int $id, int $supplierId, string $by): array {
        global $db; self::ensureSchema();
        $row = self::priceSheet($id);
        if (!$row) return [false,'Price sheet not found.'];
        $db->Execute("UPDATE ".self::t('price_sheets')." SET supplier_id=".(int)$supplierId
            ." WHERE sheet_id=".(int)$id);
        self::audit($by,'price_sheet_assigned',$supplierId,0,0,(string)$row['original_name']);
        return [true,'Price list assigned.'];
    }
    private static function priceSheetWhere(int $supplierId, string $search, bool $supplierVisibleOnly): string {
        $conds=[];
        if ($supplierId > 0) $conds[]='ps.supplier_id='.(int)$supplierId;
        if ($supplierVisibleOnly) $conds[]='ps.supplier_visible=1';
        if (trim($search) !== '') {
            // Escape LIKE wildcards so % and _ in a search match literally.
            $q=zen_db_input(addcslashes(trim($search), '\\%_'));
            $conds[]="(ps.title LIKE '%$q%' OR ps.original_name LIKE '%$q%' OR ps.archive_folder LIKE '%$q%' OR s.company LIKE '%$q%')";
        }
        return $conds ? 'WHERE '.implode(' AND ',$conds) : '';
    }
    public static function priceSheetsCount(int $supplierId = 0, string $search = '', bool $supplierVisibleOnly = false): int {
        global $db; self::ensureSchema();
        $w = self::priceSheetWhere($supplierId, $search, $supplierVisibleOnly);
        $r = $db->Execute("SELECT COUNT(*) c FROM ".self::t('price_sheets')." ps "
            ."LEFT JOIN ".self::t('suppliers')." s ON s.supplier_id=ps.supplier_id $w");
        return $r->EOF ? 0 : (int)$r->fields['c'];
    }
    public static function priceSheets(int $supplierId = 0, int $limit = 200, int $offset = 0, string $search = '', bool $supplierVisibleOnly = false): array {
        global $db; self::ensureSchema(); $limit = max(1,min(1000,$limit)); $offset=max(0,$offset);
        $w = self::priceSheetWhere($supplierId, $search, $supplierVisibleOnly);
        $r = $db->Execute("SELECT ps.*,s.company,s.email FROM ".self::t('price_sheets')." ps "
            ."LEFT JOIN ".self::t('suppliers')." s ON s.supplier_id=ps.supplier_id $w "
            ."ORDER BY ps.is_current DESC, (ps.status='pending') DESC, ps.archive_folder, ps.sheet_id DESC LIMIT $limit OFFSET $offset");
        $out=[]; while(!$r->EOF){$out[]=$r->fields;$r->MoveNext();} return $out;
    }
    public static function priceSheet(int $id): ?array {
        global $db; self::ensureSchema();
        $r = $db->Execute("SELECT ps.*,s.company,s.email FROM ".self::t('price_sheets')." ps "
            ."LEFT JOIN ".self::t('suppliers')." s ON s.supplier_id=ps.supplier_id WHERE ps.sheet_id=".(int)$id." LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }
    public static function reviewPriceSheet(int $id, string $status, string $by, string $note=''): array {
        global $db; self::ensureSchema();
        if (!in_array($status,['pending','reviewed','rejected','archived'],true)) return [false,'Unknown status.'];
        $row = self::priceSheet($id);
        if (!$row) return [false,'Price sheet not found.'];
        $db->Execute("UPDATE ".self::t('price_sheets')." SET status='".zen_db_input($status)
            ."',reviewed_by='".zen_db_input($by)."',review_note='".zen_db_input($note)
            ."',date_reviewed=NOW() WHERE sheet_id=".(int)$id);
        self::audit($by,'price_sheet_'.$status,(int)$row['supplier_id'],0,0,(string)$row['original_name']);
        return [true,'Price sheet marked '.$status.'.'];
    }
    public static function deletePriceSheet(int $id, string $by): array {
        global $db; self::ensureSchema();
        $row = self::priceSheet($id);
        if (!$row) return [false,'Price sheet not found.'];
        $path = self::priceSheetDir() . basename((string)$row['stored_name']);
        if (is_file($path)) @unlink($path);
        $db->Execute("DELETE FROM ".self::t('price_sheets')." WHERE sheet_id=".(int)$id);
        self::audit($by,'price_sheet_deleted',(int)$row['supplier_id'],0,0,(string)$row['original_name']);
        return [true,'Price sheet deleted.'];
    }
    /** Stream a price sheet as a download. Caller must check permission first. */
    public static function sendPriceSheetDownload(array $row): void {
        $path = self::priceSheetDir() . basename((string)$row['stored_name']);
        if (!is_file($path)) { http_response_code(404); echo 'File not found.'; exit; }
        $name = preg_replace('/[^\w.\- ]+/', '_', basename((string)$row['original_name']));
        if ($name === '' || $name === '.' ) $name = 'price-sheet.' . (string)$row['extension'];
        $mime = (string)($row['mime_type'] ?? 'application/octet-stream');
        if (!in_array($mime, array_merge(...array_values(self::priceSheetTypes())), true)) $mime = 'application/octet-stream';
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="'.$name.'"');
        header('Content-Length: '.filesize($path));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
