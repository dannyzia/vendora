<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\Models\SmsTemplate;
use Ashikul\BdSmsGateway\Services\GatewayRegistry;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TemplatesController extends Controller
{
    public function index()
    {
        page_title()->setTitle('SMS Templates');
        return view('plugins/bd-sms-gateway::templates.index', ['templates' => SmsTemplate::query()->latest()->paginate(25)]);
    }

    public function create(GatewayRegistry $gateways)
    {
        page_title()->setTitle('Create SMS Template');
        return view('plugins/bd-sms-gateway::templates.form', ['template' => new SmsTemplate(), 'gateways' => $gateways->all()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        SmsTemplate::query()->create($data);
        return redirect()->route('bd-sms.templates.index')->with('success_msg', 'SMS template created.');
    }

    public function edit(SmsTemplate $template, GatewayRegistry $gateways)
    {
        page_title()->setTitle('Edit SMS Template');
        return view('plugins/bd-sms-gateway::templates.form', ['template' => $template, 'gateways' => $gateways->all()]);
    }

    public function update(Request $request, SmsTemplate $template)
    {
        $template->update($this->validateData($request, $template));
        return redirect()->route('bd-sms.templates.index')->with('success_msg', 'SMS template updated.');
    }

    public function destroy(SmsTemplate $template)
    {
        $template->delete();
        return redirect()->route('bd-sms.templates.index')->with('success_msg', 'SMS template deleted.');
    }

    private function validateData(Request $request, ?SmsTemplate $template = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_\-]+$/', Rule::unique('bd_sms_templates', 'key')->ignore($template?->id)],
            'language' => ['required', 'string', 'max:10'], 'content' => ['required', 'string', 'max:5000'],
            'gateway' => ['nullable', 'string', 'max:60'], 'sender_id' => ['nullable', 'string', 'max:100'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        preg_match_all('/{{\s*([a-zA-Z0-9_]+)\s*}}/', $data['content'], $matches);
        $data['variables'] = array_values(array_unique($matches[1] ?? []));
        return $data;
    }
}
