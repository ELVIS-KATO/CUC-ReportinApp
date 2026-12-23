/** Mock API answers shaped exactly like API_CONTRACT "Phase 2A" (used by the screenshot spec only). */

export const USER = {
  id: 1, name: 'Ivy Admin', email: 'it.admin@example.test', phone: '0700000000', status: 'approved', must_change_password: false,
  language: 'en', theme: 'system', lite_look: false,
  conference: { id: 1, name: 'Central Uganda Conference', slug: 'cuc', logo_url: null },
  roles: ['it_admin'],
  permissions: ['settings.manage', 'users.manage', 'departments.manage', 'currencies.manage', 'targets.manage', 'audit.view', 'forms.design', 'backups.manage'],
  postings: [], zone_leaderships: [],
};

export const CONFIG = {
  organisation: { name: 'Central Uganda Conference', short_name: 'CUC', app_name: 'CUC Reporting', logo_url: null, letterhead: { address: 'Plot 12, Church Road, Kampala', phone: '+256 700 000000', email: 'office@example.test', website: 'https://www.example.test' } },
  languages: { enabled: ['en', 'lg'], default: 'en' },
  translations_version: 'v-test-1',
  signed_in: {
    currency: { code: 'UGX', symbol: 'USh', decimals: 0 },
    calendar: { timezone: 'Africa/Kampala', week_start: 'sunday', fiscal_year_start_month: 1, cycles: ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'] },
    denominations: { UGX: [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50] },
    fund_columns: [],
  },
};

const item = (key: string, type: string, value: unknown, extra: Record<string, unknown> = {}) => ({
  key, type, value, default: null, public: false, applies: 'now', pending: null, options: null, ...extra,
});

export const SETTINGS = {
  settings: { name: 'Central Uganda Conference', logo_url: null, default_language: 'en', default_currency: 'UGX', due_offset_days: 7, reminder_days_before: [3], reminder_days_after: [2] },
  groups: [
    { key: 'organisation', items: [
      item('org.name', 'string', 'Central Uganda Conference', { public: true }),
      item('org.short_name', 'string', 'CUC', { public: true }),
      item('org.app_name', 'string', 'CUC Reporting', { public: true }),
      item('org.logo', 'read_only', null, { public: true }),
      item('org.reference_prefix', 'string', '{short_name}'),
      item('org.letterhead.address', 'string', 'Plot 12, Church Road, Kampala', { public: true }),
      item('org.letterhead.phone', 'string', '+256 700 000000', { public: true }),
      item('org.letterhead.email', 'email', 'office@example.test', { public: true }),
      item('org.letterhead.website', 'url', 'https://www.example.test', { public: true }),
      item('pdf.office_use_label', 'string', '— for {short_name} office use'),
      item('pdf.footer_text', 'string', 'Generated from the {short_name} reporting system'),
    ] },
    { key: 'calendar', items: [
      item('calendar.timezone', 'timezone', 'Africa/Kampala'),
      item('calendar.week_start', 'enum', 'sunday', { applies: 'next_period', options: ['sunday', 'monday'], pending: { value: 'monday', applies_from: '2027-01-03' } }),
      item('calendar.fiscal_year_start_month', 'integer', 1, { applies: 'next_period' }),
      item('calendar.cycles', 'list', ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'], { options: ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'] }),
    ] },
    { key: 'money', items: [
      item('money.default_currency', 'enum', 'UGX', { options: ['UGX', 'USD'] }),
      item('money.denominations', 'currencies', { UGX: [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50] }, { options: ['UGX', 'USD'] }),
      item('money.fund_columns', 'fund_columns', []),
    ] },
    { key: 'languages', items: [
      item('languages.enabled', 'list', ['en', 'lg'], { public: true, options: ['en', 'lg'] }),
      item('languages.default', 'enum', 'en', { public: true, options: ['en', 'lg'] }),
    ] },
    { key: 'dashboard', items: [
      item('dashboard.figures', 'figures', {
        membership: { form_key: 'secretary_stats_q', field_key: 'stats.6' },
        baptisms: { form_key: 'secretary_stats_q', field_key: 'stats.4a' },
        seventh_sabbath: { form_key: 'secretary_stats_q', field_key: 'stats.16b' },
        tithe_received: { form_key: 'church_tithe_q', field_key: 'tithe.total_received' },
        tithe_remitted: { form_key: 'church_tithe_q', field_key: 'tithe.total_remitted' },
        statistics_report: { form_key: 'secretary_stats_q' },
        church_grid: { form_key: 'church_monthly' },
        presidents_report: { form_key: 'church_monthly' },
        district_monthly_report: { form_key: 'district_monthly' },
      }, { options: ['membership:number', 'baptisms:number', 'seventh_sabbath:number', 'tithe_received:money', 'tithe_remitted:money', 'statistics_report:report', 'church_grid:report', 'presidents_report:report', 'district_monthly_report:report'].map((s) => ({ figure: s.split(':')[0], kind: s.split(':')[1] })) }),
    ] },
    { key: 'exports', items: [item('exports.assembled_forms', 'form_keys', ['womens_ministries_q'])] },
    { key: 'session', items: [item('session.idle_timeout_minutes', 'integer', 120)] },
    { key: 'backups', items: [item('backups.file_prefix', 'string', 'cuc-backup-'), item('backups.retention', 'integer', 10)] },
  ],
};

