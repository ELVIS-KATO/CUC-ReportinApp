import { Redirect } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { TreasurerSamples } from '../../../features/treasury/TreasurerSamples';
import { useAuth } from '../../../lib/auth';
import { galleryAllowed } from '../../../lib/gallery-guard';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';

/** Treasurer sample screens (L32): sample data, reachable from the gallery only, not from any role's menu. */
export default function TreasurerSampleScreen() {
  const { t } = useTranslation();
  const { user } = useAuth();
  if (!galleryAllowed({ roles: user?.roles ?? [], dev: __DEV__, flag: process.env.EXPO_PUBLIC_GALLERY })) {
    return <Redirect href="/(app)/dashboard" />;
  }
  return (
    <Screen>
      <PageHeader title={t('treasury.title')} description={t('treasury.description')} />
      <TreasurerSamples />
    </Screen>
  );
}
