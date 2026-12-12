import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    Camera,
    Clock,
    DatabaseBackup,
    Download,
    HardDrive,
    History,
    Pin,
    PinOff,
    RotateCcw,
    ShieldAlert,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Select } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import {
    destroy,
    index,
    pin,
    preflight,
    restore as restoreRoute,
    store,
    undo,
} from '@/routes/settings/backups';
import { update as updateSchedule } from '@/routes/settings/backups/schedule';

type Schedule = {
    enabled: boolean;
    frequency: string;
    run_at: string;
    weekday: number | null;
    day_of_month: number | null;
    keep_count: number;
    keep_days: number | null;
    last_run_at: string | null;
    next_run_at: string | null;
    timezone: string;
    last_result: string | null;
    consecutive_failures: number;
};

type Snapshot = {
    id: number;
    public_id: string;
    kind: string;
    label: string | null;
    status: string;
    size: string;
    size_bytes: number;
    pinned: boolean;
    created_at: string | null;
    completed_at: string | null;
    failure_reason: string | null;
    is_latest: boolean;
    is_live_state: boolean;
    can_restore: boolean;
    download_url: string;
    tables: Record<string, number>;
    excluded: string[];
};

type Restore = {
    id: number;
    status: string;
    snapshot_label: string | null;
    restored_by: string | null;
    created_at: string | null;
    completed_at: string | null;
    error: string | null;
    safety_snapshot_public_id: string | null;
    summary: Record<string, unknown> | null;
    can_undo: boolean;
};

type Preflight = {
    ready: boolean;
    file_exists: boolean;
    snapshot: {
        public_id: string;
        label: string | null;
        kind: string;
        created_at: string | null;
        completed_at: string | null;
        size: string;
        checksum: string | null;
    };
    current: Record<string, number>;
    snapshot_counts: Record<string, number>;
    changes_since: Record<string, number>;
    missing_users: number[];
    household_changes: Record<string, { snapshot: unknown; current: unknown }>;
    staging_rows: number;
    not_restored: string[];
    excluded: string[];
};

type Props = {
    schedule: Schedule;
    snapshots: Snapshot[];
    restores: Restore[];
    storage: { bytes: number; human: string; count: number };
    liveState: {
        latest_at: string | null;
        changed_since_latest: number;
        last_restore_at: string | null;
        live_snapshot_public_id: string | null;
    };
    limits: { keep_count: number; max_bytes: number };
};

const kindLabels: Record<string, string> = {
    manual: 'Manual',
    scheduled: 'Scheduled',
    pre_restore: 'Safety copy',
};

const statusStyles: Record<string, string> = {
    completed: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    running: 'border-sky-200 bg-sky-50 text-sky-700',
    pending: 'border-sky-200 bg-sky-50 text-sky-700',
    failed: 'border-rose-200 bg-rose-50 text-rose-700',
    undone: 'border-amber-200 bg-amber-50 text-amber-700',
};

const tableLabels: Record<string, string> = {
    transactions: 'Transactions',
    transfer_splits: 'Transfer splits',
    transaction_splits: 'Transaction splits',
    accounts: 'Accounts',
    categories: 'Categories',
    categorization_rules: 'Categorisation rules',
    import_batches: 'Statement imports',
    budgets: 'Budgets',
    goals: 'Goals',
    goal_contributions: 'Goal contributions',
    investment_assets: 'Investments',
    investment_valuations: 'Investment valuations',
    deposit_details: 'Deposits',
    assets: 'Assets',
    asset_valuations: 'Asset valuations',
    asset_ownerships: 'Asset ownerships',
    asset_assignments: 'Asset assignments',
    account_holders: 'Account holders',
};

function tableLabel(table: string): string {
    return (
        tableLabels[table] ??
        table
            .replaceAll('_', ' ')
            .replace(/^\w/, (character) => character.toUpperCase())
    );
}

function statusLabel(status: string): string {
    return status
        .replaceAll('_', ' ')
        .replace(/^\w/, (character) => character.toUpperCase());
}

function totalChanges(changes: Record<string, number>): number {
    return Object.values(changes).reduce((total, value) => total + value, 0);
}

