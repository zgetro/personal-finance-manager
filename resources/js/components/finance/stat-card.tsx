import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'default',
    className,
}: {
    label: string;
    value: string;
    hint?: ReactNode;
    icon?: LucideIcon;
    tone?: 'default' | 'positive' | 'negative' | 'warning' | 'accent';
    className?: string;
}) {
    const tones = {
        default: 'bg-muted text-foreground',
        positive:
            'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
        negative:
            'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
        warning:
            'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
        accent: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300',
    } as const;

    return (
        <div
            className={cn(
                'flex flex-col gap-3 rounded-xl border bg-card p-5 shadow-sm',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium text-muted-foreground">
                    {label}
                </p>
                {Icon && (
                    <span
                        className={cn(
                            'flex size-9 items-center justify-center rounded-lg',
                            tones[tone],
                        )}
                    >
                        <Icon className="size-4" />
                    </span>
                )}
            </div>
            <div>
                <p className="text-2xl font-semibold tracking-tight tabular-nums">
                    {value}
                </p>
                {hint && (
                    <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
        </div>
    );
}
