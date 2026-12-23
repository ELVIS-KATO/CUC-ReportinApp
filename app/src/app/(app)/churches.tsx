import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../constants/theme';
import { useOrgDirectory } from '../../features/admin/api';
import { useChurches, useChurchTypes, useSaveChurch, type Church } from '../../features/churches/api';
import { ApiError } from '../../lib/api';
import { useTerms } from '../../i18n/useTerms';
import { useAuth } from '../../lib/auth';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { Chip } from '../../ui/Chip';
import { PageHeader } from '../../ui/PageHeader';
import { Screen } from '../../ui/Screen';
import { NeuSelect } from '../../ui/NeuSelect';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../ui/states';

/** Church register — list/add/edit for the user's district (officers pick a district). */
export default function ChurchesScreen() {
  const { can, user } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const canPickDistrict = can('structure.manage') || can('reports.view.all');
  const canMove = can('structure.manage');
  const [districtId, setDistrictId] = useState<number | undefined>(undefined);
  const { data, isLoading, error, refetch } = useChurches(districtId);
  const save = useSaveChurch();
  const churchTypes = useChurchTypes();

  const [editing, setEditing] = useState<Church | 'new' | null>(null);
  const [name, setName] = useState('');
  const [type, setType] = useState('');
  const [active, setActive] = useState(true);
  const [formError, setFormError] = useState<string | null>(null);
  const [moveDistrictId, setMoveDistrictId] = useState<number | undefined>(undefined);
  const [query, setQuery] = useState('');

  const openEditor = (church: Church | 'new') => {
    setEditing(church);
    setName(church === 'new' ? '' : church.name);
    setType(church === 'new' ? (churchTypes[0]?.value ?? '') : church.type);
    setActive(church === 'new' ? true : church.active);
    setMoveDistrictId(church === 'new' ? undefined : church.district_id);
    setFormError(null);
  };

  const submit = () => {
    setFormError(null);
    const current = editing === 'new' ? undefined : (editing as Church);
    const moved = canMove && current && moveDistrictId && moveDistrictId !== current.district_id
      ? moveDistrictId
      : undefined;
    save.mutate(
      {
        id: current?.id,
        district_id: editing === 'new' ? (canPickDistrict ? districtId : undefined) : moved,
        name,
        type,
        active,
      },
      {
        onSuccess: () => setEditing(null),
        onError: (e) => setFormError(e.message),
      },
    );
  };

  // The record's own type stays choosable when it was retired afterwards (the API allows keeping it).
  const typeOptions = type && !churchTypes.some((o) => o.value === type) ? [...churchTypes, { value: type, label: terms.typeName('church', type) }] : churchTypes;
  const needle = query.trim().toLowerCase();
  const filtered = (data ?? []).filter((c) => !needle || c.name.toLowerCase().includes(needle));

  return (
    <Screen>
      <PageHeader
        title={t('churches_page.title')}
        description={t('churches_page.description')}
        actions={<NeuButton title={t('churches_page.add')} onPress={() => openEditor('new')} />}
      />
      {canPickDistrict ? (
        <DistrictPicker districtId={districtId} onChange={setDistrictId} />
      ) : (
        <Text style={[styles.hint, { color: theme.textSoft }]}>{user?.postings?.[0]?.district.name ?? ''}</Text>
      )}

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <SkeletonBlock lines={4} /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : null}
      {districtId || !canPickDistrict ? (
        <TextInput
          value={query}
          onChangeText={setQuery}
          placeholder={t('churches_page.search_placeholder')}
          placeholderTextColor={theme.textSoft}
          style={[styles.input, { backgroundColor: theme.inputBg, color: theme.text }]}
        />
      ) : null}

      {!isLoading && !error && data ? (
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('churches_page.count', { count: filtered.length })}</Text>
      ) : null}

      {!isLoading && !error && filtered.length === 0 ? (
        <EmptyState title={t('churches_page.empty')} hint={t('churches_page.empty_hint')} />
      ) : null}

      {filtered.map((c) => (
        <Pressable key={c.id} onPress={() => openEditor(c)} accessibilityRole="button">
          <GlassCard style={styles.row}>
            <View style={{ flex: 1 }}>
              <Text style={[styles.name, { color: theme.text }]}>{c.name}</Text>
              <Text style={[styles.meta, { color: theme.textSoft }]}>{c.type_name ?? terms.typeName('church', c.type)}{c.district ? ` · ${c.district}` : ''}{c.retired_on ? ` · ${t('structure.retired_on', { date: c.retired_on })}` : ''}</Text>
            </View>
            <Text style={[styles.state, { color: theme.textSoft }, c.active && styles.stateActive]}>
              {c.active ? t('churches_page.active') : t('churches_page.inactive')}
            </Text>
          </GlassCard>
        </Pressable>
      ))}

      <Modal visible={editing !== null} title={editing === 'new' ? t('churches_page.add') : t('churches_page.edit')} onClose={() => setEditing(null)}>
        <TextInput
          value={name}
          onChangeText={setName}
          placeholder={t('churches_page.church_name')}
          placeholderTextColor={theme.textSoft}
          style={[styles.input, { backgroundColor: theme.inputBg, color: theme.text }]}
        />
        <NeuSelect
          label={t('churches_page.type_label')}
          value={type || null}
          options={typeOptions}
          onChange={setType}
          placeholder={t('churches_page.type_label')}
        />
        {canMove && editing !== 'new' && editing !== null ? (
          <View>
            <Text style={[styles.hint, { color: theme.textSoft, marginBottom: 6 }]}>{t('churches_page.district_label')}</Text>
            <DistrictPicker districtId={moveDistrictId} onChange={setMoveDistrictId} initialDistrictId={editing.district_id} />
          </View>
        ) : null}
        <View style={{ height: 10 }} />
        <SegmentedControl
          options={[
            { value: 'yes', label: t('churches_page.active') },
            { value: 'no', label: t('churches_page.inactive') },
          ]}
          value={active ? 'yes' : 'no'}
          onChange={(v) => setActive(v === 'yes')}
        />
        {formError ? <Text style={styles.formError}>{formError}</Text> : null}
        <View style={{ height: 14 }} />
        <NeuButton title={save.isPending ? t('churches_page.saving') : t('common.save')} disabled={name.trim() === '' || !type || save.isPending} onPress={submit} />
      </Modal>
    </Screen>
  );
}

