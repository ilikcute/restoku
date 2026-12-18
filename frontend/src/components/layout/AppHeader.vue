<template>
  <header
    :class="[
      'flex h-16 shrink-0 items-center justify-between px-4 md:px-6 transition-all duration-300 z-20',
      layoutTheme.header.wrapper
    ]">
    <div class="flex items-center gap-4 flex-1">
      <!-- Mobile Menu Toggle -->
      <div class="lg:hidden">
        <button
          :class="['p-2 transition-colors', layoutTheme.header.mobileToggle]"
          @click="$emit('toggle-sidebar')">
          <i class="pi pi-bars text-lg"></i>
        </button>
      </div>

      <!-- Dynamic Page Title (Teleported here) -->
      <div id="app-header-title" class="flex-1 min-w-0"></div>

      <!-- Greeting Section (Hidden when page title exists) -->
      <div id="app-header-greeting" class="hidden lg:flex flex-col items-start justify-center">
        <div class="flex items-center gap-1.5">
          <span :class="['text-sm font-medium', layoutTheme.header.greeting]">{{ $t('header.greeting') }},</span>
          <span :class="['text-sm', layoutTheme.header.greetingUser]">{{ authStore.user?.attributes?.name?.split(' ')[0] || 'Admin'
          }}</span>
          <span :class="['text-sm font-medium', layoutTheme.header.greeting]">
            ! {{ $t('header.welcome_back') }}
            {{ tenant.name ? 'di ' : '' }}<span :class="layoutTheme.header.greetingTenant">{{ tenant.name }}</span>.
          </span>
        </div>
        <p class="text-[11px] mt-0.5 flex items-center gap-2">
          <span :class="['flex items-center', layoutTheme.header.dateText]">
            <i :class="['pi pi-calendar text-[10px] mr-1', layoutTheme.header.calendarIcon]"></i>
            {{ todayFormatted }}
          </span>
          <span :class="['w-px h-2.5', layoutTheme.header.dateDivider]"></span>
          <span :class="['flex items-center', layoutTheme.header.timeText]">
            <i :class="['pi pi-clock text-[10px] mr-1', layoutTheme.header.clockIcon]"></i>
            {{ currentTime }}
          </span>
          <span :class="['italic', layoutTheme.header.dateText]">. {{ $t('header.nice_day') }}</span>
        </p>
      </div>
    </div>

    <!-- Right Actions -->
    <div class="flex items-center gap-2">
      <!-- Dynamic Page Actions (Teleported here) -->
      <div id="app-header-actions" class="flex items-center gap-2 mr-1 md:mr-2"></div>

      <!-- Shift Badge -->
      <router-link v-if="shiftStore.activeShift" to="/sales/shifts" class="hidden sm:inline-flex">
        <Tag icon="pi pi-clock" :value="$t('header.shift_open')"
          :class="['!rounded-lg px-2.5 py-1 cursor-pointer hover:opacity-90 transition-opacity', layoutTheme.header.shiftBadge]" />
      </router-link>

      <!-- Settings Icon -->
      <button v-if="settingsRoute" :class="['p-2 rounded-lg transition-colors', layoutTheme.header.settingsBtn]"
        v-tooltip.bottom="$t('common.settings')"
        @click="() => router.push(settingsRoute)">
        <i class="pi pi-cog text-base"></i>
      </button>

      <!-- Divider -->
      <div :class="['h-6 w-px mx-1 hidden md:block', layoutTheme.header.divider]"></div>

      <!-- User Profile -->
      <button
        :class="['flex items-center gap-2.5 p-1.5 pr-2.5 transition-colors', layoutTheme.header.userBtn]"
        @click="toggleUserMenu">
        <img
          v-if="authStore.user?.attributes?.avatar_url"
          :src="authStore.user.attributes.avatar_url"
          alt="User" :class="['w-8 h-8 rounded-full object-cover border shrink-0', layoutTheme.header.userAvatarBorder]" />
        <div
          v-else
          :class="['w-8 h-8 rounded-full bg-orange-500 text-white font-bold text-xs flex items-center justify-center border shrink-0', layoutTheme.header.userAvatarBorder]"
        >
          {{ userInitials }}
        </div>
        <div class="text-left overflow-hidden md:block">
          <p :class="['text-xs truncate leading-tight', layoutTheme.header.userName]">
            {{ authStore.user?.attributes?.name?.split(' ')[0] || 'Admin' }}
          </p>
          <p :class="['text-[10px] capitalize leading-tight', layoutTheme.header.userRole]">
            {{ authStore.user?.attributes?.role || 'Administrator' }}
          </p>
        </div>
      </button>
      <Menu ref="userMenu" :model="userMenuItems" popup class="!rounded-xl !shadow-xl !border-slate-200 !bg-white" />
    </div>
  </header>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '@/stores/auth';
import { useShiftStore } from '@/stores/shift';
import { layoutTheme } from './layoutTheme';
import Tag from 'primevue/tag';
import Menu from 'primevue/menu';

defineEmits(['toggle-sidebar']);

const router = useRouter();
const authStore = useAuthStore();
const shiftStore = useShiftStore();
const { t: $t } = useI18n();
const userMenu = ref();
const currentTime = ref('');
let timer = null;

const todayFormatted = computed(() => {
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  }).format(new Date());
});

const permissions = computed(() => authStore.user?.attributes?.permissions || []);
const settingsRoute = computed(() => {
  if (permissions.value.includes('view-business-profile') || permissions.value.includes('manage-tenant-settings')) {
    return '/settings/tenant';
  }
  if (permissions.value.includes('view-profile')) {
    return '/settings/profile';
  }
  return null;
});
const tenant = computed(() => authStore.user?.relationships?.tenant?.data?.attributes || {});
const userInitials = computed(() => {
  const name = (authStore.user?.attributes?.name || 'Admin').trim();
  const parts = name.split(/\s+/);
  return (parts[0]?.[0] || 'A').toUpperCase() + (parts[1]?.[0] || '').toUpperCase();
});

const userMenuItems = computed(() => [
  { label: $t('user_menu.profile'), icon: 'pi pi-user', command: () => router.push('/settings/profile') },
  {
    label: $t('user_menu.users'),
    icon: 'pi pi-users',
    command: () => router.push('/settings/users'),
    visible: permissions.value.includes('manage-users')
  },
  { separator: true },
  {
    label: $t('user_menu.logout'),
    icon: 'pi pi-sign-out',
    command: async () => {
      await authStore.logout();
      router.push('/login');
    }
  }
]);

function toggleUserMenu(event) {
  userMenu.value?.toggle(event);
}

function updateTime() {
  const now = new Date();
  currentTime.value = now.toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit'
  });
}

onMounted(() => {
  updateTime();
  timer = setInterval(updateTime, 1000);
});

onUnmounted(() => {
  if (timer) clearInterval(timer);
});
</script>

<style>
body.has-page-title #app-header-greeting {
  display: none !important;
}
</style>
