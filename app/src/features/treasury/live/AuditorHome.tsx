import { router } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useConfDate } from '../../../lib/useConfDate';
import { NeuButton } from '../../../ui/NeuButton';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { markStatusKey } from './markState';
import { useVisitList } from './api';
import { Line, Panel } from './parts';

/** The auditor's Home (L310.6): the assigned churches, most open exceptions first. */
export function AuditorHome() {
  const { t } = useTranslation();
  const { user } = useAuth();
  const cd = useConfDate();
  const list = useVisitList();
  const rows = list.data ?? [];
  return (
    <Screen>
      <PageHeader title={t('p11.audit.home_title', { name: user?.name ?? '' })} description={t('p11.audit.home_subtitle')} />
      <LoadNotice of={list} />
      {list.isLoading ? <SkeletonBlock lines={5} /> : null}
      {list.data && rows.length === 0 ? <EmptyState title={t('p11.audit.none_title')} hint={t('p11.audit.none_hint')} /> : null}
      <View style={styles.grid}>
        {rows.map((r) => (
          <View key={r.church.id} style={styles.cell}>
            <Panel
              testID={`visit-${r.church.id}`}
              title={r.church.name}
              hint={r.district?.name}
              actions={<NeuButton title={t('p11.audit.open')} size="sm" accessibilityLabel={`${t('p11.audit.open')}: ${r.church.name}`} onPress={() => router.push(`/(app)/audit/${r.church.id}` as never)} />}
            >
              <Line strong>{t('p11.audit.open_exceptions', { count: r.open_exceptions })}</Line>
              <Line>{t('p11.audit.open_findings', { count: r.open_findings })}</Line>
              <Line soft>
                {r.last_audited?.period ? `${t('p11.audit.last_audited', { period: r.last_audited.period, date: cd.day(r.last_audited.at, true) })} · ${t(markStatusKey(r.last_audited.status))}` : t('p11.audit.never_audited')}
              </Line>
            </Panel>
          </View>
        ))}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({ grid: { flexDirection: 'row', flexWrap: 'wrap', columnGap: 14 }, cell: { flexGrow: 1, flexBasis: 320, minWidth: 0 } });
