<?php

namespace App\Http\Controllers;

use App\Models\StaffPayment;

class StaffPaymentController extends Controller
{
    public function print(StaffPayment $payment)
    {
        $payment->load(['staffMember', 'user', 'items', 'advancesDeducted', 'settledIn']);

        return view('print.staff-payment', ['payment' => $payment]);
    }
}
