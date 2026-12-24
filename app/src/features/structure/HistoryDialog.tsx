import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { formatDateTime } from '../../lib/format';
import { useTerms } from '../../i18n/useTerms';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { ErrorState, SkeletonBlock } from '../../ui/states';
import { useStructureHistory, type HistoryKind } from './api';
import { actionKey, describeChanges } from './model';
import { Dialog, dialogStyles } from './parts';

/** Who changed what and when, with before → after, newest first (L21). */
export function HistoryDialog({ kind, item, onClose }: { kind: HistoryKind; item: { id: number; name: string }; onClose: () => void }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const { config } = useConfig();
  const timeZone = config.signed_in?.calendar.timezone;
  const typeLevel = kind === 'district' ? 'district' : 'church';
  const q = useStructureHistory(kind, item.id);
  const entries = q.data?.data ?? [];
  // Level words follow the organisation's terms (L34); the other field names are bundled labels.
  const fieldLabel = (field: string) =>
    field === 'district' || field === 'zone'
      ? terms.level(field)
      : t(`structure.field.${field}`, { defaultValue: field.replace(/_/g, ' ') });
  return (
    <Dialog visible title={t('structure.history_title', { name: item.name })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.close')} variant="secondary" onPress={onClose} />
        </>
      )}
    >
      {q.isLoading ? <SkeletonBlock lines={4} /> : null}
      {q.error ? <ErrorState message={q.error.message} onRetry={() => void q.refetch()} /> : null}
      {q.data?.placements && q.data.placements.length > 0 ? (
        <View style={[styles.block, { borderColor: theme.border }]}>
          <Text style={[styles.head, { color: theme.text }]}>{t('structure.placements')}</Text>
          {q.data.placements.map((p, i) => (
            <Text key={i} style={[dialogStyles.line, { color: theme.text }]}>
              {p.parent.name} · {p.from_date} → {p.to_date ?? t('structure.open_ended')}
            </Text>
          ))}
        </View>
      ) : null}
      {q.data && entries.length === 0 ? <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.history_empty')}</Text> : null}
      {entries.map((e) => {
        // A cancelled retirement is a sentence on its own: the date it set and cleared adds nothing.
        const changes = e.action.endsWith('.retire_cancelled') ? [] : describeChanges(e, (key, name) => terms.typeName(typeLevel, key, name ?? undefined));
        return (
          <View key={e.id} style={[styles.block, { borderColor: theme.border }]}>
            <Text style={[styles.head, { color: theme.text }]}>{t(`structure.action.${actionKey(e.action)}`, { defaultValue: e.action })}</Text>
            <Text style={[dialogStyles.line, { color: theme.textSoft }]}>
              {formatDateTime(e.at, i18n.language, timeZone)} · {e.by?.name ?? t('structure.by_system')}
              {e.from_date ? ` · ${t('structure.from_date', { date: e.from_date })}` : ''}
            </Text>
            {changes.map((c) => (
              <Text key={c.field} style={[dialogStyles.line, { color: theme.text }]}>
                <Text style={dialogStyles.strong}>{fieldLabel(c.field)}</Text>: {c.from} → {c.to}
              </Text>
            ))}
          </View>
        );
      })}
    </Dialog>
  );
}

const styles = StyleSheet.create({
  block: { borderTopWidth: 1, paddingVertical: 8 },
  head: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginBottom: 2 },
});
