<template>
  <div class="space-y-5">
    <!-- Operational Command Bar -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-xs px-4 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2.5">
        <router-link
          v-if="canViewShifts"
          to="/sales/shifts"
          class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors"
          :class="shiftStore.activeShift
            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
            : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'"
        >
          <span
            class="w-2 h-2 rounded-full"
            :class="shiftStore.activeShift ? 'bg-emerald-500' : 'bg-amber-500'"
          ></span>
          <span>
            {{ shiftStore.activeShift ? 'Shift Kasir Aktif' : 'Shift Belum Dibuka' }}
          </span>
          <i class="pi pi-angle-right text-[11px] opacity-70"></i>
        </router-link>

        <router-link
          v-if="dashboardStore.lowStockCount > 0 && canViewInventory"
          to="/inventory/stocks"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 transition-colors tabular-nums"
        >
          <i class="pi pi-exclamation-triangle text-[11px]"></i>
          <span>{{ dashboardStore.lowStockCount }} produk stok menipis</span>
        </router-link>

        <span
          v-if="dashboardStore.expensesToday > 0"
          class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-50 text-slate-600 border border-slate-200/80 tabular-nums"
        >
          <i class="pi pi-arrow-up-right text-rose-500 text-[11px]"></i>
          Pengeluaran hari ini: <strong class="text-slate-800">Rp {{ money(dashboardStore.expensesToday) }}</strong>
        </span>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <AppButton
          v-if="canViewPos"
          label="Buka POS"
          icon="pi pi-desktop"
          @click="router.push('/sales/pos')"
        />
        <Button
          v-if="canViewShifts"
          label="Shift Kasir"
          icon="pi pi-clock"
          severity="secondary"
          outlined
          size="small"
          class="!rounded-lg"
          @click="router.push('/sales/shifts')"
        />
        <Button
          v-if="canViewProducts"
          label="Produk"
          icon="pi pi-box"
          severity="secondary"
          outlined
          size="small"
          class="!rounded-lg"
          @click="router.push('/master/products')"
        />
        <Button
          icon="pi pi-refresh"
          severity="secondary"
          outlined
          size="small"
          class="!rounded-lg"
          :loading="dashboardStore.loading"
          v-tooltip.bottom="'Muat Ulang'"
          @click="refreshDashboard"
        />
      </div>
    </div>

    <!-- KPI Grid -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <MetricCard
        v-for="card in cards"
        :key="card.label"
        :title="$t(card.label)"
        :value="card.value"
        :subtitle="card.subtitle"
        :icon="card.icon"
        :color="card.colorKey"
        :trend="card.trend"
        :percent="card.percent"
        :trendText="$t('dashboard.vs_last_day')"
      />
    </div>

    <!-- Middle Section: Chart & Trending Menu side by side -->
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
      <div class="xl:col-span-2">
        <Card class="!bg-white !rounded-xl h-full">
          <template #title>
            <div class="flex items-center justify-between text-slate-800 px-1 pt-1">
              <div>
                <div class="font-bold text-base text-slate-900">{{ $t('dashboard.sales_revenue') }}</div>
                <div class="text-xs text-slate-400 font-normal">Tren pendapatan 7 hari terakhir</div>
              </div>
              <router-link
                v-if="canViewReports"
                to="/reports/recap"
                class="text-xs font-semibold text-orange-600 hover:text-orange-700 hover:underline"
              >
                Lihat Laporan
              </router-link>
            </div>
          </template>
          <template #content>
            <div class="h-64">
              <Chart type="bar" :data="chartData" :options="chartOptions" class="h-full" />
            </div>
          </template>
        </Card>
      </div>

      <div class="xl:col-span-1">
        <Card class="!bg-white !rounded-xl h-full flex flex-col">
          <template #title>
            <div class="flex items-center justify-between text-slate-800 px-1 pt-1">
              <div>
                <div class="font-bold text-base text-slate-900">{{ $t('dashboard.trending_menu') }}</div>
                <div class="text-xs text-slate-400 font-normal">{{ $t('dashboard.most_selling') }}</div>
              </div>
            </div>
          </template>
          <template #content>
            <div class="pt-1 overflow-y-auto h-64 pr-1 app-scrollbar">
              <div v-if="!dashboardStore.trendingProducts.length" class="flex flex-col items-center justify-center h-full text-slate-400">
                <i class="pi pi-inbox text-3xl mb-2 opacity-50"></i>
                <p class="text-xs font-medium">{{ $t('common.no_data') }}</p>
              </div>
              <div v-for="(menu, i) in dashboardStore.trendingProducts" :key="i"
                class="flex items-center gap-3 py-2.5 border-b border-slate-100 last:border-0">
                <div class="relative shrink-0">
                  <img v-if="menu.image" :src="menu.image" :alt="menu.name" class="w-12 h-12 object-cover rounded-lg border border-slate-100" />
                  <div v-else class="w-12 h-12 rounded-lg bg-slate-100 border border-slate-200/70 flex items-center justify-center text-slate-400">
                    <i class="pi pi-image text-base"></i>
                  </div>
                  <span class="absolute -top-1.5 -left-1.5 w-5 h-5 rounded-full text-[10px] font-bold flex items-center justify-center tabular-nums"
                    :class="i === 0 ? 'bg-orange-500 text-white' : 'bg-slate-800 text-white'">
                    {{ i + 1 }}
                  </span>
                </div>
                <div class="flex-1 min-w-0">
                  <div class="flex justify-between items-start gap-2">
                    <h4 class="font-semibold text-slate-800 text-sm truncate">{{ menu.name }}</h4>
                    <span class="font-bold text-orange-600 text-xs whitespace-nowrap tabular-nums">Rp {{ money(menu.price) }}</span>
                  </div>
                  <div class="flex items-center justify-between mt-1 text-xs text-slate-500">
                    <span class="truncate">{{ menu.category }}</span>
                    <span class="font-semibold text-slate-600 tabular-nums shrink-0 ml-2">
                      {{ menu.orders }} {{ $t('dashboard.sold') }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </Card>
      </div>
    </div>

    <!-- Bottom Section: Live Order Table full width -->
    <Card class="!bg-white !rounded-xl">
      <template #title>
        <div class="flex items-center justify-between text-slate-800 px-1 pt-1">
          <div class="font-bold text-base text-slate-900 flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            {{ $t('dashboard.live_order') }}
          </div>
          <router-link
            v-if="canViewOrders"
            to="/sales/orders"
            class="text-xs font-semibold text-orange-600 hover:text-orange-700 hover:underline"
          >
            Semua Pesanan
          </router-link>
        </div>
      </template>
      <template #content>
        <AppDataTable :value="dashboardStore.recentOrders" :loading="dashboardStore.loading" :paginator="false"
          compact flat>
          <Column field="order_number" :header="$t('dashboard.order_id')">
            <template #body="{ data }"><span class="font-semibold text-slate-800 font-mono">{{ data.order_number }}</span></template>
          </Column>
          <Column :header="$t('common.status')">
            <template #body="{ data }">
              <StatusBadge :status="data.status || 'pending'" :label="$t(`common.${data.status}`)" />
            </template>
          </Column>
          <Column :header="$t('checkout.customer')">
            <template #body="{ data }">
              <span class="text-xs font-medium text-slate-600">{{ data.customer_name || $t('dashboard.walking_customer') }}</span>
            </template>
          </Column>
          <Column field="total_amount" :header="$t('dashboard.amount')" class="text-right">
            <template #body="{ data }"><span class="font-bold text-slate-900 tabular-nums">Rp {{ money(data.total_amount) }}</span></template>
          </Column>
          <Column :header="$t('dashboard.details')" class="w-24 text-right">
            <template #body="{ data }">
              <Button :label="$t('dashboard.details')" text size="small" class="!text-orange-600 hover:!text-orange-700 !px-2 !py-1"
                @click="router.push('/sales/orders/' + data.id)" />
            </template>
          </Column>
        </AppDataTable>
      </template>
    </Card>
  </div>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import AppDataTable from '@/components/AppDataTable.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import MetricCard from '@/components/ui/MetricCard.vue';
import { money } from '@/utils/formatters';
import { useRouter } from 'vue-router';
import { useDashboardStore } from '@/stores/dashboard';
import { useShiftStore } from '@/stores/shift';
import { useAuthStore } from '@/stores/auth';
import { useI18n } from 'vue-i18n';
import Card from 'primevue/card';
import Chart from 'primevue/chart';
import Button from 'primevue/button';
import Column from 'primevue/column';

const router = useRouter();
const dashboardStore = useDashboardStore();
const shiftStore = useShiftStore();
const authStore = useAuthStore();
const { t: $t } = useI18n();

const permissions = computed(() => authStore.user?.attributes?.permissions || []);
const canViewPos = computed(() => permissions.value.includes('view-pos'));
const canViewShifts = computed(() => permissions.value.includes('view-shifts'));
const canViewProducts = computed(() => permissions.value.includes('view-products'));
const canViewInventory = computed(() => permissions.value.includes('view-inventory'));
const canViewOrders = computed(() => permissions.value.includes('view-orders'));
const canViewReports = computed(() => permissions.value.includes('view-reports'));

const cards = computed(() => {
  const calcTrend = (today, yesterday) => {
    if (!yesterday || yesterday === 0) return { trend: 'up', percent: today > 0 ? 100 : 0 };
    const diff = ((today - yesterday) / yesterday) * 100;
    return { trend: diff >= 0 ? 'up' : 'down', percent: Math.abs(diff).toFixed(0) };
  };

  const salesTrend = calcTrend(dashboardStore.salesToday, dashboardStore.salesYesterday);
  const ordersTrend = calcTrend(dashboardStore.salesCountToday, dashboardStore.salesCountYesterday);
  const customersTrend = calcTrend(dashboardStore.customersToday, dashboardStore.customersYesterday);

  return [
    {
      label: 'dashboard.revenue_today',
      value: `Rp ${money(dashboardStore.salesToday)}`,
      subtitle: '',
      icon: 'pi pi-wallet',
      colorKey: 'orange',
      trend: salesTrend.trend,
      percent: salesTrend.percent
    },
    {
      label: 'dashboard.orders_today',
      value: dashboardStore.salesCountToday,
      subtitle: '',
      icon: 'pi pi-shopping-bag',
      colorKey: 'slate',
      trend: ordersTrend.trend,
      percent: ordersTrend.percent
    },
    {
      label: 'dashboard.unique_customers',
      value: dashboardStore.totalCustomers,
      subtitle: '',
      icon: 'pi pi-users',
      colorKey: 'emerald',
      trend: customersTrend.trend,
      percent: customersTrend.percent
    },
    {
      label: 'dashboard.total_menu',
      value: dashboardStore.totalProducts,
      subtitle: dashboardStore.lowStockCount > 0 ? `${dashboardStore.lowStockCount} stok menipis` : 'Semua stok aman',
      icon: 'pi pi-box',
      colorKey: dashboardStore.lowStockCount > 0 ? 'rose' : 'amber',
      trend: null,
      percent: null
    }
  ];
});

function formatCompactRupiah(value) {
  const num = Number(value || 0);
  if (num >= 1_000_000) return `Rp ${(num / 1_000_000).toFixed(num % 1_000_000 === 0 ? 0 : 1)}jt`;
  if (num >= 1_000) return `Rp ${Math.round(num / 1_000)}rb`;
  return `Rp ${num}`;
}

const chartData = computed(() => ({
  labels: dashboardStore.chartData?.map((item) => {
    const label = item.label || '';
    return $t(`days.${label}`) !== `days.${label}` ? $t(`days.${label}`) : label;
  }) || [],
  datasets: [{
    label: $t('dashboard.sales_revenue'),
    data: dashboardStore.chartData?.length ? dashboardStore.chartData.map((item) => item.total) : [0, 0, 0, 0, 0, 0, 0],
    backgroundColor: '#f97316',
    hoverBackgroundColor: '#ea580c',
    borderRadius: 6,
    barPercentage: 0.52
  }]
}));

const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: false },
    tooltip: {
      callbacks: {
        label: (ctx) => ` Rp ${money(ctx.parsed.y)}`
      }
    }
  },
  scales: {
    y: {
      beginAtZero: true,
      border: { display: false },
      grid: { color: '#f1f5f9' },
      ticks: {
        color: '#64748b',
        font: { size: 11 },
        callback: (val) => formatCompactRupiah(val)
      }
    },
    x: {
      grid: { display: false },
      ticks: { color: '#64748b', font: { size: 11 } }
    }
  }
};

async function refreshDashboard() {
  try {
    await Promise.all([
      dashboardStore.fetchStats(),
      shiftStore.fetchCurrentShift()
    ]);
  } catch (e) {
    console.error('Dashboard refresh failed', e);
  }
}

onMounted(refreshDashboard);
</script>
