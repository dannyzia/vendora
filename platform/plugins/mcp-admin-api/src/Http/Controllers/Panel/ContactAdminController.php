<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Facades\EmailHandler;
use Botble\Contact\Enums\ContactStatusEnum;
use Botble\Contact\Models\Contact;
use Botble\Contact\Models\ContactReply;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contacts → reply (D9).
 *
 * Replying sends an email to someone outside the marketplace, so a live send
 * needs confirm_send on top of the idempotency key.
 */
class ContactAdminController extends PanelController
{
    protected const PERMISSION = 'contacts.index';

    public function reply(Request $request, int $contact): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'contact', $contact)) {
            return $denied;
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_send' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'contact', $contact);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = Contact::query()->find($contact);

        if (! $record) {
            return $this->reject($request, 'contact', $contact, 'contact_not_found', sprintf('No contact message with id %d.', $contact), 404, [], $key);
        }

        $message = BaseHelper::clean($validated['message']);

        if (! $message) {
            return $this->reject($request, 'contact', $contact, 'empty_reply', 'The reply message is empty after cleaning.', 422, [], $key);
        }

        if (! $record->email || ! filter_var($record->email, FILTER_VALIDATE_EMAIL)) {
            return $this->reject($request, 'contact', $contact, 'contact_email_invalid', 'This contact has no valid email address to reply to.', 422, [], $key);
        }

        $after = ['contact_id' => $contact, 'to' => $record->email, 'message' => $message];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'contact', $contact, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $request->boolean('confirm_send', false)) {
            return $this->reject(
                $request,
                'contact',
                $contact,
                'send_confirmation_required',
                'This sends an email outside the marketplace. Resend with confirm_send=true after a human approved it.',
                422,
                ['required_field' => 'confirm_send'],
                $key
            );
        }

        $args = [
            'contact_name' => $record->name,
            'contact_subject' => $record->subject,
            'contact_email' => $record->email,
            'contact_content' => $record->content,
            'admin_reply_message' => $message,
            'site_title' => Theme::getSiteTitle(),
        ];

        $emailHandler = EmailHandler::setModule(CONTACT_MODULE_SCREEN_NAME);
        $emailHandler->setVariableValues($args);
        $emailHandler->sendUsingTemplate('admin-reply', $record->email);

        ContactReply::query()->create([
            'message' => $message,
            'contact_id' => $record->getKey(),
        ]);

        $record->status = ContactStatusEnum::READ();
        $record->save();

        $this->auditSuccess($request, 'contact', $contact, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
