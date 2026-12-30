import { describe, expect, it } from 'vitest';

import {
  canSignOff,
  combinedOffering,
  combinedSplit,
  declarationTotals,
  denominationAmount,
  editDistance,
  exceptionsOf,
  findGivers,
  fundTotals,
  fundsRemittedTotal,
  localReceived,
  localStatement,
  normaliseName,
  rowTotal,
  similarNames,
  trustRemittance,
  weekStatus,
} from '../src/features/treasury/logic';
import { SAMPLE_CHURCH_WEEKS, SAMPLE_FUNDS, SAMPLE_GIVERS, SAMPLE_ROWS } from '../src/features/treasury/sample';

describe('fund totals (paper cash book)', () => {
  it('adds a receipt row across the fund columns', () => {
    expect(rowTotal(SAMPLE_ROWS[0], SAMPLE_FUNDS)).toBe(120000 + 10000 + 5000 + 10000 + 5000 + 5000);
  });

  it('totals each column and the grand total equals the sum of the row totals', () => {
    const totals = fundTotals(SAMPLE_ROWS, SAMPLE_FUNDS);
    expect(totals.tithe).toBe(120000 + 85000 + 60000 + 200000 + 15000 + 40000);
    const grand = Object.values(totals).reduce((a, b) => a + b, 0);
    expect(grand).toBe(SAMPLE_ROWS.reduce((s, r) => s + rowTotal(r, SAMPLE_FUNDS), 0));
  });

  it('treats a missing amount as zero', () => {
    expect(rowTotal({ amounts: {} }, SAMPLE_FUNDS)).toBe(0);
  });

  it('sums only the combined offering columns', () => {
    const totals = fundTotals(SAMPLE_ROWS, SAMPLE_FUNDS);
    expect(combinedOffering(totals, SAMPLE_FUNDS)).toBe(totals.sabbath_school + totals.birthday + totals.divine);
  });

  it('splits the combined offering so that kept plus remitted is the whole', () => {
    expect(combinedSplit(100001)).toEqual({ remitted: 50001, kept: 50000 });
    const { remitted, kept } = combinedSplit(98765, 50);
    expect(remitted + kept).toBe(98765);
  });

  it('remits trust columns and half of the combined offering, once', () => {
    const totals = fundTotals(SAMPLE_ROWS, SAMPLE_FUNDS);
    const r = trustRemittance(totals, SAMPLE_FUNDS, 'Combined Offerings - 50%');
    expect(r.lines.filter((l) => l.key === 'combined')).toHaveLength(1);
    expect(r.lines.some((l) => l.key === 'camp_expense')).toBe(false);
    expect(r.total).toBe(r.lines.reduce((s, l) => s + l.amount, 0));
    expect(r.total + r.keptCombined + localReceived(totals, SAMPLE_FUNDS, 0)).toBe(
      Object.values(totals).reduce((a, b) => a + b, 0),
    );
  });

  it('adds the funds remitted block', () => {
    expect(fundsRemittedTotal({ cash: 100, bankslipCash: 200, bankslipCheques: 30, cheques: 4 })).toBe(334);
  });

  it('reconciles the local statement and flags a break down that does not match', () => {
    const ok = localStatement({ broughtForward: 180000, receivedForWeek: 70000, payments: 50000, cashInHand: 150000, cashAtBank: 50000 });
    expect(ok.total).toBe(250000);
    expect(ok.balance).toBe(200000);
    expect(ok.breakDownDifference).toBe(0);
    const bad = localStatement({ broughtForward: 0, receivedForWeek: 100, payments: 0, cashInHand: 60, cashAtBank: 0 });
    expect(bad.breakDownDifference).toBe(40);
  });
});

