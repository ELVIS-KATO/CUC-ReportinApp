/**
 * Pure logic behind the treasurer sample screens (L32, D15, D39). No React, no network: every
 * function takes plain values so it is unit-tested in node. The real treasurer logic is phase 11;
 * what is here follows the paper cash book, cash declaration and tithe register in
 * docs/paper-forms/INVENTORY.md rows 17 to 19. Open paper questions (P50, P56 to P58) are marked.
 */

// ------------------------------------------------------------------ fund columns and the cash book

export type FundKind = 'trust' | 'local';

/** One money column of the paper cash book. `combined` marks the three COMBINED OFFERING columns. */
export type FundColumn = { key: string; label: string; kind: FundKind; combined?: boolean };

/** One receipt row: a giver, a receipt number and an amount per fund column. */
export type CashRow = {
  id: string;
  name: string;
  gender: 'M' | 'F' | '';
  receipt: string;
  amounts: Record<string, number>;
};

/** Paper column "Receipt Total": the sum of the fund columns on the row. */
export function rowTotal(row: Pick<CashRow, 'amounts'>, columns: readonly FundColumn[]): number {
  return columns.reduce((sum, c) => sum + (row.amounts[c.key] ?? 0), 0);
}

/** The TOTAL row: one total per fund column. */
export function fundTotals(rows: readonly Pick<CashRow, 'amounts'>[], columns: readonly FundColumn[]): Record<string, number> {
  const out: Record<string, number> = {};
  for (const c of columns) out[c.key] = rows.reduce((sum, r) => sum + (r.amounts[c.key] ?? 0), 0);
  return out;
}

/** Sum of the COMBINED OFFERING columns (Sabbath School, Birthday Thanks, Divine Offering). */
export function combinedOffering(totals: Record<string, number>, columns: readonly FundColumn[]): number {
  return columns.filter((c) => c.combined).reduce((sum, c) => sum + (totals[c.key] ?? 0), 0);
}

/**
 * The remitted share of the combined offering. The paper prints 50% (Q P50 is open: whether column 19 is
 * calculated and what LCB stands for), so the percentage is a parameter. Rounded to whole units
 * (a currency with no decimals); the church keeps the remainder so that kept + remitted always equals the total.
 */
export function combinedSplit(total: number, remittedPercent = 50): { remitted: number; kept: number } {
  const remitted = Math.round((total * remittedPercent) / 100);
  return { remitted, kept: total - remitted };
}

export type TrustLine = { key: string; label: string; amount: number };

/** "Trust Funds Remitted" block: each trust column; the combined offering at its remitted share. */
export function trustRemittance(
  totals: Record<string, number>,
  columns: readonly FundColumn[],
  combinedLabel: string,
  remittedPercent = 50,
): { lines: TrustLine[]; total: number; keptCombined: number } {
  const split = combinedSplit(combinedOffering(totals, columns), remittedPercent);
  const lines: TrustLine[] = [];
  let combinedDone = false;
  for (const c of columns) {
    if (c.combined) {
      if (!combinedDone) {
        lines.push({ key: 'combined', label: combinedLabel, amount: split.remitted });
        combinedDone = true;
      }
    } else if (c.kind === 'trust') {
      lines.push({ key: c.key, label: c.label, amount: totals[c.key] ?? 0 });
    }
  }
  return { lines, total: lines.reduce((s, l) => s + l.amount, 0), keptCombined: split.kept };
}

/** "Funds Remitted" block: cash, bank slips for cash deposits and cheques, cheques; Grand Total. */
export type FundsRemitted = { cash: number; bankslipCash: number; bankslipCheques: number; cheques: number };

export function fundsRemittedTotal(f: FundsRemitted): number {
  return f.cash + f.bankslipCash + f.bankslipCheques + f.cheques;
}

/** "Statement of Local Church Funds": brought forward + received - payments = balance; the break down must equal it. */
export type LocalStatement = {
  broughtForward: number;
  receivedForWeek: number;
  total: number;
  payments: number;
  balance: number;
  cashInHand: number;
  cashAtBank: number;
  /** balance minus (cash in hand + cash at bank); 0 when the statement reconciles. */
  breakDownDifference: number;
};

export function localStatement(input: {
  broughtForward: number;
  receivedForWeek: number;
  payments: number;
  cashInHand: number;
  cashAtBank: number;
}): LocalStatement {
  const total = input.broughtForward + input.receivedForWeek;
  const balance = total - input.payments;
  return {
    ...input,
    total,
    balance,
    breakDownDifference: balance - (input.cashInHand + input.cashAtBank),
  };
}

/** Local money received in the week: the local-fund columns plus the church's kept share of the combined offering. */
export function localReceived(totals: Record<string, number>, columns: readonly FundColumn[], keptCombined: number): number {
  return columns.filter((c) => c.kind === 'local' && !c.combined).reduce((s, c) => s + (totals[c.key] ?? 0), 0) + keptCombined;
}

