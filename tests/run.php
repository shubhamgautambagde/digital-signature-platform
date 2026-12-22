<?php
declare(strict_types=1);
// Unit/integration tests on temp SQLite. Exit non-zero on any failure.
$tmp=sys_get_temp_dir().'/signtrail-test-'.bin2hex(random_bytes(4));
mkdir($tmp.'/private',0775,true);
putenv('APP_SQLITE_PATH='.$tmp.'/test.sqlite'); putenv('APP_STORAGE_PRIVATE='.$tmp.'/private');
require dirname(__DIR__).'/app/bootstrap.php';
$pass=0;$fail=0;
function check(string $name,bool $cond,string $extra=''): void { global $pass,$fail;
    if($cond){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name $extra\n";} }
// 1x1 white JPEG
$jpeg=base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAAQABADAREAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');
check('jpeg fixture valid', @getimagesizefromstring($jpeg)!==false);

[$ok,$u]=register_user('Owner One','owner@example.com','password123');
check('register first user', $ok===true);
check('first user is admin', $ok&&(int)$u['is_admin']===1);
[$ok2]=register_user('Dup','owner@example.com','password123');
check('duplicate email rejected', $ok2===false);
[$ok3,$u2]=attempt_login('owner@example.com','wrong-password');
check('bad login rejected', $ok3===false);
[$ok4]=attempt_login('owner@example.com','password123');
check('good login accepted', $ok4===true);

$doc=$tmp.'/doc.txt'; file_put_contents($doc,"Agreement text\nLine two\n");
[$ok,$env,$tokens]=create_envelope((int)$u['id'],'Test Agreement','Please sign',$doc,'agreement.txt',
    [['name'=>'Alice Signer','email'=>'alice@example.com','placement'=>'page 1 bottom'],
     ['name'=>'Bob Signer','email'=>'bob@example.com']],'sequential',14,'remind in 3 days');
check('create envelope', $ok===true, is_string($env)?$env:'');
check('doc hash recorded', $ok&&$env['doc_hash']===hash_file('sha256',$doc));
check('tokens issued', $ok&&count($tokens)===2);
$signerRows=all_rows('SELECT * FROM signers WHERE envelope_id=? ORDER BY position',[(int)$env['id']]);
check('token stored hashed only', $signerRows[0]['token_hash']===hash('sha256',array_values($tokens)[0])
    && $signerRows[0]['token_hash']!==array_values($tokens)[0]);
[$chainOk,$chainMsg]=verify_chain((int)$env['id']);
check('hash chain verifies', $chainOk===true,$chainMsg);

$alice=signer_by_token(array_values($tokens)[0]); $bob=signer_by_token(array_values($tokens)[1]);
check('signer lookup by token', $alice&&$alice['name']==='Alice Signer');
check('bad token rejected', signer_by_token(str_repeat('a',64))===null);
[$canBob,$whyBob]=signer_can_sign($bob);
check('sequential order enforced (Bob blocked)', $canBob===false);
[$okNoConsent]=sign_envelope($alice,false,'Alice Signer',$jpeg);
check('consent required', $okNoConsent===false);
[$okBadName]=sign_envelope($alice,true,'Mallory Fake',$jpeg);
check('typed name must match invite', $okBadName===false);
[$okBadSig]=sign_envelope($alice,true,'Alice Signer','not-an-image'.str_repeat('x',200));
check('invalid signature image rejected', $okBadSig===false);
[$okSign,$envAfter]=sign_envelope($alice,true,'Alice Signer',$jpeg);
check('Alice signs', $okSign===true, is_string($envAfter)?$envAfter:'');
check('not completed until all sign', $okSign&&$envAfter['status']==='sent');
$aliceAgain=signer_by_token(array_values($tokens)[0]);
[$okTwice]=sign_envelope($aliceAgain,true,'Alice Signer',$jpeg);
check('cannot sign twice (single-use)', $okTwice===false);
[$canBob2]=signer_can_sign(signer_by_token(array_values($tokens)[1]));
check('Bob unblocked after Alice', $canBob2===true);
[$okBob,$envDone]=sign_envelope(signer_by_token(array_values($tokens)[1]),true,'Bob Signer',$jpeg);
check('Bob signs, envelope completed', $okBob===true&&$envDone['status']==='completed');
[$chainOk2]=verify_chain((int)$env['id']);
check('chain verifies after completion', $chainOk2===true);
$types=array_column(all_rows('SELECT event_type FROM signing_events WHERE envelope_id=? ORDER BY id',[(int)$env['id']]),'event_type');
check('event sequence recorded', $types===['created','invited','invited','consented','signed','consented','signed','completed'],implode(',',$types));

// tamper detection
q("UPDATE signing_events SET detail='tampered' WHERE envelope_id=? AND event_type='signed'",[(int)$env['id']]);
[$chainBad]=verify_chain((int)$env['id']);
check('tampered event detected', $chainBad===false);
foreach([['Alice Signer',0],['Bob Signer',1]] as [$nm,$ix])
  q("UPDATE signing_events SET detail=? WHERE envelope_id=? AND event_type='signed' AND signer_id=?",
    ['Signed by '.$nm.' (typed: '.$nm.'); signature SHA-256 '.hash('sha256',$jpeg),(int)$env['id'],(int)$signerRows[$ix]['id']]);
[$chainFixed]=verify_chain((int)$env['id']);
check('chain ok again after restore', $chainFixed===true);

// certificate PDF + package
$envRow=one('SELECT * FROM envelopes WHERE id=?',[(int)$env['id']]);
$pdf=build_certificate_pdf($envRow);
check('certificate is PDF', str_starts_with($pdf,'%PDF-1.4')&&str_contains($pdf,'%%EOF')&&str_contains($pdf,'startxref'));
check('certificate states not DSC', str_contains($pdf,'NOT a certified DSC'));
check('certificate embeds signature image', str_contains($pdf,'/DCTDecode'));
$zipPath=$tmp.'/pkg.zip'; [$okZip]=build_package($envRow,$zipPath);
check('package builds', $okZip===true&&is_file($zipPath));
$zip=new ZipArchive(); $zip->open($zipPath); $names=[];
for($i=0;$i<$zip->numFiles;$i++) $names[]=$zip->getNameIndex($i);
$auditJson=json_decode((string)$zip->getFromName('audit-trail.json'),true); $zip->close();
check('package contents', in_array('original-agreement.txt',$names,true)&&in_array('completion-certificate.pdf',$names,true)
    &&in_array('audit-trail.json',$names,true)&&in_array('README-LEGAL-STATUS.txt',$names,true),implode(',',$names));
check('audit json chain ok + legal status', ($auditJson['chain_verification']['ok']??false)===true
    &&str_contains((string)($auditJson['legal_status']??''),'NOT a certified DSC'));

// public verify
[$okV,$v]=public_verify($envRow['public_id'],$envRow['doc_hash']);
check('public verify ok', $okV===true&&$v['status']==='completed'&&$v['chain_ok']===true);
[$okV2]=public_verify($envRow['public_id'],str_repeat('0',64));
check('public verify wrong hash rejected', $okV2===false);

// decline / void / expire state transitions
[$ok,$env2,$tok2]=create_envelope((int)$u['id'],'Decline Me','',$doc,'d.txt',[['name'=>'Carol C','email'=>'carol@example.com']],'parallel',7);
[$okDecline]=decline_envelope(signer_by_token(array_values($tok2)[0]),'Terms not acceptable');
check('decline works', $okDecline===true);
check('envelope declined', one('SELECT status FROM envelopes WHERE id=?',[(int)$env2['id']])['status']==='declined');
[$okAfterDecline]=sign_envelope(signer_by_token(array_values($tok2)[0]),true,'Carol C',$jpeg);
check('cannot sign after decline', $okAfterDecline===false);

[$ok,$env3,$tok3]=create_envelope((int)$u['id'],'Void Me','',$doc,'d.txt',[['name'=>'Dan D','email'=>'dan@example.com']],'parallel',7);
[$okVoid]=void_envelope((int)$u['id'],(int)$env3['id']);
check('void works', $okVoid===true);
[$okAfterVoid]=sign_envelope(signer_by_token(array_values($tok3)[0]),true,'Dan D',$jpeg);
check('cannot sign after void', $okAfterVoid===false);
[$okVoidCompleted]=void_envelope((int)$u['id'],(int)$env['id']);
check('completed cannot be voided', $okVoidCompleted===false);
[$okVoidOther]=void_envelope(9999,(int)$env3['id']);
check('ownership: other user cannot void', $okVoidOther===false);

[$ok,$env4,$tok4]=create_envelope((int)$u['id'],'Expire Me','',$doc,'d.txt',[['name'=>'Eve E','email'=>'eve@example.com']],'parallel',1);
q('UPDATE envelopes SET expires_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-60),(int)$env4['id']]);
q('UPDATE signers SET token_expires_at=? WHERE envelope_id=?',[gmdate('Y-m-d H:i:s',time()-60),(int)$env4['id']]);
[$okAfterExpire]=sign_envelope(signer_by_token(array_values($tok4)[0]),true,'Eve E',$jpeg);
check('cannot sign after expiry', $okAfterExpire===false);
check('envelope marked expired on access', one('SELECT status FROM envelopes WHERE id=?',[(int)$env4['id']])['status']==='expired');
check('cron expire count sane', expire_due_envelopes()>=0);

// regenerate invite invalidates old token
[$ok,$env5,$tok5]=create_envelope((int)$u['id'],'Regen','',$doc,'d.txt',[['name'=>'Fred F','email'=>'fred@example.com']],'parallel',7);
$fredId=(int)one('SELECT id FROM signers WHERE envelope_id=?',[(int)$env5['id']])['id'];
[$okRegen,$newTok]=regenerate_invite((int)$u['id'],$fredId);
check('regenerate invite', $okRegen===true&&is_string($newTok));
check('old token invalid after regen', signer_by_token(array_values($tok5)[0])===null);
check('new token valid', signer_by_token($newTok)!==null);

// invalid document type
$exe=$tmp.'/bad.bin'; file_put_contents($exe,"\x7fELF".str_repeat("\0",200));
[$okBadDoc]=create_envelope((int)$u['id'],'Bad','',$exe,'bad.bin',[['name'=>'G G','email'=>'g@example.com']]);
check('non-allowed document type rejected', $okBadDoc===false);
[$okNoSigner]=create_envelope((int)$u['id'],'Bad','',$doc,'d.txt',[]);
check('envelope without signers rejected', $okNoSigner===false);

echo "\n$pass passed, $fail failed\n";
exit($fail?1:0);
