import { useState, type ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, OnBrand, Radius, elevation, kpiTone, type KpiTone, type StatusKey } from '../../constants/theme';
import { useMotion } from '../../hooks/use-motion';
import { useTerms } from '../../i18n/useTerms';
import { useConfig } from '../../lib/ConfigProvider';
import { glassColors } from '../../ui/glass-style';
import type { PeriodOption } from '../../lib/period-options';
import type { ThemeMode } from '../../lib/preferences';
import { useTheme } from '../../lib/theme';
import { Avatar } from '../../ui/Avatar';
import { ChartCard } from '../../ui/ChartCard';
import { Chip } from '../../ui/Chip';
import { Combobox } from '../../ui/Combobox';
import { DataTable, type DataColumn } from '../../ui/DataTable';
import { DatePicker } from '../../ui/DatePicker';
import { FilterChip } from '../../ui/FilterChip';
import { FormSection } from '../../ui/FormSection';
import { GlassCard } from '../../ui/GlassCard';
import { GlassSurface, useGlassMode } from '../../ui/GlassSurface';
import { InlineMessage } from '../../ui/InlineMessage';
import { KpiCard } from '../../ui/KpiCard';
import { MiniRing } from '../../ui/MiniRing';
import { NeuButton } from '../../ui/NeuButton';
import { NeuCheckbox } from '../../ui/NeuCheckbox';
import { NeuInput } from '../../ui/NeuInput';
import { NeuRadioChips } from '../../ui/NeuRadioChips';
import { NeuSelect } from '../../ui/NeuSelect';
import { NeuStepper } from '../../ui/NeuStepper';
import { NeuToggle } from '../../ui/NeuToggle';
import { Overlay } from '../../ui/Overlay';
import { PeriodPicker } from '../../ui/PeriodPicker';
import { ProgressBar } from '../../ui/ProgressBar';
import { RotateHint } from '../../ui/RotateHint';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { SelectPane } from '../../ui/SelectPane';
import { Skeleton, EmptyState, ErrorState, OfflineBanner, SkeletonBlock, SkeletonList, SkeletonTable } from '../../ui/states';
import { StatusPill } from '../../ui/StatusBadge';
import { ThemeToggle } from '../../ui/ThemeToggle';
import { TileCard } from '../../ui/TileCard';
import { Toast } from '../../ui/Toast';
import { useToast } from '../../ui/ToastProvider';

export const SECTION_KEYS = [
  'theme', 'glass', 'buttons', 'inputs', 'pickers', 'choosers', 'controls', 'feedback', 'tables', 'cards', 'dialogs', 'states', 'shell',
] as const;
export type SectionKey = (typeof SECTION_KEYS)[number];

/** A labelled example inside a section, so every state has a visible name (and a testID the screenshot script can target). */
function Example({ label, children, wide }: { label: string; children: ReactNode; wide?: boolean }) {
  const { theme } = useTheme();
  return (
    <View style={[styles.example, wide && styles.exampleWide]}>
      <Text style={[styles.exampleLabel, { color: theme.textSoft }]}>{label}</Text>
      {children}
    </View>
  );
}

function Row({ children }: { children: ReactNode }) {
  return <View style={styles.row}>{children}</View>;
}

// ------------------------------------------------------------------ theme and surfaces

const MODES: ThemeMode[] = ['light', 'dark', 'system'];
const STATUSES: StatusKey[] = ['submitted', 'on_time', 'late', 'returned', 'received', 'not_submitted', 'edited', 'draft', 'due_soon', 'overdue', 'not_started'];
const KPI_TONES: KpiTone[] = ['blue', 'green', 'amber', 'red', 'violet', 'neutral'];

