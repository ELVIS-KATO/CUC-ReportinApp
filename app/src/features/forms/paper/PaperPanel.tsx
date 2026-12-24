import { useState, type ReactNode } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { ApiError } from '../../../lib/api';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';
import { usePaper } from './api';
import { PaperViewer } from './PaperViewer';

/**
 * A report shown as the paper (D30): the paper view by default for every role, with one tap to the structured
 * details view. `details` is the existing read-only form render; `actions` sit beside the zoom buttons.
 */
export function PaperPanel({ submissionId, locale, details, actions }: {
  submissionId: number;
  locale?: string;
  details: ReactNode;
  actions?: ReactNode;
}) {
  const { t } = useTranslation();
  const [view, setView] = useState<'paper' | 'details'>('paper');
  const paper = usePaper(view === 'paper' ? submissionId : null, { locale });

  // Offline the paper model is not cached, but the submission is: fall back to the details view.
  const paperOffline = view === 'paper' && paper.error instanceof ApiError && paper.error.status === 0;
  const shown = paperOffline ? 'details' : view;

  return (
    <View style={{ gap: 12 }}>
      <View accessibilityLabel={t('paper.view_switch')}>
        <SegmentedControl
          options={[{ value: 'paper', label: t('paper.view_paper') }, { value: 'details', label: t('paper.view_details') }]}
          value={shown}
          onChange={(v) => setView(v as 'paper' | 'details')}
        />
      </View>
      {paperOffline ? <OfflineBanner /> : null}
      {shown === 'details' ? details : paper.isLoading ? (
        <SkeletonBlock height={320} />
      ) : paper.error ? (
        paper.error instanceof ApiError && paper.error.status === 0
          ? <OfflineBanner />
          : <ErrorState message={paper.error.message} onRetry={() => void paper.refetch()} />
      ) : paper.data ? (
        <PaperViewer paper={paper.data} actions={actions} />
      ) : null}
    </View>
  );
}
