<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
start_session();
$r=(string)($_GET['r']??'home'); $method=$_SERVER['REQUEST_METHOD']??'GET';
$brand=(string)cfg('app_name','SignTrail');
function legal_banner(): string { return '<div class="legal"><strong>Legal status:</strong> Simple electronic signature with audit trail only — <strong>NOT</strong> a legally certified DSC, Aadhaar eSign, or qualified e-signature. No licensed e-sign provider is connected, and no claim of legal enforceability is made.</div>'; }
function layout(string $title,string $body): void {
    global $brand; $u=current_user();
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-src 'self'; object-src 'self'");
    header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $nav='<a href="?r=home">Home</a> <a href="?r=features">Features</a> <a href="?r=pricing">Pricing</a> <a href="?r=faq">FAQ</a> <a href="?r=verify">Verify</a> ';
    if($u){ $nav.='<a href="?r=dashboard">Dashboard</a> <a href="?r=envelopes">Envelopes</a> <a href="?r=envelope_new">New envelope</a> <a href="?r=profile">Profile</a> ';
        if((int)$u['is_admin']) $nav.='<a href="?r=admin">Admin</a> ';
        $nav.='<form method="post" action="?r=logout" class="inline">'.csrf_field().'<button>Logout ('.e($u['name']).')</button></form>'; }
    else $nav.='<a href="?r=login">Login</a> <a class="btn" href="?r=register">Register</a>';
    $fl=''; foreach(flashes() as [$t,$m]) $fl.='<div class="flash '.e($t).'">'.e($m).'</div>';
    $demo=is_demo()?'<div class="demo">DEMO MODE — SQLite fallback, sample data only. Configure MySQL for production (see README / install.php).</div>':'';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
      .'<title>'.e($title).' · '.e($brand).'</title><meta name="description" content="Simple electronic signature workflow with tamper-evident audit trail. Not a certified DSC or Aadhaar eSign.">'
      .'<link rel="stylesheet" href="assets/style.css"></head><body><header><a class="brand" href="?r=home">'.e($brand).'</a><nav>'.$nav.'</nav></header>'
      .$demo.legal_banner().'<main>'.$fl.$body.'</main><footer><a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · Placeholder brand — owner to configure. Email &amp; licensed e-sign provider: NOT connected.</footer>'
      .'<script src="assets/app.js" defer></script></body></html>';
}
function post_csrf(): void { if(!csrf_ok()){ http_response_code(419); layout('Error','<h1>Session expired</h1><p>Invalid CSRF token. Go back and retry.</p>'); exit; } }
function redirect(string $to): void { header('Location: ?r='.$to); exit; }
function invite_url(string $token): string { $base=rtrim((string)cfg('base_url',''),'/');
    if($base===''){ $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'); $host=$_SERVER['HTTP_HOST']??'localhost';
        $base=($https?'https':'http').'://'.$host.(($_SERVER['SCRIPT_NAME']??'/index.php')); }
    return $base.'?r=sign&token='.$token; }

