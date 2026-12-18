<template>
    <AppPage
        :title="pageTitle"
        :breadcrumb="['Laporan', breadcrumbLabel]"
    >
        <div class="space-y-4">
            <!-- Unified Filter & Export Bar -->
            <ReportFilterBar
                v-model="dates"
                periodLabel="Periode Laporan"
                buttonLabel="Tampilkan Laporan"
                :loading="loading"
                showExportExcel
                showExportPdf
                :exportingExcel="exportingExcel"
                :exportingPdf="exportingPdf"
                @search="loadReport"
                @export-excel="exportExcel"
                @export-pdf="exportPdf"
            >
                <template #actions>
                    <SelectButton
                        v-model="reportMode"
                        :options="modeOptions"
                        optionLabel="label"
                        optionValue="value"
                        :allowEmpty="false"
                        size="small"
                    />
                </template>
            </ReportFilterBar>

            <!-- Tax Report Table -->
            <Card class="border border-slate-200/80 shadow-xs !rounded-2xl overflow-hidden bg-white">
                <template #title>
                    <div class="flex justify-between items-center px-2">
                        <div class="flex flex-col">
                            <span
                                class="text-slate-800 font-black tracking-tight text-xl"
                                >{{ recapTitle }}</span
                            >
                            <span
                                class="text-xs text-slate-400 font-medium tracking-wide"
                                >{{ recapSubtitle }}</span
                            >
                        </div>
                    </div>
                </template>
                <template #content>
                    <AppDataTable
                        :value="reportData"
                        class="app-table"
                        stripedRows
                        responsiveLayout="scroll"
                        :loading="loading"
                    >
                        <template #empty>
                            <EmptyState :message="emptyRecapMessage" />
                        </template>

                        <Column
                            field="date"
                            header="Tanggal"
                            class="font-bold text-slate-700"
                        >
                            <template #body="{ data }">
                                <div class="flex flex-col">
                                    <span>{{ formatDateId(data.date) }}</span>
                                    <span
                                        class="text-[10px] text-slate-400 uppercase font-bold"
                                        >{{ data.day }}</span
                                    >
                                </div>
                            </template>
                            <template #footer>
                                <span class="font-extrabold text-slate-900"
                                    >TOTAL</span
                                >
                            </template>
                        </Column>

                        <!-- Dynamic Category Columns -->
                        <Column
                            v-for="cat in allCategories"
                            :key="cat"
                            :header="cat"
                            class="text-right"
                        >
                            <template #body="{ data }">
                                <span class="text-slate-600 font-medium">
                                    Rp {{ money(data.categories[cat] || 0) }}
                                </span>
                            </template>
                            <template #footer>
                                <span class="font-bold text-slate-800">
                                    Rp
                                    {{
                                        money(
                                            reportData.reduce(
                                                (acc, day) =>
                                                    acc +
                                                    (day.categories[cat] || 0),
                                                0,
                                            ),
                                        )
                                    }}
                                </span>
                            </template>
                        </Column>

                        <Column
                            field="subtotal"
                            header="Subtotal"
                            class="text-right font-medium text-slate-700 border-l border-slate-200/80"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.subtotal) }}
                            </template>
                            <template #footer>
                                <span class="font-bold text-slate-900">
                                    Rp {{ money(totals.subtotal) }}
                                </span>
                            </template>
                        </Column>

                        <Column
                            field="tax"
                            header="Tax (1%)"
                            class="text-right font-medium text-slate-600 bg-slate-50/40"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.tax) }}
                            </template>
                            <template #footer>
                                <span class="font-bold text-slate-800">
                                    Rp {{ money(totals.tax) }}
                                </span>
                            </template>
                        </Column>

                        <Column
                            field="service"
                            header="Service (1%)"
                            class="text-right font-medium text-slate-600 bg-slate-50/40"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.service) }}
                            </template>
                            <template #footer>
                                <span class="font-bold text-slate-800">
                                    Rp {{ money(totals.service) }}
                                </span>
                            </template>
                        </Column>

                        <Column
                            field="grand_total"
                            header="Total"
                            class="text-right font-bold text-slate-900 bg-slate-50/40"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.grand_total) }}
                            </template>
                            <template #footer>
                                <span class="font-extrabold text-slate-900">
                                    Rp {{ money(totals.grand) }}
                                </span>
                            </template>
                        </Column>

                        <Column
                            field="pb1"
                            header="PB1 (40%)"
                            class="text-right font-bold text-slate-900 bg-slate-50/70 border-l border-slate-200/80"
                        >
                            <template #body="{ data }">
                                <span class="font-mono text-slate-900">
                                    Rp {{ money(data.pb1 ?? (data.subtotal ? data.subtotal * 0.4 : 0)) }}
                                </span>
                            </template>
                            <template #footer>
                                <span class="font-mono font-bold text-slate-900">
                                    Rp {{ money(totals.pb1 || (totals.subtotal ? totals.subtotal * 0.4 : 0)) }}
                                </span>
                            </template>
                        </Column>
                    </AppDataTable>
                </template>
            </Card>

            <!-- Detailed Invoices Table (Collapsible / Secondary) -->
            <Card class="border border-slate-200/80 shadow-xs !rounded-2xl overflow-hidden bg-white">
                <template #title>
                    <div class="px-2">
                        <span
                            class="text-slate-800 font-black tracking-tight text-lg"
                            >{{ detailTitle }}</span
                        >
                        <p class="text-xs text-slate-400 font-medium">
                            {{ detailSubtitle }}
                        </p>
                    </div>
                </template>
                <template #content>
                    <AppDataTable
                        :value="
                            reportData.flatMap((d) =>
                                d.invoices.map((inv) => ({
                                    ...inv,
                                    date: d.date,
                                })),
                            )
                        "
                        class="app-table"
                        stripedRows
                        paginator
                        :rows="15"
                        :rowsPerPageOptions="[15, 30, 50]"
                        responsiveLayout="scroll"
                        :loading="loading"
                    >
                        <template #empty>
                            <EmptyState :message="emptyDetailMessage" />
                        </template>

                        <Column
                            field="order_number"
                            header="No. Transaksi"
                            class="font-mono text-xs font-bold text-slate-800"
                        />
                        <Column field="date" header="Tanggal">
                            <template #body="{ data }">
                                {{ formatDateId(data.date) }}
                            </template>
                        </Column>
                        <Column
                            field="customer_name"
                            header="Pelanggan"
                            class="text-slate-600"
                        >
                            <template #body="{ data }">
                                {{ data.customer_name || "-" }}
                            </template>
                        </Column>
                        <Column
                            field="payment_method"
                            header="Metode Bayar"
                            class="text-center"
                        >
                            <template #body="{ data }">
                                <span
                                    class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-600 border border-slate-200"
                                >
                                    {{ data.payment_method }}
                                </span>
                            </template>
                        </Column>
                        <Column
                            field="subtotal"
                            header="Subtotal"
                            class="text-right"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.subtotal) }}
                            </template>
                        </Column>
                        <Column field="tax" header="Tax (1%)" class="text-right">
                            <template #body="{ data }">
                                Rp {{ money(data.tax) }}
                            </template>
                        </Column>
                        <Column field="service" header="Service (1%)" class="text-right">
                            <template #body="{ data }">
                                Rp {{ money(data.service) }}
                            </template>
                        </Column>
                        <Column
                            field="grand_total"
                            header="Total"
                            class="text-right font-bold text-slate-800"
                        >
                            <template #body="{ data }">
                                Rp {{ money(data.grand_total) }}
                            </template>
                        </Column>
                        <Column
                            field="pb1"
                            header="PB1 (40%)"
                            class="text-right font-bold text-slate-900 bg-slate-50/60"
                        >
                            <template #body="{ data }">
                                <span class="font-mono text-slate-900">
                                    Rp {{ money(data.pb1 ?? (data.subtotal ? data.subtotal * 0.4 : 0)) }}
                                </span>
                            </template>
                        </Column>
                    </AppDataTable>
                </template>
            </Card>
        </div>
    </AppPage>
