<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Models;

use Botble\Base\Models\BaseModel;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StTicketAttachment extends BaseModel
{
    protected $table = 'st_ticket_attachments';

    protected $fillable = [
        'ticket_id',
        'media_file_id',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(StTicket::class, 'ticket_id');
    }

    /**
     * Without "own media" scope so admin/staff can open files uploaded by members (different user_id).
     */
    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'media_file_id')
            ->withoutGlobalScopes();
    }

    public function publicDownloadUrl(): ?string
    {
        $file = $this->mediaFile;

        if (! $file || ! $file->getKey()) {
            return null;
        }

        if ($file->url !== null && $file->url !== '') {
            return RvMedia::url($file->url);
        }

        return $file->indirect_url ?: null;
    }

    public function attachmentDisplayName(): string
    {
        $file = $this->mediaFile;

        if ($file && $file->getKey()) {
            if ($file->name) {
                return (string) $file->name;
            }

            if ($file->url) {
                return basename((string) $file->url);
            }
        }

        return 'file #' . (string) $this->media_file_id;
    }
}
 