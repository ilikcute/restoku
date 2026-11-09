<template>
  <div class="space-y-5 animate-in fade-in duration-500">
    <!-- Teleport Page Header to AppHeader -->
    <Teleport to="#app-header-title" v-if="isMounted">
      <div class="flex flex-col justify-center animate-in fade-in duration-300">
        <h1 :class="['text-lg font-bold tracking-tight leading-tight', layoutTheme.pageHeader.title]">
          {{ title }}
        </h1>
        <div v-if="breadcrumb?.length || subtitle" class="mt-0.5 flex items-center gap-2">
          <p v-if="subtitle" :class="['text-xs font-normal', layoutTheme.pageHeader.subtitle]">{{ subtitle }}</p>
          <div v-if="breadcrumb?.length" class="text-xs text-slate-400 font-normal flex items-center gap-1.5 flex-wrap">
            <router-link to="/dashboard" :class="layoutTheme.pageHeader.breadcrumbLink">Dashboard</router-link>
            <span :class="layoutTheme.pageHeader.breadcrumbSeparator">/</span>
            <span v-for="(item, index) in breadcrumb" :key="index" class="flex items-center gap-1.5">
              <span :class="index === breadcrumb.length - 1 ? layoutTheme.pageHeader.breadcrumbCurrent : layoutTheme.pageHeader.breadcrumbLink">{{ item }}</span>
              <span v-if="index < breadcrumb.length - 1" :class="layoutTheme.pageHeader.breadcrumbSeparator">/</span>
            </span>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Teleport Actions to AppHeader -->
    <Teleport to="#app-header-actions" v-if="isMounted && $slots.actions">
      <div class="flex items-center gap-2 animate-in fade-in duration-300">
        <slot name="actions"></slot>
      </div>
    </Teleport>

    <!-- Content Section -->
    <div
      v-if="!noCard"
      class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden animate-in slide-in-from-bottom-2 duration-300"
    >
      <div class="p-5 md:p-6">
        <slot></slot>
      </div>
    </div>
    <div v-else class="animate-in slide-in-from-bottom-4 duration-500">
      <slot></slot>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { layoutTheme } from './layoutTheme';

const isMounted = ref(false);

onMounted(() => {
  isMounted.value = true;
  document.body.classList.add('has-page-title');
});

onUnmounted(() => {
  document.body.classList.remove('has-page-title');
});


const props = defineProps({
  title: {
    type: String,
    required: true
  },
  subtitle: {
    type: String,
    default: ''
  },
  accent: {
    type: String,
    default: 'orange'
  },
  breadcrumb: {
    type: Array,
    default: () => []
  },
  noCard: {
    type: Boolean,
    default: false
  }
});

const accentClass = computed(() => {
  const map = {
    orange: 'bg-orange-500',
    emerald: 'bg-emerald-500',
    blue: 'bg-blue-500',
    rose: 'bg-rose-500',
    amber: 'bg-amber-500',
    indigo: 'bg-indigo-500'
  };
  return map[props.accent] || 'bg-orange-500';
});
</script>
