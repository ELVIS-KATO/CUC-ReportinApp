import { useId, useMemo, useReducer, useRef, useState } from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions, type HostInstance, type ScrollViewInstance, type TextInputKeyPressEvent } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Breakpoint, FontSize, Fonts, Radius } from '../constants/theme';
import { COMBO_INITIAL, comboReduce, filterOptions, type ComboOption } from '../lib/combobox';
import { toggleValue } from '../lib/select-pane';
import { useTheme } from '../lib/theme';
import { FIELD_INPUT_PROPS, FIELD_PROPS, fieldBox, labelStyle } from './field';
import { FieldMessage } from './FieldMessage';
import { Icon } from './Icon';
import { NeuButton } from './NeuButton';
import { OPTION_ROW_HEIGHT, OptionRow } from './OptionRow';
import { Overlay } from './Overlay';
import { Popover } from './Popover';
import { SelectPane } from './SelectPane';

type Common = {
  label: string;
  /** Keeps the label for screen readers and the sheet title but does not draw it (the form field already shows it). */
  hideLabel?: boolean;
  options: readonly ComboOption[];
  placeholder?: string;
  error?: string;
  helper?: string;
  disabled?: boolean;
  testID?: string;
};

type Props =
  | (Common & { multiple?: false; value: string | null; onChange: (value: string | null) => void; clearable?: boolean })
  | (Common & { multiple: true; value: readonly string[]; onChange: (value: string[]) => void; clearable?: boolean });

const LIST_MAX = 288;

/**
 * Searchable combobox (L30), single or multi. Web, 768 px and up: type to filter (the first match
 * is under the cursor), ArrowUp or ArrowDown to move, Enter to pick, Escape to close, Backspace on an
 * empty box removes the last tick (multi); the list is a popover with the ARIA combobox and listbox
 * roles. Phones and narrow windows: a tap opens a sheet with the select pane (search, checkboxes, count).
 */
export function Combobox(props: Props) {
  const { width } = useWindowDimensions();
  if (Platform.OS === 'web' && width >= Breakpoint.tablet) return <WebCombobox {...props} />;
  return <SheetCombobox {...props} />;
}

function selectedValues(props: Props): string[] {
  if (props.multiple) return [...props.value];
  return props.value === null || props.value === '' ? [] : [props.value];
}

function WebCombobox(props: Props) {
  const { label, hideLabel, options, placeholder, error, helper, disabled, testID, clearable } = props;
  const { t } = useTranslation();
  const { theme } = useTheme();
  const id = useId();
  const listId = `${id}-list`;
  const anchor = useRef<HostInstance | null>(null);
  const scroller = useRef<ScrollViewInstance | null>(null);
  const scrollY = useRef(0);
  const [focused, setFocused] = useState(false);
  const [state, dispatch] = useReducer((s: typeof COMBO_INITIAL, a: Parameters<typeof comboReduce>[1]) => comboReduce(s, a).state, COMBO_INITIAL);
  const selected = selectedValues(props);
  const single = !props.multiple;
  const selectedLabel = single ? options.find((o) => o.value === selected[0])?.label ?? '' : '';
  const visible = useMemo(() => filterOptions(options, state.query), [options, state.query]);
  const activeId = state.open && state.active >= 0 ? `${id}-opt-${state.active}` : undefined;

  const choose = (o: ComboOption) => {
    if (props.multiple) {
      props.onChange(toggleValue(props.value, o.value));
      dispatch({ type: 'type', query: '', count: options.length, options, keepValue: o.value });
    } else {
      props.onChange(o.value);
      dispatch({ type: 'reset' });
    }
  };

  const reveal = (index: number) => {
    const top = index * OPTION_ROW_HEIGHT;
    if (top < scrollY.current) scroller.current?.scrollTo({ y: top, animated: false });
    else if (top + OPTION_ROW_HEIGHT > scrollY.current + LIST_MAX) scroller.current?.scrollTo({ y: top + OPTION_ROW_HEIGHT - LIST_MAX, animated: false });
  };

  const onKeyPress = (e: TextInputKeyPressEvent) => {
    const key = e.nativeEvent.key;
    if (key === 'Backspace' && props.multiple && state.query === '' && props.value.length > 0) {
      props.onChange(props.value.slice(0, -1));
      return;
    }
    const result = comboReduce(state, { type: 'key', key, options: visible });
    if (result.handled) e.preventDefault();
    if (result.chosen) choose(result.chosen);
    else {
      dispatch({ type: 'key', key, options: visible });
      if (result.state.active >= 0 && result.state.active !== state.active) reveal(result.state.active);
    }
  };

  const openList = () => {
    if (state.open || disabled) return;
    const at = visible.findIndex((o) => o.value === selected[0]);
    dispatch({ type: 'open', count: visible.length, selectedIndex: at >= 0 ? at : undefined });
  };

  const display = state.open || focused ? state.query : selectedLabel;
  const web = {
    role: 'combobox',
    'aria-expanded': state.open,
    'aria-controls': listId,
    'aria-autocomplete': 'list',
    'aria-activedescendant': activeId,
    // clicking the focused field again reopens a list closed with Escape (RN-web forwards onClick, not onPress)
    onClick: openList,
  } as Record<string, unknown>;

  return (
    <View style={styles.wrap}>
      {hideLabel ? null : <Text style={labelStyle(theme)}>{label}</Text>}
      <View ref={anchor} {...FIELD_PROPS} style={[fieldBox(theme, { focused, error: !!error, disabled }), styles.field]}>
        {props.multiple ? props.value.map((v) => {
          const o = options.find((x) => x.value === v);
          return (
            <View key={v} style={[styles.chip, { backgroundColor: theme.hover, borderColor: theme.borderStrong }]}>
              <Text style={[styles.chipText, { color: theme.text }]} numberOfLines={1}>{o?.label ?? v}</Text>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={t('ui.remove_item', { name: o?.label ?? v })}
                disabled={disabled}
                onPress={() => props.onChange(props.value.filter((x) => x !== v))}
                style={styles.chipX}
              >
                <Icon name="close" size={14} color={theme.text} />
              </Pressable>
            </View>
          );
        }) : null}
        <TextInput
          testID={testID}
          accessibilityLabel={label}
          editable={!disabled}
          value={display}
          placeholder={selected.length === 0 || single ? (single && selectedLabel ? selectedLabel : placeholder ?? t('ui.type_to_search')) : ''}
          placeholderTextColor={theme.textSoft}
          autoCapitalize="none"
          autoCorrect={false}
          onChangeText={(q) => { const next = filterOptions(options, q); dispatch({ type: 'type', query: q, count: next.length, options: next }); }}
          onFocus={() => { setFocused(true); openList(); }}
          onBlur={() => setFocused(false)}
          onKeyPress={onKeyPress}
          style={[styles.input, { color: theme.text }]}
          {...web}
          {...FIELD_INPUT_PROPS}
        />
        {clearable && selected.length > 0 && !disabled ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('ui.clear')}
            onPress={() => (props.multiple ? props.onChange([]) : props.onChange(null))}
            style={styles.iconBtn}
          >
            <Icon name="close" size={16} color={theme.textSoft} />
          </Pressable>
        ) : null}
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t(state.open ? 'ui.close_list' : 'ui.open_list')}
          accessibilityState={{ expanded: state.open }}
          disabled={disabled}
          onPress={() => dispatch(state.open ? { type: 'close' } : { type: 'open', count: visible.length })}
          style={styles.iconBtn}
        >
          <Icon name={state.open ? 'chevron-up' : 'chevron-down'} size={18} color={theme.textSoft} />
        </Pressable>
      </View>
      <FieldMessage error={error} helper={helper} />
      <Popover visible={state.open} onClose={() => dispatch({ type: 'close' })} anchorRef={anchor} matchWidth maxHeight={LIST_MAX + 8} manageFocus={false} wrapperRole="presentation" title={label}>
        <ScrollView
          ref={scroller}
          nativeID={listId}
          style={{ maxHeight: LIST_MAX }}
          onScroll={(e) => { scrollY.current = e.nativeEvent.contentOffset.y; }}
          scrollEventThrottle={32}
          {...({ role: 'listbox', 'aria-multiselectable': !!props.multiple } as object)}
          keyboardShouldPersistTaps="handled"
        >
          {visible.length === 0 ? <Text style={[styles.empty, { color: theme.textSoft }]}>{t('ui.no_matches')}</Text> : null}
          {visible.map((o, i) => (
            <OptionRow
              key={o.value}
              nativeID={`${id}-opt-${i}`}
              listbox
              label={o.label}
              hint={o.hint}
              disabled={o.disabled}
              mode={props.multiple ? 'check' : 'radio'}
              selected={selected.includes(o.value)}
              active={i === state.active}
              onPress={() => choose(o)}
            />
          ))}
        </ScrollView>
      </Popover>
    </View>
  );
}

