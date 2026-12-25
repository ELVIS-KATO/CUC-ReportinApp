/** The paper model (API_CONTRACT.md "Phase 4", L109): what `GET /submissions/{id}/paper` returns. */

/** A checkbox group prints every option as a box, ticked or not (D9). */
export type PaperTick = { label: string; ticked: boolean };
export type PaperCell = {
  kind: 'value' | 'calc' | 'dotted' | 'heading';
  text: string | null;
  colspan?: number;
  num?: number;
  money?: boolean;
  /** A percent: `text` is already rounded to `decimals` with "%". */
  percent?: boolean;
  decimals?: number;
  ticks?: PaperTick[];
};
export type PaperColumn = { key: string; label: string; width: number; align: 'left' | 'center' | 'right'; money?: boolean };
export type PaperHeaderCell = { text: string; colspan: number; rowspan: number };
export type PaperRow = { kind: 'data' | 'heading' | 'dotted'; cells: PaperCell[] };

/** The size a block prints at when the PDF fitted its sheet (API_CONTRACT "Phase 4 round 3", D44): `line_pt` is the line pitch in pt. */
export type BlockSize = { font_pt?: number; line_pt?: number };

export type SectionTitleBlock = BlockSize & {
  kind: 'section_title';
  section?: string;
  letter: string | null;
  title: string;
  instructions: string | null;
  page_break_before?: boolean;
  keep_together?: boolean;
  review_panel?: boolean;
  caption?: boolean;
  block?: string | null;
};
export type TableBlock = BlockSize & {
  kind: 'table';
  section?: string;
  /** False: the header prints once and the rows flow (the PDF sets it when the header and three rows cannot share a page). */
  repeat_header?: boolean;
  /** The table's own print size in pt (at least 8) when the PDF printed it smaller to fit (D44); else the page's. */
  font_pt?: number;
  columns: PaperColumn[];
  header_rows: PaperHeaderCell[][];
  rows: PaperRow[];
  totals: { cells: PaperCell[] } | null;
};
export type LineItem = { no: string | null; label: string; value: string | null; heading?: boolean; percent?: boolean; decimals?: number; ticks?: PaperTick[] };
export type LinesBlock = BlockSize & { kind: 'lines'; section?: string; items: LineItem[] };
export type NarrativeBlock = BlockSize & { kind: 'narrative'; section?: string; label: string; text: string | null; lines: number };
/** `role` is set on the form's own text: instructions come first (italic), the footnote last. */
export type NoteBlock = BlockSize & { kind: 'note'; section?: string | null; role?: 'instructions' | 'footnote' | null; text: string };
export type SignOffEntry = { role: string; label: string; name: string | null; at: string | null };
export type SignOffBlock = BlockSize & { kind: 'sign_off'; section?: string; entries: SignOffEntry[] };
export type PageBreakBlock = { kind: 'page_break' };

export type PaperBlock =
  | SectionTitleBlock
  | TableBlock
  | LinesBlock
  | NarrativeBlock
  | NoteBlock
  | SignOffBlock
  | PageBreakBlock;

export type PaperPageSpec = {
  size: string;
  orientation: 'portrait' | 'landscape';
  font_pt: number;
  margins_mm: { top: number; right: number; bottom: number; left: number };
  width_mm: number;
  height_mm: number;
};

export type PaperModel = {
  model: number;
  locale?: string;
  form: { key: string; version: number; entry_mode?: string };
  submission: { id: number; status: string; revision: number | null; latest_revision: number | null };
  page: PaperPageSpec;
  letterhead: { conference: string; lines: string[]; logo_url: string | null; office_use_label: string | null };
  title: string;
  subtitle: string | null;
  title_block: { label: string; value: string | null }[];
  meta: {
    period: string | null;
    subject: string | null;
    subject_level: 'district' | 'zone' | 'church' | null;
    submitted_by: string | null;
    submitted_at: string | null;
    received_at: string | null;
  };
  blocks: PaperBlock[];
  /** The verify link as a QR code (D86): a complete SVG document, or null when the version has no token. */
  qr?: { url: string; svg: string } | null;
  footer: {
    reference_no: string | null;
    version: number | null;
    verify: { code: string; path: string } | null;
    edited: { count: number; at: string | null; by: string | null } | null;
    text: string | null;
  };
  warnings: { id: string; message: string; note: string | null }[];
};

export type VerifyResponse = {
  verify: {
    submission_id: number;
    reference_no: string | null;
    form: { key: string; name: string };
    period: string | null;
    subject: string | null;
    revision: number;
    latest_revision: number;
    is_latest: boolean;
    sent_at: string | null;
  };
  paper: PaperModel;
};

export type Suggestion = { path: string; value: unknown; source: { form_key: string; reference_no: string | null } };
