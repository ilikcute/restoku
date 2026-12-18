<template>
    <aside
        :class="[
            'flex flex-col transition-all duration-300 shrink-0 h-full overflow-hidden z-30',
            layoutTheme.sidebar.aside,
            modelValue ? 'fixed inset-y-0 left-0 z-50 flex w-64 shadow-2xl' : 'hidden lg:flex',
            isCollapsed ? 'lg:w-20' : 'lg:w-64',
        ]"
    >
        <!-- Logo Section -->
        <div
            :class="[
                'flex h-16 shrink-0 items-center',
                layoutTheme.sidebar.header,
                isCollapsed ? 'justify-center px-2' : 'justify-between px-4',
            ]"
        >
            <div
                v-if="!isCollapsed"
                class="flex items-center gap-3 overflow-hidden"
            >
                <div
                    :class="[
                        'w-9 h-9 rounded-xl flex items-center justify-center shrink-0',
                        layoutTheme.sidebar.brandBadge
                    ]"
                >
                    <img
                        v-if="tenant.logo_url"
                        :src="tenant.logo_url"
                        alt="Logo"
                        class="w-7 h-7 object-contain rounded-lg"
                    />
                    <span
                        v-else
                        class="text-white font-black text-sm leading-none"
                    >
                        {{ (tenant.name || "R").charAt(0).toUpperCase() }}
                    </span>
                </div>
                <span
                    :class="[
                        'text-base leading-tight truncate',
                        layoutTheme.sidebar.brandText
                    ]"
                >
                    {{ tenant.name || "Restoku" }}
                </span>
            </div>

            <!-- Sidebar Toggle Button (Always accessible to collapse or expand) -->
            <button
                @click="toggleSidebar"
                :class="[
                    layoutTheme.sidebar.toggleBtn,
                    isCollapsed ? 'w-10 h-10 mx-auto' : 'w-8 h-8',
                ]"
                :title="isCollapsed ? 'Perbesar Menu' : 'Perkecil Menu'"
            >
                <i class="pi pi-bars text-sm"></i>
            </button>
        </div>

        <!-- Navigation Section -->
        <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1 dark-nav-scrollbar">
            <div v-for="(section, sIdx) in visibleSections" :key="section.label">
                <!-- Section Divider / Header (only 3 clean domain sections) -->
                <p
                    v-if="!isCollapsed"
                    :class="[
                        'px-3 pb-1.5',
                        sIdx === 0 ? 'pt-0.5' : 'pt-4',
                        layoutTheme.sidebar.groupLabel,
                    ]"
                >
                    {{ $t(section.label) }}
                </p>
                <div
                    v-else-if="sIdx > 0"
                    class="py-2 flex justify-center"
                >
                    <div :class="['h-px w-8', layoutTheme.sidebar.groupDivider]"></div>
                </div>

                <div class="space-y-0.5">
                    <div v-for="entry in section.entries" :key="entry.key">
                        <!-- Direct Link (Dashboard & 1-Click Open POS) -->
                        <router-link
                            v-if="entry.direct"
                            :to="entry.to"
                            :class="[
                                'flex items-center gap-3 py-2.5 text-sm font-semibold transition-all duration-200 group relative',
                                isCollapsed
                                    ? 'justify-center px-0 mx-auto w-10 h-10'
                                    : 'px-3',
                                isLinkActive(entry.to)
                                    ? layoutTheme.sidebar.linkActive
                                    : entry.highlight
                                      ? 'bg-orange-500/15 text-orange-300 border border-orange-500/30 hover:bg-orange-500 hover:text-white rounded-xl'
                                      : layoutTheme.sidebar.link,
                            ]"
                            @click="$emit('update:modelValue', false)"
                        >
                            <i :class="[entry.icon, 'text-base shrink-0']" />
                            <span v-if="!isCollapsed" class="whitespace-nowrap flex-1">{{
                                $t(entry.label)
                            }}</span>
                            <i
                                v-if="!isCollapsed && entry.highlight"
                                class="pi pi-arrow-up-right text-xs opacity-80"
                            />

                            <!-- Tooltip collapsed -->
                            <div
                                v-if="isCollapsed"
                                class="absolute left-full ml-3 px-2.5 py-1.5 bg-slate-800 text-white text-xs font-semibold rounded-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all whitespace-nowrap z-50 pointer-events-none"
                            >
                                {{ $t(entry.label) }}
                            </div>
                        </router-link>

                        <!-- Accordion Group -->
                        <template v-else>
                            <button
                                type="button"
                                @click="toggleGroup(entry.key)"
                                :class="[
                                    'w-full flex items-center gap-3 py-2.5 text-sm font-semibold transition-all duration-200 group relative',
                                    isCollapsed
                                        ? 'justify-center px-0 mx-auto w-10 h-10'
                                        : 'px-3 justify-between',
                                    isGroupOpen(entry.key)
                                        ? layoutTheme.sidebar.groupToggleOpen
                                        : layoutTheme.sidebar.groupToggle,
                                ]"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <i
                                        :class="[
                                            entry.icon || 'pi pi-folder',
                                            'text-base shrink-0',
                                        ]"
                                    ></i>
                                    <span v-if="!isCollapsed" class="truncate">{{
                                        $t(entry.label)
                                    }}</span>
                                </div>
                                <i
                                    v-if="!isCollapsed"
                                    :class="[
                                        'pi pi-chevron-down text-[10px] transition-transform duration-200 shrink-0',
                                        isGroupOpen(entry.key) ? 'rotate-180' : '',
                                    ]"
                                ></i>

                                <!-- Tooltip collapsed -->
                                <div
                                    v-if="isCollapsed"
                                    class="absolute left-full ml-3 px-2.5 py-1.5 bg-slate-800 text-white text-xs font-semibold rounded-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all whitespace-nowrap z-50 pointer-events-none"
                                >
                                    {{ $t(entry.label) }}
                                </div>
                            </button>

                            <!-- Submenu Items -->
                            <div
                                v-if="isGroupOpen(entry.key)"
                                :class="['space-y-0.5 mt-0.5', !isCollapsed ? 'pl-3' : '']"
                            >
                                <component
                                    :is="item.external ? 'a' : 'router-link'"
                                    v-for="item in entry.items"
                                    :key="item.to"
                                    :to="item.external ? undefined : item.to"
                                    :href="item.external ? item.to : undefined"
                                    :target="item.external ? '_blank' : undefined"
                                    :rel="item.external ? 'noopener noreferrer' : undefined"
                                    :class="[
                                        'flex items-center gap-3 py-2 text-sm font-medium transition-all duration-200 group relative',
                                        isCollapsed
                                            ? 'justify-center px-0 w-10 h-10 mx-auto'
                                            : 'px-3',
                                        !item.external && isLinkActive(item.to)
                                            ? layoutTheme.sidebar.linkActive
                                            : layoutTheme.sidebar.link,
                                    ]"
                                    @click="
                                        item.external
                                            ? null
                                            : $emit('update:modelValue', false)
                                    "
                                >
                                    <i :class="[item.icon, 'text-sm shrink-0']" />
                                    <span v-if="!isCollapsed" class="truncate flex-1">{{
                                        $t(item.label)
                                    }}</span>
                                    <i
                                        v-if="!isCollapsed && item.external"
                                        class="pi pi-external-link text-[10px] opacity-60 shrink-0"
                                    />

                                    <!-- Tooltip for collapsed state -->
                                    <div
                                        v-if="isCollapsed"
                                        class="absolute left-full ml-3 px-2.5 py-1.5 bg-slate-800 text-white text-xs font-semibold rounded-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all whitespace-nowrap z-50 pointer-events-none"
                                    >
                                        {{ $t(item.label) }}
                                    </div>
                                </component>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Footer: User Card -->
        <div :class="['shrink-0 p-3', layoutTheme.sidebar.footer]">
            <button
                v-if="!isCollapsed"
                type="button"
                @click="toggleUserMenu"
                :class="['w-full flex items-center gap-3 p-2 text-left transition-colors cursor-pointer', layoutTheme.sidebar.footerCard]"
            >
                <img
                    v-if="authStore.user?.attributes?.avatar_url"
                    :src="authStore.user.attributes.avatar_url"
                    alt="User"
                    class="w-9 h-9 rounded-full object-cover border-2 border-orange-500/40 shrink-0"
                />
                <div
                    v-else
                    class="w-9 h-9 rounded-full bg-orange-500 text-white font-bold text-xs flex items-center justify-center border-2 border-orange-400/40 shrink-0"
                >
                    {{ userInitials }}
                </div>
                <div class="flex-1 overflow-hidden">
                    <p
                        :class="[
                            'text-sm truncate leading-tight',
                            layoutTheme.sidebar.footerName
                        ]"
                    >
                        {{ authStore.user?.attributes?.name || "Admin" }}
                    </p>
                    <p
                        :class="[
                            'text-[11px] capitalize leading-tight',
                            layoutTheme.sidebar.footerRole
                        ]"
                    >
                        {{
                            authStore.user?.attributes?.role || "Administrator"
                        }}
                    </p>
                </div>
                <span :class="['p-1 transition-colors', layoutTheme.sidebar.footerMenuBtn]">
                    <i class="pi pi-ellipsis-v text-sm"></i>
                </span>
            </button>
            <div v-else class="flex justify-center">
                <img
                    v-if="authStore.user?.attributes?.avatar_url"
                    :src="authStore.user.attributes.avatar_url"
                    alt="User"
                    class="w-9 h-9 rounded-full object-cover border-2 border-orange-500/40 cursor-pointer"
                    @click="toggleUserMenu"
                />
                <button
                    v-else
                    type="button"
                    class="w-9 h-9 rounded-full bg-orange-500 text-white font-bold text-xs flex items-center justify-center border-2 border-orange-400/40 cursor-pointer"
                    @click="toggleUserMenu"
                >
                    {{ userInitials }}
                </button>
            </div>
            <Menu
                ref="userMenu"
                :model="userMenuItems"
                popup
                class="!rounded-xl !shadow-xl !border-slate-200 !bg-white"
            />
        </div>
    </aside>
