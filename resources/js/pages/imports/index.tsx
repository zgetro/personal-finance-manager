import { Head, Link, useForm } from '@inertiajs/react';
import { FileSpreadsheet, Upload, UploadCloud } from 'lucide-react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { Select } from '@/components/finance/form-controls';
import { StatusBadge } from '@/components/finance/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { accountLabel } from '@/lib/format';
import { index, show, store } from '@/routes/imports';

type BatchRow = {
    id: number;
    filename: string;
    account: string;
    account_id: number;
    status: string;
    rows_total: number;
    rows_committed: number;
    rows_duplicate: number;
    rows_failed: number;
    uploaded_by: string;
    created_at: string;
};

type Props = {
    batches: BatchRow[];
    accounts: {
        id: number;
        name: string;
        currency_code: string;
        institution: string | null;
        last4: string | null;
    }[];
};

export default function ImportsIndex({ batches, accounts }: Props) {
    const form = useForm<{
        account_id: string;
        statement: File | null;
    }>({
        account_id: accounts[0]?.id?.toString() ?? '',
        statement: null,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('statement'),
        });
    };

    return (
        <>
            <Head title="Imports" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Statement imports
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Upload a CSV statement, review the normalized rows, then
                        commit them to the ledger. Original files and raw rows
                        are preserved.
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-5 shadow-sm lg:col-span-1">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <UploadCloud className="size-4" />
                            Upload a statement
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            CSV with headers such as date, description, amount
                            or debit/credit.
                        </p>

                        <form onSubmit={submit} className="mt-4 space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="account_id">Account</Label>
                                <Select
                                    id="account_id"
                                    value={form.data.account_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'account_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {accounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {accountLabel(account)} ·{' '}
                                            {account.currency_code}
                                        </option>
                                    ))}
                                </Select>
                                <InputError message={form.errors.account_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="statement">
                                    Statement file
                                </Label>
                                <Input
                                    id="statement"
                                    type="file"
                                    accept=".csv,text/csv,text/plain"
                                    onChange={(event) =>
                                        form.setData(
                                            'statement',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                <InputError message={form.errors.statement} />
                                <p className="text-xs text-muted-foreground">
                                    Maximum 10 MB. Files are stored privately
                                    and never sent to an external AI provider.
                                </p>
                            </div>

                            <Button
                                type="submit"
                                className="w-full"
                                disabled={form.processing}
                            >
                                <Upload className="size-4" />
                                Parse statement
                            </Button>
                        </form>

                        <div className="mt-6 rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                            <p className="font-medium text-foreground">
                                Supported columns
                            </p>
                            <p className="mt-1">
                                Date, description/narration, amount (negative
                                for money out) or separate debit/credit columns,
                                optional reference and balance. Header names are
                                matched flexibly.
                            </p>
                        </div>
                    </section>

                    <section className="rounded-xl border bg-card shadow-sm lg:col-span-2">
                        <div className="border-b px-5 py-4">
                            <h2 className="flex items-center gap-2 font-semibold">
                                <FileSpreadsheet className="size-4" />
                                Import history
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Every upload keeps its file hash and row-level
                                result.
                            </p>
                        </div>

                        {batches.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    icon={FileSpreadsheet}
                                    title="No imports yet"
                                    description="Upload your first CSV statement to stage transactions for review."
                                />
                            </div>
                        ) : (
                            <div className="divide-y">
                                {batches.map((batch) => (
                                    <Link
                                        key={batch.id}
                                        href={show({ import: batch.id })}
                                        className="flex flex-wrap items-center gap-3 px-5 py-4 transition hover:bg-muted/40"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">
                                                {batch.filename}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {batch.account} ·{' '}
                                                {batch.uploaded_by} ·{' '}
                                                {batch.created_at}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            <Badge variant="outline">
                                                {batch.rows_total} rows
                                            </Badge>
                                            {batch.rows_duplicate > 0 && (
                                                <Badge variant="secondary">
                                                    {batch.rows_duplicate}{' '}
                                                    duplicates
                                                </Badge>
                                            )}
                                            {batch.rows_failed > 0 && (
                                                <Badge variant="destructive">
                                                    {batch.rows_failed} errors
                                                </Badge>
                                            )}
                                            <StatusBadge
                                                status={batch.status}
                                                label={
                                                    batch.status === 'committed'
                                                        ? 'Committed'
                                                        : 'Review'
                                                }
                                            />
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

ImportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Imports',
            href: index(),
        },
    ],
};
