<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Response;

Route::middleware(['web'])->group(function () {
    Route::get('/pwa-booster-manifest.json', function () {
        $name = (string) setting('pwa_booster_app_name', 'My Store');
        $short = (string) setting('pwa_booster_short_name', 'Store');
        $theme = (string) setting('pwa_booster_theme_color', '#2457c5');
        $manifest = [
            'id' => '/',
            'name' => $name,
            'short_name' => $short,
            'description' => (string) setting('pwa_booster_description', 'Install this website for a faster app-like experience.'),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'background_color' => '#ffffff',
            'theme_color' => $theme,
            'icons' => (function () {
                $dir = storage_path('app/pwa-booster-icons');
                $src192 = is_file($dir . '/icon-192.png') ? '/pwa-booster-custom-icon-192.png' : '/pwa-booster-icon-192.png';
                $src512 = is_file($dir . '/icon-512.png') ? '/pwa-booster-custom-icon-512.png' : '/pwa-booster-icon-512.png';
                return [
                    ['src' => $src192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => $src512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => $src192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ];
            })(),
        ];
        return response()->json($manifest)->header('Content-Type', 'application/manifest+json')->header('Cache-Control', 'no-cache');
    })->name('pwa-booster.manifest');

    Route::get('/pwa-booster-icon-{size}.png', function (string $size) {
        abort_unless(in_array($size, ['192', '512'], true), 404);
        $path = base_path('platform/plugins/pwa-booster/public/icons/icon-' . $size . '.png');
        abort_unless(is_file($path), 404);
        return response(file_get_contents($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->where('size', '192|512')->name('pwa-booster.icon');

    Route::get('/pwa-booster-custom-icon-{size}.png', function (string $size) {
        abort_unless(in_array($size, ['192', '512'], true), 404);
        $path = storage_path('app/pwa-booster-icons/icon-' . $size . '.png');
        abort_unless(is_file($path), 404);
        return response(file_get_contents($path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    })->where('size', '192|512')->name('pwa-booster.custom-icon');

    Route::get('/pwa-booster-sw.js', function () {
        $script = <<<'JS'
const CACHE_NAME = 'pwa-booster-v1.5.4-secure';
const OFFLINE_URL = '/pwa-booster-offline';
const NEVER_CACHE = /\/(admin|cart|checkout|customer|account|my-account|login|register|password|payment|payments|webhook|order|orders|wishlist|compare)(\/|$)/i;
const STATIC_ASSET = /\.(?:js|css|png|jpe?g|webp|gif|svg|ico|woff2?|ttf)$/i;
function cacheablePublicResponse(response, expectedType) {
  if (!response || !response.ok || response.type === 'opaque' || response.headers.has('Set-Cookie')) return false;
  const control = (response.headers.get('Cache-Control') || '').toLowerCase();
  if (/(?:^|,)\s*(?:private|no-store|no-cache)\b/.test(control)) return false;
  if ((response.headers.get('Vary') || '').trim() === '*') return false;
  const type = (response.headers.get('Content-Type') || '').toLowerCase();
  return !expectedType || type.includes(expectedType);
}
self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.add(OFFLINE_URL).catch(() => null)));
  self.skipWaiting();
});
self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('pwa-booster-') && key !== CACHE_NAME).map(key => caches.delete(key)))));
  self.clients.claim();
});
self.addEventListener('fetch', event => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin || NEVER_CACHE.test(url.pathname)) return;

  // Never store HTML navigations. Storefront responses can contain session,
  // cart, pricing, customer or other personalized data even on public URLs.
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(async () => {
      return (await caches.match(OFFLINE_URL)) || Response.error();
    }));
    return;
  }

  if ('__ASSET_CACHE_ENABLED__' === '1' && STATIC_ASSET.test(url.pathname)) {
    event.respondWith(caches.match(request).then(cached => {
      const network = fetch(request).then(response => {
        if (cacheablePublicResponse(response)) {
          const copy = response.clone();
          caches.open(CACHE_NAME).then(cache => cache.put(request, copy)).catch(() => {});
        }
        return response;
      });
      return cached || network;
    }));
  }
});
JS;
        $script = str_replace('__ASSET_CACHE_ENABLED__', setting('pwa_booster_asset_cache_enabled', true) ? '1' : '0', $script);
        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('pwa-booster.service-worker');

    Route::get('/pwa-booster-offline', function () {
        return response()->view('plugins/pwa-booster::offline')->header('Cache-Control', 'no-store');
    })->name('pwa-booster.offline');
});


