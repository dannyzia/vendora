<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Controllers;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Botble\Member\Models\Member;
use Botble\SupportTickets\Http\Requests\MemberStoreTicketRequest;
use Botble\SupportTickets\Http\Requests\TicketReplyRequest;
use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Models\StTicketMessage;
use Botble\SupportTickets\Services\TicketAdminNotifier;
use Botble\SupportTickets\Services\TicketAttachmentStorageService;
use Botble\SupportTickets\Support\OptionalMemberLicenses;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MemberTicketController extends BaseController
{
    public function index(Request $request)
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        $tickets = StTicket::query()
            ->where('member_id', $member->getKey())
            ->latest('last_activity_at')
            ->paginate(15);

        return view('plugins/support-tickets::themes.tickets.index', compact('tickets'));
    }

    public function create()
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();
        $licenseChoices = OptionalMemberLicenses::choicesForMember($member);
        $editorEnabled  = SupportTicketsSetting::editorEnabled();

        return view('plugins/support-tickets::themes.tickets.create', compact('licenseChoices', 'editorEnabled'));
    }

    public function store(
        MemberStoreTicketRequest $request,
        TicketAttachmentStorageService $attachmentStorage,
        TicketAdminNotifier $notifier,
    ) {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        $rawLicenseId = $request->validated('related_license_id');
        [$relatedLicenseId, $licenseSnapshot] = $this->resolveLicenseContext(
            $member,
            $rawLicenseId !== null && $rawLicenseId !== '' ? (int) $rawLicenseId : null
        );

        $ticket = StTicket::query()->create([
            'member_id'                => $member->getKey(),
            'related_license_id'       => $relatedLicenseId,
            'related_license_snapshot' => $licenseSnapshot,
            'subject'                  => BaseHelper::clean($request->validated('subject')),
            'status'                   => StTicket::STATUS_OPEN,
            'priority'                 => $request->validated('priority') ?: StTicket::PRIORITY_NORMAL,
            'last_activity_at'         => now(),
        ]);

        StTicketMessage::query()->create([
            'ticket_id'   => $ticket->getKey(),
            'body'        => BaseHelper::clean($request->validated('message')),
            'author_type' => Member::class,
            'author_id'   => $member->getKey(),
        ]);

        if (SupportTicketsSetting::attachmentsEnabled()) {
            $ids = $request->input('attachment_media_ids', []);
            $attachmentStorage->attachMediaFileIdsToTicket($ticket, $member, is_array($ids) ? $ids : []);
            $attachmentStorage->storeMany($ticket, $member, $request->file('attachments'));
        }

        $notifier->notifyNewTicket($ticket);

        return $this->httpResponse()
            ->setNextRoute('public.member.support-tickets.show', $ticket->getKey())
            ->setMessage(trans('plugins/support-tickets::ticket.created_success'));
    }

    public function show(int $id)
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        $ticket = StTicket::query()
            ->where('member_id', $member->getKey())
            ->whereKey($id)
            ->with(['attachments.mediaFile'])
            ->firstOrFail();

        $order = SupportTicketsSetting::messagesNewestFirst() ? 'desc' : 'asc';
        $messages = $ticket->messages()->orderBy('id', $order)->with('author')->get();

        $editorEnabled = SupportTicketsSetting::editorEnabled();

        return view('plugins/support-tickets::themes.tickets.show', compact('ticket', 'messages', 'editorEnabled'));
    }

    public function reply(
        TicketReplyRequest $request,
        int $id,
        TicketAdminNotifier $notifier,
        TicketAttachmentStorageService $attachmentStorage,
    ) {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        $ticket = StTicket::query()
            ->where('member_id', $member->getKey())
            ->whereKey($id)
            ->firstOrFail();

        if (! $ticket->isOpen()) {
            return $this->httpResponse()
                ->setError()
                ->setMessage(trans('plugins/support-tickets::ticket.closed_no_reply'));
        }

        StTicketMessage::query()->create([
            'ticket_id'   => $ticket->getKey(),
            'body'        => BaseHelper::clean($request->validated('message')),
            'author_type' => Member::class,
            'author_id'   => $member->getKey(),
        ]);

        if (SupportTicketsSetting::attachmentsEnabled()) {
            $ids = $request->input('attachment_media_ids', []);
            $attachmentStorage->attachMediaFileIdsToTicket($ticket, $member, is_array($ids) ? $ids : []);
            $attachmentStorage->storeMany($ticket, $member, $request->file('attachments'));
        }

        $ticket->update([
            'last_activity_at' => now(),
            'status'           => StTicket::STATUS_PENDING,
        ]);

        $notifier->notifyMemberReplied($ticket);

        return $this->httpResponse()
            ->setNextRoute('public.member.support-tickets.show', $ticket->getKey())
            ->setMessage(trans('plugins/support-tickets::ticket.reply_sent'));
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private function resolveLicenseContext(Member $member, ?int $relatedLicenseId): array
    {
        if ($relatedLicenseId === null || ! OptionalMemberLicenses::isAvailable()) {
            return [null, null];
        }

        $licenseClass = 'Botble\LicenseManager\Models\LmLicense';

        $lic = $licenseClass::query()
            ->whereKey($relatedLicenseId)
            ->where('member_id', $member->getKey())
            ->with('product')
            ->first();

        if (! $lic) {
            return [null, null];
        }

        $snapshot = trim(($lic->product?->name ? $lic->product->name . ' — ' : '') . (string) $lic->license_key);

        return [$lic->getKey(), Str::limit($snapshot, 500)];
    }

    public function uploadMedia(Request $request, TicketAttachmentStorageService $attachmentStorage)
    {
        if (! SupportTicketsSetting::attachmentsEnabled()) {
            return $this
                ->httpResponse()
                ->setError()
                ->setMessage(trans('plugins/support-tickets::ticket.attachments_disabled'));
        }

        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        /** @var Member $member */
        $member = Auth::guard('member')->user();

        [$upload, $tmpRelative] = $attachmentStorage->prepareUploadedFileForRvMedia($request->file('file'));

        $result = ['error' => true];
        try {
            $result = RvMedia::handleUpload($upload, 0, $member->upload_folder, skipValidation: true);
        } finally {
            if ($tmpRelative !== null) {
                Storage::disk('local')->delete($tmpRelative);
            }
        }

        if (! empty($result['error'])) {
            return $this
                ->httpResponse()
                ->setError()
                ->setMessage($result['message'] ?? trans('plugins/support-tickets::ticket.upload_failed'));
        }

        $payload = $result['data'] ?? null;
        $media   = $payload instanceof JsonResource ? $payload->resource : $payload;

        if (! $media instanceof MediaFile || ! $media->getKey()) {
            return $this
                ->httpResponse()
                ->setError()
                ->setMessage(trans('plugins/support-tickets::ticket.upload_failed'));
        }

        TicketAttachmentStorageService::ensureMediaUserIdForMemberUpload($media);
        $media->refresh();

        if (! $attachmentStorage->mediaFileBelongsToMember($media, $member)) {
            MediaFile::query()->withoutGlobalScopes()->whereKey($media->getKey())->forceDelete();

            return $this
                ->httpResponse()
                ->setError()
                ->setMessage(trans('plugins/support-tickets::ticket.upload_failed'));
        }

        return $this->httpResponse()->setData([
            'id'   => $media->getKey(),
            'name' => $media->name,
            'url'  => RvMedia::url($media->url),
        ]);
    }
}
