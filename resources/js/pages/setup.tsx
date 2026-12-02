import { Head, useForm } from '@inertiajs/react';
import { Globe2, Landmark, ShieldCheck } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/finance/form-controls';
import { store } from '@/routes/setup';

type Country = {
    value: string;
    label: string;
    currency: string;
    timezone: string;
    fy_start: number;
};

type Props = {
    countries: Country[];
    currencies: string[];
    defaults: {
        name: string;
        country_code: string;
        currency_code: string;
        timezone: string;
        financial_year_start_month: number;
    };
};

export default function Setup({ countries, currencies, defaults }: Props) {
    const form = useForm({
        name: defaults.name,
        country_code: defaults.country_code,
        currency_code: defaults.currency_code,
        timezone: defaults.timezone,
        financial_year_start_month: defaults.financial_year_start_month,
    });

    const handleCountryChange = (code: string) => {
        const country = countries.find((item) => item.value === code);

        form.setData({
            ...form.data,
            country_code: code,
            currency_code: country?.currency ?? form.data.currency_code,
            timezone: country?.timezone ?? form.data.timezone,
            financial_year_start_month:
                country?.fy_start ?? form.data.financial_year_start_month,
        });
    };

    return (
        <>
            <Head title="Set up your household" />

            <div className="flex min-h-svh flex-col items-center justify-center bg-muted/40 p-6">
                <div className="w-full max-w-2xl">
                    <div className="mb-6 flex flex-col items-center gap-3 text-center">
                        <div className="flex size-12 items-center justify-center rounded-xl border bg-background shadow-sm">
                            <AppLogoIcon className="size-7 fill-current" />
                        </div>
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                Set up your household
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                One last step before your private finance
                                workspace is ready. Everything stays on this
                                installation.
                            </p>
                        </div>
                    </div>

                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(store().url);
                        }}
                        className="rounded-2xl border bg-card p-6 shadow-sm md:p-8"
                    >
                        <div className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Household name</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    placeholder="e.g. Sharma Family"
                                    autoFocus
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="country_code">
                                        Country
                                    </Label>
                                    <Select
                                        id="country_code"
                                        value={form.data.country_code}
                                        onChange={(event) =>
                                            handleCountryChange(
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {countries.map((country) => (
                                            <option
                                                key={country.value}
                                                value={country.value}
                                            >
                                                {country.label}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={form.errors.country_code}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="currency_code">
                                        Base currency
                                    </Label>
                                    <Select
                                        id="currency_code"
                                        value={form.data.currency_code}
                                        onChange={(event) =>
                                            form.setData(
                                                'currency_code',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {currencies.map((currency) => (
                                            <option
                                                key={currency}
                                                value={currency}
                                            >
                                                {currency}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={form.errors.currency_code}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="timezone">Time zone</Label>
                                    <Input
                                        id="timezone"
                                        value={form.data.timezone}
                                        onChange={(event) =>
                                            form.setData(
                                                'timezone',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.timezone}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="fy">
                                        Financial year starts
                                    </Label>
                                    <Select
                                        id="fy"
                                        value={
                                            form.data
                                                .financial_year_start_month
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'financial_year_start_month',
                                                Number(event.target.value),
                                            )
                                        }
                                    >
                                        {Array.from(
                                            { length: 12 },
                                            (_, index) => index + 1,
                                        ).map((month) => (
                                            <option key={month} value={month}>
                                                {new Date(
                                                    2024,
                                                    month - 1,
                                                    1,
                                                ).toLocaleString('en', {
                                                    month: 'long',
                                                })}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={
                                            form.errors
                                                .financial_year_start_month
                                        }
                                    />
                                </div>
                            </div>

                            <div className="grid gap-3 rounded-xl bg-muted/60 p-4 text-sm md:grid-cols-3">
                                <div className="flex items-start gap-2">
                                    <Landmark className="mt-0.5 size-4 text-muted-foreground" />
                                    <span>
                                        Money is stored as integer minor units,
                                        never floating point.
                                    </span>
                                </div>
                                <div className="flex items-start gap-2">
                                    <Globe2 className="mt-0.5 size-4 text-muted-foreground" />
                                    <span>
                                        Country defaults are a starting point,
                                        not hardcoded tax rules.
                                    </span>
                                </div>
                                <div className="flex items-start gap-2">
                                    <ShieldCheck className="mt-0.5 size-4 text-muted-foreground" />
                                    <span>
                                        Telemetry is off. Nothing leaves this
                                        installation.
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="mt-8 flex items-center justify-between gap-3">
                            <p className="text-xs text-muted-foreground">
                                You can change these later in household
                                settings.
                            </p>
                            <Button type="submit" disabled={form.processing}>
                                Create household
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}
