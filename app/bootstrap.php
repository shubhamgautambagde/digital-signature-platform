<?php
declare(strict_types=1);
/* 037 Digital Signature Platform — simple electronic signature workflow.
   IMPORTANT: NOT a legally certified DSC / Aadhaar eSign / qualified e-signature.
   No licensed e-sign provider is connected. See README legal-status section.
   Production = MySQL via config/config.php. No config => SQLite DEMO fallback. */
define('APP_ROOT', dirname(__DIR__));
define('CONSENT_VERSION', 'v1-2026');
define('CONSENT_TEXT', 'I agree to sign this document electronically, I confirm I have reviewed it, and I understand this is a simple electronic signature with an audit trail — not a certified Digital Signature Certificate (DSC), Aadhaar eSign, or qualified e-signature.');

function app_config(): array {
    static $cfg=null; if($cfg!==null) return $cfg;
    $d=['app_name'=>'SignTrail','driver'=>'sqlite','sqlite_path'=>APP_ROOT.'/storage/demo.sqlite',
      'db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'','db_user'=>'','db_pass'=>'','demo_mode'=>true,'base_url'=>'',
      'mail_from'=>'','esign_provider'=>'']; // empty = NOT connected (no DSC/Aadhaar eSign)
    $f=APP_ROOT.'/config/config.php';
    if(is_file($f)){ $l=require $f; if(is_array($l)) $d=array_merge($d,$l);
        if(($d['driver']??'')==='mysql') $d['demo_mode']=(bool)($l['demo_mode']??false); }
    if(getenv('APP_SQLITE_PATH')){ $d['driver']='sqlite'; $d['sqlite_path']=getenv('APP_SQLITE_PATH'); $d['demo_mode']=true; }
    if(getenv('APP_STORAGE_PRIVATE')) $d['storage_private']=getenv('APP_STORAGE_PRIVATE');
    return $cfg=$d;
}
function cfg(string $k,$def=null){ $c=app_config(); return $c[$k]??$def; }
function is_demo(): bool { return (bool)cfg('demo_mode',true); }
function storage_dir(): string { $d=(string)cfg('storage_private',APP_ROOT.'/storage/private'); if(!is_dir($d)) mkdir($d,0775,true); return $d; }
function db(): PDO {
    static $pdo=null; if($pdo) return $pdo; $c=app_config();
    if(($c['driver']??'sqlite')==='mysql'){
        $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$c['db_host'],(int)$c['db_port'],$c['db_name']),$c['db_user'],$c['db_pass']);
    } else { $dir=dirname((string)$c['sqlite_path']); if(!is_dir($dir)) mkdir($dir,0775,true);
        $pdo=new PDO('sqlite:'.$c['sqlite_path']); $pdo->exec('PRAGMA foreign_keys=ON'); }
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    create_tables($pdo); return $pdo;
}
function driver(PDO $p): string { return (string)$p->getAttribute(PDO::ATTR_DRIVER_NAME); }
function create_tables(PDO $pdo): void {
    $my=driver($pdo)==='mysql'; $id=$my?'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng=$my?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $t=[
    "users(id $id,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,is_admin INT NOT NULL DEFAULT 0,is_active INT NOT NULL DEFAULT 1,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "password_resets(id $id,user_id INT NOT NULL,token_hash VARCHAR(64) NOT NULL,expires_at VARCHAR(19) NOT NULL,used_at VARCHAR(19) NULL,created_at VARCHAR(19) NOT NULL)",
    "login_attempts(id $id,email VARCHAR(190) NOT NULL,ip_hash VARCHAR(64) NOT NULL DEFAULT '',success INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL)",
    "audit_logs(id $id,actor_id INT NULL,action VARCHAR(80) NOT NULL,detail VARCHAR(255) NOT NULL DEFAULT '',created_at VARCHAR(19) NOT NULL)",
    "envelopes(id $id,owner_id INT NOT NULL,public_id VARCHAR(32) NOT NULL UNIQUE,title VARCHAR(200) NOT NULL,message TEXT NOT NULL,doc_original_name VARCHAR(255) NOT NULL,doc_stored_name VARCHAR(120) NOT NULL,doc_mime VARCHAR(100) NOT NULL,doc_size INT NOT NULL,doc_hash VARCHAR(64) NOT NULL,order_mode VARCHAR(20) NOT NULL DEFAULT 'parallel',status VARCHAR(20) NOT NULL DEFAULT 'sent',reminder_note VARCHAR(255) NOT NULL DEFAULT '',expires_at VARCHAR(19) NOT NULL,completed_at VARCHAR(19) NULL,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "signers(id $id,envelope_id INT NOT NULL,position INT NOT NULL,name VARCHAR(160) NOT NULL,email VARCHAR(190) NOT NULL,token_hash VARCHAR(64) NOT NULL,token_expires_at VARCHAR(19) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'pending',placement_note VARCHAR(255) NOT NULL DEFAULT '',consent_text TEXT NULL,consent_version VARCHAR(30) NULL,consent_at VARCHAR(19) NULL,typed_name VARCHAR(160) NULL,signature_stored_name VARCHAR(120) NULL,signature_mime VARCHAR(100) NULL,signed_at VARCHAR(19) NULL,viewed_at VARCHAR(19) NULL,decline_reason VARCHAR(500) NULL,ip_hash VARCHAR(64) NULL,user_agent VARCHAR(500) NULL,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "signing_events(id $id,envelope_id INT NOT NULL,signer_id INT NULL,event_type VARCHAR(30) NOT NULL,detail VARCHAR(500) NOT NULL DEFAULT '',actor_label VARCHAR(190) NOT NULL DEFAULT '',ip_hash VARCHAR(64) NOT NULL DEFAULT '',user_agent VARCHAR(500) NOT NULL DEFAULT '',prev_hash VARCHAR(64) NOT NULL,event_hash VARCHAR(64) NOT NULL,created_at VARCHAR(19) NOT NULL)",
    "settings(id $id,skey VARCHAR(80) NOT NULL UNIQUE,svalue TEXT NOT NULL)",
    ];
    foreach($t as $s) $pdo->exec("CREATE TABLE IF NOT EXISTS $s$eng");
    foreach([['idx_env_owner','envelopes','owner_id,status'],['idx_signers_env','signers','envelope_id,position'],['idx_signers_token','signers','token_hash'],['idx_events_env','signing_events','envelope_id,id'],['idx_audit_created','audit_logs','created_at']] as [$n,$tb,$cols]){
        if($my){ $q=$pdo->prepare("SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?"); $q->execute([$n]); if(!(int)$q->fetch()['c']) $pdo->exec("CREATE INDEX $n ON $tb($cols)"); }
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}
function now(): string { return gmdate('Y-m-d H:i:s'); }
function e($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function q(string $sql,array $a=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($a); return $s; }
function one(string $sql,array $a=[]): ?array { $r=q($sql,$a)->fetch(); return $r?:null; }
function all_rows(string $sql,array $a=[]): array { return q($sql,$a)->fetchAll(); }
function audit(?int $actor,string $action,string $detail=''): void { try{ q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)',[$actor,$action,mb_substr($detail,0,255),now()]); }catch(Throwable){} }
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR']??'127.0.0.1'); }
function ip_hash(?string $ip=null): string { return hash('sha256','ip:'.($ip??client_ip())); } // hashed IP only; see README privacy
function user_agent(): string { return mb_substr((string)($_SERVER['HTTP_USER_AGENT']??'cli'),0,500); }

function start_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE) return;
    $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    session_name('signtrail_sess'); session_start();
}
function csrf_token(): string { start_session(); if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf_token()).'">'; }
function csrf_ok(): bool { start_session(); return isset($_POST['_csrf'],$_SESSION['csrf'])&&hash_equals((string)$_SESSION['csrf'],(string)$_POST['_csrf']); }
function flash(string $m,string $type='ok'): void { start_session(); $_SESSION['flash'][]=[$type,$m]; }
function flashes(): array { start_session(); $f=$_SESSION['flash']??[]; unset($_SESSION['flash']); return $f; }
function current_user(): ?array { start_session(); if(empty($_SESSION['uid'])) return null;
    $u=one('SELECT * FROM users WHERE id=? AND is_active=1',[(int)$_SESSION['uid']]); return $u?:null; }
