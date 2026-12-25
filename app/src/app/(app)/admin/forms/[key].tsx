import { useLocalSearchParams } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { useDesignForm } from '../../../../features/builder/api';
import { BuilderScreen } from '../../../../features/builder/BuilderScreen';
import { EmptyState, ErrorState, SkeletonBlock } from '../../../../ui/states';
import { Screen } from '../../../../ui/Screen';

/** Form builder route: loads the form and hands the draft (else the published version) to the builder. */
export default function DesignEditor() {
  const { t } = useTranslation();
  const { key } = useLocalSearchParams<{ key: string }>();
  const detail = useDesignForm(key ?? null);

  if (detail.isLoading) return <Screen><SkeletonBlock lines={5} /></Screen>;
  if (detail.isError || !detail.data) return <Screen><ErrorState message={t('admin.load_form_failed')} onRetry={() => detail.refetch()} /></Screen>;

  const source = detail.data.draft?.definition ?? detail.data.published?.definition ?? null;
  if (!source) return <Screen><EmptyState title={t('admin.nothing_to_edit')} hint={t('admin.nothing_to_edit_hint')} /></Screen>;

  // Keying by the draft's version and state resets local edits when the server returns a different draft
  // (after publish, discard or a state change); a plain save keeps them.
  return (
    <BuilderScreen
      key={`${detail.data.key}:${detail.data.draft?.version ?? 'pub'}:${detail.data.draft?.state ?? ''}:${detail.data.published_version ?? ''}`}
      formKey={detail.data.key}
      detail={detail.data}
      initial={source}
    />
  );
}
