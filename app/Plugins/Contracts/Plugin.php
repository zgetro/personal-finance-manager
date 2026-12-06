<?php

namespace App\Plugins\Contracts;

interface Plugin
{
    public function key(): string;

    public function name(): string;

    public function description(): string;

    public function version(): string;

    public function provider(): ?string;

    public function isThirdParty(): bool;

    /**
     * Third-party services the plugin depends on.
     *
     * @return array<int, array{
     *     key: string,
     *     name: string,
     *     provider: string,
     *     endpoint: string|null,
     *     is_third_party: bool,
     *     is_free: bool,
     *     requires_api_key: bool,
     *     registration_url: string|null,
     *     docs_url: string|null,
     *     api_key_header: string|null,
     *     api_key_prefix: string|null
     * }>
     */
    public function dependencies(): array;

    /**
     * How this module is sold by the central business portal.
     *
     * A module that requires a license stays inert until the household
     * activates a signed key that contains it. The app enforces the declared
     * term, so a portal cannot accidentally sell a lifetime module as a
     * fixed-term one (or the reverse).
     *
     * @return array{required: bool, term: 'perpetual'|'fixed', term_days?: int|null}
     */
    public function licensePolicy(): array;

    /**
     * Run a live check against the plugin's dependencies.
     *
     * @return array{status: string, message: string}
     */
    public function healthCheck(): array;
}