function require_login(): array { $u=current_user(); if(!$u){ header('Location: ?r=login'); exit; } return $u; }
function login_rate_limited(string $email): bool {
    $since=gmdate('Y-m-d H:i:s',time()-900);
    $r=one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>=?',[$email,$since]);
    return (int)($r['c']??0)>=8;
}
function register_user(string $name,string $email,string $pass): array {
    $name=trim($name); $email=strtolower(trim($email));
    if(mb_strlen($name)<2) return [false,'Name is too short.'];
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) return [false,'Enter a valid email.'];
    if(strlen($pass)<8) return [false,'Password must be at least 8 characters.'];
    if(one('SELECT id FROM users WHERE email=?',[$email])) return [false,'An account with this email already exists.'];
    $first=(int)(one('SELECT COUNT(*) c FROM users')['c']??0)===0;
    q('INSERT INTO users(name,email,password_hash,is_admin,created_at,updated_at) VALUES(?,?,?,?,?,?)',
      [$name,$email,password_hash($pass,PASSWORD_DEFAULT),$first?1:0,now(),now()]);
    $id=(int)db()->lastInsertId(); audit($id,'user.register',$email);
    return [true,one('SELECT * FROM users WHERE id=?',[$id])];
}
function attempt_login(string $email,string $pass): array {
    $email=strtolower(trim($email));
    if(login_rate_limited($email)) return [false,'Too many failed attempts. Try again in 15 minutes.'];
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    $ok=$u&&(int)$u['is_active']===1&&password_verify($pass,(string)$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip_hash,success,created_at) VALUES(?,?,?,?)',[$email,ip_hash(),$ok?1:0,now()]);
    if(!$ok) return [false,'Invalid email or password.'];
    return [true,$u];
}

