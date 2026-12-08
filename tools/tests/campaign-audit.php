<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../../includes/campaign-leads.php';
function audit_check($condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$s = ['REMOTE_ADDR'=>'192.0.2.8','HTTP_CF_CONNECTING_IP'=>'198.51.100.9','HTTP_X_FORWARDED_FOR'=>'203.0.113.9'];
audit_check(campaign_client_ip($s,[])==='192.0.2.8','Untrusted IP spoofing');
audit_check(campaign_client_ip($s,['192.0.2.0/24'])==='198.51.100.9','Trusted CF proxy');
unset($s['HTTP_CF_CONNECTING_IP']);$s['HTTP_X_FORWARDED_FOR']='invalid, 2001:db8::1, 203.0.113.1';
audit_check(campaign_client_ip($s,['192.0.2.0/24'])==='2001:db8::1','Forwarded IPv6');
audit_check(campaign_ip_in_cidr('2001:db8::2','2001:db8::/32'),'IPv6 CIDR');
audit_check(!campaign_ip_in_cidr('2001:db9::2','2001:db8::/32'),'IPv6 CIDR outside');
audit_check(!campaign_ip_in_cidr('192.0.2.1','192.0.2.0/999'),'Bad CIDR');
echo "PASS: trusted proxies, spoof protection, CIDR IPv4/IPv6\n";
require __DIR__.'/../../includes/campaign-operations.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);campaign_migrate($db);
$now=time();$configured=['turnstile'=>true,'brevo'=>true,'anthropic'=>true];
audit_check(!campaign_health_snapshot($db,$configured,$now)['checks']['worker'],'Stopped worker accepted');
campaign_operation($db,'worker_last_run',(string)$now);
audit_check(campaign_health_snapshot($db,$configured,$now)['ok'],'Healthy queue rejected');
$db->prepare('INSERT INTO leads (id,created_at,service,payload,attribution,consent_version) VALUES (?,?,?,?,?,?)')->execute(['stale',gmdate('c',$now-3600),'google-ads','{}','{}','test']);
audit_check(!campaign_health_snapshot($db,$configured,$now)['checks']['queue'],'Stale queue missed');
$alerts=0;campaign_alert($db,'test',function($message)use(&$alerts){$alerts++;return true;});campaign_alert($db,'test',function()use(&$alerts){$alerts++;return true;});
audit_check($alerts===1,'Alert not generated or repeated');
$configured['brevo']=false;audit_check(!campaign_health_snapshot($db,$configured,$now)['ok'],'Missing Brevo accepted');
$db->exec('PRAGMA query_only=ON');audit_check(!campaign_health_snapshot($db,$configured,$now)['checks']['database'],'Read-only storage accepted');
echo "PASS: stopped worker, stale queue/Brevo failure, throttled alert and read-only storage\n";
$db->exec('PRAGMA query_only=OFF');
$backupDir=sys_get_temp_dir().'/soto-backup-test-'.bin2hex(random_bytes(4));
$backup=campaign_backup($db,$backupDir,1);
$copy=new PDO('sqlite:'.$backup);audit_check((int)$copy->query('SELECT COUNT(*) FROM leads')->fetchColumn()===1,'Inconsistent backup');$copy=null;
audit_check((fileperms($backup)&0777)===0600,'Public backup permissions');
$backup2=campaign_backup($db,$backupDir,1);audit_check(is_file($backup2),'Newest backup missing');audit_check(count(glob($backupDir.'/*.sqlite'))===1,'Backup rotation');
foreach(glob($backupDir.'/*') as $file)unlink($file);rmdir($backupDir);
echo "PASS: consistent private SQLite backup and rotation\n";
$purgeDb=new PDO('sqlite::memory:');$purgeDb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);campaign_migrate($purgeDb);
foreach(['old','active','recent-contact','fresh'] as $id){$purgeDb->prepare('INSERT INTO leads(id,created_at,service,payload,attribution,consent_version) VALUES(?,?,?,?,?,?)')->execute([$id,$id==='fresh'?gmdate('c',$now):gmdate('c',$now-400*86400),'google-ads',json_encode(['email'=>$id.'@example.com']),'{"gclid":"private"}','test']);}
$purgeDb->exec("UPDATE leads SET commercial_active=1 WHERE id='active'");$purgeDb->prepare("UPDATE leads SET last_contact_at=? WHERE id='recent-contact'")->execute([gmdate('c',$now)]);
audit_check(campaign_purge($purgeDb,12,true,$now)['eligible']===1,'Purge dry-run selection');
audit_check(campaign_purge($purgeDb,12,false,$now,static function(){return false;})['remote_failed']===1,'Failed remote deletion lost local reference');
audit_check(campaign_purge($purgeDb,12,false,$now)['deleted']===1,'Purge count');
audit_check((int)$purgeDb->query('SELECT COUNT(*) FROM leads')->fetchColumn()===3,'Commercial/recent lead removed');
echo "PASS: retention, dry-run, commercial holds, last contact and failed remote cleanup\n";
require __DIR__.'/../../includes/campaign-next-stage.php';
$report=campaign_weekly_report($purgeDb,$now);
audit_check(strpos(json_encode($report),'@example.com')===false && strpos(json_encode($report),'private')===false,'Report personal data');
$dealCalls = [];
$transport = static function ($url, $headers, $payload) use (&$dealCalls) {
    $dealCalls[] = [$url, $payload];
    return ['status' => 201, 'body' => ['id' => 'audit-deal']];
};
putenv('BREVO_OPPORTUNITY_WEB_ENABLED=0');
campaign_create_deal($purgeDb, 'fresh', $transport);
audit_check(!$dealCalls, 'Disabled CRM called');
echo "PASS: aggregate-only report and disabled CRM\n";

