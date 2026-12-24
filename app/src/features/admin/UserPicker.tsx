import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { useAdminUsers } from './api';

export type PickedUser = { id: number; name: string };

/**
 * Searchable single-user picker for admin forms: type 2+ letters of a name, email or phone,
 * tap a result. Only approved (active) accounts are offered.
 */
export function UserPicker({ label, value, onChange }: { label: string; value: PickedUser | null; onChange: (u: PickedUser | null) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [search, setSearch] = useState('');
  const term = search.trim();
  const { data, isFetching } = useAdminUsers({ search: term.length >= 2 ? term : undefined, status: 'approved' });
  const results = term.length >= 2 ? (data?.data ?? []).slice(0, 8) : [];

  return (
    <View style={styles.wrap}>
      <Text style={[styles.label, { color: theme.textSoft }]}>{label}</Text>
      {value ? (
        <View style={styles.selected}>
          <Text style={[styles.name, { color: theme.text }]}>{value.name}</Text>
          <Pressable onPress={() => onChange(null)} accessibilityRole="button" accessibilityLabel={t('common.remove')}>
            <Text style={styles.remove}>{t('common.remove')}</Text>
          </Pressable>
        </View>
      ) : (
        <>
          <TextInput
            value={search}
            onChangeText={setSearch}
            placeholder={t('admin.search_users_placeholder')}
            placeholderTextColor={theme.textSoft}
            autoCapitalize="none"
            style={[styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}
            accessibilityLabel={label}
          />
          {term.length >= 2 && !isFetching && results.length === 0 ? <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.no_users_match')}</Text> : null}
          <View style={styles.chips}>
            {results.map((u) => (
              <Pressable key={u.id} onPress={() => { onChange({ id: u.id, name: u.name }); setSearch(''); }} style={[styles.chip, { borderColor: theme.glassBorder }]} accessibilityRole="button">
                <Text style={[styles.chipText, { color: theme.text }]}>{u.name}{u.district ? ` · ${u.district}` : ''}</Text>
              </Pressable>
            ))}
          </View>
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginTop: 8, marginBottom: 4 },
  label: { fontSize: FontSize.sm, marginBottom: 4 },
  input: { borderWidth: 1, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10 },
  selected: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 6 },
  name: { fontWeight: '700' },
  remove: { color: Colors.danger },
  meta: { fontSize: FontSize.sm, marginTop: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 },
  chip: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, },
  chipText: { fontSize: FontSize.xs, fontWeight: '600' },
});