// ------------------------------------------------------------------ cash declaration

/** Table 1: one fixed denomination from the setting (money.denominations, L5) and the counted quantity. */
export function denominationAmount(value: number, quantity: number): number {
  if (!Number.isFinite(value) || !Number.isFinite(quantity) || quantity < 0) return 0;
  return value * Math.floor(quantity);
}

export type OtherCurrencyLine = { currency: string; denomination: number; quantity: number };
export type ChequeLine = { reference: string; amount: number };

export type DeclarationTotals = {
  /** TOTAL CASH of table 1, in the conference currency. */
  localCash: number;
  /** Table 2 totals per currency code. Not converted: Q P56 (exchange rate) is open. */
  otherByCurrency: Record<string, number>;
  /** Table 3 total (cheques, EFT, mobile money). */
  chequesTotal: number;
  trustFunds: number;
  localFunds: number;
  /** TOTAL BANKINGS = trust + local (paper). */
  totalBankings: number;
  /** Counted money in the conference currency (cash + cheques/EFT/MoMo) */
  counted: number;
  /** counted - totalBankings; 0 when the count equals what is banked (Q P58 asks whether it must). */
  difference: number;
};

export function declarationTotals(input: {
  quantities: Record<string, number>;
  denominations: readonly number[];
  other: readonly OtherCurrencyLine[];
  cheques: readonly ChequeLine[];
  trustFunds: number;
  localFunds: number;
}): DeclarationTotals {
  const localCash = input.denominations.reduce((s, d) => s + denominationAmount(d, input.quantities[String(d)] ?? 0), 0);
  const otherByCurrency: Record<string, number> = {};
  for (const line of input.other) {
    const code = line.currency.trim().toUpperCase();
    if (!code) continue;
    otherByCurrency[code] = (otherByCurrency[code] ?? 0) + denominationAmount(line.denomination, line.quantity);
  }
  const chequesTotal = input.cheques.reduce((s, c) => s + (Number.isFinite(c.amount) && c.amount > 0 ? c.amount : 0), 0);
  const totalBankings = input.trustFunds + input.localFunds;
  const counted = localCash + chequesTotal;
  return {
    localCash,
    otherByCurrency,
    chequesTotal,
    trustFunds: input.trustFunds,
    localFunds: input.localFunds,
    totalBankings,
    counted,
    difference: counted - totalBankings,
  };
}

// ------------------------------------------------------------------ givers: find and similar names (D32)

export type Giver = { id: string; name: string; gender: 'M' | 'F' | ''; ageGroup: 'Ad' | 'Y' | 'C' | ''; phone?: string };

/** Lower-case, accents removed, punctuation to spaces, single spaces. */
export function normaliseName(name: string): string {
  return name
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

/** Edit distance (insert, delete, replace, and swapping two neighbouring letters count as one). */
export function editDistance(a: string, b: string): number {
  const rows = a.length + 1;
  const cols = b.length + 1;
  const d: number[][] = Array.from({ length: rows }, (_, i) => Array.from({ length: cols }, (_, j) => (i === 0 ? j : j === 0 ? i : 0)));
  for (let i = 1; i < rows; i++) {
    for (let j = 1; j < cols; j++) {
      const cost = a[i - 1] === b[j - 1] ? 0 : 1;
      d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + cost);
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
    }
  }
  return d[a.length][b.length];
}

/** Type-to-find: givers whose name starts with, or has a word starting with, what was typed. Best matches first. */
export function findGivers<G extends { name: string }>(query: string, givers: readonly G[], limit = 6): G[] {
  const q = normaliseName(query);
  if (q === '') return [];
  const scored: { giver: G; rank: number }[] = [];
  for (const giver of givers) {
    const n = normaliseName(giver.name);
    const words = n.split(' ');
    let rank = -1;
    if (n === q) rank = 0;
    else if (n.startsWith(q)) rank = 1;
    else if (q.split(' ').every((part) => words.some((w) => w.startsWith(part)))) rank = 2;
    else if (n.includes(q)) rank = 3;
    if (rank >= 0) scored.push({ giver, rank });
  }
  return scored
    .sort((a, b) => a.rank - b.rank || a.giver.name.localeCompare(b.giver.name))
    .slice(0, limit)
    .map((s) => s.giver);
}

export type SimilarReason = 'same' | 'reordered' | 'contained' | 'close';
export type SimilarMatch<G> = { giver: G; reason: SimilarReason };

/**
 * The new-giver step (D32): before a name is added, list existing names that may be the same person.
 * same: identical after normalising (case, accents, punctuation). reordered: same words, other order.
 * contained: all words of the shorter name appear in the longer (a middle name or initial added).
 * close: a small spelling difference (edit distance 1 for up to 8 letters, otherwise 2).
 */
