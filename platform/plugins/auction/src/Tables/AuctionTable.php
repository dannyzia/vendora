<?php

namespace Vendora\Auction\Tables;

use Botble\Base\Facades\Html;
use Botble\Table\Abstracts\TableAbstract;
use Botble\Table\Actions\DeleteAction;
use Botble\Table\Actions\EditAction;
use Botble\Table\BulkActions\DeleteBulkAction;
use Botble\Table\Columns\Column;
use Botble\Table\Columns\CreatedAtColumn;
use Botble\Table\Columns\IdColumn;
use Botble\Table\Columns\ImageColumn;
use Botble\Table\Columns\NameColumn;
use Botble\Table\Columns\StatusColumn;
use Illuminate\Database\Eloquent\Builder;
use Vendora\Auction\Models\Auction;

class AuctionTable extends TableAbstract
{
    public function setup(): void
    {
        $this
            ->model(Auction::class)
            ->addActions([
                EditAction::make()->route('auction.edit'),
                DeleteAction::make()->route('auction.destroy'),
            ])
            ->addBulkActions([
                DeleteBulkAction::make()->permission('auction.destroy'),
            ]);
    }

    public function query(): Builder
    {
        return $this->getModel()
            ->query()
            ->select([
                'id',
                'name',
                'image',
                'starting_price',
                'current_bid',
                'bid_count',
                'status',
                'end_time',
                'seller_type',
                'created_at',
            ])
            ->with(['store', 'customer']);
    }

    public function columns(): array
    {
        return [
            IdColumn::make(),
            ImageColumn::make(),
            NameColumn::make()->route('auction.edit'),
            Column::make('starting_price')
                ->title('Starting Price')
                ->alignCenter()
                ->renderUsing(fn ($item) => number_format($item->starting_price, 2).' ৳'),
            Column::make('current_bid')
                ->title('Current Bid')
                ->alignCenter()
                ->renderUsing(fn ($item) => $item->current_bid ? number_format($item->current_bid, 2).' ৳' : '-'),
            Column::make('bid_count')
                ->title('Bids')
                ->alignCenter(),
            Column::make('seller_type')
                ->title('Seller Type')
                ->alignCenter()
                ->renderUsing(fn ($item) => Html::tag('span', ucfirst($item->getRawOriginal('seller_type') ?: (string) $item->seller_type), [
                    'class' => 'badge bg-'.(($item->getRawOriginal('seller_type') ?: (string) $item->seller_type) === 'vendor' ? 'primary' : 'info'),
                ])),
            Column::make('end_time')
                ->title('Ends')
                ->alignCenter()
                ->renderUsing(fn ($item) => $item->end_time->format('M d, Y H:i')),
            StatusColumn::make(),
            CreatedAtColumn::make(),
        ];
    }
}
