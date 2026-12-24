import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useTerms } from '../../i18n/useTerms';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { NeuSelect } from '../../ui/NeuSelect';
import { Banner } from '../settings/parts';
import { previewMove, useStructureTree, useStructureWrite, type MovePreview } from './api';
import {
  activePreview, cancelsPendingMove, canConfirmMoveFor, dateTooEarly, isIsoDate, moveDistricts, moveTreeParams, moveZones, movePreviewGroups, previewKey, todayIn,
  withoutCurrent, type ShownPreview,
} from './model';
import { Dialog, DateField, dialogStyles, ErrorLine, errorText, GroupBlock, refusalText } from './parts';

type Props = {
  kind: 'district' | 'church';
  /** `zone_id` is the district's own zone or the church's zone; `district_id` the church's district. */
  item: { id: number; name: string; zone_id?: number; district_id?: number };
  /** A scheduled move of this item: choosing the current parent with its date cancels it (L67). */
  pending?: { to: string; from_date: string } | null;
  onClose: () => void;
  onDone: (message: string) => void;
};

/** Move a district to another zone or a church to another district: target (D25 cascade), date, preview, confirm. */
export function MoveDialog({ kind, item, pending = null, onClose, onDone }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const { config } = useConfig();
  const write = useStructureWrite();
  const timeZone = config.signed_in?.calendar.timezone ?? 'UTC';

  const [zoneChoice, setZoneChoice] = useState<number | null>(null);
  const [districtId, setDistrictId] = useState<number | null>(null);
  // A pending move opens on its own date, so choosing "keep here" cancels it.
  const [date, setDate] = useState(() => pending?.from_date ?? todayIn(timeZone));
  const [shown, setShown] = useState<ShownPreview<MovePreview> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [minDate, setMinDate] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const dateOk = isIsoDate(date);

  // The targets come from this dialog's own unfiltered tree, never the console's search-filtered one.
  const tree = useStructureTree(moveTreeParams(date));

  // A church starts in its own zone; the district is picked in it.
  const zoneId = kind === 'church' ? (zoneChoice ?? item.zone_id ?? null) : zoneChoice;
  const keep = pending !== null;
  const zones = useMemo(() => moveZones(tree.data), [tree.data]);
  const districts = useMemo(() => withoutCurrent(moveDistricts(tree.data, zoneId), item.district_id, keep), [tree.data, zoneId, item.district_id, keep]);
  const zoneOptions = useMemo(() => withoutCurrent(zones, item.zone_id, keep), [zones, item.zone_id, keep]);
  const target = kind === 'district' ? zoneId : districtId;
  const preview = activePreview(shown, target, date);
  const currentParent = kind === 'district' ? item.zone_id : item.district_id;
  const cancelling = cancelsPendingMove(pending, currentParent, target, date);
  const keepLabel = (name: string) => (pending ? t('structure.keep_here', { name }) : name);
  const keepHelp = pending ? t('structure.keep_here_help', { date: pending.from_date }) : undefined;

  const runPreview = async (forDate = date) => {
    if (target === null) return;
    setBusy(true);
    setError(null);
    try {
      const body = kind === 'district' ? { zone_id: target, from_date: forDate } : { district_id: target, from_date: forDate };
      setShown({ key: previewKey(target, forDate), preview: await previewMove(kind, item.id, body) });
    } catch (e) {
      const early = dateTooEarly(e);
      if (early) setMinDate(early.minDate);
      setError(errorText(t, e));
    } finally {
      setBusy(false);
    }
  };

  const applyDate = (d: string) => {
    setDate(d);
    setMinDate(null);
    void runPreview(d);
  };

  const confirm = async () => {
    if (target === null || !preview) return;
    setBusy(true);
    setError(null);
    try {
      const body = kind === 'district' ? { zone_id: target, from_date: date } : { district_id: target, from_date: date };
      const res = await write.move.mutateAsync({ kind, id: item.id, body });
      onDone(cancelling ? t('structure.move_cancelled_done', { name: item.name }) : t(res.applied ? 'structure.moved_now' : 'structure.moved_later', { name: item.name, date }));
    } catch (e) {
      setShown(null); // a failed confirm needs a fresh preview before it can be tried again
      const early = dateTooEarly(e);
      if (early) setMinDate(early.minDate);
      setError(errorText(t, e));
    } finally {
      setBusy(false);
    }
  };

  const groups = preview ? movePreviewGroups(preview) : [];
  const levelName = kind === 'district' ? terms.level('zone') : terms.level('district');

  return (
    <Dialog visible title={t('structure.move_title', { name: item.name })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
        {!preview ? (
          <NeuButton title={t('structure.preview')} onPress={() => void runPreview()} disabled={target === null || !dateOk || busy} loading={busy} />
        ) : (
          <NeuButton title={t(cancelling ? 'structure.confirm_cancel_move' : 'structure.confirm_move')} onPress={() => void confirm()} disabled={!canConfirmMoveFor(shown, target, date, busy)} loading={busy} />
        )}
        </>
      )}
    >
      <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.move_intro')}</Text>
      {kind === 'church' ? (
        <NeuSelect
          label={terms.level('zone')}
          value={zoneId === null ? null : String(zoneId)}
          options={zones.map((z) => ({ value: String(z.id), label: z.name }))}
          onChange={(v) => { setZoneChoice(Number(v)); setDistrictId(null); }}
          placeholder={t('structure.pick', { level: terms.level('zone') })}
        />
      ) : null}
      {kind === 'church' ? (
        <NeuSelect
          label={terms.level('district')}
          value={districtId === null ? null : String(districtId)}
          options={districts.map((d) => ({ value: String(d.id), label: d.id === item.district_id ? keepLabel(d.name) : d.name }))}
          onChange={(v) => setDistrictId(Number(v))}
          disabled={zoneId === null}
          placeholder={t('structure.pick', { level: terms.level('district') })}
          helper={keepHelp}
        />
      ) : (
        <NeuSelect
          label={levelName}
          value={zoneId === null ? null : String(zoneId)}
          options={zoneOptions.map((z) => {
            const name = z.station ? `${z.name} · ${terms.level('station')}` : z.name;
            return { value: String(z.id), label: z.id === item.zone_id ? keepLabel(name) : name };
          })}
          onChange={(v) => setZoneChoice(Number(v))}
          placeholder={t('structure.pick', { level: levelName })}
          helper={keepHelp}
        />
      )}
      {tree.isLoading ? <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('common.loading')}</Text> : null}
      {tree.error ? <ErrorLine>{tree.error.message}</ErrorLine> : null}
      <DateField
        label={t('structure.move_date')}
        value={date}
        onChange={(v) => { setDate(v); setError(null); setMinDate(null); }}
        error={date !== '' && !dateOk ? t('structure.date_invalid') : undefined}
        helper={t('structure.move_date_help')}
      />

      <ErrorLine>{error}</ErrorLine>
      {minDate ? (
        <View style={dialogStyles.row}>
          <Text style={[dialogStyles.line, { color: theme.text, marginBottom: 0 }]}>{t('structure.earliest', { date: minDate })}</Text>
          <NeuButton title={t('structure.use_date', { date: minDate })} variant="secondary" onPress={() => applyDate(minDate)} />
        </View>
      ) : null}

      {preview ? <PreviewBody preview={preview} kind={kind} groups={groups} onUseDate={applyDate} cancelling={cancelling ? pending : null} /> : null}
    </Dialog>
  );
}