</template>

<script setup>
import axios from "@/api/axios";
import AppDataTable from "@/components/AppDataTable.vue";
import AppPage from "@/components/layout/AppPage.vue";
import ReportFilterBar from "@/components/report/ReportFilterBar.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Card from "primevue/card";
import Column from "primevue/column";
import SelectButton from "primevue/selectbutton";
import { ref, onMounted, computed, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useToast } from "primevue/usetoast";
import { money, formatDateId, formatDatePayload, downloadBlob } from "@/utils/formatters";

const props = defineProps({
    fixed: { type: Boolean, default: false },
});

const route = useRoute();
const router = useRouter();
const modeOptions = [
    { label: "Data Tersinkron", value: "normal" },
    { label: "Database DPKAD (Fixed)", value: "fixed" },
];
const reportMode = ref(
    props.fixed || route.query.mode === "fixed" ? "fixed" : "normal",
);
const isFixed = computed(() => reportMode.value === "fixed");

const pageTitle = computed(() =>
    isFixed.value ? "Laporan Pajak Fixed (DPKAD)" : "Laporan Pajak (DPKAD)",
);
const breadcrumbLabel = computed(() =>
    isFixed.value ? "Laporan Pajak Fixed" : "Laporan Pajak",
);
const recapTitle = computed(() =>
    isFixed.value
        ? "Rekapitulasi Penjualan Terlapor Fixed (TAX)"
        : "Rekapitulasi Penjualan Terlapor (TAX)",
);
const recapSubtitle = computed(() =>
    isFixed.value
        ? "Membaca data langsung dari database DPKAD (resto_dpkad)"
        : "Hanya menampilkan data yang sudah disinkronkan ke DPKAD",
);
const emptyRecapMessage = computed(() =>
    isFixed.value
        ? "Tidak ada data transaksi di database DPKAD untuk periode ini."
        : "Tidak ada data transaksi yang tersinkron untuk periode ini.",
);
const detailTitle = computed(() =>
    isFixed.value ? "Rincian Transaksi Terlapor DPKAD" : "Rincian Transaksi Terlapor",
);
const detailSubtitle = computed(() =>
    isFixed.value
        ? "Daftar struk/bill yang tersimpan di database resto_dpkad"
        : "Daftar struk/bill yang ditarik ke dalam pelaporan pajak",
);
const emptyDetailMessage = computed(() =>
    isFixed.value
        ? "Tidak ada detail faktur transaksi di database DPKAD."
        : "Tidak ada detail faktur transaksi.",
);

