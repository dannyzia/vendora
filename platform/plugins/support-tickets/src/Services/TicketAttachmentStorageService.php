<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Services;

use Botble\ACL\Models\User;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Botble\Media\Models\MediaFolder;
use Botble\Member\Models\Member;
use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Models\StTicketAttachment;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TicketAttachmentStorageService
{
    /**
     * Copy upload to a real path under storage — RvMedia uses File::get($file->getRealPath()) which breaks on Windows
     * when getRealPath() is empty or resolves badly ("File does not exist at path .").
     *
     * @return array{0: UploadedFile, 1: string|null} Relative path on the local disk to delete after RvMedia, or null.
     */
    public function prepareUploadedFileForRvMedia(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            return [$file, null];
        }

        $original = $file->getClientOriginalName() ?: 'upload.bin';
        $safe     = Str::uuid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $original);

        $relative = $file->storeAs('support-tickets/tmp', $safe, 'local');
        if ($relative === false) {
            return [$file, null];
        }

        $full = Storage::disk('local')->path($relative);

        if (! is_file($full) || ! is_readable($full)) {
            return [$file, null];
        }

        $mime = $file->getClientMimeType();
        if (! $mime && function_exists('mime_content_type')) {
            $mime = @mime_content_type($full) ?: null;
        }

        $wrapped = new UploadedFile(
            $full,
            $original,
            $mime ?? 'application/octet-stream',
            null,
            true
        );

        return [$wrapped, $relative];
    }

    /**
     * Assign existing media files (from RvMedia / upload-media) to a ticket.
     *
     * @param  list<int|string>  $mediaFileIds
     */
    public function attachMediaFileIdsToTicket(StTicket $ticket, Member $member, array $mediaFileIds): void
    {
        foreach ($mediaFileIds as $rawId) {
            $id = (int) $rawId;
            if ($id <= 0) {
                continue;
            }

            $media = MediaFile::query()->withoutGlobalScopes()->find($id);
            if (! $media || ! $this->mediaFileBelongsToMember($media, $member)) {
                continue;
            }

            self::ensureMediaUserIdForMemberUpload($media);

            StTicketAttachment::query()->firstOrCreate([
                'ticket_id'     => $ticket->getKey(),
                'media_file_id' => $media->getKey(),
            ]);
        }
    }

    /**
     * @param  array<int, UploadedFile|null>|UploadedFile|null  $files
     */
    public function storeMany(StTicket $ticket, Member $member, array|UploadedFile|null $files): void
    {
        $list = $this->normalizeUploadedFiles($files);

        foreach ($list as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            [$ready, $tmpRelative] = $this->prepareUploadedFileForRvMedia($file);

            try {
                $result = RvMedia::handleUpload($ready, 0, $member->upload_folder, skipValidation: true);
            } finally {
                if ($tmpRelative !== null) {
                    Storage::disk('local')->delete($tmpRelative);
                }
            }

            if ($result['error'] || empty($result['data'])) {
                continue;
            }

            $payload = $result['data'];
            $media   = $payload instanceof JsonResource ? $payload->resource : $payload;

            if (! $media instanceof MediaFile || ! $media->getKey()) {
                continue;
            }

            self::ensureMediaUserIdForMemberUpload($media);

            StTicketAttachment::query()->create([
                'ticket_id'     => $ticket->getKey(),
                'media_file_id' => $media->getKey(),
            ]);
        }
    }

    /**
     * Media is stored under the member upload folder; RvMedia may set user_id to 0 when the member guard is active.
     */
    public static function ensureMediaUserIdForMemberUpload(MediaFile $media): void
    {
        if ((int) $media->user_id !== 0) {
            return;
        }

        $userId = User::query()->orderBy('id')->value('id');
        if ($userId) {
            MediaFile::query()->withoutGlobalScopes()->whereKey($media->getKey())->update(['user_id' => $userId]);
        }
    }

    public function mediaFileBelongsToMember(MediaFile $media, Member $member): bool
    {
        $folderSlug = trim(str_replace('\\', '/', (string) $member->upload_folder), '/');
        $url        = str_replace('\\', '/', (string) $media->url);

        if ($folderSlug !== '' && Str::contains($url, $folderSlug)) {
            return true;
        }

        $folder = MediaFolder::query()->withoutGlobalScopes()->find($media->folder_id);

        return $folder && $folderSlug !== '' && Str::contains(str_replace('\\', '/', (string) $folder->slug), $folderSlug);
    }

    /**
     * @param  list<int|string>  $mediaFileIds
     */
    public function mediaIdsValidForMember(Member $member, array $mediaFileIds): bool
    {
        foreach ($mediaFileIds as $rawId) {
            $id = (int) $rawId;
            if ($id <= 0) {
                return false;
            }

            $media = MediaFile::query()->withoutGlobalScopes()->find($id);
            if (! $media || ! $this->mediaFileBelongsToMember($media, $member)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, UploadedFile|null>|UploadedFile|null  $files
     * @return list<UploadedFile>
     */
    private function normalizeUploadedFiles(array|UploadedFile|null $files): array
    {
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        $out = [];
        foreach ($files as $f) {
            if ($f instanceof UploadedFile) {
                $out[] = $f;
            }
        }

        return $out;
    }
}
