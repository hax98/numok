<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
use Numok\Services\GrowthPartners as G;
$checks=0;
$check=function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);$checks++;};
$reject=function(callable $fn,string $name)use($check):void{$rejected=false;try{$fn();}catch(InvalidArgumentException $e){$rejected=true;}$check($rejected,$name);};

$partners=[
 ['id'=>1,'email'=>'gary@jackrighteous.com','company_name'=>'Jack Righteous','contact_name'=>'Gary Whittaker','status'=>'active','created_at'=>'2026-11-10 10:00:00'],
 ['id'=>2,'email'=>'hello@stormsmama.com','company_name'=>"Storm's Mama",'contact_name'=>'Shalaya Bradley','status'=>'active','created_at'=>'2026-10-19 10:00:00'],
 ['id'=>3,'email'=>'quiet@example.com','company_name'=>'','contact_name'=>'Quiet One','status'=>'pending','created_at'=>'2026-10-01 10:00:00'],
];
$codes=[1=>['GaryJR'],2=>['c167887819a233b4'],3=>[]];
$stats=[
 'GaryJR'=>['found'=>true,'clicks'=>['total'=>12],'conversions'=>['customers'=>1,'byCurrency'=>['usd'=>['amount'=>14.0,'commission'=>2.8]]]],
 'c167887819a233b4'=>['found'=>true,'clicks'=>['total'=>0],'conversions'=>['customers'=>0,'byCurrency'=>[]]],
];
$overview=['available'=>true,'partners'=>[
 ['prospectId'=>'p1','matchedCodes'=>['GaryJR'],'matchedEmails'=>[],'partnerCode'=>'GaryJR','url'=>'https://jackrighteous.com','status'=>'published','waitingOnUs'=>true,'waitingDays'=>7,
  'lastContactAt'=>'2026-12-08T11:00:00Z','nextStep'=>'Reply',
  'content'=>[['kind'=>'content','url'=>'https://jackrighteous.com/a','publishedAt'=>'2026-12-08T10:00:00Z','check'=>['linkKind'=>'partner_link']]],
  'conversation'=>[['from'=>'partner','type'=>'replied','text'=>'What about 2027?','at'=>'2026-12-08T11:00:00Z','platform'=>'email']]],
 ['prospectId'=>'p2','matchedCodes'=>[],'matchedEmails'=>['hello@stormsmama.com'],'partnerCode'=>null,'status'=>'listed','waitingOnUs'=>false,
  'content'=>[['kind'=>'listing','url'=>'https://stormsmama.com/deals-offers/','publishedAt'=>'2026-10-20T10:00:00Z','check'=>['linkKind'=>'old_link']]],'conversation'=>[]],
],'signupsByCode'=>['GaryJR'=>['signups'=>3,'qualified'=>1,'paying'=>1]]];

$rows=G::rows($partners,$codes,$stats,$overview);
$byId=[];foreach($rows as $r)$byId[$r['id']]=$r;
$check($rows[0]['id']===1,'Partners waiting on a reply come first');
$check($byId[1]['status']==='published' && $byId[1]['published']===1 && $byId[1]['clicks']===12 && $byId[1]['paying']===1,'Growth content joins portal numbers by code');
$check($byId[1]['signups']===3 && $byId[1]['qualified']===1 && abs($byId[1]['commission']-2.8)<0.001,'Signups and commission');
$check($byId[2]['status']==='listed' && $byId[2]['linkKinds']===['old_link'],'Matched by email when the code is not in Growth');
$check($byId[3]['status']==='nothing_yet' && !$byId[3]['inGrowth'] && !$byId[3]['tracked'] && $byId[3]['name']==='Quiet One','A partner Growth does not know');
$totals=G::totals($rows);
$check($totals['partners']===3 && $totals['published']===1 && $totals['listed']===1 && $totals['nothing_yet']===1,'Totals by status');
$check(count($totals['waiting'])===1 && count($totals['badLinks'])===1 && $totals['clicks']===12,'Needs-you lists');