</template>

<script setup>
import { computed, ref, onMounted, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { useI18n } from "vue-i18n";
import { layoutTheme } from "./layoutTheme";
import Menu from "primevue/menu";

defineProps({
    modelValue: { type: Boolean, default: false },
});

const emit = defineEmits(["update:modelValue"]);

const route = useRoute();
const router = useRouter();
const { t: $t } = useI18n();
const authStore = useAuthStore();
const permissions = computed(
    () => authStore.user?.attributes?.permissions || [],
);
const tenant = computed(
    () => authStore.user?.relationships?.tenant?.data?.attributes || {},
);
const tenantId = computed(
    () => authStore.user?.relationships?.tenant?.data?.id || null,
);
const userInitials = computed(() => {
    const name = (authStore.user?.attributes?.name || "Admin").trim();
    const parts = name.split(/\s+/);
    return (parts[0]?.[0] || "A").toUpperCase() + (parts[1]?.[0] || "").toUpperCase();
});
const isCollapsed = ref(false);

// State for open groups
const openGroups = ref(new Set());
const userMenu = ref();

const hasPermission = (required) => {
    if (!required) return true;
    if (Array.isArray(required)) {
        return required.some((perm) => permissions.value.includes(perm));
    }
    return permissions.value.includes(required);
};

const isLinkActive = (to) =>
    route.path === to || route.path.startsWith(to + "/");

const userMenuItems = computed(() => [
    {
        label: $t("user_menu.profile"),
        icon: "pi pi-user",
        command: () => {
            router.push("/settings/profile");
            emit("update:modelValue", false);
        },
        visible: hasPermission("view-profile"),
    },
    {
        label: $t("user_menu.users"),
        icon: "pi pi-users",
        command: () => {
            router.push("/settings/users");
            emit("update:modelValue", false);
        },
        visible: hasPermission("manage-users"),
    },
    { separator: true },
    {
        label: $t("user_menu.logout"),
        icon: "pi pi-sign-out",
        command: async () => {
            await authStore.logout();
            router.push("/login");
        },
    },
]);

const toggleUserMenu = (event) => {
    userMenu.value?.toggle(event);
};

const toggleSidebar = () => {
    isCollapsed.value = !isCollapsed.value;
    if (isCollapsed.value) {
        openGroups.value.clear();
    } else {
        autoExpandActiveGroup();
    }
};

const toggleGroup = (key) => {
    if (isCollapsed.value) {
        isCollapsed.value = false;
    }

    if (openGroups.value.has(key)) {
        openGroups.value.delete(key);
    } else {
        openGroups.value.add(key);
    }
};

const isGroupOpen = (key) => openGroups.value.has(key);

// Task-centric menu order: daily cashier operations first, setup & system last
const menuSections = computed(() => [
    {
        label: "common.sec_operations",
        entries: [
            {
                key: "dashboard",
                direct: true,
                to: "/dashboard",
                icon: "pi pi-th-large",
                label: "common.overview",
                permission: "view-dashboard",
            },
            {
                key: "pos",
                direct: true,
                highlight: true,
                to: "/sales/pos",
                icon: "pi pi-desktop",
                label: "sidebar.open_pos",
                permission: "view-pos",
            },
            {
                key: "sales",
                icon: "pi pi-shopping-cart",
                label: "common.sales",
                items: [
                    {
                        to: "/sales/shifts",
                        icon: "pi pi-clock",
                        label: "sidebar.shift_manager",
                        permission: "view-shifts",
                    },
                    {
                        to: "/sales/orders",
                        icon: "pi pi-list",
                        label: "sidebar.orders",
                        permission: "view-orders",
                    },
                    {
                        to: "/sales/returns",
                        icon: "pi pi-replay",
                        label: "sidebar.sales_returns",
                        permission: "view-sales-returns",
                    },
                    {
                        to: "/settings/promotions",
                        icon: "pi pi-megaphone",
                        label: "sidebar.promotions",
                        permission: "view-promotions",
                    },
                    {
                        to: "/sales/import",
                        icon: "pi pi-upload",
                        label: "sidebar.import_transactions",
                        permission: ["create-orders", "create-order"],
                    },
                    ...(tenantId.value
                        ? [
                              {
                                  to: `/menu?tenant_id=${tenantId.value}`,
                                  icon: "pi pi-qrcode",
                                  label: "sidebar.digital_menu",
                                  external: true,
                                  permission: ["view-pos", "view-orders", "view-products"],
                              },
                          ]
                        : []),
                ],
            },
            {
                key: "catalog",
                icon: "pi pi-box",
                label: "common.catalog",
                items: [
                    {
                        to: "/master/products",
                        icon: "pi pi-box",
                        label: "sidebar.products",
                        permission: "view-products",
                    },
                    {
                        to: "/master/categories",
                        icon: "pi pi-tags",
                        label: "sidebar.categories",
                        permission: "view-categories",
                    },
                    {
                        to: "/master/units",
                        icon: "pi pi-sliders-h",
                        label: "sidebar.units",
                        permission: "view-units",
                    },
                    {
                        to: "/master/customers",
                        icon: "pi pi-user",
                        label: "sidebar.customers",
                        permission: "view-customers",
                    },
                    {
                        to: "/master/suppliers",
                        icon: "pi pi-truck",
                        label: "sidebar.suppliers",
                        permission: "view-suppliers",
                    },
                ],
            },
        ],
    },
    {
        label: "common.sec_stock_finance",
        entries: [
            {
                key: "inventory_purchasing",
                icon: "pi pi-warehouse",
                label: "common.inventory_purchasing",
                items: [
                    {
                        to: "/inventory/stocks",
                        icon: "pi pi-warehouse",
                        label: "sidebar.stock_levels",
                        permission: "view-stocks",
                    },
                    {
                        to: "/inventory/alerts",
                        icon: "pi pi-bell",
                        label: "sidebar.alerts",
                        permission: "view-inventory-alerts",
                    },
                    {
                        to: "/purchasing/purchases",
                        icon: "pi pi-shopping-bag",
                        label: "sidebar.purchases",
                        permission: "view-purchases",
                    },
                    {
                        to: "/purchasing/procurement",
                        icon: "pi pi-search-plus",
                        label: "sidebar.procurement",
                        permission: "view-procurement",
                    },
                    {
                        to: "/purchasing/returns",
                        icon: "pi pi-replay",
                        label: "sidebar.purchase_returns",
                        permission: "view-purchase-returns",
                    },
                    {
                        to: "/inventory/movements",
                        icon: "pi pi-sync",
                        label: "sidebar.movements",
                        permission: "view-stock-movements",
                    },
                    {
                        to: "/inventory/adjustments",
                        icon: "pi pi-pencil",
                        label: "sidebar.adjustments",
                        permission: "view-stock-adjustments",
                    },
                ],
            },
            {
                key: "finance",
                icon: "pi pi-wallet",
                label: "common.finance",
                items: [
                    {
                        to: "/finance/closings",
                        icon: "pi pi-check-circle",
                        label: "sidebar.daily_closings",
                        permission: "view-closings",
                    },
                    {
                        to: "/finance/transactions",
                        icon: "pi pi-money-bill",
                        label: "sidebar.transactions",
                        permission: "view-transactions",
                    },
                    {
                        to: "/finance/accounts",
                        icon: "pi pi-wallet",
                        label: "sidebar.accounts",
                        permission: "view-accounts",
                    },
                ],
            },
        ],
    },
    {
        label: "common.sec_reports_system",
        entries: [
            {
                key: "reports",
                icon: "pi pi-chart-bar",
                label: "common.reports",
                items: [
                    {
                        to: "/reports/recap",
                        icon: "pi pi-chart-bar",
                        label: "sidebar.recap",
                        permission: "view-reports",
                    },
                    {
                        to: "/reports/sales",
                        icon: "pi pi-list",
                        label: "sidebar.sales_report",
                        permission: "view-report-sales",
                    },
                    {
                        to: "/reports/purchases",
                        icon: "pi pi-shopping-bag",
                        label: "sidebar.purchase_report",
                        permission: "view-report-purchases",
                    },
                    {
                        to: "/reports/sales-returns",
                        icon: "pi pi-replay",
                        label: "sidebar.sales_return_report",
                        permission: "view-report-returns",
                    },
                    {
                        to: "/reports/purchase-returns",
                        icon: "pi pi-replay",
                        label: "sidebar.purchase_return_report",
                        permission: "view-report-returns",
                    },
                    {
                        to: "/reports/tax",
                        icon: "pi pi-percentage",
                        label: "sidebar.tax_report",
                        permission: "view-report-tax",
                    },
                    {
                        to: "/reports/reconciliation",
                        icon: "pi pi-sync",
                        label: "sidebar.dpkad_reconciliation",
                        permission: "sync-dpkad",
                    },
                ],
            },
            {
                key: "settings",
                icon: "pi pi-cog",
                label: "common.settings",
                items: [
                    {
                        to: "/settings/tenant",
                        icon: "pi pi-building",
                        label: "common.business_profile",
                        permission: "view-business-profile",
                    },
                    {
                        to: "/settings/printer",
                        icon: "pi pi-print",
                        label: "sidebar.printer_settings",
                        permission: "view-business-profile",
                    },
                    {
                        to: "/settings/users",
                        icon: "pi pi-users",
                        label: "sidebar.users",
                        permission: "manage-users",
                    },
                    {
                        to: "/settings/roles",
                        icon: "pi pi-lock",
                        label: "settings.roles",
                        permission: "manage-roles",
                    },
                    {
                        to: "/reports/audit-logs",
                        icon: "pi pi-history",
                        label: "sidebar.audit_trail",
                        permission: "view-audit-logs",
                    },
                    {
                        to: "/settings/database",
                        icon: "pi pi-database",
                        label: "sidebar.database",
                        permission: "manage-tenant-settings",
                    },
                ],
            },
        ],
    },
]);

// Groups show whenever at least one child item is permitted (no blocking parent permission)
const visibleSections = computed(() =>
    menuSections.value
        .map((section) => ({
            ...section,
            entries: section.entries
                .map((entry) => {
                    if (entry.direct) {
                        return hasPermission(entry.permission) ? entry : null;
                    }
                    const items = entry.items.filter((item) =>
                        hasPermission(item.permission),
                    );
                    return items.length > 0 ? { ...entry, items } : null;
                })
                .filter(Boolean),
        }))
        .filter((section) => section.entries.length > 0),
);

const autoExpandActiveGroup = () => {
    const currentPath = route.path;
    visibleSections.value.forEach((section) => {
        section.entries.forEach((entry) => {
            if (
                !entry.direct &&
                entry.items.some(
                    (item) => !item.external && isLinkActive(item.to),
                )
            ) {
                openGroups.value.add(entry.key);
            }
        });
    });
};

onMounted(() => {
    autoExpandActiveGroup();
});

watch(
    () => route.path,
    () => {
        if (!isCollapsed.value) {
            autoExpandActiveGroup();
        }
    },
);
</script>
