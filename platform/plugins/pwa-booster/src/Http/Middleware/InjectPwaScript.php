<?php

namespace Botble\PwaBooster\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InjectPwaScript
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! setting('pwa_booster_enabled', true) || $request->isMethod('HEAD')) {
            return $response;
        }

        $path = trim($request->path(), '/');
        $excluded = ['admin', 'cart', 'checkout', 'customer', 'account', 'my-account', 'login', 'register', 'password', 'payment', 'payments', 'webhook', 'order', 'orders', 'wishlist', 'compare'];
        foreach ($excluded as $segment) {
            if ($path === $segment || str_starts_with($path, $segment . '/')) {
                return $response;
            }
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($response->getStatusCode() !== 200 || ! str_contains($contentType, 'text/html')) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || stripos($content, '</body>') === false || str_contains($content, 'pwa-booster-init')) {
            return $response;
        }

        // Keep exactly one manifest link in the document head. Some Botble
        // themes already output /manifest.json; leaving that link beside the
        // PWA Booster manifest can cause Chrome to select the wrong manifest.
        $manifestLink = '<link rel="manifest" href="/pwa-booster-manifest.json">';
        if (preg_match('~<head\b[^>]*>(.*?)</head>~is', $content, $headMatch, PREG_OFFSET_CAPTURE)) {
            $headHtml = $headMatch[1][0];
            $headOffset = $headMatch[1][1];
            $manifestCount = 0;
            $headHtml = preg_replace_callback('~<link\b[^>]*>~i', function ($match) use (&$manifestCount, $manifestLink) {
                $tag = $match[0];
                if (! preg_match('~\brel\s*=\s*(["\'])(.*?)\1~i', $tag, $relMatch)) {
                    return $tag;
                }

                $rels = preg_split('/\s+/', strtolower(trim($relMatch[2])));
                if (! in_array('manifest', $rels, true)) {
                    return $tag;
                }

                // Replace the first manifest link and remove any additional ones.
                return $manifestCount++ === 0 ? $manifestLink : '';
            }, $headHtml);

            if ($manifestCount === 0) {
                $headHtml .= "\n" . $manifestLink . "\n";
            }

            $content = substr_replace($content, $headHtml, $headOffset, strlen($headMatch[1][0]));
        }

        $script = <<<'HTML'
