import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuCheckbox } from '../../ui/NeuCheckbox';
import { NeuInput } from '../../ui/NeuInput';
import { Overlay } from '../../ui/Overlay';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { EmptyState } from '../../ui/states';
import { useToast } from '../../ui/ToastProvider';
import { findGivers, rowTotal, similarNames, type CashRow, type Giver, type SimilarReason } from './logic';
import { PaperBlock, PaperGrid, useMoney, type BlockLine, type GridColumn, type GridRow } from './parts';
import { SAMPLE_FUNDS } from './sample';
import type { SampleWeek } from './state';

/** This Sabbath: the paper cash book with the type-to-find givers list and the new-giver step (D32). */
export function SabbathView({ week }: { week: SampleWeek }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const { cell, money } = useMoney();
  const [query, setQuery] = useState('');
  const [picked, setPicked] = useState<Giver | null>(null);
  const [newGiverOpen, setNewGiverOpen] = useState(false);
  const matches = useMemo(() => findGivers(query, week.givers), [query, week.givers]);
  const typed = query.trim();
  const showList = typed !== '' && picked === null;

  const columns: GridColumn[] = [
    { key: 'name', label: t('treasury.book.name'), width: 190 },
    { key: 'gender', label: t('treasury.book.gender'), width: 80, align: 'center' },
    { key: 'receipt', label: t('treasury.book.receipt_no'), width: 110 },
    { key: 'total', label: t('treasury.book.receipt_total'), width: 120, align: 'right' },
    ...SAMPLE_FUNDS.map<GridColumn>((f) => ({
      key: f.key,
      label: f.label,
      width: 124,
      align: 'right',
      group: f.combined ? t('treasury.book.combined_group') : undefined,
    })),
  ];

  const remove = (row: CashRow) => {
    week.setRows(week.rows.filter((r) => r.id !== row.id));
    toast.info(t('treasury.entry.removed'));
  };

  const gridRows: GridRow[] = [
    ...week.rows.map((r) => ({
      key: r.id,
      cells: {
        name: (
          <View style={styles.nameCell}>
            <Text style={[styles.nameText, { color: theme.text }]} numberOfLines={2}>{r.name}</Text>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={t('treasury.book.remove_row', { name: r.name })}
              onPress={() => remove(r)}
              style={styles.removeBtn}
              hitSlop={4}
            >
              <Text style={[styles.removeGlyph, { color: theme.danger }]}>×</Text>
            </Pressable>
          </View>
        ),
        gender: r.gender,
        receipt: r.receipt === '' ? '—' : r.receipt,
        total: cell(rowTotal(r, SAMPLE_FUNDS)),
        ...Object.fromEntries(SAMPLE_FUNDS.map((f) => [f.key, r.amounts[f.key] ? cell(r.amounts[f.key]) : ''])),
      },
    })),
    {
      key: 'total',
      total: true,
      cells: {
        name: t('treasury.book.total'),
        gender: '',
        receipt: '',
        total: cell(week.derived.grand),
        ...Object.fromEntries(SAMPLE_FUNDS.map((f) => [f.key, cell(week.derived.totals[f.key] ?? 0)])),
      },
    },
  ];

  const d = week.derived;
  const trustLines: BlockLine[] = [
    ...d.trust.lines.map((l) => ({ key: l.key, label: l.key === 'combined' ? t('treasury.book.combined_remitted') : l.label, value: money(l.amount) })),
    { key: 'total', label: t('treasury.book.total_remitted'), value: money(d.trust.total), strong: true },
  ];
  const remittedLines: BlockLine[] = [
    { key: 'cash', label: t('treasury.book.cash'), value: money(0) },
    { key: 'slip_cash', label: t('treasury.book.bankslip_cash'), value: money(Math.max(0, d.trust.total - d.chequesTotal)) },
    { key: 'slip_chq', label: t('treasury.book.bankslip_cheques'), value: money(0) },
    { key: 'chq', label: t('treasury.book.cheques'), value: money(Math.min(d.chequesTotal, d.trust.total)) },
    { key: 'grand', label: t('treasury.book.grand_total'), value: money(d.remitted), strong: true },
  ];
  const s = d.statement;
  const statementLines: BlockLine[] = [
    { key: 'bf', label: t('treasury.book.brought_forward'), value: money(s.broughtForward) },
    { key: 'rw', label: t('treasury.book.received_week'), value: money(s.receivedForWeek) },
    { key: 'tot', label: t('treasury.book.statement_total'), value: money(s.total), strong: true },
    { key: 'pay', label: t('treasury.book.less_payment'), value: money(s.payments) },
    { key: 'bal', label: t('treasury.book.balance_end'), value: money(s.balance), strong: true },
    { key: 'ch', label: t('treasury.book.cash_in_hand'), value: money(s.cashInHand) },
    { key: 'cb', label: t('treasury.book.cash_at_bank'), value: money(s.cashAtBank) },
  ];

  return (
    <View style={styles.wrap}>
      {/* Find a giver (D32): type, pick, a receipt panel opens with the person's details filled in. */}
      <GlassCard style={styles.findCard}>
        <Text style={[styles.label, { color: theme.text }]}>{t('treasury.entry.find_label')}</Text>
        <View style={[styles.findBox, { backgroundColor: theme.field, borderBottomColor: theme.border }]}>
          <TextInput
            value={query}
            onChangeText={(v) => {
              setQuery(v);
              setPicked(null);
            }}
            accessibilityLabel={t('treasury.entry.find_label')}
            placeholder={t('treasury.entry.find_placeholder')}
            placeholderTextColor={theme.textSoft}
            autoCapitalize="words"
            autoCorrect={false}
            style={[styles.findInput, { color: theme.text }]}
            testID="find-giver"
          />
        </View>
        {picked === null && !showList ? <Text style={[styles.helper, { color: theme.textSoft }]}>{t('treasury.entry.find_hint')}</Text> : null}
        {showList ? (
          <View accessibilityRole="list" style={styles.list}>
            {matches.map((g) => (
              <Pressable
                key={g.id}
                accessibilityRole="button"
                accessibilityLabel={g.name}
                onPress={() => {
                  setPicked(g);
                  setQuery(g.name);
                }}
                style={({ pressed }) => [styles.option, { borderTopColor: theme.border }, pressed && { backgroundColor: theme.hover }]}
              >
                <Text style={[styles.optionText, { color: theme.text }]}>{g.name}</Text>
                <Text style={[styles.optionHint, { color: theme.textSoft }]}>{[g.gender, g.ageGroup].filter(Boolean).join(' · ')}</Text>
              </Pressable>
            ))}
            {matches.length === 0 ? <Text style={[styles.helper, { color: theme.textSoft }]}>{t('treasury.entry.no_match')}</Text> : null}
            <View style={[styles.addRow, { borderTopColor: theme.border }]}>
              <NeuButton title={t('treasury.entry.add_new')} variant="secondary" size="sm" onPress={() => setNewGiverOpen(true)} />
            </View>
          </View>
        ) : null}
      </GlassCard>

      {picked ? (
        <ReceiptPanel
          giver={picked}
          week={week}
          onDone={() => {
            setPicked(null);
            setQuery('');
          }}
        />
      ) : null}

      <NewGiverDialog
        visible={newGiverOpen}
        initialName={typed}
        week={week}
        onClose={() => setNewGiverOpen(false)}
        onAdded={(g) => {
          setNewGiverOpen(false);
          setPicked(g);
          setQuery(g.name);
        }}
      />

      <View style={styles.bookHead}>
        <Text accessibilityRole="header" style={[styles.bookTitle, { color: theme.text }]}>{t('treasury.book.title')}</Text>
        <Text style={[styles.helper, { color: theme.textSoft }]}>
          {week.rows.length > 0 ? t('treasury.book.scroll_hint') : ''}
        </Text>
      </View>
      {week.rows.length === 0 ? (
        <GlassCard><EmptyState icon="forms" title={t('treasury.book.no_rows')} hint={t('treasury.book.no_rows_hint')} /></GlassCard>
      ) : (
        <PaperGrid columns={columns} rows={gridRows} label={t('treasury.book.title')} />
      )}

      <View style={styles.blocks}>
        <PaperBlock
          title={t('treasury.book.participants')}
          lines={[{ key: 'n', label: t('treasury.book.participants'), value: String(week.rows.filter((r) => week.givers.some((g) => g.name === r.name)).length), strong: true }]}
        />
        <PaperBlock title={t('treasury.book.trust_remitted')} lines={trustLines} />
        <PaperBlock title={t('treasury.book.funds_remitted')} lines={remittedLines} />
        <PaperBlock title={t('treasury.book.local_statement')} lines={statementLines} />
      </View>
    </View>
  );
}

