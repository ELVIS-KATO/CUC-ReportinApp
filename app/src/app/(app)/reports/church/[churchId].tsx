import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, Fonts, FontSize, Radius, Spacing } from '../../../../constants/theme';
import {
  useChurchMonthly,
  usePatchChurchMonthly,
  type ChurchMonthlyColumn,
} from '../../../../features/reports/districtApi';
import { useConfig } from '../../../../lib/ConfigProvider';
import { useTheme } from '../../../../lib/theme';
import { GlassCard } from '../../../../ui/GlassCard';
import { NeuButton } from '../../../../ui/NeuButton';
import { ProgressBar } from '../../../../ui/ProgressBar';
import { Screen } from '../../../../ui/Screen';
import { ErrorState, SkeletonBlock } from '../../../../ui/states';

type SaveState = 'idle' | 'saving' | 'saved' | 'error';

/**
 * One church's monthly entry (spec: tap a church on the district page).
 * Flat column list with autosave, running-total helpers ("last month → this
 * month +delta"), a mark-filled toggle and next-church navigation.
 */
export default function ChurchEntryScreen() {
  const params = useLocalSearchParams<{ churchId: string; month: string; district: string }>();
  const churchId = Number(params.churchId);
  const districtId = Number(params.district);
  const month = typeof params.month === 'string' ? params.month : '';
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { money } = useConfig();

  const data = useChurchMonthly(districtId, churchId, month);
  const patch = usePatchChurchMonthly(districtId, churchId, month);

  const [values, setValues] = useState<Record<string, string>>({});
  const [saveState, setSaveState] = useState<SaveState>('idle');
  const [fillError, setFillError] = useState<string | null>(null);
  const dirty = useRef<Record<string, number | null>>({});
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const loadedKey = useRef<string | null>(null);

  // Hydrate local inputs once per church/month — after that the pastor owns them.
  // Deliberately NOT keyed on answers_version: a successful save bumps it and the
  // refetch would clobber whatever was typed while the save was in flight.
  useEffect(() => {
    if (!data.data) return;
    const key = `${data.data.church.id}:${month}`;
    if (loadedKey.current === key) return;
    loadedKey.current = key;
    const next: Record<string, string> = {};
    for (const col of data.data.columns) {
      next[col.key] = col.value != null ? String(col.value) : '';
    }
    setValues(next);
  }, [data.data, month]);

  const flush = (extra?: Record<string, number | null>, markFilled = false) => {
    const payload = { ...dirty.current, ...extra };
    if (Object.keys(payload).length === 0 && !markFilled) return;
    // Keys are removed from dirty only for the values actually being sent; if a
    // newer keystroke lands mid-flight it re-dirties the key and is sent next round.
    for (const k of Object.keys(payload)) {
      const current = dirty.current[k];
      if (current === payload[k]) delete dirty.current[k];
    }
    setSaveState('saving');
    setFillError(null);
    patch.mutate(
      { values: payload, mark_filled: markFilled },
      {
        onSuccess: () => setSaveState('saved'),
        onError: (e) => {
          // Nothing is lost: unsent values go back into the dirty bag so the
          // next edit or retry flush carries them.
          dirty.current = { ...payload, ...dirty.current };
          setSaveState('error');
          setFillError(e instanceof Error ? e.message : String(e));
        },
      },
    );
  };

  const queueSave = () => {
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => flush(), 900);
  };

  const onChange = (col: ChurchMonthlyColumn, text: string) => {
    if (col.read_only || col.calc) return;
    setValues((v) => ({ ...v, [col.key]: text }));
    const trimmed = text.trim();
    dirty.current[col.key] = trimmed === '' ? null : Number(trimmed);
    queueSave();
  };

  useEffect(() => () => {
    if (timer.current) clearTimeout(timer.current);
  }, []);

  if (data.isPending) {
    return <Screen><SkeletonBlock lines={6} /></Screen>;
  }
  if (data.error || !data.data) {
    return <Screen><ErrorState message={data.error?.message ?? ''} onRetry={() => void data.refetch()} /></Screen>;
  }

  const entry = data.data;
  const editable = entry.can_fill && entry.row_status !== 'filled';
  const filled = entry.row_status === 'filled';
  const readOnly = !entry.can_fill || entry.submission.status === 'submitted';

  const backTo = `/(app)/reports` as never;
  const saveLabel: Record<SaveState, string> = {
    idle: '',
    saving: t('reports.pastor.saving'),
    saved: t('reports.pastor.saved_synced'),
    error: t('reports.pastor.save_error'),
  };

  return (
    <Screen>
      <ScrollView style={styles.scroll} contentContainerStyle={styles.page}>
        <Pressable onPress={() => router.push(backTo)} accessibilityRole="button">
          <Text style={[styles.back, { color: theme.accent }]}>{t('reports.pastor.back_to_district')}</Text>
        </Pressable>

        <View style={styles.headRow}>
          <View style={styles.headText}>
            <Text style={[styles.title, { color: theme.text }]} accessibilityRole="header">{entry.church.name}</Text>
            <Text style={[styles.subtitle, { color: theme.textSoft }]}>
              {t('reports.pastor.church_position', { index: entry.position.index, total: entry.position.total })}
              {' · '}
              {entry.period.label}
              {' · '}
              {t('reports.pastor.due_on', { date: entry.period.due_on })}
            </Text>
          </View>
          {saveState !== 'idle' ? (
            <View style={[styles.savePill, { backgroundColor: saveState === 'error' ? Colors.danger : Colors.success }]}>
              <Text style={styles.savePillText}>{saveLabel[saveState]}</Text>
            </View>
          ) : null}
        </View>

        <View style={styles.progressRow}>
          <View style={styles.progressBarWrap}>
            <ProgressBar pct={entry.completeness_pct} height={6} />
          </View>
          <Text style={[styles.small, { color: theme.textSoft }]}>{Math.round(entry.completeness_pct)}%</Text>
          {filled ? (
            <View style={[styles.filledPill, { backgroundColor: Colors.success }]}>
              <Text style={styles.savePillText}>{t('reports.pastor.row_filled')}</Text>
            </View>
          ) : null}
        </View>

        <GlassCard style={styles.formCard}>
          {entry.columns.map((col, idx) => {
            const isMoney = col.type === 'currency';
            const running = !!col.running_total;
            return (
              <View key={col.key} style={[styles.fieldRow, idx > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderColor: theme.glassBorder }]}>
                <View style={styles.fieldLabelWrap}>
                  <Text style={[styles.fieldLabel, { color: theme.text }]}>
                    {col.label?.en ?? col.key}
                    {col.required ? ' *' : ''}
                  </Text>
                  {running ? (
                    <Text style={[styles.small, { color: theme.textSoft }]}>
                      {t('reports.pastor.last_month')}: {isMoney ? money(col.prev_value) : col.prev_value ?? '—'}
                      {col.delta != null ? ` · ${t('reports.pastor.delta')} ${isMoney ? money(col.delta) : col.delta}` : ''}
                    </Text>
                  ) : null}
                </View>
                <View style={styles.fieldInputWrap}>
                  {col.read_only || col.calc ? (
                    <Text style={[styles.readOnlyValue, { color: theme.text }]}>{col.value ?? '—'}</Text>
                  ) : (
                    <TextInput
                      value={values[col.key] ?? ''}
                      onChangeText={(text) => onChange(col, text.replace(/[^0-9.]/g, ''))}
                      keyboardType="numeric"
                      editable={!readOnly && editable}
                      accessibilityLabel={col.label?.en ?? col.key}
                      style={[
                        styles.input,
                        { backgroundColor: theme.inputBg, color: theme.text, borderColor: theme.glassBorder },
                        (!editable || readOnly) && styles.inputDisabled,
                      ]}
                    />
                  )}
                </View>
              </View>
            );
          })}
        </GlassCard>

        {fillError ? <Text style={[styles.errorText, { color: Colors.danger }]}>{fillError}</Text> : null}

        {editable ? (
          <View style={styles.footerRow}>
            <NeuButton
              title={t('reports.pastor.mark_filled')}
              variant="secondary"
              onPress={() => flush({}, true)}
              disabled={patch.isPending}
              loading={patch.isPending}
            />
            {entry.next_church ? (
              <NeuButton
                title={t('reports.pastor.next_church', { name: entry.next_church.name })}
                onPress={() => {
                  flush();
                  router.push(`/(app)/reports/church/${entry.next_church!.id}?month=${month}&district=${districtId}` as never);
                }}
              />
            ) : (
              <NeuButton title={t('reports.pastor.done_back')} onPress={() => { flush(); router.push(backTo); }} />
            )}
          </View>
        ) : null}
        {filled && entry.can_fill && entry.submission.status !== 'submitted' ? (
          <View style={styles.footerRow}>
            <Text style={[styles.small, styles.filledNote, { color: theme.textSoft }]}>{t('reports.pastor.filled_note')}</Text>
            {entry.next_church ? (
              <NeuButton
                title={t('reports.pastor.next_church', { name: entry.next_church.name })}
                variant="secondary"
                onPress={() => router.push(`/(app)/reports/church/${entry.next_church!.id}?month=${month}&district=${districtId}` as never)}
              />
            ) : null}
          </View>
        ) : null}
        {readOnly ? (
          <Text style={[styles.small, { color: theme.textSoft }]}>{t('reports.pastor.read_only')}</Text>
        ) : null}
      </ScrollView>
    </Screen>
  );
}

