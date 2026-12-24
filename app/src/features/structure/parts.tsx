import type { ReactNode } from 'react';
import { ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { Tag } from '../settings/parts';
import type { RefList, SentRef } from './api';
import { hiddenCount, knownError } from './model';

/** A dialog whose body scrolls when the preview is long (the shared Modal does not scroll). */
export function Dialog({ visible, title, onClose, children, footer }: { visible: boolean; title: string; onClose: () => void; children: ReactNode; footer?: ReactNode }) {
  const { height } = useWindowDimensions();
  return (
    <Modal visible={visible} title={title} onClose={onClose}>
      <ScrollView style={{ maxHeight: Math.max(240, height * 0.62) }} keyboardShouldPersistTaps="handled">
        {children}
      </ScrollView>
      {footer ? <View style={dialogStyles.buttons}>{footer}</View> : null}
    </Modal>
  );
}

/** A `Y-m-d` text box with the API's date rule shown as help. */
export function DateField({ label, value, onChange, error, helper }: { label: string; value: string; onChange: (v: string) => void; error?: string; helper?: string }) {
  return (
    <NeuInput
      label={label}
      value={value}
      onChangeText={(v) => onChange(v.trim())}
      placeholder="YYYY-MM-DD"
      maxLength={10}
      autoCapitalize="none"
      autoCorrect={false}
      keyboardType="numbers-and-punctuation"
      error={error}
      helper={helper}
    />
  );
}

/** The message the admin reads for a failed call: our wording for the known structure rules, else the API's own. */
export function errorText(t: TFunction, error: unknown, vars: Record<string, unknown> = {}): string {
  const code = knownError(error);
  if (code) {
    const base = (error as ApiError).details as { min_date?: string; count?: number } | undefined;
    return t(`structure.err.${code}`, { ...vars, min: base?.min_date ?? '', count: base?.count ?? 0 });
  }
  if (error instanceof ApiError) {
    const first = error.fields ? Object.values(error.fields).flat()[0] : undefined;
    return first ?? error.message;
  }
  return error instanceof Error ? error.message : String(error);
}

/** A preview's `refusal` (the error code the action would answer) as a sentence. */
export function refusalText(t: TFunction, code: string, vars: { min?: string; count?: number } = {}): string {
  return t(`structure.err.${code}`, { min: vars.min ?? '', count: vars.count ?? 0, defaultValue: t('structure.err.refused') });
}

function refLine(r: SentRef): string {
  return `${r.form.title} · ${r.period.label} · ${r.subject.name}`;
}

/** At most 10 items of a list the API counted, with "and N more". */
export function RefListView({ list, tone = 'info' }: { list: RefList; tone?: 'info' | 'ok' | 'warn' }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const more = hiddenCount(list);
  const colour = tone === 'warn' ? theme.warn : theme.textSoft;
  return (
    <View style={styles.refs}>
      {list.items.map((r) => (
        <Text key={`${r.submission_id}-${r.subject.id}`} style={[styles.refLine, { color: theme.text }]}>
          • {refLine(r)} <Text style={{ color: colour }}>({t(`structure.status.${r.status}`, { defaultValue: r.status })})</Text>
        </Text>
      ))}
      {more > 0 ? <Text style={[styles.refLine, { color: theme.textSoft }]}>{t('structure.and_more', { count: more })}</Text> : null}
    </View>
  );
}

export function GroupBlock({ title, count, tone, list }: { title: string; count: number; tone: 'info' | 'ok' | 'warn'; list: RefList }) {
  const { theme } = useTheme();
  return (
    <View style={[styles.group, { borderColor: tone === 'warn' ? theme.warn : theme.border }]}>
      <View style={styles.groupHead}>
        <Text style={[styles.groupTitle, { color: theme.text }]}>{title}</Text>
        <Tag label={String(count)} tone={tone === 'warn' ? 'warn' : tone === 'info' ? 'info' : 'neutral'} />
      </View>
      <RefListView list={list} tone={tone} />
    </View>
  );
}

/** D31-style warnings from the API (`409 structure_warnings`): the admin reads them and confirms or cancels. */
export function WarningsDialog({ codes, onConfirm, onClose, busy }: { codes: string[] | null; onConfirm: () => void; onClose: () => void; busy?: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <Dialog
      visible={codes !== null}
      title={t('structure.warnings_title')}
      onClose={onClose}
      footer={(
        <>
          <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
          <NeuButton title={t('structure.confirm_anyway')} onPress={onConfirm} loading={busy} />
        </>
      )}
    >
      {(codes ?? []).map((c) => (
        <Text key={c} style={[styles.warning, { color: theme.text }]}>• {t(`structure.warning.${c}`, { defaultValue: c.replace(/_/g, ' ') })}</Text>
      ))}
    </Dialog>
  );
}

export function ErrorLine({ children }: { children: string | null }) {
  const { theme } = useTheme();
  if (!children) return null;
  return <Text accessibilityRole="alert" style={[styles.error, { color: theme.danger }]}>{children}</Text>;
}

export const dialogStyles = StyleSheet.create({
  line: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20, marginBottom: 6 },
  strong: { fontFamily: Fonts.bodySemi },
  buttons: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 12 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, alignItems: 'center', marginBottom: 8 },
});

const styles = StyleSheet.create({
  refs: { marginTop: 4 },
  refLine: { fontFamily: Fonts.body, fontSize: FontSize.xs, lineHeight: 18 },
  group: { borderWidth: 1, borderRadius: 8, padding: 10, marginBottom: 10 },
  groupHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  groupTitle: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, flexShrink: 1 },
  warning: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20, marginBottom: 6 },
  buttons: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 12 },
  error: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.sm, marginTop: 6, marginBottom: 6 },
});
