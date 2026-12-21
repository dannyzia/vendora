<?php

namespace Botble\Reviews\Forms;

use Botble\Base\Forms\FormAbstract;
use Botble\Base\Forms\FieldOptions\TextFieldOption;
use Botble\Base\Forms\FieldOptions\NumberFieldOption;
use Botble\Base\Forms\FieldOptions\TextareaFieldOption;
use Botble\Base\Forms\FieldOptions\SelectFieldOption;
use Botble\Base\Forms\Fields\TextField;
use Botble\Base\Forms\Fields\NumberField;
use Botble\Base\Forms\Fields\TextareaField;
use Botble\Base\Forms\Fields\SelectField;
use Botble\Reviews\Models\Review;

class ReviewForm extends FormAbstract
{
    public function setup(): void
    {
        $this
            ->model(Review::class)
            ->add('customer_name', TextField::class, TextFieldOption::make()
                ->label('Customer Name')
                ->disabled()
                ->toArray())
            ->add('star', NumberField::class, NumberFieldOption::make()
                ->label('Rating')
                ->disabled()
                ->toArray())
            ->add('comment', TextareaField::class, TextareaFieldOption::make()
                ->label('Comment')
                ->toArray())
            ->add('status', SelectField::class, SelectFieldOption::make()
                ->label('Status')
                ->choices([
                    'published' => 'Published',
                    'pending' => 'Pending',
                    'rejected' => 'Rejected',
                ])
                ->toArray())
            ->setBreakFieldPoint('status');
    }
}