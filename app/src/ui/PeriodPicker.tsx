import { useMemo, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { todayIn } from '../lib/calendar';
import { useConfig } from '../lib/ConfigProvider';
import {
  PERIOD_KINDS, fiscalYearOf, periodContaining, periodLabel, periodOptions, yearChoices,
  type PeriodKind, type PeriodOption,
} from '../lib/period-options';
import { NeuButton } from './NeuButton';
import { NeuSelect } from './NeuSelect';
import { SegmentedControl } from './SegmentedControl';

type Props = {
  label: string;
  value: PeriodOption | null;
  onChange: (option: PeriodOption) => void;
  /** Which kinds the user may choose; with one kind the kind switch is hidden. Default: all five. */
  kinds?: readonly PeriodKind[];
  /** Years offered before and after the current fiscal year. */
  yearsBack?: number;
  disabled?: boolean;
  error?: string;
};

/**
 * Period picker (L30): month, quarter, half, year or Sabbath week. Fiscal year and week start come
 * from the conference calendar settings, and "today" from the conference time zone. Each option
 * carries its first and last date, so it can be matched to the API's period records.
 */
export function PeriodPicker({ label, value, onChange, kinds = PERIOD_KINDS, yearsBack = 5, disabled, error }: Props) {
  const { t, i18n } = useTranslation();
  const { calendar } = useConfig();
  const setting = useMemo(() => ({ fiscalYearStartMonth: calendar.fiscal_year_start_month }), [calendar.fiscal_year_start_month]);
  const today = todayIn(calendar.timezone);
  const currentYear = fiscalYearOf(today, setting);
  const [kind, setKind] = useState<PeriodKind>(value?.kind ?? kinds[0] ?? 'month');
  const [year, setYear] = useState<number>(value?.year ?? currentYear);

  // A value that arrives later (a loaded draft) moves the kind and year to match (render-phase adjustment).
  const [seenId, setSeenId] = useState<string | null>(value?.id ?? null);
  if ((value?.id ?? null) !== seenId) {
    setSeenId(value?.id ?? null);
    if (value) {
      setKind(value.kind);
      setYear(value.year);
    }
  }

  const translate = (key: string, vars: Record<string, string | number> = {}) => t(key, vars) as string;
  const options = useMemo(
    () => (kind === 'year'
      ? yearChoices(currentYear, yearsBack, 1).flatMap((y) => periodOptions('year', y, setting))
      : periodOptions(kind, year, setting)),
    [kind, year, setting, currentYear, yearsBack],
  );
  const optionChoices = useMemo(
    () => options.map((o) => ({ value: o.id, label: periodLabel(o, i18n.language, translate, setting) })),
    // translate is rebuilt each render but only reads `t`, which changes with the language
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [options, i18n.language, setting],
  );
  const fy = (y: number) => (setting.fiscalYearStartMonth === 1 ? String(y) : t('ui.fiscal_year', { year: y }));

  return (
    <View style={styles.wrap} accessibilityLabel={label}>
      {kinds.length > 1 ? (
        <View style={styles.kinds}>
          <SegmentedControl
            accessibilityLabel={label}
            options={kinds.map((k) => ({ value: k, label: t(`ui.period_kind.${k}`) }))}
            value={kind}
            disabled={disabled}
            onChange={(k) => setKind(k as PeriodKind)}
          />
        </View>
      ) : null}
      <View style={styles.row}>
        {kind !== 'year' ? (
          <NeuSelect
            label={t('ui.fiscal_year_label')}
            value={String(year)}
            disabled={disabled}
            style={styles.cell}
            options={yearChoices(currentYear, yearsBack, 1).map((y) => ({ value: String(y), label: fy(y) }))}
            onChange={(v) => setYear(Number(v))}
          />
        ) : null}
        <NeuSelect
          label={label}
          value={value && value.kind === kind && options.some((o) => o.id === value.id) ? value.id : null}
          disabled={disabled}
          error={error}
          style={styles.cell}
          placeholder={t('ui.choose')}
          options={optionChoices}
          onChange={(id) => {
            const picked = options.find((o) => o.id === id);
            if (picked) onChange(picked);
          }}
        />
      </View>
      <View style={styles.thisPeriod}>
      <NeuButton
        title={t('ui.this_period')}
        variant="ghost"
        size="sm"
        disabled={disabled}
        onPress={() => {
          const now = periodContaining(kind, today, setting);
          if (now) {
            setYear(now.year);
            onChange(now);
          }
        }}
      />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 8 },
  kinds: { marginBottom: 12 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  thisPeriod: { alignSelf: 'flex-start' },
  cell: { flexGrow: 1, flexBasis: 180 },
});
