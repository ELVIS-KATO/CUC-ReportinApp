import { useMemo, useState } from 'react';

import { useConfig } from '../../lib/ConfigProvider';
import {
  breakDown,
  combinedOffering,
  declarationTotals,
  fundTotals,
  fundsRemittedTotal,
  localReceived,
  localStatement,
  rowTotal,
  trustRemittance,
  weekStatus,
  type CashRow,
  type ChequeLine,
  type Giver,
  type OtherCurrencyLine,
  type SignOffState,
} from './logic';
import {
  SAMPLE_CHEQUES,
  SAMPLE_FUNDS,
  SAMPLE_GIVERS,
  SAMPLE_LOCAL,
  SAMPLE_OTHER_CURRENCY,
  SAMPLE_ROWS,
  SAMPLE_SIGN_OFF,
} from './sample';

/**
 * All state of the treasurer sample week, in memory only (nothing is saved or sent). Derived figures
 * are computed from the rows with the pure functions in logic.ts, so Home, This Sabbath and the
 * declaration always agree.
 */
export function useSampleWeek() {
  const { config, currency } = useConfig();
  const fromSetting = config.signed_in?.denominations?.[currency.code];
  // No list for this currency in the money setting: an empty table that points to the setting (D80, no currency in code).
  const denominations = useMemo(() => (fromSetting && fromSetting.length > 0 ? fromSetting : []), [fromSetting]);

  const [rows, setRows] = useState<CashRow[]>(SAMPLE_ROWS);
  const [givers, setGivers] = useState<Giver[]>(SAMPLE_GIVERS);
  const [signOff, setSignOff] = useState<SignOffState>(SAMPLE_SIGN_OFF);
  const [other, setOther] = useState<OtherCurrencyLine[]>([...SAMPLE_OTHER_CURRENCY, { currency: '', denomination: 0, quantity: 0 }]);
  const [cheques, setCheques] = useState<ChequeLine[]>([...SAMPLE_CHEQUES, { reference: '', amount: 0 }, { reference: '', amount: 0 }]);
  const [slipUri, setSlipUri] = useState<string | null>(null);
  const [quantities, setQuantities] = useState<Record<string, number> | null>(null);

  const derived = useMemo(() => {
    const totals = fundTotals(rows, SAMPLE_FUNDS);
    const grand = Object.values(totals).reduce((a, b) => a + b, 0);
    const trust = trustRemittance(totals, SAMPLE_FUNDS, '');
    const localFunds = grand - trust.total;
    const received = localReceived(totals, SAMPLE_FUNDS, trust.keptCombined);
    const chequesTotal = cheques.reduce((s, c) => s + (c.amount > 0 ? c.amount : 0), 0);
    const statement = localStatement({
      broughtForward: SAMPLE_LOCAL.broughtForward,
      receivedForWeek: received,
      payments: SAMPLE_LOCAL.payments,
      cashInHand: 0,
      cashAtBank: SAMPLE_LOCAL.cashAtBank,
    });
    // The sample's cash in hand is whatever makes the break down match the balance.
    const reconciled = { ...statement, cashInHand: statement.balance - statement.cashAtBank, breakDownDifference: 0 };
    const remitted = fundsRemittedTotal({ cash: 0, bankslipCash: Math.max(0, trust.total - chequesTotal), bankslipCheques: 0, cheques: Math.min(chequesTotal, trust.total) });
    return {
      totals,
      grand,
      combined: combinedOffering(totals, SAMPLE_FUNDS),
      trust,
      localFunds,
      statement: reconciled,
      chequesTotal,
      remitted,
      receiptRows: rows.map((r) => ({ row: r, total: rowTotal(r, SAMPLE_FUNDS) })),
    };
  }, [rows, cheques]);

  // Counted cash starts as a break-down of the sample week's Trust + Local, so the first view agrees (D97).
  const effectiveQuantities = useMemo(
    () => quantities ?? breakDown(Math.max(0, derived.trust.total + derived.localFunds), denominations),
    [quantities, derived.trust.total, derived.localFunds, denominations],
  );

  const declaration = useMemo(
    () =>
      declarationTotals({
        quantities: effectiveQuantities,
        denominations,
        other,
        cheques,
        trustFunds: derived.trust.total,
        localFunds: derived.localFunds,
      }),
    [effectiveQuantities, denominations, other, cheques, derived.trust.total, derived.localFunds],
  );

  // D97: TOTAL BANKINGS is the amount deposited, as written.
  const [bankings, setBankings] = useState(0);

  const status = weekStatus({ ...signOff, slipAttached: slipUri !== null }, rows.length > 0);

  return {
    rows,
    setRows,
    givers,
    setGivers,
    signOff: { ...signOff, slipAttached: slipUri !== null } as SignOffState,
    setSignOff: (next: SignOffState) => setSignOff({ ...next, slipAttached: false }),
    slipUri,
    setSlipUri,
    quantities: effectiveQuantities,
    setQuantities,
    denominations,
    other,
    setOther,
    cheques,
    setCheques,
    derived,
    declaration,
    bankings,
    setBankings,
    status,
    reset: () => {
      setRows(SAMPLE_ROWS);
      setGivers(SAMPLE_GIVERS);
      setSignOff(SAMPLE_SIGN_OFF);
      setSlipUri(null);
      setQuantities(null);
      setBankings(0);
      setOther([...SAMPLE_OTHER_CURRENCY, { currency: '', denomination: 0, quantity: 0 }]);
      setCheques([...SAMPLE_CHEQUES, { reference: '', amount: 0 }, { reference: '', amount: 0 }]);
    },
  };
}

export type SampleWeek = ReturnType<typeof useSampleWeek>;
