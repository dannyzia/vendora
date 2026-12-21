<?php

namespace Botble\InvoicePayment\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\InvoicePayment\Models\CompanyInfo;
use Illuminate\Http\Request;

class CompanyInfoController extends BaseController
{
    public function index()
    {
        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.company_settings'));

        $companyInfo = CompanyInfo::getLatest() ?? new CompanyInfo();

        return view('plugins/invoice-payment::company-settings', compact('companyInfo'));
    }

    public function update(Request $request, BaseHttpResponse $response)
    {
        $data = $request->validate([
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string',
            'company_phone' => 'nullable|string|max:50',
            'company_email' => 'nullable|email|max:100',
            'company_website' => 'nullable|url|max:255',
            'tax_office' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'bank_account' => 'nullable|string|max:50',
            'iban' => 'nullable|string|max:50',
            'company_logo' => 'nullable|string',
        ]);

        // Logo upload işlemi
        if ($request->hasFile('company_logo_file')) {
            if (class_exists('\Botble\Media\Facades\RvMedia')) {
                $result = \Botble\Media\Facades\RvMedia::handleUpload($request->file('company_logo_file'), 0, 'company');
                if ($result['error'] == false) {
                    $data['company_logo'] = $result['data']->url;
                }
            } else {
                // Fallback: Basit dosya yükleme
                $file = $request->file('company_logo_file');
                $fileName = 'company_logo_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads'), $fileName);
                $data['company_logo'] = 'uploads/' . $fileName;
            }
        } elseif ($request->has('company_logo')) {
            // Mevcut logo korunuyor
            $data['company_logo'] = $request->input('company_logo');
        }

        // En son kaydı al veya yeni oluştur
        $companyInfo = CompanyInfo::getLatest();

        if ($companyInfo) {
            $companyInfo->update($data);
        } else {
            $companyInfo = CompanyInfo::create($data);
        }

        return $response
            ->setMessage(trans('core/base::notices.update_success_message'))
            ->setNextUrl(route('invoice-payment.company-settings'));
    }
}

