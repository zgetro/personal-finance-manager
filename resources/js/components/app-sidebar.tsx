import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BarChart3,
    KeyRound,
    Landmark,
    LayoutGrid,
    LineChart,
    PiggyBank,
    Puzzle,
    Settings,
    Sparkles,
    Tags,
    Target,
    UploadCloud,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { index as accountsIndex } from '@/routes/accounts';
import { index as aiIndex } from '@/routes/ai';
import {
    all as assetsAll,
    create as assetsCreate,
    index as assetsIndex,
} from '@/routes/assets';
import { index as budgetsIndex } from '@/routes/budgets';
import { index as categoriesIndex } from '@/routes/categories';
import { dashboard } from '@/routes';
import { index as goalsIndex } from '@/routes/goals';
import { index as importsIndex } from '@/routes/imports';
import { index as investmentsIndex } from '@/routes/investments';
import { index as reportsIndex } from '@/routes/reports';
import { edit as householdSettings } from '@/routes/settings/household';
import { index as licenseIndex } from '@/routes/settings/license';
import { index as pluginsIndex } from '@/routes/settings/plugins';
import { index as transactionsIndex } from '@/routes/transactions';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Accounts',
        href: accountsIndex(),
        icon: Wallet,
    },
    {
        title: 'Transactions',
        href: transactionsIndex(),
        icon: ArrowLeftRight,
    },
    {
        title: 'Imports',
        href: importsIndex(),
        icon: UploadCloud,
    },
    {
        title: 'Categories',
        href: categoriesIndex(),
        icon: Tags,
    },
    {
        title: 'Budgets',
        href: budgetsIndex(),
        icon: PiggyBank,
    },
    {
        title: 'Goals',
        href: goalsIndex(),
        icon: Target,
    },
    {
        title: 'Investments',
        href: investmentsIndex(),
        icon: LineChart,
    },
    {
        title: 'Assets',
        href: assetsIndex(),
        icon: Landmark,
        children: [
            {
                title: 'Overview',
                href: assetsIndex(),
            },
            {
                title: 'All assets',
                href: assetsAll(),
            },
            {
                title: 'Add asset',
                href: assetsCreate(),
            },
        ],
    },
    {
        title: 'Reports',
        href: reportsIndex(),
        icon: BarChart3,
    },
    {
        title: 'AI Assistant',
        href: aiIndex(),
        icon: Sparkles,
    },
    {
        title: 'Plugins',
        href: pluginsIndex(),
        icon: Puzzle,
    },
    {
        title: 'License',
        href: licenseIndex(),
        icon: KeyRound,
    },
    {
        title: 'Settings',
        href: householdSettings(),
        icon: Settings,
    },
];

export function AppSidebar() {
    const { props } = usePage<{
        pluginState?: { assets?: { enabled?: boolean } };
    }>();

    const assetsEnabled = Boolean(props.pluginState?.assets?.enabled);
    const navItems = assetsEnabled
        ? mainNavItems
        : mainNavItems.filter((item) => item.title !== 'Assets');

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
