/**
 * The Translations tab (D43, docs/p5/DESIGN.md 4.1): every label of the draft with English and Luganda
 * side by side, edited inline in the definition. A filter shows the missing ones; they are warnings
 * and never block a publish (L154), English shows where a text is missing.
 */
import { Link } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuInput } from '../../ui/NeuInput';
import { NeuToggle } from '../../ui/NeuToggle';
import { useViewportWidth } from '../../lib/viewport';
import type { FormDefinition } from '../forms/types';
import { describeIssuePath } from './keys';
import { filterEntries, labelEntries, missingCount, setLabelText } from './translations';

type Props = {
  definition: FormDefinition;
  readOnly: boolean;
  /** The form has a published version: the L11 overlay can differ from the inline text. */
  published: boolean;
  onChange: (next: FormDefinition) => void;
};

const PAGE = 60;

export function TranslationsTab({ definition, readOnly, published, onChange }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const width = useViewportWidth();
  const [missingOnly, setMissingOnly] = useState(false);
  const [search, setSearch] = useState('');
  const [shown, setShown] = useState(PAGE);

  const entries = useMemo(() => labelEntries(definition), [definition]);
  const missing = missingCount(entries);
  const rows = useMemo(() => filterEntries(entries, { missingOnly, search }), [entries, missingOnly, search]);
  const side = width >= 720;

  return (
    <View>
      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.tr.title')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.tr.hint')}</Text>
        <Text style={[styles.count, { color: missing > 0 ? theme.warnText : theme.good }]} accessibilityLiveRegion="polite">
          {missing > 0 ? t('builder.tr.missing_count', { count: missing }) : t('builder.tr.all_done')}
        </Text>
        {published ? (
          <Text style={[styles.hint, { color: theme.textSoft }]}>
            {t('builder.tr.overlay_note')}{' '}
            <Link href={'/(app)/admin/translations' as never} style={{ color: theme.link }}>{t('builder.tr.overlay_link')}</Link>
          </Text>
        ) : null}
        <NeuToggle label={t('builder.tr.missing_only')} value={missingOnly} onChange={(v) => { setMissingOnly(v); setShown(PAGE); }} />
        <NeuInput label={t('builder.tr.search')} value={search} onChangeText={(v) => { setSearch(v); setShown(PAGE); }} autoCapitalize="none" />
      </GlassCard>

      {rows.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.tr.none')}</Text> : null}
      {rows.slice(0, shown).map((e) => (
        <GlassCard key={e.path} style={styles.card}>
          <Text style={[styles.where, { color: theme.textSoft }]} numberOfLines={1}>
            {t(`builder.tr.kind.${e.kind}`, { defaultValue: e.kind })}{e.path.startsWith('sections[') ? ` · ${describeIssuePath(e.path, definition)}` : ''}
          </Text>
          <View style={[styles.pair, side && styles.pairSide]}>
            <View style={styles.cell}>
              <NeuInput
                label={`${t('builder.english')}`}
                value={e.en}
                editable={!readOnly}
                multiline={e.en.length > 80}
                onChangeText={(v) => onChange(setLabelText(definition, e.path, 'en', v))}
              />
            </View>
            <View style={styles.cell}>
              <NeuInput
                label={`${t('builder.luganda')}${e.missing ? ` — ${t('builder.tr.missing')}` : ''}`}
                value={e.lg}
                editable={!readOnly}
                multiline={e.en.length > 80}
                placeholder={e.needs ? e.en : undefined}
                onChangeText={(v) => onChange(setLabelText(definition, e.path, 'lg', v))}
              />
            </View>
          </View>
        </GlassCard>
      ))}
      {rows.length > shown ? (
        <Text style={[styles.more, { color: theme.link }]} accessibilityRole="button" onPress={() => setShown((n) => n + PAGE)}>
          {t('builder.tr.show_more', { count: rows.length - shown })}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: 10 },
  title: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 2 },
  hint: { fontSize: FontSize.sm, marginBottom: 8 },
  count: { fontSize: FontSize.sm, fontWeight: '700', marginBottom: 8 },
  where: { fontSize: FontSize.xs, fontWeight: '700', marginBottom: 4 },
  pair: { gap: 8 },
  pairSide: { flexDirection: 'row' },
  cell: { flex: 1, minWidth: 0 },
  more: { fontWeight: '700', paddingVertical: 12, textAlign: 'center' },
});
