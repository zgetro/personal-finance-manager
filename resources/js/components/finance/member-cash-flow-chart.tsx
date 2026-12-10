import { useMemo, useState } from 'react';
import { Select } from '@/components/finance/form-controls';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatCompactMoney, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';

export type CashFlowMember = {
    id: number;
    name: string;
    income_minor: number;
    expenses_minor: number;
};

export type CashFlowPoint = {
    label: string;
    income_minor: number;
    expenses_minor: number;
    members: CashFlowMember[];
};

export type MemberOption = {
    value: number;
    label: string;
};

type ZMember = { id: number; name: string; index: number };

type ChartMode = 'bars' | 'heatmap' | 'multiples' | 'area' | 'treemap';

const modes: { value: ChartMode; label: string }[] = [
    { value: 'bars', label: 'Stacked bars' },
    { value: 'heatmap', label: 'Heatmap matrix' },
    { value: 'multiples', label: 'Small multiples' },
    { value: 'area', label: 'Line + stacked area' },
    { value: 'treemap', label: 'Treemap / Sunburst' },
];

const incomeBase = '16, 185, 129';
const expenseBase = '244, 63, 94';

const incomeShades = [
    '#34d399',
    '#059669',
    '#6ee7b7',
    '#047857',
    '#10b981',
    '#065f46',
    '#a7f3d0',
];

const expenseShades = [
    '#f43f5e',
    '#be123c',
    '#fb7185',
    '#881337',
    '#e11d48',
    '#9f1239',
    '#fecdd3',
];

const patternImages = [
    'none',
    'repeating-linear-gradient(45deg, rgba(255,255,255,0.45) 0 2px, rgba(255,255,255,0) 2px 7px)',
    'repeating-linear-gradient(-45deg, rgba(0,0,0,0.32) 0 2px, rgba(0,0,0,0) 2px 7px)',
    'repeating-linear-gradient(90deg, rgba(255,255,255,0.4) 0 2px, rgba(255,255,255,0) 2px 6px)',
    'radial-gradient(rgba(255,255,255,0.55) 1px, rgba(255,255,255,0) 1.5px)',
    'repeating-linear-gradient(0deg, rgba(0,0,0,0.28) 0 2px, rgba(0,0,0,0) 2px 6px)',
    'repeating-linear-gradient(135deg, rgba(255,255,255,0.38) 0 1px, rgba(255,255,255,0) 1px 5px)',
];

const patternSizes = [
    'auto',
    'auto',
    'auto',
    'auto',
    '6px 6px',
    'auto',
    'auto',
];

const shadeFor = (type: 'income' | 'expense', index: number) => {
    const shades = type === 'income' ? incomeShades : expenseShades;

    return shades[(index < 0 ? 0 : index) % shades.length];
};

const patternFor = (index: number) => {
    const slot = (index < 0 ? 0 : index) % patternImages.length;

    return {
        backgroundImage: patternImages[slot],
        backgroundSize: patternSizes[slot],
    };
};

const valueOf = (
    point: CashFlowPoint,
    memberId: number,
    type: 'income' | 'expense',
) => {
    const member = point.members.find((row) => row.id === memberId);

    return type === 'income'
        ? (member?.income_minor ?? 0)
        : (member?.expenses_minor ?? 0);
};

function SegmentTooltip({
    month,
    person,
    type,
    amount,
    currency,
}: {
    month: string;
    person: string;
    type: 'income' | 'expense';
    amount: number;
    currency: string;
}) {
    const income = type === 'income';

    return (
        <div className="space-y-1">
            <p className="text-[10px] font-medium tracking-wide text-primary-foreground/70 uppercase">
                {month} · {person}
            </p>
            <p className="flex items-center gap-1.5 text-xs font-medium">
                <span
                    className="size-2 rounded-sm"
                    style={{
                        backgroundColor: income ? '#10b981' : '#f43f5e',
                    }}
                />
                {income ? 'Income' : 'Expense'}
            </p>
            <p className="text-sm font-semibold tabular-nums">
                {formatMoney(amount, currency)}
            </p>
            <p className="text-[10px] text-primary-foreground/70">
                {formatCompactMoney(amount, currency)} · {currency}
            </p>
        </div>
    );
}

