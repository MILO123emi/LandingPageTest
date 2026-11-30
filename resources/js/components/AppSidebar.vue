<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CircleHelp, LayoutGrid, Package, Settings2, Tags } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import SiteSwitcher from '@/components/SiteSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import dashboard from '@/actions/App/Http/Controllers/Admin/AdminHomeController';
import { index as categoriesIndex } from '@/routes/admin/categories';
import { index as productsIndex } from '@/routes/admin/products';
import { help } from '@/routes/admin';
import { edit as settingsEdit } from '@/routes/admin/settings';
import type { NavItem } from '@/types';

const page = usePage();

const helpItem: NavItem = { title: 'Ayuda', href: help(), icon: CircleHelp };

const mainNavItems = computed<NavItem[]>(() => {
    const site = page.props.currentSite;

    if (!site) {
        return [{ title: 'Inicio', href: dashboard(), icon: LayoutGrid }, helpItem];
    }

    return [
        { title: 'Inicio', href: site.adminUrl, icon: LayoutGrid },
        { title: 'Productos', href: productsIndex(site.slug), icon: Package },
        { title: 'Categorías', href: categoriesIndex(site.slug), icon: Tags },
        { title: 'Ajustes', href: settingsEdit(site.slug), icon: Settings2 },
        helpItem,
    ];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SiteSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
