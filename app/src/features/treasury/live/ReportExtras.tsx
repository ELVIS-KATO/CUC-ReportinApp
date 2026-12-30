import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useAuth } from '../../../lib/auth';
import { useConfDate } from '../../../lib/useConfDate';
import { Combobox } from '../../../ui/Combobox';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { FieldControl } from '../../forms/renderer/FieldControl';
import { label, type Submission } from '../../forms/types';
import { useRaiseFinding, useSubmissionFindings } from './api';
import { MARK_TONE, markStatusKey } from './markState';
import { DepositSlips } from './DepositSlips';
import { FindingsList } from './FindingsList';
import { useTreasuryForm } from './context';
import { lockedPaths } from '../../forms/rollups';
import { readPath } from '../../forms/paths';
import { cellName, correctable, correctionPath } from './correctable';
import { cashBookSection, giverColumn, giverText, localColumnLabel } from './model';
import { useScreenTitles } from './useScreenTitles';
import { Line, Notice, Panel, useErrorText } from './parts';
import { OfficialUse } from './Receipt';

/** What a sent treasury report shows above the paper (L305, L310): the slips, "Audited", the receipt and the findings. */
export function ReportExtras({ submission }: { submission: Submission }) {
  const { can } = useAuth();
  const { t } = useTranslation();
  const cd = useConfDate();
  const findings = useSubmissionFindings(submission.id);
  const sections = useCorrectable(submission);
  const [raising, setRaising] = useState(false);
  const slipField = submission.definition?.sign_off_requires?.find((c) => c.startsWith('attachment:'))?.slice('attachment:'.length);
  const audited = submission.sign_off?.audited;
  const sent = submission.status === 'submitted';
  return (
    <View>
      {audited ? (
        <Notice tone={MARK_TONE[audited.status]} testID="audited">
          {[
            t('p11.audit.audited_by', { name: audited.by ?? '', date: cd.dateTime(audited.at), period: audited.period ?? '' }),
            audited.approved ? t('p11.audit.approved_by', { name: audited.approved.by ?? '', date: cd.dateTime(audited.approved.at) }) : t(markStatusKey(audited.status)),
          ].join(' · ')}
        </Notice>
      ) : null}
      {slipField ? (
        <Panel title={t('p11.slip.title')}>
          <DepositSlips submission={submission} fieldKey={slipField} mayFill={can('reports.fill.church')} />
        </Panel>
      ) : null}
      {sent ? (
        <Panel title={t('p11.receipt.title')}>
          <OfficialUse submission={submission} />
        </Panel>
      ) : null}
      {(findings.data ?? []).length > 0 ? (
        <View>
          <Line strong>{t('p11.findings.title')}</Line>
          <FindingsList findings={findings.data ?? []} describe={(path) => cellName(sections, path)} />
        </View>
      ) : null}
      {sent && can('audit.findings.raise') ? (
        <View style={{ marginBottom: 12, alignSelf: 'flex-start' }}>
          <NeuButton title={t('p11.findings.raise')} variant="secondary" onPress={() => setRaising(true)} />
        </View>
      ) : null}
      <Modal visible={raising} title={t('p11.findings.raise')} onClose={() => setRaising(false)}>
        {raising ? <RaiseFinding submission={submission} onDone={() => setRaising(false)} /> : null}
      </Modal>
    </View>
  );
}

/** The report's input cells, a cash book row named by its number and giver. */
function useCorrectable(submission: Submission) {
  const { t } = useTranslation();
  const funds = useTreasuryForm()?.funds;
  const titled = useScreenTitles(submission.definition);
  const book = cashBookSection(titled);
  const words = { loose: t('p11.givers.loose'), removed: t('p11.givers.removed') };
  const definition = titled && book
    ? { ...titled, sections: titled.sections.map((s) => (s.key === book.key ? { ...s, columns: (s.columns ?? []).map((c) => localColumnLabel(c, funds)) } : s)) }
    : titled;
  return correctable(definition, submission.answers, (row, i) => {
    const giver = book ? giverText(row[giverColumn(book)!.key], words) : null;
    return [t('p11.findings.row_n', { n: i + 1 }), giver].filter(Boolean).join(' · ');
  }, lockedPaths(submission.rollups));
}

/** A note, and optionally any input cell of the report with its corrected value (L310.4). */
function RaiseFinding({ submission, onDone }: { submission: Submission; onDone: () => void }) {
  const { t } = useTranslation();
  const errorText = useErrorText();
  const raise = useRaiseFinding(submission.id);
  const sections = useCorrectable(submission);
  const [note, setNote] = useState('');
  const [sectionKey, setSection] = useState<string | null>(null);
  const [row, setRow] = useState<string | null>(null);
  const [fieldKey, setField] = useState<string | null>(null);
  const [value, setValue] = useState<unknown>(undefined);
  const section = sections.find((s) => s.key === sectionKey);
  const field = section?.fields.find((f) => f.key === fieldKey);
  const needsRow = !!section?.rows;
  const path = section && field && (!needsRow || row !== null) ? correctionPath(section.key, needsRow ? row : null, field.key) : undefined;
  const given = value !== undefined && value !== null && value !== '';
  return (
    <View>
      <NeuInput label={t('p11.findings.note')} value={note} onChangeText={setNote} variant="multiline" />
      <Combobox label={t('p11.findings.section')} options={sections.map((s) => ({ value: s.key, label: s.title }))} value={sectionKey} clearable onChange={(v) => { setSection(v); setRow(null); setField(null); setValue(undefined); }} />
      {section?.rows ? <Combobox label={t('p11.findings.row')} options={section.rows.map((r) => ({ value: r.key, label: r.label }))} value={row} clearable onChange={(v) => { setRow(v); setValue(undefined); }} /> : null}
      {section ? <Combobox label={t('p11.findings.cell')} options={section.fields.map((f) => ({ value: f.key, label: label(f.label) || f.key }))} value={fieldKey} clearable onChange={(v) => { setField(v); setValue(undefined); }} /> : null}
      {path && field ? (
        <View>
          <Line soft>{t('p11.findings.new_value')}</Line>
          <FieldControl field={{ ...field, required: false, na: false }} value={value} onChange={setValue} />
        </View>
      ) : null}
      {raise.error ? <Line>{errorText(raise.error)}</Line> : null}
      <NeuButton
        title={t('p11.findings.raise')}
        loading={raise.isPending}
        disabled={note.trim().length < 2}
        onPress={() => raise.mutate(
          // L337.7: with the value the auditor saw; a cell changed since is refused, `correction_stale`.
          { note: note.trim(), path, correction: path && given ? { path, value, old: readPath(submission.answers ?? {}, path).value ?? null } : undefined },
          { onSuccess: onDone },
        )}
      />
    </View>
  );
}
