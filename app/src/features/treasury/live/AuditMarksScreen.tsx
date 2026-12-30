import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useTerms } from '../../../i18n/useTerms';
import { Combobox } from '../../../ui/Combobox';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { useAuditedPeriods } from './api';
import { MarkPanel } from './AuditMarks';
import { marksChurch, postedChurches } from './markState';
import { maySeeGiverNames } from './model';
import { NoAccess } from './parts';

/**
 * The audit marks of a church, read only (L345.2): for its treasurers and assistants, and the other D2 readers. The
 * reason of a returned mark is read here. The server decides which church each may read.
 */
export function AuditMarksScreen() {
  const { user, can } = useAuth();
  const { t } = useTranslation();
  const terms = useTerms();
  const params = useLocalSearchParams<{ church?: string }>();
  const posted = postedChurches(user);
  const [chosen, setChosen] = useState<string | null>(null);
  const reads = !!user && maySeeGiverNames(user.roles, can);
  const church = marksChurch(chosen, params.church, posted);
  const marks = useAuditedPeriods(reads ? church : undefined);
  if (!reads || church === undefined) return <NoAccess />;

  return (
    <Screen>
      <PageHeader title={t('p11.audit.marks_title')} description={posted.find((c) => c.id === church)?.name ?? marks.data?.[0]?.church?.name} />
      {posted.length > 1 ? (
        <Combobox label={terms.level('church')} options={posted.map((c) => ({ value: String(c.id), label: c.name }))} value={String(church)} onChange={setChosen} />
      ) : null}
      <LoadNotice of={marks} />
      {marks.isLoading ? <SkeletonBlock lines={4} /> : null}
      {marks.data && marks.data.length === 0 ? <EmptyState title={t('p11.audit.no_marks')} /> : null}
      {(marks.data ?? []).map((m) => <MarkPanel key={m.id} mark={m} readOnly />)}
    </Screen>
  );
}
