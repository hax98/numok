const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
function bridgeHarness(rows,{overflow=false,invoices={},intents={},project='repostit-91b0e'}={}){
 const queries=[];let authReads=0,stripeReads=0;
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
   invoices:{list:async({customer})=>({data:invoices[customer]||[],has_more:false})},
   paymentIntents:{retrieve:async id=>{if(!intents[id])throw Error('Missing fixture');return intents[id];}}
  };},
  './rules':require('./rules'),'./analytics':{},'./portalSync':{},'./environment':{...require('./environment'),stripeKey:()=> 'synthetic-only'}
 };
 const context={exports:{},require:name=>{if(!Object.hasOwn(modules,name))throw Error('Unexpected dependency '+name);return modules[name];},process:{env:{GCLOUD_PROJECT:project}},console:{error:()=>{},log:()=>{}},Date};
 vm.runInNewContext(fs.readFileSync(require.resolve('./index.js'),'utf8'),context,{timeout:1000});
 return {queries,counts:()=>({authReads,stripeReads}),async invoke(body,secret='a'.repeat(40)){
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