export function ThemeSection() {
  const { t } = useTranslation();
  const { theme, mode, setMode, liteLook, setLiteLook } = useTheme();
  const surfaces = [theme.surface0, theme.surface1, theme.surface2, theme.surface3];
  return (
    <View style={styles.stack}>
      <Row>
        <Example label={t('gallery.theme')}>
          <SegmentedControl
            accessibilityLabel={t('gallery.theme')}
            value={mode}
            onChange={(v) => setMode(v as ThemeMode)}
            options={MODES.map((m) => ({ value: m, label: t(`profile.theme_${m}`) }))}
          />
        </Example>
        <Example label={t('profile.theme')}><ThemeToggle /></Example>
        <Example label={t('gallery.toggle_glass')}>
          <NeuToggle label={t('profile.lite_look')} value={liteLook} onChange={setLiteLook} />
        </Example>
      </Row>
      <Row>
        {surfaces.map((bg, i) => (
          <View key={i} style={[styles.swatch, { backgroundColor: bg, borderColor: theme.border }]}>
            <Text style={[styles.swatchText, { color: theme.text }]}>{t('gallery.surface', { n: i })}</Text>
            <Text style={[styles.swatchText, { color: theme.textSoft }]}>{bg}</Text>
          </View>
        ))}
      </Row>
      <View style={[styles.swatchWide, { backgroundColor: theme.surface1, borderColor: theme.border }]}>
        <Text style={[styles.ink, { color: theme.text }]}>{t('gallery.ink_text')}</Text>
        <Text style={[styles.ink, { color: theme.textSoft }]}>{t('gallery.ink_soft')}</Text>
        <Text style={[styles.ink, { color: theme.link }]}>{t('gallery.ink_link')}</Text>
        <Text style={[styles.ink, { color: theme.accent }]}>{t('gallery.ink_accent')}</Text>
        <View style={[styles.brand, { backgroundColor: Colors.navy }]}><Text style={[styles.ink, { color: OnBrand.text }]}>Navy</Text></View>
        <View style={[styles.brand, { backgroundColor: Colors.teal }]}><Text style={[styles.ink, { color: OnBrand.text }]}>Teal</Text></View>
      </View>
      <Row>{STATUSES.map((s) => <StatusPill key={s} tone={s} label={s.replace(/_/g, ' ')} />)}</Row>
      <Row>
        {KPI_TONES.map((k) => (
          <View key={k} style={[styles.tone, { backgroundColor: kpiTone(k, theme).bg, borderColor: kpiTone(k, theme).border }]}>
            <Text style={[styles.ink, { color: kpiTone(k, theme).fg }]}>{k}</Text>
          </View>
        ))}
      </Row>
    </View>
  );
}

// ------------------------------------------------------------------ glass

export function GlassSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const mode = useGlassMode();
  const backdrop = [theme.chart[0], theme.chart[1], theme.chart[2], theme.chart[3]];
  const solid = (level: 'bar' | 'card' | 'raised') => glassColors(theme, level, 'surface', 'solid');
  const sample = (text: string) => <Text style={[styles.ink, { color: theme.text }]}>{text}</Text>;
  return (
    <View style={styles.stack}>
      <Text style={[styles.note, { color: theme.textSoft }]}>{t('gallery.glass_mode', { mode })}</Text>
      {mode === 'solid' ? <InlineMessage kind="ok">{t('gallery.glass_forced_solid')}</InlineMessage> : null}
      <Row>
        <Example label={t('gallery.glass_on')} wide>
          <View style={styles.backdrop}>
            {backdrop.map((c, i) => <View key={i} style={[styles.stripe, { backgroundColor: c, left: `${i * 25}%` }]} />)}
            <View style={styles.overlayCards}>
              <GlassSurface level="bar" style={styles.glassBox}>{sample(t('gallery.glass_text'))}</GlassSurface>
              <GlassSurface level="card" style={styles.glassBox}>{sample(t('gallery.glass_text'))}</GlassSurface>
              <GlassSurface level="raised" style={styles.glassBox}>{sample(t('gallery.glass_text'))}</GlassSurface>
              <GlassSurface tone="rail" style={styles.glassBox}><Text style={[styles.ink, { color: theme.rail.fgActive }]}>{t('gallery.glass_text')}</Text></GlassSurface>
            </View>
          </View>
        </Example>
        <Example label={t('gallery.glass_off')} wide>
          <View style={styles.backdrop}>
            {backdrop.map((c, i) => <View key={i} style={[styles.stripe, { backgroundColor: c, left: `${i * 25}%` }]} />)}
            <View style={styles.overlayCards}>
              {(['bar', 'card', 'raised'] as const).map((l) => (
                <View key={l} style={[styles.glassBox, { backgroundColor: solid(l).backgroundColor, borderColor: solid(l).borderColor, borderWidth: 1 }]}>
                  {sample(t('gallery.glass_text'))}
                </View>
              ))}
              <View style={[styles.glassBox, { backgroundColor: theme.rail.solid, borderColor: theme.rail.border, borderWidth: 1 }]}>
                <Text style={[styles.ink, { color: theme.rail.fgActive }]}>{t('gallery.glass_text')}</Text>
              </View>
            </View>
          </View>
        </Example>
      </Row>
    </View>
  );
}

