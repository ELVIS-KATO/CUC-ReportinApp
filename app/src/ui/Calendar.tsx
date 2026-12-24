import { useEffect, useMemo, useRef, useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, View, type HostInstance } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../constants/theme';
import {
  addMonths, isDateDisabled, longDate, monthGrid, monthTitle, moveFocusDate, openingMonth, parseIso, weekdayLabels,
  type DateLimits, type WeekDay,
} from '../lib/calendar';
import { useTheme } from '../lib/theme';
import { Icon } from './Icon';

type Props = DateLimits & {
  /** Selected `YYYY-MM-DD`, or '' for none. */
  value: string;
  onSelect: (iso: string) => void;
  /** Today in the conference time zone (from settings). */
  today: string;
  weekStart?: WeekDay;
};

/**
 * Month grid: previous and next month buttons, weekday header, 44 px day cells. Days outside min
 * and max are dimmed and cannot be pressed. Web keyboard: arrows move by day and week, Home and End
 * go to the week's ends, PageUp and PageDown change month, Enter or Space picks (roving tabindex).
 */
export function Calendar({ value, onSelect, today, min, max, weekStart = 0 }: Props) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const limits = useMemo<DateLimits>(() => ({ min, max }), [min, max]);
  const [view, setView] = useState(() => openingMonth(value, today, limits));
  const [focusIso, setFocusIso] = useState(() => (value && !isDateDisabled(value, limits) ? value : today));
  const cells = useRef(new Map<string, HostInstance | null>());
  const wantFocus = useRef(false);

  const grid = useMemo(() => monthGrid(view.year, view.month, weekStart), [view, weekStart]);
  const names = useMemo(() => weekdayLabels(weekStart, i18n.language), [weekStart, i18n.language]);
  const prevMonth = addMonths(view.year, view.month, -1);
  const nextMonth = addMonths(view.year, view.month, 1);
  // a month button is off when the whole neighbouring month lies outside the limits
  const prevOff = !!min && `${String(prevMonth.year).padStart(4, '0')}-${String(prevMonth.month).padStart(2, '0')}-31` < min;
  const nextOff = !!max && `${String(nextMonth.year).padStart(4, '0')}-${String(nextMonth.month).padStart(2, '0')}-01` > max;

  useEffect(() => {
    if (!wantFocus.current) return;
    wantFocus.current = false;
    cells.current.get(focusIso)?.focus?.();
  }, [focusIso, view]);

  const onKey = (key: string): boolean => {
    const next = moveFocusDate(focusIso, key, limits, weekStart);
    if (!next) return false;
    const p = parseIso(next);
    if (p && (p.year !== view.year || p.month !== view.month)) setView({ year: p.year, month: p.month });
    wantFocus.current = true;
    setFocusIso(next);
    return true;
  };

  const roving = grid.flat().some((c) => c.iso === focusIso && c.inMonth) ? focusIso : (grid.flat().find((c) => c.inMonth && !isDateDisabled(c.iso, limits))?.iso ?? focusIso);

  return (
    <View accessibilityLabel={monthTitle(view.year, view.month, i18n.language)} style={styles.wrap}>
      <View style={styles.header}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('ui.prev_month')}
          disabled={prevOff}
          onPress={() => setView(prevMonth)}
          style={[styles.nav, prevOff && styles.off]}
        >
          <Icon name="chevron-left" size={20} color={theme.text} />
        </Pressable>
        <Text accessibilityRole="header" accessibilityLiveRegion="polite" style={[styles.title, { color: theme.text }]}>
          {monthTitle(view.year, view.month, i18n.language)}
        </Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('ui.next_month')}
          disabled={nextOff}
          onPress={() => setView(nextMonth)}
          style={[styles.nav, nextOff && styles.off]}
        >
          <Icon name="chevron-right" size={20} color={theme.text} />
        </Pressable>
      </View>
      <View style={styles.row} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
        {names.map((n, i) => (
          <Text key={i} style={[styles.weekday, { color: theme.textSoft }]}>{n}</Text>
        ))}
      </View>
      {grid.map((week) => (
        <View key={week[0]?.iso} style={styles.row}>
          {week.map((cell) => {
            const disabled = isDateDisabled(cell.iso, limits);
            const selected = cell.iso === value;
            const isToday = cell.iso === today;
            const web = Platform.OS === 'web';
            return (
              <Pressable
                key={cell.iso}
                ref={(node) => { cells.current.set(cell.iso, node); }}
                accessibilityRole="button"
                accessibilityLabel={longDate(cell.iso, i18n.language)}
                accessibilityState={{ selected, disabled }}
                disabled={disabled}
                focusable={!disabled && (!web || cell.iso === roving)}
                onPress={() => onSelect(cell.iso)}
                onFocus={() => setFocusIso(cell.iso)}
                {...(web ? { dataSet: cell.iso === roving ? { popoverFocus: '1' } : undefined, onKeyDown: (e: unknown) => { const k = e as { key: string; preventDefault: () => void }; if (onKey(k.key)) k.preventDefault(); } } : null)}
                style={[
                  styles.day,
                  isToday && !selected && { borderColor: theme.accent, borderWidth: 2 },
                  selected && { backgroundColor: theme.accent },
                ]}
              >
                <Text
                  style={[
                    styles.dayText,
                    { color: selected ? theme.onAccent : cell.inMonth ? theme.text : theme.textSoft },
                    disabled && styles.off,
                    !cell.inMonth && !selected && styles.outside,
                  ]}
                >
                  {cell.day}
                </Text>
              </Pressable>
            );
          })}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { alignSelf: 'stretch' },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4 },
  nav: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center', borderRadius: Radius.control },
  title: { fontSize: FontSize.base, fontFamily: Fonts.heading },
  row: { flexDirection: 'row' },
  weekday: { flex: 1, textAlign: 'center', fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, paddingVertical: 6 },
  day: { flex: 1, height: 44, minWidth: 40, alignItems: 'center', justifyContent: 'center', borderRadius: Radius.control },
  dayText: { fontSize: FontSize.sm, fontFamily: Fonts.bodyMedium },
  off: { opacity: 0.35 },
  outside: { opacity: 0.7 },
});
