import { Link } from '@inertiajs/react';
import { CircleAlert, Sparkles, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { index as aiIndex } from '@/routes/ai';
import { index as aiSettings } from '@/routes/settings/ai';

const STORAGE_KEY = 'ai-setup-warning-dismissed';

export function AiSetupWarning({
    configured,
    canManage,
}: {
    configured: boolean;
    canManage: boolean;
}) {
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (configured) {
            setVisible(false);

            return;
        }

        setVisible(window.localStorage.getItem(STORAGE_KEY) !== 'true');
    }, [configured]);

    if (configured || !visible) {
        return null;
    }

    const dismiss = () => {
        window.localStorage.setItem(STORAGE_KEY, 'true');
        setVisible(false);
    };

    return (
        <div className="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
            <div className="flex items-start gap-3">
                <CircleAlert className="mt-0.5 size-5 shrink-0" />
                <div className="space-y-1">
                    <p className="text-sm font-medium">
                        AI features are optional and not set up yet
                    </p>
                    <p className="text-sm opacity-80">
                        Add a provider connection and route tasks before using
                        the AI assistant. Nothing is sent anywhere until you do.
                    </p>
                </div>
            </div>
            <div className="flex items-center gap-2 sm:shrink-0">
                {canManage ? (
                    <Button size="sm" asChild>
                        <Link href={aiSettings()}>
                            <Sparkles className="size-4" />
                            Set up AI
                        </Link>
                    </Button>
                ) : (
                    <Button size="sm" variant="outline" asChild>
                        <Link href={aiIndex()}>Learn more</Link>
                    </Button>
                )}
                <Button
                    size="icon"
                    variant="ghost"
                    onClick={dismiss}
                    aria-label="Dismiss AI setup warning"
                >
                    <X className="size-4" />
                </Button>
            </div>
        </div>
    );
}
