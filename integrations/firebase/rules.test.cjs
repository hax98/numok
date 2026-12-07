const test=require('node:test'),assert=require('node:assert/strict');
const {safeEqual,referral,invoiceAttribution,accountSnapshot,hash,mapConcurrent}=require('./rules');
test('bridge authentication fails closed',()=>{assert.equal(safeEqual('', ''),false);assert.equal(safeEqual('a'.repeat(40),'a'.repeat(40)),true);assert.equal(safeEqual('b'.repeat(40),'a'.repeat(40)),false);});
test('first-touch creator code takes precedence',()=>{assert.equal(referral({referralData:{via:'alice',ref:'bob'}},['bob']),null);assert.equal(referral({referralData:{via:'alice',utm_content:'clip1'}},['alice']).contentToken,'clip1');});
test('test accounts never become creator referrals',()=>assert.equal(referral({isTestAccount:true,referralData:{via:'alice'}},['alice']),null));
test('explicit signup code qualifies without optional attribution',()=>{
 for(const type of ['ref','affiliate'])assert.deepEqual(referral({signupReferralCode:{type,code:'alice'}},['alice']),{code:'alice',contentToken:null});
});
test('explicit code does not reassign an established first touch',()=>{
 const data={referralData:{via:'alice',utm_content:'clip1'},signupReferralCode:{type:'ref',code:'bob'}};
 assert.equal(referral(data,['bob']),null);assert.deepEqual(referral(data,['alice']),{code:'alice',contentToken:'clip1'});
});
test('invalid or unrequested signup codes and test accounts are excluded',()=>{
 for(const explicit of [{type:'untrusted',code:'alice'},{code:'alice'},{type:'ref',code:'alice/other'},{type:'ref',code:123},{type:'ref',code:'other'}])assert.equal(referral({signupReferralCode:explicit},['alice']),null);
 for(const flag of ['isTestAccount','isTest','testAccount'])assert.equal(referral({[flag]:true,signupReferralCode:{type:'ref',code:'alice'}},['alice']),null);
});
test('explicit-only attribution does not borrow an unrelated content token',()=>assert.deepEqual(referral({referralData:{utm_content:'unrelated'},signupReferralCode:{type:'ref',code:'alice'}},['alice']),{code:'alice',contentToken:null}));
test('signup via links (hax98/repostit#778) are partner codes',()=>{
 assert.deepEqual(referral({signupReferralCode:{type:'via',code:'alice'}},['alice']),{code:'alice',contentToken:null});
 assert.deepEqual(referral({signupReferralCode:{type:'via',code:'alice'}},['alice'],new Set(['alice'])),{code:'alice',contentToken:null});
});
test('a genuine stored signup code wins over a different genuine analytics code',()=>{
 // Same code Repostit writes to Stripe as numok_tracking_code (hax98/repostit#777).
 const data={referralData:{via:'AliceOld',utm_content:'original'},signupReferralCode:{type:'ref',code:'bob'}};
 const catalog=new Set(['AliceOld','AliceNew','bob']);
 assert.equal(referral(data,['AliceOld','AliceNew'],catalog),null);
 assert.deepEqual(referral(data,['bob'],catalog),{code:'bob',contentToken:null});
});
test('a known analytics alias is the fallback when the signup code is not a partner code',()=>{
 const catalog=new Set(['AliceOld','AliceNew','bob']);
 for(const signupReferralCode of [undefined,{type:'ref',code:'typo_code'}]){
  const data={referralData:{via:'AliceOld',utm_content:'original'},signupReferralCode};
  assert.deepEqual(referral(data,['AliceOld','AliceNew'],catalog),{code:'AliceOld',contentToken:'original'});
 }
 assert.equal(referral({referralData:{via:'rp_owned'},signupReferralCode:{type:'ref',code:'typo_code'}},['typo_code'],catalog),null);
});
test('the content token follows the link that carried the winning code',()=>{
 const catalog=new Set(['alice','bob']);
 assert.deepEqual(referral({referralData:{via:'alice',utm_content:'clip1'},signupReferralCode:{type:'via',code:'alice'}},['alice'],catalog),{code:'alice',contentToken:'clip1'});
 assert.deepEqual(referral({referralData:{via:'rp_owned',ref:'alice',utm_content:'clip1'}},['alice'],catalog),{code:'alice',contentToken:null});
});
test('an invoice explicitly naming a different genuine partner remains unresolved',()=>{
 const catalog=new Set(['alice','bob']),attribution={code:'alice',contentToken:null};
 assert.equal(invoiceAttribution({via:'rp_owned',numok_tracking_code:'bob'},attribution,catalog),null);
 assert.deepEqual(invoiceAttribution({via:'rp_owned',utm_content:'other'},attribution,catalog),{contentToken:null});
 assert.deepEqual(invoiceAttribution({via:'alice',utm_content:'match'},attribution,catalog),{contentToken:'match'});
});
test('free access is not a paid subscription and expires',()=>{const now=Date.now(),data={complimentaryPublishingAccess:{plan:'influencer',startsAt:new Date(now-1000),endsAt:new Date(now+1000),grantedBy:'admin',requestId:'approved'},subscription:{plan:'free'}};assert.equal(accountSnapshot(data,now).grantState,'active');assert.equal(accountSnapshot(data,now).billingPlan,'free');assert.equal(accountSnapshot(data,now+2000).influencerExpiresAt,null);});
test('privacy hash is stable and opaque',()=>{assert.equal(hash('uid').length,64);assert.equal(hash('uid'),hash('uid'));});
test('Unicode secret mismatch fails closed without throwing',()=>assert.equal(safeEqual('é'.repeat(40),'a'.repeat(40)),false));
test('billing sync concurrency is bounded',async()=>{let active=0,max=0;const result=await mapConcurrent([1,2,3,4,5],2,async v=>{active++;max=Math.max(max,active);await Promise.resolve();active--;return v*2;});assert.ok(max<=2);assert.deepEqual(result,[2,4,6,8,10]);});
