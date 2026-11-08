/**
 * Layout Theme Configuration
 * Reusable design tokens for AppSidebar, AppHeader, and AppPage.
 * Eliminates pale/washed-out monochrome appearance with a modern, high-contrast palette.
 */

export const layoutTheme = {
  // Sidebar styling
  sidebar: {
    aside: 'bg-slate-900 border-r border-slate-800 text-slate-300 shadow-xl',
    header: 'border-b border-slate-800/80 bg-slate-950/40',
    brandBadge: 'bg-orange-500 text-white shadow-md shadow-orange-500/30',
    brandText: 'text-white font-extrabold tracking-tight',
    toggleBtn: 'text-slate-400 hover:text-white hover:bg-slate-800/80 rounded-xl transition-colors',
    groupLabel: 'text-slate-400 font-bold uppercase tracking-widest text-[10px]',
    groupDivider: 'bg-slate-800',
    groupToggle: 'text-slate-300 hover:text-white hover:bg-slate-800/60 rounded-xl transition-all',
    groupToggleOpen: 'text-white font-semibold bg-slate-800/40',
    link: 'text-slate-300 hover:bg-slate-800/70 hover:text-white rounded-xl transition-all',
    linkActive: 'bg-orange-500 text-white font-bold shadow-md shadow-orange-500/25 rounded-xl',
    footer: 'border-t border-slate-800/80 bg-slate-950/40',
    footerCard: 'hover:bg-slate-800/60 rounded-xl transition-colors',
    footerName: 'text-white font-semibold',
    footerRole: 'text-orange-400 font-bold',
    footerMenuBtn: 'hover:bg-slate-800 text-slate-400 hover:text-white rounded-lg transition-colors'
  },

  // Header styling
  header: {
    wrapper: 'bg-slate-900 border-b border-slate-800 text-white shadow-xs',
    mobileToggle: 'text-slate-400 hover:text-white hover:bg-slate-800 rounded-xl transition-colors',
    greeting: 'text-slate-400',
    greetingUser: 'text-white font-bold',
    greetingTenant: 'text-orange-400 font-bold',
    calendarIcon: 'text-slate-400',
    dateText: 'text-slate-400',
    dateDivider: 'bg-slate-700',
    clockIcon: 'text-slate-400',
    timeText: 'text-slate-200 font-mono font-bold',
    divider: 'bg-slate-800',
    shiftBadge: '!bg-orange-500/15 !text-orange-400 !border-orange-500/30 font-semibold',
    settingsBtn: 'text-slate-400 hover:text-white hover:bg-slate-800 rounded-xl transition-colors',
    userBtn: 'hover:bg-slate-800 text-slate-300 rounded-2xl transition-colors cursor-pointer',
    userAvatarBorder: 'border-orange-500/40',
    userName: 'text-white font-semibold',
    userRole: 'text-orange-400 font-bold'
  },

  // Page Header (teleported to AppHeader)
  pageHeader: {
    title: 'text-white font-black',
    subtitle: 'text-slate-400',
    breadcrumbLink: 'text-slate-400 hover:text-orange-400 transition-colors',
    breadcrumbCurrent: 'text-slate-200',
    breadcrumbSeparator: 'text-slate-600'
  }
};

