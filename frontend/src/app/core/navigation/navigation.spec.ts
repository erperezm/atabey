import { NAV_SECTIONS, NavContext, activeLink, isActive, visibleSections } from './navigation';

/** A context for project 7 holding exactly these permissions. */
function context(permissions: string[], extra: Partial<NavContext> = {}): NavContext {
  return {
    projectId: 7,
    can: (permission) => permissions.includes(permission),
    permissions,
    isPlatformAdmin: false,
    ...extra,
  };
}

const ids = (permissions: string[], extra: Partial<NavContext> = {}) =>
  visibleSections(context(permissions, extra)).map((section) => section.id);

const links = (permissions: string[], extra: Partial<NavContext> = {}) =>
  visibleSections(context(permissions, extra)).flatMap((section) =>
    section.items.map((item) => item.link),
  );

describe('visibleSections', () => {
  it('shows a viewer without permissions only what every member may open', () => {
    expect(ids([])).toEqual(['general', 'inventory', 'settings']);
    expect(links([])).toEqual([
      '/projects/7',
      '/projects/7/warehouses',
      '/projects/7/locations',
      '/projects/7/exchange-rates',
    ]);
  });

  it('drops the sections that end up empty', () => {
    expect(ids(['sales.view'])).toContain('sales');
    expect(ids(['sales.view'])).not.toContain('purchases');
    expect(ids(['sales.view'])).not.toContain('accounting');
    expect(ids(['sales.view'])).not.toContain('reports');
  });

  it('puts the sections in the agreed order', () => {
    const all = [
      'sales.create',
      'purchases.view',
      'stock.view',
      'accounts.view',
      'reports.view',
      'members.manage',
    ];

    expect(ids(all, { isPlatformAdmin: true })).toEqual([
      'general',
      'sales',
      'purchases',
      'inventory',
      'accounting',
      'reports',
      'settings',
      'platform',
    ]);
  });

  it('features the new sale and shows it only to who may create sales', () => {
    const sales = visibleSections(context(['sales.create', 'sales.view'])).find(
      (section) => section.id === 'sales',
    );
    expect(sales?.items[0]).toMatchObject({ link: '/projects/7/sales/new', featured: true });
    expect(sales?.items[1].featured).toBe(false);

    expect(links(['sales.view'])).not.toContain('/projects/7/sales/new');
  });

  it('shows the dashboard to whoever may see any statistics category', () => {
    expect(links(['stats.sales.view'])).toContain('/projects/7/dashboard');
    expect(links(['stats.sales.edit'])).not.toContain('/projects/7/dashboard');
    expect(links([])).not.toContain('/projects/7/dashboard');
  });

  it('keeps the settings and members for who manages them, or the platform admin', () => {
    expect(links([])).not.toContain('/projects/7/members');
    expect(links(['members.manage'])).toContain('/projects/7/members');
    expect(links(['members.manage'])).toContain('/projects/7/stats-access');
    expect(links([], { isPlatformAdmin: true })).toContain('/projects/7/settings');
    expect(links([], { isPlatformAdmin: true })).toContain('/projects/7/members');
  });

  it('shows the platform section to the platform admin only', () => {
    expect(ids([])).not.toContain('platform');
    expect(links([], { isPlatformAdmin: true })).toEqual(
      expect.arrayContaining(['/admin/projects', '/admin/users', '/admin/error-log']),
    );
  });

  it('offers only the global links, and a plain home, while no project is active', () => {
    const noProject = { projectId: null, isPlatformAdmin: true };

    expect(links(['reports.view'], noProject)).toEqual([
      '/',
      '/reports/projects-comparison',
      '/admin/projects',
      '/admin/users',
      '/admin/error-log',
    ]);
    expect(links([])).not.toContain('/');
  });

  it('gives every item a translation key, an icon and no repeated address', () => {
    const items = NAV_SECTIONS.flatMap((section) => section.items);

    for (const item of items) {
      expect(item.labelKey).toMatch(/^[a-z]+\.[A-Za-z.]+$/);
      expect(item.icon).toMatch(/^pi pi-/);
    }
    const keys = items.map((item) => `${item.global}:${item.path}:${item.withoutProjectOnly}`);
    expect(new Set(keys).size).toBe(keys.length);
  });
});

describe('active link', () => {
  const sections = () =>
    visibleSections(context(['sales.create', 'sales.view', 'stock.view', 'reports.view']));

  it('matches the page and its sub-pages, ignoring the query', () => {
    expect(isActive('/projects/7/sales', '/projects/7/sales')).toBe(true);
    expect(isActive('/projects/7/sales/12/invoice?x=1', '/projects/7/sales')).toBe(true);
    expect(isActive('/projects/7/salesx', '/projects/7/sales')).toBe(false);
  });

  it('matches the project home only on itself, never on its sub-pages', () => {
    expect(isActive('/projects/7', '/projects/7')).toBe(true);
    expect(isActive('/projects/7/sales', '/projects/7')).toBe(false);
    expect(isActive('/profile', '/')).toBe(false);
  });

  it('picks the most specific link', () => {
    expect(activeLink('/projects/7/sales/new', sections())).toBe('/projects/7/sales/new');
    expect(activeLink('/projects/7/sales/12/invoice', sections())).toBe('/projects/7/sales');
    expect(activeLink('/projects/7/stock/expiry', sections())).toBe('/projects/7/stock/expiry');
    expect(activeLink('/projects/7/stock/count', sections())).toBe('/projects/7/stock');
    expect(activeLink('/somewhere/else', sections())).toBeNull();
  });
});