<script id="pwa-booster-init">
(function(){
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', function(){ navigator.serviceWorker.register('/pwa-booster-sw.js', {scope:'/'}).catch(function(e){console.warn('PWA service worker registration failed', e);}); });
  }
  var deferredPrompt;
  var installEnabled='__INSTALL_ENABLED__';
  var installText=__INSTALL_TEXT__;
  var promptTitle=__PROMPT_TITLE__;
  var promptMessage=__PROMPT_MESSAGE__;
  var promptDelay=Number('__PROMPT_DELAY__')||0;
  var promptCooldownDays=Number('__PROMPT_COOLDOWN_DAYS__')||0;
  var promptPosition='__PROMPT_POSITION__';
  var dismissedKey='pwa-booster-dismissed-at';
  var installedKey='pwa-booster-installed';
  function storageGet(key){try{return localStorage.getItem(key);}catch(e){return null;}}
  function storageSet(key,value){try{localStorage.setItem(key,value);}catch(e){}}
  function canShowPrompt(){if(storageGet(installedKey)==='1')return false;var dismissed=Number(storageGet(dismissedKey)||0);return !dismissed || (Date.now()-dismissed) >= promptCooldownDays*86400000;}
  function makeInstallButton(){
    if(installEnabled !== '1') return;
    if (document.getElementById('pwa-booster-install')) return;
    var wrap=document.createElement('div'); wrap.id='pwa-booster-install-wrap';
    wrap.style.cssText='position:fixed;'+(promptPosition==='bottom-left'?'left:16px;':'right:16px;')+'bottom:18px;z-index:99999;max-width:min(340px,calc(100vw - 32px));background:#fff;color:#172033;border:1px solid #e5e7eb;border-radius:14px;padding:14px;box-shadow:0 8px 30px #0002;font:14px system-ui;display:none';
    var title=document.createElement('strong'); title.textContent=promptTitle; title.style.display='block'; title.style.marginBottom='5px';
    var msg=document.createElement('div'); msg.textContent=promptMessage; msg.style.cssText='line-height:1.4;margin-bottom:10px;color:#4b5563';
    var b=document.createElement('button'); b.id='pwa-booster-install'; b.type='button'; b.textContent=installText;
    b.setAttribute('aria-label','Install app');
    b.style.cssText='border:0;border-radius:999px;padding:10px 16px;background:__INSTALL_COLOR__;color:#fff;font:600 14px system-ui;cursor:pointer';
    b.addEventListener('click', async function(){
      if(deferredPrompt){deferredPrompt.prompt(); await deferredPrompt.userChoice; deferredPrompt=null; if(wrap.isConnected)wrap.remove();}
      else { alert('To install, open your browser menu and choose “Add to Home screen” or “Install app”.'); }
    });
    var dismiss=document.createElement('button'); dismiss.type='button'; dismiss.textContent='Not now'; dismiss.style.cssText='border:0;background:transparent;padding:10px;margin-left:6px;cursor:pointer;color:#6b7280'; dismiss.addEventListener('click',function(){storageSet(dismissedKey,String(Date.now()));wrap.remove();});
    wrap.appendChild(title); wrap.appendChild(msg); wrap.appendChild(b); wrap.appendChild(dismiss); document.body.appendChild(wrap); window.pwaBoosterInstallButton=b; window.pwaBoosterInstallPrompt=wrap;
  }
  window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();deferredPrompt=e;if(!canShowPrompt())return;makeInstallButton();if(window.pwaBoosterInstallPrompt)window.pwaBoosterInstallPrompt.style.display='block';});
  window.addEventListener('appinstalled',function(){storageSet(installedKey,'1');var w=document.getElementById('pwa-booster-install-wrap');if(w)w.remove();});
  if(!window.matchMedia('(display-mode: standalone)').matches && !navigator.standalone && canShowPrompt()){window.addEventListener('load',function(){setTimeout(function(){if(canShowPrompt()){makeInstallButton();if(window.pwaBoosterInstallPrompt)window.pwaBoosterInstallPrompt.style.display='block';}},Math.max(0,promptDelay)*1000);});}
})();
</script>
HTML;
        $installEnabled = setting('pwa_booster_install_button_enabled', true) ? '1' : '0';
        $installText = json_encode((string) setting('pwa_booster_install_button_text', 'Install app'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $installColor = (string) setting('pwa_booster_install_button_color', '#2457c5');
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $installColor)) { $installColor = '#2457c5'; }
        $promptTitle = json_encode((string) setting('pwa_booster_install_prompt_title', 'Install our app'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $promptMessage = json_encode((string) setting('pwa_booster_install_prompt_message', 'Add this store to your home screen for quick access.'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $promptDelay = max(0, min(120, (int) setting('pwa_booster_install_prompt_delay', 3)));
        $promptCooldownDays = max(0, min(90, (int) setting('pwa_booster_install_prompt_cooldown_days', 7)));
        $promptPosition = setting('pwa_booster_install_prompt_position', 'bottom-right') === 'bottom-left' ? 'bottom-left' : 'bottom-right';
        $script = str_replace(['__INSTALL_ENABLED__', '__INSTALL_TEXT__', '__INSTALL_COLOR__', '__PROMPT_TITLE__', '__PROMPT_MESSAGE__', '__PROMPT_DELAY__', '__PROMPT_COOLDOWN_DAYS__', '__PROMPT_POSITION__'], [$installEnabled, $installText, $installColor, $promptTitle, $promptMessage, (string) $promptDelay, (string) $promptCooldownDays, $promptPosition], $script);
        $content = preg_replace('~</body>~i', $script . "\n</body>", $content, 1);
        $response->setContent($content);

        return $response;
    }
}
