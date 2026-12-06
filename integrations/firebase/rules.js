const {createHash,timingSafeEqual}=require('node:crypto');
const hash=value=>createHash('sha256').update(value).digest('hex');
const safeEqual=(a,b)=>typeof a==='string'&&typeof b==='string'&&a.length>=32&&Buffer.byteLength(a)===Buffer.byteLength(b)&&timingSafeEqual(Buffer.from(a),Buffer.from(b));
const CODE=/^[A-Za-z0-9_-]{3,50}$/;
// Every code a user doc can carry, most authoritative first. signupReferralCode is
// written server-side at signup and is immutable, so it outranks browser-captured
// referralData (which may hold an older, unrelated first touch).
const LEGACY_FIELDS=['via','ref','referral','affiliate','referral_via','referral_ref'];
function candidates(data){
 const r=data.referralData||{},explicit=data.signupReferralCode,out=[];
 if(explicit&&['ref','affiliate'].includes(explicit.type)&&typeof explicit.code==='string'&&CODE.test(explicit.code))out.push(explicit.code);
 for(const field of LEGACY_FIELDS){const v=r[field];if(typeof v==='string'&&CODE.test(v)&&!out.includes(v))out.push(v);}
 return out;
}
// The user's attribution for one partner: the highest-ranked candidate that is one of
// that partner's codes. Non-partner codes (e.g. owned-content refs) no longer hide a
// valid partner code that the user also carries.
function referral(data,codes){
 if(data.isTestAccount||data.isTest||data.testAccount)return null;
 const code=candidates(data).find(c=>codes.includes(c));
 if(!code)return null;
 const r=data.referralData||{},fromReferralData=LEGACY_FIELDS.some(f=>r[f]===code);
 // Do not attach unrelated optional analytics to a separately supplied signup code.
 return {code,contentToken:fromReferralData?(r.utm_content||r.referral_utm_content||null):null};
}
// Which code (if any) this partner's request may credit for one paid invoice.
// The invoice metadata reflects the browser at checkout (it can carry a later click
// on another link). The attribution code is credited unless the invoice names a
// different code that the user carries with a higher rank: that attribution owns it.
function creditCode(data,attr,paidCode){
 if(!attr)return null;
 if(!paidCode||paidCode===attr.code)return attr.code;
 const ranked=candidates(data),paid=ranked.indexOf(paidCode),own=ranked.indexOf(attr.code);
 return paid>=0&&paid<own?null:attr.code;
}
function iso(value){const d=value?.toDate?value.toDate():value?.seconds?new Date(value.seconds*1000):new Date(value);return value&&Number.isFinite(d.getTime())?d.toISOString():null;}
function accountSnapshot(data,now=Date.now()){
 const g=data.complimentaryPublishingAccess,s=data.subscription||{};
 const start=iso(g?.startsAt),end=iso(g?.endsAt);
 const active=g?.plan==='influencer'&&g.grantedBy&&g.requestId&&!g.revokedAt&&start&&end&&Date.parse(start)<=now&&Date.parse(end)>now;
 return {influencerExpiresAt:active?end:null,grantState:active?'active':g?.revokedAt?'revoked':g?'expired_or_invalid':'none',billingPlan:s.plan||'free',billingStatus:s.status||'unknown'};
}
async function mapConcurrent(items,limit,work){
 const results=new Array(items.length);let next=0;
 await Promise.all(Array.from({length:Math.min(limit,items.length)},async()=>{for(;;){const index=next++;if(index>=items.length)return;results[index]=await work(items[index],index);}}));
 return results;
}
module.exports={hash,safeEqual,referral,candidates,creditCode,iso,accountSnapshot,mapConcurrent};
