<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\Models\SmsOtp;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class OtpLogsController extends Controller
{
    public function index(Request $request)
    {
        page_title()->setTitle('OTP Verification Logs');
        $query = SmsOtp::query()->latest();
        if ($request->filled('status')) { $query->where('status', $request->input('status')); }
        if ($request->filled('purpose')) { $query->where('purpose', $request->input('purpose')); }
        $otps = $query->paginate(25)->through(function (SmsOtp $otp) {
            try { $otp->masked_phone = substr(Crypt::decryptString($otp->phone_encrypted), 0, 5) . '****' . substr(Crypt::decryptString($otp->phone_encrypted), -3); }
            catch (Throwable) { $otp->masked_phone = 'Encrypted'; }
            return $otp;
        });
        return view('plugins/bd-sms-gateway::otps.index', compact('otps'));
    }
}
