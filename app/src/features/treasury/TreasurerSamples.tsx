import { useLocalSearchParams, router } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { SegmentedControl } from '../../ui/SegmentedControl';
import { DeclarationView } from './DeclarationView';
import { SampleBanner } from './parts';
import { SabbathView } from './SabbathView';
import { useSampleWeek } from './state';
import { ExecutiveView, GiversView, HistoryView, HomeView, type ViewKey } from './views';

export const VIEW_KEYS: ViewKey[] = ['home', 'sabbath', 'declaration', 'givers', 'history', 'executive'];

/** The treasurer sample screens (L32): one route, a switch between the screens, one shared in-memory sample week. */
export function TreasurerSamples() {
  const { t } = useTranslation();
  const params = useLocalSearchParams<{ view?: string }>();
  const view: ViewKey = VIEW_KEYS.includes(params.view as ViewKey) ? (params.view as ViewKey) : 'home';
  const week = useSampleWeek();
  const go = (v: ViewKey) => router.setParams({ view: v });

  return (
    <View style={styles.wrap}>
      <SampleBanner />
      <SegmentedControl
        accessibilityLabel={t('treasury.views_label')}
        value={view}
        onChange={(v) => go(v as ViewKey)}
        options={VIEW_KEYS.map((k) => ({ value: k, label: t(`treasury.view.${k}`) }))}
      />
      {view === 'home' ? <HomeView week={week} go={go} /> : null}
      {view === 'sabbath' ? <SabbathView week={week} /> : null}
      {view === 'declaration' ? <DeclarationView week={week} /> : null}
      {view === 'givers' ? <GiversView week={week} /> : null}
      {view === 'history' ? <HistoryView week={week} /> : null}
      {view === 'executive' ? <ExecutiveView /> : null}
    </View>
  );
}

const styles = StyleSheet.create({ wrap: { gap: 16 } });