// Public, read-only diagnostics endpoint; does not expose credentials or customer data.
Route::get('/pwa-booster-diagnostics', function () {
    $https = request()->isSecure();
    return response()->json([
        'plugin' => 'PWA Booster',
        'https' => $https,
        'service_worker_url' => url('/pwa-booster-sw.js'),
        'manifest_url' => url('/pwa-booster-manifest.json'),
        'offline_url' => url('/pwa-booster-offline'),
        'pwa_enabled' => (bool) setting('pwa_booster_enabled', true),
        'install_button_enabled' => (bool) setting('pwa_booster_install_button_enabled', true),
        'checks' => [
            'https_required_for_service_worker' => $https ? 'pass' : 'warning',
            'manifest_endpoint' => 'available',
            'service_worker_endpoint' => 'available',
            'offline_fallback_endpoint' => 'available',
            'private_pages_excluded_from_cache' => 'enabled',
        ],
        'note' => 'Browser-specific installability must be checked in the browser developer tools on the live HTTPS domain.',
    ])->header('Cache-Control', 'no-store');
})->name('pwa-booster.diagnostics');

// Lightweight settings screen. Access is restricted to authenticated admin users.
// Use Laravel's configured default guard. This Botble installation does not define an 'admin' guard.
Route::prefix('admin')->middleware(['web', 'auth'])->group(function () {
    Route::match(['get', 'post'], '/pwa-booster/settings', function (\Illuminate\Http\Request $request) {
        $adminUser = $request->user();
        $isAuthorizedAdmin = $adminUser && (
            (method_exists($adminUser, 'isSuperUser') && $adminUser->isSuperUser()) ||
            (method_exists($adminUser, 'isAdmin') && $adminUser->isAdmin()) ||
            (method_exists($adminUser, 'hasPermission') && (
                $adminUser->hasPermission('core.system') || $adminUser->hasPermission('cms.plugins')
            ))
        );
        abort_unless($isAuthorizedAdmin, 403, 'You are not authorized to manage PWA Booster settings.');
        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'app_name' => ['required', 'string', 'max:80'],
                'short_name' => ['required', 'string', 'max:24'],
                'description' => ['nullable', 'string', 'max:200'],
                'theme_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'install_button_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'install_button_text' => ['required', 'string', 'max:32'],
                'install_button_enabled' => ['nullable', 'boolean'],
                'pwa_enabled' => ['nullable', 'boolean'],
                'install_prompt_title' => ['required', 'string', 'max:80'],
                'install_prompt_message' => ['required', 'string', 'max:180'],
                'install_prompt_delay' => ['required', 'integer', 'min:0', 'max:120'],
                'install_prompt_cooldown_days' => ['required', 'integer', 'min:0', 'max:90'],
                'install_prompt_position' => ['required', 'in:bottom-right,bottom-left'],
                'offline_title' => ['required', 'string', 'max:80'],
                'offline_message' => ['required', 'string', 'max:240'],
                'asset_cache_enabled' => ['nullable', 'boolean'],
                'app_icon' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:8192'],
            ]);

            // One square source image is resized into both manifest PNG sizes.
            if ($request->hasFile('app_icon')) {
                $uploadedIcon = $request->file('app_icon');
                $imageInfo = @getimagesize($uploadedIcon->getRealPath());
                if (! $imageInfo || (int) $imageInfo[0] !== (int) $imageInfo[1]) {
                    return redirect()->back()->withErrors([
                        'app_icon' => 'App icon must be a 1:1 square image. Please upload a square image (for example, 800 × 800).',
                    ])->withInput();
                }
                if ((int) $imageInfo[0] > 4096 || (int) $imageInfo[1] > 4096 || ((int) $imageInfo[0] * (int) $imageInfo[1]) > 16777216) {
                    return back()->withErrors([
                        'app_icon' => 'App icon dimensions must not exceed 4096 × 4096 pixels.',
                    ])->withInput();
                }

                if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
                    return redirect()->back()->withErrors([
                        'app_icon' => 'Image resizing is unavailable because the PHP GD extension is not enabled. Enable GD or contact your hosting provider.',
                    ])->withInput();
                }
                $sourceBytes = @file_get_contents($uploadedIcon->getRealPath());
                $sourceImage = $sourceBytes !== false ? @imagecreatefromstring($sourceBytes) : false;
                if (! $sourceImage) {
                    return redirect()->back()->withErrors([
                        'app_icon' => 'The uploaded image could not be processed. Please try a valid JPG, PNG, WEBP, GIF or BMP image.',
                    ])->withInput();
                }
                $iconDir = storage_path('app/pwa-booster-icons');
                if (! is_dir($iconDir)) { mkdir($iconDir, 0755, true); }
                foreach ([192, 512] as $targetSize) {
                    $targetImage = imagecreatetruecolor($targetSize, $targetSize);
                    imagealphablending($targetImage, false);
                    imagesavealpha($targetImage, true);
                    $transparent = imagecolorallocatealpha($targetImage, 0, 0, 0, 127);
                    imagefill($targetImage, 0, 0, $transparent);
                    imagecopyresampled($targetImage, $sourceImage, 0, 0, 0, 0, $targetSize, $targetSize, (int) $imageInfo[0], (int) $imageInfo[1]);
                    $saved = imagepng($targetImage, $iconDir . '/icon-' . $targetSize . '.png', 6);
                    imagedestroy($targetImage);
                    if (! $saved) {
                        imagedestroy($sourceImage);
                        return redirect()->back()->withErrors([
                            'app_icon' => 'Could not generate the ' . $targetSize . ' × ' . $targetSize . ' app icon. Check storage permissions and try again.',
                        ])->withInput();
                    }
                }
                imagedestroy($sourceImage);
            }
            $iconDir = storage_path('app/pwa-booster-icons');
            if ($request->boolean('remove_custom_icons')) {
                foreach (['icon-192.png', 'icon-512.png'] as $iconFile) {
                    if (is_file($iconDir . '/' . $iconFile)) { @unlink($iconDir . '/' . $iconFile); }
                }
            }

            $values = [
                'pwa_booster_app_name' => $validated['app_name'],
                'pwa_booster_short_name' => $validated['short_name'],
                'pwa_booster_description' => $validated['description'] ?? '',
                'pwa_booster_theme_color' => $validated['theme_color'],
                'pwa_booster_install_button_color' => $validated['install_button_color'],
                'pwa_booster_install_button_text' => $validated['install_button_text'],
                'pwa_booster_install_button_enabled' => $request->boolean('install_button_enabled'),
                'pwa_booster_enabled' => $request->boolean('pwa_enabled'),
                'pwa_booster_install_prompt_title' => $validated['install_prompt_title'],
                'pwa_booster_install_prompt_message' => $validated['install_prompt_message'],
                'pwa_booster_install_prompt_delay' => (int) $validated['install_prompt_delay'],
                'pwa_booster_install_prompt_cooldown_days' => (int) $validated['install_prompt_cooldown_days'],
                'pwa_booster_install_prompt_position' => $validated['install_prompt_position'],
                'pwa_booster_offline_title' => $validated['offline_title'],
                'pwa_booster_offline_message' => $validated['offline_message'],
                'pwa_booster_asset_cache_enabled' => $request->boolean('asset_cache_enabled'),
            ];
            // Botble 7.x setting() accepts a string key, not an array.
            // Obtain the settings repository and persist each key/value pair.
            $settings = setting();
            foreach ($values as $key => $settingValue) {
                $settings->set($key, $settingValue);
            }
            $settings->save();
            return redirect()->to(url('/admin/pwa-booster/settings'))->with('success', 'PWA Booster settings saved.');
        }

        $value = fn (string $key, mixed $default = '') => setting($key, $default);
        $checked = fn (string $key, bool $default = false) => (bool) $value($key, $default) ? 'checked' : '';
        $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>PWA Booster Settings</title><style>