$check(G::displayName(['company_name'=>'gidgey@gmail.com','contact_name'=>'Bridget Willard','email'=>'gidgey@gmail.com'])==='Bridget Willard','An email as company shows the person');
$check(G::waiting(0)==='Waiting on you · today' && G::waiting(1)==='Waiting on you · 1 day' && G::waiting(32)==='Waiting on you · 32 days','Waiting labels');
$extra=[['id'=>9,'email'=>'new@x.test','company_name'=>'Fresh','contact_name'=>'','status'=>'active','created_at'=>'2026-12-01']];
$o2=$overview; $o2['partners'][]=['prospectId'=>'p9','matchedCodes'=>[],'matchedEmails'=>['new@x.test'],'status'=>'listed','waitingOnUs'=>true,'waitingDays'=>0,'content'=>[],'conversation'=>[]];
$sorted=G::rows(array_merge($partners,$extra),$codes+[9=>[]],$stats,$o2);
$check($sorted[0]['id']===9 && $sorted[1]['id']===1,'Newest message waiting on us comes first');
$mixed=G::rows([$partners[0]],[1=>['GaryJR']],$stats,['partners'=>[['prospectId'=>'p1','matchedCodes'=>['GaryJR'],'status'=>'published','content'=>[['kind'=>'content','check'=>['linkKind'=>'none']],['kind'=>'listing','check'=>['linkKind'=>'partner_link']]],'conversation'=>[]]],'signupsByCode'=>[]]);
$check($mixed[0]['linkKinds']===['partner_link','none'],'Good link listed first');

// Growth unavailable: rows still render from portal data.
$down=G::rows($partners,$codes,$stats,['available'=>false,'partners'=>[],'signupsByCode'=>[]]);
$check(count($down)===3 && $down[0]['status']==='nothing_yet','Rows survive Growth being down');

// Free year: the strongest grant wins; an unknown email has no account.
$o3=$overview;
$o3['partners'][0]['freeAccess']=['account'=>true,'state'=>'active','source'=>'creator_pass','endsAt'=>'2027-04-01T00:00:00Z','daysLeft'=>106];
$o3['freeAccessByEmail']=['gary@jackrighteous.com'=>['account'=>true,'state'=>'expired','source'=>'manual','endsAt'=>'2026-11-01T00:00:00Z','daysLeft'=>null],'hello@stormsmama.com'=>['account'=>true,'state'=>'none'],'quiet@example.com'=>['account'=>false,'state'=>'none']];
$free=[];foreach(G::rows($partners,$codes,$stats,$o3) as $r)$free[$r['id']]=$r['freeAccess'];
$check($free[1]['state']==='active' && $free[2]['state']==='none' && empty($free[3]['account']),'Free year per partner');
$check(G::freeLabel($free[1])===['Active','106 days left'] && G::freeLabel($free[2])===['Not given',''] && G::freeLabel($free[3])[0]==='No account' && G::freeLabel(null)===['—',''],'Free year labels');
$check(G::totals(G::rows($partners,$codes,$stats,$o3))['freeActive']===1 && $down[0]['freeAccess']===null,'Free year total, unknown when Growth is down');

// Form parsing
$a=G::activityFromForm(['kind'=>'content','url'=>'https://jackrighteous.com/a','format'=>'blog_post','date'=>'2026-12-08']);
$check($a['kind']==='content' && $a['occurredAt']==='2026-12-08T12:00:00Z' && $a['format']==='blog_post' && str_starts_with($a['idempotencyKey'],'k'),'Content form');
$check(G::activityFromForm(['kind'=>'content','url'=>'https://jackrighteous.com/a'])['idempotencyKey']===$a['idempotencyKey'],'Same link logs once');
$m=G::activityFromForm(['kind'=>'message','from'=>'us','platform'=>'email','text'=>' Thanks! ']);
$check($m===['kind'=>'message','from'=>'us','platform'=>'email','text'=>'Thanks!'],'Message form');
$check(G::activityFromForm(['kind'=>'message','from'=>'partner','platform'=>'fax','text'=>'hi'])['platform']==='other','Unknown platform becomes other');
$reject(fn()=>G::activityFromForm(['kind'=>'content','url'=>'javascript:alert(1)']),'Only http(s) links');
$reject(fn()=>G::activityFromForm(['kind'=>'content','url'=>'https://x.test/a','date'=>'08/12/2026']),'Date format');
$reject(fn()=>G::activityFromForm(['kind'=>'message','from'=>'partner','text'=>'']),'Message needs text');
$reject(fn()=>G::activityFromForm(['kind'=>'message','from'=>'them','text'=>'x']),'Message needs a sender');
$reject(fn()=>G::activityFromForm(['kind'=>'payout']),'Unknown kind');

// Dates
$now=strtotime('2026-12-15T12:00:00Z');
$check(G::day('2026-12-08T10:00:00Z',$now)==='8 Dec' && G::day('2026-12-15T01:00:00Z',$now)==='today' && G::day(null,$now)==='—' && G::day('2025-11-01T00:00:00Z',$now)==='1 Nov 2025','Day labels');
echo "growth-partners: $checks checks passed\n";
