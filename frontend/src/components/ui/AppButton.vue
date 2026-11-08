<template>
  <Button
    :icon="resolvedIcon"
    :outlined="isTableVariant ? true : (props.outlined ?? undefined)"
    :class="variantClasses[variant] || variantClasses.primary"
  >
    <slot />
  </Button>
</template>

<script setup>
import { computed } from 'vue';
import Button from 'primevue/button';

const props = defineProps({
  variant: {
    type: String,
    default: 'primary' // 'primary' | 'secondary' | 'table-view' | 'table-edit' | 'table-delete' | 'table-print' | 'dialog-save' | 'dialog-cancel' | 'export'
  },
  icon: {
    type: String,
    default: null
  },
  outlined: {
    type: Boolean,
    default: null
  }
});

const defaultIcons = {
  'table-edit': 'pi pi-pencil',
  'table-delete': 'pi pi-trash',
  'table-view': 'pi pi-eye',
  'table-print': 'pi pi-print'
};

const resolvedIcon = computed(() => props.icon || defaultIcons[props.variant] || undefined);
const isTableVariant = computed(() => props.variant?.startsWith('table-'));

const variantClasses = {
  primary: '!rounded-xl !px-4 !py-2 !bg-orange-500 !border-orange-500 hover:!bg-orange-600 text-white font-bold shadow-md shadow-orange-500/25 transition-all duration-150 cursor-pointer',
  secondary: '!rounded-xl !px-4 !py-2 !bg-slate-800 !border !border-slate-700 !text-slate-200 shadow-xs hover:!bg-slate-700 hover:!text-white transition-all duration-150 cursor-pointer font-medium',
  'table-view': '!w-8 !h-8 !p-0 transition-all !text-slate-500 !border-slate-200 hover:!bg-slate-50 hover:!border-slate-300 !rounded-lg',
  'table-edit': '!w-8 !h-8 !p-0 transition-all !text-slate-500 !border-slate-200 hover:!bg-slate-50 hover:!border-slate-300 !rounded-lg',
  'table-delete': '!w-8 !h-8 !p-0 transition-all !text-rose-500 !border-slate-200 hover:!bg-rose-50 hover:!border-rose-200 !rounded-lg',
  'table-print': '!w-8 !h-8 !p-0 transition-all !text-slate-500 !border-slate-200 hover:!bg-slate-50 hover:!border-slate-300 !rounded-lg',
  'dialog-save': '!rounded-xl !h-11 !px-6 !bg-emerald-600 !border-none hover:!bg-emerald-700 text-white font-bold shadow-md shadow-emerald-600/20 transition-all duration-150 cursor-pointer',
  'dialog-cancel': '!rounded-xl !h-11 !px-5 !text-slate-500 hover:!bg-slate-100 transition-all duration-150 cursor-pointer font-medium',
  export: '!rounded-xl !text-xs !py-1.5 !px-3 !bg-white !text-slate-700 !border !border-slate-200 hover:!bg-slate-50 shadow-xs font-medium cursor-pointer'
};
</script>
