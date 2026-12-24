import { useState } from 'react';
import { Text } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useTerms } from '../../i18n/useTerms';
import { ApiError } from '../../lib/api';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { useStructureTypes, useStructureWrite, type Kind } from './api';
import { isIsoDate, isZoneCode, structureWarnings, todayIn, typeChoices } from './model';
import { Dialog, DateField, dialogStyles, ErrorLine, errorText, WarningsDialog } from './parts';

type Props = {
  kind: Kind;
  /** The zone (for a district) or district (for a church) the new item goes in. */
  parent?: { id: number; name: string };
  onClose: () => void;
  onDone: (message: string) => void;
};

/** Add a zone (or the station), a district in a zone, or a church in a district. */
export function CreateDialog({ kind, parent, onClose, onDone }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const write = useStructureWrite();
  const types = useStructureTypes(kind === 'church' ? 'church' : kind === 'district' ? 'district' : undefined, false, kind !== 'zone');
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [zoneType, setZoneType] = useState<'zone' | 'station'>('zone');
  const [type, setType] = useState<string | null>(null);
  const [sort, setSort] = useState('');
  const [location, setLocation] = useState('');
  const [fromDate, setFromDate] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [warn, setWarn] = useState<string[] | null>(null);

  const { config } = useConfig();
  const today = todayIn(config.signed_in?.calendar.timezone ?? 'UTC');
  const level = kind === 'district' ? 'district' : 'church';
  const choices = typeChoices(types.data ?? [], null, today, (key, name) => terms.typeName(level, key, name));
  // A new church starts on the first type offered (the list is ordered by sort); no type is hard-coded.
  const chosenType = type ?? (kind === 'church' ? (choices[0]?.value ?? null) : null);
  const dateOk = fromDate === '' || isIsoDate(fromDate);
  const valid = name.trim() !== '' && dateOk && (kind !== 'zone' || isZoneCode(code)) && (kind !== 'church' || !!chosenType);

  const submit = (acknowledge: boolean) => {
    setError(null);
    setFields({});
    const body: Record<string, unknown> = { name: name.trim() };
    if (kind === 'zone') Object.assign(body, { code: code.trim().toUpperCase(), type: zoneType });
    if (kind === 'district') Object.assign(body, { zone_id: parent?.id, ...(chosenType ? { type: chosenType } : {}) });
    if (kind === 'church') Object.assign(body, { district_id: parent?.id, type: chosenType, ...(location.trim() ? { location: location.trim() } : {}) });
    if (sort.trim() !== '' && !Number.isNaN(Number(sort))) body.sort = Number(sort);
    if (kind !== 'zone' && fromDate) body.from_date = fromDate;
    if (acknowledge) body.acknowledge_warnings = true;
    write.create.mutate({ kind, body }, {
      onSuccess: () => { setWarn(null); onDone(t('structure.created_done', { name: name.trim() })); },
      onError: (e) => {
        const codes = structureWarnings(e);
        if (codes) { setWarn(codes); return; }
        setWarn(null);
        if (e instanceof ApiError && e.fields) setFields(e.fields);
        setError(errorText(t, e));
      },
    });
  };

  const levelName = kind === 'zone' ? terms.level(zoneType) : terms.level(kind);
  return (
    <Dialog visible title={t('structure.add_title', { level: levelName })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
        <NeuButton title={t('common.save')} onPress={() => submit(false)} disabled={!valid || write.create.isPending} loading={write.create.isPending} />
        </>
      )}
    >
      {parent ? <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.add_in', { parent: parent.name })}</Text> : null}
      {kind === 'zone' ? (
        <SegmentedControl
          options={[{ value: 'zone', label: terms.level('zone') }, { value: 'station', label: terms.level('station') }]}
          value={zoneType}
          onChange={(v) => setZoneType(v as 'zone' | 'station')}
        />
      ) : null}
      {kind === 'zone' ? <NeuInput label={t('structure.code')} value={code} onChangeText={(v) => setCode(v.toUpperCase())} autoCapitalize="characters" maxLength={16} error={fields.code?.[0]} helper={t('structure.code_help')} /> : null}
      <NeuInput label={t('common.name')} value={name} onChangeText={setName} maxLength={200} error={fields.name?.[0]} />
      {kind !== 'zone' ? (
        <NeuSelect
          label={t('structure.type')}
          value={chosenType}
          options={kind === 'district' ? [{ value: '', label: t('structure.no_type') }, ...choices] : choices}
          onChange={(v) => setType(v === '' ? null : v)}
          placeholder={t('structure.no_type')}
          error={fields.type?.[0]}
        />
      ) : null}
      {kind === 'church' ? <NeuInput label={t('structure.location')} value={location} onChangeText={setLocation} maxLength={200} /> : null}
      <NeuInput label={t('structure.sort')} value={sort} onChangeText={(v) => setSort(v.replace(/[^0-9]/g, ''))} keyboardType="number-pad" maxLength={5} helper={t('structure.sort_help')} />
      {kind !== 'zone' ? <DateField label={t('structure.listed_from')} value={fromDate} onChange={setFromDate} error={!dateOk ? t('structure.date_invalid') : undefined} helper={t('structure.listed_from_help')} /> : null}
      <ErrorLine>{error}</ErrorLine>
      <WarningsDialog codes={warn} busy={write.create.isPending} onClose={() => setWarn(null)} onConfirm={() => submit(true)} />
    </Dialog>
  );
}
