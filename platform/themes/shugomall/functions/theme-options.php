<?php

use Botble\Theme\Events\RenderingThemeOptionSettings;
use Botble\Theme\Facades\ThemeOption;
use Botble\Theme\ThemeOption\Fields\ColorField;
use Botble\Theme\ThemeOption\Fields\TextField;
use Botble\Theme\ThemeOption\ThemeOptionSection;

app('events')->listen(RenderingThemeOptionSettings::class, function (): void {
    ThemeOption::setSection(
        ThemeOptionSection::make('opt-text-subsection-shugomall')
            ->title(__('ShugoMall'))
            ->priority(40)
    );

    $sectionId = 'opt-text-subsection-shugomall';

    ThemeOption::setField(
        ColorField::make()
            ->sectionId($sectionId)
            ->name('primary_color')
            ->label(__('Primary brand color'))
            ->defaultValue('#0F6B5F')
    );

    ThemeOption::setField(
        ColorField::make()
            ->sectionId($sectionId)
            ->name('checkout_primary_color')
            ->label(__('Checkout primary color'))
            ->defaultValue('#0F6B5F')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('sell_on_site_text')
            ->label(__('Sell on site button text'))
            ->defaultValue('Sell on ShugoMall')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_returns_policy_url')
            ->label(__('Returns policy URL'))
            ->defaultValue('/returns-and-refunds-policy')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_auction_rules_url')
            ->label(__('Auction rules URL'))
            ->defaultValue('/auction-rules')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_help_url')
            ->label(__('Help URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_about_url')
            ->label(__('About URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_careers_url')
            ->label(__('Careers URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_vendor_guide_url')
            ->label(__('Vendor guide URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_privacy_url')
            ->label(__('Privacy policy URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_terms_url')
            ->label(__('Terms URL'))
            ->defaultValue('')
    );

    ThemeOption::setField(
        TextField::make()
            ->sectionId($sectionId)
            ->name('shugomall_faq_url')
            ->label(__('FAQ URL'))
            ->defaultValue('')
    );
});
