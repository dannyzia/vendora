<?php

namespace Vendora\Auction\Tables;

use Botble\Table\Abstracts\TableAbstract;
use Botble\Table\Columns\Column;
use Botble\Table\Columns\CreatedAtColumn;
use Botble\Table\Columns\IdColumn;
use Illuminate\Database\Eloquent\Builder;
use Vendora\Auction\Models\AuctionBid;

class AuctionBidTable extends TableAbstract
{
    public function setup(): void
    {
        $this->model(AuctionBid::class);
    }

    public function query(): Builder
    {
        return $this->getModel()
            ->query()
            ->select([
                'id',
                'auction_id',
                'customer_id',
                'amount',
                'is_winning',
                'is_auto_bid',
                'created_at',
            ])
            ->with(['auction', 'customer'])
            ->orderByDesc('created_at');
    }

    public function columns(): array
    {
        return [
            IdColumn::make(),
            Column::make('auction_id')
                ->title('Auction')
                ->renderUsing(fn($item) => $item->auction?->name ?? '-'),
            Column::make('customer_id')
                ->title('Bidder')
                ->renderUsing(fn($item) => $item->customer?->name ?? '-'),
            Column::make('amount')
                ->title('Amount')
                ->alignCenter()
                ->renderUsing(fn($item) => number_format($item->amount, 2) . ' ৳'),
            Column::make('is_winning')
                ->title('Winning')
                ->alignCenter()
                ->renderUsing(fn($item) => $item->is_winning 
                    ? '<span class="badge bg-success">Yes</span>' 
                    : '<span class="badge bg-secondary">No</span>'),
            Column::make('is_auto_bid')
                ->title('Auto Bid')
                ->alignCenter()
                ->renderUsing(fn($item) => $item->is_auto_bid 
                    ? '<span class="badge bg-info">Auto</span>' 
                    : '-'),
            CreatedAtColumn::make(),
        ];
    }
}
