const test=require('node:test'),assert=require('node:assert/strict');
const {safeEqual,referral,candidates,creditCode,accountSnapshot,hash,mapConcurrent}=require('./rules');
test('bridge authentication fails closed',()=>{assert.equal(safeEqual('', ''),false);assert.equal(safeEqual('a'.repeat(40),'a'.repeat(40)),true);assert.equal(safeEqual('b'.repeat(40),'a'.repeat(40)),false);});
test('a non-partner first touch no longer hides a partner code',()=>{assert.deepEqual(referral({referralData:{via:'alice',ref:'bob'}},['bob']),{code:'bob',contentToken:null});assert.equal(referral({referralData:{via:'alice',utm_content:'clip1'}},['alice']).contentToken,'clip1');});
test('test accounts never become creator referrals',()=>assert.equal(referral({isTestAccount:true,referralData:{via:'alice'}},['alice']),null));
test('explicit signup code qualifies without optional attribution',()=>{
 for(const type of ['ref','affiliate'])assert.deepEqual(referral({signupReferralCode:{type,code:'alice'}},['alice']),{code:'alice',contentToken:null});
});
test('server-written signup code wins over browser referral data when it matches',()=>{
 const data={referralData:{via:'alice',utm_content:'clip1'},signupReferralCode:{type:'ref',code:'bob'}};
 assert.deepEqual(referral(data,['bob']),{code:'bob',contentToken:null});assert.deepEqual(referral(data,['alice']),{code:'alice',contentToken:'clip1'});
 assert.deepEqual(referral(data,['alice','bob']),{code:'bob',contentToken:null});
});
test('creator /go/ signup is kept when an older owned-content ref exists',()=>{
 const data={referralData:{ref:'rp_carousel-001',utm_content:'owned'},signupReferralCode:{type:'ref',code:'creator1'}};
 assert.deepEqual(referral(data,['creator1']),{code:'creator1',contentToken:null});
 assert.deepEqual(candidates(data),['creator1','rp_carousel-001']);
});
test('signup code that also appears in referral data keeps its content token',()=>assert.deepEqual(referral({referralData:{via:'alice',utm_content:'clip1'},signupReferralCode:{type:'ref',code:'alice'}},['alice']),{code:'alice',contentToken:'clip1'}));
test('candidates ignore malformed values and duplicates',()=>assert.deepEqual(candidates({referralData:{via:'a/b',ref:'alice',affiliate:'alice',referral_ref:12},signupReferralCode:{type:'via',code:'zed'}}),['alice']));
test('invoice credit: attribution code unless a higher-ranked user code names the invoice',()=>{
 const signedA={referralData:{via:'bob',ref:'rp_x'},signupReferralCode:{type:'ref',code:'alice'}};
 const a=referral(signedA,['alice']),b=referral(signedA,['bob']);
 assert.equal(creditCode(signedA,a,null),'alice');
 assert.equal(creditCode(signedA,a,'alice'),'alice');
 assert.equal(creditCode(signedA,a,'carol'),'alice','later click on an unrelated partner link');
 assert.equal(creditCode(signedA,a,'bob'),'alice','lower-ranked code on the invoice');
 assert.equal(creditCode(signedA,a,'rp_x'),'alice','owned-content ref on the invoice');
 assert.equal(creditCode(signedA,b,'alice'),null,'signup partner outranks the browser first touch');
 assert.equal(creditCode(signedA,null,'alice'),null);
});
test('invalid or unrequested signup codes and test accounts are excluded',()=>{
 for(const explicit of [{type:'via',code:'alice'},{type:'ref',code:'alice/other'},{type:'ref',code:123},{type:'ref',code:'other'}])assert.equal(referral({signupReferralCode:explicit},['alice']),null);
 for(const flag of ['isTestAccount','isTest','testAccount'])assert.equal(referral({[flag]:true,signupReferralCode:{type:'ref',code:'alice'}},['alice']),null);
});
test('explicit-only attribution does not borrow an unrelated content token',()=>assert.deepEqual(referral({referralData:{utm_content:'unrelated'},signupReferralCode:{type:'ref',code:'alice'}},['alice']),{code:'alice',contentToken:null}));
test('free access is not a paid subscription and expires',()=>{const now=Date.now(),data={complimentaryPublishingAccess:{plan:'influencer',startsAt:new Date(now-1000),endsAt:new Date(now+1000),grantedBy:'admin',requestId:'approved'},subscription:{plan:'free'}};assert.equal(accountSnapshot(data,now).grantState,'active');assert.equal(accountSnapshot(data,now).billingPlan,'free');assert.equal(accountSnapshot(data,now+2000).influencerExpiresAt,null);});
test('privacy hash is stable and opaque',()=>{assert.equal(hash('uid').length,64);assert.equal(hash('uid'),hash('uid'));});
test('Unicode secret mismatch fails closed without throwing',()=>assert.equal(safeEqual('é'.repeat(40),'a'.repeat(40)),false));
test('billing sync concurrency is bounded',async()=>{let active=0,max=0;const result=await mapConcurrent([1,2,3,4,5],2,async v=>{active++;max=Math.max(max,active);await Promise.resolve();active--;return v*2;});assert.ok(max<=2);assert.deepEqual(result,[2,4,6,8,10]);});
