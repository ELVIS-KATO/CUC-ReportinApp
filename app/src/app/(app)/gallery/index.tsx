import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, type ReactNode } from 'react';
import { Platform, ScrollView, StyleSheet, Text, View, type LayoutChangeEvent, type ScrollViewInstance } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Fonts, FontSize, MaxContentWidth } from '../../../constants/theme';
import {
  ButtonsSection, CardsSection, ChoosersSection, ControlsSection, DialogsSection, FeedbackSection, GlassSection, InputsSection,
  PickersSection, SECTION_KEYS, ShellSection, StatesSection, TablesSection, ThemeSection, type SectionKey,
} from '../../../features/gallery/sections';
import { useAuth } from '../../../lib/auth';
import { galleryAllowed } from '../../../lib/gallery-guard';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Chip } from '../../../ui/Chip';
import { PageHeader } from '../../../ui/PageHeader';
import { TileCard } from '../../../ui/TileCard';
import { useBreakpoint } from '../../../ui/Screen';

const BODY: Record<SectionKey, () => ReactNode> = {
  theme: () => <ThemeSection />,
  glass: () => <GlassSection />,
  buttons: () => <ButtonsSection />,
  inputs: () => <InputsSection />,
  pickers: () => <PickersSection />,
  choosers: () => <ChoosersSection />,
  controls: () => <ControlsSection />,
  feedback: () => <FeedbackSection />,
  tables: () => <TablesSection />,
  cards: () => <CardsSection />,
  dialogs: () => <DialogsSection />,
  states: () => <StatesSection />,
  shell: () => <ShellSection />,
};

/**
 * Component gallery (L31): every component of the kit in every state, in the current theme. Development builds and
 * the IT admin only. Each section has an anchor (`?section=inputs`, and a button in the section list), which is what
 * the screenshot script uses.
 */
export default function GalleryScreen() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { user } = useAuth();
  const { phone, desktop } = useBreakpoint();
  const params = useLocalSearchParams<{ section?: string }>();
  const scroller = useRef<ScrollViewInstance | null>(null);
  const offsets = useRef<Partial<Record<SectionKey, number>>>({});
  const pad = phone ? 16 : desktop ? 32 : 24;

  const scrollTo = useCallback((key: SectionKey) => {
    const y = offsets.current[key];
    if (y !== undefined) scroller.current?.scrollTo({ y: Math.max(0, y - 8), animated: false });
  }, []);

  useEffect(() => {
    const key = params.section as SectionKey | undefined;
    if (!key || !SECTION_KEYS.includes(key)) return undefined;
    const id = setTimeout(() => scrollTo(key), 350);
    return () => clearTimeout(id);
  }, [params.section, scrollTo]);

  if (!galleryAllowed({ roles: user?.roles ?? [], dev: __DEV__, flag: process.env.EXPO_PUBLIC_GALLERY })) {
    return <Redirect href="/(app)/dashboard" />;
  }

  const onLayout = (key: SectionKey) => (e: LayoutChangeEvent) => {
    offsets.current[key] = e.nativeEvent.layout.y;
  };

  return (
    <View style={[styles.root, { backgroundColor: theme.page }]}>
      <ScrollView ref={scroller} contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
        <View style={[styles.column, { padding: pad }]}>
          <PageHeader title={t('gallery.title')} description={t('gallery.description')} />
          <TileCard
            title={t('gallery.treasurer_link')}
            subtitle={t('gallery.treasurer_link_hint')}
            icon="forms"
            onPress={() => router.push('/(app)/gallery/treasurer' as never)}
            testID="gallery-treasurer-link"
          />
          <Text accessibilityRole="header" style={[styles.toc, { color: theme.textSoft }]}>{t('gallery.toc')}</Text>
          <View style={styles.chips}>
            {SECTION_KEYS.map((k) => (
              <Chip key={k} label={t(`gallery.section.${k}`)} onPress={() => (Platform.OS === 'web' ? router.setParams({ section: k }) : scrollTo(k))} selected={params.section === k} />
            ))}
          </View>
          {SECTION_KEYS.map((k) => (
            <View key={k} nativeID={`gallery-${k}`} testID={`gallery-${k}`} onLayout={onLayout(k)} style={styles.section}>
              <Text accessibilityRole="header" style={[styles.h2, { color: theme.text }]}>{t(`gallery.section.${k}`)}</Text>
              <GlassCard style={styles.card}>{BODY[k]()}</GlassCard>
            </View>
          ))}
        </View>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  scroll: { flexGrow: 1 },
  column: { flexGrow: 1, width: '100%', maxWidth: MaxContentWidth, alignSelf: 'center', gap: 12 },
  toc: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginTop: 8 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  section: { gap: 8, marginTop: 16 },
  h2: { fontFamily: Fonts.heading, fontSize: FontSize.lg },
  card: { padding: 16 },
});