const styles = StyleSheet.create({
  scroll: { flex: 1 },
  page: { width: '100%', maxWidth: 760, alignSelf: 'center', paddingBottom: 40 },
  back: { fontSize: 14, fontFamily: Fonts.bodyBold, marginBottom: 8 },
  headRow: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 10 },
  headText: { flex: 1 },
  title: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra },
  subtitle: { fontSize: 13, fontFamily: Fonts.body, marginTop: 4 },
  savePill: { borderRadius: Radius.pill, paddingHorizontal: 12, paddingVertical: 5 },
  savePillText: { color: Colors.white, fontSize: 12, fontFamily: Fonts.bodyBold },
  filledPill: { borderRadius: Radius.pill, paddingHorizontal: 10, paddingVertical: 4, marginLeft: 8 },
  progressRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginVertical: Spacing(2) },
  progressBarWrap: { flex: 1 },
  small: { fontSize: 13, fontFamily: Fonts.body },
  formCard: { paddingHorizontal: 16, paddingVertical: 4 },
  fieldRow: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10 },
  fieldLabelWrap: { flex: 1.4 },
  fieldLabel: { fontSize: 13, fontFamily: Fonts.bodyBold },
  fieldInputWrap: { flex: 1, maxWidth: 180 },
  readOnlyValue: { fontSize: 14, fontFamily: Fonts.bodyBold, textAlign: 'right' },
  input: {
    minHeight: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    paddingHorizontal: 12,
    fontSize: FontSize.base,
    fontFamily: Fonts.body,
    textAlign: 'right',
  },
  inputDisabled: { opacity: 0.55 },
  footerRow: { flexDirection: 'row', gap: 12, marginTop: Spacing(3), alignItems: 'center', flexWrap: 'wrap' },
  filledNote: { flex: 1 },
  errorText: { fontSize: 13, fontFamily: Fonts.body, marginTop: 8 },
});