// ------------------------------------------------------------------ buttons

export function ButtonsSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const noop = () => undefined;
  const variants = ['primary', 'secondary', 'danger', 'ghost'] as const;
  return (
    <View style={styles.stack}>
      {variants.map((v) => (
        <Row key={v}>
          <Example label={`${v} · ${t('gallery.state.default')}`}><NeuButton title={v} variant={v} onPress={noop} /></Example>
          <Example label={`${v} · ${t('gallery.state.focus')}`}>
            <View style={[styles.focusRing, { borderColor: theme.focus }]}><NeuButton title={v} variant={v} onPress={noop} /></View>
          </Example>
          <Example label={`${v} · ${t('gallery.state.disabled')}`}><NeuButton title={v} variant={v} disabled onPress={noop} /></Example>
          <Example label={`${v} · ${t('gallery.state.loading')}`}><NeuButton title={v} variant={v} loading onPress={noop} /></Example>
        </Row>
      ))}
      <Row>
        <Example label="sm"><NeuButton title="Small" size="sm" onPress={noop} /></Example>
        <Example label="md"><NeuButton title="Medium" size="md" onPress={noop} /></Example>
        <Example label="lg"><NeuButton title="Large" size="lg" onPress={noop} /></Example>
      </Row>
      <NeuButton title="Full width" fullWidth variant="secondary" onPress={noop} />
    </View>
  );
}

// ------------------------------------------------------------------ inputs

const CHOICES = (t: (k: string) => string) => [
  { value: 'a', label: t('gallery.sample_choice_a') },
  { value: 'b', label: t('gallery.sample_choice_b') },
  { value: 'c', label: t('gallery.sample_choice_c') },
];

