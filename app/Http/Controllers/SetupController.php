<?php

namespace App\Http\Controllers;

use App\Services\HouseholdProvisioner;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SetupController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user()->household() !== null) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('setup', [
            'countries' => Countries::options(),
            'currencies' => ['INR', 'USD', 'GBP', 'EUR', 'AED', 'SGD', 'AUD', 'CAD'],
            'defaults' => [
                'name' => $request->user()->name."'s household",
                'country_code' => 'IN',
                'currency_code' => 'INR',
                'timezone' => 'Asia/Kolkata',
                'financial_year_start_month' => 4,
            ],
        ]);
    }

    public function store(Request $request, HouseholdProvisioner $provisioner): RedirectResponse
    {
        if ($request->user()->household() !== null) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2'],
            'currency_code' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'string', 'max:64'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
        ]);

        $provisioner->create($request->user(), $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Household created. Add your first account to get started.',
        ]);

        return to_route('dashboard');
    }
}
