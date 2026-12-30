import i18n from '../../i18n';

/** Definition + submission shapes shared across the form renderer (mirror of api/app/Forms). */

export type Label = { en?: string; lg?: string } | string;

export type FieldType =
  | 'integer'
  | 'decimal'
  | 'percent'
  | 'currency'
  | 'text'
  | 'long_text'
  | 'date'
  | 'yes_no'
  | 'month'
  | 'rating'
  | 'single_choice'
  | 'multi_choice'
  | 'checkbox_group'
  | 'static_text'
  | 'calculated'
  | 'declaration'
  | 'auto'
  | 'giver'
  | 'heading'
  | 'blank'
  | 'attachment';

export type FieldDef = {
  key: string;
  no?: string;
  label?: Label;
  type?: FieldType;
  required?: boolean;
  zero?: 'allowed' | 'not_allowed';
  na?: boolean;
  calc?: string;
  /** auto: what the system fills in ("pastor.name", "district.name", "period.label", "submission.date" ...). */
  source?: string;
  default_expr?: string;
  prefill?: string;
  read_only?: boolean;
  carry_forward?: boolean;
  /** Set on screen for a fixed column of seeded rows (denominations): it was not carried forward. */
  seeded?: boolean;
  /** Phase 11 (L302.5): a giver column's second paper heading. */
  gender_label?: Label;
  options?: { value: string; label: Label }[];
  column?: 'left' | 'right';
  min?: number;
  max?: number;
  total?: string;
  /** Formula (docs/formula-spec.md): the item is shown, required and counted only while it is truthy. Its value is kept when hidden. */
  visible_if?: string;
  /** Column: relative width weight and alignment on the paper. */
  width?: number;
  align?: 'left' | 'center' | 'right';
  /** rating: scale (default 1 to 5, step 1) and optional end labels {min, max} (as the server validates them). */
  step?: number;
  labels?: { min?: Label; max?: Label };
  /** static_text: the text to show (falls back to `label`). */
  text?: Label;
  /** calc: treat blank scalar references as 0 (totals that must print 0). */
  blank_as_zero?: boolean;
  /** decimal, percent, calculated: places the print rounds to (0 to 6, L128). Default 1 for a percent, 2 otherwise. */
  decimals?: number;
  /** v2 keys the builder edits (docs/form-definition-v2.md 6.1, tests/definition-keys.json). */
  carry_from?: string;
  running_total?: boolean;
  suggest_from?: { form: string; path: string };
  _notes?: string;
};

export type ColumnDef = FieldDef;
export type RowDef = { key: string; no?: string; label?: Label; type?: FieldType } & FieldDef;

export type SectionDef = {
  /** v2: rows filled from a setting (the cash denominations). */
  seed_rows_from?: unknown;
  id?: string;
  key: string;
  title?: Label;
  layout:
    | 'fields'
    | 'table'
    | 'repeating_table'
    | 'church_table'
    | 'two_column_items'
    | 'matrix'
    | 'blocks'
    | 'narrative'
    | 'declaration'
    | 'sign_off';
  /** v2: the section letter ("A") kept apart from the title. */
  letter?: string;
  page_break_before?: boolean;
  keep_together?: boolean;
  /** fields section only: the print draws it as one table row, each answer a column (L128). */
  print_as?: 'row';
  visible_if?: string;
  /** sign_off layout: the digital confirmations that replace the paper's signature lines (D3). */
  entries?: { role: string; label?: Label }[];
  assigned_role?: string | null;
  review_panel?: boolean;
  visible_to?: string[];
  instructions?: Label;
  fields?: FieldDef[];
  items?: FieldDef[];
  rows?: RowDef[];
  columns?: ColumnDef[];
  column_groups?: { label: Label; columns: string[] }[];
  row_label_column?: string;
  /** church_table: render one card per church row instead of a wide table. */
  card_layout?: boolean;
  printed_rows?: number;
  min_rows?: number;
  totals_label?: Label;
  block_sections?: SectionDef[];
  derive_rows?: { from: string; columns?: Record<string, string>; copy?: string[] };
  personal_data?: 'giving';
  row_numbers?: boolean;
  require_church_rows?: boolean;
  row_checks?: unknown[];
  block_checks?: unknown[];
  /** Phase 11: the expansion key a generated table keeps for the builder (L302.5). */
  rows_from?: unknown;
  columns_from?: unknown;
  _notes?: string;
};

