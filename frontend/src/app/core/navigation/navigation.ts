/**
 * The side menu of the application (ATB-0.18): one typed definition of every section and link,
 * and one pure function that keeps only what the signed-in user may use in the active project.
 * Adding a screen to the menu means adding a line here; nothing else lists links.
 */

/** One link of the menu. */
export interface NavItem {
  /** Translation key of the label. */
  readonly labelKey: string;
  /** PrimeIcons class, for example `pi pi-home`. */
  readonly icon: string;
  /** Address inside the active project (`stock/expiry`), or an absolute one when `global`. */
  readonly path: string;
  /** Holding any of these permissions shows the link; none listed means every member sees it. */
  readonly permissions?: readonly string[];
  /** Permissions given by a prefix and suffix, for example `stats.*.view`. */
  readonly permissionPattern?: { readonly prefix: string; readonly suffix: string };
  /** Also shown to the platform administrator, who may open every project. */
  readonly orPlatformAdmin?: boolean;
  /** Shown to the platform administrator only, and outside any project. */
  readonly platformAdminOnly?: boolean;
  /** The path is not under `/projects/:id`. */
  readonly global?: boolean;
  /** Shown only while the user works in no project. */
  readonly withoutProjectOnly?: boolean;
  /** Drawn as a button: the one action people come back to all day. */
  readonly featured?: boolean;
}

/** A group of links under one heading. */
export interface NavSection {
  readonly id: string;
  readonly labelKey: string;
  readonly icon: string;
  readonly items: readonly NavItem[];
}

/** A link ready to render: its address is complete. */
export interface ResolvedItem {
  readonly labelKey: string;
  readonly icon: string;
  readonly link: string;
  readonly featured: boolean;
}

/** A section with only the links that survived the filter. */
export interface ResolvedSection {
  readonly id: string;
  readonly labelKey: string;
  readonly icon: string;
  readonly items: readonly ResolvedItem[];
}

/** Who is looking at the menu. */
export interface NavContext {
  /** The active project, or null when the user works in none. */
  readonly projectId: number | null;
  readonly can: (permission: string) => boolean;
  /** Every permission held, for the items that match by pattern. */
  readonly permissions: readonly string[];
  readonly isPlatformAdmin: boolean;
}

const reports = ['reports.view'];

