import { router } from 'expo-router';
import { Pressable } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useAwaitingCount } from './api';
import { Line, Panel } from './parts';

/** The Executive Treasurer's Home (L345): how many audit marks wait for their approval; nothing when none does. */
export function AuditMarksCard() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const count = useAwaitingCount(can('audit.periods.approve')).data ?? 0;
  if (count === 0) return null;
  return (
    <Pressable testID="audit-marks-card" accessibilityRole="link" onPress={() => router.push('/(app)/workspace?tab=audit_marks' as never)}>
      <Panel title={t('p11.workspace.audit_marks')}>
        <Line>{t('p11.audit.card', { count })}</Line>
      </Panel>
    </Pressable>
  );
}
