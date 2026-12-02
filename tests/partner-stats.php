<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
use Numok\Services\PartnerStats as S;
$checks=0;
$check=function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);$checks++;};
$reject=function(callable $fn,string $name)use($check):void{$rejected=false;try{$fn();}catch(InvalidArgumentException $e){$rejected=true;}$check($rejected,$name);};

// Code parsing
$check(S::parseCodes('ABC')===['ABC'],'Single code');
$check(S::parseCodes(' abc , Partner_1 ,x-y-z')===['abc','Partner_1','x-y-z'],'Trimmed codes keep request order');
$check(S::parseCodes('abc,abc, abc')===['abc'],'Duplicates collapse');
$check(S::parseCodes('abc,ABC')===['abc','ABC'],'Distinct spellings keep their own response keys');
$check(S::parseCodes('100')===['100'],'Numeric-looking code stays a string');
$check(S::parseCodes("abc\n")===['abc'],'Surrounding whitespace is trimmed');
$check(S::parseCodes(str_repeat('a',50))===[str_repeat('a',50)],'50 chars allowed');
$check(count(S::parseCodes(implode(',',array_map(fn($i)=>'code'.$i,range(1,100)))))===100,'100 codes allowed');
$check(count(S::parseCodes(implode(',',array_merge(array_map(fn($i)=>'code'.$i,range(1,100)),['code1','code2']))))===100,'Duplicates do not count toward the limit');
foreach([null,'',' ',['abc'],'ab','-abc','_abc','abc!','abc def','abc,,def','abc,',str_repeat('a',51),"abc\ndef","ab\x00c",'abc%00','ünï'] as $bad){
 $reject(fn()=>S::parseCodes($bad),'Rejects '.json_encode($bad));
}
$reject(fn()=>S::parseCodes(implode(',',array_map(fn($i)=>'code'.$i,range(1,101)))),'More than 100 codes rejected');
$reject(fn()=>S::parseCodes(str_repeat('abc,',3000).'abc'),'Oversized input rejected before splitting');

// Key check
$good=str_repeat('k',48);
$check(S::authorize(false,$good)==='not_configured','Unset key is not configured');
$check(S::authorize('',$good)==='not_configured','Empty key is not configured');
$check(S::authorize(str_repeat('k',31),str_repeat('k',31))==='not_configured','Short key is not configured even when matched');
$check(S::authorize($good,null)==='unauthorized','Missing header rejected');
$check(S::authorize($good,'')==='unauthorized','Empty header rejected');
$check(S::authorize($good,str_repeat('k',47).'x')==='unauthorized','Wrong key rejected');
$check(S::authorize($good,['k'])==='unauthorized','Non-string header rejected');
$check(S::authorize($good,$good)==='ok','Right key accepted');

// Response shaping
$now=gmmktime(15,30,0,6,15,2026);$today=intdiv($now,86400);
$r=S::build(['ALPHA','OLD-ALPHA','BETA_2','missing','100','alpha','old-alpha'],
 [['tracking_code'=>'ALPHA','partner_program_id'=>'1'],['tracking_code'=>'BETA_2','partner_program_id'=>2]],
 [['tracking_code'=>'OLD-ALPHA','partner_program_id'=>1],['tracking_code'=>'BETA_2','partner_program_id'=>99]],
 [['id'=>1,'tracking_code'=>'ALPHA','program_status'=>'active','partner_status'=>'active','joined_at'=>'1767225600','email'=>'x@example.invalid','company_name'=>'Hidden'],
  ['id'=>2,'tracking_code'=>'BETA_2','program_status'=>'inactive','partner_status'=>'suspended','joined_at'=>1767312000]],
 [['partner_program_id'=>1,'total'=>12,'recent'=>'5']],
 [['partner_program_id'=>1,'day_number'=>$today,'clicks'=>2],['partner_program_id'=>1,'day_number'=>$today-119,'clicks'=>1],
  ['partner_program_id'=>1,'day_number'=>$today-120,'clicks'=>7],['partner_program_id'=>1,'day_number'=>$today-3,'clicks'=>'4'],['partner_program_id'=>1,'day_number'=>$today-1,'clicks'=>0]],
 [['partner_program_id'=>1,'conversions'=>'3','customers'=>2,'first_at'=>'1767398400','last_at'=>1767484800,'customer_key'=>'cus_hidden']],
 [['partner_program_id'=>1,'currency'=>'USD','amount'=>'29.00','commission'=>'5.80','pending'=>'5.80','payable'=>0,'paid'=>0,'rejected'=>'5.80'],
  ['partner_program_id'=>1,'currency'=>'usd','amount'=>'29.01','commission'=>'5.80','pending'=>0,'payable'=>0,'paid'=>'5.80','rejected'=>0],
  ['partner_program_id'=>1,'currency'=>'eur','amount'=>'19.00','commission'=>'3.80','pending'=>0,'payable'=>'3.80','paid'=>0,'rejected'=>0]],
 $now);
