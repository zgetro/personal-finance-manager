import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    FileSpreadsheet,
} from 'lucide-react';
import { StatusBadge } from '@/components/finance/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/imports';

type Normalized = {
    transaction_date?: string;
    description?: string;
    merchant?: string | null;
    amount_minor?: number;
    currency_code?: string;
    direction?: string;
    type?: string;
    category_id?: number | null;
    suggestion_confidence?: number | null;
    suggestion_source?: string | null;
    duplicate?: boolean;
};

type Row = {
    id: number;
    row_number: number;
    status: string;
    error: string | null;
    raw: Record<string, string>;
    normalized: Normalized | null;
};

type Batch = {
    id: number;
    filename: string;
    account: string;
    account_id: number;
    status: string;
    rows_total: number;
    rows_committed: number;
    rows_duplicate: number;
    rows_failed: number;
    error_report: { row: number; error: string }[] | null;
    uploaded_by: string;
    created_at: string;
    committed_at: string | null;
    file_hash: string;
};

type Props = { batch: Batch; rows: Row[] };

export default function ImportShow({ batch, rows }: Props) {
    const commit = () => {
        router.post(
            `/imports/${batch.id}/commit`,
            {},
            { preserveScroll: true },
        );
    };

    const readyRows = rows.filter((row) => row.status === 'ready').length;

    return (
        <>
            <Head title={`Import ${batch.filename}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="flex items-start gap-3">
                        <Button asChild variant="ghost" size="icon">
                            <Link href={index()}>
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {batch.filename}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {batch.account} · uploaded by{' '}
                                {batch.uploaded_by} · {batch.created_at}
                            </p>
                        </div>
                    </div>

                    {batch.status !== 'committed' && (
                        <Button onClick={commit} disabled={readyRows === 0}>
                            <CheckCircle2 className="size-4" />
                            Commit {readyRows} row(s) to ledger
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-4">
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Rows parsed
                        </p>
                        <p className="text-xl font-semibold">
                            {batch.rows_total}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Ready</p>
                        <p className="text-xl font-semibold text-sky-600">
                            {readyRows}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Duplicates skipped
                        </p>
                        <p className="text-xl font-semibold text-amber-600">
                            {batch.rows_duplicate}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Parse errors
                        </p>
                        <p className="text-xl font-semibold text-rose-600">
                            {batch.rows_failed}
                        </p>
                    </div>
                </div>

                {batch.status === 'committed' && (
                    <div className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200">
                        <CheckCircle2 className="size-4" />
                        Committed {batch.rows_committed} row(s)
                        {batch.committed_at ? ` on ${batch.committed_at}` : ''}.
                        Transactions are waiting in the review queue.
                    </div>
                )}

                {batch.error_report && batch.error_report.length > 0 && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4" />
                            Rows that could not be normalized
                        </p>
                        <ul className="mt-2 space-y-1">
                            {batch.error_report.map((error) => (
                                <li key={error.row}>
                                    Row {error.row}: {error.error}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="rounded-xl border bg-card shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                        <div>
                            <h2 className="flex items-center gap-2 font-semibold">
                                <FileSpreadsheet className="size-4" />
                                Extracted rows
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Raw values are preserved separately from the
                                normalized ledger values.
                            </p>
                        </div>
                        <Badge
                            variant="outline"
                            className="font-mono text-[10px]"
                        >
                            sha256 {batch.file_hash.slice(0, 12)}…
                        </Badge>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[860px] text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">#</th>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Description</th>
                                    <th className="px-4 py-3">Direction</th>
                                    <th className="px-4 py-3">Category</th>
                                    <th className="px-4 py-3 text-right">
                                        Amount
                                    </th>
                                    <th className="px-4 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map((row) => (
                                    <tr
                                        key={row.id}
                                        className={cn(
                                            'hover:bg-muted/30',
                                            row.status === 'duplicate' &&
                                                'bg-amber-50/40 dark:bg-amber-950/10',
                                            row.status === 'invalid' &&
                                                'bg-rose-50/40 dark:bg-rose-950/10',
                                        )}
                                    >
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {row.row_number}
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap">
                                            {row.normalized?.transaction_date ??
                                                '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {row.normalized?.description ?? (
                                                <span className="text-rose-600">
                                                    {row.error}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 capitalize">
                                            {row.normalized?.direction ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {row.normalized?.category_id
                                                ? `#${row.normalized.category_id}`
                                                : 'No suggestion'}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">
                                            {row.normalized?.amount_minor !=
                                            null
                                                ? formatMoney(
                                                      row.normalized
                                                          .amount_minor,
                                                      row.normalized
                                                          .currency_code ??
                                                          'INR',
                                                  )
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <StatusBadge
                                                status={row.status}
                                                label={
                                                    row.status === 'ready'
                                                        ? 'Ready'
                                                        : row.status ===
                                                            'duplicate'
                                                          ? 'Duplicate'
                                                          : row.status ===
                                                              'invalid'
                                                            ? 'Invalid'
                                                            : 'Committed'
                                                }
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

ImportShow.layout = {
    breadcrumbs: [
        {
            title: 'Imports',
            href: index(),
        },
    ],
};