/** Sections in the order they are shown. */
export const NAV_SECTIONS: readonly NavSection[] = [
  {
    id: 'general',
    labelKey: 'layout.sections.general',
    icon: 'pi pi-home',
    items: [
      { labelKey: 'layout.menu.home', icon: 'pi pi-home', path: '' },
      {
        labelKey: 'layout.menu.home',
        icon: 'pi pi-home',
        path: '/',
        global: true,
        withoutProjectOnly: true,
      },
      {
        labelKey: 'projects.dashboard',
        icon: 'pi pi-chart-line',
        path: 'dashboard',
        permissionPattern: { prefix: 'stats.', suffix: '.view' },
      },
    ],
  },
  {
    id: 'sales',
    labelKey: 'layout.sections.sales',
    icon: 'pi pi-shopping-cart',
    items: [
      {
        labelKey: 'projects.newSale',
        icon: 'pi pi-plus-circle',
        path: 'sales/new',
        permissions: ['sales.create'],
        featured: true,
      },
      {
        labelKey: 'projects.sales',
        icon: 'pi pi-receipt',
        path: 'sales',
        permissions: ['sales.view'],
      },
      {
        labelKey: 'projects.customers',
        icon: 'pi pi-users',
        path: 'customers',
        permissions: ['customers.view'],
      },
      {
        labelKey: 'projects.receivables',
        icon: 'pi pi-wallet',
        path: 'receivables',
        permissions: ['receivables.view'],
      },
      {
        labelKey: 'projects.customerPayments',
        icon: 'pi pi-dollar',
        path: 'customer-payments',
        permissions: ['customer_payments.view'],
      },
    ],
  },
  {
    id: 'purchases',
    labelKey: 'layout.sections.purchases',
    icon: 'pi pi-truck',
    items: [
      {
        labelKey: 'projects.purchases',
        icon: 'pi pi-shopping-bag',
        path: 'purchases',
        permissions: ['purchases.view'],
      },
      {
        labelKey: 'projects.suppliers',
        icon: 'pi pi-address-book',
        path: 'suppliers',
        permissions: ['suppliers.view'],
      },
      {
        labelKey: 'projects.payables',
        icon: 'pi pi-credit-card',
        path: 'payables',
        permissions: ['payables.view'],
      },
      {
        labelKey: 'projects.supplierPayments',
        icon: 'pi pi-send',
        path: 'supplier-payments',
        permissions: ['supplier_payments.view'],
      },
      {
        labelKey: 'projects.expenses',
        icon: 'pi pi-money-bill',
        path: 'expenses',
        permissions: ['expenses.view'],
      },
    ],
  },
  {
    id: 'inventory',
    labelKey: 'layout.sections.inventory',
    icon: 'pi pi-box',
    items: [
      {
        labelKey: 'projects.products',
        icon: 'pi pi-tags',
        path: 'products',
        permissions: ['products.view'],
      },
      { labelKey: 'projects.stock', icon: 'pi pi-box', path: 'stock', permissions: ['stock.view'] },
      {
        labelKey: 'layout.menu.expiry',
        icon: 'pi pi-clock',
        path: 'stock/expiry',
        permissions: ['stock.view'],
      },
      {
        labelKey: 'projects.categories',
        icon: 'pi pi-sitemap',
        path: 'categories',
        permissions: ['categories.view'],
      },
      {
        labelKey: 'projects.units',
        icon: 'pi pi-sliders-h',
        path: 'units',
        permissions: ['units.view'],
      },
      { labelKey: 'projects.warehouses', icon: 'pi pi-building', path: 'warehouses' },
      { labelKey: 'projects.locations', icon: 'pi pi-map-marker', path: 'locations' },
    ],
  },
  {
    id: 'accounting',
    labelKey: 'layout.sections.accounting',
    icon: 'pi pi-book',
    items: [
      {
        labelKey: 'projects.accounts',
        icon: 'pi pi-list',
        path: 'accounts',
        permissions: ['accounts.view'],
      },
      {
        labelKey: 'projects.journal',
        icon: 'pi pi-pencil',
        path: 'journal',
        permissions: ['accounts.view'],
      },
      {
        labelKey: 'projects.periods',
        icon: 'pi pi-calendar',
        path: 'periods',
        permissions: ['accounts.view'],
      },
      {
        labelKey: 'projects.books',
        icon: 'pi pi-book',
        path: 'books',
        permissions: ['accounts.view'],
      },
    ],
  },
  {
    id: 'reports',
    labelKey: 'layout.sections.reports',
    icon: 'pi pi-chart-bar',
    items: [
      {
        labelKey: 'projects.purchaseProfitability',
        icon: 'pi pi-chart-bar',
        path: 'reports/purchase-profitability',
        permissions: reports,
      },
      {
        labelKey: 'projects.productProfitability',
        icon: 'pi pi-chart-pie',
        path: 'reports/product-profitability',
        permissions: reports,
      },
      {
        labelKey: 'projects.salesByPeriod',
        icon: 'pi pi-calendar-plus',
        path: 'reports/sales-by-period',
        permissions: reports,
      },
      {
        labelKey: 'projects.inventoryValuation',
        icon: 'pi pi-calculator',
        path: 'reports/inventory-valuation',
        permissions: reports,
      },
      {
        labelKey: 'projects.projectsComparison',
        icon: 'pi pi-arrows-h',
        path: '/reports/projects-comparison',
        permissions: reports,
        global: true,
      },
    ],
  },
  {
    id: 'settings',
    labelKey: 'layout.sections.settings',
    icon: 'pi pi-cog',
    items: [
      { labelKey: 'projects.exchangeRates', icon: 'pi pi-dollar', path: 'exchange-rates' },
      {
        labelKey: 'projects.settings',
        icon: 'pi pi-cog',
        path: 'settings',
        permissions: ['settings.manage'],
        orPlatformAdmin: true,
      },
      {
        labelKey: 'projects.members',
        icon: 'pi pi-user-edit',
        path: 'members',
        permissions: ['members.manage'],
        orPlatformAdmin: true,
      },
      {
        labelKey: 'projects.statsAccess',
        icon: 'pi pi-eye',
        path: 'stats-access',
        permissions: ['members.manage'],
        orPlatformAdmin: true,
      },
      {
        labelKey: 'projects.printAgents',
        icon: 'pi pi-print',
        path: 'print-agents',
        permissions: ['printers.manage'],
      },
      {
        labelKey: 'projects.auditLog',
        icon: 'pi pi-history',
        path: 'audit-log',
        permissions: ['audit.view'],
      },
    ],
  },
  {
    id: 'platform',
    labelKey: 'layout.sections.platform',
    icon: 'pi pi-server',
    items: [
      {
        labelKey: 'layout.menu.projects',
        icon: 'pi pi-briefcase',
        path: '/admin/projects',
        global: true,
        platformAdminOnly: true,
      },
      {
        labelKey: 'layout.menu.users',
        icon: 'pi pi-users',
        path: '/admin/users',
        global: true,
        platformAdminOnly: true,
      },
      {
        labelKey: 'layout.menu.errorLog',
        icon: 'pi pi-exclamation-triangle',
        path: '/admin/error-log',
        global: true,
        platformAdminOnly: true,
      },
    ],
  },
];