export function InputsSection() {
  const { currency } = useConfig();
  const { t } = useTranslation();
  const [text, setText] = useState('');
  const [money, setMoney] = useState('125000');
  const [select, setSelect] = useState<string | null>('a');
  const [check, setCheck] = useState(true);
  const [on, setOn] = useState(true);
  const [radio, setRadio] = useState<string | null>('b');
  const [seg, setSeg] = useState<string | null>('a');
  const [segJoined, setSegJoined] = useState<string | null>('b');
  const [step, setStep] = useState(3);
  const choices = CHOICES(t);
  return (
    <View style={styles.stack}>
      <Row>
        <Example label={t('gallery.state.default')}><NeuInput label={t('gallery.sample_name')} value={text} onChangeText={setText} helper={t('gallery.sample_helper')} /></Example>
        <Example label={t('gallery.state.filled')}><NeuInput label={t('gallery.sample_name')} value="Sample" onChangeText={() => undefined} /></Example>
        <Example label={t('gallery.state.error')}><NeuInput label={t('gallery.sample_name')} value="" onChangeText={() => undefined} error={t('gallery.sample_error')} /></Example>
        <Example label={t('gallery.state.disabled')}><NeuInput label={t('gallery.sample_name')} value="Sample" editable={false} onChangeText={() => undefined} /></Example>
      </Row>
      <Row>
        <Example label="money"><NeuInput label={t('gallery.sample_money')} variant="money" currency={currency.symbol || currency.code} value={money} onChangeText={setMoney} /></Example>
        <Example label="number"><NeuInput label={t('gallery.sample_money')} variant="number" value="12" onChangeText={() => undefined} /></Example>
        <Example label="multiline" wide><NeuInput label={t('gallery.sample_name')} variant="multiline" value="" onChangeText={() => undefined} /></Example>
      </Row>
      <Row>
        <Example label={`select · ${t('gallery.state.default')}`}><NeuSelect label={t('gallery.sample_name')} value={select} options={choices} onChange={setSelect} /></Example>
        <Example label={`select · ${t('gallery.state.error')}`}><NeuSelect label={t('gallery.sample_name')} value={null} options={choices} onChange={setSelect} error={t('gallery.sample_error')} /></Example>
        <Example label={`select · ${t('gallery.state.disabled')}`}><NeuSelect label={t('gallery.sample_name')} value="a" options={choices} onChange={setSelect} disabled /></Example>
      </Row>
      <Row>
        <Example label="checkbox"><NeuCheckbox label={t('gallery.sample_choice_a')} value={check} onChange={setCheck} /></Example>
        <Example label={`checkbox · ${t('gallery.state.disabled')}`}><NeuCheckbox label={t('gallery.sample_choice_b')} value={false} onChange={setCheck} disabled /></Example>
        <Example label={`checkbox · ${t('gallery.state.error')}`}><NeuCheckbox label={t('gallery.sample_choice_c')} value={false} onChange={setCheck} error={t('gallery.sample_error')} /></Example>
        <Example label="toggle"><NeuToggle label={t('gallery.sample_choice_a')} value={on} onChange={setOn} /></Example>
        <Example label={`toggle · ${t('gallery.state.disabled')}`}><NeuToggle label={t('gallery.sample_choice_b')} value={false} onChange={setOn} disabled /></Example>
      </Row>
      <Row>
        <Example label="radio chips"><NeuRadioChips label={t('gallery.sample_name')} options={choices} value={radio} onChange={setRadio} /></Example>
        <Example label="segmented · pills"><SegmentedControl options={choices} value={seg} onChange={setSeg} accessibilityLabel={t('gallery.sample_name')} /></Example>
        <Example label="segmented · joined"><SegmentedControl appearance="joined" options={choices} value={segJoined} onChange={setSegJoined} accessibilityLabel={t('gallery.sample_name')} /></Example>
        <Example label="stepper"><NeuStepper label={t('gallery.sample_name')} value={step} onChange={setStep} /></Example>
      </Row>
    </View>
  );
}

// ------------------------------------------------------------------ pickers

export function PickersSection() {
  const { t } = useTranslation();
  const [date, setDate] = useState('2026-12-19');
  const [limited, setLimited] = useState('');
  const [period, setPeriod] = useState<PeriodOption | null>(null);
  return (
    <View style={styles.stack}>
      <Row>
        <Example label={t('gallery.state.default')}><DatePicker label={t('gallery.sample_name')} value={date} onChange={setDate} clearable /></Example>
        <Example label="min and max"><DatePicker label={t('gallery.sample_name')} value={limited} onChange={setLimited} min="2026-12-01" max="2026-12-31" helper={t('gallery.sample_helper')} /></Example>
        <Example label={t('gallery.state.error')}><DatePicker label={t('gallery.sample_name')} value="2026-13-45" onChange={() => undefined} error={t('gallery.sample_error')} /></Example>
        <Example label={t('gallery.state.disabled')}><DatePicker label={t('gallery.sample_name')} value="2026-12-19" onChange={() => undefined} disabled /></Example>
      </Row>
      <PeriodPicker label={t('gallery.sample_name')} value={period} onChange={setPeriod} />
    </View>
  );
}

// ------------------------------------------------------------------ combobox and select pane

