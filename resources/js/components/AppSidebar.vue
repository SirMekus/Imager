<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    ChartColumn,
    FolderGit2,
    History,
    Images,
    Paintbrush,
    ScrollText,
    SquareTerminal,
    Wallet,
} from '@/icons';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { formatMoney } from '@/lib/money';
import { report } from '@/routes/admin';
import { index as allGenerations } from '@/routes/admin/generations';
import { index as credits } from '@/routes/credits';
import { create, index } from '@/routes/generations';
import type { NavItem } from '@/types';

const page = usePage();

const isAdmin = computed(() => page.props.auth.can?.viewAdminReport === true);

// Admins get the report and the console; everyone else gets the image app.
const mainNavItems = computed<NavItem[]>(() =>
    isAdmin.value
        ? [
              { title: 'Admin report', href: report(), icon: ChartColumn },
              ...(page.props.auth.can?.viewAllGenerations
                  ? [
                        {
                            title: 'All generations',
                            href: allGenerations(),
                            icon: Images,
                        },
                    ]
                  : []),
              ...(page.props.consoleUrl
                  ? [
                        {
                            title: 'Console',
                            href: page.props.consoleUrl,
                            icon: SquareTerminal,
                            external: true,
                        },
                    ]
                  : []),
              ...(page.props.logViewerUrl
                  ? [
                        {
                            title: 'Log viewer',
                            href: page.props.logViewerUrl,
                            icon: ScrollText,
                            external: true,
                        },
                    ]
                  : []),
          ]
        : [
              { title: 'Generate', href: create(), icon: Paintbrush },
              { title: 'History', href: index(), icon: History },
              { title: 'Credits', href: credits(), icon: Wallet },
          ],
);

const available = computed(() => {
    const c = page.props.credits;

    return c ? formatMoney(c.available, c.currency) : null;
});

const footerNavItems: NavItem[] = [
    {
        title: 'My Portfolio',
        href: 'https://emmy-boy.vercel.app/',
        icon: FolderGit2,
    },
    {
        title: 'My Github',
        href: 'https://github.com/SirMekus',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="isAdmin ? report() : create()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
            <Link
                v-if="available !== null"
                :href="credits()"
                class="mx-4 mt-2 rounded-lg border px-3 py-2 text-sm transition-colors group-data-[collapsible=icon]:hidden hover:bg-sidebar-accent"
                data-test="sidebar-credits"
            >
                <div class="text-xs text-muted-foreground">
                    Available credits
                </div>
                <div class="font-semibold tabular-nums">{{ available }}</div>
            </Link>
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
