import { useMemo, useState } from 'react';
import { FlatList, Modal, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, Spacing } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { errorStyle, fieldBox, helperStyle, labelStyle } from '../../ui/field';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';

/** IANA zone names from the platform; falls back to the given names plus UTC where Intl cannot list them. */
export function listTimezones(extra: string[] = []): string[] {
  let zones: string[] = [];
  try {
    const intl = Intl as unknown as { supportedValuesOf?: (k: string) => string[] };
    zones = intl.supportedValuesOf?.('timeZone') ?? [];
  } catch {
    zones = [];
  }
  return [...new Set(['UTC', ...zones, ...extra.filter(Boolean)])].sort();
}

/** Searchable timezone picker: a field that opens a dialog with a search box and the zone list. */
export function TimezonePicker({ label, value, onChange, error, helper, extra }: {
  label: string; value: string; onChange: (zone: string) => void; error?: string; helper?: string; extra?: string[];
}) {
  const { theme } = useTheme();
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const zones = useMemo(() => listTimezones([value, ...(extra ?? [])]), [value, extra]);
  const shown = useMemo(() => {
    const needle = q.trim().toLowerCase().replace(/\s+/g, '_');
    return (needle ? zones.filter((z) => z.toLowerCase().includes(needle)) : zones).slice(0, 80);
  }, [zones, q]);
  return (
    <View style={styles.wrap}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${value}`}
        onPress={() => setOpen(true)}
        style={[fieldBox(theme, { error: !!error }), styles.field]}
      >
        <Text style={[styles.value, { color: theme.text }]} numberOfLines={1}>{value || '—'}</Text>
        <Text style={{ color: theme.textSoft }}>▾</Text>
      </Pressable>
      {error ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{error}</Text> : helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null}
      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        <View style={styles.backdrop}>
          <Pressable style={StyleSheet.absoluteFill} onPress={() => setOpen(false)} accessibilityRole="button" accessibilityLabel={t('common.close')} />
          <View style={styles.dialog}>
            <GlassCard>
              <Text style={[styles.title, { color: theme.text }]}>{label}</Text>
              <TextInput
                value={q}
                onChangeText={setQ}
                autoFocus
                placeholder={t('settings.tz_search')}
                placeholderTextColor={theme.textSoft}
                accessibilityLabel={t('settings.tz_search')}
                style={[fieldBox(theme, {}), { color: theme.text, fontFamily: Fonts.body, marginBottom: 8 }]}
              />
              <FlatList
                data={shown}
                keyExtractor={(z) => z}
                style={{ maxHeight: 320 }}
                keyboardShouldPersistTaps="handled"
                ListEmptyComponent={<Text style={[styles.empty, { color: theme.textSoft }]}>{t('settings.tz_none')}</Text>}
                renderItem={({ item }) => (
                  <Pressable
                    accessibilityRole="button"
                    onPress={() => { onChange(item); setOpen(false); setQ(''); }}
                    style={[styles.option, item === value && { backgroundColor: theme.accent }]}
                  >
                    <Text style={[styles.optionText, { color: item === value ? theme.card : theme.text }]}>{item}</Text>
                  </Pressable>
                )}
              />
              <NeuButton title={t('common.close')} variant="secondary" onPress={() => setOpen(false)} />
            </GlassCard>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(4) },
  field: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  value: { fontSize: FontSize.base, fontFamily: Fonts.body, flex: 1 },
  backdrop: { flex: 1, backgroundColor: 'rgba(11,31,51,0.4)', justifyContent: 'center', padding: 16 },
  dialog: { width: '100%', maxWidth: 480, alignSelf: 'center' },
  title: { fontFamily: Fonts.headingSemi, fontSize: FontSize.base, marginBottom: 10 },
  empty: { padding: 12, fontFamily: Fonts.body },
  option: { minHeight: 44, justifyContent: 'center', paddingHorizontal: 12, borderRadius: Radius.control },
  optionText: { fontFamily: Fonts.body, fontSize: FontSize.base },
});