/* ---------- envelopes / signing domain ---------- */
const DOC_MIMES=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg','text/plain'=>'txt'];
function validate_document(string $tmp,string $original): array {
    if(!is_file($tmp)) return [false,'Document file missing.'];
    $size=filesize($tmp); if($size===false||$size===0) return [false,'Document is empty.'];
    if($size>10*1024*1024) return [false,'Document must be 10 MB or smaller.'];
    $mime=(string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    // text files sometimes detected with charset variants
    if(str_starts_with($mime,'text/')) $mime='text/plain';
    if(!isset(DOC_MIMES[$mime])) return [false,'Only PDF, PNG, JPG or plain-text documents are allowed (detected: '.$mime.').'];
    $head=(string)file_get_contents($tmp,false,null,0,8192);
    if($mime==='application/pdf'&&!str_starts_with($head,'%PDF-')) return [false,'File is not a valid PDF.'];
    if($mime==='text/plain'&&(str_contains($head,"\0")||!mb_check_encoding($head,'UTF-8'))) return [false,'Text document contains binary data.'];
    if(str_starts_with($mime,'image/')&&@getimagesize($tmp)===false) return [false,'Image document is not valid.'];
    return [true,['mime'=>$mime,'ext'=>DOC_MIMES[$mime],'size'=>(int)$size,'original'=>mb_substr(basename($original),0,255)]];
}
/** Create envelope from a file on disk. $signers: [['name'=>,'email'=>,'placement'=>],...]
    Returns [true, envelope, [signerId=>plainToken]] or [false,error]. Plain tokens shown once; only hashes stored. */
function create_envelope(int $ownerId,string $title,string $message,string $srcPath,string $originalName,array $signers,string $orderMode='parallel',int $expiryDays=14,string $reminder=''): array {
    $title=trim($title); if($title==='') return [false,'Title is required.'];
    if(!in_array($orderMode,['parallel','sequential'],true)) return [false,'Invalid signing order.'];
    $expiryDays=max(1,min(90,$expiryDays));
    $clean=[];
    foreach($signers as $s){ $n=trim((string)($s['name']??'')); $em=strtolower(trim((string)($s['email']??'')));
        if($n===''&&$em==='') continue;
        if($n===''||!filter_var($em,FILTER_VALIDATE_EMAIL)) return [false,'Each signer needs a name and a valid email label.'];
        $clean[]=['name'=>$n,'email'=>$em,'placement'=>mb_substr(trim((string)($s['placement']??'')),0,255)]; }
    if(!$clean) return [false,'Add at least one signer.'];
    if(count($clean)>20) return [false,'Maximum 20 signers per envelope.'];
    [$ok,$info]=validate_document($srcPath,$originalName); if(!$ok) return [false,$info];
    $hash=hash_file('sha256',$srcPath);
    $stored=bin2hex(random_bytes(16)).'.'.$info['ext'];
    if(!copy($srcPath,storage_dir().'/'.$stored)) return [false,'Could not store document.'];
    $publicId='ENV-'.strtoupper(bin2hex(random_bytes(5)));
    $expires=gmdate('Y-m-d H:i:s',time()+$expiryDays*86400);
    db()->beginTransaction();
    try{
        q('INSERT INTO envelopes(owner_id,public_id,title,message,doc_original_name,doc_stored_name,doc_mime,doc_size,doc_hash,order_mode,status,reminder_note,expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$ownerId,$publicId,$title,$message,$info['original'],$stored,$info['mime'],$info['size'],$hash,$orderMode,'sent',mb_substr($reminder,0,255),$expires,now(),now()]);
        $envId=(int)db()->lastInsertId(); $tokens=[];
        foreach($clean as $i=>$s){ $tok=bin2hex(random_bytes(32));
            q('INSERT INTO signers(envelope_id,position,name,email,token_hash,token_expires_at,status,placement_note,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
              [$envId,$i+1,$s['name'],$s['email'],hash('sha256',$tok),$expires,'pending',$s['placement'],now(),now()]);
            $tokens[(int)db()->lastInsertId()]=$tok; }
        $env=one('SELECT * FROM envelopes WHERE id=?',[$envId]);
        record_event($env,null,'created','Envelope created; document SHA-256 '.$hash,'sender');
        foreach($clean as $s) record_event($env,null,'invited','Invite link generated for '.$s['name'].' <'.$s['email'].'> (email NOT connected; sender copies link)','sender');
        db()->commit();
    }catch(Throwable $ex){ db()->rollBack(); @unlink(storage_dir().'/'.$stored); throw $ex; }
    audit($ownerId,'envelope.create',$publicId);
    return [true,one('SELECT * FROM envelopes WHERE id=?',[$envId]),$tokens];
}
function event_hash(array $env,?int $signerId,string $type,string $detail,string $prev,string $created): string {
    return hash('sha256',implode('|',[$prev,(string)$env['public_id'],(string)$env['doc_hash'],$type,$detail,(string)($signerId??''),$created]));
}
function record_event(array $env,?int $signerId,string $type,string $detail,string $actor=''): array {
    $last=one('SELECT * FROM signing_events WHERE envelope_id=? ORDER BY id DESC LIMIT 1',[(int)$env['id']]);
    $prev=$last?(string)$last['event_hash']:(string)$env['doc_hash']; // genesis = document hash
    $created=now(); $detail=mb_substr($detail,0,500);
    $h=event_hash($env,$signerId,$type,$detail,$prev,$created);
    q('INSERT INTO signing_events(envelope_id,signer_id,event_type,detail,actor_label,ip_hash,user_agent,prev_hash,event_hash,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
      [(int)$env['id'],$signerId,$type,$detail,mb_substr($actor,0,190),ip_hash(),user_agent(),$prev,$h,$created]);
    return one('SELECT * FROM signing_events WHERE id=?',[(int)db()->lastInsertId()]);
}
function verify_chain(int $envId): array {
    $env=one('SELECT * FROM envelopes WHERE id=?',[$envId]); if(!$env) return [false,'Envelope not found.',0];
    $events=all_rows('SELECT * FROM signing_events WHERE envelope_id=? ORDER BY id ASC',[$envId]);
    $prev=(string)$env['doc_hash'];
    foreach($events as $ev){
        if(!hash_equals($prev,(string)$ev['prev_hash'])) return [false,'Chain broken before event #'.$ev['id'].' ('.$ev['event_type'].').',count($events)];
        $calc=event_hash($env,$ev['signer_id']!==null?(int)$ev['signer_id']:null,(string)$ev['event_type'],(string)$ev['detail'],$prev,(string)$ev['created_at']);
        if(!hash_equals($calc,(string)$ev['event_hash'])) return [false,'Event #'.$ev['id'].' ('.$ev['event_type'].') hash mismatch — record may have been tampered with.',count($events)];
        $prev=(string)$ev['event_hash'];
    }
    // also re-hash stored document if present
    $path=storage_dir().'/'.$env['doc_stored_name'];
    if(is_file($path)&&!hash_equals((string)$env['doc_hash'],(string)hash_file('sha256',$path)))
        return [false,'Stored document no longer matches its recorded SHA-256.',count($events)];
    return [true,'Audit chain and document hash verified ('.count($events).' events).',count($events)];
}
function signer_by_token(string $token): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/',$token)) return null;
    $s=one('SELECT s.*,e.public_id,e.title AS env_title,e.message AS env_message,e.status AS env_status,e.order_mode,e.expires_at AS env_expires,e.doc_hash,e.doc_mime,e.doc_original_name,e.owner_id FROM signers s JOIN envelopes e ON e.id=s.envelope_id WHERE s.token_hash=?',[hash('sha256',$token)]);
    return $s?:null;
}
function maybe_expire(array $env): array {
    if($env['status']==='sent'&&strtotime((string)$env['expires_at'])<time()){
        q("UPDATE envelopes SET status='expired',updated_at=? WHERE id=? AND status='sent'",[now(),(int)$env['id']]);
        $env['status']='expired'; record_event($env,null,'expired','Envelope expired at '.$env['expires_at'].' UTC','system');
    }
    return $env;
}
function expire_due_envelopes(): int {
    $rows=all_rows("SELECT * FROM envelopes WHERE status='sent' AND expires_at<?",[now()]); $n=0;
    foreach($rows as $r){ maybe_expire($r); $n++; } return $n;
}
/** Returns [bool canSign, string reason]. Enforces status, expiry, single-use, sequential order. */
function signer_can_sign(array $signer): array {
    $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$signer['envelope_id']]);
    if(!$env) return [false,'Envelope not found.'];
    $env=maybe_expire($env);
    if($signer['status']==='signed') return [false,'This invite has already been used to sign (single-use).'];
    if($signer['status']==='declined') return [false,'You declined this request.'];
    if(strtotime((string)$signer['token_expires_at'])<time()) return [false,'This invite link has expired.'];
    if($env['status']==='voided') return [false,'The sender voided this envelope.'];
    if($env['status']==='expired') return [false,'This envelope has expired.'];
    if($env['status']==='declined') return [false,'This envelope was declined.'];
    if($env['status']==='completed') return [false,'This envelope is already completed.'];
    if($env['order_mode']==='sequential'){
        $earlier=one("SELECT COUNT(*) c FROM signers WHERE envelope_id=? AND position<? AND status<>'signed'",[(int)$env['id'],(int)$signer['position']]);
        if((int)$earlier['c']>0) return [false,'Sequential signing: an earlier signer must sign first.'];
    }
    return [true,''];
}
function names_match(string $a,string $b): bool {
    $norm=fn($s)=>preg_replace('/[^a-z0-9]+/',' ',strtolower(trim($s)));
    $na=trim((string)$norm($a)); $nb=trim((string)$norm($b));
    if($na===''||$nb==='') return false;
    if($na===$nb) return true;
    // match-ish: same first+last token
    $ta=explode(' ',$na); $tb=explode(' ',$nb);
    return $ta[0]===$tb[0]&&end($ta)===end($tb);
}
/** Sign. $sigBytes = JPEG/PNG bytes. Returns [true, envelope] or [false,error]. */
function sign_envelope(array $signer,bool $consent,string $typedName,string $sigBytes): array {
    [$can,$why]=signer_can_sign($signer); if(!$can) return [false,$why];
    if(!$consent) return [false,'Affirmative consent is required.'];
    if(!names_match($typedName,(string)$signer['name'])) return [false,'Typed full name must match the invited signer name ('.$signer['name'].').'];
    if(strlen($sigBytes)<100||strlen($sigBytes)>2*1024*1024) return [false,'Signature image is missing or too large (max 2 MB).'];
    $info=@getimagesizefromstring($sigBytes);
    if(!$info||!in_array($info['mime'],['image/jpeg','image/png'],true)) return [false,'Signature must be a JPEG or PNG image.'];
    $ext=$info['mime']==='image/jpeg'?'jpg':'png';
    $stored='sig-'.bin2hex(random_bytes(16)).'.'.$ext;
    if(file_put_contents(storage_dir().'/'.$stored,$sigBytes)===false) return [false,'Could not store signature.'];
    $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$signer['envelope_id']]);
    db()->beginTransaction();
    try{
        // re-check inside txn for double-sign race (status guard in UPDATE)
        $st=q("UPDATE signers SET status='signed',consent_text=?,consent_version=?,consent_at=?,typed_name=?,signature_stored_name=?,signature_mime=?,signed_at=?,ip_hash=?,user_agent=?,updated_at=? WHERE id=? AND status IN ('pending','viewed')",
          [CONSENT_TEXT,CONSENT_VERSION,now(),trim($typedName),$stored,$info['mime'],now(),ip_hash(),user_agent(),now(),(int)$signer['id']]);
        if($st->rowCount()!==1){ db()->rollBack(); @unlink(storage_dir().'/'.$stored); return [false,'This invite has already been used.']; }
        record_event($env,(int)$signer['id'],'consented','Consent '.CONSENT_VERSION.' accepted by '.$signer['name'],$signer['email']);
        record_event($env,(int)$signer['id'],'signed','Signed by '.$signer['name'].' (typed: '.trim($typedName).'); signature SHA-256 '.hash('sha256',$sigBytes),$signer['email']);
        $left=(int)one("SELECT COUNT(*) c FROM signers WHERE envelope_id=? AND status<>'signed'",[(int)$env['id']])['c'];
        if($left===0){ q("UPDATE envelopes SET status='completed',completed_at=?,updated_at=? WHERE id=?",[now(),now(),(int)$env['id']]);
            $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$env['id']]);
            record_event($env,null,'completed','All signers signed; completion certificate available','system'); }
        db()->commit();
    }catch(Throwable $ex){ db()->rollBack(); throw $ex; }
    return [true,one('SELECT * FROM envelopes WHERE id=?',[(int)$env['id']])];
}
function decline_envelope(array $signer,string $reason): array {
    [$can,$why]=signer_can_sign($signer); if(!$can) return [false,$why];
    $reason=trim($reason); if($reason==='') return [false,'Give a reason for declining.'];
    $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$signer['envelope_id']]);
    q("UPDATE signers SET status='declined',decline_reason=?,ip_hash=?,user_agent=?,updated_at=? WHERE id=?",[mb_substr($reason,0,500),ip_hash(),user_agent(),now(),(int)$signer['id']]);
    q("UPDATE envelopes SET status='declined',updated_at=? WHERE id=? AND status='sent'",[now(),(int)$env['id']]);
    record_event($env,(int)$signer['id'],'declined','Declined by '.$signer['name'].': '.mb_substr($reason,0,300),$signer['email']);
    return [true,'Declined.'];
}
function void_envelope(int $ownerId,int $envId): array {
    $env=one('SELECT * FROM envelopes WHERE id=? AND owner_id=?',[$envId,$ownerId]);
    if(!$env) return [false,'Envelope not found.'];
    if($env['status']==='completed') return [false,'Completed envelopes cannot be voided.'];
    if(in_array($env['status'],['voided','expired','declined'],true)) return [false,'Envelope is already '.$env['status'].'.'];
    q("UPDATE envelopes SET status='voided',updated_at=? WHERE id=?",[now(),$envId]);
    record_event($env,null,'voided','Voided (revoked) by sender','sender'); audit($ownerId,'envelope.void',$env['public_id']);
    return [true,'Voided.'];
}
function regenerate_invite(int $ownerId,int $signerId): array {
    $s=one('SELECT s.* FROM signers s JOIN envelopes e ON e.id=s.envelope_id WHERE s.id=? AND e.owner_id=?',[$signerId,$ownerId]);
    if(!$s) return [false,'Signer not found.'];
    if($s['status']==='signed') return [false,'Signer already signed; invite cannot be regenerated.'];
    $env=maybe_expire(one('SELECT * FROM envelopes WHERE id=?',[(int)$s['envelope_id']]));
    if($env['status']!=='sent') return [false,'Envelope is '.$env['status'].'.'];
    $tok=bin2hex(random_bytes(32));
    q('UPDATE signers SET token_hash=?,token_expires_at=?,updated_at=? WHERE id=?',[hash('sha256',$tok),$env['expires_at'],now(),$signerId]);
    record_event($env,$signerId,'invited','Invite link regenerated for '.$s['name'].' (email NOT connected; sender copies link)','sender');
    return [true,$tok];
}
function mark_viewed(array $signer): void {
    if($signer['status']==='pending'){
        q("UPDATE signers SET status='viewed',viewed_at=?,updated_at=? WHERE id=?",[now(),now(),(int)$signer['id']]);
        $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$signer['envelope_id']]);
        if($env&&$env['status']==='sent') record_event($env,(int)$signer['id'],'viewed','Document viewed by '.$signer['name'],$signer['email']);
    }
}

