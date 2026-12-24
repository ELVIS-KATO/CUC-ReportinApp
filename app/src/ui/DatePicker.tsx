import { useId, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View, type HostInstance } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../constants/theme';
import { isDateDisabled, isIsoDate, longDate, shortDate, todayIn, weekStartIndex, type DateLimits } from '../lib/calendar';
import { useConfig } from '../lib/ConfigProvider';
import { useTheme } from '../lib/theme';
import { Calendar } from './Calendar';
import { FIELD_INPUT_PROPS, FIELD_PROPS, fieldBox, labelStyle } from './field';
import { FieldMessage } from './FieldMessage';
import { Icon } from './Icon';
import { NeuButton } from './NeuButton';
import { Popover } from './Popover';

type Props = DateLimits & {
  label: string;
  /** `YYYY-MM-DD`, or the text typed so far (partial text is passed up so the form can show it as invalid). */
  value: string;
  onChange: (value: string) => void;
  error?: string;
  helper?: string;
  disabled?: boolean;
  /** Show a "Clear" button in the calendar (optional dates). */
  clearable?: boolean;
  testID?: string;
};

/**
 * Date field (L30): a typed `YYYY-MM-DD` box that still works exactly as before, plus a calendar
 * button that opens a popover on web and a bottom sheet on phones. "Today" and the first day of the
 * week come from the conference settings, never the device zone. Dates outside min and max are dimmed
 * and, when typed, flagged.
 */
export function DatePicker({ label, value, onChange, min, max, error, helper, disabled, clearable, testID }: Props) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const { calendar } = useConfig();
  const [open, setOpen] = useState(false);
  const [focused, setFocused] = useState(false);
  const anchor = useRef<HostInstance | null>(null);
  const popoverId = useId();
  const today = todayIn(calendar.timezone);
  const limits: DateLimits = { min, max };

  const typed = value.trim();
  const rangeError = isIsoDate(typed) && isDateDisabled(typed, limits)
    ? (min && typed < min ? t('ui.date_before_min', { date: shortDate(min, i18n.language) }) : t('ui.date_after_max', { date: shortDate(max ?? '', i18n.language) }))
    : undefined;
  const shownError = error ?? rangeError;

  const pick = (iso: string) => {
    onChange(iso);
    setOpen(false);
  };

  return (
    <View style={styles.wrap}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <View ref={anchor} {...FIELD_PROPS} style={[fieldBox(theme, { focused, error: !!shownError, disabled }), styles.row]}>
        <TextInput
          {...FIELD_INPUT_PROPS}
          testID={testID}
          accessibilityLabel={label}
          accessibilityHint={t('ui.date_hint')}
          value={value}
          editable={!disabled}
          onChangeText={(v) => onChange(v.trim())}
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          placeholder="YYYY-MM-DD"
          placeholderTextColor={theme.textSoft}
          maxLength={10}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType="numbers-and-punctuation"
          style={[styles.input, { color: theme.text }]}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('ui.choose_date')}
          accessibilityState={{ expanded: open, disabled: !!disabled }}
          disabled={disabled}
          onPress={() => setOpen((o) => !o)}
          style={styles.iconBtn}
          aria-haspopup="dialog"
          aria-controls={popoverId}
        >
          <Icon name="calendar" size={22} color={theme.link} />
        </Pressable>
      </View>
      <FieldMessage error={shownError} helper={helper} />
      <Popover visible={open} onClose={() => setOpen(false)} anchorRef={anchor} title={label} nativeID={popoverId} minWidth={320} maxHeight={480}>
        <View style={styles.panel}>
          {isIsoDate(typed) ? <Text style={[styles.selected, { color: theme.textSoft }]}>{longDate(typed, i18n.language)}</Text> : null}
          <Calendar
            // a fresh calendar each time it opens, on the typed month
            key={open ? `open-${typed}` : 'closed'}
            value={isIsoDate(typed) ? typed : ''}
            onSelect={pick}
            today={today}
            min={min}
            max={max}
            weekStart={weekStartIndex(calendar.week_start)}
          />
          <View style={styles.footer}>
            <NeuButton
              title={t('ui.today')}
              variant="ghost"
              size="sm"
              disabled={isDateDisabled(today, limits)}
              onPress={() => pick(today)}
            />
            {clearable && value !== '' ? <NeuButton title={t('ui.clear')} variant="ghost" size="sm" onPress={() => pick('')} /> : null}
          </View>
        </View>
      </Popover>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 16 },
  row: { flexDirection: 'row', alignItems: 'center', paddingRight: 2 },
  input: { flex: 1, minHeight: 46, fontSize: FontSize.base, fontFamily: Fonts.body },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  panel: { padding: 12 },
  selected: { fontSize: FontSize.xs, fontFamily: Fonts.body, textAlign: 'center', marginBottom: 4 },
  footer: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 4 },
});
