<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\Base\Facades\BaseHelper;
use Botble\Base\Http\Actions\DeleteResourceAction;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Supports\Breadcrumb;
use Botble\SupportTickets\Http\Requests\TicketReplyRequest;
use Botble\SupportTickets\Http\Requests\TicketUpdateRequest;
use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Models\StTicketMessage;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Botble\SupportTickets\Tables\TicketTable;

class TicketController extends BaseController
{
    protected function breadcrumb(): Breadcrumb
    {
        return parent::breadcrumb()
            ->add(trans('plugins/support-tickets::ticket.menu_parent'))
            ->add(trans('plugins/support-tickets::ticket.menu'), route('st-tickets.index'));
    }

    public function index(TicketTable $table)
    {
        $this->pageTitle(trans('plugins/support-tickets::ticket.menu'));

        return $table->renderTable();
    }

    public function show(StTicket $stTicket)
    {
        $this->breadcrumb()
            ->add(trans('plugins/support-tickets::ticket.menu'), route('st-tickets.index'));

        $this->pageTitle($stTicket->ticket_number . ' — ' . \Illuminate\Support\Str::limit((string) $stTicket->subject, 40));

        $stTicket->load(['member', 'assignedTo', 'attachments.mediaFile']);

        $order = SupportTicketsSetting::messagesNewestFirst() ? 'desc' : 'asc';

        $messages = $stTicket->messages()->orderBy('id', $order)->with('author')->get();

        $staffUsers = User::query()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'username', 'email']);

        $editorEnabled = SupportTicketsSetting::editorEnabled();

        return view('plugins/support-tickets::tickets.show', compact('stTicket', 'staffUsers', 'messages', 'editorEnabled'));
    }

    public function reply(StTicket $stTicket, TicketReplyRequest $request)
    {
        $body = BaseHelper::clean($request->validated('message'));

        StTicketMessage::query()->create([
            'ticket_id'   => $stTicket->getKey(),
            'body'        => $body,
            'author_type' => User::class,
            'author_id'   => auth()->id(),
        ]);

        $stTicket->update([
            'last_activity_at' => now(),
            'status'           => $stTicket->status === StTicket::STATUS_OPEN
                ? StTicket::STATUS_IN_PROGRESS
                : $stTicket->status,
        ]);

        return $this
            ->httpResponse()
            ->setPreviousRoute('st-tickets.show', ['stTicket' => $stTicket->getKey()])
            ->setMessage(trans('plugins/support-tickets::ticket.reply_sent'));
    }

    public function update(StTicket $stTicket, TicketUpdateRequest $request)
    {
        $data = $request->validated();

        if ($data['status'] === StTicket::STATUS_CLOSED && $stTicket->closed_at === null) {
            $data['closed_at'] = now();
        }
        if ($data['status'] !== StTicket::STATUS_CLOSED) {
            $data['closed_at'] = null;
        }

        $stTicket->update($data);
        $stTicket->touchActivity();

        return $this
            ->httpResponse()
            ->setPreviousRoute('st-tickets.show', ['stTicket' => $stTicket->getKey()])
            ->withUpdatedSuccessMessage();
    }

    public function destroy(StTicket $stTicket): DeleteResourceAction
    {
        return DeleteResourceAction::make($stTicket);
    }
}
