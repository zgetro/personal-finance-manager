<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ConsentDataClass;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Consent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacyController extends Controller
{
    public function edit(Request $request): Response
    {
        $household = $this->household($request);

        $consents = Consent::query()
            ->where('user_id', $request->user()->id)
            ->where(fn ($query) => $query->where('household_id', $household->id)->orWhereNull('household_id'))
            ->get()
            ->keyBy(fn (Consent $consent) => $consent->data_class->value);

        $options = collect(ConsentDataClass::options())->map(fn (array $option) => [
            ...$option,
            'granted' => (bool) ($consents->get($option['value'])?->granted ?? false),
            'granted_at' => $consents->get($option['value'])?->granted_at?->format('d M Y, H:i'),
            'revoked_at' => $consents->get($option['value'])?->revoked_at?->format('d M Y, H:i'),
        ]);

        $history = AuditLog::query()
            ->with('user')
            ->where('household_id', $household->id)
            ->whereIn('action', ['consent.updated', 'consent.revoked'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'user' => $log->user?->name ?? 'System',
                'at' => $log->created_at->format('d M Y, H:i'),
                'values' => $log->new_values,
            ]);

        return Inertia::render('settings/privacy', [
            'consents' => $options,
            'history' => $history,
            'policyVersion' => '1.1',
            'outboundEnabled' => false,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'consents' => ['required', 'array'],
            'consents.*' => ['boolean'],
        ]);

        foreach (ConsentDataClass::cases() as $dataClass) {
            $granted = (bool) ($validated['consents'][$dataClass->value] ?? false);

            $consent = Consent::query()->firstOrNew([
                'user_id' => $request->user()->id,
                'household_id' => $household->id,
                'data_class' => $dataClass->value,
            ]);

            $wasGranted = (bool) $consent->granted;

            if ($granted === $wasGranted && $consent->exists) {
                continue;
            }

            $consent->fill([
                'purpose' => $dataClass->label(),
                'policy_version' => '1.1',
                'granted' => $granted,
                'granted_at' => $granted ? now() : $consent->granted_at,
                'revoked_at' => $granted ? null : now(),
            ])->save();

            AuditLog::record(
                $household,
                $request->user(),
                $granted ? 'consent.updated' : 'consent.revoked',
                $consent,
                ['granted' => $wasGranted],
                ['data_class' => $dataClass->value, 'granted' => $granted, 'policy_version' => '1.1'],
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Privacy preferences saved. Changes take effect immediately.',
        ]);

        return back();
    }
}
