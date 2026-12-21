<?php

namespace Botble\Reviews\Tables;

use Botble\Base\Facades\BaseHelper;
use Botble\Table\Abstracts\TableAbstract;
use Botble\Table\Actions\DeleteAction;
use Botble\Table\Actions\EditAction;
use Botble\Table\BulkActions\DeleteBulkAction;
use Botble\Table\Columns\Column;
use Botble\Table\Columns\CreatedAtColumn;
use Botble\Table\Columns\IdColumn;
use Botble\Table\Columns\StatusColumn;
use Botble\Reviews\Models\Review;
use Illuminate\Database\Eloquent\Builder;

class ReviewTable extends TableAbstract
{
    public function setup(): void
    {
        $this
            ->model(Review::class)
            ->addActions([
                \Botble\Table\Actions\Action::make('approve')
                    ->route('reviews.approve')
                    ->icon('ti ti-check')
                    ->label('Approve')
                    ->color('success'),
                \Botble\Table\Actions\Action::make('reject')
                    ->route('reviews.reject')
                    ->icon('ti ti-x')
                    ->label('Reject')
                    ->color('danger'),
                EditAction::make()->route('reviews.edit'),
                DeleteAction::make()->route('reviews.destroy'),
            ]);
    }

    public function columns(): array
    {
        return [
            IdColumn::make(),
            Column::make('customer_name')->title('Customer'),
            Column::make('star')->title('Rating'),
            Column::make('comment')->title('Comment')->limit(50),
            Column::make('reference_type')->title('On Content'),
            CreatedAtColumn::make(),
            StatusColumn::make(),
        ];
    }

    public function bulkActions(): array
    {
        return [
            DeleteBulkAction::make()->permission('reviews.destroy'),
        ];
    }

    public function buttons(): array
    {
        return [];
    }
}