export function similarNames<G extends { name: string }>(name: string, existing: readonly G[]): SimilarMatch<G>[] {
  const n = normaliseName(name);
  if (n === '') return [];
  const words = n.split(' ');
  const out: { match: SimilarMatch<G>; order: number }[] = [];
  for (const giver of existing) {
    const other = normaliseName(giver.name);
    if (other === '') continue;
    const ow = other.split(' ');
    let reason: SimilarReason | null = null;
    if (other === n) reason = 'same';
    else if (words.length > 1 && [...words].sort().join(' ') === [...ow].sort().join(' ')) reason = 'reordered';
    else if (words.length > 1 && ow.length > 1 && words.length !== ow.length) {
      const [short, long] = words.length < ow.length ? [words, ow] : [ow, words];
      if (short.every((w) => long.includes(w))) reason = 'contained';
    }
    if (reason === null) {
      const limit = Math.max(n.length, other.length) <= 8 ? 1 : 2;
      if (editDistance(n, other) <= limit) reason = 'close';
    }
    if (reason !== null) out.push({ match: { giver, reason }, order: { same: 0, reordered: 1, contained: 2, close: 3 }[reason] });
  }
  return out.sort((a, b) => a.order - b.order).map((o) => o.match);
}

// ------------------------------------------------------------------ sign-off (D3)

export type Signer = 'treasurer' | 'pastor';
export type SignOffState = { treasurer: string | null; pastor: string | null; slipAttached: boolean };

/**
 * D3: only the church treasurer and the district pastor (or associate) confirm. The paper's Note 2
 * says signing follows the attached deposit slip, so the pastor can confirm only after the treasurer
 * has confirmed and the slip is attached.
 */
export function canSignOff(signer: Signer, state: SignOffState): { allowed: boolean; reason?: 'already' | 'needs_slip' | 'needs_treasurer' } {
  if (state[signer]) return { allowed: false, reason: 'already' };
  if (signer === 'treasurer') return state.slipAttached ? { allowed: true } : { allowed: false, reason: 'needs_slip' };
  if (!state.treasurer) return { allowed: false, reason: 'needs_treasurer' };
  return { allowed: true };
}

export type WeekStatus = 'not_started' | 'draft' | 'awaiting_pastor' | 'confirmed';

export function weekStatus(state: SignOffState, hasEntries: boolean): WeekStatus {
  if (state.treasurer && state.pastor) return 'confirmed';
  if (state.treasurer) return 'awaiting_pastor';
  return hasEntries ? 'draft' : 'not_started';
}

// ------------------------------------------------------------------ Executive Treasurer: exceptions

export type ChurchWeek = {
  church: string;
  trust: number;
  local: number;
  /** Receipt numbers entered on the cash book, and how many rows have no receipt. */
  rowsWithoutReceipt: number;
  declared: number | null;
  banked: number | null;
  bankedLate: boolean;
  /** Largest single row compared with the church's usual largest row. */
  largestRow: number;
  usualLargestRow: number;
};

export type ExceptionKind = 'missing_receipt' | 'mismatch' | 'late_banking' | 'unusual_amount' | 'not_banked';
export type ExceptionItem = { church: string; kind: ExceptionKind; amount?: number };

/** The exceptions list of D39: missing receipts, mismatches, late banking, unusual amounts. */
export function exceptionsOf(weeks: readonly ChurchWeek[]): ExceptionItem[] {
  const out: ExceptionItem[] = [];
  for (const w of weeks) {
    if (w.rowsWithoutReceipt > 0) out.push({ church: w.church, kind: 'missing_receipt', amount: w.rowsWithoutReceipt });
    if (w.banked === null) out.push({ church: w.church, kind: 'not_banked' });
    else if (w.declared !== null && w.declared !== w.banked) out.push({ church: w.church, kind: 'mismatch', amount: w.declared - w.banked });
    if (w.bankedLate) out.push({ church: w.church, kind: 'late_banking' });
    if (w.usualLargestRow > 0 && w.largestRow > w.usualLargestRow * 3) out.push({ church: w.church, kind: 'unusual_amount', amount: w.largestRow });
  }
  return out;
}

/** Share of `part` in `whole` as a whole percent; 0 when there is nothing. */
export function percentOf(part: number, whole: number): number {
  return whole > 0 ? Math.round((part / whole) * 100) : 0;
}

/** Sample helper: the fewest notes and coins (greedy, highest first) that make `amount`; what cannot be made stays out. */
export function breakDown(amount: number, denominations: readonly number[]): Record<string, number> {
  const out: Record<string, number> = {};
  let left = Math.max(0, Math.floor(amount));
  for (const d of [...denominations].sort((a, b) => b - a)) {
    if (d <= 0) continue;
    const n = Math.floor(left / d);
    if (n > 0) out[String(d)] = n;
    left -= n * d;
  }
  return out;
}
