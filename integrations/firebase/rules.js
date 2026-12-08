const {createHash,timingSafeEqual}=require('node:crypto');
const hash=value=>createHash('sha256').update(value).digest('hex');
const safeEqual=(a,b)=>typeof a==='string'&&typeof b==='string'&&a.length>=32&&Buffer.byteLength(a)===Buffer.byteLength(b)&&timingSafeEqual(Buffer.from(a),Buffer.from(b));
const SIGNUP_CODE_TYPES=['ref','affiliate','via'];
const validPartnerCode=value=>typeof value==='string'&&/^[A-Za-z0-9_-]{3,50}$/.test(value);
function partnerCodeCatalog(value,codes){
 if(!Array.isArray(value)||value.length<1||value.length>5000||!value.every(validPartnerCode))return null;
 const catalog=new Set(value);
 return codes.every(code=>catalog.has(code))?catalog:null;
}
function referral(data,codes,catalog=null){
 const r=data.referralData||{},analyticsCodes=[r.via,r.ref,r.referral,r.affiliate,r.referral_via,r.referral_ref];
 const firstAnalyticsCode=analyticsCodes.find(Boolean);
 const explicit=data.signupReferralCode;
 // Repostit stores ref, affiliate and (since hax98/repostit#778) via links here.
 const requested=explicit&&SIGNUP_CODE_TYPES.includes(explicit.type)&&validPartnerCode(explicit.code)?explicit.code:null;
 // Pick a winner before checking the per-partner query. A different partner's
 // batch must not change who gets credit. With the catalog, the stored signup
 // code wins when it is a real partner code: it is the code Repostit writes to
 // Stripe Checkout as numok_tracking_code (hax98/repostit#777), so the referral
 // and its invoices agree. Consent-gated analytics codes are only a fallback.
 // The omitted catalog preserves the legacy behavior until the portal sends it.
 const code=catalog?(requested&&catalog.has(requested)?requested:analyticsCodes.find(c=>catalog.has(c))):(firstAnalyticsCode||requested);
 if(!code||!codes.includes(code)||data.isTestAccount||data.isTest||data.testAccount)return null;
 // Only the link that carried this code can supply its content token.
 return {code,contentToken:firstAnalyticsCode===code?(r.utm_content||r.referral_utm_content||null):null};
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
