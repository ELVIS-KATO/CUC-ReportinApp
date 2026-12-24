import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../constants/theme';
import { useAdminUser, useAdminUsers, useDepartments, useOrgDirectory, useUserAction, type TemporaryPassword } from '../../../features/admin/api';
import { useChurches } from '../../../features/churches/api';
import { copyText } from '../../../lib/copy';
import { useTerms } from '../../../i18n/useTerms';
import { formatDateTime } from '../../../lib/format';
import { isValidPassword, passwordErrorText, passwordRuleText } from '../../../lib/passwordRule';
import { ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { NeuSelect } from '../../../ui/NeuSelect';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';
import { errorField, retiredErrorKey } from '../../../features/structure/model';

// Roles an account can be created with. The API refuses it_admin and system_owner (D19),
// officer_assistant (seats come from Teams > assistants) and delegated_user (Teams > delegations).
const ROLES = [
  'president', 'executive_secretary', 'executive_treasurer',
  'departmental_director', 'zone_leader', 'district_pastor', 'associate_pastor',
];
// Every role can still be used to filter the list.
const FILTER_ROLES = [...ROLES, 'officer_assistant', 'delegated_user', 'system_owner', 'it_admin'];

/** Users admin: list/search/filter, detail with postings history + account actions. */
export default function AdminUsers() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [role, setRole] = useState('');
  const { data, isLoading, error, refetch } = useAdminUsers({ search, status: status || undefined, role: role || undefined });
  const [selected, setSelected] = useState<number | null>(null);
  const params = useLocalSearchParams<{ new?: string }>();
  const [creating, setCreating] = useState(params.new === '1');
  const [notice, setNotice] = useState<string | null>(null);
  // The temporary password (D76) is shown once, here, and then dropped.
  const [issued, setIssued] = useState<{ name: string; result: TemporaryPassword } | null>(null);

  return (
    <Screen>
      <View style={styles.header}>
        <Text style={[styles.title, { color: theme.text }]}>{t('admin.users_title')}</Text>
        {can('users.manage') ? <NeuButton title={t('admin.new_account')} onPress={() => setCreating(true)} /> : null}
      </View>
      <TextInput
        value={search}
        onChangeText={setSearch}
        placeholder={t('admin.search_users_placeholder')}
        placeholderTextColor={theme.textSoft}
        style={[styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}
        accessibilityLabel={t('admin.search_users_placeholder')}
      />
      <SegmentedControl
        options={[
          { value: '', label: t('common.all') },
          { value: 'approved', label: t('common.active') },
          { value: 'pending', label: t('common.pending') },
          { value: 'deactivated', label: t('common.retired') },
        ]}
        value={status}
        onChange={setStatus}
      />
      <NeuSelect
        label={t('common.role')}
        value={role}
        options={[{ value: '', label: t('common.all') }, ...FILTER_ROLES.map((r) => ({ value: r, label: terms.role(r) }))]}
        onChange={setRole}
      />
      <View style={{ height: 10 }} />

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <SkeletonBlock lines={5} /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? <ErrorState message={error.message} onRetry={() => void refetch()} /> : null}
      {!isLoading && !error && (data?.data ?? []).length === 0 ? <EmptyState title={t('admin.no_users_match')} /> : null}
      {notice ? <Text style={styles.notice}>{notice}</Text> : null}

      {(data?.data ?? []).map((u) => (
        <Pressable key={u.id} onPress={() => setSelected(u.id)} accessibilityRole="button">
          <GlassCard style={styles.row}>
            <View style={{ flex: 1 }}>
              <Text style={[styles.name, { color: theme.text }]}>{u.name}</Text>
              <Text style={[styles.meta, { color: theme.textSoft }]}>{u.roles.join(', ') || '—'}{u.district ? ` · ${u.district}` : ''}</Text>
            </View>
            <Text style={[styles.state, u.status !== 'approved' && styles.inactive]}>{t(`status.${u.status}`, u.status)}</Text>
          </GlassCard>
        </Pressable>
      ))}

      <UserDetail id={selected} onClose={() => setSelected(null)} onNotice={setNotice} onIssued={(name, result) => setIssued({ name, result })} />
      <CreateAccount visible={creating} onClose={() => setCreating(false)} onCreated={(name, result) => { setCreating(false); setIssued({ name, result }); }} />
      <TemporaryPasswordModal issued={issued} onClose={() => setIssued(null)} />
    </Screen>
  );
}

