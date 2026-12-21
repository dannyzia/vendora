<style id="bd-sms-phone-auth-style-v300">
.bd-sms-auth-panel{width:100%;max-width:460px;margin:0 auto;padding:28px;border:1px solid rgba(15,23,42,.10);border-radius:16px;background:#fff;box-shadow:0 12px 34px rgba(15,23,42,.08);font-family:inherit;color:#111827}.bd-sms-auth-panel *{box-sizing:border-box}.bd-sms-auth-title{margin:0 0 6px;font-size:24px;line-height:1.3;font-weight:700}.bd-sms-auth-copy{margin:0 0 22px;color:#6b7280;font-size:14px;line-height:1.55}.bd-sms-auth-field{margin:0 0 14px}.bd-sms-auth-field label{display:block;margin:0 0 8px;font-size:14px;font-weight:600}.bd-sms-auth-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px}.bd-sms-auth-panel input{width:100%;height:48px;padding:0 14px;border:1px solid #d1d5db;border-radius:9px;background:#fff;color:#111827;font:inherit;outline:none}.bd-sms-auth-panel input:focus{border-color:var(--primary-color,#111827);box-shadow:0 0 0 3px rgba(17,24,39,.08)}.bd-sms-auth-btn{height:48px;padding:0 18px;border:0;border-radius:9px;background:var(--primary-color,#111827);color:#fff;font:inherit;font-weight:700;cursor:pointer;white-space:nowrap}.bd-sms-auth-btn:disabled{opacity:.55;cursor:not-allowed}.bd-sms-auth-btn-full{width:100%}.bd-sms-auth-otp{display:none;margin-top:16px;padding-top:16px;border-top:1px solid #e5e7eb}.bd-sms-auth-status{min-height:20px;margin-top:10px;font-size:13px;color:#dc2626}.bd-sms-auth-status.is-success{color:#15803d}.bd-sms-auth-resend{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:10px;color:#6b7280;font-size:13px}.bd-sms-auth-link{padding:0;border:0;background:none;color:var(--primary-color,#111827);font:inherit;font-weight:600;cursor:pointer}.bd-sms-auth-link:disabled{opacity:.5;cursor:not-allowed}@media(max-width:575px){.bd-sms-auth-panel{padding:22px 16px}.bd-sms-auth-row{grid-template-columns:1fr}.bd-sms-auth-btn{width:100%}}
</style>
<template id="bd-sms-phone-auth-template-v300">
<section class="bd-sms-auth-panel" data-bd-sms-phone-auth="3.0.0">
  <h2 class="bd-sms-auth-title" data-auth-title>Continue with mobile</h2>
  <p class="bd-sms-auth-copy">Enter your mobile number to continue.</p>
  <div class="bd-sms-auth-field">
    <label for="bd-sms-auth-phone">Mobile number</label>
    <div class="bd-sms-auth-row">
      <input id="bd-sms-auth-phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX">
      <button id="bd-sms-auth-send" class="bd-sms-auth-btn" type="button">Continue</button>
    </div>
  </div>
  <div id="bd-sms-auth-otp" class="bd-sms-auth-otp">
    <div class="bd-sms-auth-field">
      <label for="bd-sms-auth-code">OTP code</label>
      <input id="bd-sms-auth-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="{{ (int) $config['codeLength'] }}" placeholder="Enter OTP">
    </div>
    <button id="bd-sms-auth-verify" class="bd-sms-auth-btn bd-sms-auth-btn-full" type="button">Verify</button>
    <div class="bd-sms-auth-resend"><span id="bd-sms-auth-countdown"></span><button id="bd-sms-auth-resend" class="bd-sms-auth-link" type="button" disabled>Resend OTP</button></div>
  </div>
  <div id="bd-sms-auth-status" class="bd-sms-auth-status" role="alert"></div>
</section>
</template>
<script id="bd-sms-phone-auth-script-v300">
(function(){
 const cfg=@json($config);
 function pathType(){const p=(location.pathname||'').replace(/\/+$/,'').toLowerCase();if(/(^|\/)(register|sign-up|signup)$/.test(p))return'register';if(/(^|\/)(login|sign-in|signin)$/.test(p))return'login';return''}
 function scoreForm(f){
  const action=(f.getAttribute('action')||'').toLowerCase();
  const text=((f.id||'')+' '+(f.className||'')+' '+action).toLowerCase();
  if(/search|newsletter|tracking|checkout|contact|coupon|filter/.test(text))return-100;
  let s=0;
  if(f.querySelector('input[type="password"]'))s+=8;
  if(f.querySelector('input[name="email"],input[type="email"]'))s+=4;
  if(f.querySelector('input[name="name"],input[name="first_name"],input[name="phone"],input[name="mobile"]'))s+=3;
  if(/login|register|sign-in|signin|sign-up|signup/.test(action))s+=10;
  if(/login|register|auth|customer/.test(text))s+=5;
  const buttons=[...f.querySelectorAll('button,input[type="submit"]')].map(x=>(x.textContent||x.value||'').toLowerCase()).join(' ');
  if(/login|register|sign in|sign up|create account/.test(buttons))s+=5;
  return s;
 }
 function findAuthForm(){return[...document.querySelectorAll('form')].map(f=>({f,s:scoreForm(f)})).filter(x=>x.s>0).sort((a,b)=>b.s-a.s)[0]?.f||null}
 function boot(){
  const type=pathType();if(!type||document.querySelector('[data-bd-sms-phone-auth="3.0.0"]'))return;
  const form=findAuthForm();if(!form)return;
  const tpl=document.getElementById('bd-sms-phone-auth-template-v300');if(!tpl)return;
  const panel=tpl.content.firstElementChild.cloneNode(true);
  panel.querySelector('[data-auth-title]').textContent=type==='register'?'Create account':'Sign in';
  form.replaceWith(panel);
  const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="_token"]')?.value||'';
  const phone=panel.querySelector('#bd-sms-auth-phone'),send=panel.querySelector('#bd-sms-auth-send'),otpBox=panel.querySelector('#bd-sms-auth-otp'),code=panel.querySelector('#bd-sms-auth-code'),verify=panel.querySelector('#bd-sms-auth-verify'),resend=panel.querySelector('#bd-sms-auth-resend'),countdown=panel.querySelector('#bd-sms-auth-countdown'),status=panel.querySelector('#bd-sms-auth-status');let timer=null;
  function msg(t,ok=false){status.textContent=t||'';status.className='bd-sms-auth-status'+(ok?' is-success':'')}
  async function post(url,data){const r=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});let j={};try{j=await r.json()}catch(e){}if(!r.ok||j.success===false)throw new Error(j.message||'Request failed.');return j}
  function normalized(){return String(phone.value||'').replace(/[^0-9+]/g,'').trim()}
  function start(){let n=Number(cfg.resendCooldown||60);resend.disabled=true;countdown.textContent='Resend in '+n+'s';clearInterval(timer);timer=setInterval(()=>{n--;if(n<=0){clearInterval(timer);countdown.textContent='';resend.disabled=false}else countdown.textContent='Resend in '+n+'s'},1000)}
  async function requestOtp(){const p=normalized();if(!p){msg('Enter your mobile number.');phone.focus();return}send.disabled=true;msg('');try{const j=await post(cfg.requestUrl,{phone:p,purpose:'phone_auth'});otpBox.style.display='block';msg(j.message||'OTP sent.',true);start();setTimeout(()=>code.focus(),30)}catch(e){msg(e.message)}finally{send.disabled=false}}
  send.addEventListener('click',requestOtp);resend.addEventListener('click',requestOtp);phone.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();requestOtp()}});code.addEventListener('input',()=>{code.value=code.value.replace(/\D/g,'').slice(0,Number(cfg.codeLength||6))});
  verify.addEventListener('click',async()=>{const p=normalized(),c=code.value.replace(/\D/g,'');if(c.length<4){msg('Enter the OTP code.');return}verify.disabled=true;msg('');try{const v=await post(cfg.verifyUrl,{phone:p,purpose:'phone_auth',code:c});const done=await post(cfg.completePhoneAuthUrl,{phone:p,verification_token:v.verification_token,remember:true});msg(done.message||'Success.',true);location.href=done.redirect||cfg.homeUrl||'/'}catch(e){msg(e.message);verify.disabled=false}});code.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();verify.click()}})
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot);else boot();
 new MutationObserver(boot).observe(document.documentElement,{childList:true,subtree:true});
})();
</script>
