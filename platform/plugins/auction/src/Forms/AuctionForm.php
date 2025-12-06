<?php

namespace Vendora\Auction\Forms;

use Botble\Base\Forms\FieldOptions\ContentFieldOption;
use Botble\Base\Forms\FieldOptions\DescriptionFieldOption;
use Botble\Base\Forms\FieldOptions\NameFieldOption;
use Botble\Base\Forms\FieldOptions\StatusFieldOption;
use Botble\Base\Forms\Fields\EditorField;
use Botble\Base\Forms\Fields\MediaImageField;
use Botble\Base\Forms\Fields\SelectField;
use Botble\Base\Forms\Fields\TextField;
use Botble\Base\Forms\FormAbstract;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Marketplace\Models\Store;
use Vendora\Auction\Enums\AuctionConditionEnum;
use Vendora\Auction\Enums\AuctionStatusEnum;
use Vendora\Auction\Enums\SellerTypeEnum;
use Vendora\Auction\Http\Requests\AuctionRequest;
use Vendora\Auction\Models\Auction;

class AuctionForm extends FormAbstract
{
    public function setup(): void
    {
        $this
            ->model(Auction::class)
            ->setValidatorClass(AuctionRequest::class)
            ->add('name', TextField::class, NameFieldOption::make()->required()->toArray())
            ->add('description', EditorField::class, DescriptionFieldOption::make()->toArray())
            ->add('content', EditorField::class, ContentFieldOption::make()->toArray())
            ->add('image', MediaImageField::class, [
                'label' => __('Image'),
            ])
            ->add('category_id', SelectField::class, [
                'label' => __('Category'),
                'choices' => ProductCategory::query()->pluck('name', 'id')->toArray(),
                'attr' => [
                    'class' => 'form-control select-search-full',
                ],
            ])
            ->add('starting_price', TextField::class, [
                'label' => __('Starting Price'),
                'attr' => [
                    'type' => 'number',
                    'step' => '0.01',
                    'min' => '0',
                ],
            ])
            ->add('reserve_price', TextField::class, [
                'label' => __('Reserve Price'),
                'help_block' => [
                    'text' => __('Minimum price required to sell. Leave empty for no reserve.'),
                ],
                'attr' => [
                    'type' => 'number',
                    'step' => '0.01',
                    'min' => '0',
                ],
            ])
            ->add('buy_now_price', TextField::class, [
                'label' => __('Buy Now Price'),
                'help_block' => [
                    'text' => __('Allow instant purchase at this price. Leave empty to disable.'),
                ],
                'attr' => [
                    'type' => 'number',
                    'step' => '0.01',
                    'min' => '0',
                ],
            ])
            ->add('min_bid_increment', TextField::class, [
                'label' => __('Minimum Bid Increment'),
                'attr' => [
                    'type' => 'number',
                    'step' => '0.01',
                    'min' => '1',
                ],
                'default_value' => 1,
            ])
            ->add('start_time', TextField::class, [
                'label' => __('Start Time'),
                'attr' => [
                    'type' => 'datetime-local',
                ],
                'default_value' => now()->format('Y-m-d\TH:i'),
            ])
            ->add('end_time', TextField::class, [
                'label' => __('End Time'),
                'attr' => [
                    'type' => 'datetime-local',
                ],
                'default_value' => now()->addDays(7)->format('Y-m-d\TH:i'),
            ])
            ->add('seller_type', SelectField::class, [
                'label' => __('Seller Type'),
                'choices' => SellerTypeEnum::labels(),
            ])
            ->add('store_id', SelectField::class, [
                'label' => __('Store (for Vendor)'),
                'choices' => ['' => __('-- Select --')] + Store::query()->pluck('name', 'id')->toArray(),
                'attr' => [
                    'class' => 'form-control select-search-full',
                ],
            ])
            ->add('condition', SelectField::class, [
                'label' => __('Condition'),
                'choices' => AuctionConditionEnum::labels(),
            ])
            ->add('auto_extend', SelectField::class, [
                'label' => __('Auto Extend'),
                'choices' => [
                    1 => __('Yes'),
                    0 => __('No'),
                ],
                'default_value' => 1,
                'help_block' => [
                    'text' => __('Automatically extend auction if bid placed near end time.'),
                ],
            ])
            ->add('extend_minutes', TextField::class, [
                'label' => __('Extension Minutes'),
                'attr' => [
                    'type' => 'number',
                    'min' => '1',
                ],
                'default_value' => 10,
            ])
            ->add('location', TextField::class, [
                'label' => __('Location'),
            ])
            ->add('shipping_available', SelectField::class, [
                'label' => __('Shipping Available'),
                'choices' => [
                    1 => __('Yes'),
                    0 => __('No'),
                ],
                'default_value' => 1,
            ])
            ->add('shipping_cost', TextField::class, [
                'label' => __('Shipping Cost'),
                'attr' => [
                    'type' => 'number',
                    'step' => '0.01',
                    'min' => '0',
                ],
            ])
            ->add('status', SelectField::class, StatusFieldOption::make()
                ->choices(AuctionStatusEnum::labels())
                ->toArray());
    }
}