try{
switch($r){
case 'home': layout('Home','<section class="hero"><h1>Collect simple electronic signatures with a tamper-evident audit trail</h1>'
  .'<p>Upload a document, invite signers with unguessable links, capture consent and signatures, and download a completion certificate + audit package.</p>'
  .'<p><a class="btn" href="?r=register">Start free (demo)</a> <a class="btn ghost" href="?r=verify">Verify an envelope</a></p></section>'
  .'<div class="grid"><div class="card"><h3>Hash-chained audit</h3><p>Every event is SHA-256 chained to the previous event and the document hash.</p></div>'
  .'<div class="card"><h3>Consent recorded</h3><p>Versioned consent text, timestamp (UTC), hashed IP and user-agent per signer.</p></div>'
  .'<div class="card"><h3>Honest scope</h3><p>Not a DSC / Aadhaar eSign. Integrate a licensed provider for regulated signing.</p></div></div>'); break;
case 'features': layout('Features','<h1>Features</h1><ul class="list"><li>PDF / image / text documents (private storage, SHA-256 recorded)</li><li>Sequential or parallel signing, expiry, void/revoke, decline with reason</li><li>Draw, type, or upload a signature; single-use hashed invite tokens</li><li>Completion certificate PDF + ZIP package (original + certificate + audit JSON)</li><li>Public verification by envelope ID + document hash</li><li>Email invitations: <strong>NOT connected</strong> — sender copies invite links. OTP identity check: <strong>NOT connected</strong> (not faked).</li></ul>'); break;
case 'pricing': layout('Pricing','<h1>Pricing <span class="tag">SAMPLE</span></h1><p>Sample pricing only — owner must set real prices. No payment gateway is connected.</p><div class="grid">'
  .'<div class="card"><h3>Free (sample)</h3><p class="price">₹0</p><p>5 envelopes/month</p></div><div class="card"><h3>Team (sample)</h3><p class="price">₹999/mo</p><p>100 envelopes/month</p></div>'
  .'<div class="card"><h3>Business (sample)</h3><p class="price">₹2,999/mo</p><p>500 envelopes/month</p></div></div>'); break;
case 'faq': layout('FAQ','<h1>FAQ</h1><h3>Is this a legally certified digital signature?</h3><p>No. It is a simple electronic signature workflow with an audit trail. It is not a DSC, Aadhaar eSign, or qualified e-signature unless the owner integrates a licensed provider (not connected).</p>'
  .'<h3>Are signatures embedded into my PDF?</h3><p>No. The original file is unchanged; you get a ZIP with the original, a completion certificate PDF (with signature images), and audit-trail.json.</p>'
  .'<h3>How do signers get invited?</h3><p>Email sending is not connected, so the sender copies each signer\'s private invite link and shares it through their own channel.</p>'); break;
case 'privacy': case 'terms': layout(ucfirst($r),'<h1>'.ucfirst($r).' <span class="tag">PLACEHOLDER — owner review required</span></h1><p>This placeholder must be reviewed and replaced by the owner (with legal advice) before production use. Note: signer IP addresses are stored only as SHA-256 hashes; user-agent, consent, timestamps and signature images are stored privately for the audit trail. Retention period to be set by owner.</p>'); break;

case 'register':
  if($method==='POST'){ post_csrf(); [$ok,$res]=register_user((string)($_POST['name']??''),(string)($_POST['email']??''),(string)($_POST['password']??''));
    if(!$ok){ flash($res,'err'); redirect('register'); }
    start_session(); session_regenerate_id(true); $_SESSION['uid']=(int)$res['id']; flash('Welcome. First registered user is admin.'); redirect('dashboard'); }
  layout('Register','<h1>Register</h1><form method="post">'.csrf_field().'<label>Name<input name="name" required></label><label>Email<input type="email" name="email" required></label><label>Password (8+ chars)<input type="password" name="password" required minlength="8"></label><button class="btn">Create account</button></form>'); break;
case 'login':
  if($method==='POST'){ post_csrf(); [$ok,$res]=attempt_login((string)($_POST['email']??''),(string)($_POST['password']??''));
    if(!$ok){ flash($res,'err'); redirect('login'); }
    start_session(); session_regenerate_id(true); $_SESSION['uid']=(int)$res['id']; redirect('dashboard'); }
  layout('Login','<h1>Login</h1><form method="post">'.csrf_field().'<label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password" required></label><button class="btn">Login</button></form><p><a href="?r=forgot">Forgot password?</a></p>'); break;
case 'logout': if($method==='POST'){ post_csrf(); start_session(); $_SESSION=[]; session_destroy(); } redirect('home'); break;
case 'forgot':
  $extra='';
  if($method==='POST'){ post_csrf(); $email=strtolower(trim((string)($_POST['email']??'')));
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    if($u){ $tok=bin2hex(random_bytes(32));
      q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',[(int)$u['id'],hash('sha256',$tok),gmdate('Y-m-d H:i:s',time()+3600),now()]);
      if(is_demo()) $extra='<div class="flash">DEMO ONLY (email NOT connected): reset link <a href="?r=reset&token='.$tok.'">?r=reset&amp;token='.$tok.'</a></div>';
      else $extra='<div class="flash">Email is NOT connected in this build, so no reset email was sent. Owner must connect mail or reset manually.</div>'; }
    else $extra='<div class="flash">If that email exists, reset instructions would be sent (email NOT connected).</div>'; }
  layout('Forgot password','<h1>Forgot password</h1>'.$extra.'<form method="post">'.csrf_field().'<label>Email<input type="email" name="email" required></label><button class="btn">Request reset</button></form>'); break;
case 'reset':
  $token=(string)($_GET['token']??$_POST['token']??'');
  if($method==='POST'){ post_csrf(); $row=one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?',[hash('sha256',$token),now()]);
    $pass=(string)($_POST['password']??'');
    if(!$row||strlen($pass)<8){ flash(!$row?'Invalid or expired reset link.':'Password must be 8+ characters.','err'); redirect('forgot'); }
    q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),now(),(int)$row['user_id']]);
    q('UPDATE password_resets SET used_at=? WHERE id=?',[now(),(int)$row['id']]); flash('Password updated. Login now.'); redirect('login'); }
  layout('Reset password','<h1>Reset password</h1><form method="post">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'"><label>New password<input type="password" name="password" required minlength="8"></label><button class="btn">Set password</button></form>'); break;
case 'profile': $u=require_login();
  if($method==='POST'){ post_csrf(); $name=trim((string)($_POST['name']??''));
    if(mb_strlen($name)>=2){ q('UPDATE users SET name=?,updated_at=? WHERE id=?',[$name,now(),(int)$u['id']]); flash('Profile updated.'); }
    $pass=(string)($_POST['password']??''); if($pass!==''){ if(strlen($pass)<8) flash('Password must be 8+ characters.','err');
      else { q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),(int)$u['id']]); flash('Password changed.'); } }
    redirect('profile'); }
  layout('Profile','<h1>Profile</h1><form method="post">'.csrf_field().'<label>Name<input name="name" value="'.e($u['name']).'"></label><label>Email<input value="'.e($u['email']).'" disabled></label><label>New password (blank = keep)<input type="password" name="password"></label><button class="btn">Save</button></form>'); break;
