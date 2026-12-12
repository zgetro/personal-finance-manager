import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Landmark } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Select, Textarea } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { today } from '@/lib/format';
import { create, index, store } from '@/routes/assets';

type Option = { value: string; label: string };
type Category = {
    value: string;
    label: string;
    subtypes: Option[];
    valuation_methods: string[];
};
type Member = { value: number; label: string; role: string };
type ValuationMethod = Option;

export default function AssetsCreate({
    categories,
    scopes,
    statuses,
    valuationMethods,
    members,
    currencies,
    baseCurrency,
    isAdmin,
}: {
    categories: Category[];
    scopes: Option[];
    statuses: Option[];
    valuationMethods: ValuationMethod[];
    members: Member[];
    currencies: string[];
    baseCurrency: string;
    isAdmin: boolean;
}) {
    const [categoryKey, setCategoryKey] = useState(categories[0]?.value ?? 'real_estate');

    const form = useForm({
        name: '',
        category: categoryKey,
        subtype: '',
        scope: 'family',
        status: 'active',
        description: '',
        acquisition_date: '',
        purchase_year: '',
        seller: '',
        purchase_price: '',
        acquisition_costs: '',
        currency_code: baseCurrency,
        location: '',
        notes: '',
        initial_value: '',
        valuation_date: today(),
        valuation_method: 'manual_market_estimate',
        valuation_source: '',
        owner_user_id: '',
        ownership_percentage: '100',
    });

    const selectedCategory =
        categories.find((category) => category.value === categoryKey) ??
        categories[0];

    const suggestedMethods = selectedCategory?.valuation_methods ?? [];
    const methods = suggestedMethods.length
        ? valuationMethods.filter((method) =>
              suggestedMethods.includes(method.value),
          )
        : valuationMethods;

    const changeCategory = (value: string) => {
        setCategoryKey(value);
        form.setData((data) => ({
            ...data,
            category: value,
            subtype: '',
            valuation_method:
                categories.find((category) => category.value === value)
                    ?.valuation_methods[0] ?? 'manual_market_estimate',
        }));
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(store().url);
    };

    return (
        <>
            <Head title="Add asset" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
                            <Link href={index()}>
                                <ArrowLeft className="size-4" />
                                Back to assets
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Add an asset
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Record what is owned separately from where the money
                            moved. You can complete missing details later.
                        </p>
                    </div>
                    <Badge variant="outline" className="hidden sm:inline-flex">
                        {isAdmin
                            ? 'New valuations are approved automatically'
                            : 'New valuations need admin review'}
                    </Badge>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                                1
                            </span>
                            <h2 className="font-semibold">
                                Category and portfolio
                            </h2>
                        </div>

                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="asset-category">Category</Label>
                                <Select
                                    id="asset-category"
                                    value={form.data.category}
                                    onChange={(event) =>
                                        changeCategory(event.target.value)
                                    }
                                >
                                    {categories.map((category) => (
                                        <option
                                            key={category.value}
                                            value={category.value}
                                        >
                                            {category.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError message={form.errors.category} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-subtype">Subtype</Label>
                                <Select
                                    id="asset-subtype"
                                    value={form.data.subtype}
                                    onChange={(event) =>
                                        form.setData(
                                            'subtype',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Not specified</option>
                                    {(selectedCategory?.subtypes ?? []).map(
                                        (subtype) => (
                                            <option
                                                key={subtype.value}
                                                value={subtype.value}
                                            >
                                                {subtype.label}
                                            </option>
                                        ),
                                    )}
                                </Select>
                                <InputError message={form.errors.subtype} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-scope">Portfolio</Label>
                                <Select
                                    id="asset-scope"
                                    value={form.data.scope}
                                    onChange={(event) =>
                                        form.setData('scope', event.target.value)
                                    }
                                >
                                    {scopes.map((scope) => (
                                        <option
                                            key={scope.value}
                                            value={scope.value}
                                        >
                                            {scope.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError message={form.errors.scope} />
                            </div>

                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="asset-name">Asset name</Label>
                                <Input
                                    id="asset-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    placeholder="e.g. 3BHK apartment, Indiranagar"
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-status">Status</Label>
                                <Select
                                    id="asset-status"
                                    value={form.data.status}
                                    onChange={(event) =>
                                        form.setData(
                                            'status',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {statuses.map((status) => (
                                        <option
                                            key={status.value}
                                            value={status.value}
                                        >
                                            {status.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError message={form.errors.status} />
                            </div>

                            <div className="grid gap-2 md:col-span-3">
                                <Label htmlFor="asset-description">
                                    Description (optional)
                                </Label>
                                <Textarea
                                    id="asset-description"
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Short description, distinguishing details or identifiers."
                                />
                                <InputError
                                    message={form.errors.description}
                                />
                            </div>
                        </div>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                                2
                            </span>
                            <h2 className="font-semibold">
                                Acquisition details
                            </h2>
                        </div>

                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="asset-date">
                                    Acquisition date (optional)
                                </Label>
                                <Input
                                    id="asset-date"
                                    type="date"
                                    value={form.data.acquisition_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'acquisition_date',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.acquisition_date}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="asset-year">
                                    Purchase year (optional)
                                </Label>
                                <Input
                                    id="asset-year"
                                    inputMode="numeric"
                                    value={form.data.purchase_year}
                                    onChange={(event) =>
                                        form.setData(
                                            'purchase_year',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="2024"
                                />
                                <InputError
                                    message={form.errors.purchase_year}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="asset-currency">Currency</Label>
                                <Select
                                    id="asset-currency"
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

                            <div className="grid gap-2">
                                <Label htmlFor="asset-price">
                                    Purchase price
                                </Label>
                                <Input
                                    id="asset-price"
                                    inputMode="decimal"
                                    value={form.data.purchase_price}
                                    onChange={(event) =>
                                        form.setData(
                                            'purchase_price',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="0.00"
                                />
                                <InputError
                                    message={form.errors.purchase_price}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="asset-costs">
                                    Acquisition costs
                                </Label>
                                <Input
                                    id="asset-costs"
                                    inputMode="decimal"
                                    value={form.data.acquisition_costs}
                                    onChange={(event) =>
                                        form.setData(
                                            'acquisition_costs',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Stamp duty, registration, delivery"
                                />
                                <InputError
                                    message={form.errors.acquisition_costs}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="asset-seller">
                                    Seller / provider
                                </Label>
                                <Input
                                    id="asset-seller"
                                    value={form.data.seller}
                                    onChange={(event) =>
                                        form.setData(
                                            'seller',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.seller} />
                            </div>

                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="asset-location">
                                    Current location
                                </Label>
                                <Input
                                    id="asset-location"
                                    value={form.data.location}
                                    onChange={(event) =>
                                        form.setData(
                                            'location',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="City, building or storage location"
                                />
                                <InputError message={form.errors.location} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="asset-owner">Owner</Label>
                                <Select
                                    id="asset-owner"
                                    value={form.data.owner_user_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'owner_user_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Myself</option>
                                    {members.map((member) => (
                                        <option
                                            key={member.value}
                                            value={member.value}
                                        >
                                            {member.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={form.errors.owner_user_id}
                                />
                            </div>
                        </div>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                                3
                            </span>
                            <h2 className="font-semibold">
                                Ownership and initial valuation
                            </h2>
                        </div>

                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="asset-ownership">
                                    Ownership share (%)
                                </Label>
                                <Input
                                    id="asset-ownership"
                                    inputMode="decimal"
                                    value={form.data.ownership_percentage}
                                    onChange={(event) =>
                                        form.setData(
                                            'ownership_percentage',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.ownership_percentage}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Add joint owners and legal entities from the
                                    asset page.
                                </p>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-value">
                                    Current value (optional)
                                </Label>
                                <Input
                                    id="asset-value"
                                    inputMode="decimal"
                                    value={form.data.initial_value}
                                    onChange={(event) =>
                                        form.setData(
                                            'initial_value',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Leave empty if unknown"
                                />
                                <InputError
                                    message={form.errors.initial_value}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Purchase price is not copied automatically.
                                </p>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-valuation-date">
                                    Valuation date
                                </Label>
                                <Input
                                    id="asset-valuation-date"
                                    type="date"
                                    value={form.data.valuation_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'valuation_date',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.valuation_date}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="asset-method">
                                    Valuation method
                                </Label>
                                <Select
                                    id="asset-method"
                                    value={form.data.valuation_method}
                                    onChange={(event) =>
                                        form.setData(
                                            'valuation_method',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {methods.map((method) => (
                                        <option
                                            key={method.value}
                                            value={method.value}
                                        >
                                            {method.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={form.errors.valuation_method}
                                />
                            </div>

                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="asset-source">
                                    Valuation source
                                </Label>
                                <Input
                                    id="asset-source"
                                    value={form.data.valuation_source}
                                    onChange={(event) =>
                                        form.setData(
                                            'valuation_source',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Appraiser, listing, provider or document"
                                />
                                <InputError
                                    message={form.errors.valuation_source}
                                />
                            </div>
                        </div>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                                4
                            </span>
                            <h2 className="font-semibold">Notes</h2>
                        </div>
                        <Textarea
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            placeholder="Internal notes, maintenance context, documents to attach later."
                        />
                        <InputError message={form.errors.notes} />
                    </section>

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={index()}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            <Landmark className="size-4" />
                            Save asset
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

AssetsCreate.layout = {
    breadcrumbs: [
        { title: 'Assets', href: index() },
        { title: 'Add asset', href: create() },
    ],
};