/* ---------- completion certificate PDF (pure PHP) + ZIP package ---------- */
function pdf_escape(string $s): string { return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s); }
function certificate_lines(array $env,array $signers,array $events): array {
    $L=[]; $L[]='COMPLETION CERTIFICATE — SIMPLE ELECTRONIC SIGNATURE';
    $L[]='NOT a certified DSC / Aadhaar eSign / qualified e-signature. No licensed';
    $L[]='e-sign provider was connected. Original document pages are NOT';
    $L[]='cryptographically signed or embedded; this certificate + audit trail';
    $L[]='accompany the original file in the signed package (ZIP).';
    $L[]=''; $L[]='Envelope: '.$env['public_id'].'   Status: '.$env['status'];
    $L[]='Title: '.$env['title'];
    $L[]='Document: '.$env['doc_original_name'].' ('.$env['doc_mime'].', '.$env['doc_size'].' bytes)';
    $L[]='Document SHA-256: '.$env['doc_hash'];
    $L[]='Created (UTC): '.$env['created_at'].'   Completed (UTC): '.($env['completed_at']??'-');
    $L[]='Signing order: '.$env['order_mode'].'   Expires (UTC): '.$env['expires_at'];
    $L[]=''; $L[]='SIGNERS';
    foreach($signers as $s){ $L[]='#'.$s['position'].' '.$s['name'].' <'.$s['email'].'> — '.$s['status'];
        if($s['signed_at']) $L[]='   Signed (UTC): '.$s['signed_at'].'  Typed name: '.$s['typed_name'];
        if($s['consent_at']) $L[]='   Consent: '.($s['consent_version']??'').' at '.$s['consent_at'].' UTC';
        if($s['placement_note']) $L[]='   Placement note: '.$s['placement_note'];
        if($s['decline_reason']) $L[]='   Decline reason: '.$s['decline_reason']; }
    $L[]=''; $L[]='CONSENT TEXT ('.CONSENT_VERSION.')';
    foreach(explode("\n",wordwrap(CONSENT_TEXT,92)) as $w) $L[]=$w;
    $L[]=''; $L[]='AUDIT TRAIL (hash-chained; genesis = document SHA-256)';
    foreach($events as $ev){ $L[]=$ev['created_at'].' UTC  '.$ev['event_type'].'  '.$ev['detail'];
        $L[]='   event_hash: '.$ev['event_hash']; }
    [$ok,$msg]=verify_chain((int)$env['id']);
    $L[]=''; $L[]='Chain verification at certificate generation: '.($ok?'OK':'FAILED').' — '.$msg;
    $L[]='IP addresses are stored only as SHA-256 hashes (privacy); user-agent recorded.';
    return $L;
}
function build_certificate_pdf(array $env): string {
    $signers=all_rows('SELECT * FROM signers WHERE envelope_id=? ORDER BY position',[(int)$env['id']]);
    $events=all_rows('SELECT * FROM signing_events WHERE envelope_id=? ORDER BY id',[(int)$env['id']]);
    $lines=[]; foreach(certificate_lines($env,$signers,$events) as $l)
        foreach(explode("\n",wordwrap($l,95,"\n",true)) as $w) $lines[]=$w;
    $pages=array_chunk($lines,46);
    // signature images (JPEG only embeddable without GD; PNG noted in text)
    $images=[];
    foreach($signers as $s){ if($s['signature_stored_name']&&$s['signature_mime']==='image/jpeg'){
        $p=storage_dir().'/'.$s['signature_stored_name'];
        if(is_file($p)){ $bytes=file_get_contents($p); $info=@getimagesizefromstring($bytes);
            if($info) $images[]=['label'=>'Signature of '.$s['name'].' ('.$s['signed_at'].' UTC)','bytes'=>$bytes,'w'=>$info[0],'h'=>$info[1]]; } } }
    $objects=[]; // 1 catalog,2 pages,3 font, then per page: page+content, then images
    $pageObjNums=[]; $next=4;
    foreach($pages as $i=>$pg){ $pageObjNums[]=[$next,$next+1]; $next+=2; }
    $imgPageNums=[]; $imgObjNums=[];
    foreach($images as $im){ $imgPageNums[]=[$next,$next+1]; $imgObjNums[]=$next+2; $next+=3; }
    $allPageNums=array_merge(array_column($pageObjNums,0),array_column($imgPageNums,0));
    $objects[1]='<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2]='<< /Type /Pages /Kids ['.implode(' ',array_map(fn($n)=>"$n 0 R",$allPageNums)).'] /Count '.count($allPageNums).' >>';
    $objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    foreach($pages as $i=>$pg){ [$pNum,$cNum]=$pageObjNums[$i];
        $objects[$pNum]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents $cNum 0 R >>";
        $stream="BT /F1 10 Tf 40 800 Td 14 TL\n";
        foreach($pg as $l){ $stream.='('.pdf_escape($l).") Tj T*\n"; }
        $stream.="ET";
        $objects[$cNum]="<< /Length ".strlen($stream)." >>\nstream\n$stream\nendstream"; }
    foreach($images as $i=>$im){ [$pNum,$cNum]=$imgPageNums[$i]; $iNum=$imgObjNums[$i];
        $w=min(420,$im['w']); $h=$im['h']*$w/max(1,$im['w']); if($h>300){ $h=300; $w=$im['w']*$h/max(1,$im['h']); }
        $objects[$pNum]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> /XObject << /Im$i $iNum 0 R >> >> /Contents $cNum 0 R >>";
        $stream="BT /F1 11 Tf 40 800 Td (".pdf_escape($im['label']).") Tj ET\nq ".round($w,1).' 0 0 '.round($h,1).' 40 '.round(760-$h,1)." cm /Im$i Do Q";
        $objects[$cNum]="<< /Length ".strlen($stream)." >>\nstream\n$stream\nendstream";
        $objects[$iNum]="<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($im['bytes'])." >>\nstream\n".$im['bytes']."\nendstream"; }
    ksort($objects); $pdf="%PDF-1.4\n"; $offsets=[];
    foreach($objects as $n=>$body){ $offsets[$n]=strlen($pdf); $pdf.="$n 0 obj\n$body\nendobj\n"; }
    $xref=strlen($pdf); $count=max(array_keys($objects))+1;
    $pdf.="xref\n0 $count\n0000000000 65535 f \n";
    for($i=1;$i<$count;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]??0);
    $pdf.="trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    return $pdf;
}
function audit_json(array $env): string {
    $signers=all_rows('SELECT position,name,email,status,typed_name,consent_version,consent_at,signed_at,viewed_at,decline_reason,placement_note FROM signers WHERE envelope_id=? ORDER BY position',[(int)$env['id']]);
    $events=all_rows('SELECT id,signer_id,event_type,detail,actor_label,ip_hash,user_agent,prev_hash,event_hash,created_at FROM signing_events WHERE envelope_id=? ORDER BY id',[(int)$env['id']]);
    [$ok,$msg]=verify_chain((int)$env['id']);
    return json_encode(['legal_status'=>'Simple electronic signature only. NOT a certified DSC / Aadhaar eSign / qualified e-signature; no licensed provider connected. Original document is not cryptographically signed/embedded.',
      'envelope'=>$env['public_id'],'title'=>$env['title'],'status'=>$env['status'],'document'=>['name'=>$env['doc_original_name'],'mime'=>$env['doc_mime'],'size'=>(int)$env['doc_size'],'sha256'=>$env['doc_hash']],
      'consent'=>['version'=>CONSENT_VERSION,'text'=>CONSENT_TEXT],'signers'=>$signers,'events'=>$events,
      'chain_verification'=>['ok'=>$ok,'message'=>$msg]],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
}
/** Build signed package ZIP at $dest. Returns [true, dest] or [false,error]. */
function build_package(array $env,string $dest): array {
    if(!class_exists('ZipArchive')) return [false,'PHP zip extension is not available.'];
    $docPath=storage_dir().'/'.$env['doc_stored_name'];
    if(!is_file($docPath)) return [false,'Original document file is missing.'];
    $zip=new ZipArchive(); if($zip->open($dest,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) return [false,'Could not create ZIP.'];
    $zip->addFile($docPath,'original-'.$env['doc_original_name']);
    $zip->addFromString('completion-certificate.pdf',build_certificate_pdf($env));
    $zip->addFromString('audit-trail.json',audit_json($env));
    $zip->addFromString('README-LEGAL-STATUS.txt',"Simple electronic signature package.\nNOT a certified DSC / Aadhaar eSign / qualified e-signature.\nNo licensed e-sign provider was connected. The original document pages are\nnot cryptographically signed or embedded; verify via the certificate and\naudit-trail.json hash chain plus the document SHA-256.\n");
    foreach(all_rows('SELECT * FROM signers WHERE envelope_id=? ORDER BY position',[(int)$env['id']]) as $s){
        if($s['signature_stored_name']&&is_file(storage_dir().'/'.$s['signature_stored_name']))
            $zip->addFile(storage_dir().'/'.$s['signature_stored_name'],'signature-'.$s['position'].'.'.pathinfo($s['signature_stored_name'],PATHINFO_EXTENSION));
    }
    $zip->close(); return [true,$dest];
}
function public_verify(string $publicId,string $docHash): array {
    $env=one('SELECT * FROM envelopes WHERE public_id=?',[trim($publicId)]);
    if(!$env) return [false,'No envelope with that ID.'];
    if(!hash_equals(strtolower(trim($docHash)),strtolower((string)$env['doc_hash']))) return [false,'Document hash does not match this envelope.'];
    $env=maybe_expire($env); [$ok,$msg,$n]=verify_chain((int)$env['id']);
    $signed=(int)one("SELECT COUNT(*) c FROM signers WHERE envelope_id=? AND status='signed'",[(int)$env['id']])['c'];
    $total=(int)one('SELECT COUNT(*) c FROM signers WHERE envelope_id=?',[(int)$env['id']])['c'];
    return [true,['public_id'=>$env['public_id'],'status'=>$env['status'],'signed'=>$signed,'total'=>$total,'chain_ok'=>$ok,'chain_message'=>$msg,'events'=>$n,'completed_at'=>$env['completed_at']]];
}