function PreviewBody({ preview, kind, groups, onUseDate, cancelling }: { preview: MovePreview; kind: 'district' | 'church'; groups: ReturnType<typeof movePreviewGroups>; onUseDate: (d: string) => void; cancelling: { to: string; from_date: string } | null }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  return (
    <View style={styles.preview}>
      <Text style={[styles.headline, { color: theme.text }]}>
        {cancelling
          ? t('structure.preview_cancel_pending', { to: cancelling.to, date: cancelling.from_date })
          : t('structure.preview_headline', { name: preview.item.name, from: preview.from?.name ?? '—', to: preview.to?.name ?? '—', date: preview.from_date })}
      </Text>
      <Banner tone={preview.allowed && !preview.refusal ? 'info' : 'error'}>
        {preview.refusal
          ? refusalText(t, preview.refusal, { min: preview.min_date })
          : preview.allowed
          ? cancelling ? t('structure.cancel_pending_ok') : t(preview.applies === 'now' ? 'structure.applies_now' : 'structure.applies_later', { date: preview.from_date })
          : t('structure.not_allowed', { date: preview.min_date })}
      </Banner>
      {(!preview.allowed || preview.refusal === 'date_too_early') && preview.suggested_date !== preview.from_date ? (
        <View style={dialogStyles.row}>
          <NeuButton title={t('structure.use_date', { date: preview.suggested_date })} variant="secondary" onPress={() => onUseDate(preview.suggested_date)} />
        </View>
      ) : null}
      {kind === 'district' && preview.children ? (
        <Text style={[dialogStyles.line, { color: theme.text }]}>{t('structure.children_move', { count: preview.children.churches })}</Text>
      ) : null}
      {groups.map((g) => (
        <GroupBlock key={g.key} title={t(`structure.group.${g.key}`)} count={g.list.count} tone={g.tone} list={g.list} />
      ))}
      {groups.length === 0 ? <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.nothing_affected')}</Text> : null}
      {preview.postings.length > 0 ? (
        <View style={[styles.postings, { borderColor: theme.warn }]}>
          <Text style={[styles.headline, { color: theme.text }]}>{t('structure.postings_title')}</Text>
          {preview.postings.map((p) => (
            <Text key={p.posting_id} style={[dialogStyles.line, { color: theme.text }]}>• {t('structure.posting_line', { user: p.user, position: terms.role(p.position) })}</Text>
          ))}
          <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.postings_hint')}</Text>
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  preview: { marginTop: 4 },
  headline: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginBottom: 8, lineHeight: 20 },
  postings: { borderWidth: 1, borderRadius: 8, padding: 10, marginTop: 4 },
});
