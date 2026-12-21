@php
    $siteName = function_exists('theme_option') ? (string) theme_option('site_title', config('app.name', 'Store')) : (string) config('app.name', 'Store');
    $homeUrl = url('/');
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $siteName }} — Login / Register</title>
    <style>
        *{box-sizing:border-box}body{margin:0;font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f5f7fb;color:#111827}.bd-auth-shell{min-height:100vh;display:grid;place-items:center;padding:28px}.bd-auth-wrap{width:min(100%,980px);display:grid;grid-template-columns:1.05fr .95fr;background:#fff;border:1px solid #e5e7eb;border-radius:26px;overflow:hidden;box-shadow:0 24px 70px rgba(15,23,42,.12)}.bd-auth-brand{padding:56px;background:linear-gradient(145deg,#0f172a,#1e3a8a);color:#fff;display:flex;flex-direction:column;justify-content:space-between;min-height:580px}.bd-auth-brand a{color:#fff;text-decoration:none}.bd-auth-brand h1{font-size:42px;line-height:1.08;margin:18px 0}.bd-auth-brand p{color:#dbeafe;font-size:17px;line-height:1.7}.bd-auth-badge{display:inline-flex;width:max-content;padding:8px 12px;border:1px solid rgba(255,255,255,.25);border-radius:999px;font-size:13px}.bd-auth-card{padding:56px;display:flex;flex-direction:column;justify-content:center}.bd-auth-card h2{font-size:30px;margin:0 0 8px}.bd-auth-card>p{color:#64748b;line-height:1.6;margin:0 0 30px}.bd-field{margin-bottom:16px}.bd-field label{display:block;font-weight:650;font-size:14px;margin-bottom:8px}.bd-field input{width:100%;height:52px;border:1px solid #cbd5e1;border-radius:12px;padding:0 15px;font-size:16px;outline:none}.bd-field input:focus{border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.1)}.bd-row{display:grid;grid-template-columns:1fr auto;gap:10px}.bd-btn{height:52px;border:0;border-radius:12px;background:#1d4ed8;color:#fff;padding:0 22px;font-weight:750;cursor:pointer;white-space:nowrap}.bd-btn:disabled{opacity:.55;cursor:not-allowed}.bd-btn-secondary{background:#0f172a}.bd-otp-box{display:none;margin-top:18px;padding-top:20px;border-top:1px solid #e5e7eb}.bd-status{min-height:22px;margin-top:14px;font-size:14px;color:#dc2626}.bd-status.success{color:#15803d}.bd-resend{display:flex;align-items:center;justify-content:space-between;margin-top:12px;font-size:13px;color:#64748b}.bd-link-btn{border:0;background:none;color:#1d4ed8;font-weight:650;cursor:pointer;padding:0}.bd-foot{margin-top:28px;font-size:13px;color:#64748b}.bd-foot a{color:#1d4ed8;text-decoration:none}@media(max-width:780px){.bd-auth-wrap{grid-template-columns:1fr}.bd-auth-brand{min-height:auto;padding:30px}.bd-auth-brand h1{font-size:30px}.bd-auth-card{padding:32px 24px}.bd-row{grid-template-columns:1fr}.bd-btn{width:100%}}
    </style>
</head>
<body>
<div class="bd-auth-shell" data-bd-sms-phone-auth-page="2.1.0">
    <main class="bd-auth-wrap">
        <section class="bd-auth-brand">
            <div>
                <a href="{{ $homeUrl }}" class="bd-auth-badge">← Back to {{ $siteName }}</a>
                <h1>One mobile number.<br>One simple account.</h1>
                <p>No password is required. New customers are registered automatically, and returning customers are signed in after OTP verification.</p>
            </div>
            <small>Secure OTP authentication</small>
        </section>
        <section class="bd-auth-card">
            <h2>Login or register</h2>
            <p>Enter your Bangladesh mobile number. We will send a one-time verification code.</p>
            <div class="bd-field">
                <label for="bd-auth-phone">Mobile number</label>
                <div class="bd-row">
                    <input id="bd-auth-phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX">
                    <button id="bd-auth-send" type="button" class="bd-btn">Send OTP</button>
                </div>
            </div>
            <div id="bd-auth-otp-box" class="bd-otp-box">
                <div class="bd-field">
                    <label for="bd-auth-code">Enter OTP</label>
                    <input id="bd-auth-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="{{ (int) $config['codeLength'] }}" placeholder="{{ str_repeat('•', (int) $config['codeLength']) }}">
                </div>
                <button id="bd-auth-verify" type="button" class="bd-btn bd-btn-secondary" style="width:100%">Verify & continue</button>
                <div class="bd-resend"><span id="bd-auth-countdown"></span><button id="bd-auth-resend" type="button" class="bd-link-btn" disabled>Resend OTP</button></div>
            </div>
            <div id="bd-auth-status" class="bd-status" role="alert"></div>
            <div class="bd-foot">By continuing, you agree to the website's terms and privacy policy.</div>
        </section>
    </main>
</div>
<script>
(function(){
 const cfg=@json($config); const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
 const phone=document.getElementById('bd-auth-phone'), send=document.getElementById('bd-auth-send'), box=document.getElementById('bd-auth-otp-box'), code=document.getElementById('bd-auth-code'), verify=document.getElementById('bd-auth-verify'), resend=document.getElementById('bd-auth-resend'), countdown=document.getElementById('bd-auth-countdown'), status=document.getElementById('bd-auth-status'); let timer=null;
 function msg(text,ok=false){status.textContent=text||'';status.className='bd-status'+(ok?' success':'');}
 async function post(url,data){const r=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});let j={};try{j=await r.json()}catch(e){}if(!r.ok||j.success===false)throw new Error(j.message||'Request failed.');return j;}
 function normalize(v){return String(v||'').replace(/[^0-9+]/g,'').trim();}
 function start(){let n=Number(cfg.resendCooldown||60);resend.disabled=true;countdown.textContent='Resend available in '+n+'s';clearInterval(timer);timer=setInterval(()=>{n--;if(n<=0){clearInterval(timer);countdown.textContent='';resend.disabled=false}else countdown.textContent='Resend available in '+n+'s'},1000)}
 async function requestOtp(){const p=normalize(phone.value);if(!p){msg('Enter your mobile number.');phone.focus();return}send.disabled=true;resend.disabled=true;msg('');try{const j=await post(cfg.requestUrl,{phone:p,purpose:'phone_auth'});box.style.display='block';msg(j.message||'OTP sent successfully.',true);start();setTimeout(()=>code.focus(),50)}catch(e){msg(e.message)}finally{send.disabled=false}}
 send.addEventListener('click',requestOtp);resend.addEventListener('click',requestOtp);phone.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();requestOtp()}});code.addEventListener('input',()=>{code.value=code.value.replace(/\D/g,'').slice(0,Number(cfg.codeLength||6))});
 verify.addEventListener('click',async()=>{const p=normalize(phone.value),c=code.value.replace(/\D/g,'');if(c.length<4){msg('Enter the complete OTP code.');return}verify.disabled=true;msg('');try{const v=await post(cfg.verifyUrl,{phone:p,purpose:'phone_auth',code:c});const done=await post(cfg.completePhoneAuthUrl,{phone:p,verification_token:v.verification_token,remember:true});msg(done.message||'Success.',true);window.location.href=done.redirect||'{{ $homeUrl }}'}catch(e){msg(e.message);verify.disabled=false}});
 code.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();verify.click()}});
})();
</script>
</body>
</html>
