<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\McpAdminApi\Services\AuditLogger;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Throwable;

abstract class McpWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function auditTargetType(): string
    {
        return 'product';
    }

    protected function auditTargetId(): ?int
    {
        $id = (int) $this->route('id');

        return $id > 0 ? $id : null;
    }

    protected function failedValidation(Validator $validator): void
    {
        try {
            app(AuditLogger::class)->record($this, [
                'http_status' => 422,
                'target_type' => $this->auditTargetType(),
                'target_id' => $this->auditTargetId(),
                'dry_run' => $this->boolean('dry_run', true),
                'idempotency_key' => $this->header('Idempotency-Key'),
            ]);
        } catch (Throwable) {
            // Auditing must never mask the validation error.
        }

        parent::failedValidation($validator);
    }
}
