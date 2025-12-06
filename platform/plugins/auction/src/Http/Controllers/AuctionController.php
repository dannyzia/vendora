<?php

namespace Vendora\Auction\Http\Controllers;

use Botble\Base\Facades\PageTitle;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Illuminate\Http\Request;
use Vendora\Auction\Models\Auction;
use Vendora\Auction\Tables\AuctionTable;
use Vendora\Auction\Forms\AuctionForm;
use Vendora\Auction\Http\Requests\AuctionRequest;

class AuctionController extends BaseController
{
    public function index(AuctionTable $table)
    {
        PageTitle::setTitle(trans('plugins/auction::auction.name'));

        return $table->renderTable();
    }

    public function create()
    {
        PageTitle::setTitle(trans('plugins/auction::auction.create'));

        return AuctionForm::create()->renderForm();
    }

    public function store(AuctionRequest $request, BaseHttpResponse $response)
    {
        $auction = Auction::query()->create($request->validated());

        return $response
            ->setPreviousUrl(route('auction.index'))
            ->setNextUrl(route('auction.edit', $auction->id))
            ->setMessage(trans('core/base::notices.create_success_message'));
    }

    public function edit(int $id)
    {
        $auction = Auction::query()->findOrFail($id);

        PageTitle::setTitle(trans('plugins/auction::auction.edit') . ' "' . $auction->name . '"');

        return AuctionForm::createFromModel($auction)->renderForm();
    }

    public function update(int $id, AuctionRequest $request, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);
        $auction->update($request->validated());

        return $response
            ->setPreviousUrl(route('auction.index'))
            ->setMessage(trans('core/base::notices.update_success_message'));
    }

    public function destroy(int $id, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);
        $auction->delete();

        return $response->setMessage(trans('core/base::notices.delete_success_message'));
    }
}