export function ChoosersSection() {
  const { t } = useTranslation();
  const options = [
    { value: 'a', label: 'Alpha Sample', hint: 'sample' },
    { value: 'b', label: 'Beta Sample' },
    { value: 'c', label: 'Gamma Sample' },
    { value: 'd', label: 'Delta Sample', disabled: true },
    { value: 'e', label: 'Epsilon Sample' },
  ];
  const [one, setOne] = useState<string | null>('b');
  const [many, setMany] = useState<string[]>(['a', 'c']);
  const [pane, setPane] = useState<string[]>(['e']);
  return (
    <View style={styles.stack}>
      <Row>
        <Example label="single"><Combobox label={t('gallery.sample_name')} options={options} value={one} onChange={setOne} clearable /></Example>
        <Example label="multiple"><Combobox multiple label={t('gallery.sample_name')} options={options} value={many} onChange={setMany} /></Example>
        <Example label={t('gallery.state.error')}><Combobox label={t('gallery.sample_name')} options={options} value={null} onChange={() => undefined} error={t('gallery.sample_error')} /></Example>
        <Example label={t('gallery.state.disabled')}><Combobox label={t('gallery.sample_name')} options={options} value="a" onChange={() => undefined} disabled /></Example>
      </Row>
      <Example label="select pane" wide>
        <GlassCard style={{ padding: 8 }}>
          <SelectPane label={t('gallery.sample_name')} options={options} selected={pane} onChange={setPane} multiple searchable maxHeight={260} />
        </GlassCard>
      </Example>
    </View>
  );
}

// ------------------------------------------------------------------ controls (chips, progress, avatar)

export function ControlsSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [chip, setChip] = useState(true);
  return (
    <View style={styles.stack}>
      <Row>
        <Example label="chip"><Chip label={t('gallery.sample_choice_a')} selected={chip} onPress={() => setChip((v) => !v)} /></Example>
        <Example label="chip · off"><Chip label={t('gallery.sample_choice_b')} onPress={() => undefined} /></Example>
        <Example label="filter chip"><FilterChip label={t('gallery.sample_choice_c')} onPress={() => undefined} /></Example>
        <Example label="avatar"><Avatar name="Sample Person" /></Example>
        <Example label="ring"><MiniRing pct={72} center="72%" color={theme.link} track={theme.skeleton} /></Example>
      </Row>
      <Row>
        <Example label="progress 35%" wide><ProgressBar pct={35} /></Example>
        <Example label="progress 100%" wide><ProgressBar pct={100} /></Example>
      </Row>
    </View>
  );
}

// ------------------------------------------------------------------ feedback

export function FeedbackSection() {
  const { t } = useTranslation();
  const toast = useToast();
  const motion = useMotion();
  const { theme } = useTheme();
  return (
    <View style={styles.stack}>
      <Row>
        <NeuButton title={t('gallery.show_toast_ok')} variant="secondary" onPress={() => toast.success(t('gallery.toast_ok'))} testID="gallery-toast-ok" />
        <NeuButton title={t('gallery.show_toast_error')} variant="secondary" onPress={() => toast.error(t('gallery.toast_error'))} />
        <NeuButton title={t('gallery.show_toast_info')} variant="secondary" onPress={() => toast.info(t('gallery.toast_info'), { actionLabel: t('common.open'), onAction: () => undefined })} />
      </Row>
      <Row>
        <Toast kind="success" message={t('gallery.toast_ok')} onDismiss={() => undefined} />
        <Toast kind="error" message={t('gallery.toast_error')} onDismiss={() => undefined} />
        <Toast kind="info" message={t('gallery.toast_info')} actionLabel={t('common.open')} onAction={() => undefined} onDismiss={() => undefined} />
      </Row>
      <InlineMessage kind="ok">{t('gallery.toast_ok')}</InlineMessage>
      <InlineMessage kind="error">{t('gallery.toast_error')}</InlineMessage>
      <OfflineBanner />
      <Text style={[styles.note, { color: theme.textSoft }]}>
        {`${t('gallery.reduce_motion_note')} (${motion.reduced ? t('common.on') : t('common.off')})`}
      </Text>
    </View>
  );
}

// ------------------------------------------------------------------ tables

type SampleRow = { id: number; church: string; amount: number; status: string };
const TABLE_ROWS: SampleRow[] = [
  { id: 1, church: 'Sample Church One', amount: 610000, status: 'submitted' },
  { id: 2, church: 'Sample Church Two', amount: 392000, status: 'draft' },
  { id: 3, church: 'Sample Church Three', amount: 448000, status: 'overdue' },
  { id: 4, church: 'Sample Church Four', amount: 174000, status: 'not_started' },
];