describe('cash declaration totals', () => {
  const denominations = [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50];

  it('multiplies value by quantity and ignores bad quantities', () => {
    expect(denominationAmount(20000, 3)).toBe(60000);
    expect(denominationAmount(20000, 2.9)).toBe(40000);
    expect(denominationAmount(20000, -1)).toBe(0);
    expect(denominationAmount(20000, Number.NaN)).toBe(0);
  });

  it('totals cash and cheques, and checks Trust + Local against TOTAL CASH only (D97)', () => {
    const t = declarationTotals({
      quantities: { '50000': 2, '10000': 3, '500': 4 },
      denominations,
      other: [],
      cheques: [{ reference: 'a', amount: 25000 }, { reference: 'b', amount: -5 }],
      trustFunds: 100000,
      localFunds: 57000,
    });
    expect(t.localCash).toBe(100000 + 30000 + 2000);
    expect(t.chequesTotal).toBe(25000);
    expect(t).not.toHaveProperty('totalBankings');
    // The cheques are not notes and coins: 132,000 counted against 157,000.
    expect(t.difference).toBe(-25000);
  });

  it('reports a shortage or surplus as the difference', () => {
    const t = declarationTotals({ quantities: { '1000': 10 }, denominations, other: [], cheques: [], trustFunds: 6000, localFunds: 6000 });
    expect(t.difference).toBe(-2000);
  });

  it('keeps other currencies per code and never converts them', () => {
    const t = declarationTotals({
      quantities: {},
      denominations,
      other: [
        { currency: 'usd', denomination: 20, quantity: 2 },
        { currency: 'USD', denomination: 5, quantity: 1 },
        { currency: '', denomination: 5, quantity: 1 },
        { currency: 'KES', denomination: 500, quantity: 2 },
      ],
      cheques: [],
      trustFunds: 0,
      localFunds: 0,
    });
    expect(t.otherByCurrency).toEqual({ USD: 45, KES: 1000 });
    expect(t.localCash).toBe(0);
  });
});

describe('type-to-find givers', () => {
  it('matches by start of the name or of any word and ranks the start first', () => {
    expect(findGivers('jan', SAMPLE_GIVERS).map((g) => g.name)).toEqual(['Jane Placeholder']);
    const names = findGivers('place', SAMPLE_GIVERS).map((g) => g.name);
    expect(names).toEqual(['Ann Placeholder', 'Jane Placeholder']);
  });

  it('finds nothing for an empty query', () => {
    expect(findGivers('  ', SAMPLE_GIVERS)).toEqual([]);
  });

  it('honours the limit', () => {
    expect(findGivers('s', SAMPLE_GIVERS, 2)).toHaveLength(2);
  });
});

describe('similar-name warning (D32)', () => {
  it('normalises case, accents and punctuation', () => {
    expect(normaliseName('  JÁNE   Place-holder. ')).toBe('jane place holder');
  });

  it('counts a swap of two letters as one edit', () => {
    expect(editDistance('jane', 'jnae')).toBe(1);
    expect(editDistance('jane', 'janet')).toBe(1);
    expect(editDistance('abc', 'xyz')).toBe(3);
  });

  it('flags the same name typed differently', () => {
    const m = similarNames('JANE PLACEHOLDER', SAMPLE_GIVERS);
    expect(m[0].giver.name).toBe('Jane Placeholder');
    expect(m[0].reason).toBe('same');
  });

  it('flags the same words in another order', () => {
    expect(similarNames('Placeholder Jane', SAMPLE_GIVERS)[0].reason).toBe('reordered');
  });

  it('flags a small spelling difference', () => {
    const m = similarNames('Janet Placeholder', SAMPLE_GIVERS);
    expect(m.map((x) => x.giver.name)).toContain('Jane Placeholder');
    expect(m[0].reason).toBe('close');
  });

  it('flags an added middle name', () => {
    const m = similarNames('Peter K Fictional', SAMPLE_GIVERS);
    expect(m[0].giver.name).toBe('Peter Fictional');
    expect(m[0].reason).toBe('contained');
  });

  it('does not flag a clearly different name', () => {
    expect(similarNames('Zacharias Newcomer', SAMPLE_GIVERS)).toEqual([]);
    expect(similarNames('', SAMPLE_GIVERS)).toEqual([]);
  });

  it('does not treat two different first names that share a surname as the same', () => {
    expect(similarNames('Mary Sampleton', [{ name: 'Paul Sampleton' }])).toEqual([]);
  });
});

