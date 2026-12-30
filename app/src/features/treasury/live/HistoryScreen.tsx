import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { mayOpen } from '../../../lib/adminAccess';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { useChurchDescription } from './ChurchPicker';
import { ofChurch } from './church';
import { mayOpenRegister } from './model';
import { useAuth } from '../../../lib/auth';
import { useConfDate } from '../../../lib/useConfDate';
import { GlassCard } from '../../../ui/GlassCard';
import { NeuButton } from '../../../ui/NeuButton';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { StatusBadge } from '../../../ui/StatusBadge';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { ToneBadge } from '../../../ui/ToneBadge';
import { useMyForms } from '../../forms/api';
import { useSubmissions } from '../../reports/api';
import { Line, NoAccess } from './parts';
import { Pager } from './WeeklyLists';

/** History (L311): the church's weeks, newest first; each opens as the paper (the report page). */
export function HistoryScreen() {
  const { church } = useCurrentChurch();
  // Another church starts at its first page.
  return <ChurchHistory key={church?.id ?? 0} />;
}

function ChurchHistory() {
  const { can, user } = useAuth();
  const { churches, church } = useCurrentChurch();
  const describe = useChurchDescription();
  const { t } = useTranslation();
  const cd = useConfDate();
  // My Forms names the church's weekly form; the report list holds every week of it, sent ones included.
  const mine = useMyForms(true);
  const form = mine.data?.find((i) => i.form.cycle === 'weekly')?.form.key;
  const [page, setPage] = useState(1);
  const list = useSubmissions({ form }, page, form !== undefined);
  if (!mayOpen('/treasury', can) || !church) return <NoAccess />;
  // L346: `GET /submissions` has no church filter, so a page is narrowed here.
  const weeks = ofChurch(list.data?.data ?? [], churches, church.id);
  return (
    <Screen>
      <PageHeader
        title={t('p11.history.title')}
        description={describe(t('p11.history.subtitle'))}
        actions={user && mayOpenRegister(user.roles, can) ? (
          <>
            <NeuButton title={t('p11.register.title')} size="sm" variant="secondary" onPress={() => router.push('/(app)/treasury/register' as never)} />
            <NeuButton title={t('p11.audit.marks_title')} size="sm" variant="secondary" onPress={() => router.push('/(app)/treasury/audit-marks' as never)} />
          </>
        ) : undefined}
      />
      <LoadNotice of={[mine, list]} />
      {mine.isLoading || list.isLoading ? <SkeletonBlock lines={6} /> : null}
      {!mine.isLoading && !list.isLoading && weeks.length === 0 ? <EmptyState title={t('p11.history.empty')} /> : null}
      {weeks.map((w) => {
        // L322.2: a week of an audited period says so itself, and only reads.
        const closed = !!w.closed;
        const draft = !closed && (w.status === 'draft' || w.status === 'returned');
        return (
          <Pressable key={w.id} accessibilityRole="button" onPress={() => router.push(`/(app)/${draft ? 'forms' : 'reports'}/${w.id}` as never)}>
            <GlassCard style={styles.row}>
              <View style={styles.text}>
                <Line strong>{w.period?.label ?? w.reference_no}</Line>
                {w.submitted_at ? <Line soft>{t('p11.history.sent', { date: cd.dateTime(w.submitted_at) })}</Line> : null}
              </View>
              {closed ? <ToneBadge tone="closed" label={t('forms.period_audited')} /> : <StatusBadge status={w.display_status} />}
            </GlassCard>
          </Pressable>
        );
      })}
      {list.data ? <Pager page={page} total={list.data.meta.total} perPage={25} onPage={setPage} /> : null}
    </Screen>
  );
}

const styles = StyleSheet.create({ row: { padding: 14, marginBottom: 10, flexDirection: 'row', alignItems: 'center', gap: 12 }, text: { flex: 1 } });
