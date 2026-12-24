/**
 * SAMPLE data for the treasurer screens (L32). Nothing here is real and nothing is fetched: every
 * name, church and amount is invented, and the screens say so in a banner. The fund columns are the
 * paper cash book's, labelled as sample because the conference's fund list is set up in phase 11 (Q20); the paper
 * wording is kept as printed so the owner can compare with the book.
 */
import type { CashRow, ChurchWeek, FundColumn, Giver, OtherCurrencyLine, ChequeLine, SignOffState } from './logic';

/** The Sabbath the sample week is about (a Saturday). */
export const SAMPLE_SABBATH = '2026-12-19';

export const SAMPLE_CHURCH = 'Sample Church';
export const SAMPLE_DISTRICT = 'Sample District';

/** Paper cash book, columns 5 to 19. Columns 15 to 18 are blank on paper and headed by hand (local funds). */
export const SAMPLE_FUNDS: FundColumn[] = [
  { key: 'tithe', label: 'Tithe', kind: 'trust' },
  { key: 'camp_offering', label: 'Camp Meeting Offering', kind: 'trust' },
  { key: 'sabbath_school', label: 'Sabbath School', kind: 'trust', combined: true },
  { key: 'birthday', label: 'Birthday Thanks', kind: 'trust', combined: true },
  { key: 'divine', label: 'Divine Offering', kind: 'trust', combined: true },
  { key: 'thirteenth', label: '13th Sabbath', kind: 'trust' },
  { key: 'gc_session', label: 'GC Session', kind: 'trust' },
  { key: 'hospital', label: 'Kireka Adv. Hospital (Eddwaliro)', kind: 'trust' },
  { key: 'prime_radio', label: 'Prime Radio', kind: 'trust' },
  { key: 'camp_expense', label: 'Camp Meeting Expense', kind: 'local' },
  { key: 'local_a', label: 'Social welfare', kind: 'local' },
  { key: 'local_b', label: 'Lunch', kind: 'local' },
  { key: 'local_c', label: 'Local fund C', kind: 'local' },
  { key: 'local_d', label: 'Local fund D', kind: 'local' },
];

/** Obviously fictional givers. "Jane Placeholder" and "Janet Placeholder" exist to show the similar-name warning. */
export const SAMPLE_GIVERS: Giver[] = [
  { id: 'g01', name: 'Jane Placeholder', gender: 'F', ageGroup: 'Ad', phone: '0700 000 001' },
  { id: 'g02', name: 'Joe Example', gender: 'M', ageGroup: 'Ad', phone: '0700 000 002' },
  { id: 'g03', name: 'Mary Sampleton', gender: 'F', ageGroup: 'Ad' },
  { id: 'g04', name: 'Peter Fictional', gender: 'M', ageGroup: 'Ad', phone: '0700 000 004' },
  { id: 'g05', name: 'Ruth Testwell', gender: 'F', ageGroup: 'Y' },
  { id: 'g06', name: 'Sam Dummy', gender: 'M', ageGroup: 'Y', phone: '0700 000 006' },
  { id: 'g07', name: 'Tina Mockingbird', gender: 'F', ageGroup: 'Ad' },
  { id: 'g08', name: 'Paul Sampleton', gender: 'M', ageGroup: 'Ad', phone: '0700 000 008' },
  { id: 'g09', name: 'Ann Placeholder', gender: 'F', ageGroup: 'C' },
  { id: 'g10', name: 'Ben Example Junior', gender: 'M', ageGroup: 'Y' },
];

const row = (id: string, name: string, gender: CashRow['gender'], receipt: string, amounts: CashRow['amounts']): CashRow => ({ id, name, gender, receipt, amounts });

/** This Sabbath's cash book rows (sample). The last row has no receipt on purpose, to show up in the exceptions list. */
export const SAMPLE_ROWS: CashRow[] = [
  row('r1', 'Jane Placeholder', 'F', '4001', { tithe: 120000, camp_offering: 10000, sabbath_school: 5000, birthday: 0, divine: 10000, thirteenth: 5000, local_a: 5000 }),
  row('r2', 'Joe Example', 'M', '4002', { tithe: 85000, sabbath_school: 2000, divine: 5000, prime_radio: 2000, local_b: 3000 }),
  row('r3', 'Mary Sampleton', 'F', '4003', { tithe: 60000, camp_offering: 5000, sabbath_school: 1000, birthday: 5000, divine: 5000, hospital: 2000 }),
  row('r4', 'Peter Fictional', 'M', '4004', { tithe: 200000, camp_offering: 20000, sabbath_school: 5000, divine: 20000, thirteenth: 10000, gc_session: 5000, local_a: 10000 }),
  row('r5', 'Ruth Testwell', 'F', '4005', { tithe: 15000, sabbath_school: 1000, divine: 2000, camp_expense: 2000 }),
  row('r6', 'Loose cash', '', '4006', { divine: 38000, sabbath_school: 12000, local_b: 8000 }),
  row('r7', 'Sam Dummy', 'M', '', { tithe: 40000, sabbath_school: 1000, divine: 3000 }),
];

