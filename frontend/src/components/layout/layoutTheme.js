/**
 * Layout Theme Configuration
 * Reusable design tokens for AppSidebar, AppHeader, and AppPage.
 * Modeled after enterprise POS standards (Moka POS & ESB POS Backoffice).
 * Features a deep corporate slate navigation sidebar, crisp airy white header,
 * and harmonious geometric alignment (strict 64px baseline).
 */

export const layoutTheme = {
  // Sidebar styling (Deep Midnight Slate / Moka-ESB Backoffice palette)
  sidebar: {
    aside: 'bg-slate-900 border-r border-slate-800 text-slate-300 shadow-xl',
    header: 'border-b border-slate-800 bg-slate-950/40',
    brandBadge: 'bg-orange-500 text-white shadow-xs',
    brandText: 'text-white font-bold tracking-tight text-sm',
    toggleBtn: 'rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/80 transition-colors flex items-center justify-center shrink-0',
    groupLabel: 'text-slate-400 font-semibold uppercase tracking-wider text-[10px]',
    groupDivider: 'bg-slate-800',
    groupToggle: 'text-slate-300 hover:text-white hover:bg-slate-800/60 rounded-xl transition-all',
    groupToggleOpen: 'text-white font-semibold bg-slate-800/40',
    link: 'text-slate-300 hover:bg-slate-800/70 hover:text-white rounded-xl transition-all',
    linkActive: 'bg-orange-500 text-white font-semibold shadow-xs rounded-xl',
    footer: 'border-t border-slate-800 bg-slate-950/40',
    footerCard: 'hover:bg-slate-800/60 rounded-xl transition-colors',
    footerName: 'text-white font-medium text-xs',
    footerRole: 'text-slate-400 font-normal text-[10px]',
    footerMenuBtn: 'hover:bg-slate-800 text-slate-400 hover:text-white rounded-lg transition-colors'
  },

  // Header styling (Crisp White / Moka-ESB enterprise header)
  header: {
    wrapper: 'bg-white border-b border-slate-200/80 text-slate-800 shadow-[0_1px_2px_0_rgba(0,0,0,0.03)]',
    mobileToggle: 'text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition-colors',
    greeting: 'text-slate-500',
    greetingUser: 'text-slate-800 font-semibold',
    greetingTenant: 'text-orange-600 font-semibold',
    calendarIcon: 'text-slate-400',
    dateText: 'text-slate-400',
    dateDivider: 'bg-slate-200',
    clockIcon: 'text-slate-400',
    timeText: 'text-slate-600 font-mono font-medium',
    divider: 'bg-slate-200',
    shiftBadge: '!bg-orange-50 !text-orange-600 !border-orange-200/80 font-medium',
    settingsBtn: 'text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors',
    userBtn: 'hover:bg-slate-50 text-slate-700 rounded-xl transition-colors cursor-pointer border border-transparent hover:border-slate-200/60',
    userAvatarBorder: 'border-slate-200',
    userName: 'text-slate-700 font-semibold',
    userRole: 'text-slate-400 font-medium'
  },

  // Page Header (teleported into AppHeader)
  pageHeader: {
    title: 'text-slate-800 font-bold',
    subtitle: 'text-slate-500',
    breadcrumbLink: 'text-slate-400 hover:text-slate-700 transition-colors',
    breadcrumbCurrent: 'text-slate-700 font-medium',
    breadcrumbSeparator: 'text-slate-300'
  }
};