/** The profile sits at the foot of the menu, outside any section. */
export const PROFILE_ITEM: ResolvedItem = {
  labelKey: 'layout.menu.profile',
  icon: 'pi pi-user',
  link: '/profile',
  featured: false,
};

/** Whether this user sees the item: the platform admin only, or a permission, or everyone. */
function allowed(item: NavItem, context: NavContext): boolean {
  if (item.platformAdminOnly) {
    return context.isPlatformAdmin;
  }
  if (!item.global && context.projectId === null) {
    return false;
  }
  if (item.withoutProjectOnly && context.projectId !== null) {
    return false;
  }
  if (item.permissions === undefined && item.permissionPattern === undefined) {
    return true;
  }
  if (item.orPlatformAdmin && context.isPlatformAdmin) {
    return true;
  }
  if (item.permissions?.some((permission) => context.can(permission))) {
    return true;
  }
  const pattern = item.permissionPattern;
  return (
    pattern !== undefined &&
    context.permissions.some((p) => p.startsWith(pattern.prefix) && p.endsWith(pattern.suffix))
  );
}

/** The sections and links this user may see, with complete addresses. Empty sections go away. */
export function visibleSections(
  context: NavContext,
  sections: readonly NavSection[] = NAV_SECTIONS,
): ResolvedSection[] {
  return sections
    .map((section) => ({
      id: section.id,
      labelKey: section.labelKey,
      icon: section.icon,
      items: section.items
        .filter((item) => allowed(item, context))
        .map((item) => ({
          labelKey: item.labelKey,
          icon: item.icon,
          link: item.global
            ? item.path
            : `/projects/${context.projectId}${item.path === '' ? '' : `/${item.path}`}`,
          featured: item.featured === true,
        })),
    }))
    .filter((section) => section.items.length > 0);
}

/** Whether the address is on the link: the same page or one of its sub-pages. */
export function isActive(url: string, link: string): boolean {
  const path = url.split(/[?#]/)[0];
  if (link === '/' || /^\/projects\/\d+$/.test(link)) {
    return path === link;
  }
  return path === link || path.startsWith(`${link}/`);
}

/**
 * The most specific link of the menu that the address is on, so `stock/expiry` lights up
 * instead of `stock`, and `sales/new` instead of `sales`.
 */
export function activeLink(url: string, sections: readonly ResolvedSection[]): string | null {
  let best: string | null = null;
  for (const section of sections) {
    for (const item of section.items) {
      if (isActive(url, item.link) && (best === null || item.link.length > best.length)) {
        best = item.link;
      }
    }
  }
  return best;
}
