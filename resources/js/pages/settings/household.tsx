import { Head, router, useForm } from '@inertiajs/react';
import { Copy, Mail, ShieldCheck, Trash2, UserPlus, Users } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Select } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/settings/household';
import {
    destroy as destroyInvitation,
    store as storeInvitation,
} from '@/routes/settings/household/invitations';
import {
    destroy as destroyMember,
    update as updateMember,
} from '@/routes/settings/household/members';

type Member = {
    id: number;
    user_id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    currency_code: string;
    can_view_all_finances: boolean;
    joined_at: string | null;
};

type Invitation = {
    id: number;
    email: string;
    role: string;
    currency_code: string;
    token: string;
    expires_at: string | null;
    is_pending: boolean;
};

type Country = {
    value: string;
    label: string;
    currency: string;
    timezone: string;
    fy_start: number;
};

type Props = {
    household: {
        id: number;
        name: string;
        country_code: string;
        currency_code: string;
        timezone: string;
        financial_year_start_month: number;
    };
    members: Member[];
    invitations: Invitation[];
    canManage: boolean;
    countries: Country[];
    currencies: string[];
    currencyOptions: { value: string; label: string }[];
    roles: { value: string; label: string }[];
    timezones: string[];
};

const months = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

export default function HouseholdSettings({
    household,
    members,
    invitations,
    canManage,
    countries,
    currencies,
    currencyOptions,
    roles,
    timezones,
}: Props) {
    const [copied, setCopied] = useState<string | null>(null);

    const householdForm = useForm({
        name: household.name,
        country_code: household.country_code,
        currency_code: household.currency_code,
        timezone: household.timezone,
        financial_year_start_month:
            household.financial_year_start_month.toString(),
    });

    const invitationForm = useForm({
        email: '',
        role: 'member',
        currency_code: household.currency_code,
    });

    const submitHousehold = (event: React.FormEvent) => {
        event.preventDefault();
        householdForm.patch(update().url, { preserveScroll: true });
    };

    const submitInvitation = (event: React.FormEvent) => {
        event.preventDefault();
        invitationForm.post(storeInvitation().url, {
            preserveScroll: true,
            onSuccess: () => invitationForm.reset(),
        });
    };

    const applyCountry = (value: string) => {
        const country = countries.find((entry) => entry.value === value);

        householdForm.setData({
            ...householdForm.data,
            country_code: value,
            currency_code:
                country?.currency ?? householdForm.data.currency_code,
            timezone: country?.timezone ?? householdForm.data.timezone,
            financial_year_start_month: (
                country?.fy_start ??
                Number(householdForm.data.financial_year_start_month)
            ).toString(),
        });
    };

    const copyInvite = async (invitation: Invitation) => {
        const link = `${window.location.origin}/invitations/${invitation.token}`;

        try {
            await navigator.clipboard.writeText(link);
            setCopied(invitation.id.toString());
            window.setTimeout(() => setCopied(null), 2000);
        } catch {
            window.prompt('Copy this invite link', link);
        }
    };

    return (
        <>
            <Head title="Household settings" />

            <h1 className="sr-only">Household settings</h1>

            <div className="space-y-10">
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Household"
                        description="Currency, timezone and financial year used across reports."
                    />

                    <form onSubmit={submitHousehold} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="household-name">Name</Label>
                            <Input
                                id="household-name"
                                value={householdForm.data.name}
                                disabled={!canManage}
                                onChange={(event) =>
                                    householdForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={householdForm.errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="household-country">
                                    Country
                                </Label>
                                <Select
                                    id="household-country"
                                    value={householdForm.data.country_code}
                                    disabled={!canManage}
                                    onChange={(event) =>
                                        applyCountry(event.target.value)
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
                                    message={householdForm.errors.country_code}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="household-currency">
                                    Base currency
                                </Label>
                                <Select
                                    id="household-currency"
                                    value={householdForm.data.currency_code}
                                    disabled={!canManage}
                                    onChange={(event) =>
                                        householdForm.setData(
                                            'currency_code',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {currencies.map((currency) => (
                                        <option key={currency} value={currency}>
                                            {currency}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={householdForm.errors.currency_code}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="household-timezone">
                                    Timezone
                                </Label>
                                <Select
                                    id="household-timezone"
                                    value={householdForm.data.timezone}
                                    disabled={!canManage}
                                    onChange={(event) =>
                                        householdForm.setData(
                                            'timezone',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {timezones.map((timezone) => (
                                        <option key={timezone} value={timezone}>
                                            {timezone}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={householdForm.errors.timezone}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="household-fy">
                                    Financial year starts
                                </Label>
                                <Select
                                    id="household-fy"
                                    value={
                                        householdForm.data
                                            .financial_year_start_month
                                    }
                                    disabled={!canManage}
                                    onChange={(event) =>
                                        householdForm.setData(
                                            'financial_year_start_month',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {months.map((month, index) => (
                                        <option key={month} value={index + 1}>
                                            {month}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={
                                        householdForm.errors
                                            .financial_year_start_month
                                    }
                                />
                            </div>
                        </div>

                        {canManage ? (
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={householdForm.processing}
                                >
                                    Save household
                                </Button>
                            </div>
                        ) : (
                            <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                                Only household admins can change these settings.
                            </p>
                        )}
                    </form>
                </div>

                <div className="space-y-4">
                    <Heading
                        variant="small"
                        title="Members"
                        description="Adults keep private finances by default. Grant visibility explicitly."
                    />

                    <div className="space-y-2">
                        {members.map((member) => (
                            <div
                                key={member.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
                            >
                                <div className="min-w-0">
                                    <p className="flex items-center gap-2 text-sm font-medium">
                                        {member.name}
                                        {member.role === 'owner' && (
                                            <Badge variant="outline">
                                                Owner
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {member.email}
                                        {member.joined_at
                                            ? ` · joined ${member.joined_at}`
                                            : ''}
                                    </p>
                                </div>

                                {canManage &&
                                member.role !== 'owner' &&
                                member.user_id !== undefined ? (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Select
                                            className="h-8 w-auto text-xs"
                                            value={member.currency_code}
                                            aria-label={`Earning currency for ${member.name}`}
                                            onChange={(event) =>
                                                router.patch(
                                                    updateMember({
                                                        member: member.id,
                                                    }).url,
                                                    {
                                                        role: member.role,
                                                        currency_code:
                                                            event.target.value,
                                                        can_view_all_finances:
                                                            member.can_view_all_finances,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                        >
                                            {currencyOptions.map((currency) => (
                                                <option
                                                    key={currency.value}
                                                    value={currency.value}
                                                >
                                                    {currency.label}
                                                </option>
                                            ))}
                                        </Select>
                                        <Select
                                            className="h-8 w-auto text-xs"
                                            value={member.role}
                                            onChange={(event) =>
                                                router.patch(
                                                    updateMember({
                                                        member: member.id,
                                                    }).url,
                                                    {
                                                        role: event.target
                                                            .value,
                                                        currency_code:
                                                            member.currency_code,
                                                        can_view_all_finances:
                                                            member.can_view_all_finances,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                        >
                                            {roles
                                                .filter(
                                                    (role) =>
                                                        role.value !== 'owner',
                                                )
                                                .map((role) => (
                                                    <option
                                                        key={role.value}
                                                        value={role.value}
                                                    >
                                                        {role.label}
                                                    </option>
                                                ))}
                                        </Select>
                                        <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    member.can_view_all_finances
                                                }
                                                onChange={(event) =>
                                                    router.patch(
                                                        updateMember({
                                                            member: member.id,
                                                        }).url,
                                                        {
                                                            role: member.role,
                                                            currency_code:
                                                                member.currency_code,
                                                            can_view_all_finances:
                                                                event.target
                                                                    .checked,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            />
                                            Can view all finances
                                        </label>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="text-rose-600 hover:text-rose-700"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        `Remove ${member.name} from the household?`,
                                                    )
                                                ) {
                                                    router.delete(
                                                        destroyMember({
                                                            member: member.id,
                                                        }).url,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                            aria-label={`Remove ${member.name}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                ) : (
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <ShieldCheck className="size-3.5" />
                                        {member.role_label} ·{' '}
                                        {member.currency_code}
                                        {member.can_view_all_finances
                                            ? ' · sees all finances'
                                            : ' · private finances'}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>

                <div className="space-y-4">
                    <Heading
                        variant="small"
                        title="Invitations"
                        description="Invite another adult and choose the currency they earn and keep accounts in. Invites expire after 7 days."
                    />

                    {canManage && (
                        <form
                            onSubmit={submitInvitation}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <div className="grid min-w-52 flex-1 gap-2">
                                <Label htmlFor="invite-email">Email</Label>
                                <Input
                                    id="invite-email"
                                    type="email"
                                    value={invitationForm.data.email}
                                    onChange={(event) =>
                                        invitationForm.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="partner@example.com"
                                />
                                <InputError
                                    message={invitationForm.errors.email}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="invite-role">Role</Label>
                                <Select
                                    id="invite-role"
                                    className="w-36"
                                    value={invitationForm.data.role}
                                    onChange={(event) =>
                                        invitationForm.setData(
                                            'role',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {roles
                                        .filter(
                                            (role) => role.value !== 'owner',
                                        )
                                        .map((role) => (
                                            <option
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </option>
                                        ))}
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="invite-currency">
                                    Earning currency
                                </Label>
                                <Select
                                    id="invite-currency"
                                    className="w-40"
                                    value={invitationForm.data.currency_code}
                                    onChange={(event) =>
                                        invitationForm.setData(
                                            'currency_code',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {currencyOptions.map((currency) => (
                                        <option
                                            key={currency.value}
                                            value={currency.value}
                                        >
                                            {currency.label}
                                        </option>
                                    ))}
                                </Select>
                                <InputError
                                    message={
                                        invitationForm.errors.currency_code
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={invitationForm.processing}
                            >
                                <UserPlus className="size-4" />
                                Invite
                            </Button>
                        </form>
                    )}

                    {invitations.length === 0 ? (
                        <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                            No pending invitations.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {invitations.map((invitation) => (
                                <div
                                    key={invitation.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                                >
                                    <div className="flex min-w-0 items-center gap-2">
                                        <Mail className="size-4 text-muted-foreground" />
                                        <div className="min-w-0">
                                            <p className="truncate text-sm">
                                                {invitation.email}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {invitation.role} ·{' '}
                                                {invitation.currency_code} ·
                                                expires{' '}
                                                {invitation.expires_at ??
                                                    'soon'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                copyInvite(invitation)
                                            }
                                        >
                                            <Copy className="size-3.5" />
                                            {copied === invitation.id.toString()
                                                ? 'Copied'
                                                : 'Copy link'}
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="text-rose-600 hover:text-rose-700"
                                            onClick={() =>
                                                router.delete(
                                                    destroyInvitation({
                                                        invitation:
                                                            invitation.id,
                                                    }).url,
                                                    {
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                            aria-label={`Revoke invitation for ${invitation.email}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <p className="flex items-start gap-2 rounded-lg border border-dashed p-3 text-xs text-muted-foreground">
                    <Users className="mt-0.5 size-4 shrink-0" />
                    Each adult's accounts and transactions stay private unless
                    an admin explicitly grants household-wide visibility.
                </p>
            </div>
        </>
    );
}

HouseholdSettings.layout = {
    breadcrumbs: [
        {
            title: 'Household settings',
            href: edit(),
        },
    ],
};