export type FormDefinition = {
  key: string;
  title?: Label;
  cycle?: string;
  subject_level?: string;
  owner_department?: string | null;
  /** 2 for v2 definitions; absent means v1 (the server upgrades on read). */
  schema_version?: number;
  /** v2 entry mode: a whole-district report, a church report, or a district report with a per-church aid. */
  entry_mode?: 'district' | 'per_church' | 'both';
  sections: SectionDef[];
  /** Optional numbered pages of the paper (D22). */
  pages?: { no: number; title?: Label; sections: string[] }[];
  checks?: unknown[];
  display_name?: string | null;
  subtitle?: Label;
  description?: Label;
  instruction?: Label;
  instructions?: Label;
  notes?: Label;
  applies_from?: string | null;
  due_rule?: { offset_days?: number } | null;
  requires_sign_off?: boolean;
  filler?: 'pastorate' | 'treasury';
  /** Phase 11: what the pastor's confirmation needs, e.g. `attachment:deposit_slips` (L305.2). */
  sign_off_requires?: string[];
  row_statuses?: boolean;
  header?: FieldDef[];
  _notes?: string;
  /** The paper layout (D9, D30): a landscape form suggests turning the phone. */
  print?: { paper?: 'A4'; orientation?: 'portrait' | 'landscape'; font_pt?: number; margins_mm?: number | { top?: number; right?: number; bottom?: number; left?: number } };
};

export type Answers = Record<string, any>;

export type Submission = {
  id: number;
  reference_no: string | null;
  form: { key: string; title: string; display_name?: string };
  form_key: string;
  period: { id: number; label: string; due_on: string; ends_on?: string | null } | null;
  district: string | null;
  /** The "not applicable" marks, keyed by field key or block path (absent on older servers). */
  na_flags?: Record<string, unknown> | null;
  /** L186: the status of each church row, derived on the server on every save. */
  church_rows?: { church_id: number; name: string; status: 'not_started' | 'in_progress' | 'filled' }[];
  /** What the report is about; a church report names its church. */
  subject?: {
    type?: string;
    id?: number;
    name?: string;
    church?: { id: number; name: string } | null;
    district?: { id: number; name: string } | null;
    zone?: { id: number; name: string } | null;
  } | null;
  district_id: number | null;
  zone_id: number | null;
  zone: string | null;
  department: { id: number; key?: string; name: string } | null;
  status: 'draft' | 'submitted' | 'returned';
  /** L322.2: the report's period has been marked audited, so it only reads. */
  closed?: 'period_audited' | null;
  display_status: DisplayStatus;
  is_late: boolean;
  completeness_pct: number;
  submitted_at: string | null;
  received_at: string | null;
  /** L123: who marked the report received (null until then; absent from older payloads). */
  received_by?: { id: number; name: string } | null;
  answers_version: number;
  /** D45: the number of the form version the report is on. */
  form_version?: number;
  /** D45: set when a publish moved this draft to a new version; `new_fields` are the paths to highlight. */
  version_moved?: { from_version: number; to_version: number; new_fields: string[]; at: string } | null;
  /** L135: server-filled values of read-only `auto` fields, keyed "<section>.<field>" (same as the print). */
  auto_values?: Record<string, string>;
  answers?: Answers;
  definition?: FormDefinition;
  pastors?: { name: string; phone: string | null; email: string | null }[];
  last_edit?: { user_name: string | null; at: string } | null;
  attachments?: { id: number; field_key: string; mime: string; size: number; banking_date?: string | null; amount?: string | null; currency?: string | null }[];
  recipients?: { label: string; tag: string }[];
  /** Phase 1: what the caller may do with this report (server-decided). */
  can?: { fill?: boolean; edit?: boolean; request_edit?: boolean; return?: boolean; receive?: boolean; waive?: boolean; sign_off?: boolean; review?: boolean };
  /** Phase 1: one receipt per recipient unit (D74, D75). */
  receipts?: { unit: string | { id?: number; key?: string; name?: string }; source: 'manual' | 'auto'; at: string }[];
  /** Who sent the shown version, and when (API_CONTRACT, submission payload). */
  sent?: { by: { id: number; name: string } | null; at: string | null } | null;
  /** D24: the first send, when the shown version is an edit of it. */
  first_sent?: { by: { id: number; name: string } | null; at: string | null } | null;
  /** D24: everyone who changed answers (needs `changed_paths` on every save). */
  contributors?: { id?: number; name: string }[];
  /** Set once the report was edited after it was first sent. */
  edited?: { count: number; at: string | null; by: { id: number; name: string } | null } | null;
  /** L176: when the edit window (D26, D35) closes; null when never opened or closed. */
  edit_window_ends_at?: string | null;
  /** L176: a request to edit after the window, while one waits. */
  edit_request?: { status: 'pending' | 'granted' | 'refused' | string; requested_at: string; grant_ends_at?: string | null } | null;
  /** Who filled it, per paper row of the list (L176). */
  filled_by?: { id?: number; name: string }[];
  /** D3: the treasurer and pastor confirmations of a treasury report; phase 11 adds the slip, the receipt and "Audited". */
  sign_off?: {
    treasurer?: { by: string | null; at: string | null } | null;
    pastor?: { by: string | null; at: string | null } | null;
    finalised_at?: string | null;
    requires?: { condition: string; met: boolean }[];
    deposit_slip_missing?: boolean;
    conference_receipt?: { received_by: string | null; date: string | null; receipt_no: string | null; recorded_by?: { id: number; name: string } | null; recorded_at?: string | null } | null;
    audited?: { by: string | null; at: string | null; period: string | null; status: 'awaiting' | 'approved'; approved: { by: string | null; at: string | null } | null } | null;
  } | null;
  /** L307.4: the figures the server fills from the treasurer's weekly reports, by answer path. */
  rollups?: Record<string, { value: string | null; currency?: string; weeks_final: number; weeks_expected: number; locked?: boolean }>;
};

