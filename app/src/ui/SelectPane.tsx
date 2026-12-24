import { useState } from 'react';
import { FlatList, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../constants/theme';
import { filterOptions, type ComboOption } from '../lib/combobox';
import { allState, selectAll, selectNone, toggleValue } from '../lib/select-pane';
import { useTheme } from '../lib/theme';
import { FIELD_INPUT_PROPS, FIELD_PROPS, fieldBox } from './field';
import { Icon } from './Icon';
import { NeuButton } from './NeuButton';
import { OptionRow } from './OptionRow';

type Props = {
  options: readonly ComboOption[];
  selected: readonly string[];
  onChange: (next: string[]) => void;
  /** Many choices (checkboxes, select all and none, count) or one. Default true. */
  multiple?: boolean;
  /** Search box above the list. Default true. */
  searchable?: boolean;
  /** Accessible name of the pane and the search box. */
  label: string;
  /** Tallest the list grows before it scrolls. */
  maxHeight?: number;
};

/**
 * Select pane (L30): a searchable list with checkboxes, a "N selected" count and select all or none.
 * Select all and none act on what the search shows, so a filtered clear never drops hidden ticks.
 * Used as the body of a sheet or dialog, and by the combobox on phones.
 */
export function SelectPane({ options, selected, onChange, multiple = true, searchable = true, label, maxHeight = 360 }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [query, setQuery] = useState('');
  const [focused, setFocused] = useState(false);
  const shown = filterOptions(options, query);
  const state = allState(selected, options, query);

  return (
    <View accessibilityLabel={label}>
      {searchable ? (
        <View {...FIELD_PROPS} style={[fieldBox(theme, { focused }), styles.search]}>
          <Icon name="search" size={18} color={theme.textSoft} />
          <TextInput
            {...FIELD_INPUT_PROPS}
            value={query}
            onChangeText={setQuery}
            onFocus={() => setFocused(true)}
            onBlur={() => setFocused(false)}
            placeholder={t('ui.search_options')}
            placeholderTextColor={theme.textSoft}
            accessibilityLabel={t('ui.search_in', { label })}
            autoCapitalize="none"
            autoCorrect={false}
            style={[styles.input, { color: theme.text }]}
          />
        </View>
      ) : null}
      {multiple ? (
        <View style={styles.bar}>
          <Text accessibilityLiveRegion="polite" style={[styles.count, { color: theme.textSoft }]}>
            {t('ui.selected_count', { count: selected.length })}
          </Text>
          <NeuButton title={t('ui.select_all')} variant="ghost" size="sm" disabled={state === 'all'} onPress={() => onChange(selectAll(selected, options, query))} />
          <NeuButton title={t('ui.select_none')} variant="ghost" size="sm" disabled={state === 'none'} onPress={() => onChange(selectNone(selected, options, query))} />
        </View>
      ) : null}
      <FlatList
        data={shown}
        keyExtractor={(o) => o.value}
        style={{ maxHeight }}
        keyboardShouldPersistTaps="handled"
        ListEmptyComponent={<Text style={[styles.empty, { color: theme.textSoft }]}>{t('ui.no_matches')}</Text>}
        renderItem={({ item }) => (
          <OptionRow
            label={item.label}
            hint={item.hint}
            disabled={item.disabled}
            mode={multiple ? 'check' : 'radio'}
            selected={selected.includes(item.value)}
            onPress={() => onChange(multiple ? toggleValue(selected, item.value) : [item.value])}
          />
        )}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  search: { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 6 },
  input: { flex: 1, minHeight: 46, fontSize: FontSize.base, fontFamily: Fonts.body },
  bar: { flexDirection: 'row', alignItems: 'center', gap: 4, marginBottom: 4 },
  count: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  empty: { padding: 16, textAlign: 'center', fontSize: FontSize.sm, fontFamily: Fonts.body },
});
