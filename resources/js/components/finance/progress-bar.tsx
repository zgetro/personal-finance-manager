import { cn } from '@/lib/utils';

export function ProgressBar({
    percent,
    color,
    className,
}: {
    percent: number;
    color?: string;
    className?: string;
}) {
    const clamped = Math.max(0, Math.min(100, percent));
    const tone =
        percent >= 100
            ? 'bg-rose-500'
            : percent >= 80
              ? 'bg-amber-500'
              : 'bg-emerald-500';

    return (
        <div
            className={cn(
                'h-2 w-full overflow-hidden rounded-full bg-muted',
                className,
            )}
            role="progressbar"
            aria-valuenow={clamped}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div
                className={cn(
                    'h-full rounded-full transition-all',
                    color ?? tone,
                )}
                style={{ width: `${clamped}%` }}
            />
        </div>
    );
}