// Verify that the opportunity reuses a stored contact ID without another lookup.
$settings = [
    'BREVO_OPPORTUNITY_WEB_ENABLED' => '1',
    'BREVO_OPPORTUNITY_WEB_START_UTC' => gmdate('Y-m-d\TH:i:s\Z', $now - 60),
    'BREVO_API_KEY' => 'xkeysib-audit-test',
    'BREVO_PIPELINE_ID' => 'audit-pipeline',
    'BREVO_NEW_STAGE_ID' => 'audit-new',
    'BREVO_OPPORTUNITY_OWNER' => 'audit-owner',
    'BREVO_OPPORTUNITY_ORIGIN_ATTRIBUTE' => 'audit_origin',
    'BREVO_OPPORTUNITY_WEB_ORIGIN_OPTION' => 'audit-web',
];
foreach ($settings as $key => $value) putenv($key . '=' . $value);
$purgeDb->exec("UPDATE leads SET brevo_synced=1, brevo_contact_id=123 WHERE id='fresh'");
campaign_create_deal($purgeDb, 'fresh', $transport);
campaign_create_deal($purgeDb, 'fresh', $transport);
audit_check(count($dealCalls) === 1, 'Expected one request using stored contact');
audit_check(str_ends_with($dealCalls[0][0], '/crm/deals') && $dealCalls[0][1]['linkedContactsIds'] === [123], 'Wrong CRM association');
audit_check($purgeDb->query("SELECT brevo_deal_id FROM leads WHERE id='fresh'")->fetchColumn() === 'audit-deal', 'Deal ID not saved');
foreach ($settings as $key => $value) putenv($key);
echo "PASS: simulated CRM reuses stored contact ID and avoids duplicates\n";
$healthDb=new PDO('sqlite::memory:');$healthDb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);campaign_migrate($healthDb);campaign_operation($healthDb,'worker_last_run',(string)time());
putenv('TURNSTILE_SITE_KEY=test');putenv('TURNSTILE_SECRET_KEY=test');putenv('BREVO_API_KEY=xkeysib-audit');putenv('BREVO_LIST_ID=123');putenv('CAMPAIGN_MAIL_FROM=ads@soto-digital.com');putenv('ANTHROPIC_API_KEY');putenv('CAMPAIGN_REQUIRE_AI');
audit_check(campaign_health($healthDb)['ok'],'Optional unconfigured AI blocked Brevo health');
putenv('CAMPAIGN_REQUIRE_AI=true');audit_check(!campaign_health($healthDb)['ok'],'Required AI missing but health passed');
foreach(['TURNSTILE_SITE_KEY','TURNSTILE_SECRET_KEY','BREVO_API_KEY','BREVO_LIST_ID','CAMPAIGN_MAIL_FROM','CAMPAIGN_REQUIRE_AI'] as $key)putenv($key);
echo "PASS: optional AI warning and explicitly required AI health failure\n";
