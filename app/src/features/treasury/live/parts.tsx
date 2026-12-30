import { Screen } from '../../../ui/Screen';
import { EmptyState } from '../../../ui/states';
import { useState, type ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, statusTone, type StatusKey } from '../../../constants/theme';
import { ApiError } from '../../../lib/api';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Icon } from '../../../ui/Icon';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { StatusPill } from '../../../ui/StatusBadge';
import { useConfig } from '../../../lib/ConfigProvider';
import { refusalText } from '../refusals';
import { formatDecimal } from './model';

/** A card with its own heading (a section of a treasury screen). */
export function Panel({ title, hint, children, actions, testID }: { title?: string; hint?: string; children?: ReactNode; actions?: ReactNode; testID?: string }) {
  const { theme } = useTheme();
  return (
    <GlassCard style={styles.panel}>
      <View testID={testID}>
        {title ? <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{title}</Text> : null}
        {hint ? <Text style={[styles.hint, { color: theme.textSoft }]}>{hint}</Text> : null}
        {children}
        {actions ? <View style={styles.actions}>{actions}</View> : null}
      </View>
    </GlassCard>
  );
}

export function Line({ children, soft, strong, style }: { children: ReactNode; soft?: boolean; strong?: boolean; style?: object }) {
  const { theme } = useTheme();
  return <Text style={[styles.line, { color: soft ? theme.textSoft : theme.text }, strong && styles.strong, style]}>{children}</Text>;
}

/** A label and a figure on one row (money is right aligned with tabular digits). */
export function Pair({ label, value, strong }: { label: string; value: ReactNode; strong?: boolean }) {
  const { theme } = useTheme();
  return (
    <View style={[styles.pair, { borderBottomColor: theme.border }]}>
      <Text style={[styles.line, styles.pairLabel, { color: theme.text }, strong && styles.strong]}>{label}</Text>
      {typeof value === 'string' || typeof value === 'number'
        ? <Text style={[styles.line, styles.figure, { color: theme.text }, strong && styles.strong]}>{value}</Text>
        : value}
    </View>
  );
}

/** A notice that needs attention: an icon and words, never colour alone. */
export function Notice({ children, tone = 'due_soon', testID }: { children: ReactNode; tone?: StatusKey; testID?: string }) {
  const { theme } = useTheme();
  const c = statusTone(tone, theme);
  return (
    <View testID={testID} accessibilityRole="alert" style={[styles.notice, { backgroundColor: c.bg, borderColor: c.border }]}>
      <Icon name="alert" size={18} color={c.fg} />
      <Text style={[styles.line, { color: c.fg, flex: 1 }]}>{children}</Text>
    </View>
  );
}

export function Pill({ tone, label }: { tone: StatusKey; label: string }) {
  return <StatusPill tone={tone} label={label} />;
}

/** The words for a failed request: the server's own message, or the connection message. */
/** A route outside the person's menu (L316.3.2): the app's usual no-access screen. */
export function NoAccess() {
  const { t } = useTranslation();
  return <Screen><EmptyState title={t('admin.no_access')} /></Screen>;
}

export function useErrorText(): (error: unknown) => string {
  const { t } = useTranslation();
  return (error) => refusalText(error, (k, v) => t(k, v ?? {})) ?? (error instanceof ApiError ? (error.status === 0 && error.code !== 'permission_denied' ? t('auth.server_unavailable') : error.message) : error instanceof Error ? error.message : String(error));
}

/** A money figure in the conference currency, from a decimal string. */
export function useAmount() {
  const { currency } = useConfig();
  return {
    currency,
    amount: (v: string | number | null | undefined) => formatDecimal(v, currency.decimals),
    money: (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : `${currency.code} ${formatDecimal(v, currency.decimals)}`.trim()),
  };
}

/** Ask for a reason (required unless `optional`) before an action. */
export function ReasonDialog({ visible, title, label, confirmTitle, optional, maxLength, busy, error, onConfirm, onClose }: {
  visible: boolean; title: string; label: string; confirmTitle: string; optional?: boolean; maxLength?: number; busy?: boolean; error?: string | null;
  onConfirm: (reason: string) => void; onClose: () => void;
}) {
  const [text, setText] = useState('');
  return (
    <Modal visible={visible} title={title} onClose={() => { setText(''); onClose(); }}>
      <NeuInput label={label} value={text} onChangeText={setText} variant="multiline" maxLength={maxLength} error={error ?? undefined} />
      <NeuButton title={confirmTitle} disabled={busy || (!optional && text.trim().length < 2)} loading={busy} onPress={() => onConfirm(text.trim())} />
    </Modal>
  );
}

const styles = StyleSheet.create({
  panel: { padding: 16, marginBottom: 12 },
  title: { fontSize: FontSize.base, fontFamily: Fonts.heading, marginBottom: 6 },
  hint: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 8 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  line: { fontSize: FontSize.sm, fontFamily: Fonts.body, lineHeight: 21 },
  strong: { fontFamily: Fonts.bodyBold },
  pair: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, paddingVertical: 8, borderBottomWidth: StyleSheet.hairlineWidth },
  pairLabel: { flex: 1 },
  figure: { fontVariant: ['tabular-nums'], textAlign: 'right' },
  notice: { flexDirection: 'row', gap: 8, alignItems: 'flex-start', borderWidth: 1, borderRadius: 10, padding: 12, marginBottom: 12 },
});
