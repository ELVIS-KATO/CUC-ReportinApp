/**
 * The Preview tab (docs/p5/DESIGN.md 4.1, L151): the form in three panes, all fed the same sample answers.
 *   phone  the real fill stepper in a 390 px frame (FillStepper, so the preview is the screen the filler sees)
 *   PC     the form renderer at the pane's width
 *   paper  the L109 paper model from `POST design/forms/{key}/paper-preview`, marked "Sample"
 * The answers are sample data, editable here (test-fill) and never saved; "Regenerate sample" starts over.
 * Below 1280 px the panes are tabs; the phone and tablet read-only builder uses the same tabs (L153).
 */
import { useCallback, useEffect, useState } from 'react';
import { ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { ViewportWidth } from '../../lib/viewport';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { recalculate } from '../forms/calc';
import { FillStepper } from '../forms/FillStepper';
import { PaperViewer } from '../forms/paper/PaperViewer';
import { FormRenderer } from '../forms/renderer/FormRenderer';
import { writePath } from '../forms/paths';
import { label, type Answers, type FormDefinition } from '../forms/types';
import { usePaperPreview, type SamplePaper } from './api';
import { generateSampleAnswers } from './sampleAnswers';
import { runChecks, type TestFillReport } from './testFill';

const PHONE_WIDTH = 390;
const PHONE_HEIGHT = 780;
const THREE_PANES = 1280;

type Pane = 'phone' | 'pc' | 'paper';

/** `paper: false` leaves the paper pane out: the owner's review has no paper-preview endpoint (it is a /design route). */
export function PreviewTab({ formKey, definition, paper: withPaper = true }: { formKey: string; definition: FormDefinition; paper?: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const paperPreview = usePaperPreview(formKey);
  const [answers, setAnswers] = useState<Answers>(() => recalculate(definition.sections ?? [], generateSampleAnswers(definition)));
  const [pane, setPane] = useState<Pane>('phone');
  const [report, setReport] = useState<TestFillReport | null>(null);

  const onChange = useCallback((path: string, value: unknown) => {
    setAnswers((cur) => {
      const next: Answers = JSON.parse(JSON.stringify(cur));
      writePath(next, path, value);
      return recalculate(definition.sections ?? [], next);
    });
    setReport(null);
  }, [definition]);

  const regenerate = () => {
    setAnswers(recalculate(definition.sections ?? [], generateSampleAnswers(definition)));
    setReport(null);
  };

  // The paper is drawn on request and on first view, not on every keystroke of the test-fill.
  const { mutate: requestPaper } = paperPreview;
  const loadPaper = useCallback(() => requestPaper({ definition, answers }), [requestPaper, definition, answers]);
  const paper: SamplePaper | null = paperPreview.data?.paper ?? null;
  const paperError = paperPreview.error
    ? (paperPreview.error instanceof ApiError && paperPreview.error.status === 422 ? t('builder.paper_invalid') : paperPreview.error.message)
    : null;

  const showPaper = withPaper && (width >= THREE_PANES || pane === 'paper');
  useEffect(() => {
    if (showPaper && paperPreview.isIdle) loadPaper();
    // Only the first time the paper pane shows; "Refresh" asks again.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [showPaper]);

  const three = width >= (withPaper ? THREE_PANES : 900);
  const phoneFrame = (
    <View style={[styles.phone, { borderColor: theme.borderStrong, backgroundColor: theme.page }]}>
      <ViewportWidth width={PHONE_WIDTH}>
        <FillStepper
          variant="phone"
          frame="bare"
          definition={definition}
          answers={answers}
          editable
          renderer={{ onChange }}
          daysLeft={null}
          title={label(definition.title) || definition.key}
          onFinish={() => setReport(runChecks(definition, answers))}
          finishLabel={t('builder.run_checks')}
        />
      </ViewportWidth>
    </View>
  );
  const pcPane = (
    <GlassCard>
      <FormRenderer definition={definition} answers={answers} onChange={onChange} />
    </GlassCard>
  );
  const paperPane = (
    <View>
      <View style={styles.paperBar}>
        <Text style={[styles.sampleMark, { color: theme.warnText, borderColor: theme.warnBorder }]}>{t('builder.sample')}</Text>
        <NeuButton title={t('builder.refresh_paper')} variant="secondary" size="sm" loading={paperPreview.isPending} onPress={loadPaper} />
      </View>
      {paperError ? <Text style={[styles.error, { color: theme.danger }]}>{paperError}</Text> : null}
      {paper ? <PaperViewer paper={paper} /> : paperPreview.isPending ? <Text style={{ color: theme.textSoft }}>{t('common.loading')}</Text> : null}
    </View>
  );

  return (
    <View>
      <View style={styles.bar}>
        <Text style={[styles.note, { color: theme.textSoft }]}>{t('builder.preview_note')}</Text>
        <View style={styles.barButtons}>
          <NeuButton title={t('builder.regenerate')} variant="secondary" size="sm" onPress={regenerate} />
          <NeuButton title={t('builder.run_checks')} size="sm" onPress={() => setReport(runChecks(definition, answers))} />
        </View>
      </View>
      {report ? <ReportCard report={report} /> : null}
      {three ? (
        <View style={styles.three}>
          <View style={styles.paneNarrow}><PaneTitle text={t('builder.pane_phone')} />{phoneFrame}</View>
          <View style={styles.paneWide}><PaneTitle text={t('builder.pane_pc')} /><ScrollView style={{ maxHeight: PHONE_HEIGHT }}>{pcPane}</ScrollView></View>
          {withPaper ? <View style={styles.paneWide}><PaneTitle text={t('builder.pane_paper')} />{paperPane}</View> : null}
        </View>
      ) : (
        <View>
          <SegmentedControl
            options={[{ value: 'phone', label: t('builder.pane_phone') }, { value: 'pc', label: t('builder.pane_pc') }, ...(withPaper ? [{ value: 'paper', label: t('builder.pane_paper') }] : [])]}
            value={pane}
            onChange={(v) => setPane(v as Pane)}
            accessibilityLabel={t('builder.preview_panes')}
          />
          <View style={{ marginTop: 12, alignItems: pane === 'phone' ? 'center' : 'stretch' }}>
            {pane === 'phone' ? phoneFrame : pane === 'pc' ? pcPane : paperPane}
          </View>
        </View>
      )}
    </View>
  );
}

function PaneTitle({ text }: { text: string }) {
  const { theme } = useTheme();
  return <Text style={[styles.paneTitle, { color: theme.accent }]}>{text}</Text>;
}

function ReportCard({ report }: { report: TestFillReport }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <GlassCard style={styles.report}>
      <Text style={[styles.reportTitle, { color: theme.text }]}>{t('builder.report_complete', { done: report.done, total: report.total })}</Text>
      {report.sections.map((s) => (
        <Text key={s.key} style={[styles.reportLine, { color: s.total > 0 && s.done === s.total ? theme.good : theme.textSoft }]}>
          {s.title}: {s.done}/{s.total}
        </Text>
      ))}
      <Text style={[styles.reportTitle, { color: theme.text, marginTop: 8 }]}>{report.violations.length === 0 ? t('builder.report_no_checks') : t('builder.report_checks', { count: report.violations.length })}</Text>
      {report.violations.map((v, i) => (
        <Text key={i} style={[styles.reportLine, { color: v.severity === 'error' ? theme.danger : theme.warnText }]}>
          {v.severity === 'error' ? t('admin.severity_error') : t('admin.severity_warning')}: {v.message}
        </Text>
      ))}
    </GlassCard>
  );
}

// The 390 px frame is a phone: fixed width and height, scrolls inside.
const styles = StyleSheet.create({
  bar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 8, marginBottom: 12 },
  barButtons: { flexDirection: 'row', gap: 8 },
  note: { fontSize: FontSize.sm, flex: 1, minWidth: 240 },
  three: { flexDirection: 'row', gap: 16, alignItems: 'flex-start' },
  paneNarrow: { width: PHONE_WIDTH + 4 },
  paneWide: { flex: 1, minWidth: 0 },
  paneTitle: { fontSize: FontSize.xs, fontWeight: '800', textTransform: 'uppercase', letterSpacing: 0.5, marginBottom: 8 },
  phone: { width: PHONE_WIDTH + 4, height: PHONE_HEIGHT, borderWidth: 2, overflow: 'hidden' },
  paperBar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 },
  sampleMark: { fontSize: FontSize.xs, fontWeight: '800', borderWidth: 1, paddingHorizontal: 8, paddingVertical: 2, textTransform: 'uppercase' },
  error: { fontSize: FontSize.sm, marginBottom: 8 },
  report: { marginBottom: 12 },
  reportTitle: { fontSize: FontSize.sm, fontWeight: '800', marginBottom: 4 },
  reportLine: { fontSize: FontSize.sm, marginVertical: 1 },
});
