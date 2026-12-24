import * as ImagePicker from 'expo-image-picker';
import { useState } from 'react';
import { Image, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { shortDate, todayIn } from '../../lib/calendar';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { InlineMessage } from '../../ui/InlineMessage';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { useToast } from '../../ui/ToastProvider';
import { canSignOff, denominationAmount, type Signer } from './logic';
import { PaperBlock, useMoney, type BlockLine } from './parts';
import { SAMPLE_CHURCH, SAMPLE_DISTRICT, SAMPLE_SABBATH } from './sample';
import type { SampleWeek } from './state';
import { useTerms } from '../../i18n/useTerms';

const toNumber = (v: string): number => {
  const n = Number(v.replace(/,/g, ''));
  return Number.isFinite(n) && n > 0 ? n : 0;
};

/** One declaration line: a label, a quantity box and the line amount. */
function DenominationRow({ n, value, quantity, onChange }: { n: number; value: number; quantity: number; onChange: (q: number) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { cell } = useMoney();
  return (
    <View style={[styles.denomRow, { borderTopColor: theme.border }]} accessibilityLabel={t('treasury.declaration.row_label', { n })}>
      <Text style={[styles.rowNo, { color: theme.textSoft }]}>{n}</Text>
      <Text style={[styles.denomValue, { color: theme.text }]}>{cell(value)}</Text>
      <View style={styles.qty}>
        <NeuInput
          label={t('treasury.declaration.quantity')}
          hideLabel
          variant="number"
          value={quantity > 0 ? String(quantity) : ''}
          onChangeText={(v) => onChange(Math.floor(toNumber(v)))}
          accessibilityLabel={`${t('treasury.declaration.quantity')} ${cell(value)}`}
        />
      </View>
      <Text style={[styles.denomAmount, { color: theme.text }]}>{cell(denominationAmount(value, quantity))}</Text>
    </View>
  );
}

/** Cash declaration, as the paper form: header, three tables, totals. */
export function DeclarationView({ week }: { week: SampleWeek }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const { money, cell, currency } = useMoney();
  const d = week.declaration;
  const diff = d.difference;
  const numbers = week.rows.map((r) => Number(r.receipt)).filter((n) => Number.isFinite(n) && n > 0);
  const receipts = numbers.length > 0 ? { from: String(Math.min(...numbers)), to: String(Math.max(...numbers)) } : { from: '………', to: '………' };

  const diffMessage =
    diff === 0
      ? t('treasury.declaration.difference_ok')
      : diff < 0
        ? t('treasury.declaration.difference_short', { amount: money(-diff) })
        : t('treasury.declaration.difference_over', { amount: money(diff) });

  const totals: BlockLine[] = [
    { key: 'trust', label: t('treasury.declaration.total_trust'), value: money(d.trustFunds) },
    { key: 'local', label: t('treasury.declaration.total_local'), value: money(d.localFunds) },
    { key: 'bank', label: t('treasury.declaration.total_bankings'), value: money(d.totalBankings), strong: true },
    { key: 'counted', label: t('treasury.declaration.counted'), value: money(d.counted) },
    { key: 'diff', label: t('treasury.declaration.difference'), value: money(diff), warn: diff !== 0 },
  ];

  const setQty = (value: number, q: number) => week.setQuantities({ ...week.quantities, [String(value)]: q });

  return (
    <View style={styles.wrap}>
      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{t('treasury.declaration.title')}</Text>
        <Text style={[styles.meta, { color: theme.textSoft }]}>
          {`${shortDate(SAMPLE_SABBATH, i18n.language)} · ${SAMPLE_CHURCH} · ${SAMPLE_DISTRICT}`}
        </Text>
        <Text style={[styles.meta, { color: theme.text }]}>
          {`${t('treasury.declaration.receipt_from')} ${receipts.from}   ${t('treasury.declaration.receipt_to')} ${receipts.to}`}
        </Text>
        <Text style={[styles.meta, { color: theme.textSoft }]}>
          {t('treasury.declaration.source')}
        </Text>

        <View style={[styles.head, { borderBottomColor: theme.borderStrong }]}>
          <Text style={[styles.headText, styles.rowNo, { color: theme.text }]}>{t('treasury.declaration.no')}</Text>
          <Text style={[styles.headText, { color: theme.text, flex: 1 }]}>{t('treasury.declaration.denomination')}{currency.code ? ` (${currency.code})` : ''}</Text>
          <Text style={[styles.headText, { color: theme.text, width: 110 }]}>{t('treasury.declaration.quantity')}</Text>
          <Text style={[styles.headText, { color: theme.text, width: 110, textAlign: 'right' }]}>{t('treasury.declaration.amount')}</Text>
        </View>
        {week.denominations.length === 0 ? <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.declaration.no_denominations')}</Text> : null}
        {week.denominations.map((value, i) => (
          <DenominationRow key={value} n={i + 1} value={value} quantity={week.quantities[String(value)] ?? 0} onChange={(q) => setQty(value, q)} />
        ))}
        <View style={[styles.totalRow, { borderTopColor: theme.borderStrong }]}>
          <Text style={[styles.totalLabel, { color: theme.text }]}>{t('treasury.declaration.total_cash')}</Text>
          <Text style={[styles.totalValue, { color: theme.text }]}>{money(d.localCash)}</Text>
        </View>
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.subTitle, { color: theme.text }]}>{t('treasury.declaration.other_title')}</Text>
        <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.declaration.other_note')}</Text>
        {week.other.map((line, i) => (
          <View key={i} style={styles.otherRow}>
            <Text style={[styles.rowNo, { color: theme.textSoft, alignSelf: 'center' }]}>{i + 1}</Text>
            <View style={styles.otherCur}>
              <NeuInput
                label={`${t('treasury.declaration.currency')} ${i + 1}`}
                value={line.currency}
                autoCapitalize="characters"
                onChangeText={(v) => week.setOther(week.other.map((l, j) => (j === i ? { ...l, currency: v } : l)))}
              />
            </View>
            <View style={styles.otherNum}>
              <NeuInput
                label={`${t('treasury.declaration.denomination')} ${i + 1}`}
                variant="number"
                value={line.denomination > 0 ? String(line.denomination) : ''}
                onChangeText={(v) => week.setOther(week.other.map((l, j) => (j === i ? { ...l, denomination: toNumber(v) } : l)))}
              />
            </View>
            <View style={styles.otherNum}>
              <NeuInput
                label={`${t('treasury.declaration.quantity')} ${i + 1}`}
                variant="number"
                value={line.quantity > 0 ? String(line.quantity) : ''}
                onChangeText={(v) => week.setOther(week.other.map((l, j) => (j === i ? { ...l, quantity: Math.floor(toNumber(v)) } : l)))}
              />
            </View>
            <Text style={[styles.otherAmount, { color: theme.text }]} accessibilityLabel={`${t('treasury.declaration.amount')} ${i + 1}`}>
              {line.currency && line.denomination > 0 && line.quantity > 0 ? `${line.currency} ${cell(denominationAmount(line.denomination, line.quantity))}` : '—'}
            </Text>
          </View>
        ))}
        {Object.entries(d.otherByCurrency).map(([code, amount]) => (
          <Text key={code} style={[styles.meta, { color: theme.text }]}>{`${code} ${cell(amount)}`}</Text>
        ))}
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.subTitle, { color: theme.text }]}>{t('treasury.declaration.cheques_title')}</Text>
        {week.cheques.map((line, i) => (
          <View key={i} style={styles.otherRow}>
            <View style={styles.otherCur}>
              <NeuInput
                label={`${t('treasury.declaration.reference')} ${i + 1}`}
                value={line.reference}
                onChangeText={(v) => week.setCheques(week.cheques.map((l, j) => (j === i ? { ...l, reference: v } : l)))}
              />
            </View>
            <View style={styles.otherNum}>
              <NeuInput
                label={`${t('treasury.declaration.amount')} ${i + 1}`}
                variant="money"
                currency={currency.symbol || currency.code || undefined}
                value={line.amount > 0 ? String(line.amount) : ''}
                onChangeText={(v) => week.setCheques(week.cheques.map((l, j) => (j === i ? { ...l, amount: toNumber(v) } : l)))}
              />
            </View>
          </View>
        ))}
        <View style={[styles.totalRow, { borderTopColor: theme.borderStrong }]}>
          <Text style={[styles.totalLabel, { color: theme.text }]}>{t('treasury.declaration.cheques_total')}</Text>
          <Text style={[styles.totalValue, { color: theme.text }]}>{money(d.chequesTotal)}</Text>
        </View>
      </GlassCard>

      <PaperBlock title={t('treasury.declaration.total_bankings')} lines={totals} />
      <InlineMessage kind={diff === 0 ? 'ok' : 'error'}>{diffMessage}</InlineMessage>

      <DepositSlip week={week} />
      <TeamDeclaration />
      <SignOffPanel week={week} />
    </View>
  );
}

