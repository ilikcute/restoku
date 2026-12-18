<template>
    <AppPage
        :title="$t('sidebar.users')"
        :breadcrumb="[$t('common.settings'), $t('sidebar.users')]"
        no-card
    >
        <template #actions>
            <AppButton
                :label="$t('settings.add_user')"
                icon="pi pi-plus"
                @click="openCreate"
            />
        </template>
        <AppDataTable
            framed
            :value="rows"
            :loading="loading"
            paginator
            :rows="20"
        >
            <Column :header="$t('settings.user')">
                <template #body="{ data }">
                    <div class="flex items-center gap-3">
                        <img
                            v-if="data.attributes?.avatar_url"
                            :src="data.attributes.avatar_url"
                            class="w-10 h-10 rounded-xl object-cover shadow-sm border border-slate-100 shrink-0"
                        />
                        <div
                            v-else
                            class="w-10 h-10 rounded-xl bg-orange-500 text-white font-bold text-xs flex items-center justify-center shadow-sm shrink-0"
                        >
                            {{ getInitials(data.attributes?.name) }}
                        </div>
                        <div class="flex flex-col">
                            <span class="font-bold text-slate-800">{{
                                data.attributes?.name
                            }}</span>
                            <span class="text-xs text-slate-400">{{
                                data.attributes?.email
                            }}</span>
                        </div>
                    </div>
                </template>
            </Column>

            <Column field="attributes.role" :header="$t('settings.role')">
                <template #body="{ data }">{{
                    data.attributes?.role
                }}</template>
            </Column>
            <Column field="attributes.is_active" :header="$t('common.status')">
                <template #body="{ data }">
                    <Tag
                        :value="
                            data.attributes?.is_active
                                ? $t('common.active')
                                : $t('common.inactive')
                        "
                        :severity="
                            data.attributes?.is_active ? 'success' : 'danger'
                        "
                    />
                </template>
            </Column>
            <Column :header="$t('common.actions')" class="w-28">
                <template #body="{ data }">
                    <div class="flex items-center gap-1.5">
                        <AppButton
                            variant="table-edit"
                            @click="openEdit(data)"
                            v-tooltip.top="$t('common.edit')"
                        />
                        <AppButton
                            variant="table-delete"
                            @click="remove(data)"
                            v-tooltip.top="$t('common.delete')"
                        />
                    </div>
                </template>
            </Column>
        </AppDataTable>

        <Dialog
            v-model:visible="dialogOpen"
            :header="dialogTitle"
            modal
            :style="{ width: '34rem' }"
        >
            <div class="space-y-4">
                <!-- Avatar Section in Dialog -->
                <div class="flex flex-col items-center gap-3 py-2">
                    <div class="relative group">
                        <img
                            v-if="form.avatar_url"
                            :src="form.avatar_url"
                            class="w-24 h-24 rounded-2xl object-cover border-2 border-slate-100 shadow-sm"
                        />
                        <div
                            v-else
                            class="w-24 h-24 rounded-2xl bg-slate-100 text-slate-500 font-bold text-2xl flex items-center justify-center border-2 border-slate-200 shadow-sm"
                        >
                            {{ getInitials(form.name) }}
                        </div>
                        <div
                            class="absolute inset-0 flex items-center justify-center bg-black/40 rounded-2xl opacity-0 group-hover:opacity-100 transition-opacity cursor-pointer"
                        >
                            <i class="pi pi-camera text-white text-xl"></i>
                            <input
                                type="file"
                                class="absolute inset-0 opacity-0 cursor-pointer"
                                @change="onAvatarSelect"
                                accept="image/*"
                            />
                        </div>
                    </div>
                    <p class="text-[10px] text-slate-400">
                        {{ $t("settings.click_to_change") }}
                    </p>
                </div>

                <div class="space-y-1">
                    <label
                        class="text-xs font-bold text-slate-400 uppercase tracking-wider ml-1"
                        >{{ $t("common.name") }}</label
                    >
                    <InputText
                        v-model="form.name"
                        :placeholder="$t('common.name')"
                        class="w-full !rounded-xl !bg-slate-50 !border-slate-100 !p-3"
                    />
                </div>
                <div class="space-y-1">
                    <label
                        class="text-xs font-bold text-slate-400 uppercase tracking-wider ml-1"
                        >{{ $t("auth.email") }}</label
                    >
                    <InputText
                        v-model="form.email"
                        :placeholder="$t('auth.email')"
                        class="w-full !rounded-xl !bg-slate-50 !border-slate-100 !p-3"
                    />
                </div>
                <Select
                    v-model="form.role"
                    :options="availableRoles"
                    :placeholder="$t('settings.role')"
                    class="w-full !rounded-xl !bg-slate-50 !border-slate-100"
                    pt:input:class="!p-3"
                />
                <MultiSelect
                    v-model="form.permissions"
                    :options="availablePermissions"
                    :placeholder="$t('settings.permissions')"
                    display="chip"
                    class="w-full !rounded-xl !bg-slate-50 !border-slate-100"
                />
                <Password
                    v-model="form.password"
                    :placeholder="$t('auth.password')"
                    toggleMask
                    class="w-full"
                    inputClass="w-full !rounded-xl !bg-slate-50 !border-slate-100 !p-3"
                />
                <Password
                    v-model="form.password_confirmation"
                    :feedback="false"
                    :placeholder="$t('settings.confirm_password')"
                    toggleMask
                    class="w-full"
                    inputClass="w-full !rounded-xl !bg-slate-50 !border-slate-100 !p-3"
                />
            </div>
            <template #footer>
                <div class="flex gap-3">
                    <AppButton
                        variant="dialog-cancel"
                        :label="$t('common.cancel')"
                        @click="dialogOpen = false"
                    />
                    <AppButton
                        variant="dialog-save"
                        :label="$t('common.save')"
                        :loading="saving"
                        @click="save"
                    />
                </div>
            </template>
        </Dialog>
    </AppPage>
