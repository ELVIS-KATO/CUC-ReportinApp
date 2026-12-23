import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../constants/theme';
import { useAdminUser, useAdminUsers, useDepartments, useOrgDirectory, useUserAction } from '../../../features/admin/api';
import { useChurches } from '../../../features/churches/api';
import { ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

const ROLES = [
  // it_admin and system_owner are not created here (it_admins.manage, D19).
  'president', 'executive_secretary', 'executive_treasurer',
  'officer_assistant', 'departmental_director', 'zone_leader', 'district_pastor', 'associate_pastor',
];

/** Users admin: list/search/filter, detail with postings history + account actions. */
export default function AdminUsers() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const { data, isLoading, error, refetch } = useAdminUsers({ search, status: status || undefined });
  const [selected, setSelected] = useState<number | null>(null);
  const params = useLocalSearchParams<{ new?: string }>();
  const [creating, setCreating] = useState(params.new === '1');
  const [notice, setNotice] = useState<string | null>(null);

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

      <UserDetail id={selected} onClose={() => setSelected(null)} onNotice={setNotice} />
      <CreateAccount visible={creating} onClose={() => setCreating(false)} onCreated={(pw) => { setCreating(false); setNotice(t('admin.account_created_pw', { pw })); }} />
    </Screen>
  );
}

function UserDetail({ id, onClose, onNotice }: { id: number | null; onClose: () => void; onNotice: (m: string) => void }) {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data: user } = useAdminUser(id);
  const zones = useOrgDirectory().data ?? [];
  const actions = useUserAction();
  const [districtId, setDistrictId] = useState<number | undefined>();
  const [churchId, setChurchId] = useState<number | undefined>();
  const [position, setPosition] = useState('district_pastor');
  const { data: districtChurches } = useChurches(position === 'associate_pastor' ? districtId : undefined);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [err, setErr] = useState<string | null>(null);
  const [editing, setEditing] = useState(false);

  const districts = zones.flatMap((z) => z.districts);
  const run = (p: Promise<unknown>, msg: string) => {
    setErr(null);
    p.then(() => onNotice(msg)).catch((e) => setErr(e instanceof Error ? e.message : t('common.failed')));
  };

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <Modal visible={id !== null} title={user?.name ?? t('admin.user')} onClose={onClose}>
      {user ? (
        <>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{user.email}{user.phone ? ` · ${user.phone}` : ''}</Text>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.roles_line', { roles: user.roles.join(', ') || '—' })}</Text>
          {user.departments?.length ? <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.departments_line', { list: user.departments.map((d) => d.name).join(', ') })}</Text> : null}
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
              <Text style={[styles.section, { color: theme.text }]}>{t('admin.change_posting')}</Text>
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
                  <Text style={[styles.meta, { color: theme.textSoft, marginTop: 6 }]}>{t('admin.attached_church_hint')}</Text>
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
            <View style={styles.btnRow}>
              <NeuButton title={t('admin.reset_password')} onPress={() =>
                run(actions.resetPassword.mutateAsync(user.id).then((r) => onNotice(t('admin.temp_password_for', { name: user.name, pw: r.temporary_password })) as unknown as void), '')} />
            </View>
          ) : null}
          {err ? <Text style={styles.error}>{err}</Text> : null}
        </>
      ) : (
        <SkeletonBlock lines={4} />
      )}
    </Modal>
  );
}

