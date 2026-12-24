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
  | 'single_choice'
  | 'calculated'
  | 'declaration'
  | 'auto'
  | 'choice'
  | 'multi_choice'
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
  default_expr?: string;
  prefill?: string;
  read_only?: boolean;
  carry_forward?: boolean;
  options?: { value: string; label: Label }[];
  column?: 'left' | 'right';
  min?: number;
  max?: number;
  total?: string;
  /** calc: treat blank scalar references as 0 (totals that must print 0). */
  blank_as_zero?: boolean;
};

export type ColumnDef = FieldDef;
export type RowDef = { key: string; no?: string; label?: Label; type?: FieldType } & FieldDef;

export type SectionDef = {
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
    | 'declaration';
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
  derive_rows?: { from: string; columns?: Record<string, string> };
};

export type FormDefinition = {
  key: string;
  title?: Label;
  cycle?: string;
  subject_level?: string;
  owner_department?: string | null;
  sections: SectionDef[];
  checks?: unknown[];
  /** The paper layout (D9, D30): a landscape form suggests turning the phone. */
  print?: { orientation?: 'portrait' | 'landscape' };
};

export type Answers = Record<string, any>;

export type Submission = {
  id: number;
  reference_no: string | null;
  form: { key: string; title: string; display_name?: string };
  form_key: string;
  period: { id: number; label: string; due_on: string } | null;
  district: string | null;
  district_id: number | null;
  zone_id: number | null;
  zone: string | null;
  department: { id: number; key?: string; name: string } | null;
  status: 'draft' | 'submitted' | 'returned';
  display_status: DisplayStatus;
  is_late: boolean;
  completeness_pct: number;
  submitted_at: string | null;
  received_at: string | null;
  answers_version: number;
  answers?: Answers;
  definition?: FormDefinition;
  pastors?: { name: string; phone: string | null; email: string | null }[];
  last_edit?: { user_name: string | null; at: string } | null;
  attachments?: { id: number; field_key: string; mime: string; size: number }[];
  recipients?: { label: string; tag: string }[];
  /** Phase 1: what the caller may do with this report (server-decided). */
  can?: { edit?: boolean; request_edit?: boolean; return?: boolean; receive?: boolean; waive?: boolean; sign_off?: boolean; review?: boolean };
  /** Phase 1: one receipt per recipient unit (D74, D75). */
  receipts?: { unit: string | { id?: number; key?: string; name?: string }; source: 'manual' | 'auto'; at: string }[];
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
  period: { id: number; label: string; due_on: string };
  submission_id: number | null;
  display_status: DisplayStatus;
  completeness_pct: number;
  submitted_at?: string | null;
  is_late?: boolean;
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