/** "Declaration of Treasury Team" and the two printed notes, read-only in the sample (the signatures are done on paper until sign-off is built). */
function TeamDeclaration() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const people = ['team_treasurer', 'team_stewardship', 'team_elder', 'team_pastor', 'team_participants', 'team_member', 'team_member'] as const;
  return (
    <GlassCard style={styles.card}>
      <Text accessibilityRole="header" style={[styles.subTitle, { color: theme.text }]}>{t('treasury.declaration.team_title')}</Text>
      {people.map((k, i) => (
        <View key={`${k}${i}`} style={[styles.teamRow, { borderTopColor: theme.border }]}>
          <Text style={[styles.meta, { color: theme.text, flex: 1, minWidth: 160 }]}>{`${i + 1}. ${t(`treasury.declaration.${k}`)}`}</Text>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.declaration.signature')}</Text>
        </View>
      ))}
      <Text style={[styles.noteTitle, { color: theme.text }]}>{t('treasury.declaration.note_title')}</Text>
      <Text style={[styles.meta, { color: theme.text }]}>{t('treasury.declaration.note1')}</Text>
      <Text style={[styles.meta, { color: theme.text }]}>{t('treasury.declaration.note2')}</Text>
    </GlassCard>
  );
}

/** Deposit slip photo: the picker works and shows a preview on this device; nothing is uploaded (L32). */
export function DepositSlip({ week }: { week: SampleWeek }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [error, setError] = useState<string | undefined>();

  const pick = async (camera: boolean) => {
    setError(undefined);
    try {
      const permission = camera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permission.granted) {
        setError(t('treasury.slip.denied'));
        return;
      }
      const result = camera
        ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
        : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
      if (!result.canceled && result.assets[0]) week.setSlipUri(result.assets[0].uri);
    } catch {
      setError(t('treasury.slip.failed'));
    }
  };

  return (
    <GlassCard style={styles.card}>
      <Text accessibilityRole="header" style={[styles.subTitle, { color: theme.text }]}>{t('treasury.slip.title')}</Text>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.slip.text')}</Text>
      {week.slipUri ? (
        <Image
          source={{ uri: week.slipUri }}
          accessibilityLabel={t('treasury.slip.preview_alt')}
          resizeMode="contain"
          style={[styles.slip, { borderColor: theme.border, backgroundColor: theme.surface2 }]}
        />
      ) : null}
      <View style={styles.actions}>
        <NeuButton title={week.slipUri ? t('treasury.slip.replace') : t('treasury.slip.choose')} variant="secondary" onPress={() => void pick(false)} testID="slip-choose" />
        <NeuButton title={t('treasury.slip.take')} variant="secondary" onPress={() => void pick(true)} />
        {week.slipUri ? <NeuButton title={t('treasury.slip.remove')} variant="ghost" onPress={() => week.setSlipUri(null)} /> : null}
      </View>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.slip.kept_here')}</Text>
      {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
    </GlassCard>
  );
}