export const FORMS = [
  { key: 'secretary_stats_q', name: 'Secretary statistics (quarterly)', cycle: 'quarterly', subject_level: 'district', department: null, department_key: null, status: 'published', published_version: 3, published_at: null, draft_version: null, can_publish: true },
  { key: 'church_tithe_q', name: 'Church tithe (quarterly)', cycle: 'quarterly', subject_level: 'district', department: null, department_key: null, status: 'published', published_version: 2, published_at: null, draft_version: null, can_publish: true },
  { key: 'church_monthly', name: 'Church monthly report', cycle: 'monthly', subject_level: 'district', department: null, department_key: null, status: 'published', published_version: 1, published_at: null, draft_version: null, can_publish: true },
  { key: 'district_monthly', name: 'District monthly report', cycle: 'monthly', subject_level: 'district', department: null, department_key: null, status: 'published', published_version: 1, published_at: null, draft_version: null, can_publish: true },
  { key: 'womens_ministries_q', name: "Women's Ministries (quarterly)", cycle: 'quarterly', subject_level: 'zone', department: null, department_key: null, status: 'published', published_version: 1, published_at: null, draft_version: null, can_publish: true },
];

export const FORM_DEF = {
  key: 'secretary_stats_q', title: { en: 'Secretary statistics' },
  sections: [
    { key: 'stats', layout: 'table', columns: [{ key: '6', type: 'integer' }, { key: '4a', type: 'integer' }, { key: '16b', type: 'integer' }] },
    { key: 'tithe', layout: 'fields', fields: [{ key: 'total_received', type: 'currency' }, { key: 'total_remitted', type: 'currency' }] },
  ],
};

const trow = (key: string, en: string, lg: string | null, overrideLg: string | null = null, overrideEn: string | null = null, missing?: boolean) => ({
  key, default: { en, lg }, override: { en: overrideEn, lg: overrideLg },
  missing: missing ?? (!overrideLg && (!lg || lg === en)), updated_at: overrideLg || overrideEn ? '2026-12-20T09:00:00Z' : null,
  updated_by: overrideLg || overrideEn ? { id: 1, name: 'Ivy Admin' } : null,
});

export const TERMS = [
  trow('level.zone.one', 'Zone', null), trow('level.zone.other', 'Zones', null),
  trow('level.station.one', 'Station', null), trow('level.station.other', 'Stations', null),
  trow('level.district.one', 'District', null, 'Disitulikiti'), trow('level.district.other', 'Districts', null, 'Disitulikiti'),
  trow('level.church.one', 'Church', null, 'Ekanisa'), trow('level.church.other', 'Churches', null, 'Amakanisa'),
  trow('role.district_pastor', 'District pastor', null), trow('role.it_admin', 'IT admin', null, null, 'IT administrator', false),
  trow('role.president', 'President', null, 'Pulezidenti'),
  trow('department.health_ministries', 'Health Ministries', null), trow('department.youth_ministries', 'Youth Ministries', null, 'Abavubuka'),
];

export const FORM_LABELS = [
  trow('title', 'Secretary statistics', 'Secretary statistics'),
  trow('sections.stats.title', 'Membership movements', 'Membership movements'),
  trow('sections.stats.columns.6.label', 'Members at end of quarter', 'Omuwendo gw’ababaka', null, null, false),
  trow('sections.stats.columns.4a.label', 'Baptisms', 'Baptisms'),
  trow('header.year.label', 'Year', 'Omwaka', null, null, false),
];

export const APP_OVERRIDES = [
  { key: 'common.save', default: null, override: { en: null, lg: 'Tereka' }, missing: null, updated_at: '2026-12-20T09:00:00Z', updated_by: { id: 1, name: 'Ivy Admin' } },
  { key: 'nav.home', default: null, override: { en: 'Start', lg: null }, missing: null, updated_at: '2026-12-21T09:00:00Z', updated_by: { id: 1, name: 'Ivy Admin' } },
];