const toast = useToast();
const loading = ref(false);
const exportingExcel = ref(false);
const exportingPdf = ref(false);

const dates = ref([
    new Date(new Date().getFullYear(), new Date().getMonth(), 1),
    new Date(),
]);
const reportData = ref([]);

const allCategories = computed(() => {
    const cats = new Set();
    reportData.value.forEach((day) => {
        Object.keys(day.categories || {}).forEach((cat) => cats.add(cat));
    });
    return Array.from(cats).sort();
});

const totals = computed(() => {
    return reportData.value.reduce(
        (acc, day) => {
            const pb1Val = Number(day.pb1 ?? (day.subtotal ? day.subtotal * 0.4 : 0)) || 0;
            acc.subtotal += Number(day.subtotal) || 0;
            acc.tax += Number(day.tax) || 0;
            acc.service += Number(day.service) || 0;
            acc.grand += Number(day.grand_total) || 0;
            acc.pb1 += pb1Val;
            return acc;
        },
        { subtotal: 0, tax: 0, service: 0, grand: 0, pb1: 0 },
    );
});

async function loadReport() {
    if (!dates.value || !dates.value[0] || !dates.value[1]) {
        toast.add({
            severity: "warn",
            summary: "Peringatan",
            detail: "Pilih rentang tanggal.",
            life: 3000,
        });
        return;
    }

    loading.value = true;
    try {
        const params = {
            start_date: formatDatePayload(dates.value[0]),
            end_date: formatDatePayload(dates.value[1]),
        };
        const endpoint = isFixed.value ? "/reports/tax-fixed" : "/reports/tax";
        const response = await axios.get(endpoint, { params });
        reportData.value = response.data.data || [];
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Gagal",
            detail: isFixed.value
                ? "Gagal memuat laporan pajak fixed."
                : "Gagal memuat laporan pajak.",
            life: 3000,
        });
    } finally {
        loading.value = false;
    }
}

async function exportExcel() {
    const url = isFixed.value
        ? "/reports/export/tax-fixed-excel"
        : "/reports/export/tax-excel";
    const prefix = isFixed.value ? "Laporan_Pajak_Fixed" : "Laporan_Pajak";
    await downloadFile(url, prefix, "xlsx", exportingExcel);
}

async function exportPdf() {
    const url = isFixed.value
        ? "/reports/export/tax-fixed-pdf"
        : "/reports/export/tax-pdf";
    const prefix = isFixed.value ? "Laporan_Pajak_Fixed" : "Laporan_Pajak";
    await downloadFile(url, prefix, "pdf", exportingPdf);
}

async function downloadFile(url, prefix, type = "xlsx", loadingRef) {
    if (!dates.value || !dates.value[0] || !dates.value[1]) return;

    if (loadingRef) loadingRef.value = true;
    try {
        const start = formatDatePayload(dates.value[0]);
        const end = formatDatePayload(dates.value[1]);
        const response = await axios.get(url, {
            params: { start_date: start, end_date: end },
            responseType: "blob",
        });

        downloadBlob(response.data, `${prefix}_${start}_${end}.${type}`);
        toast.add({
            severity: "success",
            summary: "Berhasil",
            detail: "File berhasil diunduh.",
            life: 3000,
        });
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Gagal",
            detail: "Gagal mengunduh file.",
            life: 3000,
        });
    } finally {
        if (loadingRef) loadingRef.value = false;
    }
}

watch(reportMode, (mode) => {
    const targetQuery = mode === "fixed" ? { mode: "fixed" } : {};
    if ((route.query.mode || "normal") !== mode) {
        router.replace({ query: targetQuery });
    }
    loadReport();
});

watch(
    () => route.query.mode,
    (mode) => {
        const next = mode === "fixed" ? "fixed" : "normal";
        if (reportMode.value !== next) {
            reportMode.value = next;
        }
    },
);

onMounted(() => {
    loadReport();
});
</script>