function UserDetail({ id, onClose, onNotice, onIssued }: { id: number | null; onClose: () => void; onNotice: (m: string) => void; onIssued: (name: string, r: TemporaryPassword) => void }) {
  const { can } = useAuth();
  const { t, i18n } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const { data: user } = useAdminUser(id);
  const [chosenPw, setChosenPw] = useState('');
  const zones = useOrgDirectory().data ?? [];
  const actions = useUserAction();
  const [districtId, setDistrictId] = useState<number | undefined>();
  const [churchId, setChurchId] = useState<number | undefined>();
  const [position, setPosition] = useState('district_pastor');
  const { data: districtChurches } = useChurches(position === 'associate_pastor' ? districtId : undefined, { activeOnly: true });
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [err, setErr] = useState<string | null>(null);
  const [errAt, setErrAt] = useState<string | null>(null);
  const [editing, setEditing] = useState(false);

  const districts = zones.flatMap((z) => z.districts);
  const run = (p: Promise<unknown>, msg: string) => {
    setErr(null);
    setErrAt(null);
    p.then(() => onNotice(msg)).catch((e) => { setErr(failText(t, e)); setErrAt(errorField(e)); });
  };
  /** The label of the field the API named in a refusal is shown in the danger colour. */
  const hot = (...fields: string[]) => (errAt !== null && fields.includes(errAt) ? { color: theme.danger } : null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <Modal visible={id !== null} title={user?.name ?? t('admin.user')} onClose={onClose}>
      {user ? (
        <>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{user.email}{user.phone ? ` · ${user.phone}` : ''}</Text>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.roles_line', { roles: user.roles.join(', ') || '—' })}</Text>
          {user.departments?.length ? <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.departments_line', { list: user.departments.map((d) => terms.department(d.key, d.name)).join(', ') })}</Text> : null}
          {user.password_temporary_until ? (
            <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.password_temporary_until', { date: formatDateTime(user.password_temporary_until, i18n.language) })}</Text>
          ) : null}
          <Text style={[styles.section, { color: theme.text }]}>{t('admin.postings')}</Text>
          {(user.postings ?? []).map((p) => (
            <Text key={p.id} style={[styles.meta, { color: theme.textSoft }]}>
              {p.district ?? '—'}{p.church ? ` · ${p.church}` : ''} · {p.position} · {t(`status.${p.status}`, p.status)} {p.starts_on ? `(${p.starts_on}${p.ends_on ? ` → ${p.ends_on}` : ''})` : ''}
            </Text>
          ))}
          {editing ? (
            <>
              <TextInput value={name} onChangeText={setName} placeholder={t('common.name')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('common.name')} />
              <TextInput value={email} onChangeText={setEmail} placeholder={t('common.email')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="none" accessibilityLabel={t('common.email')} />
              <NeuButton title={t('admin.save_details')} onPress={() => run(actions.update.mutateAsync({ id: user.id, name, email }), t('common.saved'))} />
            </>
          ) : null}
          {can('users.manage') ? (
            <>
              <Text style={[styles.section, { color: theme.text }, hot('district_id', 'zone_id', 'position')]}>{t('admin.change_posting')}</Text>
              <SegmentedControl
                options={[{ value: 'district_pastor', label: t('auth.position_district_pastor') }, { value: 'associate_pastor', label: t('auth.position_associate') }]}
                value={position}
                onChange={setPosition}
              />
              <View style={{ height: 8 }} />
              <View style={styles.pickRow}>
                {districts.slice(0, 40).map((d) => (
                  <Pressable key={d.id} onPress={() => setDistrictId(d.id)} style={[styles.chip, { borderColor: theme.glassBorder }, districtId === d.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: districtId === d.id }}>
                    <Text style={[styles.chipText, { color: theme.textSoft }, districtId === d.id && styles.chipTextOn]}>{d.name}</Text>
                  </Pressable>
                ))}
              </View>
              {position === 'associate_pastor' && districtId ? (
                <>
                  <Text style={[styles.meta, { color: theme.textSoft, marginTop: 6 }, hot('church_id')]}>{t('admin.attached_church_hint')}</Text>
                  <View style={styles.pickRow}>
                    {(districtChurches ?? []).map((c) => (
                      <Pressable key={c.id} onPress={() => setChurchId(churchId === c.id ? undefined : c.id)} style={[styles.chip, { borderColor: theme.glassBorder }, churchId === c.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: churchId === c.id }}>
                        <Text style={[styles.chipText, { color: theme.textSoft }, churchId === c.id && styles.chipTextOn]}>{c.name}</Text>
                      </Pressable>
                    ))}
                  </View>
                </>
              ) : null}
              <View style={styles.btnRow}>
                <NeuButton title={t('admin.move_posting')} disabled={!districtId} onPress={() => run(actions.posting.mutateAsync({ id: user.id, district_id: districtId!, position, church_id: position === 'associate_pastor' ? churchId ?? null : null }), t('admin.posting_moved'))} />
                <NeuButton title={t('admin.edit_details')} onPress={() => { setEditing(true); setName(user.name); setEmail(user.email); }} />
              </View>
              <View style={styles.btnRow}>
                {user.status === 'approved'
                  ? <NeuButton title={t('admin.deactivate')} onPress={() => run(actions.act.mutateAsync({ id: user.id, action: 'deactivate' }), t('admin.deactivated_done'))} />
                  : <NeuButton title={t('admin.reactivate')} onPress={() => run(actions.act.mutateAsync({ id: user.id, action: 'reactivate' }), t('admin.reactivated_done'))} />}
              </View>
            </>
          ) : null}
          {can('users.manage') ? (
            <>
              <Text style={[styles.section, { color: theme.text }]}>{t('admin.reset_password')}</Text>
              <NeuInput
                label={t('admin.reset_password_optional')}
                value={chosenPw}
                onChangeText={setChosenPw}
                autoCapitalize="none"
                autoCorrect={false}
                error={passwordErrorText(chosenPw, t)}
                hint={passwordRuleText(t)}
              />
              <NeuButton
                title={t('admin.reset_password')}
                disabled={actions.resetPassword.isPending || (chosenPw !== '' && !isValidPassword(chosenPw))}
                onPress={() => {
                  setErr(null);
                  actions.resetPassword.mutateAsync({ id: user.id, password: chosenPw || undefined })
                    .then((r) => { setChosenPw(''); onIssued(user.name, r); })
                    .catch((e) => setErr(e instanceof Error ? e.message : t('common.failed')));
                }}
              />
            </>
          ) : null}
          {err ? <Text accessibilityRole="alert" style={styles.error}>{err}</Text> : null}
        </>
      ) : (
        <SkeletonBlock lines={4} />
      )}
    </Modal>
  );
}

/** A retired district, church or zone is worded as a sentence; any other failure shows the message it came with. */
function failText(t: (key: string) => string, e: unknown): string {
  const key = retiredErrorKey(e);
  return key ? t(key) : e instanceof Error ? e.message : t('common.failed');
}

function CreateAccount({ visible, onClose, onCreated }: { visible: boolean; onClose: () => void; onCreated: (name: string, r: TemporaryPassword) => void }) {
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const actions = useUserAction();
  const zones = useOrgDirectory().data ?? [];
  const { data: departments } = useDepartments();
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', role: 'departmental_director', department_id: 0, district_id: 0, zone_id: 0, position: 'district_pastor', church_id: 0, zone_leader: false });
  const { data: createChurches } = useChurches(form.role === 'associate_pastor' && form.district_id ? form.district_id : undefined, { activeOnly: true });
  const [err, setErr] = useState<string | null>(null);
  const [errAt, setErrAt] = useState<string | null>(null);
  const hot = (...fields: string[]) => (errAt !== null && fields.includes(errAt) ? { color: theme.danger } : null);
  const set = (k: string, v: string | number | boolean) => setForm((f) => ({ ...f, [k]: v }));
  const districts = zones.flatMap((z) => z.districts);

  const submit = () => {
    setErr(null);
    setErrAt(null);
    actions.create.mutateAsync({
      name: form.name, email: form.email, phone: form.phone || null, role: form.role,
      department_id: form.department_id || undefined,
      district_id: form.district_id || undefined,
      zone_id: form.zone_id || undefined,
      position: form.position,
      church_id: form.role === 'associate_pastor' && form.church_id ? form.church_id : undefined,
      zone_leader: form.role === 'district_pastor' && form.zone_leader ? true : undefined,
      password: form.password || undefined,
    }).then((r) => onCreated(form.name, r)).catch((e) => { setErr(failText(t, e)); setErrAt(errorField(e)); });
  };

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];
  const chip = (on: boolean) => [styles.chip, { borderColor: theme.glassBorder }, on && styles.chipOn];
  const chipText = (on: boolean) => [styles.chipText, { color: theme.textSoft }, on && styles.chipTextOn];

  return (
    <Modal visible={visible} title={t('admin.create_account')} onClose={onClose}>
      <TextInput value={form.name} onChangeText={(v) => set('name', v)} placeholder={t('common.full_name')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('common.full_name')} />
      <TextInput value={form.email} onChangeText={(v) => set('email', v)} placeholder={t('common.email')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="none" accessibilityLabel={t('common.email')} />
      <TextInput value={form.phone} onChangeText={(v) => set('phone', v)} placeholder={t('common.phone')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('common.phone')} />
      <NeuInput
        label={t('admin.password_hint')}
        value={form.password}
        onChangeText={(v) => set('password', v)}
        autoCapitalize="none"
        autoCorrect={false}
        error={passwordErrorText(form.password, t)}
        hint={passwordRuleText(t)}
      />
      <Text style={[styles.section, { color: theme.text }]}>{t('common.role')}</Text>
      <View style={styles.pickRow}>
        {ROLES.map((r) => (
          <Pressable key={r} onPress={() => set('role', r)} style={chip(form.role === r)} accessibilityRole="button" accessibilityState={{ selected: form.role === r }}>
            <Text style={chipText(form.role === r)}>{terms.role(r)}</Text>
          </Pressable>
        ))}
      </View>
      {form.role === 'departmental_director' ? (
        <>
          <Text style={[styles.section, { color: theme.text }, hot('department_id')]}>{t('common.department')}</Text>
          <View style={styles.pickRow}>
            {(departments ?? []).map((d) => (
              <Pressable key={d.id} onPress={() => set('department_id', d.id)} style={chip(form.department_id === d.id)} accessibilityRole="button" accessibilityState={{ selected: form.department_id === d.id }}>
                <Text style={chipText(form.department_id === d.id)}>{terms.department(d.key, d.name)}</Text>
              </Pressable>
            ))}
          </View>
        </>
      ) : null}
      {['district_pastor', 'associate_pastor'].includes(form.role) ? (
        <>
          <Text style={[styles.section, { color: theme.text }, hot('district_id')]}>{terms.level('district')}</Text>
          <View style={styles.pickRow}>
            {districts.map((d) => (
              <Pressable key={d.id} onPress={() => { set('district_id', d.id); set('church_id', 0); set('zone_leader', false); }} style={chip(form.district_id === d.id)} accessibilityRole="button" accessibilityState={{ selected: form.district_id === d.id }}>
                <Text style={chipText(form.district_id === d.id)}>{d.name}</Text>
              </Pressable>
            ))}
          </View>
          {form.role === 'district_pastor' && form.district_id ? (
            <>
              <Text style={[styles.section, { color: theme.text }]}>
                {(() => {
                  const zone = zones.find((z) => z.districts.some((d) => d.id === form.district_id));
                  return zone?.type === 'station'
                    ? t('admin.also_station_director', { zone: zone?.name ?? '' })
                    : t('admin.also_zone_leader', { zone: zone?.name ?? '' });
                })()}
              </Text>
              <View style={styles.pickRow}>
                {([['yes', true], ['no', false]] as const).map(([key, val]) => (
                  <Pressable key={key} onPress={() => set('zone_leader', val)} style={chip(form.zone_leader === val)} accessibilityRole="button" accessibilityState={{ selected: form.zone_leader === val }}>
                    <Text style={chipText(form.zone_leader === val)}>{t(`common.${key}`)}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          ) : null}
          {form.role === 'associate_pastor' && form.district_id ? (
            <>
              <Text style={[styles.section, { color: theme.text }, hot('church_id')]}>{t('admin.attached_church_hint')}</Text>
              <View style={styles.pickRow}>
                {(createChurches ?? []).map((c) => (
                  <Pressable key={c.id} onPress={() => set('church_id', form.church_id === c.id ? 0 : c.id)} style={chip(form.church_id === c.id)} accessibilityRole="button" accessibilityState={{ selected: form.church_id === c.id }}>
                    <Text style={chipText(form.church_id === c.id)}>{c.name}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          ) : null}
        </>
      ) : null}
      {form.role === 'zone_leader' ? (
        <>
          <Text style={[styles.section, { color: theme.text }, hot('zone_id')]}>{terms.level('zone')}</Text>
          <View style={styles.pickRow}>
            {zones.map((z) => (
              <Pressable key={z.id} onPress={() => { set('zone_id', z.id); set('district_id', 0); }} style={chip(form.zone_id === z.id)} accessibilityRole="button" accessibilityState={{ selected: form.zone_id === z.id }}>
                <Text style={chipText(form.zone_id === z.id)}>{z.name}</Text>
              </Pressable>
            ))}
          </View>
          {form.zone_id ? (
            <>
              <Text style={[styles.section, { color: theme.text }, hot('district_id')]}>{t('admin.zone_leader_own_district')}</Text>
              <View style={styles.pickRow}>
                {(zones.find((z) => z.id === form.zone_id)?.districts ?? []).map((d) => (
                  <Pressable key={d.id} onPress={() => set('district_id', form.district_id === d.id ? 0 : d.id)} style={chip(form.district_id === d.id)} accessibilityRole="button" accessibilityState={{ selected: form.district_id === d.id }}>
                    <Text style={chipText(form.district_id === d.id)}>{d.name}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          ) : null}
        </>
      ) : null}
      {err ? <Text accessibilityRole="alert" style={styles.error}>{err}</Text> : null}
      <View style={{ height: 12 }} />
      <NeuButton title={actions.create.isPending ? t('common.creating') : t('common.create')} disabled={!form.name || !form.email || actions.create.isPending || (form.password !== '' && !isValidPassword(form.password))} onPress={submit} />
    </Modal>
  );
}

/** Shows the temporary password once (D76) with a copy button and its expiry. */
function TemporaryPasswordModal({ issued, onClose }: { issued: { name: string; result: TemporaryPassword } | null; onClose: () => void }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const [copied, setCopied] = useState<boolean | null>(null);
  const close = () => { setCopied(null); onClose(); };
  return (
    <Modal visible={issued !== null} title={t('admin.temp_password_title')} onClose={close}>
      {issued ? (
        <>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.temp_password_for_name', { name: issued.name })}</Text>
          <Text selectable style={[styles.tempPw, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]} accessibilityLabel={t('admin.temp_password_title')}>
            {issued.result.temporary_password}
          </Text>
          <Text style={[styles.meta, { color: theme.textSoft }]}>
            {t('admin.temp_password_expires', { date: formatDateTime(issued.result.temporary_password_expires_at, i18n.language) })}
          </Text>
          <Text style={[styles.meta, { color: theme.text, marginTop: 8 }]}>{t('admin.temp_password_tell')}</Text>
          <Text style={[styles.meta, { color: theme.textSoft, marginTop: 4 }]}>{t('admin.temp_password_once')}</Text>
          <View style={styles.btnRow}>
            <NeuButton title={copied ? t('admin.temp_password_copied') : t('admin.temp_password_copy')} onPress={() => void copyText(issued.result.temporary_password).then(setCopied)} />
            <NeuButton title={t('common.close')} variant="secondary" onPress={close} />
          </View>
          {copied === false ? <Text style={styles.error}>{t('admin.temp_password_copy_failed')}</Text> : null}
        </>
      ) : null}
    </Modal>
  );
}

const styles = StyleSheet.create({
  tempPw: { fontSize: FontSize.lg, fontWeight: '800', letterSpacing: 1, borderWidth: 1, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 12, marginVertical: 10, textAlign: 'center' },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  title: { fontSize: FontSize.xl, fontWeight: '800' },
  input: {
    borderWidth: 1, borderRadius: 12, paddingHorizontal: 12,
    paddingVertical: 10, marginBottom: 8,
  },
  row: { flexDirection: 'row', alignItems: 'center', marginBottom: 8 },
  name: { fontWeight: '700' },
  meta: { fontSize: FontSize.sm, marginTop: 2 },
  state: { color: Colors.teal, fontWeight: '700', fontSize: FontSize.sm },
  inactive: { color: Colors.danger },
  section: { fontWeight: '800', marginTop: 14, marginBottom: 6 },
  pickRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, },
  chipOn: { backgroundColor: Colors.navy },
  chipText: { fontSize: FontSize.xs, fontWeight: '600' },
  chipTextOn: { color: Colors.white },
  btnRow: { flexDirection: 'row', gap: 10, marginTop: 12 },
  error: { color: Colors.danger, marginTop: 8 },
  notice: { color: Colors.teal, fontWeight: '700', marginBottom: 8 },
});
