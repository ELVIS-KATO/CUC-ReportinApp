import { router } from 'expo-router';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { mayOpen } from '../../../lib/adminAccess';
import { Screen } from '../../../ui/Screen';
import { EmptyState, ErrorState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { useDraft } from '../../forms/api';
import { startFailText } from '../../structure/model';
import { draftChurchId } from './church';
import { isUnsent } from './model';
import { useWeekReport } from './useWeek';
import { NoAccess } from './parts';

/**
 * "This Sabbath" and "Declaration" (L311): the current week's report in the fill screen, at its part (the cash book,
 * or the declaration that starts on the next paper page). A week not yet started is started here.
 */
export function OpenWeek({ part }: { part: 1 | 2 }) {
  const { church } = useCurrentChurch();
  // A change of church starts afresh: the week and the draft request belong to one church.
  return <OpenChurchWeek key={church?.id ?? 0} part={part} />;
}

function OpenChurchWeek({ part }: { part: 1 | 2 }) {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { churches, church } = useCurrentChurch();
  const { list, week } = useWeekReport();
  const draft = useDraft();
  const open = (id: number) => router.replace(`/(app)/forms/${id}?part=${part}` as never);

  useEffect(() => {
    if (!week) return;
    // A sent week is read as the report; only an unsent one is filled.
    if (week.submission_id && !isUnsent(week.display_status)) router.replace(`/(app)/reports/${week.submission_id}${part === 2 ? '?part=declaration' : ''}` as never);
    else if (week.submission_id) open(week.submission_id);
    else if (!draft.isPending && !draft.isSuccess && !draft.isError) {
      draft.mutate({ formKey: week.form.key, periodId: week.period.id, churchId: draftChurchId(churches, church?.id) }, { onSuccess: (d) => open(d.submission.id) });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [week?.submission_id, week?.period.id]);

  if (!mayOpen('/treasury', can) || !church) return <NoAccess />;
  return (
    <Screen>
      <LoadNotice of={list} />
      {draft.error ? <ErrorState message={startFailText(draft.error, (k, v) => t(k, v ?? {}), t('fill.start_failed'))} /> : null}
      {!list.isLoading && !week ? <EmptyState title={t('p11.home.no_week_title')} hint={t('p11.home.no_week_hint')} /> : <SkeletonBlock height={220} />}
    </Screen>
  );
}
