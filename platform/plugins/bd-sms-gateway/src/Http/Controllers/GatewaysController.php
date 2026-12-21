<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\Services\GatewayRegistry;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Ashikul\BdSmsGateway\Services\SmsManager;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GatewaysController extends Controller
{
    public function index(GatewayRegistry $registry, SettingsRepository $settings)
    {
        page_title()->setTitle('SMS Gateways');
        $items = [];
        foreach ($registry->all() as $key => $item) {
            $items[$key] = array_merge($item, ['enabled' => $registry->enabled($key), 'configured' => $registry->configured($key)]);
        }
        return view('plugins/bd-sms-gateway::gateways.index', ['gateways' => $items, 'defaultGateway' => $settings->get('default_gateway', 'bulksmsbd')]);
    }

    public function edit(string $gateway, GatewayRegistry $registry, SettingsRepository $settings)
    {
        abort_unless(isset($registry->all()[$gateway]), 404);
        page_title()->setTitle('Configure ' . $registry->all()[$gateway]['name']);
        return view('plugins/bd-sms-gateway::gateways.edit', ['gateway' => $gateway, 'meta' => $registry->all()[$gateway], 'settings' => $settings]);
    }

    public function update(Request $request, string $gateway, GatewayRegistry $registry, SettingsRepository $settings)
    {
        abort_unless(isset($registry->all()[$gateway]), 404);
        $data = $request->validate($this->rules($gateway));
        $values = ['gateway_' . $gateway . '_enabled' => $request->boolean('enabled')];
        foreach ($data as $key => $value) {
            if (in_array($key, ['api_key', 'token', 'auth_header_value'], true)) { continue; }
            $values['gateway_' . $gateway . '_' . $key] = $value;
        }
        $settings->set($values);
        foreach (['api_key', 'token', 'auth_header_value'] as $secret) {
            if ($request->filled($secret)) { $settings->setSecret('gateway_' . $gateway . '_' . $secret, $request->input($secret)); }
        }
        return redirect()->route('bd-sms.gateways.edit', $gateway)->with('success_msg', 'Gateway settings saved.');
    }

    public function test(Request $request, SmsManager $manager, GatewayRegistry $registry)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'message' => ['required', 'string', 'max:1000'], 'gateway' => ['required', Rule::in(array_keys($registry->all()))]]);
        $result = $manager->send(new SmsMessage($data['phone'], $data['message'], type: 'test'), $data['gateway'], false);
        return back()->with($result->accepted ? 'success_msg' : 'error_msg', $result->accepted ? 'Test SMS accepted. Message ID: ' . ($result->messageId ?: 'N/A') : 'Test failed: ' . $result->errorMessage);
    }

    private function rules(string $gateway): array
    {
        $common = ['endpoint' => ['nullable', 'url', 'max:500'], 'sender_id' => ['nullable', 'string', 'max:100']];
        return match ($gateway) {
            'greenweb' => $common + ['token' => ['nullable', 'string', 'max:1000'], 'balance_endpoint' => ['nullable', 'url', 'max:500']],
            'mimsms' => $common + ['api_key' => ['nullable', 'string', 'max:1000'], 'username' => ['required', 'string', 'max:191'], 'campaign_name' => ['nullable', 'string', 'max:191'], 'balance_endpoint' => ['nullable', 'url', 'max:500']],
            'generic' => array_merge($common, ['endpoint' => ['required', 'url', 'starts_with:https://', 'max:500'], 'api_key' => ['nullable', 'string', 'max:1000'], 'method' => ['required', Rule::in(['GET', 'POST'])], 'payload_type' => ['required', Rule::in(['form', 'json'])], 'phone_field' => ['required', 'string', 'max:100'], 'message_field' => ['required', 'string', 'max:100'], 'api_key_field' => ['nullable', 'string', 'max:100'], 'sender_field' => ['nullable', 'string', 'max:100'], 'success_path' => ['nullable', 'string', 'max:191'], 'success_value' => ['nullable', 'string', 'max:191'], 'message_id_path' => ['nullable', 'string', 'max:191'], 'error_path' => ['nullable', 'string', 'max:191'], 'static_parameters' => ['nullable', 'json'], 'auth_header' => ['nullable', 'string', 'max:100'], 'auth_header_value' => ['nullable', 'string', 'max:1000']]),
            default => $common + ['api_key' => ['nullable', 'string', 'max:1000'], 'balance_endpoint' => ['nullable', 'url', 'max:500']],
        };
    }
}