export function TablesSection() {
  const { t } = useTranslation();
  const columns: DataColumn<SampleRow>[] = [
    { key: 'church', label: t('gallery.col_church'), value: (r) => r.church, flex: 1.4 },
    { key: 'amount', label: t('gallery.col_amount'), value: (r) => r.amount.toLocaleString('en-US'), sortValue: (r) => r.amount, numeric: true },
    { key: 'status', label: t('gallery.col_status'), value: (r) => r.status.replace(/_/g, ' '), render: (r) => <StatusPill tone={r.status as StatusKey} label={r.status.replace(/_/g, ' ')} /> },
    { key: 'note', label: t('gallery.col_note'), value: () => t('gallery.sample_helper') },
  ];
  return (
    <View style={styles.stack}>
      <Example label={t('gallery.state.filled')} wide><DataTable columns={columns} rows={TABLE_ROWS} rowKey={(r) => r.id} defaultSortKey="church" /></Example>
      <Example label={t('gallery.state.loading')} wide><DataTable columns={columns} rows={[]} rowKey={(r) => r.id} loading /></Example>
      <Example label={t('gallery.state.empty')} wide><DataTable columns={columns} rows={[]} rowKey={(r) => r.id} emptyTitle={t('gallery.empty_title')} emptyHint={t('gallery.empty_hint')} /></Example>
    </View>
  );
}

// ------------------------------------------------------------------ cards and tiles

export function CardsSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [selected, setSelected] = useState(false);
  return (
    <View style={styles.stack}>
      <Row>
        <Example label="card · solid" wide><GlassCard style={styles.pad}><Text style={[styles.ink, { color: theme.text }]}>{t('gallery.glass_text')}</Text></GlassCard></Example>
        <Example label="card · glass" wide><GlassCard glass style={styles.pad}><Text style={[styles.ink, { color: theme.text }]}>{t('gallery.glass_text')}</Text></GlassCard></Example>
      </Row>
      <Row>
        <Example label={`tile · ${t('gallery.state.default')}`} wide><TileCard title={t('gallery.tile_title')} subtitle={t('gallery.tile_subtitle')} icon="reports" onPress={() => setSelected((v) => !v)} selected={selected} /></Example>
        <Example label={`tile · ${t('gallery.state.disabled')}`} wide><TileCard title={t('gallery.tile_title')} subtitle={t('gallery.tile_subtitle')} icon="forms" disabled onPress={() => undefined} /></Example>
        <Example label="tile · static" wide><TileCard title={t('gallery.tile_title')} subtitle={t('gallery.tile_subtitle')} icon="churches" /></Example>
      </Row>
      <Row>
        {KPI_TONES.slice(0, 4).map((k) => (
          <View key={k} style={styles.kpi}>
            <KpiCard label={t('gallery.kpi_label')} value={k === 'red' ? 12 : 128} tone={k} previous={110} spark={[3, 5, 4, 7, 6, 9]} delta="+4%" />
          </View>
        ))}
      </Row>
      <Row>
        <Example label="chart · bar" wide>
          <ChartCard title={t('gallery.col_amount')} kind="bar" data={[{ label: 'A', value: 4 }, { label: 'B', value: 7 }, { label: 'C', value: 3 }, { label: 'D', value: 9 }]} />
        </Example>
        <Example label="chart · donut" wide>
          <ChartCard title={t('gallery.col_amount')} kind="donut" data={[{ label: 'A', value: 40 }, { label: 'B', value: 25 }, { label: 'C', value: 15 }]} centerLabel="80" centerSub="total" />
        </Example>
      </Row>
      <FormSection title={t('gallery.section.cards')} done={2} total={5}>
        <Text style={[styles.ink, { color: theme.text }]}>{t('gallery.glass_text')}</Text>
      </FormSection>
    </View>
  );
}

// ------------------------------------------------------------------ dialogs and sheets

