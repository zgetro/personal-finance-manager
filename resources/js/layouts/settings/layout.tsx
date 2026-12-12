import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as aiIndex } from '@/routes/settings/ai';
import { index as aiRules } from '@/routes/settings/ai/rules';
import { index as aiRouting } from '@/routes/settings/ai/routing';
import { index as aiUsage } from '@/routes/settings/ai/usage';
import { index as apiTokens } from '@/routes/settings/api-tokens';
import { index as backupsIndex } from '@/routes/settings/backups';
import { edit as editHousehold } from '@/routes/settings/household';
import { index as licenseIndex } from '@/routes/settings/license';
import { index as pluginsIndex } from '@/routes/settings/plugins';
import { edit as editPrivacy } from '@/routes/settings/privacy';
import type { NavItem } from '@/types';

const baseSidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
    {
        title: 'Household',
        href: editHousehold(),
        icon: null,
    },
    {
        title: 'Plugins',
        href: pluginsIndex(),
        icon: null,
    },
    {
        title: 'License',
        href: licenseIndex(),
        icon: null,
    },
    {
        title: 'Privacy',
        href: editPrivacy(),
        icon: null,
    },
    {
        title: 'API tokens',
        href: apiTokens(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { ai, pluginState } = usePage<{
        ai: {
            can_manage: boolean;
            can_review: boolean;
            can_view_usage: boolean;
        };
        pluginState?: {
            backups?: {
                enabled?: boolean;
                manage?: boolean;
            };
        };
    }>().props;

    const sidebarNavItems: NavItem[] = [
        ...baseSidebarNavItems,
        ...(pluginState?.backups?.enabled && pluginState.backups.manage
            ? [{ title: 'Backups', href: backupsIndex(), icon: null }]
            : []),
        ...(ai.can_manage
            ? [
                  { title: 'AI Integrations', href: aiIndex(), icon: null },
                  { title: 'AI Routing', href: aiRouting(), icon: null },
              ]
            : []),
        ...(ai.can_view_usage
            ? [{ title: 'AI Usage', href: aiUsage(), icon: null }]
            : []),
        ...(ai.can_review
            ? [{ title: 'AI Rules', href: aiRules(), icon: null }]
            : []),
    ];

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Settings"
                    >
                        {sidebarNavItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
