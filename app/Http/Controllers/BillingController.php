<?php

namespace App\Http\Controllers;

use App\Services\Billing\EntitlementService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController
{
    public function index(Request $request, EntitlementService $entitlements): View
    {
        return view('billing.index', ['entitlements' => $entitlements->activeFor($request->user())]);
    }
}