function CreateAccount({ visible, onClose, onCreated }: { visible: boolean; onClose: () => void; onCreated: (pw: string) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const actions = useUserAction();
  const zones = useOrgDirectory().data ?? [];
  const { data: departments } = useDepartments();
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', role: 'departmental_director', department_id: 0, district_id: 0, zone_id: 0, position: 'district_pastor', church_id: 0, zone_leader: false });
  const { data: createChurches } = useChurches(form.role === 'associate_pastor' && form.district_id ? form.district_id : undefined);
  const [err, setErr] = useState<string | null>(null);
  const set = (k: string, v: string | number | boolean) => setForm((f) => ({ ...f, [k]: v }));
  const districts = zones.flatMap((z) => z.districts);

  const submit = () => {
    setErr(null);
    actions.create.mutateAsync({
      name: form.name, email: form.email, phone: form.phone || null, role: form.role,
      department_id: form.department_id || undefined,
      district_id: form.district_id || undefined,
      zone_id: form.zone_id || undefined,
      position: form.position,
      church_id: form.role === 'associate_pastor' && form.church_id ? form.church_id : undefined,
      zone_leader: form.role === 'district_pastor' && form.zone_leader ? true : undefined,
      password: form.password || undefined,
    }).then((r) => onCreated(r.temporary_password)).catch((e) => setErr(e.message));
  };

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];
  const chip = (on: boolean) => [styles.chip, { borderColor: theme.glassBorder }, on && styles.chipOn];
  const chipText = (on: boolean) => [styles.chipText, { color: theme.textSoft }, on && styles.chipTextOn];

  return (
    <Modal visible={visible} title={t('admin.create_account')} onClose={onClose}>
      <TextInput value={form.name} onChangeText={(v) => set('name', v)} placeholder={t('common.full_name')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('common.full_name')} />
      <TextInput value={form.email} onChangeText={(v) => set('email', v)} placeholder={t('common.email')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="none" accessibilityLabel={t('common.email')} />
      <TextInput value={form.phone} onChangeText={(v) => set('phone', v)} placeholder={t('common.phone')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('common.phone')} />
      <TextInput value={form.password} onChangeText={(v) => set('password', v)} placeholder={t('admin.password_hint')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="none" secureTextEntry accessibilityLabel={t('admin.password_hint')} />
      <Text style={[styles.section, { color: theme.text }]}>{t('common.role')}</Text>
      <View style={styles.pickRow}>
        {ROLES.map((r) => (
          <Pressable key={r} onPress={() => set('role', r)} style={chip(form.role === r)} accessibilityRole="button" accessibilityState={{ selected: form.role === r }}>
            <Text style={chipText(form.role === r)}>{t(`roles.${r}`, r.replace(/_/g, ' '))}</Text>
          </Pressable>
        ))}
      </View>
      {form.role === 'departmental_director' ? (
        <>
          <Text style={[styles.section, { color: theme.text }]}>{t('common.department')}</Text>
          <View style={styles.pickRow}>
            {(departments ?? []).map((d) => (
              <Pressable key={d.id} onPress={() => set('department_id', d.id)} style={chip(form.department_id === d.id)} accessibilityRole="button" accessibilityState={{ selected: form.department_id === d.id }}>
                <Text style={chipText(form.department_id === d.id)}>{d.name}</Text>
              </Pressable>
            ))}
          </View>
        </>
      ) : null}
      {['district_pastor', 'associate_pastor'].includes(form.role) ? (
        <>
          <Text style={[styles.section, { color: theme.text }]}>{t('common.district')}</Text>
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
              <Text style={[styles.section, { color: theme.text }]}>{t('admin.attached_church_hint')}</Text>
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
          <Text style={[styles.section, { color: theme.text }]}>{t('common.zone')}</Text>
          <View style={styles.pickRow}>
            {zones.map((z) => (
              <Pressable key={z.id} onPress={() => { set('zone_id', z.id); set('district_id', 0); }} style={chip(form.zone_id === z.id)} accessibilityRole="button" accessibilityState={{ selected: form.zone_id === z.id }}>
                <Text style={chipText(form.zone_id === z.id)}>{z.name}</Text>
              </Pressable>
            ))}
          </View>
          {form.zone_id ? (
            <>
              <Text style={[styles.section, { color: theme.text }]}>{t('admin.zone_leader_own_district')}</Text>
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
      {err ? <Text style={styles.error}>{err}</Text> : null}
      <View style={{ height: 12 }} />
      <NeuButton title={actions.create.isPending ? t('common.creating') : t('common.create')} disabled={!form.name || !form.email || actions.create.isPending} onPress={submit} />
    </Modal>
  );
}

const styles = StyleSheet.create({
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
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, minHeight: 32 },
  chipOn: { backgroundColor: Colors.navy },
  chipText: { fontSize: FontSize.xs, fontWeight: '600' },
  chipTextOn: { color: Colors.white },
  btnRow: { flexDirection: 'row', gap: 10, marginTop: 12 },
  error: { color: Colors.danger, marginTop: 8 },
  notice: { color: Colors.teal, fontWeight: '700', marginBottom: 8 },
});