$json=json_encode($r,JSON_THROW_ON_ERROR);$d=json_decode($json,true);
$check($d['generatedAt']==='2026-06-15T15:30:00Z','generatedAt is ISO UTC');
$check(array_map('strval',array_keys($d['partners']))===['ALPHA','OLD-ALPHA','BETA_2','missing','100','alpha','old-alpha'],'Keys are the codes exactly as sent');
$check(str_contains($json,'"partners":{')&&str_contains($json,'"100":{"found":false}'),'Partners is a JSON object even for numeric codes');
$a=$d['partners']['ALPHA'];
$check($a['found']===true&&$a['trackingCode']==='ALPHA'&&$a['programStatus']==='active'&&$a['partnerStatus']==='active','Program fields');
$check($a['joinedAt']==='2026-01-01T00:00:00Z','joinedAt ISO');
$check($a['clicks']['total']===12&&$a['clicks']['last30Days']===5,'Click totals are ints');
$check(array_column($a['clicks']['byDay'],'day')===[gmdate('Y-m-d',($today-119)*86400),gmdate('Y-m-d',($today-3)*86400),'2026-06-15'],'byDay ascending, 120-day window, zero days dropped');
$check($a['clicks']['byDay'][1]['clicks']===4,'byDay clicks are ints');
$check($a['conversions']['count']===3&&$a['conversions']['customers']===2,'Conversion counts');
$check($a['conversions']['firstAt']==='2026-01-03T00:00:00Z'&&$a['conversions']['lastAt']==='2026-01-04T00:00:00Z','Conversion dates ISO');
$check(array_keys($a['conversions']['byCurrency'])===['eur','usd'],'Currencies lowercase, merged and sorted');
$usd=$a['conversions']['byCurrency']['usd'];
$check($usd==['amount'=>58.01,'commission'=>11.6,'pending'=>5.8,'payable'=>0.0,'paid'=>5.8,'rejected'=>5.8],'byCurrency aggregation rounded to cents');
$check($r['partners']->ALPHA['conversions']['byCurrency']['usd']['payable']===0.0,'byCurrency values are numbers');
$check($a['conversions']['byCurrency']['eur']['payable']===3.8,'Second currency kept separate');
$check($d['partners']['OLD-ALPHA']===$a,'Alias maps to its partner program with identical numbers');
$check($d['partners']['alpha']===['found'=>false]&&$d['partners']['old-alpha']===['found'=>false],'Matching is case-sensitive for codes and aliases');
$b=$d['partners']['BETA_2'];
$check($b['found']&&$b['trackingCode']==='BETA_2'&&$b['programStatus']==='inactive'&&$b['partnerStatus']==='suspended','Direct code wins over a conflicting alias');
$check($b['clicks']===['total'=>0,'last30Days'=>0,'byDay'=>[]],'Program without clicks');
$check($b['conversions']['count']===0&&$b['conversions']['firstAt']===null&&$b['conversions']['lastAt']===null,'Program without conversions');
$check(str_contains($json,'"byCurrency":{}'),'Empty byCurrency is a JSON object');
$check($d['partners']['missing']===['found'=>false],'Unknown code returns found=false only');
foreach(['email','company_name','contact_name','customer_key','cus_hidden','x@example.invalid','Hidden','ip_address','user_agent','stripe_payment_id','payment_email'] as $pii){
 $check(!str_contains($json,$pii),'No PII: '.$pii);
}
$check(S::byDayStart($now)===($today-119)*86400,'byDay window start');
$check(S::recentStart($now)===$now-30*86400,'last30Days window start');
$check(S::placeholders(3)==='?,?,?','Placeholders');
$reject(fn()=>S::placeholders(0),'No empty IN lists');