export default function BackupsSettings({
    schedule,
    snapshots,
    restores,
    storage,
    liveState,
}: Props) {
    const [snapshotOpen, setSnapshotOpen] = useState(false);
    const [savingSchedule, setSavingSchedule] = useState(false);
    const [restoreTarget, setRestoreTarget] = useState<Snapshot | null>(null);
    const [undoRestoreId, setUndoRestoreId] = useState<number | null>(null);
    const [preflightData, setPreflightData] = useState<Preflight | null>(null);
    const [preflightLoading, setPreflightLoading] = useState(false);
    const [preflightError, setPreflightError] = useState<string | null>(null);
    const [confirmation, setConfirmation] = useState('');
    const [acknowledged, setAcknowledged] = useState(false);
    const [restoring, setRestoring] = useState(false);

    const snapshotForm = useForm({ label: '' });

    const scheduleForm = useForm({
        enabled: schedule.enabled,
        frequency: schedule.frequency,
        run_at: schedule.run_at,
        weekday: schedule.weekday ?? 1,
        day_of_month: schedule.day_of_month ?? 1,
        keep_count: schedule.keep_count,
        keep_days:
            schedule.keep_days === null ? '' : String(schedule.keep_days),
    });

    const createSnapshot = (event: React.FormEvent) => {
        event.preventDefault();

        snapshotForm.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                setSnapshotOpen(false);
                snapshotForm.reset();
            },
        });
    };

    const saveSchedule = (event: React.FormEvent) => {
        event.preventDefault();
        setSavingSchedule(true);

        router.patch(
            updateSchedule().url,
            {
                enabled: scheduleForm.data.enabled,
                frequency: scheduleForm.data.frequency,
                run_at: scheduleForm.data.run_at,
                weekday: Number(scheduleForm.data.weekday),
                day_of_month: Number(scheduleForm.data.day_of_month),
                keep_count: Number(scheduleForm.data.keep_count),
                keep_days:
                    scheduleForm.data.keep_days === ''
                        ? null
                        : Number(scheduleForm.data.keep_days),
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingSchedule(false),
            },
        );
    };

    const openRestore = async (
        snapshot: Snapshot,
        undoId: number | null = null,
    ) => {
        setRestoreTarget(snapshot);
        setUndoRestoreId(undoId);
        setPreflightData(null);
        setPreflightError(null);
        setConfirmation('');
        setAcknowledged(false);
        setPreflightLoading(true);

        try {
            const response = await fetch(
                preflight({ snapshot: snapshot.public_id }).url,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );

            if (!response.ok) {
                throw new Error(
                    response.status === 403
                        ? 'You do not have permission to restore snapshots.'
                        : 'The restore preview could not be loaded.',
                );
            }

            setPreflightData((await response.json()) as Preflight);
        } catch (error) {
            setPreflightError(
                error instanceof Error
                    ? error.message
                    : 'The restore preview could not be loaded.',
            );
        } finally {
            setPreflightLoading(false);
        }
    };

    const closeRestore = () => {
        if (restoring) {
            return;
        }

        setRestoreTarget(null);
        setUndoRestoreId(null);
        setPreflightData(null);
        setPreflightError(null);
    };

    const confirmRestore = () => {
        if (
            restoreTarget === null ||
            confirmation !== 'RESTORE' ||
            !acknowledged
        ) {
            return;
        }

        setRestoring(true);

        const isUndo = undoRestoreId !== null;

        router.post(
            isUndo
                ? undo({ restore: undoRestoreId }).url
                : restoreRoute({ snapshot: restoreTarget.public_id }).url,
            isUndo ? {} : { confirmation },
            {
                preserveScroll: true,
                onFinish: () => setRestoring(false),
                onSuccess: () => {
                    setRestoreTarget(null);
                    setUndoRestoreId(null);
                    setPreflightData(null);
                },
            },
        );
    };

    const undoRestore = (restore: Restore) => {
        const safety = snapshots.find(
            (snapshot) =>
                snapshot.public_id === restore.safety_snapshot_public_id,
        );

        if (safety === undefined) {
            if (
                window.confirm(
                    'Return the household to the state before this restore? A safety copy of the current data is taken first.',
                )
            ) {
                router.post(
                    undo({ restore: restore.id }).url,
                    {},
                    { preserveScroll: true },
                );
            }

            return;
        }

        void openRestore(safety, restore.id);
    };

    const liveSnapshot =
        snapshots.find(
            (snapshot) =>
                snapshot.public_id === liveState.live_snapshot_public_id,
        ) ?? null;

    const togglePin = (snapshot: Snapshot) => {
        router.patch(
            pin({ snapshot: snapshot.public_id }).url,
            { pinned: !snapshot.pinned },
            { preserveScroll: true },
        );
    };

    const deleteSnapshot = (snapshot: Snapshot) => {
        if (
            !window.confirm(
                `Delete the snapshot from ${snapshot.created_at ?? 'this date'}? This cannot be undone.`,
            )
        ) {
            return;
        }

        router.delete(destroy({ snapshot: snapshot.public_id }).url, {
            preserveScroll: true,
        });
    };

    const changes = preflightData
        ? totalChanges(preflightData.changes_since)
        : 0;

    return (
        <>
            <Head title="Backups" />

            <h1 className="sr-only">Backups and snapshots</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Backups & snapshots"
                    description="Capture this household’s financial records on a schedule, download them, or switch back to an earlier state. A safety copy protects every restore."
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-lg border bg-muted/20 p-3">
                        <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <DatabaseBackup className="size-3.5" />
                            Snapshots
                        </p>
                        <p className="mt-1 text-lg font-semibold">
                            {storage.count}
                        </p>
                    </div>
                    <div className="rounded-lg border bg-muted/20 p-3">
                        <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <HardDrive className="size-3.5" />
                            Storage used
                        </p>
                        <p className="mt-1 text-lg font-semibold">
                            {storage.human}
                        </p>
                    </div>
                    <div className="rounded-lg border bg-muted/20 p-3">
                        <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <Clock className="size-3.5" />
                            Next run
                        </p>
                        <p className="mt-1 text-sm font-semibold">
                            {schedule.enabled
                                ? (schedule.next_run_at ?? 'Not scheduled')
                                : 'Off'}
                        </p>
                    </div>
                </div>

                {liveState.changed_since_latest > 0 && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <p className="flex items-start gap-2">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            <span>
                                <strong>
                                    {liveState.changed_since_latest}
                                </strong>{' '}
                                live record
                                {liveState.changed_since_latest === 1
                                    ? ''
                                    : 's'}{' '}
                                changed after the newest snapshot
                                {liveState.latest_at
                                    ? ` (${liveState.latest_at})`
                                    : ''}
                                . Take a snapshot before switching away or those
                                changes will not be captured.
                            </span>
                        </p>
                    </div>
                )}

                {liveState.live_snapshot_public_id && (
                    <div className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                        <p className="flex min-w-0 flex-1 items-start gap-2">
                            <History className="mt-0.5 size-4 shrink-0" />
                            <span>
                                The live state before your last restore
                                {liveState.last_restore_at
                                    ? ` (${liveState.last_restore_at})`
                                    : ''}{' '}
                                is saved as a safety snapshot. Use it to undo
                                the restore or return to where you were.
                            </span>
                        </p>
                        {liveSnapshot && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => void openRestore(liveSnapshot)}
                            >
                                <Undo2 className="size-3.5" />
                                Return to previous state
                            </Button>
                        )}
                    </div>
                )}

                <section className="rounded-xl border bg-card p-5 shadow-sm">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted">
                                <Clock className="size-4" />
                            </span>
                            <div>
                                <h2 className="font-semibold">
                                    Automatic snapshots
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Runs in this household’s timezone (
                                    {schedule.timezone})
                                    {schedule.enabled
                                        ? ` · next ${schedule.next_run_at ?? 'soon'}`
                                        : ' · currently off'}
                                    . The Laravel scheduler must be running.
                                </p>
                            </div>
                        </div>
                        <label className="flex cursor-pointer items-center gap-2 text-sm">
                            <Checkbox
                                checked={scheduleForm.data.enabled}
                                onCheckedChange={(checked) =>
                                    scheduleForm.setData(
                                        'enabled',
                                        checked === true,
                                    )
                                }
                            />
                            {scheduleForm.data.enabled ? 'On' : 'Off'}
                        </label>
                    </div>

                    <form onSubmit={saveSchedule} className="mt-4 space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="frequency">Frequency</Label>
                                <Select
                                    id="frequency"
                                    value={scheduleForm.data.frequency}
                                    onChange={(event) =>
                                        scheduleForm.setData(
                                            'frequency',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="daily">Every day</option>
                                    <option value="weekly">Every week</option>
                                    <option value="monthly">Every month</option>
                                </Select>
                                <InputError
                                    message={scheduleForm.errors.frequency}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="run_at">Time</Label>
                                <Input
                                    id="run_at"
                                    type="time"
                                    value={scheduleForm.data.run_at}
                                    onChange={(event) =>
                                        scheduleForm.setData(
                                            'run_at',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={scheduleForm.errors.run_at}
                                />
                            </div>

                            {scheduleForm.data.frequency === 'weekly' && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="weekday">Weekday</Label>
                                    <Select
                                        id="weekday"
                                        value={String(
                                            scheduleForm.data.weekday,
                                        )}
                                        onChange={(event) =>
                                            scheduleForm.setData(
                                                'weekday',
                                                Number(event.target.value),
                                            )
                                        }
                                    >
                                        <option value="1">Monday</option>
                                        <option value="2">Tuesday</option>
                                        <option value="3">Wednesday</option>
                                        <option value="4">Thursday</option>
                                        <option value="5">Friday</option>
                                        <option value="6">Saturday</option>
                                        <option value="7">Sunday</option>
                                    </Select>
                                </div>
                            )}

                            {scheduleForm.data.frequency === 'monthly' && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="day_of_month">
                                        Day of month
                                    </Label>
                                    <Input
                                        id="day_of_month"
                                        type="number"
                                        min={1}
                                        max={28}
                                        value={scheduleForm.data.day_of_month}
                                        onChange={(event) =>
                                            scheduleForm.setData(
                                                'day_of_month',
                                                Number(event.target.value),
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            scheduleForm.errors.day_of_month
                                        }
                                    />
                                </div>
                            )}

                            <div className="grid gap-1.5">
                                <Label htmlFor="keep_count">
                                    Keep snapshots
                                </Label>
                                <Input
                                    id="keep_count"
                                    type="number"
                                    min={1}
                                    max={100}
                                    value={scheduleForm.data.keep_count}
                                    onChange={(event) =>
                                        scheduleForm.setData(
                                            'keep_count',
                                            Number(event.target.value),
                                        )
                                    }
                                />
                                <InputError
                                    message={scheduleForm.errors.keep_count}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="keep_days">
                                    Also keep for (days)
                                </Label>
                                <Input
                                    id="keep_days"
                                    type="number"
                                    min={1}
                                    max={3650}
                                    placeholder="Optional"
                                    value={scheduleForm.data.keep_days}
                                    onChange={(event) =>
                                        scheduleForm.setData(
                                            'keep_days',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={scheduleForm.errors.keep_days}
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-[11px] text-muted-foreground">
                                Pinned snapshots, the newest snapshot and safety
                                copies used by a restore are never pruned.
                            </p>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={savingSchedule}
                            >
                                {savingSchedule ? 'Saving…' : 'Save schedule'}
                            </Button>
                        </div>
                    </form>
                </section>

                <section className="rounded-xl border bg-card p-5 shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted">
                                <Camera className="size-4" />
                            </span>
                            <div>
                                <h2 className="font-semibold">Snapshots</h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Restoring replaces the household’s current
                                    financial records with the selected
                                    snapshot.
                                </p>
                            </div>
                        </div>
                        <Button size="sm" onClick={() => setSnapshotOpen(true)}>
                            <Camera className="size-3.5" />
                            Snapshot now
                        </Button>
                    </div>

                    {snapshots.length === 0 ? (
                        <div className="mt-6 rounded-lg border border-dashed p-8 text-center">
                            <DatabaseBackup className="mx-auto size-8 text-muted-foreground" />
                            <p className="mt-3 text-sm font-medium">
                                No snapshots yet
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Take a snapshot now or turn on the schedule to
                                keep a rolling history.
                            </p>
                        </div>
                    ) : (
                        <div className="mt-4 space-y-3">
                            {snapshots.map((snapshot) => (
                                <article
                                    key={snapshot.public_id}
                                    className={`rounded-lg border p-4 ${
                                        snapshot.is_live_state
                                            ? 'border-sky-300 bg-sky-50/50 dark:border-sky-900 dark:bg-sky-950/20'
                                            : 'bg-muted/10'
                                    }`}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="flex flex-wrap items-center gap-1.5 text-sm font-medium">
                                                {snapshot.completed_at ??
                                                    snapshot.created_at ??
                                                    'Pending'}
                                                <Badge variant="outline">
                                                    {kindLabels[
                                                        snapshot.kind
                                                    ] ?? snapshot.kind}
                                                </Badge>
                                                {snapshot.is_latest && (
                                                    <Badge variant="secondary">
                                                        Latest
                                                    </Badge>
                                                )}
                                                {snapshot.is_live_state && (
                                                    <Badge variant="secondary">
                                                        Live state before
                                                        restore
                                                    </Badge>
                                                )}
                                                {snapshot.pinned && (
                                                    <Badge variant="outline">
                                                        Pinned
                                                    </Badge>
                                                )}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {snapshot.label ??
                                                    'Household snapshot'}{' '}
                                                · {snapshot.size} ·{' '}
                                                {
                                                    Object.values(
                                                        snapshot.tables,
                                                    ).filter(
                                                        (count) => count > 0,
                                                    ).length
                                                }{' '}
                                                tables
                                            </p>
                                        </div>
                                        <span
                                            className={`inline-flex items-center rounded-full border px-2 py-1 text-xs font-medium ${
                                                statusStyles[snapshot.status] ??
                                                statusStyles.pending
                                            }`}
                                        >
                                            {statusLabel(snapshot.status)}
                                        </span>
                                    </div>

                                    {snapshot.status === 'failed' &&
                                        snapshot.failure_reason && (
                                            <p className="mt-2 rounded-md bg-rose-50 p-2 text-xs text-rose-700 dark:bg-rose-950/40 dark:text-rose-200">
                                                {snapshot.failure_reason}
                                            </p>
                                        )}

                                    <div className="mt-3 flex flex-wrap items-center gap-2">
                                        {snapshot.can_restore && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    openRestore(snapshot)
                                                }
                                            >
                                                <RotateCcw className="size-3.5" />
                                                Restore
                                            </Button>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <a href={snapshot.download_url}>
                                                <Download className="size-3.5" />
                                                Download
                                            </a>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => togglePin(snapshot)}
                                        >
                                            {snapshot.pinned ? (
                                                <PinOff className="size-3.5" />
                                            ) : (
                                                <Pin className="size-3.5" />
                                            )}
                                            {snapshot.pinned ? 'Unpin' : 'Pin'}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="text-rose-600 hover:text-rose-700"
                                            disabled={
                                                snapshot.pinned ||
                                                snapshot.status === 'running'
                                            }
                                            onClick={() =>
                                                deleteSnapshot(snapshot)
                                            }
                                        >
                                            <Trash2 className="size-3.5" />
                                            Delete
                                        </Button>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section className="rounded-xl border bg-card p-5 shadow-sm">
                    <div className="flex items-center gap-2">
                        <History className="size-4" />
                        <h2 className="font-semibold">Restore history</h2>
                    </div>

                    {restores.length === 0 ? (
                        <p className="mt-3 text-xs text-muted-foreground">
                            No restores have been performed. When you restore a
                            snapshot, the safety copy and the result appear
                            here.
                        </p>
                    ) : (
                        <div className="mt-3 space-y-3">
                            {restores.map((restore) => (
                                <div
                                    key={restore.id}
                                    className="rounded-lg border bg-muted/10 p-3"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-medium">
                                                {restore.snapshot_label ??
                                                    'Snapshot'}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {restore.restored_by ??
                                                    'Unknown user'}{' '}
                                                ·{' '}
                                                {restore.completed_at ??
                                                    restore.created_at}
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full border px-2 py-1 text-xs font-medium ${
                                                statusStyles[restore.status] ??
                                                statusStyles.pending
                                            }`}
                                        >
                                            {statusLabel(restore.status)}
                                        </span>
                                    </div>

                                    {restore.error && (
                                        <p className="mt-2 text-xs text-rose-600">
                                            {restore.error}
                                        </p>
                                    )}

                                    {restore.can_undo && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            className="mt-2"
                                            onClick={() => undoRestore(restore)}
                                        >
                                            <Undo2 className="size-3.5" />
                                            Undo this restore
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <details className="rounded-xl border bg-card p-4 text-xs shadow-sm">
                    <summary className="cursor-pointer font-medium">
                        What is included in a snapshot?
                    </summary>
                    <div className="mt-3 space-y-3 text-muted-foreground">
                        <p>
                            Accounts, holders, categories and rules, statement
                            imports, transactions and splits, budgets, goals and
                            contributions, investments, deposits, assets,
                            valuations, ownership and assignments, plus the
                            household’s currency, timezone and financial-year
                            settings.
                        </p>
                        <p className="flex items-start gap-2">
                            <ShieldAlert className="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                Never included: logins, passwords, 2FA,
                                passkeys, API tokens, audit logs, consent
                                records, licences, plugin switches, AI
                                connections and logs, currency rates, raw
                                statement-import staging rows, queues and cache.
                            </span>
                        </p>
                        <p className="flex items-start gap-2">
                            <ArrowLeftRight className="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                Household membership and roles are not rolled
                                back, so a restore cannot re-grant access to
                                someone who was removed.
                            </span>
                        </p>
                    </div>
                </details>
            </div>

            <Dialog open={snapshotOpen} onOpenChange={setSnapshotOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Take a snapshot</DialogTitle>
                        <DialogDescription>
                            Captures the household’s current financial records.
                            You can keep taking snapshots while the schedule is
                            off.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={createSnapshot} className="space-y-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="snapshot-label">
                                Label (optional)
                            </Label>
                            <Input
                                id="snapshot-label"
                                value={snapshotForm.data.label}
                                onChange={(event) =>
                                    snapshotForm.setData(
                                        'label',
                                        event.target.value,
                                    )
                                }
                                placeholder="e.g. Before the January clean-up"
                            />
                            <InputError message={snapshotForm.errors.label} />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setSnapshotOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={snapshotForm.processing}
                            >
                                {snapshotForm.processing
                                    ? 'Creating…'
                                    : 'Create snapshot'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={restoreTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRestore();
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-600">
                            <AlertTriangle className="size-5" />
                            {undoRestoreId !== null
                                ? 'Undo this restore?'
                                : 'Restore this snapshot?'}
                        </DialogTitle>
                        <DialogDescription>
                            {restoreTarget?.completed_at ??
                                restoreTarget?.created_at}{' '}
                            · {restoreTarget?.size}
                        </DialogDescription>
                    </DialogHeader>

                    {preflightLoading && (
                        <p className="text-sm text-muted-foreground">
                            Checking what would change…
                        </p>
                    )}

                    {preflightError && (
                        <p className="rounded-md bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-200">
                            {preflightError}
                        </p>
                    )}

                    {preflightData && (
                        <div className="space-y-4 text-sm">
                            <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100">
                                <p className="font-semibold">
                                    This replaces the live household data.
                                </p>
                                <ul className="mt-2 list-disc space-y-1 pl-4">
                                    <li>
                                        All current accounts, transactions,
                                        categories, budgets, goals, investments
                                        and assets will be replaced with the
                                        snapshot from{' '}
                                        {preflightData.snapshot.completed_at ??
                                            preflightData.snapshot.created_at}
                                        .
                                    </li>
                                    <li>
                                        {changes} record
                                        {changes === 1 ? '' : 's'} created or
                                        changed after this snapshot will be
                                        lost. Records deleted since then cannot
                                        be detected.
                                    </li>
                                    {preflightData.staging_rows > 0 && (
                                        <li>
                                            {preflightData.staging_rows}{' '}
                                            statement-import staging row
                                            {preflightData.staging_rows === 1
                                                ? ''
                                                : 's'}{' '}
                                            will be cleared. Staging rows are
                                            not part of snapshots.
                                        </li>
                                    )}
                                    {preflightData.missing_users.length > 0 && (
                                        <li>
                                            {preflightData.missing_users.length}{' '}
                                            user reference
                                            {preflightData.missing_users
                                                .length === 1
                                                ? ''
                                                : 's'}{' '}
                                            no longer exist and will be
                                            reassigned to you.
                                        </li>
                                    )}
                                    {Object.keys(
                                        preflightData.household_changes,
                                    ).length > 0 && (
                                        <li>
                                            Household settings also change on
                                            restore:{' '}
                                            {Object.entries(
                                                preflightData.household_changes,
                                            )
                                                .map(
                                                    ([field, change]) =>
                                                        `${field.replaceAll('_', ' ')} (${String(change.current)} → ${String(change.snapshot)})`,
                                                )
                                                .join(', ')}
                                            .
                                        </li>
                                    )}
                                    <li>
                                        A safety snapshot of the current live
                                        state is taken first. You can undo the
                                        restore or return to the latest state.
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <p className="text-xs font-medium">
                                    Records in the snapshot
                                </p>
                                <div className="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    {Object.entries(
                                        preflightData.snapshot_counts,
                                    )
                                        .filter(
                                            ([, count]) => Number(count) > 0,
                                        )
                                        .slice(0, 12)
                                        .map(([table, count]) => (
                                            <div
                                                key={table}
                                                className="flex items-center justify-between gap-3"
                                            >
                                                <span>{tableLabel(table)}</span>
                                                <span className="tabular-nums">
                                                    {String(count)}
                                                </span>
                                            </div>
                                        ))}
                                </div>
                            </div>

                            <Separator />

                            <div className="rounded-lg bg-muted/40 p-3 text-xs text-muted-foreground">
                                <p className="font-medium text-foreground">
                                    Not affected
                                </p>
                                <p className="mt-1">
                                    Your login, password, 2FA and passkeys, API
                                    tokens, household membership and roles,
                                    plugin switches, currency rates, AI
                                    connections and logs, audit history, and
                                    other households.
                                </p>
                            </div>

                            {!preflightData.ready && (
                                <p className="rounded-md bg-rose-50 p-3 text-xs text-rose-700 dark:bg-rose-950/40 dark:text-rose-200">
                                    This snapshot cannot be restored
                                    {!preflightData.file_exists
                                        ? ' because its archive is missing'
                                        : ' because it is not complete'}
                                    .
                                </p>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="restore-confirmation">
                                    Type <strong>RESTORE</strong> to confirm
                                </Label>
                                <Input
                                    id="restore-confirmation"
                                    value={confirmation}
                                    onChange={(event) =>
                                        setConfirmation(event.target.value)
                                    }
                                    autoComplete="off"
                                    placeholder="RESTORE"
                                />
                            </div>

                            <label className="flex items-start gap-2 text-xs">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={acknowledged}
                                    onCheckedChange={(checked) =>
                                        setAcknowledged(checked === true)
                                    }
                                />
                                <span>
                                    I understand that current records will be
                                    replaced and that changes after the snapshot
                                    cannot be recovered unless they are in a
                                    safety snapshot.
                                </span>
                            </label>
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={closeRestore}
                            disabled={restoring}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={
                                restoring ||
                                preflightLoading ||
                                !preflightData?.ready ||
                                confirmation !== 'RESTORE' ||
                                !acknowledged
                            }
                            onClick={confirmRestore}
                        >
                            {restoring ? 'Restoring…' : 'Restore snapshot'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

BackupsSettings.layout = {
    breadcrumbs: [
        {
            title: 'Backups',
            href: index(),
        },
    ],
};