case 'dashboard': $u=require_login();
  $m=one("SELECT COUNT(*) total,SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) sent,SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) completed,SUM(CASE WHEN status IN ('voided','expired','declined') THEN 1 ELSE 0 END) closed FROM envelopes WHERE owner_id=?",[(int)$u['id']]);
  $pending=(int)one("SELECT COUNT(*) c FROM signers s JOIN envelopes e ON e.id=s.envelope_id WHERE e.owner_id=? AND s.status IN ('pending','viewed')",[(int)$u['id']])['c'];
  $recent=all_rows('SELECT * FROM envelopes WHERE owner_id=? ORDER BY id DESC LIMIT 8',[(int)$u['id']]);
  $rows=''; foreach($recent as $env){ $env=maybe_expire($env); $rows.='<tr><td><a href="?r=envelope&id='.(int)$env['id'].'">'.e($env['public_id']).'</a></td><td>'.e($env['title']).'</td><td>'.e($env['status']).'</td><td>'.e($env['created_at']).' UTC</td></tr>'; }
  layout('Dashboard','<h1>Dashboard</h1><div class="grid"><div class="card"><h3>'.(int)$m['total'].'</h3><p>Envelopes</p></div><div class="card"><h3>'.(int)($m['sent']??0).'</h3><p>Awaiting signatures</p></div><div class="card"><h3>'.(int)($m['completed']??0).'</h3><p>Completed</p></div><div class="card"><h3>'.$pending.'</h3><p>Pending signers</p></div></div>'
    .'<p><a class="btn" href="?r=envelope_new">New envelope</a></p><div class="tablewrap"><table><tr><th>ID</th><th>Title</th><th>Status</th><th>Created</th></tr>'.$rows.'</table></div>'); break;

