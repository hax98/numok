const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
function bridgeHarness(rows,{overflow=false,invoices=null,charges={}}={}){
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
  stripe:function(){stripeReads++;if(!invoices)throw Error('Unexpected billing request for free fixture');return {
   invoices:{async list({customer,starting_after}){invoiceLists.push(customer);assert.equal(starting_after,undefined);return {data:invoices[customer]||[],has_more:false};}},
   paymentIntents:{async retrieve(id){return {latest_charge:charges[id]||{amount_refunded:0,disputed:false}};}}};},
  './rules':require('./rules'),'./analytics':{},'./portalSync':{},'./environment':{stripeKey:()=>'sk_test'}
 };
 const context={exports:{},require:name=>{if(!Object.hasOwn(modules,name))throw Error('Unexpected dependency '+name);return modules[name];},process:{env:{}},console:{error:()=>{},log:()=>{}},Date};
 vm.runInNewContext(fs.readFileSync(require.resolve('./index.js'),'utf8'),context,{timeout:1000});
 return {queries,invoiceLists,counts:()=>({authReads,stripeReads}),async invoke(body,secret='a'.repeat(40)){
  let status=200,payload;const response={set:()=>response,status:n=>{status=n;return response;},json:p=>{payload=JSON.parse(JSON.stringify(p));return response;}};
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
test('bridge keeps self, disabled and test users outside the cohort',async()=>{
 const explicit={type:'ref',code:'alice'};
 const h=bridgeHarness([user('self',{signupReferralCode:explicit}),user('disabled',{signupReferralCode:explicit,disabled:true}),user('test',{signupReferralCode:explicit,isTest:true}),user('nonpartner',{referralData:{via:'other'}})]);
 const r=await h.invoke({action:'referrals',codes:['alice'],excludeUid:'self'});
 assert.equal(r.status,200);assert.equal(r.payload.referrals.length,0);assert.equal(r.payload.payments.length,0);
});
test('partner signup is credited even when an older non-partner code sits in referral data',async()=>{
 const h=bridgeHarness([user('creatorSignup',{signupReferralCode:{type:'ref',code:'alice'},referralData:{via:'rp_owned',ref:'rp_owned'}})]);
 const r=await h.invoke({action:'referrals',codes:['alice']});
 assert.equal(r.status,200);assert.deepEqual(r.payload.referrals.map(x=>x.code),['alice']);
});
const invoice=(id,extra={})=>({id,livemode:true,amount_paid:1900,currency:'usd',subscription:'sub_'+id,payment_intent:'pi_'+id,created:1767225600,metadata:{},...extra});
test('invoice with another partner\'s later click still credits the signup partner once',async()=>{
 const h=bridgeHarness([user('u1',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'}})],
  {invoices:{cus_main:[invoice('in_1',{subscription_details:{metadata:{via:'bob',utm_content:'bobclip'}}}),invoice('in_2',{subscription_details:{metadata:{via:'alice',utm_content:'aliceclip'}}})]}});
 const r=await h.invoke({action:'referrals',codes:['alice']});
 assert.equal(r.status,200);
 assert.deepEqual(r.payload.payments.map(p=>[p.invoiceId,p.code,p.contentToken]),[['in_1','alice',null],['in_2','alice','aliceclip']]);
 const other=await bridgeHarness([user('u1',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'}})],{invoices:{cus_main:[]}}).invoke({action:'referrals',codes:['bob']});
 assert.equal(other.payload.referrals.length,0,'the later-click partner does not claim the user');
});
test('invoice naming a higher-ranked attribution of the same user is left to that partner',async()=>{
 const data={signupReferralCode:{type:'ref',code:'alice'},referralData:{via:'bob'},subscription:{customerId:'cus_main'}};
 const invoices={cus_main:[invoice('in_a',{subscription_details:{metadata:{via:'alice'}}})]};
 const bob=await bridgeHarness([user('u1',data)],{invoices}).invoke({action:'referrals',codes:['bob']});
 assert.deepEqual(bob.payload.referrals.map(x=>x.code),['bob']);assert.equal(bob.payload.payments.length,0);
 const alice=await bridgeHarness([user('u1',data)],{invoices}).invoke({action:'referrals',codes:['alice']});
 assert.deepEqual(alice.payload.payments.map(p=>p.code),['alice']);
});
test('Clips invoices on their own Stripe customer earn commission, with refunds subtracted and no duplicates',async()=>{
 const h=bridgeHarness([user('u1',{signupReferralCode:{type:'ref',code:'alice'},subscription:{customerId:'cus_main'},clipsSubscription:{customerId:'cus_clips'}}),
  user('clipsOnly',{referralData:{via:'alice'},clipsSubscription:{customerId:'cus_clipsonly'}}),
  user('same',{referralData:{via:'alice'},subscription:{customerId:'cus_same'},clipsSubscription:{customerId:'cus_same'}})],
  {invoices:{cus_main:[invoice('in_main')],cus_clips:[invoice('in_clips'),invoice('in_test',{livemode:false}),invoice('in_once',{subscription:null})],cus_clipsonly:[invoice('in_co')],cus_same:[invoice('in_same')]},
   charges:{pi_in_clips:{amount_refunded:900,disputed:false}}});
 const r=await h.invoke({action:'referrals',codes:['alice']});
 assert.equal(r.status,200);
 const byId=Object.fromEntries(r.payload.payments.map(p=>[p.invoiceId,p]));
 assert.deepEqual(Object.keys(byId).sort(),['in_clips','in_co','in_main','in_same']);
 assert.equal(byId.in_clips.customerKey,'cus_clips');assert.equal(byId.in_clips.amountCents,1000);assert.equal(byId.in_clips.originalCents,1900);
 assert.equal(byId.in_main.customerKey,'cus_main');
 assert.equal(r.payload.referrals.find(x=>x.customerHash&&x.stripeCustomerId==='cus_clipsonly').code,'alice');
 assert.equal(h.invoiceLists.filter(c=>c==='cus_same').length,1,'shared customer listed once');
});
test('explicit lookup retains bounded fail-closed behavior and bridge authentication',async()=>{
 const h=bridgeHarness([],{overflow:true});
 const denied=await h.invoke({action:'referrals',codes:['alice']},'bad');assert.equal(denied.status,401);assert.equal(h.queries.length,0);
 const r=await h.invoke({action:'referrals',codes:['alice']});assert.equal(r.status,413);assert.equal(h.counts().authReads,0);assert.equal(h.counts().stripeReads,0);
});