function SheetCombobox(props: Props) {
  const { label, hideLabel, options, placeholder, error, helper, disabled, testID } = props;
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [open, setOpen] = useState(false);
  const [focused, setFocused] = useState(false);
  const selected = selectedValues(props);
  const names = selected.map((v) => options.find((o) => o.value === v)?.label ?? v);
  const summary = names.length === 0 ? (placeholder ?? t('ui.choose')) : names.length <= 2 ? names.join(', ') : t('ui.selected_count', { count: names.length });

  return (
    <View style={styles.wrap}>
      {hideLabel ? null : <Text style={labelStyle(theme)}>{label}</Text>}
      <Pressable
        testID={testID}
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${summary}`}
        accessibilityState={{ expanded: open, disabled: !!disabled }}
        disabled={disabled}
        onPress={() => setOpen(true)}
        onFocus={() => setFocused(true)}
        onBlur={() => setFocused(false)}
        style={[fieldBox(theme, { focused, error: !!error, disabled }), styles.sheetField]}
      >
        <Text style={[styles.summary, { color: names.length ? theme.text : theme.textSoft }]} numberOfLines={1}>{summary}</Text>
        <Icon name="chevron-down" size={18} color={theme.textSoft} />
      </Pressable>
      <FieldMessage error={error} helper={helper} />
      <Overlay visible={open} onClose={() => setOpen(false)} variant="sheet" title={label}>
        <SelectPane
          label={label}
          options={options}
          selected={selected}
          multiple={!!props.multiple}
          onChange={(next) => {
            if (props.multiple) props.onChange(next);
            else {
              props.onChange(next[0] ?? null);
              setOpen(false);
            }
          }}
        />
        {props.multiple ? <NeuButton title={t('common.done')} onPress={() => setOpen(false)} fullWidth /> : null}
      </Overlay>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 16 },
  field: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6, paddingVertical: 2 },
  sheetField: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  input: { flex: 1, minWidth: 120, minHeight: 44, fontSize: FontSize.base, fontFamily: Fonts.body },
  summary: { flex: 1, fontSize: FontSize.base, fontFamily: Fonts.body },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  chip: { flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderRadius: Radius.pill, paddingLeft: 10, maxWidth: 220 },
  chipText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, flexShrink: 1 },
  chipX: { width: 32, height: 32, alignItems: 'center', justifyContent: 'center' },
  empty: { padding: 16, textAlign: 'center', fontSize: FontSize.sm, fontFamily: Fonts.body },
});