describe('sign-off (D3)', () => {
  it('lets the treasurer sign only once the deposit slip is attached', () => {
    expect(canSignOff('treasurer', { treasurer: null, pastor: null, slipAttached: false })).toEqual({ allowed: false, reason: 'needs_slip' });
    expect(canSignOff('treasurer', { treasurer: null, pastor: null, slipAttached: true }).allowed).toBe(true);
  });

  it('lets the pastor sign only after the treasurer', () => {
    expect(canSignOff('pastor', { treasurer: null, pastor: null, slipAttached: true })).toEqual({ allowed: false, reason: 'needs_treasurer' });
    expect(canSignOff('pastor', { treasurer: 'x', pastor: null, slipAttached: true }).allowed).toBe(true);
    expect(canSignOff('pastor', { treasurer: 'x', pastor: 'y', slipAttached: true })).toEqual({ allowed: false, reason: 'already' });
  });

  it('derives the week status', () => {
    expect(weekStatus({ treasurer: null, pastor: null, slipAttached: false }, false)).toBe('not_started');
    expect(weekStatus({ treasurer: null, pastor: null, slipAttached: false }, true)).toBe('draft');
    expect(weekStatus({ treasurer: 't', pastor: null, slipAttached: true }, true)).toBe('awaiting_pastor');
    expect(weekStatus({ treasurer: 't', pastor: 'p', slipAttached: true }, true)).toBe('confirmed');
  });
});

describe('exceptions list (Executive Treasurer)', () => {
  it('finds missing receipts, mismatches, late banking, unusual amounts and money not banked', () => {
    const kinds = exceptionsOf(SAMPLE_CHURCH_WEEKS).map((e) => `${e.church}:${e.kind}`);
    expect(kinds).toContain('Sample Church Two:missing_receipt');
    expect(kinds).toContain('Sample Church Three:mismatch');
    expect(kinds).toContain('Sample Church Three:late_banking');
    expect(kinds).toContain('Sample Church Four:not_banked');
    expect(kinds).toContain('Sample Church Four:unusual_amount');
    expect(kinds.filter((k) => k.startsWith('Sample Church One'))).toEqual([]);
  });

  it('reports the mismatch as declared minus banked', () => {
    const m = exceptionsOf(SAMPLE_CHURCH_WEEKS).find((e) => e.kind === 'mismatch');
    expect(m?.amount).toBe(8000);
  });
});

describe('break down (sample helper)', () => {
  it('makes an amount from the fewest notes and coins', async () => {
    const { breakDown } = await import('../src/features/treasury/logic');
    expect(breakDown(87550, [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50])).toEqual({ '50000': 1, '20000': 1, '10000': 1, '5000': 1, '2000': 1, '500': 1, '50': 1 });
    expect(breakDown(0, [1000])).toEqual({});
  });
});

describe('sample data is consistent', () => {
  it('the by-fund totals add up to the churches\' trust and local totals', async () => {
    const { SAMPLE_FUND_TOTALS } = await import('../src/features/treasury/sample');
    const sum = (kind: 'trust' | 'local') => SAMPLE_FUND_TOTALS.filter((f) => f.kind === kind).reduce((s, f) => s + f.amount, 0);
    expect(sum('trust')).toBe(SAMPLE_CHURCH_WEEKS.reduce((s, c) => s + c.trust, 0));
    expect(sum('local')).toBe(SAMPLE_CHURCH_WEEKS.reduce((s, c) => s + c.local, 0));
  });

  it('every church declared what it received', () => {
    for (const c of SAMPLE_CHURCH_WEEKS) expect(c.declared).toBe(c.trust + c.local);
  });
});
