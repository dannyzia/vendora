@php
    $homeUrl = url('/');
@endphp
<style id="bd-sms-phone-auth-style-v211">
.bd-sms-auth-panel{width:100%;margin:0 auto;padding:26px;border:1px solid #e5e7eb;border-radius:18px;background:#fff;box-shadow:0 16px 45px rgba(15,23,42,.08);font-family:inherit;color:#111827}.bd-sms-auth-panel *{box-sizing:border-box}.bd-sms-auth-panel h3{margin:0 0 8px;font-size:26px;line-height:1.25}.bd-sms-auth-panel .bd-sms-auth-copy{margin:0 0 22px;color:#64748b;line-height:1.6}.bd-sms-auth-field{margin-bottom:15px}.bd-sms-auth-field label{display:block;margin-bottom:8px;font-weight:650}.bd-sms-auth-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px}.bd-sms-auth-panel input{width:100%;height:52px;padding:0 14px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;outline:none}.bd-sms-auth-panel input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.12)}.bd-sms-auth-btn{height:52px;padding:0 20px;border:0;border-radius:10px;background:#1d4ed8;color:#fff;font-weight:700;cursor:pointer;white-space:nowrap}.bd-sms-auth-btn:disabled{opacity:.55;cursor:not-allowed}.bd-sms-auth-btn-dark{width:100%;background:#0f172a}.bd-sms-auth-otp{display:none;margin-top:18px;padding-top:18px;border-top:1px solid #e5e7eb}.bd-sms-auth-status{min-height:22px;margin-top:13px;font-size:14px;color:#dc2626}.bd-sms-auth-status.is-success{color:#15803d}.bd-sms-auth-resend{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:11px;color:#64748b;font-size:13px}.bd-sms-auth-link{padding:0;border:0;background:none;color:#1d4ed8;font-weight:650;cursor:pointer}.bd-sms-auth-note{margin-top:20px;color:#64748b;font-size:13px}.bd-sms-auth-back{display:inline-flex;margin-top:14px;color:#1d4ed8;text-decoration:none;font-size:14px}@media(max-width:575px){.bd-sms-auth-panel{padding:21px 18px}.bd-sms-auth-row{grid-template-columns:1fr}.bd-sms-auth-btn{width:100%}}
</style>
<template id="bd-sms-phone-auth-template-v211">
    <section class="bd-sms-auth-panel" data-bd-sms-phone-auth="2.1.1">
        <h3>Login or register with OTP</h3>
        <p class="bd-sms-auth-copy">Enter your Bangladesh mobile number. New customers will be registered automatically and returning customers will be signed in after verification.</p>
        <div class="bd-sms-auth-field">
            <label for="bd-sms-auth-phone">Mobile number</label>
            <div class="bd-sms-auth-row">
                <input id="bd-sms-auth-phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX">
                <button id="bd-sms-auth-send" class="bd-sms-auth-btn" type="button">Send OTP</button>
            </div>
        </div>
        <div id="bd-sms-auth-otp" class="bd-sms-auth-otp">
            <div class="bd-sms-auth-field">
                <label for="bd-sms-auth-code">Enter OTP</label>
                <input id="bd-sms-auth-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="{{ (int) $config['codeLength'] }}" placeholder="{{ str_repeat('•', (int) $config['codeLength']) }}">
            </div>
            <button id="bd-sms-auth-verify" class="bd-sms-auth-btn bd-sms-auth-btn-dark" type="button">Verify & continue</button>
            <div class="bd-sms-auth-resend"><span id="bd-sms-auth-countdown"></span><button id="bd-sms-auth-resend" class="bd-sms-auth-link" type="button" disabled>Resend OTP</button></div>
        </div>
        <div id="bd-sms-auth-status" class="bd-sms-auth-status" role="alert"></div>
        <div class="bd-sms-auth-note">No password is required. By continuing, you agree to this website's terms and privacy policy.</div>
        <a class="bd-sms-auth-back" href="{{ $homeUrl }}">← Back to home</a>
    </section>
</template>
<script id="bd-sms-phone-auth-script-v211">
(function(){
 const cfg=@json($config);
 function boot(){
  if(document.querySelector('[data-bd-sms-phone-auth="2.1.1"]')) return;
  const path=(location.pathname||'').replace(/\/+$/,'').toLowerCase();
  if(!/(^|\/)(login|register|sign-in|signin|sign-up|signup)$/.test(path)) return;
  const forms=[...document.querySelectorAll('form')].filter(f=>{
   const action=(f.getAttribute('action')||'').toLowerCase();
   return f.querySelector('input[type="password"],input[name="email"],input[name="phone"],input[name="mobile"]') || /login|register|sign-in|signin|sign-up|signup/.test(action);
  });
  const form=forms[0]; if(!form) return;
  const tpl=document.getElementById('bd-sms-phone-auth-template-v211'); if(!tpl) return;
  const panel=tpl.content.firstElementChild.cloneNode(true);
  form.replaceWith(panel);
  const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="_token"]')?.value||'';
  const phone=panel.querySelector('#bd-sms-auth-phone'),send=panel.querySelector('#bd-sms-auth-send'),otpBox=panel.querySelector('#bd-sms-auth-otp'),code=panel.querySelector('#bd-sms-auth-code'),verify=panel.querySelector('#bd-sms-auth-verify'),resend=panel.querySelector('#bd-sms-auth-resend'),countdown=panel.querySelector('#bd-sms-auth-countdown'),status=panel.querySelector('#bd-sms-auth-status'); let timer=null;
  function message(text,ok=false){status.textContent=text||'';status.className='bd-sms-auth-status'+(ok?' is-success':'');}
  async function post(url,data){const r=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});let j={};try{j=await r.json()}catch(e){}if(!r.ok||j.success===false)throw new Error(j.message||'Request failed.');return j;}
  function normalized(){return String(phone.value||'').replace(/[^0-9+]/g,'').trim();}
  function startCountdown(){let n=Number(cfg.resendCooldown||60);resend.disabled=true;countdown.textContent='Resend available in '+n+'s';clearInterval(timer);timer=setInterval(()=>{n--;if(n<=0){clearInterval(timer);countdown.textContent='';resend.disabled=false}else countdown.textContent='Resend available in '+n+'s'},1000)}
  async function requestOtp(){const p=normalized();if(!p){message('Enter your mobile number.');phone.focus();return}send.disabled=true;resend.disabled=true;message('');try{const j=await post(cfg.requestUrl,{phone:p,purpose:'phone_auth'});otpBox.style.display='block';message(j.message||'OTP sent successfully.',true);startCountdown();setTimeout(()=>code.focus(),30)}catch(e){message(e.message)}finally{send.disabled=false}}
  send.addEventListener('click',requestOtp);resend.addEventListener('click',requestOtp);phone.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();requestOtp()}});code.addEventListener('input',()=>{code.value=code.value.replace(/\D/g,'').slice(0,Number(cfg.codeLength||6))});
  verify.addEventListener('click',async()=>{const p=normalized(),c=code.value.replace(/\D/g,'');if(c.length<4){message('Enter the complete OTP code.');return}verify.disabled=true;message('');try{const v=await post(cfg.verifyUrl,{phone:p,purpose:'phone_auth',code:c});const done=await post(cfg.completePhoneAuthUrl,{phone:p,verification_token:v.verification_token,remember:true});message(done.message||'Success.',true);location.href=done.redirect||cfg.homeUrl||'/'}catch(e){message(e.message);verify.disabled=false}});
  code.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();verify.click()}});
 }
 if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',boot); else boot();
 new MutationObserver(boot).observe(document.documentElement,{childList:true,subtree:true});
})();
</script>
