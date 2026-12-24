import { Redirect, useLocalSearchParams } from 'expo-router';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../../constants/theme';
import { CreateDialog } from '../../../features/structure/CreateDialog';
import { DetailPanel } from '../../../features/structure/DetailPanel';
import { useStructureTree } from '../../../features/structure/api';
import { flattenTree, levelRows, parentRef, todayIn, toggleKey, type NodeRef } from '../../../features/structure/model';
import { DrillList, WideTree } from '../../../features/structure/TreeView';
import { TypesPanel } from '../../../features/structure/TypesPanel';
import { Banner, ToggleChip } from '../../../features/settings/parts';
import { useTerms } from '../../../i18n/useTerms';
import { useAuth } from '../../../lib/auth';
import { useConfig } from '../../../lib/ConfigProvider';
import { useTheme } from '../../../lib/theme';
import { ApiError } from '../../../lib/api';
import { GlassCard } from '../../../ui/GlassCard';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

const WIDE = 900;

/** IT admin: zones and the station, districts and churches, with move, retire, history and types (D29, D31, D38, D42). */
export default function AdminStructure() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const { config } = useConfig();
  const today = todayIn(config.signed_in?.calendar.timezone ?? 'UTC');
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  const params = useLocalSearchParams<{ tab?: string }>();
  const [tab, setTab] = useState<'tree' | 'types'>(params.tab === 'types' ? 'types' : 'tree');
  const [query, setQuery] = useState('');
  const [search, setSearch] = useState('');
  const [showRetired, setShowRetired] = useState(false);
  const [open, setOpen] = useState<Set<string>>(() => new Set());
  const [selected, setSelected] = useState<NodeRef | null>(null);
  const [drill, setDrill] = useState<NodeRef | null>(null);
  const [adding, setAdding] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    const id = setTimeout(() => setSearch(query), 300);
    return () => clearTimeout(id);
  }, [query]);
  useEffect(() => {
    if (!notice) return;
    const id = setTimeout(() => setNotice(null), 8000);
    return () => clearTimeout(id);
  }, [notice]);

  const tree = useStructureTree({ includeRetired: showRetired, search }, can('structure.manage'));
  const data = tree.data;
  // The first time the tree arrives, open the zones so the districts show; after that the admin decides.
  const opened = useRef(false);
  useEffect(() => {
    if (data && !opened.current) {
      opened.current = true;
      setOpen(new Set(data.zones.map((z) => `zone:${z.id}`)));
    }
  }, [data]);
  const searching = search.trim() !== '';
  const rows = useMemo(() => flattenTree(data, open, searching, today), [data, open, searching, today]);
  const phoneRows = useMemo(() => levelRows(data, drill, today), [data, drill, today]);

  if (!can('structure.manage')) return <Redirect href="/(app)/admin" />;

  const offline = tree.error instanceof ApiError && tree.error.status === 0;
  const flash = (m: string) => setNotice(m);
  const counts = data?.counts;

  const filters = (
    <View style={styles.toolbar}>
      <View style={{ flex: 1, minWidth: 200 }}>
        <NeuInput label={t('common.search')} value={query} onChangeText={setQuery} placeholder={t('structure.search_placeholder')} autoCapitalize="none" />
      </View>
      <View style={styles.toolbarBtns}>
        <ToggleChip label={t('structure.show_retired')} on={showRetired} onPress={() => setShowRetired((v) => !v)} />
        <NeuButton title={t('structure.add_zone')} onPress={() => setAdding(true)} />
      </View>
    </View>
  );

  const treeCard = (
    <GlassCard style={wide ? styles.left : undefined}>
      {counts ? (
        <Text style={[styles.counts, { color: theme.textSoft }]}>
          {t('structure.counts', { zones: counts.zones, stations: counts.stations, districts: counts.districts, churches: counts.churches, zoneLabel: terms.level('zone', counts.zones), stationLabel: terms.level('station', counts.stations), districtLabel: terms.level('district', counts.districts), churchLabel: terms.level('church', counts.churches) })}
        </Text>
      ) : null}
      {tree.isLoading ? <SkeletonBlock lines={6} /> : null}
      {tree.error && !offline ? <ErrorState message={tree.error.message} onRetry={() => void tree.refetch()} /> : null}
      {data ? (
        wide ? (
          <WideTree
            rows={rows}
            selected={selected}
            onSelect={setSelected}
            onToggle={(k) => setOpen((s) => toggleKey(s, k))}
          />
        ) : (
          <DrillList
            tree={data}
            rows={phoneRows}
            parent={drill}
            onOpen={(r) => { setDrill(r); }}
            onDetail={setSelected}
            onUp={() => setDrill(drill ? parentRef(data, drill) : null)}
          />
        )
      ) : null}
    </GlassCard>
  );

  return (
    <Screen>
      <View style={styles.page}>
        <PageHeader title={t('structure.title')} description={t('structure.description')} />
        <View style={styles.tabs} accessibilityRole="tablist">
          {(['tree', 'types'] as const).map((k) => (
            <Pressable
              key={k}
              accessibilityRole="tab"
              accessibilityState={{ selected: tab === k }}
              onPress={() => setTab(k)}
              style={[styles.pill, { backgroundColor: tab === k ? theme.accent : theme.card, borderColor: tab === k ? theme.accent : theme.borderStrong }]}
            >
              <Text style={[styles.pillText, { color: tab === k ? theme.card : theme.text }]}>{t(`structure.tab_${k}`)}</Text>
            </Pressable>
          ))}
        </View>

        {notice ? <Banner tone="ok">{notice}</Banner> : null}
        {offline ? <OfflineBanner /> : null}

        {tab === 'types' ? (
          <TypesPanel onNotice={flash} />
        ) : (
          <>
            {data?.warnings?.includes('multiple_stations') ? <Banner tone="info">{t('structure.warning.multiple_stations')}</Banner> : null}
            {filters}
            {wide ? (
              <View style={styles.split}>
                {treeCard}
                <View style={styles.right}>
                  {selected ? (
                    <DetailPanel key={`${selected.kind}:${selected.id}`} refNode={selected} tree={data} onNotice={flash} />
                  ) : (
                    <GlassCard><Text style={[styles.hint, { color: theme.textSoft }]}>{t('structure.pick_item')}</Text></GlassCard>
                  )}
                </View>
              </View>
            ) : selected ? (
              <View>
                <Pressable onPress={() => setSelected(null)} accessibilityRole="button" accessibilityLabel={t('common.back')} style={styles.back}>
                  <Text style={{ color: theme.link, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm }}>‹ {t('common.back')}</Text>
                </Pressable>
                <DetailPanel key={`${selected.kind}:${selected.id}`} refNode={selected} tree={data} onNotice={flash} />
              </View>
            ) : treeCard}
          </>
        )}

        {adding ? <CreateDialog kind="zone" onClose={() => setAdding(false)} onDone={(m) => { setAdding(false); flash(m); }} /> : null}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1280, alignSelf: 'center' },
  tabs: { flexDirection: 'row', gap: 8, marginBottom: 16 },
  pill: { minHeight: 44, paddingHorizontal: 18, borderRadius: Radius.pill, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  pillText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  toolbar: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, alignItems: 'flex-end', marginBottom: 4 },
  toolbarBtns: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center', marginBottom: 16 },
  split: { flexDirection: 'row', alignItems: 'flex-start', gap: 16 },
  left: { width: 440, flexShrink: 0 },
  right: { flex: 1, minWidth: 0 },
  counts: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginBottom: 8 },
  hint: { fontFamily: Fonts.body, fontSize: FontSize.sm },
  back: { minHeight: 44, justifyContent: 'center' },
});