function Legend({
    members,
    currency,
}: {
    members: ZMember[];
    currency: string;
}) {
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground">
            <span className="flex items-center gap-1.5">
                <span
                    className="size-2.5 rounded-sm"
                    style={{ backgroundColor: incomeShades[1] }}
                />
                Income
            </span>
            <span className="flex items-center gap-1.5">
                <span
                    className="size-2.5 rounded-sm"
                    style={{ backgroundColor: expenseShades[1] }}
                />
                Expenses
            </span>
            <span className="hidden h-4 w-px bg-border sm:block" />
            <span className="font-medium text-foreground">Members</span>
            {members.map((member) => (
                <span key={member.id} className="flex items-center gap-1.5">
                    <span className="flex overflow-hidden rounded-sm">
                        <span
                            className="size-2.5"
                            style={{
                                backgroundColor: shadeFor(
                                    'income',
                                    member.index,
                                ),
                                ...patternFor(member.index),
                            }}
                        />
                        <span
                            className="ml-0.5 size-2.5"
                            style={{
                                backgroundColor: shadeFor(
                                    'expense',
                                    member.index,
                                ),
                                ...patternFor(member.index),
                            }}
                        />
                    </span>
                    {member.name}
                </span>
            ))}
            <span className="text-[10px] text-muted-foreground/70">
                Amounts in {currency}
            </span>
        </div>
    );
}

function AxisTicks({ ticks }: { ticks: number[] }) {
    return (
        <div className="flex w-14 shrink-0 flex-col items-end justify-between py-0.5 text-[10px] text-muted-foreground tabular-nums">
            {[...ticks].reverse().map((tick, index) => (
                <span key={`tick-${index}`}>{formatCompactMoney(tick)}</span>
            ))}
        </div>
    );
}

