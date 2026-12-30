import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { ApiError } from '../../../lib/api';
import { useConfDate } from '../../../lib/useConfDate';
import { NeuButton } from '../../../ui/NeuButton';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { useAwaitingMarks, useDecideMark, type AuditedMark } from './api';
import { decisionRequest, MARK_TONE, markStatusKey, REASON, type Decision } from './markState';
import { Line, Panel, Pill, ReasonDialog, useErrorText } from './parts';
import { Pager } from './WeeklyLists';

/** One mark: the period, who marked it, where it stands, and the decision for whoever the server allows one. */
export function MarkPanel({ mark, showChurch, readOnly }: { mark: AuditedMark; showChurch?: boolean; /** No decision is offered, whatever the row says. */ readOnly?: boolean }) {
  const { t } = useTranslation();
  const cd = useConfDate();
  const errorText = useErrorText();
  const decide = useDecideMark();
  const [asking, setAsking] = useState<Decision | null>(null);
  const title = [showChurch ? mark.church?.name : null, mark.period?.label].filter(Boolean).join(' · ');
  // Someone else decided it first: the list is read again, and this says why the button did nothing.
  const failed = decide.error
    ? decide.error instanceof ApiError && decide.error.code === 'not_pending' ? t('p11.audit.not_pending') : errorText(decide.error)
    : null;
  const send = (decision: Decision, text: string) => {
    const request = decisionRequest(mark.id, decision, text);
    if (request) decide.mutate(request, { onSettled: () => setAsking(null) });
  };
  return (
    <Panel title={title} testID="audit-mark">
      <Pill tone={MARK_TONE[mark.status]} label={t(markStatusKey(mark.status))} />
      {showChurch && mark.district ? <Line soft>{mark.district.name}</Line> : null}
      <Line>{t('p11.audit.audited_by', { name: mark.by?.name ?? '', date: cd.day(mark.at, true) })}</Line>
      {mark.note ? <Line soft>{mark.note}</Line> : null}
      {mark.approved ? <Line soft>{t('p11.audit.approved_by', { name: mark.approved.by?.name ?? '', date: cd.day(mark.approved.at, true) })}</Line> : null}
      {mark.approved?.note ? <Line soft>{mark.approved.note}</Line> : null}
      {mark.returned ? <Line soft>{t('p11.audit.returned_by', { name: mark.returned.by?.name ?? '', date: cd.day(mark.returned.at, true) })}</Line> : null}
      {mark.returned ? <Line>{t('p11.audit.reason', { reason: mark.returned.reason })}</Line> : null}
      {failed ? <Line>{failed}</Line> : null}
      {!readOnly && (mark.can.approve || mark.can.return) ? (
        <View style={styles.actions}>
          {mark.can.approve ? <NeuButton title={t('p11.audit.approve')} size="sm" accessibilityLabel={`${t('p11.audit.approve')}: ${title}`} onPress={() => setAsking('approve')} /> : null}
          {mark.can.return ? <NeuButton title={t('p11.audit.return')} size="sm" variant="secondary" accessibilityLabel={`${t('p11.audit.return')}: ${title}`} onPress={() => setAsking('return')} /> : null}
        </View>
      ) : null}
      {asking ? (
        <ReasonDialog
          visible
          title={t(asking === 'approve' ? 'p11.audit.approve' : 'p11.audit.return')}
          label={t(asking === 'approve' ? 'p11.common.note_optional' : 'p11.audit.return_reason')}
          confirmTitle={t(asking === 'approve' ? 'p11.audit.approve' : 'p11.audit.return')}
          optional={asking === 'approve'}
          maxLength={REASON.max}
          busy={decide.isPending}
          onConfirm={(text) => send(asking, text)}
          onClose={() => setAsking(null)}
        />
      ) : null}
    </Panel>
  );
}

/** The Executive Treasurer's queue: the marks waiting for her, the oldest first. */
export function AwaitingMarks() {
  const { t } = useTranslation();
  const [page, setPage] = useState(1);
  const list = useAwaitingMarks(page);
  return (
    <View>
      <Line soft>{t('p11.audit.awaiting_hint')}</Line>
      <LoadNotice of={list} />
      {list.isLoading ? <SkeletonBlock lines={3} /> : null}
      {list.data && list.data.data.length === 0 ? <EmptyState title={t('p11.audit.none_awaiting')} /> : null}
      {(list.data?.data ?? []).map((m) => <MarkPanel key={m.id} mark={m} showChurch />)}
      {list.data?.meta.per_page ? <Pager page={page} total={list.data.meta.total} perPage={list.data.meta.per_page} onPage={setPage} /> : null}
    </View>
  );
}

const styles = StyleSheet.create({ actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 } });
