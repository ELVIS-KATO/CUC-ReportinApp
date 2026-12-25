import { useMemo, useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { formOrientation } from '../../lib/responsive';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { Overlay } from '../../ui/Overlay';
import { ProgressBar } from '../../ui/ProgressBar';
import { RotateHint } from '../../ui/RotateHint';
import { Screen } from '../../ui/Screen';
import { bottomBarPadding, clampSection, overallPercent } from './fillLayout';
import { missingFields } from './missing';
import { sectionProgress } from './progress';
import { FormRenderer, type RendererProps } from './renderer/FormRenderer';
import { nextSectionLabel, sectionHeadingText, stepName, type StepName } from './sectionLabel';
import { type Answers, type FormDefinition, type SectionDef } from './types';
import { isVisible } from './visibility';

/** How the fill screen is laid out: one section at a time with fixed chrome (phone), one at a time with step circles (tablet), or the whole form (desktop). */
export type FillVariant = 'phone' | 'stepper' | 'wide';

export type FillStepperProps = {
  definition: FormDefinition;
  answers: Answers;
  variant: FillVariant;
  editable: boolean;
  /** The renderer's own props (change handlers, locks, na flags, auto values...). definition, answers, readOnly and onlySectionKey are set here. */
  renderer?: Omit<RendererProps, 'definition' | 'answers' | 'readOnly' | 'onlySectionKey'>;
  /** Days left until the due date, shown as a pill; null hides it. */
  daysLeft: number | null;
  /** Row above the title: the back link and the sync state. */
  topRow?: ReactNode;
  /** The report's title, and the badge beside it. */
  title: string;
  badge?: ReactNode;
  /** "District · due 31 Jan" line. */
  subline?: string;
  chips?: ReactNode;
  suggest?: ReactNode;
  banner?: ReactNode;
  /** What the last step's button does and says (default: preview and submit). */
  onFinish: () => void;
  finishLabel?: string;
  /** `screen` wraps the page in the app's Screen; `bare` draws only the content (a preview pane). */
  frame?: 'screen' | 'bare';
};

/**
 * The fill screen's section stepper (L115), shared by the real fill screen and the builder's phone preview
 * so the preview is the screen the filler sees. It owns the current step, the progress and the Back and
 * Next buttons; the report itself (answers, saving, sync) belongs to the caller.
 */
export function FillStepper(p: FillStepperProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const insets = useSafeAreaInsets();
  const [sectionIdx, setSectionIdx] = useState(0);
  const [jumpOpen, setJumpOpen] = useState(false);
  const wide = p.variant === 'wide';
  const phone = p.variant === 'phone';
  const { definition, answers, editable } = p;

  // A section hidden by visible_if drops out of the stepper and the progress (L107).
  const sections = useMemo(
    () => (definition.sections ?? []).filter((s) => !s.review_panel && isVisible(s.visible_if, undefined, answers)),
    [definition, answers],
  );
  const current = clampSection(sectionIdx, sections.length);
  const section = wide ? undefined : sections[current];
  const totalSections = sections.length;
  const overallPct = overallPercent(sections.map((s) => sectionProgress(s, answers[s.key], answers)));

  // The step's name: its letter, else its short title, else Sign-off / Preview on the last step, else its number.
  const stepText = (name: StepName): string =>
    name.kind === 'sign_off' ? t('fill.step_sign_off') : name.kind === 'preview' ? t('fill.step_preview') : name.kind === 'number' ? t('fill.section_n', { n: name.n }) : name.text;
  const stepLine = (name: StepName): string =>
    name.kind === 'letter' ? t('fill.section_of', { section: name.text, n: current + 1, total: totalSections })
      : name.kind === 'title' ? t('fill.step_titled_of', { title: name.text, n: current + 1, total: totalSections })
      : stepText(name);
  const fixItems = section && editable ? missingFields(section, answers[section.key], 3, answers) : [];
  const nextSection = current < sections.length - 1 ? sections[current + 1] : null;
  const nextLabel = nextSection
    ? nextSectionLabel(nextSection, current + 1) || stepText(stepName(nextSection, current + 1, sections.length))
    : '';

  const stepper = !wide && !phone ? <Stepper sections={sections} current={current} onSelect={setSectionIdx} answers={answers} /> : null;
  const sectionLine = (
    <Text style={[styles.sub, { color: theme.textSoft }]}>
      {section ? stepLine(stepName(section, current, totalSections)) : `${totalSections} ${t('fill.sections')}`}
    </Text>
  );
  // Completion is kept apart from the position above: it is how much of the whole report is filled, so it stays low until the end.
  const completion = (
    <View
      style={styles.progressTrack}
      accessible
      accessibilityRole="progressbar"
      accessibilityLabel={t('fill.complete_label', { pct: overallPct })}
      accessibilityValue={{ min: 0, max: 100, now: overallPct }}
    >
      <View style={{ flex: 1 }}><ProgressBar pct={overallPct} /></View>
      <Text style={[styles.completeText, { color: theme.textSoft }]}>{t('fill.complete_pct', { pct: overallPct })}</Text>
    </View>
  );
  const daysPill = p.daysLeft !== null ? (
    <View style={[styles.daysPill, { borderColor: theme.glassBorder }]}>
      <Text style={[styles.daysPillText, { color: theme.textSoft }]}>{t('forms.days_left', { count: p.daysLeft })}</Text>
    </View>
  ) : null;

  const form = (
    <>
      {/* Editing on a phone never needs a turn: tables are a card per row and church_table opens per church. */}
      {editable ? null : <RotateHint formOrientation={formOrientation(definition)} />}
      <GlassCard style={{ marginTop: 12 }}>
        <FormRenderer
          {...p.renderer}
          definition={definition}
          answers={answers}
          readOnly={!editable}
          onlySectionKey={section?.key}
        />
      </GlassCard>
      {fixItems.length > 0 ? (
        <GlassCard style={[styles.fixCard, { borderColor: theme.dangerBorder }]}>
          <Text style={[styles.fixTitle, { color: theme.danger }]}>{t('fill.fix_count', { count: fixItems.length })}</Text>
          {fixItems.map((m, i) => <Text key={i} style={[styles.fixText, { color: theme.text }]}>{m}</Text>)}
        </GlassCard>
      ) : null}
    </>
  );
  const backButton = !wide ? (
    <NeuButton title={t('common.back')} variant="secondary" disabled={current === 0} onPress={() => setSectionIdx(Math.max(0, current - 1))} />
  ) : <View />;
  const nextButton = nextSection ? (
    <NeuButton
      title={t('fill.next_named', { section: nextLabel })}
      trailing="›"
      maxLines={2}
      accessibilityLabel={t('fill.next_named', { section: sectionHeadingText(nextSection) || nextLabel })}
      onPress={() => setSectionIdx(current + 1)}
    />
  ) : (
    <NeuButton title={p.finishLabel ?? t('fill.preview_submit')} onPress={p.onFinish} />
  );

  if (phone) {
    // L115: sticky header (stepper + progress), scrolling body, Back / Next fixed at the bottom.
    return (
      // iOS: the keyboard pushes the scroll area and the fixed Back/Next bar up instead of covering the input.
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={[styles.phoneRoot, { backgroundColor: theme.page }]}>
        <View style={[styles.phoneHeader, { backgroundColor: theme.page, borderBottomColor: theme.border }]}>
          {p.topRow ? <View style={styles.topRow}>{p.topRow}</View> : null}
          <View style={styles.progressRow}>
            <Text style={[styles.title, styles.phoneTitle, { color: theme.text }]} numberOfLines={1}>{p.title}</Text>
            {p.badge}
          </View>
          {/* One row, not a stepper of 15 circles: the current section, and a list to jump to another. */}
          <View style={styles.progressRow}>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={t('fill.jump_to')}
              accessibilityState={{ expanded: jumpOpen }}
              onPress={() => setJumpOpen(true)}
              style={[styles.jumpRow, { borderColor: theme.glassBorder, backgroundColor: theme.inputBg }]}
            >
              <View style={{ flex: 1 }}>{sectionLine}</View>
              <Text style={[styles.jumpCaret, { color: theme.textSoft }]}>▾</Text>
            </Pressable>
            {daysPill}
          </View>
          {completion}
        </View>
        <Overlay visible={jumpOpen} onClose={() => setJumpOpen(false)} variant="sheet" title={t('fill.jump_to')}>
          <ScrollView style={{ maxHeight: 420 }}>
            {sections.map((s, i) => {
              const pr = sectionProgress(s, answers[s.key], answers);
              const done = pr.total > 0 && pr.done === pr.total;
              return (
                <Pressable
                  key={s.key}
                  accessibilityRole="button"
                  accessibilityState={{ selected: i === current }}
                  onPress={() => { setSectionIdx(i); setJumpOpen(false); }}
                  style={[styles.jumpItem, i === current && { backgroundColor: theme.hover }]}
                >
                  <Text style={[styles.jumpItemText, { color: theme.text }]} numberOfLines={2}>{sectionHeadingText(s) || t('fill.section_n', { n: i + 1 })}</Text>
                  <Text style={[styles.jumpItemMeta, { color: done ? theme.good : theme.textSoft }]}>{done ? '✓' : pr.total === 0 ? '—' : `${pr.done}/${pr.total}`}</Text>
                </Pressable>
              );
            })}
          </ScrollView>
        </Overlay>
        <ScrollView style={styles.phoneBody} contentContainerStyle={styles.phoneBodyContent} keyboardShouldPersistTaps="handled">
          {p.subline ? <Text style={[styles.sub, { color: theme.textSoft }]}>{p.subline}</Text> : null}
          {p.chips}
          {p.suggest}
          {p.banner}
          {form}
        </ScrollView>
        <View style={[styles.phoneBar, { backgroundColor: theme.page, borderTopColor: theme.border, paddingBottom: bottomBarPadding(insets.bottom) }]}>
          <View style={styles.barBack}>{backButton}</View>
          <View style={styles.barNext}>{nextButton}</View>
        </View>
      </KeyboardAvoidingView>
    );
  }

  const content = (
    <>
      {p.topRow ? <View style={styles.topRow}>{p.topRow}</View> : null}
      <View style={styles.header}>
        <View style={{ flex: 1 }}>
          <Text style={[styles.title, { color: theme.text }]}>{p.title}</Text>
          <View style={styles.progressRow}>{sectionLine}{daysPill}</View>
          {completion}
          {p.subline ? <Text style={[styles.sub, { color: theme.textSoft }]}>{p.subline}</Text> : null}
        </View>
        {p.badge}
      </View>
      {p.chips}
      {p.suggest}
      {p.banner}
      {stepper}
      {form}
      <View style={styles.stepNav}>
        {backButton}
        {nextButton}
      </View>
    </>
  );
  return p.frame === 'bare' ? <View>{content}</View> : <Screen>{content}</Screen>;
}

function Stepper({
  sections, current, onSelect, answers,
}: { sections: SectionDef[]; current: number; onSelect: (i: number) => void; answers: Answers }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View style={styles.stepper}>
      {sections.map((s, i) => {
        const p = sectionProgress(s, answers[s.key], answers);
        return (
          <Pressable
            key={s.key}
            accessibilityRole="button"
            accessibilityLabel={t('fill.section_n', { n: i + 1 })}
            accessibilityState={{ selected: i === current }}
            onPress={() => onSelect(i)}
            style={[styles.step, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, i === current && { backgroundColor: theme.accent, borderColor: theme.accent }]}
          >
            <Text style={[styles.stepText, { color: theme.textSoft }, i === current && { color: theme.onAccent }]} numberOfLines={1}>
              {i + 1}
            </Text>
            {p.done === p.total && p.total > 0 ? <Text style={[styles.stepDone, { color: theme.good }]}>✓</Text> : null}
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  header: { flexDirection: 'row', alignItems: 'flex-start', marginBottom: 10, gap: 12 },
  title: { fontSize: FontSize.lg, fontWeight: '800' },
  sub: { fontSize: FontSize.xs, marginTop: 2 },
  progressRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 6 },
  progressTrack: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 6, marginBottom: 4 },
  completeText: { fontSize: FontSize.xs, fontWeight: '600' },
  daysPill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
  daysPillText: { fontSize: FontSize.xs, fontWeight: '600' },
  fixCard: { marginTop: 10 },
  fixTitle: { fontWeight: '800', marginBottom: 4, fontSize: FontSize.sm },
  fixText: { fontSize: FontSize.sm },
  jumpRow: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8, minHeight: 44, borderWidth: 1, borderRadius: 12, paddingHorizontal: 12 },
  jumpCaret: { fontSize: FontSize.base },
  jumpItem: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 48, paddingHorizontal: 12, paddingVertical: 8, borderRadius: 10 },
  jumpItemText: { flex: 1, fontSize: FontSize.sm, fontWeight: '600' },
  jumpItemMeta: { fontSize: FontSize.xs, fontWeight: '700' },
  stepper: { flexDirection: 'row', gap: 6, flexWrap: 'wrap' },
  step: {
    width: 40,
    height: 40,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepText: { fontWeight: '700', fontSize: FontSize.sm },
  stepDone: { position: 'absolute', top: -4, right: -2, fontSize: 10, fontWeight: '800' },
  phoneRoot: { flex: 1 },
  phoneHeader: { paddingHorizontal: 16, paddingTop: 8, paddingBottom: 8, borderBottomWidth: 1, gap: 4 },
  phoneTitle: { flex: 1, fontSize: FontSize.base },
  phoneBody: { flex: 1 },
  phoneBodyContent: { padding: 16, paddingBottom: 24 },
  phoneBar: { flexDirection: 'row', gap: 12, paddingHorizontal: 16, paddingTop: 10, borderTopWidth: 1 },
  barBack: { flex: 2 },
  barNext: { flex: 3 },
  stepNav: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 14, marginBottom: 30 },
});