/** Zone → district picker for officers correcting another district's register. */
function DistrictPicker({ districtId, onChange, initialDistrictId }: { districtId: number | undefined; onChange: (id: number | undefined) => void; initialDistrictId?: number }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const zones = useOrgDirectory().data ?? [];
  const [pickedZoneId, setPickedZoneId] = useState<number | undefined>(undefined);
  // Edit modal passes the church's district: preselect its zone until the user picks one.
  const initialZoneId = initialDistrictId
    ? zones.find((z) => z.districts.some((d) => d.id === initialDistrictId))?.id
    : undefined;
  const zoneId = pickedZoneId ?? initialZoneId;
  const districts = zones.find((z) => z.id === zoneId)?.districts ?? [];

  return (
    <View style={{ marginBottom: 10 }}>
      <View style={styles.pickRow}>
        {zones.map((z) => (
          <Chip key={z.id} label={z.name} selected={zoneId === z.id} onPress={() => { setPickedZoneId(z.id); onChange(undefined); }} />
        ))}
      </View>
      {zoneId ? (
        <View style={[styles.pickRow, { marginTop: 6 }]}>
          {districts.map((d) => (
            <Chip key={d.id} label={d.name} selected={districtId === d.id} onPress={() => onChange(d.id)} />
          ))}
        </View>
      ) : null}
      {!districtId ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('churches_page.pick_hint')}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  pickRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  hint: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 12 },
  districtInput: {
    minHeight: 44, borderRadius: Radius.control, borderWidth: 1, borderColor: '#7d8aa3',
    paddingHorizontal: 12, fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 12,
  },
  row: { flexDirection: 'row', alignItems: 'center', marginBottom: 10, padding: 14 },
  name: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
  meta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  state: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  stateActive: { color: '#1e7f5c' },
  input: {
    minHeight: 44, borderRadius: Radius.control, borderWidth: 1, borderColor: '#7d8aa3',
    paddingHorizontal: 12, fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 10,
  },
  formError: { color: Colors.danger, fontSize: FontSize.sm, marginTop: 8 },
});
