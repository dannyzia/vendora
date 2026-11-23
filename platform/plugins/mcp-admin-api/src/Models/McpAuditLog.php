<?php

namespace Botble\McpAdminApi\Models;

use Botble\Base\Models\BaseModel;

class McpAuditLog extends BaseModel
{
    protected $table = 'mcp_admin_audit_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'admin_user_id' => 'int',
        'target_id' => 'int',
        'dry_run' => 'bool',
        'before_state' => 'array',
        'after_state' => 'array',
        'http_status' => 'int',
        'created_at' => 'datetime',
    ];
}