export const SAMPLE_SIGN_OFF: SignOffState = { treasurer: null, pastor: null, slipAttached: false };

export const SAMPLE_OTHER_CURRENCY: OtherCurrencyLine[] = [
  { currency: 'USD', denomination: 20, quantity: 1 },
  { currency: 'KES', denomination: 500, quantity: 2 },
];

export const SAMPLE_CHEQUES: ChequeLine[] = [{ reference: 'MoMo sample 0001', amount: 50000 }];

/** The book's opening local balance for the week and the payments made (sample). */
export const SAMPLE_LOCAL = { broughtForward: 180000, payments: 45000, cashInHand: 100000, cashAtBank: 0 };

/** A past week for History: the sample rows scaled by `factor`, so every figure of the week is computed from its rows. */
export const SAMPLE_HISTORY: { sabbath: string; factor: number; status: 'confirmed' | 'awaiting_pastor' }[] = [
  { sabbath: '2026-12-12', factor: 1.1, status: 'confirmed' },
  { sabbath: '2026-12-05', factor: 0.95, status: 'confirmed' },
  { sabbath: '2026-11-28', factor: 1.2, status: 'confirmed' },
  { sabbath: '2026-11-21', factor: 1.0, status: 'confirmed' },
  { sabbath: '2026-11-14', factor: 0.9, status: 'confirmed' },
  { sabbath: '2026-11-07', factor: 1.15, status: 'confirmed' },
];

/** Rows with every amount multiplied by `factor` and rounded to the nearest 500. */
export function scaleRows(rows: readonly CashRow[], factor: number): CashRow[] {
  return rows.map((r) => ({
    ...r,
    id: `${r.id}-h${factor}`,
    amounts: Object.fromEntries(Object.entries(r.amounts).map(([k, v]) => [k, Math.round((v * factor) / 500) * 500])),
  }));
}

/** The Executive Treasurer's view: invented churches for one Sabbath. */
export const SAMPLE_CHURCH_WEEKS: ChurchWeek[] = [
  { church: 'Sample Church One', trust: 520000, local: 90000, rowsWithoutReceipt: 0, declared: 610000, banked: 610000, bankedLate: false, largestRow: 200000, usualLargestRow: 180000 },
  { church: 'Sample Church Two', trust: 340000, local: 52000, rowsWithoutReceipt: 2, declared: 392000, banked: 392000, bankedLate: false, largestRow: 90000, usualLargestRow: 100000 },
  { church: 'Sample Church Three', trust: 410000, local: 38000, rowsWithoutReceipt: 0, declared: 448000, banked: 440000, bankedLate: true, largestRow: 120000, usualLargestRow: 110000 },
  { church: 'Sample Church Four', trust: 150000, local: 24000, rowsWithoutReceipt: 0, declared: 174000, banked: null, bankedLate: false, largestRow: 150000, usualLargestRow: 40000 },
  { church: 'Sample Church Five', trust: 275000, local: 41000, rowsWithoutReceipt: 0, declared: 316000, banked: 316000, bankedLate: false, largestRow: 80000, usualLargestRow: 85000 },
];

/** Executive Treasurer: the five sample churches' totals by fund (trust funds are the remitted amounts). They add up to the churches' trust and local totals; a test checks it. */
export const SAMPLE_FUND_TOTALS: { key: string; kind: 'trust' | 'local'; amount: number }[] = [
  { key: 'tithe', kind: 'trust', amount: 900000 },
  { key: 'camp_offering', kind: 'trust', amount: 150000 },
  { key: 'combined', kind: 'trust', amount: 330000 },
  { key: 'thirteenth', kind: 'trust', amount: 140000 },
  { key: 'gc_session', kind: 'trust', amount: 60000 },
  { key: 'hospital', kind: 'trust', amount: 70000 },
  { key: 'prime_radio', kind: 'trust', amount: 45000 },
  { key: 'camp_expense', kind: 'local', amount: 25000 },
  { key: 'local_a', kind: 'local', amount: 90000 },
  { key: 'local_b', kind: 'local', amount: 60000 },
  { key: 'local_c', kind: 'local', amount: 40000 },
  { key: 'local_d', kind: 'local', amount: 30000 },
];
