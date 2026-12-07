const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
function bridgeHarness(rows,{overflow=false,invoices={},intents={},project='repostit-91b0e'}={}){
 const queries=[],invoiceLists=[];let authReads=0,stripeReads=0;
 const db={collection(name){
  return {where(path,operator,codes){
   assert.equal(operator,name==='users'?'in':'==');
   return {limit(bound){return {async get(){
    if(name==='publishAttempts')return {docs:[],size:0};
    queries.push({path,codes,bound});
    const matches=rows.filter(r=>codes.includes(path.split('.').reduce((v,k)=>v?.[k],r.data)));
    return {docs:matches.map(r=>({id:r.id,data:()=>r.data})),size:overflow?1001:matches.length};
   }}}};
  }};
 }};
 const auth={async getUser(uid){authReads++;const r=rows.find(r=>r.id===uid);return {uid,email:r.data.email,disabled:r.data.disabled||false,metadata:{creationTime:'2026-10-10T10:00:00Z'}};}};
 const modules={
  'firebase-functions/v2/https':{onRequest:(_,handler)=>handler},
  'firebase-functions/v2/scheduler':{onSchedule:()=>()=>{}},
  'firebase-functions/params':{defineSecret:()=>({value:()=> 'a'.repeat(40)})},
  'firebase-admin/app':{initializeApp:()=>{}},
  'firebase-admin/auth':{getAuth:()=>auth},
  'firebase-admin/firestore':{getFirestore:()=>db},
  stripe:function(){stripeReads++;return {
   invoices:{list:async({customer,limit,starting_after})=>{
    invoiceLists.push(customer);
    const all=invoices[customer]||[],start=starting_after?all.findIndex(i=>i.id===starting_after)+1:0;
    return {data:all.slice(start,start+limit),has_more:start+limit<all.length};
   }},
   paymentIntents:{retrieve:async id=>{if(!intents[id])throw Error('Missing fixture');return intents[id];}}
  };},
  './rules':require('./rules'),'./analytics':{},'./portalSync':{},'./environment':{...require('./environment'),stripeKey:()=> 'synthetic-only'}
 };
 const context={exports:{},require:name=>{if(!Object.hasOwn(modules,name))throw Error('Unexpected dependency '+name);return modules[name];},process:{env:{GCLOUD_PROJECT:project}},console:{error:()=>{},log:()=>{}},Date};
 vm.runInNewContext(fs.readFileSync(require.resolve('./index.js'),'utf8'),context,{timeout:1000});
 return {queries,invoiceLists,counts:()=>({authReads,stripeReads}),async invoke(body,secret='a'.repeat(40)){
  let status=200,payload;const response={set:()=>response,status:n=>{status=n;return response;},json:p=>{payload=p;return response;}};
  await context.exports.partnerPortalBridge({method:'POST',body,get:()=>secret},response);
  return {status,payload};
 }};
}
const user=(id,data)=>({id,data:{email:id+'@example.test',...data}});
test('bridge discovers explicit-only signup without optional analytics and deduplicates overlapping records',async()=>{
 const h=bridgeHarness([user('explicit',{signupReferralCode:{type:'ref',code:'alice'}}),user('both',{referralData:{via:'alice'},signupReferralCode:{type:'ref',code:'alice'}})]);
 const r=await h.invoke({action:'referrals',codes:['alice'],excludeEmail:'creator@example.test'});
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,2);assert.equal(new Set(r.payload.referrals.map(x=>x.customerHash)).size,2);assert.equal(r.payload.payments.length,0);
 assert.equal(h.counts().authReads,2);assert.equal(h.counts().stripeReads,0);
 assert.ok(h.queries.every(q=>q.bound===1001&&q.codes.length===1&&q.codes[0]==='alice'));
 assert.ok(h.queries.some(q=>q.path==='signupReferralCode.code'));
});
test('bridge keeps self, disabled, test and conflicting first-touch users outside the cohort',async()=>{
 const explicit={type:'ref',code:'alice'};
 const h=bridgeHarness([user('self',{signupReferralCode:explicit}),user('disabled',{signupReferralCode:explicit,disabled:true}),user('test',{signupReferralCode:explicit,isTest:true}),user('conflict',{signupReferralCode:explicit,referralData:{via:'other'}})]);
 const r=await h.invoke({action:'referrals',codes:['alice'],excludeUid:'self'});
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,0);assert.equal(r.payload.payments.length,0);
});
test('explicit lookup retains bounded fail-closed behavior and bridge authentication',async()=>{
 const h=bridgeHarness([],{overflow:true});
 const denied=await h.invoke({action:'referrals',codes:['alice']},'bad');assert.equal(denied.status,401);assert.equal(h.queries.length,0);
 const r=await h.invoke({action:'referrals',codes:['alice']});assert.equal(r.status,413);assert.equal(h.counts().authReads,0);assert.equal(h.counts().stripeReads,0);
});
test('a known signup partner wins over unrecognized legacy analytics and invoice codes',async()=>{
 const h=bridgeHarness([user('buyer',{signupReferralCode:{type:'ref',code:'alice'},referralData:{via:'rp_owned',utm_content:'old-content'},subscription:{customerId:'cus_buyer'}})],{
  invoices:{cus_buyer:[{id:'in_test',livemode:true,amount_paid:5000,subscription:'sub_test',currency:'usd',created:1790000000,
   subscription_details:{metadata:{via:'rp_owned',utm_content:'old-content'}},payment_intent:'pi_test'}]},
  intents:{pi_test:{latest_charge:{amount_refunded:1000,disputed:false}}}
 });
 const r=await h.invoke({action:'referrals',codes:['alice'],partnerCodeCatalog:['alice','bob']});
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,1);
 assert.equal(r.payload.referrals[0].code,'alice');assert.equal(r.payload.referrals[0].contentToken,null);
 assert.equal(r.payload.payments.length,1);assert.equal(r.payload.payments[0].code,'alice');
 assert.equal(r.payload.payments[0].amountCents,4000);assert.equal(r.payload.payments[0].contentToken,null);
});
test('the winning partner is independent of the requested partner batch',async()=>{
 const h=bridgeHarness([user('buyer',{signupReferralCode:{type:'ref',code:'alice'},referralData:{via:'bob',utm_content:'bob-content'}})]);
 const catalog=['alice','bob'];
 const a=await h.invoke({action:'referrals',codes:['alice'],partnerCodeCatalog:catalog});
 const b=await h.invoke({action:'referrals',codes:['bob'],partnerCodeCatalog:catalog});
 const both=await h.invoke({action:'referrals',codes:['alice','bob'],partnerCodeCatalog:catalog});
 assert.equal(a.payload.referrals.length,1);assert.equal(b.payload.referrals.length,0);
 assert.equal(a.payload.referrals[0].code,'alice');assert.equal(a.payload.referrals[0].contentToken,null);
 assert.equal(both.payload.referrals.length,1);assert.equal(both.payload.referrals[0].code,'alice');
});
test('the referral and its Checkout invoice agree on the partner (hax98/repostit#777)',async()=>{
 // Analytics via=bob, stored signup code alice; Checkout metadata carries only numok_tracking_code=alice.
 const h=bridgeHarness([user('buyer',{signupReferralCode:{type:'via',code:'alice'},referralData:{via:'bob'},subscription:{customerId:'cus_buyer'}})],{
  invoices:{cus_buyer:[{id:'in_new',livemode:true,amount_paid:2000,subscription:'sub_new',currency:'usd',created:1790000000,
   subscription_details:{metadata:{numok_tracking_code:'alice'}}}]}
 });
 const r=await h.invoke({action:'referrals',codes:['alice'],partnerCodeCatalog:['alice','bob']});
 assert.equal(r.payload.referrals.length,1);
 assert.deepEqual(Array.from(r.payload.payments,p=>[p.code,p.invoiceId,p.amountCents]).map(x=>Array.from(x)),[['alice','in_new',2000]]);
 const bob=await h.invoke({action:'referrals',codes:['bob'],partnerCodeCatalog:['alice','bob']});
 assert.equal(bob.payload.referrals.length,0);assert.equal(bob.payload.payments.length,0);
});
test('malformed or incomplete authoritative catalog fails before querying Firestore',async()=>{
 const h=bridgeHarness([]);
 for(const partnerCodeCatalog of [[],['bob'],['alice','a/b'],Array(5001).fill('alice')]) {
  const r=await h.invoke({action:'referrals',codes:['alice'],partnerCodeCatalog});assert.equal(r.status,400);
 }
 assert.equal(h.queries.length,0);
});
test('isolated staging can reconcile test payments without permitting them in production',async()=>{
 const rows=[user('buyer',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_buyer'}})];
 const invoice={livemode:false,amount_paid:5000,subscription:'sub_test',currency:'usd',created:1790000000};
 const invoices={cus_buyer:[{...invoice,id:'in_test'},{...invoice,id:'in_live',livemode:true},{...invoice,id:'in_trial',amount_paid:0}]};
 const body={action:'referrals',codes:['alice'],partnerCodeCatalog:['alice']};
 const stage=await bridgeHarness(rows,{project:'repostit-dev',invoices}).invoke(body);
 const prod=await bridgeHarness(rows,{invoices}).invoke(body);
 assert.deepEqual(Array.from(stage.payload.payments,p=>p.invoiceId),['in_test']);
 assert.deepEqual(Array.from(prod.payload.payments,p=>p.invoiceId),['in_live']);
});
const paid=(id,extra={})=>({id,livemode:true,amount_paid:2000,subscription:'sub_'+id,currency:'usd',created:1790000000,...extra});
// Payloads are built inside the vm realm; copy them before deepEqual.
const plain=v=>JSON.parse(JSON.stringify(v));
const alice={action:'referrals',codes:['alice'],partnerCodeCatalog:['alice','bob']};
test('a Clips-only subscriber earns commission through the Clips Stripe customer',async()=>{
 const h=bridgeHarness([user('clips',{signupReferralCode:{type:'ref',code:'alice'},clipsSubscription:{customerId:'cus_clips'}})],{
  invoices:{cus_clips:[paid('in_clips',{subscription_details:{metadata:{numok_tracking_code:'alice'}}})]}
 });
 const r=await h.invoke(alice);
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,1);assert.equal(r.payload.referrals[0].stripeCustomerId,'cus_clips');
 assert.deepEqual(plain(r.payload.payments).map(p=>[p.invoiceId,p.customerKey,p.amountCents,p.code]),[['in_clips','cus_clips',2000,'alice']]);
});
test('Repostit and Clips customers are each credited once with their own customer key',async()=>{
 const h=bridgeHarness([user('both',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'},stripeCustomerId:'cus_main',clipsSubscription:{customerId:'cus_clips'}})],{
  invoices:{cus_main:[paid('in_main',{payment_intent:'pi_main'})],cus_clips:[paid('in_clips',{metadata:{via:'bob'}}),paid('in_clips_ok')]},
  intents:{pi_main:{latest_charge:{amount_refunded:500,disputed:true}}}
 });
 const r=await h.invoke(alice);
 assert.equal(r.status,200);assert.equal(r.payload.referrals[0].stripeCustomerId,'cus_main');
 assert.deepEqual(h.invoiceLists,['cus_main','cus_clips']);
 // in_clips carries a conflicting partner code and stays excluded, as on #16.
 assert.deepEqual(plain(r.payload.payments).map(p=>[p.invoiceId,p.customerKey,p.amountCents,p.disputed]),[['in_main','cus_main',1500,true],['in_clips_ok','cus_clips',2000,false]]);
});
test('a Clips customer shared with the primary customer is listed and counted once',async()=>{
 const h=bridgeHarness([user('shared',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_same'},clipsSubscription:{customerId:'cus_same'}}),
  user('invalid',{signupReferralCode:{type:'ref',code:'alice'},clipsSubscription:{customerId:'not-a-customer'}})],{
  invoices:{cus_same:[paid('in_one'),paid('in_two')]}
 });
 const r=await h.invoke(alice);
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,2);
 assert.deepEqual(h.invoiceLists,['cus_same']);
 assert.deepEqual(plain(r.payload.payments).map(p=>p.invoiceId),['in_one','in_two']);
});
test('the same invoice reached through two customers or users is reported once',async()=>{
 const dup=paid('in_dup');
 const h=bridgeHarness([user('a',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_a'},clipsSubscription:{customerId:'cus_b'}})],{
  invoices:{cus_a:[dup],cus_b:[dup]}
 });
 const r=await h.invoke(alice);
 assert.deepEqual(plain(r.payload.payments).map(p=>[p.invoiceId,p.customerKey]),[['in_dup','cus_a']]);
});
test('the 1000-invoice history bound counts invoices across all customers',async()=>{
 const many=(prefix,n)=>Array.from({length:n},(_,i)=>paid(prefix+i));
 const row=user('big',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'},clipsSubscription:{customerId:'cus_clips'}});
 const over=await bridgeHarness([row],{invoices:{cus_main:many('in_m',600),cus_clips:many('in_c',500)}}).invoke(alice);
 assert.equal(over.status,503);
 const exact=await bridgeHarness([row],{invoices:{cus_main:many('in_m',600),cus_clips:many('in_c',400)}}).invoke(alice);
 assert.equal(exact.status,200);assert.equal(exact.payload.payments.length,1000);
 assert.equal(new Set(exact.payload.payments.map(p=>p.invoiceId)).size,1000);
});
test('one user paying for Repostit and Clips is one subscriber across both customer keys',async()=>{
 const h=bridgeHarness([user('both',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'},clipsSubscription:{customerId:'cus_clips'}}),
  user('other',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_other'}})],{
  invoices:{cus_main:[paid('in_main')],cus_clips:[paid('in_clips')],cus_other:[paid('in_other')]}
 });
 const r=await h.invoke(alice);
 assert.equal(r.status,200);
 const payments=plain(r.payload.payments),byInvoice=Object.fromEntries(payments.map(p=>[p.invoiceId,p]));
 assert.deepEqual([byInvoice.in_main.customerKey,byInvoice.in_clips.customerKey],['cus_main','cus_clips']);
 assert.match(byInvoice.in_main.subscriberKey,/^[a-f0-9]{64}$/);
 assert.equal(byInvoice.in_clips.subscriberKey,byInvoice.in_main.subscriberKey);
 assert.notEqual(byInvoice.in_other.subscriberKey,byInvoice.in_main.subscriberKey);
 // The subscriber key is the referral's customerHash, the one per-user identity the portal already stores.
 assert.deepEqual(new Set(plain(r.payload.referrals).map(x=>x.customerHash)),new Set(payments.map(p=>p.subscriberKey)));
 assert.equal(new Set(payments.map(p=>p.customerKey)).size,3);
 assert.equal(new Set(payments.map(p=>p.subscriberKey)).size,2);
});
test('App Store and Google Play subscriptions never earn commission (web Stripe purchases only)',async()=>{
 const h=bridgeHarness([user('mobile',{signupReferralCode:{type:'ref',code:'alice'},
  subscription:{plan:'pro',status:'active',provider:'apple',originalTransactionId:'2000000123456789'},
  clipsSubscription:{plan:'pro',status:'active',provider:'google_play',customerId:'GPA.1234-5678-9012-34567'}})]);
 const r=await h.invoke(alice);
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,1);assert.equal(r.payload.referrals[0].stripeCustomerId,null);
 assert.equal(r.payload.payments.length,0);assert.equal(h.counts().stripeReads,0);assert.deepEqual(h.invoiceLists,[]);
});
