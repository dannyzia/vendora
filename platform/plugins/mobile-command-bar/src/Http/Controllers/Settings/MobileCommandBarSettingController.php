<?php

namespace Botble\MobileCommandBar\Http\Controllers\Settings;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\MobileCommandBar\Http\Requests\MobileCommandBarSettingRequest;
use Botble\MobileCommandBar\Supports\MobileCommandBarHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MobileCommandBarSettingController extends BaseController
{
    public function edit(Request $request): View
    {
        $this->pageTitle(trans('plugins/mobile-command-bar::mobile-command-bar.settings_title'));

        $locales = MobileCommandBarHelper::supportedLocales();
        $editingLocale = self::resolveLocale($request->query('mcb_lang'), $locales);

        return view('plugins/mobile-command-bar::settings', [
            'settings' => MobileCommandBarHelper::settings($editingLocale),
            'locales' => $locales,
            'editingLocale' => $editingLocale,
        ]);
    }

    public function update(
        MobileCommandBarSettingRequest $request,
        BaseHttpResponse $response
    ): BaseHttpResponse|RedirectResponse {
        $locales = MobileCommandBarHelper::supportedLocales();
        $editingLocale = self::resolveLocale($request->input('mcb_lang'), $locales);

        MobileCommandBarHelper::save((array) $request->validated('mcb', []), $editingLocale);

        return $response
            ->setPreviousUrl(route('mobile-command-bar.settings', $editingLocale ? ['mcb_lang' => $editingLocale] : []))
            ->withUpdatedSuccessMessage();
    }

    /**
     * Only trust a locale code that is actually a currently supported
     * language, so a stale/tampered query string can never write into
     * an arbitrary setting key.
     */
    protected static function resolveLocale(mixed $requested, array $locales): ?string
    {
        $requested = (string) $requested;

        return ($requested !== '' && array_key_exists($requested, $locales)) ? $requested : null;
    }

    public function reset(BaseHttpResponse $response): BaseHttpResponse|RedirectResponse
    {
        MobileCommandBarHelper::resetToDefaults();

        return $response
            ->setPreviousUrl(route('mobile-command-bar.settings'))
            ->withUpdatedSuccessMessage();
    }

    /**
     * Clears text overrides (for the shared value, or one language)
     * so those fields fall back to this plugin's language-file
     * translations - the fix for sites that saved English text into
     * the old single/shared fields before multi-language support
     * existed, which would otherwise keep hiding the real translation.
     */
    public function resetText(Request $request, BaseHttpResponse $response): BaseHttpResponse|RedirectResponse
    {
        $locales = MobileCommandBarHelper::supportedLocales();
        $editingLocale = self::resolveLocale($request->input('mcb_lang'), $locales);

        MobileCommandBarHelper::resetTranslatableText($editingLocale);

        return $response
            ->setPreviousUrl(route('mobile-command-bar.settings', $editingLocale ? ['mcb_lang' => $editingLocale] : []))
            ->setMessage(trans('plugins/mobile-command-bar::mobile-command-bar.sections.reset_text_success'));
    }
}