/** Sign-off (D3): only the church treasurer and the district pastor confirm; the print shows who and when. */
export function SignOffPanel({ week }: { week: SampleWeek }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const terms = useTerms();
  const { calendar } = useConfig();
  const roles: { signer: Signer; roleKey: string }[] = [
    { signer: 'treasurer', roleKey: 'church_treasurer' },
    { signer: 'pastor', roleKey: 'district_pastor' },
  ];

  const confirm = (signer: Signer, roleName: string) => {
    week.setSignOff({ ...week.signOff, [signer]: todayIn(calendar.timezone) });
    toast.success(t('treasury.signoff.confirmed_toast', { role: roleName }));
  };

  return (
    <GlassCard style={styles.card}>
      <Text accessibilityRole="header" style={[styles.subTitle, { color: theme.text }]}>{t('treasury.signoff.title')}</Text>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('treasury.signoff.text')}</Text>
      {roles.map(({ signer, roleKey }) => {
        const roleName = terms.role(roleKey);
        const done = week.signOff[signer];
        const can = canSignOff(signer, week.signOff);
        const why = can.reason === 'needs_slip' ? t('treasury.signoff.needs_slip') : can.reason === 'needs_treasurer' ? t('treasury.signoff.needs_treasurer') : undefined;
        return (
          <View key={signer} style={[styles.signRow, { borderTopColor: theme.border }]}>
            <View style={{ flex: 1, minWidth: 180 }}>
              <Text style={[styles.signRole, { color: theme.text }]}>{roleName}</Text>
              <Text style={[styles.meta, { color: done ? theme.good : theme.textSoft }]}>
                {done ? t('treasury.signoff.done', { date: shortDate(done, i18n.language) }) : why ?? t('treasury.signoff.waiting')}
              </Text>
            </View>
            {done ? null : (
              <NeuButton
                title={t('treasury.signoff.confirm', { role: roleName })}
                size="sm"
                disabled={!can.allowed}
                onPress={() => confirm(signer, roleName)}
                testID={`signoff-${signer}`}
              />
            )}
          </View>
        );
      })}
      <View style={styles.actions}>
        <NeuButton title={t('treasury.signoff.undo')} variant="ghost" size="sm" onPress={week.reset} />
      </View>
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 16 },
  card: { padding: 16, gap: 6 },
  title: { fontFamily: Fonts.heading, fontSize: FontSize.lg },
  subTitle: { fontFamily: Fonts.heading, fontSize: FontSize.base },
  meta: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  head: { flexDirection: 'row', gap: 12, borderBottomWidth: 2, paddingVertical: 8, marginTop: 8 },
  headText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  denomRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderTopWidth: 1, minHeight: 64, paddingTop: 8 },
  denomValue: { flex: 1, fontFamily: Fonts.bodySemi, fontSize: FontSize.base, fontVariant: ['tabular-nums'] },
  qty: { width: 110 },
  rowNo: { width: 28, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  otherAmount: { alignSelf: 'center', minWidth: 90, fontFamily: Fonts.body, fontSize: FontSize.sm, fontVariant: ['tabular-nums'] },
  teamRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, borderTopWidth: 1, paddingVertical: 10 },
  noteTitle: { fontFamily: Fonts.heading, fontSize: FontSize.sm, marginTop: 8 },
  denomAmount: { width: 110, textAlign: 'right', fontFamily: Fonts.body, fontSize: FontSize.base, fontVariant: ['tabular-nums'] },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, borderTopWidth: 2, paddingTop: 10, marginTop: 6 },
  totalLabel: { flex: 1, fontFamily: Fonts.heading, fontSize: FontSize.sm },
  totalValue: { fontFamily: Fonts.heading, fontSize: FontSize.base, fontVariant: ['tabular-nums'] },
  otherRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  otherCur: { flexGrow: 1, flexBasis: 160 },
  otherNum: { flexGrow: 1, flexBasis: 120 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 },
  slip: { width: '100%', maxWidth: 360, height: 220, borderWidth: 1, borderRadius: Radius.control, marginTop: 6 },
  signRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 12, borderTopWidth: 1, paddingTop: 10, marginTop: 4 },
  signRole: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
});
