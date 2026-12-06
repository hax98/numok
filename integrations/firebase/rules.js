const {createHash,timingSafeEqual}=require('node:crypto');
const hash=value=>createHash('sha256').update(value).digest('hex');
const safeEqual=(a,b)=>typeof a==='string'&&typeof b==='string'&&a.length>=32&&Buffer.byteLength(a)===Buffer.byteLength(b)&&timingSafeEqual(Buffer.from(a),Buffer.from(b));
const validPartnerCode=value=>typeof value==='string'&&/^[A-Za-z0-9_-]{3,50}$/.test(value);
function partnerCodeCatalog(value,codes){
 if(!Array.isArray(value)||value.length<1||value.length>5000||!value.every(validPartnerCode))return null;
 const catalog=new Set(value);
 return codes.every(code=>catalog.has(code))?catalog:null;
}
function referral(data,codes,catalog=null){
 const r=data.referralData||{},analyticsCodes=[r.via,r.ref,r.referral,r.affiliate,r.referral_via,r.referral_ref];
 const firstAnalyticsCode=analyticsCodes.find(Boolean);
 const legacy=catalog?analyticsCodes.find(code=>catalog.has(code)):firstAnalyticsCode;
 const explicit=data.signupReferralCode;
 const requested=explicit&&['ref','affiliate'].includes(explicit.type)&&validPartnerCode(explicit.code)?explicit.code:null;
 // Pick a winner before checking the per-partner query. A different partner's
 // batch must not change who gets credit. The omitted catalog preserves the
 // legacy behavior until both the bridge and portal have been updated.
 const code=legacy||requested;
 if(!codes.includes(code)||data.isTestAccount||data.isTest||data.testAccount)return null;
 // Do not attach unrelated optional analytics to a separately supplied signup code.
 return {code,contentToken:legacy&&legacy===firstAnalyticsCode?(r.utm_content||r.referral_utm_content||null):null};
}
function invoiceAttribution(metadata,attr,catalog=null){
 const codes=[metadata.via,metadata.referral_via,metadata.numok_tracking_code].filter(Boolean);
 // Preserve the invoice ownership check for genuine conflicts; an unrelated
 // marketing code must not veto an otherwise verified paid receipt.
 if(catalog?codes.some(code=>catalog.has(code)&&code!==attr.code):(codes[0]||attr.code)!==attr.code)return null;
 const invoiceContent=!catalog||!codes.length||codes[0]===attr.code?(metadata.utm_content||metadata.referral_utm_content):null;
 return {contentToken:invoiceContent||attr.contentToken};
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
module.exports={hash,safeEqual,validPartnerCode,partnerCodeCatalog,referral,invoiceAttribution,iso,accountSnapshot,mapConcurrent};
