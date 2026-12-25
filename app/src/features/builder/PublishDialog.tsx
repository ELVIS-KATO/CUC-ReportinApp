/**
 * The publish dialog (D45, L141, L146): who approved, the owner's choice for the current period and what
 * it does to open drafts, returned and sent reports. The choice is the owner's, so it is shown, not
 * offered: the IT admin only publishes what the owner approved.
 */
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { InlineMessage } from '../../ui/InlineMessage';
import { SkeletonBlock } from '../../ui/states';
import { useImpact, type Approval } from './api';
import { ImpactSummaryView } from './ImpactSummary';

type Props = {
  visible: boolean;
  onClose: () => void;
  formKey: string;
  version: number | null;
  approval: Approval | null;
  busy: boolean;
  onPublish: () => void;
};

export function PublishDialog({ visible, onClose, formKey, version, approval, busy, onPublish }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const impact = useImpact(formKey, visible, version ?? undefined);
  const current = approval?.applies_to_current_period ?? false;
  return (
    <Modal visible={visible} onClose={onClose} title={t('admin.publish_draft')}>
      <View>
        {approval ? (
          <Text style={[styles.line, { color: theme.text }]}>
            {t('builder.publish.approved_by', { unit: approval.unit.name, name: approval.decided_by.name, date: approval.decided_at.slice(0, 10) })}
          </Text>
        ) : (
          <InlineMessage kind="error">{t('builder.err.not_approved')}</InlineMessage>
        )}
        {approval?.note ? <Text style={[styles.note, { color: theme.textSoft }]}>{t('builder.publish.note', { note: approval.note })}</Text> : null}
        <Text style={[styles.head, { color: theme.text }]}>{t('builder.publish.what_happens')}</Text>
        {impact.isLoading ? <SkeletonBlock lines={3} /> : null}
        {impact.isError ? <InlineMessage kind="error">{t('builder.publish.impact_failed')}</InlineMessage> : null}
        {impact.data ? (
          <>
            <Text style={[styles.hint, { color: theme.textSoft }]}>
              {impact.data.first_version ? '' : current ? t('builder.publish.owner_chose_current') : t('builder.publish.owner_chose_next')}
            </Text>
            <ImpactSummaryView impact={impact.data} appliesToCurrentPeriod={current} />
          </>
        ) : null}
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.publish.never_deleted')}</Text>
        <View style={styles.buttons}>
          <NeuButton title={t('common.publish')} onPress={onPublish} loading={busy} disabled={!approval || impact.isLoading} />
          <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  line: { fontSize: FontSize.sm, fontWeight: '700', marginBottom: 4 },
  note: { fontSize: FontSize.sm, marginBottom: 6 },
  head: { fontSize: FontSize.base, fontWeight: '800', marginTop: 10 },
  hint: { fontSize: FontSize.sm, marginVertical: 6 },
  buttons: { flexDirection: 'row', gap: 8, marginTop: 12, flexWrap: 'wrap' },
});