:root{--bg:#f3f6fb;--card:#fff;--ink:#17243b;--muted:#68758b;--line:#e3e9f2;--brand:#315bd6;--brand2:#2448b6;--soft:#edf2ff;--ok:#e8f8ef}
*{box-sizing:border-box}body{margin:0;padding:34px 18px;background:radial-gradient(circle at 10% 0%,#e8efff 0,transparent 34%),var(--bg);font:15px/1.55 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink)}
.wrap{max-width:980px;margin:0 auto;background:var(--card);border:1px solid var(--line);border-radius:22px;padding:34px;box-shadow:0 18px 60px rgba(31,52,91,.09)}
h1{font-size:30px;line-height:1.2;margin:0 0 9px;letter-spacing:-.7px}.hint{color:var(--muted);font-size:13px}
.field{margin:14px 0}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:7px;color:#263650}.field input:not([type=color]):not([type=checkbox]):not([type=file]),.field textarea,.field select{box-sizing:border-box;width:100%;padding:12px 13px;border:1px solid #d8e0ec;border-radius:11px;background:#fff;color:var(--ink);font:inherit;outline:none}.field input:focus,.field textarea:focus,.field select:focus{border-color:#7895ef;box-shadow:0 0 0 3px rgba(49,91,214,.12)}.field textarea{resize:vertical;min-height:88px}
.section{margin:24px 0;padding:22px;border:1px solid var(--line);border-radius:17px;background:linear-gradient(180deg,#fff,#fcfdff)}.section h2{font-size:16px;margin:0 0 7px}.section-sub{margin:0 0 16px;color:var(--muted);font-size:13px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.color-control{display:flex;gap:10px;align-items:center;padding:7px 10px;border:1px solid #d8e0ec;border-radius:11px;background:#fff}.color-control input[type=color]{width:42px;height:36px;border:0;background:transparent;padding:0;cursor:pointer}.color-control input[type=text]{min-width:0;flex:1;border:0!important;box-shadow:none!important;padding:7px!important;font-family:ui-monospace,monospace!important;text-transform:uppercase}.filebox{padding:15px;border:1px dashed #b9c7dc;border-radius:12px;background:#f9fbff}.filebox input{width:100%;font-size:13px}.filebox small{display:block;color:var(--muted);margin-top:7px}.icon-preview{display:flex;align-items:center;gap:12px;margin-bottom:12px;padding:10px;background:#fff;border:1px solid var(--line);border-radius:11px}.icon-preview img{width:64px;height:64px;object-fit:contain;border-radius:12px;background:#f1f4fa;border:1px solid #e5eaf2}.icon-preview-large img{width:84px;height:84px}.icon-preview span{font-size:12px;color:var(--muted);font-weight:650}.check{display:flex;align-items:center;gap:10px;margin:12px 0;padding:13px;border:1px solid var(--line);border-radius:12px;background:#fff;font-size:13px;font-weight:600}.check input{width:17px;height:17px;accent-color:var(--brand)}
button{background:linear-gradient(135deg,var(--brand),var(--brand2));color:white;border:0;border-radius:11px;padding:13px 22px;font-weight:700;cursor:pointer;box-shadow:0 7px 16px rgba(49,91,214,.2)}button:hover{filter:brightness(1.04);transform:translateY(-1px)}.actions{display:flex;align-items:center;gap:14px;margin-top:24px}.success{padding:12px 15px;background:var(--ok);color:#17643a;border:1px solid #c8ecd5;border-radius:11px;margin:18px 0}.error{padding:12px 15px;background:#fff0f0;color:#a32121;border:1px solid #f2caca;border-radius:11px;margin:18px 0}
@media(max-width:700px){body{padding:12px}.wrap{padding:20px 15px;border-radius:16px}h1{font-size:24px}.grid{grid-template-columns:1fr}.section{padding:16px}.actions button{width:100%}}
</style></head><body><main class="wrap"><h1>PWA Booster Settings</h1><p class="hint">Configure app identity, install experience, offline page and caching. Push notifications and install analytics are not included in this release.</p><p><a href="'.e(url('/pwa-booster-diagnostics')).'" target="_blank">Open PWA setup diagnostics →</a></p>'; 
        if (session()->has('success')) $html .= '<div class="success">'.e(session('success')).'</div>';
        if (session()->has('errors') && session('errors')->has('app_icon')) $html .= '<div class="error">'.e(session('errors')->first('app_icon')).'</div>';
        $html .= '<form method="post" enctype="multipart/form-data" action="'.e(url('/admin/pwa-booster/settings')).'"><input type="hidden" name="_token" value="'.e(csrf_token()).'">';
        $iconDir = storage_path('app/pwa-booster-icons');
        $icon192Url = is_file($iconDir . '/icon-192.png') ? url('/pwa-booster-custom-icon-192.png') : url('/pwa-booster-icon-192.png');
        $icon512Url = is_file($iconDir . '/icon-512.png') ? url('/pwa-booster-custom-icon-512.png') : url('/pwa-booster-icon-512.png');
        $iconDir = storage_path('app/pwa-booster-icons');
        $icon192Url = is_file($iconDir . '/icon-192.png') ? url('/pwa-booster-custom-icon-192.png') : url('/pwa-booster-icon-192.png');
        $icon512Url = is_file($iconDir . '/icon-512.png') ? url('/pwa-booster-custom-icon-512.png') : url('/pwa-booster-icon-512.png');
        $html .= '<section class="section"><h2>Custom app icon</h2><p class="section-sub">Upload one square image. The plugin automatically creates optimized 192 × 192 and 512 × 512 PNG icons. JPG, PNG, WEBP, GIF and BMP are supported.</p><div class="field"><label for="app_icon">Upload square image (1:1 ratio)</label><div class="filebox"><input id="app_icon" type="file" name="app_icon" accept="image/png,image/jpeg,image/webp,image/gif,image/bmp"><small>Any square size up to 8 MB, for example 800 × 800. Non-square images are rejected with an error.</small></div></div><div class="grid"><div class="field"><label>192 × 192 preview</label><div class="icon-preview"><img id="preview_icon_192" src="'.e($icon192Url).'?v='.time().'" alt="192 pixel app icon preview"><span>Generated 192 × 192 icon</span></div></div><div class="field"><label>512 × 512 preview</label><div class="icon-preview icon-preview-large"><img id="preview_icon_512" src="'.e($icon512Url).'?v='.time().'" alt="512 pixel app icon preview"><span>Generated 512 × 512 icon</span></div></div></div><label class="check"><input type="checkbox" name="remove_custom_icons" value="1"> Remove custom icons and restore default icons</label></section>';
        $fields = [
            ['app_name','App name',$value('pwa_booster_app_name','My Store'),'text'],
            ['short_name','Short name',$value('pwa_booster_short_name','Store'),'text'],
            ['description','Description',$value('pwa_booster_description','Install this website for a faster app-like experience.'),'textarea'],
            ['theme_color','Theme colour',$value('pwa_booster_theme_color','#2457c5'),'color'],
            ['install_button_color','Install button colour',$value('pwa_booster_install_button_color','#2457c5'),'color'],
            ['install_button_text','Install button text',$value('pwa_booster_install_button_text','Install app'),'text'],
            ['install_prompt_title','Install prompt title',$value('pwa_booster_install_prompt_title','Install our app'),'text'],
            ['install_prompt_message','Install prompt message',$value('pwa_booster_install_prompt_message','Add this store to your home screen for quick access.'),'textarea'],
            ['install_prompt_delay','Install prompt delay (seconds)',$value('pwa_booster_install_prompt_delay','3'),'number'],
            ['install_prompt_cooldown_days','Dismissal cooldown (days)',$value('pwa_booster_install_prompt_cooldown_days','7'),'number'],
            ['offline_title','Offline page title',$value('pwa_booster_offline_title','You’re offline'),'text'],
            ['offline_message','Offline page message',$value('pwa_booster_offline_message','It looks like your internet connection is unavailable. Please reconnect and try again.'),'textarea'],
        ];
        foreach ($fields as [$name,$label,$fieldValue,$type]) {
            $html .= '<div class="field"><label for="'.e($name).'">'.e($label).'</label>';
            if ($type === 'textarea') $html .= '<textarea id="'.e($name).'" name="'.e($name).'" rows="3">'.e($fieldValue).'</textarea>';
            elseif ($type === 'color') $html .= '<div class="color-control"><input id="'.e($name).'_picker" type="color" value="'.e($fieldValue).'" aria-label="'.e($label).' picker"><input id="'.e($name).'" name="'.e($name).'" type="text" value="'.e($fieldValue).'" pattern="#[0-9a-fA-F]{6}" maxlength="7" required></div>';
            else $html .= '<input id="'.e($name).'" name="'.e($name).'" type="'.e($type).'" value="'.e($fieldValue).'" required>';
            $html .= '</div>';
        }
        $position = $value('pwa_booster_install_prompt_position', 'bottom-right');
        $html .= '<div class="field"><label for="install_prompt_position">Install prompt position</label><select id="install_prompt_position" name="install_prompt_position" style="width:100%;padding:10px;border:1px solid #cbd3df;border-radius:8px;font:inherit"><option value="bottom-right"'.($position === 'bottom-right' ? ' selected' : '').'>Bottom right</option><option value="bottom-left"'.($position === 'bottom-left' ? ' selected' : '').'>Bottom left</option></select></div>';
        $html .= '<label class="check"><input type="checkbox" name="pwa_enabled" value="1" '.$checked('pwa_booster_enabled',true).'> Enable PWA features</label>';
        $html .= '<label class="check"><input type="checkbox" name="install_button_enabled" value="1" '.$checked('pwa_booster_install_button_enabled',true).'> Show install button where supported</label>';
        $html .= '<label class="check"><input type="checkbox" name="asset_cache_enabled" value="1" '.$checked('pwa_booster_asset_cache_enabled',true).'> Cache static assets for repeat visits</label>';
        $html .= '<div class="actions"><button type="submit">Save settings</button><span class="hint">Changes apply after saving. Clear browser cache to refresh installed app metadata.</span></div><p class="hint">Service workers require HTTPS. Browser install prompts depend on device and browser support. Checkout, account, cart and admin pages are excluded from caching.</p></form><script>document.querySelectorAll(".color-control").forEach(function(box){var picker=box.querySelector("input[type=color]"),hex=box.querySelector("input[type=text]");picker.addEventListener("input",function(){hex.value=picker.value.toUpperCase();});hex.addEventListener("input",function(){if(/^#[0-9a-fA-F]{6}$/.test(hex.value)){picker.value=hex.value;}});});(function(){var input=document.getElementById("app_icon");if(!input)return;input.addEventListener("change",function(){var file=input.files&&input.files[0];if(!file)return;var url=URL.createObjectURL(file),probe=new Image();probe.onload=function(){if(probe.naturalWidth!==probe.naturalHeight){URL.revokeObjectURL(url);input.value="";alert("Please upload a square 1:1 image. The selected image is "+probe.naturalWidth+" × "+probe.naturalHeight+".");return;}document.getElementById("preview_icon_192").src=url;document.getElementById("preview_icon_512").src=url;};probe.onerror=function(){URL.revokeObjectURL(url);input.value="";alert("This image cannot be previewed. Please choose a valid image file.");};probe.src=url;});})();</script></main></body></html>';
        return response($html);
    })->name('pwa-booster.admin.settings');
});