export type DisplayStatus =
  | 'returned'
  | 'submitted'
  | 'late'
  | 'overdue'
  | 'due_soon'
  | 'draft'
  | 'not_started';

export type MyFormItem = {
  form: { key: string; title: string; cycle?: string; goes_to?: string };
  period: { id: number; label: string; due_on: string; ends_on?: string };
  submission_id: number | null;
  /** L219.2: the stored copy of this version is not read again. */
  answers_version?: number | null;
  display_status: DisplayStatus;
  /** L319.2: a draft started before its period was marked audited: read only, and counted nowhere as owed. */
  closed?: 'period_audited' | null;
  completeness_pct: number;
  submitted_at?: string | null;
  is_late?: boolean;
  /** L173 (API_CONTRACT Phase 6): the owning department, null for officer forms. */
  department?: { key: string; name: string } | null;
  /** Days to the due date counted in the conference time zone (D82); negative when overdue. */
  days_left?: number | null;
  /** The send gate: false while the report cannot be sent yet. */
  send_open?: boolean;
  /** The day the send gate opens, when it is closed. */
  send_opens_on?: string | null;
  /** What the report is about: the view decides which items My Forms shows (L185). */
  subject?: { type: 'church' | 'district' | 'zone' | string; id?: number; name?: string } | null;
  /** True for a report that closes a quarter (a quarterly form, or a monthly form of the quarter's last month). */
  quarter_end?: boolean;
};

export type MyFormsMeta = {
  reminder_days_before: number[];
  reminder_days_after: number[];
};

export type Violation = { id: string; severity: 'error' | 'warning'; message: string; row?: string | null };

export type PreviewResult = {
  answers: Answers;
  completeness: { pct: number; missing: string[] };
  violations: Violation[];
};

/**
 * Localised form labels (spec: `label.lg` fallback `en`). The current app
 * language comes from i18next; labels without a Luganda translation keep
 * their English text.
 */
export function label(text: Label | undefined | null): string {
  if (text == null) return '';
  if (typeof text === 'string') return text;
  const lang = i18n.language;
  if (lang === 'lg' && text.lg) return text.lg;
  return text.en ?? text.lg ?? '';
}
