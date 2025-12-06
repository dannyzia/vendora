<?php

namespace Vendora\Auction\Http\Controllers;

use Botble\Base\Facades\PageTitle;
use Botble\Base\Http\Controllers\BaseController;
use Vendora\Auction\Models\AuctionBid;
use Vendora\Auction\Tables\AuctionBidTable;

class AuctionBidController extends BaseController
{
    public function index(AuctionBidTable $table)
    {
        PageTitle::setTitle(trans('plugins/auction::auction.bids'));

        return $table->renderTable();
    }
}
