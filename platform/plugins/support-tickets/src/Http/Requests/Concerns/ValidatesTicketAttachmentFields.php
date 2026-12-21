<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Requests\Concerns;

use Botble\Member\Models\Member;
use Botble\SupportTickets\Services\TicketAttachmentStorageService;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

trait ValidatesTicketAttachmentFields
{
    protected function validateTicketAttachments(Validator $validator): void
    {
        if (! SupportTicketsSetting::attachmentsEnabled()) {
            return;
        }

        $member = auth('member')->user();
        if (! $member instanceof Member) {
            return;
        }

        $ids = $this->input('attachment_media_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }

        $files     = $this->file('attachments');
        $fileCount = 0;
        if (is_array($files)) {
            $fileCount = count(array_filter(
                $files,
                fn ($f) => $f instanceof UploadedFile && $f->isValid()
            ));
        } elseif ($files instanceof UploadedFile && $files->isValid()) {
            $fileCount = 1;
        }

        if (count($ids) + $fileCount > 5) {
            $validator->errors()->add('attachments', trans('plugins/support-tickets::ticket.attachments_max'));
        }

        if ($ids !== []) {
            $service = app(TicketAttachmentStorageService::class);
            if (! $service->mediaIdsValidForMember($member, $ids)) {
                $validator->errors()->add(
                    'attachment_media_ids',
                    trans('plugins/support-tickets::ticket.invalid_attachment_media')
                );
            }
        }
    }
}