export function DialogsSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [dialog, setDialog] = useState(false);
  const [sheet, setSheet] = useState(false);
  return (
    <View style={styles.stack}>
      <Row>
        <NeuButton title={t('gallery.open_dialog')} variant="secondary" onPress={() => setDialog(true)} testID="gallery-open-dialog" />
        <NeuButton title={t('gallery.open_sheet')} variant="secondary" onPress={() => setSheet(true)} testID="gallery-open-sheet" />
      </Row>
      <Overlay visible={dialog} onClose={() => setDialog(false)} variant="dialog" title={t('gallery.dialog_title')}>
        <Text style={[styles.ink, { color: theme.text }]}>{t('gallery.dialog_text')}</Text>
        <View style={{ height: 12 }} />
        <NeuButton title={t('common.close')} onPress={() => setDialog(false)} />
      </Overlay>
      <Overlay visible={sheet} onClose={() => setSheet(false)} variant="sheet" title={t('gallery.dialog_title')}>
        <Text style={[styles.ink, { color: theme.text }]}>{t('gallery.dialog_text')}</Text>
        <View style={{ height: 12 }} />
        <NeuButton title={t('common.close')} onPress={() => setSheet(false)} />
      </Overlay>
    </View>
  );
}

// ------------------------------------------------------------------ loading and empty states

export function StatesSection() {
  const { t } = useTranslation();
  return (
    <View style={styles.stack}>
      <Row>
        <Example label="skeleton"><Skeleton width={160} height={14} /></Example>
        <Example label="skeleton block" wide><SkeletonBlock height={90} /></Example>
      </Row>
      <Example label="skeleton list" wide><SkeletonList rows={3} /></Example>
      <Example label="skeleton table" wide><SkeletonTable rows={3} columns={4} /></Example>
      <Row>
        <Example label={t('gallery.state.empty')} wide><EmptyState icon="forms" title={t('gallery.empty_title')} hint={t('gallery.empty_hint')} action={{ label: t('common.retry'), onPress: () => undefined }} /></Example>
        <Example label={t('gallery.state.error')} wide><ErrorState message={t('gallery.sample_error')} onRetry={() => undefined} /></Example>
      </Row>
    </View>
  );
}

// ------------------------------------------------------------------ shell helpers

export function ShellSection() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  return (
    <View style={styles.stack}>
      <RotateHint formOrientation="landscape" />
      <Row>
        <Example label="terms"><Text style={[styles.ink, { color: theme.text }]}>{[terms.role('district_pastor'), terms.role('church_treasurer')].join(' · ')}</Text></Example>
        <Example label="elevation"><View style={[styles.swatch, elevation(theme, 3), { backgroundColor: theme.surface3, borderColor: theme.border }]}><Text style={[styles.swatchText, { color: theme.text }]}>3</Text></View></Example>
      </Row>
      <Text style={[styles.note, { color: theme.textSoft }]}>{t('gallery.reduce_motion_note')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 16 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, alignItems: 'flex-start' },
  example: { gap: 6, minWidth: 160, flexShrink: 1 },
  exampleWide: { flexGrow: 1, flexBasis: 280 },
  exampleLabel: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs },
  note: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  swatch: { width: 140, minHeight: 72, borderWidth: 1, borderRadius: Radius.control, padding: 10, justifyContent: 'center' },
  swatchText: { fontFamily: Fonts.body, fontSize: FontSize.xs },
  swatchWide: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, borderWidth: 1, borderRadius: Radius.control, padding: 12, alignItems: 'center' },
  ink: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  brand: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: Radius.control },
  tone: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: Radius.control, borderWidth: 1 },
  focusRing: { borderWidth: 2, borderRadius: Radius.control + 2, padding: 2, alignSelf: 'flex-start' },
  backdrop: { borderRadius: Radius.card, overflow: 'hidden', minHeight: 220, justifyContent: 'center' },
  stripe: { position: 'absolute', top: 0, bottom: 0, width: '25%' },
  overlayCards: { padding: 12, gap: 8 },
  glassBox: { padding: 12, borderRadius: Radius.control, minHeight: 44, justifyContent: 'center' },
  pad: { padding: 16 },
  kpi: { flexGrow: 1, flexBasis: 220 },
});