</template>

<script setup>
import { reactive, ref } from "vue";
import AppDataTable from "@/components/AppDataTable.vue";
import { useI18n } from "vue-i18n";
import { useToast } from "primevue/usetoast";
import { useConfirm } from "primevue/useconfirm";
import { userApi } from "@/api/settings";
import AppPage from "@/components/layout/AppPage.vue";
import Column from "primevue/column";
import Dialog from "primevue/dialog";
import InputText from "primevue/inputtext";
import Select from "primevue/select";
import MultiSelect from "primevue/multiselect";
import Password from "primevue/password";
import Tag from "primevue/tag";

const { t: $t } = useI18n();
const toast = useToast();
const confirm = useConfirm();
const rows = ref([]);
const loading = ref(false);
const saving = ref(false);
const dialogOpen = ref(false);
const dialogTitle = ref("");
const editId = ref(null);
const availableRoles = ref([]);
const availablePermissions = ref([]);
const form = reactive({
    name: "",
    email: "",
    role: "cashier",
    password: "",
    password_confirmation: "",
    permissions: [],
    avatar: null,
    avatar_url: "",
});

function getInitials(name) {
    const parts = (name || "U").trim().split(/\s+/);
    return (parts[0]?.[0] || "U").toUpperCase() + (parts[1]?.[0] || "").toUpperCase();
}

function resetForm() {
    editId.value = null;
    form.name = "";
    form.email = "";
    form.role = "cashier";
    form.permissions = [];
    form.password = "";
    form.password_confirmation = "";
    form.avatar = null;
    form.avatar_url = "";
}

function onAvatarSelect(event) {
    const file = event.target.files[0];
    if (file) {
        form.avatar = file;
        const reader = new FileReader();
        reader.onload = (e) => {
            form.avatar_url = e.target.result;
        };
        reader.readAsDataURL(file);
    }
}

function openCreate() {
    resetForm();
    dialogTitle.value = $t("settings.add_user");
    dialogOpen.value = true;
}

function openEdit(item) {
    resetForm();
    editId.value = item.id;
    dialogTitle.value = $t("settings.edit_user");
    form.name = item.attributes?.name || "";
    form.email = item.attributes?.email || "";
    form.role = item.attributes?.role || "cashier";
    form.permissions = item.attributes?.permissions || [];
    form.avatar_url = item.attributes?.avatar_url || "";
    dialogOpen.value = true;
}

async function load() {
    loading.value = true;
    try {
        const response = await userApi.getAll();
        rows.value = response?.data?.data || [];
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Gagal",
            detail: error?.response?.data?.message || "Gagal memuat daftar pengguna.",
            life: 3000,
        });
    } finally {
        loading.value = false;
    }
}

async function save() {
    saving.value = true;
    try {
        const formData = new FormData();
        Object.keys(form).forEach((key) => {
            if (key === "avatar_url") return;
            if (key === "avatar" && !form[key]) return;
            if (key === "permissions") {
                form[key].forEach((p) => formData.append("permissions[]", p));
            } else if (form[key] !== null && form[key] !== undefined) {
                if (
                    editId.value &&
                    (key === "password" || key === "password_confirmation") &&
                    !form[key]
                ) {
                    // skip empty password on edit
                } else {
                    formData.append(key, form[key]);
                }
            }
        });

        if (!editId.value) {
            await userApi.create(formData);
        } else {
            await userApi.update(editId.value, formData);
        }
        dialogOpen.value = false;
        toast.add({
            severity: "success",
            summary: $t("common.save"),
            life: 2000,
        });
        load();
    } catch (error) {
        toast.add({
            severity: "error",
            summary: $t("common.save"),
            detail: error?.response?.data?.message || "Validation failed",
            life: 3000,
        });
    } finally {
        saving.value = false;
    }
}

function remove(item) {
    confirm.require({
        header: $t("common.confirm"),
        message: `${$t("common.delete")} ${item.attributes?.name}?`,
        acceptClass: "p-button-danger",
        accept: async () => {
            try {
                await userApi.delete(item.id);
                toast.add({
                    severity: "success",
                    summary: $t("common.delete"),
                    life: 2000,
                });
                load();
            } catch (error) {
                toast.add({
                    severity: "error",
                    summary: "Gagal",
                    detail: error?.response?.data?.message || "Gagal menghapus pengguna.",
                    life: 4000,
                });
            }
        },
    });
}

async function loadOptions() {
    try {
        const [rolesRes, permRes] = await Promise.all([
            userApi.getRoles(),
            userApi.getPermissions(),
        ]);
        availableRoles.value = rolesRes.data?.data || [];
        availablePermissions.value = permRes.data?.data || [];
    } catch (error) {
        console.error("Failed to load roles and permissions", error);
    }
}

load();
loadOptions();
</script>
