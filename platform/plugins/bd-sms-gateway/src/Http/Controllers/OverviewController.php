<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\Models\SmsLog;
use Ashikul\BdSmsGateway\Services\GatewayRegistry;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Ashikul\BdSmsGateway\Services\SystemHealthService;
use Illuminate\Routing\Controller;

class OverviewController extends Controller
{
    public function index(SystemHealthService $health, GatewayRegistry $gateways, SettingsRepository $settings)
    {
        page_title()->setTitle('BD SMS Gateway');
        $today = SmsLog::query()->whereDate('created_at', today());
        $stats = [
            'today' => (clone $today)->count(),
            'sent' => (clone $today)->whereIn('status', ['accepted', 'sent', 'delivered'])->count(),
            'failed' => (clone $today)->where('status', 'failed')->count(),
            'delivered' => (clone $today)->where('status', 'delivered')->count(),
        ];

        return view('plugins/bd-sms-gateway::overview', [
            'stats' => $stats,
            'checks' => $health->checks(),
            'recentLogs' => SmsLog::query()->latest()->limit(10)->get(),
            'gateways' => $gateways->all(),
            'defaultGateway' => $settings->get('default_gateway', 'bulksmsbd'),
        ]);
    }

    public function health(string $check, SystemHealthService $health)
    {
        $diagnostic = $health->diagnostic($check);

        abort_if($diagnostic === null, 404);

        page_title()->setTitle($diagnostic['label'] . ' — Diagnostic');

        return view('plugins/bd-sms-gateway::health.show', compact('diagnostic'));
    }
}