// Controller in an isolated process (in-memory database stub, no session)
$run=function(array $request):array{
 $out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/fixtures/partner-stats-request.php').' '.escapeshellarg(base64_encode(json_encode($request))));
 $result=json_decode((string)$out,true);
 if(!is_array($result))throw new RuntimeException('Controller fixture failed: '.$out);
 $result['json']=json_decode($result['body'],true);return $result;
};
$res=$run(['method'=>'POST','key'=>$good,'codes'=>'ALPHA','env'=>$good]);
$check($res['status']===405&&$res['queries']===0,'Non-GET is 405');
$res=$run(['key'=>$good,'codes'=>'ALPHA','env'=>null]);
$check($res['status']===503&&$res['json']===['error'=>'Not configured'],'Unset env is 503');
$res=$run(['key'=>str_repeat('k',20),'codes'=>'ALPHA','env'=>str_repeat('k',20)]);
$check($res['status']===503,'Short env is 503');
$res=$run(['key'=>'wrong','codes'=>'ALPHA','env'=>$good]);
$check($res['status']===401&&$res['json']===['error'=>'Unauthorized']&&$res['queries']===0,'Wrong key is 401');
$res=$run(['codes'=>'ALPHA','env'=>$good]);
$check($res['status']===401,'Missing header is 401');
$res=$run(['key'=>$good,'codes'=>'ab','env'=>$good]);
$check($res['status']===400&&is_string($res['json']['error']??null)&&$res['queries']===0,'Invalid codes are 400');
$res=$run(['key'=>$good,'env'=>$good]);
$check($res['status']===400,'Missing codes is 400');
$res=$run(['key'=>$good,'codes'=>'ALPHA,OLD-ALPHA,BETA_2,beta_2,nobody','env'=>$good]);
$check($res['status']===200&&$res['session']===PHP_SESSION_NONE,'Authorized read is 200 without a session');
$p=$res['json']['partners'];
$check($p['ALPHA']['found']&&$p['OLD-ALPHA']===$p['ALPHA']&&$p['nobody']===['found'=>false],'Controller maps aliases and unknown codes');
$check($p['ALPHA']['clicks']['total']===9&&count($p['ALPHA']['clicks']['byDay'])===2&&$p['ALPHA']['conversions']['byCurrency']['usd']['amount']==58,'Controller passes rows through the shaper');
$check($p['BETA_2']['trackingCode']==='BETA_2'&&$p['beta_2']===['found'=>false]&&!str_contains($res['body'],'never@example.invalid'),'Controller output has no partner email');
$check($res['queries']===7,'Fixed number of batched queries');
$res=$run(['key'=>$good,'codes'=>'nobody,other','env'=>$good]);
$check($res['status']===200&&$res['queries']===2,'Unknown codes skip stats queries');

// Router: run the real public/index.php; the stats route must answer before the portal session starts
$route=function(string $uri)use($good):array{
 $out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/fixtures/partner-stats-router.php').' '.escapeshellarg(base64_encode(json_encode(['uri'=>$uri,'key'=>$good]))));
 $result=json_decode((string)$out,true);
 if(!is_array($result))throw new RuntimeException('Router fixture failed: '.$out);
 $result['json']=json_decode((string)$result['body'],true);return $result;
};
foreach(['/internal/partner-stats?codes=nobody','/internal/partner-stats/?codes=nobody'] as $uri){
 $res=$route($uri);
 $check($res['status']===200&&($res['json']['partners']['nobody']??null)===['found'=>false],'Entry point serves stats for '.$uri);
 $check($res['handler']===false&&$res['session']===PHP_SESSION_NONE&&$res['error']===null,'Entry point skips the portal session for '.$uri);
}
foreach(['/internal/partner-stats-x?codes=nobody','/admin/internal/partner-stats?codes=nobody','/'] as $uri){
 $res=$route($uri);
 $check($res['handler']===true&&$res['json']===null,'Other routes still reach the portal session: '.$uri);
}
echo 'Partner stats checks passed: '.$checks.PHP_EOL;