function StackedBars({
    series,
    zMembers,
    max,
    ticks,
    currency,
}: {
    series: CashFlowPoint[];
    zMembers: ZMember[];
    max: number;
    ticks: number[];
    currency: string;
}) {
    const height = 220;

    return (
        <div>
            <div className="flex gap-3">
                <AxisTicks ticks={ticks} />
                <div className="relative flex-1">
                    <div className="pointer-events-none absolute inset-0 flex flex-col justify-between">
                        {[...ticks].reverse().map((tick, index) => (
                            <div
                                key={`grid-${index}`}
                                className={cn(
                                    'border-t border-border/50',
                                    tick === 0 && 'border-border',
                                )}
                            />
                        ))}
                    </div>
                    <div className="relative flex justify-between gap-2">
                        {series.map((point) => (
                            <div
                                key={point.label}
                                className="flex flex-1 flex-col items-center"
                            >
                                <div
                                    className="flex w-full items-end justify-center gap-1.5"
                                    style={{ height: `${height}px` }}
                                >
                                    {(['income', 'expense'] as const).map(
                                        (type) => {
                                            const rows = point.members.filter(
                                                (member) =>
                                                    valueOf(
                                                        point,
                                                        member.id,
                                                        type,
                                                    ) > 0,
                                            );

                                            return (
                                                <div
                                                    key={type}
                                                    className="flex h-full w-1/2 flex-col-reverse"
                                                >
                                                    {rows.length === 0 ? (
                                                        <div className="h-0.5 w-full rounded bg-border" />
                                                    ) : (
                                                        rows.map(
                                                            (member, index) => {
                                                                const amount =
                                                                    valueOf(
                                                                        point,
                                                                        member.id,
                                                                        type,
                                                                    );
                                                                const zIndex =
                                                                    rowIndexOf(
                                                                        zMembers,
                                                                        member.id,
                                                                    );

                                                                return (
                                                                    <Tooltip
                                                                        key={`${type}-${member.id}`}
                                                                    >
                                                                        <TooltipTrigger
                                                                            asChild
                                                                        >
                                                                            <div
                                                                                tabIndex={
                                                                                    0
                                                                                }
                                                                                role="img"
                                                                                aria-label={`${point.label} ${member.name} ${type} ${formatMoney(amount, currency)}`}
                                                                                className={cn(
                                                                                    'w-full cursor-pointer transition-all duration-150 hover:brightness-110 hover:saturate-125 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                                                                    index ===
                                                                                        rows.length -
                                                                                            1 &&
                                                                                        'rounded-t',
                                                                                )}
                                                                                style={{
                                                                                    height: `${Math.max(
                                                                                        2,
                                                                                        (amount /
                                                                                            max) *
                                                                                            height,
                                                                                    )}px`,
                                                                                    backgroundColor:
                                                                                        shadeFor(
                                                                                            type,
                                                                                            zIndex,
                                                                                        ),
                                                                                    ...patternFor(
                                                                                        zIndex,
                                                                                    ),
                                                                                }}
                                                                            />
                                                                        </TooltipTrigger>
                                                                        <TooltipContent className="min-w-44">
                                                                            <SegmentTooltip
                                                                                month={
                                                                                    point.label
                                                                                }
                                                                                person={
                                                                                    member.name
                                                                                }
                                                                                type={
                                                                                    type
                                                                                }
                                                                                amount={
                                                                                    amount
                                                                                }
                                                                                currency={
                                                                                    currency
                                                                                }
                                                                            />
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                );
                                                            },
                                                        )
                                                    )}
                                                </div>
                                            );
                                        },
                                    )}
                                </div>
                                <span className="mt-2 text-xs text-muted-foreground">
                                    {point.label}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
            <div className="mt-2 pl-[68px] text-[10px] text-muted-foreground">
                X · month · Y · amount ({currency}) · Z · stacked members
            </div>
        </div>
    );
}

function rowIndexOf(members: ZMember[], memberId: number) {
    const member = members.find((row) => row.id === memberId);

    return member?.index ?? 0;
}

function HeatmapMatrix({
    series,
    zMembers,
    max,
    currency,
}: {
    series: CashFlowPoint[];
    zMembers: ZMember[];
    max: number;
    currency: string;
}) {
    return (
        <div className="overflow-x-auto">
            <div
                className="grid min-w-[520px] items-center gap-1"
                style={{
                    gridTemplateColumns: `120px repeat(${series.length}, minmax(0, 1fr))`,
                }}
            >
                <span />
                {series.map((point) => (
                    <span
                        key={point.label}
                        className="pb-1 text-center text-[10px] text-muted-foreground"
                    >
                        {point.label}
                    </span>
                ))}

                {zMembers.map((member) => (
                    <MemberHeatRow
                        key={member.id}
                        member={member}
                        series={series}
                        index={member.index}
                        max={max}
                        currency={currency}
                    />
                ))}
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-4 text-[10px] text-muted-foreground">
                <span className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-emerald-500/70" />
                    Income intensity
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-rose-500/70" />
                    Expense intensity
                </span>
                <span>Each cell splits: left income, right expenses.</span>
            </div>
        </div>
    );
}

function MemberHeatRow({
    member,
    series,
    index,
    max,
    currency,
}: {
    member: { id: number; name: string };
    series: CashFlowPoint[];
    index: number;
    max: number;
    currency: string;
}) {
    return (
        <>
            <span className="flex items-center gap-1.5 truncate pr-1 text-xs">
                <span
                    className="size-2 shrink-0 rounded-sm"
                    style={{
                        backgroundColor: shadeFor('income', index),
                        ...patternFor(index),
                    }}
                />
                <span className="truncate">{member.name}</span>
            </span>
            {series.map((point) => {
                const income = valueOf(point, member.id, 'income');
                const expense = valueOf(point, member.id, 'expense');
                const incomeAlpha = 0.1 + 0.85 * (income / max);
                const expenseAlpha = 0.1 + 0.85 * (expense / max);

                return (
                    <Tooltip key={`${member.id}-${point.label}`}>
                        <TooltipTrigger asChild>
                            <div
                                tabIndex={0}
                                role="img"
                                aria-label={`${point.label} ${member.name}`}
                                className="h-10 cursor-pointer rounded-sm border border-border/40 transition-all duration-150 hover:ring-2 hover:ring-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                style={{
                                    backgroundImage: `linear-gradient(90deg, rgba(${incomeBase}, ${incomeAlpha}) 0 50%, rgba(${expenseBase}, ${expenseAlpha}) 50% 100%)`,
                                }}
                            />
                        </TooltipTrigger>
                        <TooltipContent className="min-w-48">
                            <p className="text-[10px] font-medium tracking-wide text-primary-foreground/70 uppercase">
                                {point.label} · {member.name}
                            </p>
                            <div className="mt-1 space-y-1 text-xs">
                                <p className="flex items-center justify-between gap-4">
                                    <span className="flex items-center gap-1.5">
                                        <span className="size-2 rounded-sm bg-emerald-400" />
                                        Income
                                    </span>
                                    <span className="font-medium tabular-nums">
                                        {formatMoney(income, currency)}
                                    </span>
                                </p>
                                <p className="flex items-center justify-between gap-4">
                                    <span className="flex items-center gap-1.5">
                                        <span className="size-2 rounded-sm bg-rose-400" />
                                        Expense
                                    </span>
                                    <span className="font-medium tabular-nums">
                                        {formatMoney(expense, currency)}
                                    </span>
                                </p>
                                <p className="text-[10px] text-primary-foreground/70">
                                    {formatCompactMoney(income, currency)}{' '}
                                    income ·{' '}
                                    {formatCompactMoney(expense, currency)}{' '}
                                    expense · {currency}
                                </p>
                            </div>
                        </TooltipContent>
                    </Tooltip>
                );
            })}
        </>
    );
}

function SmallMultiples({
    series,
    zMembers,
    max,
    currency,
}: {
    series: CashFlowPoint[];
    zMembers: ZMember[];
    max: number;
    currency: string;
}) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {zMembers.map((member) => {
                const total = series.reduce(
                    (sum, point) =>
                        sum +
                        valueOf(point, member.id, 'income') +
                        valueOf(point, member.id, 'expense'),
                    0,
                );

                return (
                    <div
                        key={member.id}
                        className="rounded-lg border bg-muted/20 p-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex min-w-0 items-center gap-1.5 text-xs font-medium">
                                <span
                                    className="size-2.5 shrink-0 rounded-sm"
                                    style={{
                                        backgroundColor: shadeFor(
                                            'income',
                                            member.index,
                                        ),
                                        ...patternFor(member.index),
                                    }}
                                />
                                <span className="truncate">{member.name}</span>
                            </span>
                            <span className="shrink-0 text-[10px] text-muted-foreground tabular-nums">
                                {formatCompactMoney(total, currency)}
                            </span>
                        </div>
                        <div className="mt-2 flex h-24 items-end gap-1">
                            {series.map((point) => {
                                const income = valueOf(
                                    point,
                                    member.id,
                                    'income',
                                );
                                const expense = valueOf(
                                    point,
                                    member.id,
                                    'expense',
                                );

                                return (
                                    <div
                                        key={point.label}
                                        className="flex h-full flex-1 flex-col items-center gap-1"
                                    >
                                        <div className="flex h-full w-full items-end justify-center gap-0.5">
                                            {(
                                                [
                                                    ['income', income],
                                                    ['expense', expense],
                                                ] as const
                                            ).map(([type, amount]) => (
                                                <MiniBar
                                                    key={type}
                                                    point={point}
                                                    member={member}
                                                    type={type}
                                                    amount={amount}
                                                    max={max}
                                                    index={member.index}
                                                    currency={currency}
                                                />
                                            ))}
                                        </div>
                                        <span className="text-[9px] text-muted-foreground">
                                            {point.label}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

function MiniBar({
    point,
    member,
    type,
    amount,
    max,
    index,
    currency,
}: {
    point: CashFlowPoint;
    member: { id: number; name: string };
    type: 'income' | 'expense';
    amount: number;
    max: number;
    index: number;
    currency: string;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <div
                    tabIndex={0}
                    role="img"
                    aria-label={`${point.label} ${member.name} ${type} ${formatMoney(amount, currency)}`}
                    className="w-1/2 cursor-pointer rounded-t transition-all duration-150 hover:brightness-110 hover:saturate-125 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    style={{
                        height:
                            amount > 0
                                ? `${Math.max(2, (amount / max) * 90)}px`
                                : '2px',
                        backgroundColor:
                            amount > 0
                                ? shadeFor(type, index)
                                : 'hsl(var(--border))',
                        ...(amount > 0 ? patternFor(index) : {}),
                    }}
                />
            </TooltipTrigger>
            <TooltipContent className="min-w-44">
                <SegmentTooltip
                    month={point.label}
                    person={member.name}
                    type={type}
                    amount={amount}
                    currency={currency}
                />
            </TooltipContent>
        </Tooltip>
    );
}

function StackedAreaChart({
    series,
    zMembers,
    max,
    ticks,
    currency,
}: {
    series: CashFlowPoint[];
    zMembers: ZMember[];
    max: number;
    ticks: number[];
    currency: string;
}) {
    const width = 640;
    const height = 220;
    const half = height / 2 - 6;
    const baseline = height / 2;

    const x = (index: number) =>
        series.length <= 1 ? width / 2 : (index / (series.length - 1)) * width;

    const areaPath = (type: 'income' | 'expense', memberIndex: number) => {
        const base = Array.from({ length: series.length }, () => 0);

        for (let index = 0; index < memberIndex; index++) {
            series.forEach((point, monthIndex) => {
                base[monthIndex] += valueOf(point, zMembers[index].id, type);
            });
        }

        const top = series.map((point, monthIndex) => {
            return (
                base[monthIndex] +
                valueOf(point, zMembers[memberIndex].id, type)
            );
        });

        const direction = type === 'income' ? -1 : 1;
        const scale = (value: number) =>
            baseline + direction * (value / max) * half;

        const topPath = top
            .map((value, monthIndex) => `L ${x(monthIndex)} ${scale(value)}`)
            .join(' ');
        const bottomPath = [...base]
            .reverse()
            .map(
                (value, reverseIndex) =>
                    `L ${x(series.length - 1 - reverseIndex)} ${scale(value)}`,
            )
            .join(' ');

        return `M ${x(0)} ${scale(base[0])} ${topPath} ${bottomPath} Z`;
    };

    return (
        <div>
            <div className="flex gap-3">
                <AxisTicks ticks={ticks} />
                <div className="relative h-[220px] flex-1">
                    <svg
                        viewBox={`0 0 ${width} ${height}`}
                        preserveAspectRatio="none"
                        className="absolute inset-0 h-full w-full"
                    >
                        <defs>
                            {zMembers.map((member) =>
                                (['income', 'expense'] as const).map((type) => (
                                    <pattern
                                        key={`${type}-${member.id}`}
                                        id={`area-${type}-${member.id}`}
                                        width="8"
                                        height="8"
                                        patternUnits="userSpaceOnUse"
                                        patternTransform="rotate(45)"
                                    >
                                        <rect
                                            width="8"
                                            height="8"
                                            fill={shadeFor(type, member.index)}
                                        />
                                        <line
                                            x1="0"
                                            y1="0"
                                            x2="0"
                                            y2="8"
                                            stroke="rgba(255,255,255,0.4)"
                                            strokeWidth="2"
                                        />
                                    </pattern>
                                )),
                            )}
                        </defs>

                        {ticks.map((tick, tickIndex) => {
                            const offset = (tick / max) * half;

                            return (
                                <g key={`grid-${tickIndex}`}>
                                    <line
                                        x1="0"
                                        y1={baseline - offset}
                                        x2={width}
                                        y2={baseline - offset}
                                        stroke="currentColor"
                                        className="text-border"
                                        strokeOpacity="0.45"
                                        strokeDasharray="4 4"
                                    />
                                    <line
                                        x1="0"
                                        y1={baseline + offset}
                                        x2={width}
                                        y2={baseline + offset}
                                        stroke="currentColor"
                                        className="text-border"
                                        strokeOpacity="0.45"
                                        strokeDasharray="4 4"
                                    />
                                </g>
                            );
                        })}

                        {zMembers.map((member, stackIndex) =>
                            (['income', 'expense'] as const).map((type) => (
                                <path
                                    key={`${type}-${member.id}`}
                                    d={areaPath(type, stackIndex)}
                                    fill={`url(#area-${type}-${member.id})`}
                                    stroke={shadeFor(type, member.index)}
                                    strokeWidth="1"
                                    vectorEffect="non-scaling-stroke"
                                />
                            )),
                        )}

                        <line
                            x1="0"
                            y1={baseline}
                            x2={width}
                            y2={baseline}
                            stroke="currentColor"
                            className="text-border"
                            strokeWidth="1"
                            vectorEffect="non-scaling-stroke"
                        />
                    </svg>

                    <div className="absolute inset-0 flex">
                        {series.map((point) => (
                            <Tooltip key={point.label}>
                                <TooltipTrigger asChild>
                                    <div
                                        tabIndex={0}
                                        role="img"
                                        aria-label={`${point.label} cash flow`}
                                        className="h-full flex-1 cursor-pointer transition-colors hover:bg-foreground/5 focus-visible:bg-foreground/5 focus-visible:outline-none"
                                    />
                                </TooltipTrigger>
                                <TooltipContent className="min-w-52">
                                    <p className="text-[10px] font-medium tracking-wide text-primary-foreground/70 uppercase">
                                        {point.label} · all members
                                    </p>
                                    <div className="mt-1 space-y-0.5 text-xs">
                                        {point.members.map((member) => {
                                            const income = member.income_minor;
                                            const expense =
                                                member.expenses_minor;

                                            if (income === 0 && expense === 0) {
                                                return null;
                                            }

                                            return (
                                                <p
                                                    key={member.id}
                                                    className="flex items-center justify-between gap-4"
                                                >
                                                    <span className="truncate">
                                                        {member.name}
                                                    </span>
                                                    <span className="shrink-0 tabular-nums">
                                                        <span className="text-emerald-400">
                                                            {formatCompactMoney(
                                                                income,
                                                                currency,
                                                            )}
                                                        </span>
                                                        <span className="text-primary-foreground/50">
                                                            {' '}
                                                            /{' '}
                                                        </span>
                                                        <span className="text-rose-400">
                                                            {formatCompactMoney(
                                                                expense,
                                                                currency,
                                                            )}
                                                        </span>
                                                    </span>
                                                </p>
                                            );
                                        })}
                                        <p className="mt-1 border-t border-primary-foreground/20 pt-1 text-[10px] text-primary-foreground/70">
                                            Income{' '}
                                            {formatMoney(
                                                point.income_minor,
                                                currency,
                                            )}{' '}
                                            · Expenses{' '}
                                            {formatMoney(
                                                point.expenses_minor,
                                                currency,
                                            )}
                                        </p>
                                    </div>
                                </TooltipContent>
                            </Tooltip>
                        ))}
                    </div>
                </div>
            </div>
            <div className="mt-1 flex pl-[68px]">
                {series.map((point) => (
                    <span
                        key={point.label}
                        className="flex-1 text-center text-xs text-muted-foreground"
                    >
                        {point.label}
                    </span>
                ))}
            </div>
            <div className="mt-1 pl-[68px] text-[10px] text-muted-foreground">
                Income stacks above the zero line, expenses stack below.
            </div>
        </div>
    );
}

function TreemapChart({
    series,
    zMembers,
    currency,
}: {
    series: CashFlowPoint[];
    zMembers: ZMember[];
    currency: string;
}) {
    const incomeTotal = series.reduce(
        (sum, point) => sum + point.income_minor,
        0,
    );
    const expenseTotal = series.reduce(
        (sum, point) => sum + point.expenses_minor,
        0,
    );
    const total = incomeTotal + expenseTotal || 1;

    const columns: {
        type: 'income' | 'expense';
        total: number;
        left: number;
        width: number;
    }[] = [];
    let cursor = 0;

    (['income', 'expense'] as const).forEach((type) => {
        const columnTotal = type === 'income' ? incomeTotal : expenseTotal;

        if (columnTotal <= 0) {
            return;
        }

        const width = (columnTotal / total) * 100;
        columns.push({ type, total: columnTotal, left: cursor, width });
        cursor += width;
    });

    const rects: {
        type: 'income' | 'expense';
        month: string;
        member: string;
        memberIndex: number;
        value: number;
        left: number;
        top: number;
        width: number;
        height: number;
    }[] = [];

    columns.forEach((column) => {
        let top = 0;

        series.forEach((point) => {
            const monthTotal = point.members.reduce(
                (sum, member) => sum + valueOf(point, member.id, column.type),
                0,
            );

            if (monthTotal <= 0) {
                return;
            }

            const height = (monthTotal / column.total) * 100;
            let left = column.left;

            point.members.forEach((member) => {
                const value = valueOf(point, member.id, column.type);

                if (value <= 0) {
                    return;
                }

                const width = (value / monthTotal) * column.width;

                rects.push({
                    type: column.type,
                    month: point.label,
                    member: member.name,
                    memberIndex: rowIndexOf(zMembers, member.id),
                    value,
                    left,
                    top,
                    width,
                    height,
                });

                left += width;
            });

            top += height;
        });
    });

    return (
        <div>
            <div className="flex h-5 overflow-hidden rounded-t-md text-[10px] font-medium">
                {columns.map((column) => (
                    <span
                        key={column.type}
                        className={cn(
                            'flex items-center justify-center text-white/90',
                            column.type === 'income'
                                ? 'bg-emerald-600/70'
                                : 'bg-rose-600/70',
                        )}
                        style={{ width: `${column.width}%` }}
                    >
                        {column.type === 'income' ? 'Income' : 'Expenses'} ·{' '}
                        {formatCompactMoney(column.total, currency)}
                    </span>
                ))}
            </div>
            <div className="relative h-[280px] w-full overflow-hidden rounded-b-md border border-border">
                {rects.map((rect) => (
                    <Tooltip key={`${rect.type}-${rect.month}-${rect.member}`}>
                        <TooltipTrigger asChild>
                            <div
                                tabIndex={0}
                                role="img"
                                aria-label={`${rect.month} ${rect.member} ${rect.type} ${formatMoney(rect.value, currency)}`}
                                className="absolute cursor-pointer overflow-hidden border border-background/30 p-1 transition-all duration-150 hover:z-10 hover:ring-2 hover:ring-ring hover:brightness-110 focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                style={{
                                    left: `${rect.left}%`,
                                    top: `${rect.top}%`,
                                    width: `${rect.width}%`,
                                    height: `${rect.height}%`,
                                    backgroundColor: shadeFor(
                                        rect.type,
                                        rect.memberIndex,
                                    ),
                                    ...patternFor(rect.memberIndex),
                                }}
                            >
                                {rect.width > 10 && rect.height > 9 && (
                                    <span className="flex items-center justify-between gap-2 text-[10px] font-medium text-white drop-shadow-sm">
                                        <span className="truncate">
                                            {rect.member}
                                        </span>
                                        <span className="shrink-0 font-normal text-white/80">
                                            {rect.month} ·{' '}
                                            {formatCompactMoney(
                                                rect.value,
                                                currency,
                                            )}
                                        </span>
                                    </span>
                                )}
                            </div>
                        </TooltipTrigger>
                        <TooltipContent className="min-w-44">
                            <SegmentTooltip
                                month={rect.month}
                                person={rect.member}
                                type={rect.type}
                                amount={rect.value}
                                currency={currency}
                            />
                        </TooltipContent>
                    </Tooltip>
                ))}
                {rects.length === 0 && (
                    <div className="flex h-full items-center justify-center text-xs text-muted-foreground">
                        No cash flow in this period.
                    </div>
                )}
            </div>
            <p className="mt-2 text-[10px] text-muted-foreground">
                Area is the 6-month total: type → month → member. Hover a tile
                for the exact month, person and amount.
            </p>
        </div>
    );
}

export function MemberCashFlowChart({
    series,
    members,
    currency,
}: {
    series: CashFlowPoint[];
    members: MemberOption[];
    currency: string;
}) {
    const [mode, setMode] = useState<ChartMode>('bars');

    const zMembers = useMemo(() => {
        const dataIds = new Set<number>();

        series.forEach((point) => {
            point.members.forEach((member) => dataIds.add(member.id));
        });

        return members
            .filter((member) => dataIds.has(member.value))
            .map((member) => ({
                id: member.value,
                name: member.label,
                index: members.findIndex((row) => row.value === member.value),
            }));
    }, [series, members]);

    const max = Math.max(
        1,
        ...series.map((point) =>
            Math.max(point.income_minor, point.expenses_minor),
        ),
    );
    const ticks = Array.from({ length: 5 }, (_, index) =>
        Math.round((max * index) / 4),
    );

    return (
        <div>
            <div className="mt-4 flex flex-wrap items-start justify-between gap-3">
                <Legend members={zMembers} currency={currency} />
                <div className="flex items-center gap-2">
                    <span className="text-xs text-muted-foreground">View</span>
                    <Select
                        className="h-8 w-auto"
                        value={mode}
                        onChange={(event) =>
                            setMode(event.target.value as ChartMode)
                        }
                    >
                        {modes.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                </div>
            </div>

            <div className="mt-4">
                {mode === 'bars' && (
                    <StackedBars
                        series={series}
                        zMembers={zMembers}
                        max={max}
                        ticks={ticks}
                        currency={currency}
                    />
                )}
                {mode === 'heatmap' && (
                    <HeatmapMatrix
                        series={series}
                        zMembers={zMembers}
                        max={max}
                        currency={currency}
                    />
                )}
                {mode === 'multiples' && (
                    <SmallMultiples
                        series={series}
                        zMembers={zMembers}
                        max={max}
                        currency={currency}
                    />
                )}
                {mode === 'area' && (
                    <StackedAreaChart
                        series={series}
                        zMembers={zMembers}
                        max={max}
                        ticks={ticks}
                        currency={currency}
                    />
                )}
                {mode === 'treemap' && (
                    <TreemapChart
                        series={series}
                        zMembers={zMembers}
                        currency={currency}
                    />
                )}
            </div>
        </div>
    );
}
