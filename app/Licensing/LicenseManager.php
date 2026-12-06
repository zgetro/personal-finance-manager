<?php

namespace App\Licensing;

use App\Enums\LicenseTerm;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdLicense;
use App\Models\Installation;
use App\Models\LicenseEntitlement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LicenseManager
{
    public function __construct(private readonly ModulePolicyRepository $policies) {}

    public function isConfigured(): bool
    {
        return (bool) config('licensing.enabled')
            && filled(config('licensing.public_key'))
            && filled(config('licensing.key_id'));
    }

    public function installId(): string
    {
        return Installation::current()->uuid;
    }

    /**
     * @return array{required: bool, term: LicenseTerm, term_days: int|null}|null
     */
    public function policyFor(string $moduleKey): ?array
    {
        return $this->policies->for($moduleKey);
    }

    public function activate(string $token, Household $household, ?User $actor): HouseholdLicense
    {
        if (! $this->isConfigured()) {
            throw LicenseException::notConfigured();
        }

        $now = now();
        $this->guardClock($now);

        $parsed = LicenseToken::fromString($token);

        if ($parsed->claims()->keyId !== (string) config('licensing.key_id')) {
            throw LicenseException::keyMismatch();
        }

        $parsed->verify((string) config('licensing.public_key'));

        $claims = $parsed->claims();
        $skew = (int) config('licensing.clock_skew_seconds', 300);

        if ($claims->householdId !== $household->id) {
            throw LicenseException::wrongHousehold();
        }

        if ($claims->installId !== $this->installId()) {
            throw LicenseException::wrongInstall();
        }

        if ($claims->issuedAt->greaterThan($now->addSeconds($skew))) {
            throw LicenseException::notYetValid();
        }

        if ($claims->notBefore->greaterThan($now->addSeconds($skew))) {
            throw LicenseException::notYetValid();
        }

        if ($claims->modules === []) {
            throw LicenseException::noModules();
        }

        $existing = HouseholdLicense::query()
            ->where('household_id', $household->id)
            ->first();

        if ($existing !== null && $claims->issuedAt->lessThan($existing->issued_at)) {
            throw LicenseException::replay();
        }

        if (HouseholdLicense::query()
            ->where('license_id', $claims->licenseId)
            ->where('household_id', '!=', $household->id)
            ->exists()) {
            throw LicenseException::alreadyUsed();
        }

        $this->validateModuleClaims($claims, $now);

        return DB::transaction(function () use ($claims, $household, $actor, $token, $now) {
            $license = HouseholdLicense::updateOrCreate(
                ['household_id' => $household->id],
                [
                    'license_id' => $claims->licenseId,
                    'key_id' => $claims->keyId,
                    'token' => $token,
                    'payload' => $claims->toArray(),
                    'status' => 'active',
                    'issued_at' => $claims->issuedAt,
                    'not_before' => $claims->notBefore,
                    'expires_at' => $claims->expiresAt(),
                    'activated_by' => $actor?->id,
                    'activated_at' => $now,
                    'last_verified_at' => $now,
                ],
            );

            $license->entitlements()->delete();

            foreach ($claims->modules as $module) {
                $license->entitlements()->create([
                    'module_key' => $module->key,
                    'term' => $module->term,
                    'expires_at' => $module->expiresAt,
                    'status' => $module->isActiveAt($now) ? 'active' : 'expired',
                    'last_verified_at' => $now,
                ]);
            }

            AuditLog::record($household, $actor, 'license.activated', $license, [], [
                'license_id' => $license->license_id,
                'key_id' => $license->key_id,
                'modules' => array_map(fn (LicenseModuleClaim $module) => $module->key, $claims->modules),
            ]);

            return $license->refresh()->load('entitlements');
        });
    }

    public function verify(Household $household): ?HouseholdLicense
    {
        $license = HouseholdLicense::query()
            ->with('entitlements')
            ->where('household_id', $household->id)
            ->first();

        if ($license === null) {
            return null;
        }

        $now = now();

        try {
            $this->guardClock($now);

            $parsed = LicenseToken::fromString($license->token);

            if ($parsed->claims()->keyId !== (string) config('licensing.key_id')) {
                throw LicenseException::keyMismatch();
            }

            $parsed->verify((string) config('licensing.public_key'));

            $claims = $parsed->claims();

            if ($claims->householdId !== $household->id) {
                throw LicenseException::wrongHousehold();
            }

            if ($claims->installId !== $this->installId()) {
                throw LicenseException::wrongInstall();
            }

            if ($claims->notBefore->greaterThan($now->addSeconds((int) config('licensing.clock_skew_seconds', 300)))) {
                throw LicenseException::notYetValid();
            }
        } catch (LicenseException $exception) {
            $this->markInvalid($license, $exception, $now);

            return $license->refresh()->load('entitlements');
        }

        $activeCount = 0;

        foreach ($license->entitlements as $entitlement) {
            $isActive = $entitlement->isActiveAt($now);

            $entitlement->forceFill([
                'status' => $isActive ? 'active' : 'expired',
                'last_verified_at' => $now,
            ])->save();

            if ($isActive) {
                $activeCount++;
            }
        }

        $license->forceFill([
            'status' => $activeCount > 0 ? 'active' : 'expired',
            'last_verified_at' => $now,
        ])->save();

        return $license->refresh()->load('entitlements');
    }

    public function assertModuleActive(?Household $household, string $moduleKey): void
    {
        $policy = $this->policies->for($moduleKey);

        if ($policy === null || ! $policy['required']) {
            return;
        }

        if ($household === null) {
            throw LicenseException::notEntitled($moduleKey);
        }

        $license = $this->verify($household);

        if ($license === null || ! $license->isActive()) {
            throw LicenseException::notEntitled($moduleKey);
        }

        $entitlement = $license->entitlements->firstWhere('module_key', $moduleKey);

        if ($entitlement === null
            || $entitlement->status !== 'active'
            || ! $entitlement->isActiveAt(now())) {
            throw LicenseException::notEntitled($moduleKey);
        }

        if ($entitlement->term !== $policy['term']) {
            throw LicenseException::policyMismatch($moduleKey, $policy['term'], $entitlement->term);
        }
    }

    /**
     * @return array{
     *     license_id: string,
     *     key_id: string,
     *     status: string,
     *     issued_at: string,
     *     not_before: string|null,
     *     expires_at: string|null,
     *     activated_at: string|null,
     *     last_verified_at: string|null,
     *     modules: list<array{key: string, term: string, term_label: string, expires_at: string|null, status: string}>
     * }|null
     */
    public function summary(Household $household): ?array
    {
        $license = $this->verify($household);

        if ($license === null) {
            return null;
        }

        return [
            'license_id' => $license->license_id,
            'key_id' => $license->key_id,
            'status' => $license->status,
            'issued_at' => $license->issued_at->format('d M Y, H:i'),
            'not_before' => $license->not_before?->format('d M Y, H:i'),
            'expires_at' => $license->expires_at?->format('d M Y'),
            'activated_at' => $license->activated_at?->format('d M Y, H:i'),
            'last_verified_at' => $license->last_verified_at?->format('d M Y, H:i'),
            'modules' => array_values(
                $license->entitlements
                    ->map(fn (LicenseEntitlement $entitlement) => [
                        'key' => $entitlement->module_key,
                        'term' => $entitlement->term->value,
                        'term_label' => $entitlement->term->label(),
                        'expires_at' => $entitlement->expires_at?->format('d M Y'),
                        'status' => $entitlement->status,
                    ])
                    ->all(),
            ),
        ];
    }

    public function deactivate(Household $household, ?User $actor): void
    {
        $license = HouseholdLicense::query()
            ->where('household_id', $household->id)
            ->first();

        if ($license === null) {
            return;
        }

        DB::transaction(function () use ($license, $household, $actor) {
            $licenseId = $license->license_id;

            $license->entitlements()->delete();
            $license->delete();

            AuditLog::record($household, $actor, 'license.deactivated', null, [
                'license_id' => $licenseId,
            ], []);
        });
    }

    private function validateModuleClaims(LicenseClaims $claims, CarbonInterface $now): void
    {
        $policies = $this->policies->all();
        $skew = (int) config('licensing.clock_skew_seconds', 300);

        foreach ($claims->modules as $module) {
            $policy = $policies[$module->key] ?? null;

            if ($policy !== null) {
                if ($policy['term'] !== $module->term) {
                    throw LicenseException::policyMismatch($module->key, $policy['term'], $module->term);
                }

                if ($policy['term_days'] !== null && $module->term === LicenseTerm::Fixed && $module->expiresAt !== null) {
                    $limit = $claims->issuedAt->addDays($policy['term_days'])->addSeconds($skew);

                    if ($module->expiresAt->greaterThan($limit)) {
                        throw LicenseException::termTooLong($module->key);
                    }
                }
            }

            if (! $module->isActiveAt($now)) {
                throw LicenseException::expiredModule($module->key);
            }
        }
    }

    private function guardClock(CarbonInterface $now): void
    {
        $installation = Installation::current();
        $tolerance = (int) config('licensing.clock_rollback_tolerance_seconds', 86400);

        if ($installation->last_seen_at !== null
            && $now->lessThan($installation->last_seen_at->subSeconds($tolerance))) {
            throw LicenseException::clockRollback();
        }

        $installation->observeClock($now);
    }

    private function markInvalid(HouseholdLicense $license, LicenseException $exception, CarbonInterface $now): void
    {
        if ($license->status !== 'invalid') {
            AuditLog::record($license->household, null, 'license.tampered', $license, [
                'status' => $license->status,
            ], [
                'status' => 'invalid',
                'reason' => $exception->getMessage(),
            ]);
        }

        $license->forceFill([
            'status' => 'invalid',
            'last_verified_at' => $now,
        ])->save();
    }
}
