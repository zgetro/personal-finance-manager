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
     * Run a live check against the plugin's dependencies.
     *
     * @return array{status: string, message: string}
     */
    public function healthCheck(): array;
}