case 'envelope_new': $u=require_login();
  if($method==='POST'){ post_csrf();
    if(empty($_FILES['document'])||($_FILES['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK){ flash('Upload a document (PDF/PNG/JPG/TXT, max 10 MB).','err'); redirect('envelope_new'); }
    $signers=[]; $names=$_POST['signer_name']??[]; $emails=$_POST['signer_email']??[]; $places=$_POST['signer_placement']??[];
    foreach((array)$names as $i=>$n) $signers[]=['name'=>$n,'email'=>$emails[$i]??'','placement'=>$places[$i]??''];
    [$ok,$env,$tokens]=array_pad(create_envelope((int)$u['id'],(string)($_POST['title']??''),(string)($_POST['message']??''),(string)$_FILES['document']['tmp_name'],(string)$_FILES['document']['name'],$signers,(string)($_POST['order_mode']??'parallel'),(int)($_POST['expiry_days']??14),(string)($_POST['reminder_note']??'')),3,null);
    if(!$ok){ flash((string)$env,'err'); redirect('envelope_new'); }
    start_session(); $_SESSION['invite_links']=[];
    foreach($tokens as $sid=>$tok){ $s=one('SELECT name,email FROM signers WHERE id=?',[$sid]);
      $_SESSION['invite_links'][]=['name'=>$s['name'],'email'=>$s['email'],'url'=>invite_url($tok)]; }
    flash('Envelope created. Copy invite links below — email is NOT connected, and links are shown once (only hashes are stored).');
    redirect('envelope&id='.(int)$env['id']); }
  $signerRows=''; for($i=0;$i<3;$i++) $signerRows.='<fieldset><legend>Signer '.($i+1).($i?' (optional)':'').'</legend><label>Name<input name="signer_name[]"></label><label>Email (label only; no email sent)<input type="email" name="signer_email[]"></label><label>Signature placement note (e.g. page 2, bottom right)<input name="signer_placement[]"></label></fieldset>';
  layout('New envelope','<h1>New envelope</h1><form method="post" enctype="multipart/form-data">'.csrf_field()
    .'<label>Title<input name="title" required></label><label>Message to signers<textarea name="message" rows="3"></textarea></label>'
    .'<label>Document (PDF/PNG/JPG/TXT, max 10 MB)<input type="file" name="document" accept=".pdf,.png,.jpg,.jpeg,.txt" required></label>'
    .'<label>Signing order<select name="order_mode"><option value="parallel">Parallel (any order)</option><option value="sequential">Sequential (in listed order)</option></select></label>'
    .'<label>Expiry (days, 1–90)<input type="number" name="expiry_days" value="14" min="1" max="90"></label>'
    .'<label>Reminder note<input name="reminder_note" placeholder="e.g. remind after 3 days (manual; no email connected)"></label>'
    .$signerRows.'<button class="btn">Create envelope &amp; invite links</button></form>'); break;

case 'envelopes': $u=require_login();
  $q=trim((string)($_GET['q']??'')); $status=(string)($_GET['status']??'');
  $sql='SELECT * FROM envelopes WHERE owner_id=?'; $args=[(int)$u['id']];
  if($q!==''){ $sql.=' AND (title LIKE ? OR public_id LIKE ?)'; $args[]='%'.$q.'%'; $args[]='%'.$q.'%'; }
  if(in_array($status,['sent','completed','declined','voided','expired'],true)){ $sql.=' AND status=?'; $args[]=$status; }
  $rows=''; foreach(all_rows($sql.' ORDER BY id DESC LIMIT 100',$args) as $env){ $env=maybe_expire($env);
    $rows.='<tr><td><a href="?r=envelope&id='.(int)$env['id'].'">'.e($env['public_id']).'</a></td><td>'.e($env['title']).'</td><td>'.e($env['status']).'</td><td>'.e($env['expires_at']).' UTC</td></tr>'; }
  layout('Envelopes','<h1>Envelopes</h1><form method="get"><input type="hidden" name="r" value="envelopes"><label>Search<input name="q" value="'.e($q).'"></label><label>Status<select name="status"><option value="">All</option>'
    .implode('',array_map(fn($s)=>'<option '.($status===$s?'selected':'').' value="'.$s.'">'.$s.'</option>',['sent','completed','declined','voided','expired']))
    .'</select></label><button class="btn">Filter</button></form><div class="tablewrap"><table><tr><th>ID</th><th>Title</th><th>Status</th><th>Expires</th></tr>'.$rows.'</table></div>'); break;

case 'envelope': $u=require_login(); $id=(int)($_GET['id']??0);
  $env=one('SELECT * FROM envelopes WHERE id=? AND owner_id=?',[$id,(int)$u['id']]);
  if(!$env){ http_response_code(404); layout('Not found','<h1>Envelope not found</h1>'); break; }
  $env=maybe_expire($env);
  $signers=all_rows('SELECT * FROM signers WHERE envelope_id=? ORDER BY position',[$id]);
  $events=all_rows('SELECT * FROM signing_events WHERE envelope_id=? ORDER BY id',[$id]);
  [$chainOk,$chainMsg]=verify_chain($id);
  start_session(); $links=$_SESSION['invite_links']??[]; unset($_SESSION['invite_links']);
  $linkHtml=''; foreach($links as $l) $linkHtml.='<div class="flash">Invite for '.e($l['name']).' &lt;'.e($l['email']).'&gt; (copy &amp; share yourself; email NOT connected): <input readonly value="'.e($l['url']).'" onclick="this.select()" style="width:100%"></div>';
  $srows=''; foreach($signers as $s){ $srows.='<tr><td>'.(int)$s['position'].'</td><td>'.e($s['name']).'<br>'.e($s['email']).'</td><td>'.e($s['status']).($s['signed_at']?'<br>'.e($s['signed_at']).' UTC':'').($s['decline_reason']?'<br>'.e($s['decline_reason']):'').'</td><td>'.e($s['placement_note']).'</td><td>'
    .($s['status']!=='signed'&&$env['status']==='sent'?'<form method="post" action="?r=invite_regen">'.csrf_field().'<input type="hidden" name="signer_id" value="'.(int)$s['id'].'"><button>Regenerate invite link</button></form>':'').'</td></tr>'; }
  $erows=''; foreach($events as $ev) $erows.='<tr><td>'.e($ev['created_at']).' UTC</td><td>'.e($ev['event_type']).'</td><td>'.e($ev['detail']).'<br><code>'.e(substr((string)$ev['event_hash'],0,16)).'…</code></td></tr>';
  $actions='<p><a class="btn ghost" href="?r=download_doc&id='.$id.'">Download original</a> <a class="btn ghost" href="?r=download_cert&id='.$id.'">Certificate PDF</a> <a class="btn" href="?r=download_package&id='.$id.'">Signed package ZIP</a></p>';
  if($env['status']==='sent') $actions.='<form method="post" action="?r=envelope_void" onsubmit="return confirm(\'Void this envelope? Signers will no longer be able to sign.\')">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="danger">Void / revoke envelope</button></form>';
  layout('Envelope','<h1>'.e($env['title']).'</h1>'.$linkHtml.'<p><strong>'.e($env['public_id']).'</strong> · Status: <strong>'.e($env['status']).'</strong> · Order: '.e($env['order_mode']).' · Expires '.e($env['expires_at']).' UTC</p>'
    .'<p>Document: '.e($env['doc_original_name']).' · SHA-256 <code>'.e($env['doc_hash']).'</code></p><p>'.e($env['message']).'</p>'
    .($env['reminder_note']?'<p>Reminder note: '.e($env['reminder_note']).' (manual — email NOT connected)</p>':'')
    .'<div class="flash '.($chainOk?'':'err').'">Audit chain: '.e($chainMsg).'</div>'.$actions
    .'<h2>Signers</h2><div class="tablewrap"><table><tr><th>#</th><th>Signer</th><th>Status</th><th>Placement</th><th></th></tr>'.$srows.'</table></div>'
    .'<h2>Audit trail</h2><div class="tablewrap"><table><tr><th>Time</th><th>Event</th><th>Detail</th></tr>'.$erows.'</table></div>'); break;

case 'invite_regen': $u=require_login(); if($method!=='POST') redirect('envelopes'); post_csrf();
  $sid=(int)($_POST['signer_id']??0); [$ok,$res]=regenerate_invite((int)$u['id'],$sid);
  $s=one('SELECT envelope_id,name,email FROM signers WHERE id=?',[$sid]);
  if($ok&&$s){ start_session(); $_SESSION['invite_links']=[['name'=>$s['name'],'email'=>$s['email'],'url'=>invite_url((string)$res)]]; flash('New invite link generated (old link invalidated).'); }
  else flash((string)$res,'err');
  redirect($s?'envelope&id='.(int)$s['envelope_id']:'envelopes'); break;
case 'envelope_void': $u=require_login(); if($method!=='POST') redirect('envelopes'); post_csrf();
  $id=(int)($_POST['id']??0); [$ok,$msg]=void_envelope((int)$u['id'],$id); flash($msg,$ok?'ok':'err'); redirect('envelope&id='.$id); break;

case 'download_doc': case 'download_cert': case 'download_package': $u=require_login(); $id=(int)($_GET['id']??0);
  $env=one('SELECT * FROM envelopes WHERE id=? AND owner_id=?',[$id,(int)$u['id']]);
  if(!$env){ http_response_code(404); echo 'Not found'; break; }
  $env=maybe_expire($env);
  if($r==='download_doc'){ $p=storage_dir().'/'.$env['doc_stored_name']; if(!is_file($p)){ http_response_code(404); echo 'File missing'; break; }
    header('Content-Type: '.$env['doc_mime']); header('Content-Disposition: attachment; filename="'.str_replace('"','',$env['doc_original_name']).'"');
    header('Content-Length: '.filesize($p)); readfile($p); }
  elseif($r==='download_cert'){ $pdf=build_certificate_pdf($env);
    header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="certificate-'.$env['public_id'].'.pdf"');
    header('Content-Length: '.strlen($pdf)); echo $pdf; }
  else { $tmp=storage_dir().'/pkg-'.bin2hex(random_bytes(8)).'.zip'; [$ok,$res]=build_package($env,$tmp);
    if(!$ok){ flash((string)$res,'err'); redirect('envelope&id='.$id); }
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="signed-package-'.$env['public_id'].'.zip"');
    header('Content-Length: '.filesize($tmp)); readfile($tmp); @unlink($tmp); }
  break;

/* signer flow (no account) */
case 'sign': $token=(string)($_GET['token']??$_POST['token']??'');
  $signer=signer_by_token($token);
  if(!$signer){ http_response_code(404); layout('Invalid link','<h1>Invalid invite link</h1><p>This link is not recognized. Ask the sender for a fresh invite.</p>'); break; }
  if($method==='POST'){ post_csrf();
    $action=(string)($_POST['action']??'sign');
    if($action==='decline'){ [$ok,$msg]=decline_envelope($signer,(string)($_POST['decline_reason']??''));
      layout('Declined','<h1>'.($ok?'You declined this request':'Could not decline').'</h1><p>'.e($msg).'</p>'); break; }
    // signature: canvas data URL (draw/typed) or uploaded image
    $sigBytes='';
    if(!empty($_FILES['signature_file'])&&($_FILES['signature_file']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK)
        $sigBytes=(string)file_get_contents((string)$_FILES['signature_file']['tmp_name']);
    elseif(!empty($_POST['signature_data'])&&preg_match('#^data:image/(jpeg|png);base64,(.+)$#s',(string)$_POST['signature_data'],$mm))
        $sigBytes=(string)base64_decode($mm[2],true);
    [$ok,$res]=sign_envelope($signer,!empty($_POST['consent']),(string)($_POST['typed_name']??''),$sigBytes);
    if(!$ok){ flash((string)$res,'err'); header('Location: ?r=sign&token='.urlencode($token)); exit; }
    layout('Signed','<h1>Signed ✓</h1><p>Thank you, '.e($signer['name']).'. Envelope '.e($signer['public_id']).' is now <strong>'.e($res['status']).'</strong>. Your consent, timestamp (UTC), hashed IP and user-agent were recorded in the audit trail.</p><p>This was a simple electronic signature — not a certified DSC / Aadhaar eSign.</p>'); break; }
  [$can,$why]=signer_can_sign($signer);
  if($can) mark_viewed($signer);
  $preview='';
  if($signer['doc_mime']==='application/pdf') $preview='<iframe title="Document preview" src="?r=sign_doc&token='.e($token).'" style="width:100%;height:480px;border:1px solid #ccc"></iframe>';
  elseif(str_starts_with((string)$signer['doc_mime'],'image/')) $preview='<img alt="Document" src="?r=sign_doc&token='.e($token).'" style="max-width:100%">';
  else $preview='<p><a class="btn ghost" href="?r=sign_doc&token='.e($token).'" target="_blank" rel="noopener">Open document</a></p>';
  $form='';
  if($can) $form='<form method="post" enctype="multipart/form-data" id="sign-form">'.csrf_field()
    .'<input type="hidden" name="token" value="'.e($token).'"><input type="hidden" name="signature_data" id="signature_data">'
    .'<h2>1. Consent</h2><label class="check"><input type="checkbox" name="consent" value="1" required> '.e(CONSENT_TEXT).' <span class="tag">'.e(CONSENT_VERSION).'</span></label>'
    .'<h2>2. Identity</h2><label>Type your full name (must match invite: '.e($signer['name']).')<input name="typed_name" id="typed_name" required></label>'
    .'<p class="muted">OTP / Aadhaar identity verification: <strong>NOT connected</strong> — unavailable in this build (not faked).</p>'
    .'<h2>3. Signature</h2><div class="tabs"><button type="button" data-sig-tab="draw">Draw</button><button type="button" data-sig-tab="type">Type</button><button type="button" data-sig-tab="upload">Upload</button></div>'
    .'<div data-sig-panel="draw"><canvas id="sig-canvas" width="600" height="200"></canvas><p><button type="button" id="sig-clear">Clear</button></p></div>'
    .'<div data-sig-panel="type" hidden><canvas id="sig-type-canvas" width="600" height="200"></canvas><p class="muted">Your typed name rendered in a script-style font.</p></div>'
    .'<div data-sig-panel="upload" hidden><label>Signature image (JPG/PNG, max 2 MB)<input type="file" name="signature_file" accept=".jpg,.jpeg,.png"></label></div>'
    .'<p><button class="btn" name="action" value="sign" onclick="return confirm(\'Adopt this signature and sign?\')">Adopt signature &amp; Sign</button></p></form>'
    .'<form method="post" onsubmit="return confirm(\'Decline this request?\')">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'">'
    .'<label>Decline reason<input name="decline_reason"></label><button class="danger" name="action" value="decline">Decline</button></form>';
  else $form='<div class="flash err">'.e($why).'</div>';
  layout('Sign document','<h1>'.e($signer['env_title']).'</h1><p>Envelope '.e($signer['public_id']).' · Signer: '.e($signer['name']).' &lt;'.e($signer['email']).'&gt; · Expires '.e($signer['env_expires']).' UTC</p>'
    .($signer['env_message']?'<p>'.e($signer['env_message']).'</p>':'')
    .($signer['placement_note']?'<p>Signature placement note: '.e($signer['placement_note']).'</p>':'')
    .'<p>Document: '.e($signer['doc_original_name']).' · SHA-256 <code>'.e($signer['doc_hash']).'</code></p>'.$preview.$form); break;

case 'sign_doc': $token=(string)($_GET['token']??''); $signer=signer_by_token($token);
  if(!$signer){ http_response_code(404); echo 'Invalid link'; break; }
  $env=one('SELECT * FROM envelopes WHERE id=?',[(int)$signer['envelope_id']]);
  $p=storage_dir().'/'.$env['doc_stored_name']; if(!is_file($p)){ http_response_code(404); echo 'File missing'; break; }
  header('Content-Type: '.$env['doc_mime']); header('Content-Disposition: inline; filename="'.str_replace('"','',$env['doc_original_name']).'"');
  header('Content-Length: '.filesize($p)); header('X-Content-Type-Options: nosniff'); readfile($p); break;

case 'verify': $result='';
  if($method==='POST'){ post_csrf(); [$ok,$res]=public_verify((string)($_POST['public_id']??''),(string)($_POST['doc_hash']??''));
    $result=$ok?'<div class="flash">Envelope '.e($res['public_id']).' — status <strong>'.e($res['status']).'</strong>, signed '.(int)$res['signed'].'/'.(int)$res['total'].', audit chain '.($res['chain_ok']?'VALID':'INVALID').' ('.(int)$res['events'].' events). '.e($res['chain_message']).'</div>'
               :'<div class="flash err">'.e($res).'</div>'; }
  layout('Verify','<h1>Public verification</h1><p>Enter envelope ID + document SHA-256. The document itself is never exposed here.</p>'.$result
    .'<form method="post">'.csrf_field().'<label>Envelope ID<input name="public_id" placeholder="ENV-…" required></label><label>Document SHA-256<input name="doc_hash" required></label><button class="btn">Verify</button></form>'); break;

case 'admin': $u=require_login(); if(!(int)$u['is_admin']){ http_response_code(403); layout('Forbidden','<h1>Admins only</h1>'); break; }
  $users=all_rows('SELECT * FROM users ORDER BY id LIMIT 100');
  $envs=all_rows('SELECT e.*,u.email owner_email FROM envelopes e JOIN users u ON u.id=e.owner_id ORDER BY e.id DESC LIMIT 50');
  $logs=all_rows('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50');
  $ur=''; foreach($users as $x) $ur.='<tr><td>'.(int)$x['id'].'</td><td>'.e($x['name']).'</td><td>'.e($x['email']).'</td><td>'.((int)$x['is_admin']?'admin':'user').'</td><td>'.((int)$x['is_active']?'active':'disabled').'</td><td><form method="post" action="?r=admin_user_toggle">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><button>Toggle active</button></form></td></tr>';
  $er=''; foreach($envs as $x) $er.='<tr><td>'.e($x['public_id']).'</td><td>'.e($x['title']).'</td><td>'.e($x['owner_email']).'</td><td>'.e($x['status']).'</td><td>'.($x['status']==='sent'?'<form method="post" action="?r=admin_void">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><button>Void (moderation)</button></form>':'').'</td></tr>';
  $lr=''; foreach($logs as $x) $lr.='<tr><td>'.e($x['created_at']).'</td><td>'.e($x['action']).'</td><td>'.e($x['detail']).'</td></tr>';
  layout('Admin','<h1>Admin</h1><p>Licensed e-sign provider: <strong>NOT connected</strong>. Email: <strong>NOT connected</strong>. Payments: <strong>NOT connected</strong> (sample pricing).</p>'
    .'<h2>Users</h2><div class="tablewrap"><table><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr>'.$ur.'</table></div>'
    .'<h2>Envelopes (moderation)</h2><div class="tablewrap"><table><tr><th>ID</th><th>Title</th><th>Owner</th><th>Status</th><th></th></tr>'.$er.'</table></div>'
    .'<h2>Audit log</h2><div class="tablewrap"><table><tr><th>Time (UTC)</th><th>Action</th><th>Detail</th></tr>'.$lr.'</table></div>'); break;
case 'admin_user_toggle': $u=require_login(); if(!(int)$u['is_admin']||$method!=='POST') redirect('dashboard'); post_csrf();
  $id=(int)($_POST['id']??0); if($id!==(int)$u['id']) q('UPDATE users SET is_active=1-is_active WHERE id=?',[$id]);
  audit((int)$u['id'],'admin.user_toggle',(string)$id); redirect('admin'); break;
case 'admin_void': $u=require_login(); if(!(int)$u['is_admin']||$method!=='POST') redirect('dashboard'); post_csrf();
  $id=(int)($_POST['id']??0); $env=one('SELECT * FROM envelopes WHERE id=?',[$id]);
  if($env&&$env['status']==='sent'){ q("UPDATE envelopes SET status='voided',updated_at=? WHERE id=?",[now(),$id]);
    record_event($env,null,'voided','Voided by admin moderation','admin'); audit((int)$u['id'],'admin.void',$env['public_id']); }
  redirect('admin'); break;
default: http_response_code(404); layout('Not found','<h1>Page not found</h1>');
}
}catch(Throwable $ex){ http_response_code(500); error_log((string)$ex);
  layout('Error','<h1>Something went wrong</h1><p>Please retry. (Details logged server-side.)</p>'); }