/** The receipt panel: one money field per fund column, in the paper's order. */
function ReceiptPanel({ giver, week, onDone }: { giver: Giver; week: SampleWeek; onDone: () => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const { currency } = useMoney();
  const [receipt, setReceipt] = useState('');
  const [amounts, setAmounts] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | undefined>();
  const symbol = currency.symbol || currency.code || undefined;

  const add = () => {
    const parsed: Record<string, number> = {};
    for (const [k, v] of Object.entries(amounts)) {
      const n = Number(v.replace(/,/g, ''));
      if (Number.isFinite(n) && n > 0) parsed[k] = n;
    }
    if (Object.keys(parsed).length === 0) {
      setError(t('treasury.entry.nothing_entered'));
      return;
    }
    week.setRows([...week.rows, { id: `r${Date.now()}`, name: giver.name, gender: giver.gender, receipt: receipt.trim(), amounts: parsed }]);
    toast.success(t('treasury.entry.added', { name: giver.name }));
    onDone();
  };

  return (
    <GlassCard style={styles.receipt}>
      <Text accessibilityRole="header" style={[styles.bookTitle, { color: theme.text }]}>{t('treasury.entry.receipt_title', { name: giver.name })}</Text>
      <NeuInput
        label={t('treasury.entry.receipt_number')}
        value={receipt}
        onChangeText={setReceipt}
        helper={receipt.trim() === '' ? t('treasury.entry.receipt_number_missing') : undefined}
      />
      <View style={styles.fundGrid}>
        {SAMPLE_FUNDS.map((f) => (
          <View key={f.key} style={styles.fundField}>
            <NeuInput
              label={f.label}
              variant="money"
              currency={symbol}
              value={amounts[f.key] ?? ''}
              onChangeText={(v) => {
                setError(undefined);
                setAmounts((a) => ({ ...a, [f.key]: v }));
              }}
              accessibilityLabel={t('treasury.entry.amount_label', { fund: f.label })}
            />
          </View>
        ))}
      </View>
      {error ? <Text accessibilityRole="alert" style={[styles.error, { color: theme.danger }]}>{error}</Text> : null}
      <View style={styles.actions}>
        <NeuButton title={t('treasury.entry.add_receipt')} onPress={add} />
        <NeuButton title={t('treasury.entry.cancel')} variant="ghost" onPress={onDone} />
      </View>
    </GlassCard>
  );
}

const REASON_KEY: Record<SimilarReason, string> = {
  same: 'treasury.newgiver.reason_same',
  reordered: 'treasury.newgiver.reason_reordered',
  contained: 'treasury.newgiver.reason_contained',
  close: 'treasury.newgiver.reason_close',
};

/** The new-giver step (D32): warns about similar existing names before adding, and records the notice and consent (D32 notice). */
function NewGiverDialog({
  visible,
  initialName,
  week,
  onClose,
  onAdded,
}: {
  visible: boolean;
  initialName: string;
  week: SampleWeek;
  onClose: () => void;
  onAdded: (g: Giver) => void;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const [name, setName] = useState('');
  const [gender, setGender] = useState<'M' | 'F'>('F');
  const [age, setAge] = useState<'Ad' | 'Y' | 'C'>('Ad');
  const [consent, setConsent] = useState(false);
  const [error, setError] = useState<string | undefined>();
  const [seen, setSeen] = useState(false);
  if (visible && !seen) {
    setSeen(true);
    setName(initialName);
    setConsent(false);
    setError(undefined);
  }
  if (!visible && seen) setSeen(false);

  const similar = useMemo(() => similarNames(name, week.givers), [name, week.givers]);

  const save = () => {
    if (name.trim() === '') return setError(t('treasury.newgiver.name_needed'));
    if (!consent) return setError(t('treasury.newgiver.consent_needed'));
    const giver: Giver = { id: `g${Date.now()}`, name: name.trim(), gender, ageGroup: age };
    week.setGivers([...week.givers, giver]);
    toast.success(t('treasury.newgiver.added', { name: giver.name }));
    onAdded(giver);
  };

  return (
    <Overlay visible={visible} onClose={onClose} variant="dialog" title={t('treasury.newgiver.title')}>
      <View style={styles.dialogBody}>
        <NeuInput label={t('treasury.newgiver.name')} value={name} onChangeText={(v) => { setName(v); setError(undefined); }} autoCapitalize="words" />
        {similar.length > 0 ? (
          <View accessibilityRole="alert" style={[styles.similar, { backgroundColor: theme.infoBg, borderColor: theme.border }]}>
            <Text style={[styles.similarTitle, { color: theme.text }]}>{t('treasury.newgiver.similar_title')}</Text>
            <Text style={[styles.helper, { color: theme.textSoft }]}>{t('treasury.newgiver.similar_text')}</Text>
            {similar.map((m) => (
              <View key={m.giver.id} style={[styles.similarRow, { borderTopColor: theme.border }]}>
                <View style={{ flex: 1 }}>
                  <Text style={[styles.optionText, { color: theme.text }]}>{m.giver.name}</Text>
                  <Text style={[styles.optionHint, { color: theme.textSoft }]}>{t(REASON_KEY[m.reason])}</Text>
                </View>
                <NeuButton title={t('treasury.newgiver.use_existing', { name: m.giver.name })} size="sm" variant="secondary" onPress={() => onAdded(m.giver)} />
              </View>
            ))}
          </View>
        ) : null}
        <Text style={[styles.label, { color: theme.text }]}>{t('treasury.newgiver.gender')}</Text>
        <SegmentedControl
          accessibilityLabel={t('treasury.newgiver.gender')}
          value={gender}
          onChange={(v) => setGender(v as 'M' | 'F')}
          options={[{ value: 'M', label: t('treasury.newgiver.male') }, { value: 'F', label: t('treasury.newgiver.female') }]}
        />
        <Text style={[styles.label, { color: theme.text }]}>{t('treasury.newgiver.age_group')}</Text>
        <SegmentedControl
          accessibilityLabel={t('treasury.newgiver.age_group')}
          value={age}
          onChange={(v) => setAge(v as 'Ad' | 'Y' | 'C')}
          options={[
            { value: 'Ad', label: t('treasury.newgiver.adult') },
            { value: 'Y', label: t('treasury.newgiver.youth') },
            { value: 'C', label: t('treasury.newgiver.child') },
          ]}
        />
        <NeuCheckbox label={t('treasury.newgiver.consent')} value={consent} onChange={(v) => { setConsent(v); setError(undefined); }} />
        {error ? <Text accessibilityRole="alert" style={[styles.error, { color: theme.danger }]}>{error}</Text> : null}
        <View style={styles.actions}>
          <NeuButton title={similar.length > 0 ? t('treasury.newgiver.add_anyway') : t('treasury.newgiver.save')} onPress={save} />
          <NeuButton title={t('treasury.entry.cancel')} variant="ghost" onPress={onClose} />
        </View>
      </View>
    </Overlay>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 16 },
  findCard: { padding: 16, gap: 6 },
  label: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginTop: 4 },
  findBox: { minHeight: 48, borderBottomWidth: 1, borderTopLeftRadius: Radius.control, borderTopRightRadius: Radius.control, paddingHorizontal: 12, justifyContent: 'center', maxWidth: 520 },
  findInput: { fontFamily: Fonts.body, fontSize: FontSize.base, minHeight: 44 },
  helper: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  list: { maxWidth: 520 },
  option: { minHeight: 48, paddingHorizontal: 12, paddingVertical: 8, borderTopWidth: 1, justifyContent: 'center' },
  optionText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
  optionHint: { fontFamily: Fonts.body, fontSize: FontSize.sm },
  addRow: { borderTopWidth: 1, paddingTop: 10, paddingHorizontal: 12, alignItems: 'flex-start' },
  receipt: { padding: 16, gap: 8 },
  fundGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  fundField: { flexGrow: 1, flexBasis: 200, minWidth: 160 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 },
  error: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  bookHead: { gap: 2 },
  bookTitle: { fontFamily: Fonts.heading, fontSize: FontSize.lg },
  blocks: { flexDirection: 'row', flexWrap: 'wrap', gap: 16 },
  nameCell: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  nameText: { flex: 1, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  removeBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  removeGlyph: { fontSize: 22, fontFamily: Fonts.heading },
  dialogBody: { gap: 8, minWidth: 280 },
  similar: { borderWidth: 1, borderRadius: Radius.control, padding: 12, gap: 6 },
  similarTitle: { fontFamily: Fonts.heading, fontSize: FontSize.base },
  similarRow: { flexDirection: 'row', alignItems: 'center', gap: 8, borderTopWidth: 1, paddingTop: 8, flexWrap: 'wrap' },
});
