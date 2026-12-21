<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\Models\SmsLog;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;

class LogsController extends Controller
{
    public function index(Request $request)
    {
        page_title()->setTitle('SMS Delivery Logs');
        $query = SmsLog::query()->latest();
        foreach (['gateway', 'status', 'message_type'] as $field) {
            if ($request->filled($field)) { $query->where($field, $request->string($field)->toString()); }
        }
        if ($request->filled('phone')) { $query->where('recipient', 'like', '%' . preg_replace('/\D/', '', $request->input('phone')) . '%'); }
        return view('plugins/bd-sms-gateway::logs.index', ['logs' => $query->paginate(25)->withQueryString()]);
    }

    public function show(SmsLog $log)
    {
        page_title()->setTitle('SMS Log #' . $log->id);
        return view('plugins/bd-sms-gateway::logs.show', compact('log'));
    }

    public function destroy(SmsLog $log)
    {
        $log->delete();
        return redirect()->route('bd-sms.logs.index')->with('success_msg', 'SMS log deleted.');
    }
}
