import { useLocalSearchParams } from 'expo-router';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { useAuditedPeriods } from './api';
import { MarkPanel } from './AuditMarks';
import { marksChurch } from './church';
import { ChurchPicker } from './ChurchPicker';
import { maySeeGiverNames } from './model';
import { NoAccess } from './parts';

/**
 * The audit marks of a church, read only (L345.2): for its treasurers and assistants, and the other D2 readers. The
 * reason of a returned mark is read here. The server decides which church each may read.
 */
export function AuditMarksScreen() {
  const { user, can } = useAuth();
  const { t } = useTranslation();
  const params = useLocalSearchParams<{ church?: string }>();
  const { churches, church: current, ready, setChurch } = useCurrentChurch();
  const reads = !!user && maySeeGiverNames(user.roles, can);
  const church = marksChurch(params.church, churches, current?.id);
  const marks = useAuditedPeriods(reads && ready ? church : undefined);
  // A notice that names one of their churches makes it the current one.
  const asked = churches.find((c) => c.id === Number(params.church))?.id;
  useEffect(() => {
    if (asked !== undefined && ready) setChurch(asked);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [asked, ready]);
  if (!reads || church === undefined) return <NoAccess />;

  return (
    <Screen>
      <PageHeader title={t('p11.audit.marks_title')} description={churches.find((c) => c.id === church)?.name ?? marks.data?.[0]?.church?.name} />
      {church === current?.id ? <ChurchPicker /> : null}
      <LoadNotice of={marks} />
      {marks.isLoading ? <SkeletonBlock lines={4} /> : null}
      {marks.data && marks.data.length === 0 ? <EmptyState title={t('p11.audit.no_marks')} /> : null}
      {(marks.data ?? []).map((m) => <MarkPanel key={m.id} mark={m} readOnly />)}
    </Screen>
  );
}
