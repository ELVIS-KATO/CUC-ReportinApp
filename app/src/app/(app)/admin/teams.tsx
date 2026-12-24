import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../constants/theme';
import {
  useAdminMutation, useAllAdminUsers, useAssistants, useDelegations, useDepartmentMembers, useDepartments,
  useOrgDirectory, useZoneLeaders,
} from '../../../features/admin/api';
import { UserPicker, type PickedUser } from '../../../features/admin/UserPicker';
import { api, ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { SkeletonBlock } from '../../../ui/states';
import { errorField, retiredErrorKey } from '../../../features/structure/model';

type DelegationInput = { user_id: number; requested_by: number; scope_type: 'district'; scope_id: number; form_key?: string; expires_on: string };

const DELEGATION_ERRORS = ['delegation_to_self', 'it_admin_role_conflict', 'user_not_approved', 'district_required', 'unknown_form', 'requested_by_not_officer'];

/** Server error code -> translated message; anything else keeps the server text. */
export function delegationError(e: unknown, t: (k: string) => string): string {
  const code = e instanceof ApiError ? e.code : undefined;
  if (code && DELEGATION_ERRORS.includes(code)) return t(`admin.delegation_error.${code}`);
  return e instanceof Error ? e.message : String(e);
}

export default function AdminTeams() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const TABS = [
    { value: 'departments', label: t('admin.departments') },
    { value: 'zones', label: t('admin.zone_leaders') },
    { value: 'assistants', label: t('admin.assistants') },
    { value: 'delegations', label: t('admin.delegations') },
  ];
  const tabs = TABS.filter((tb) =>
    tb.value === 'departments' ? can('departments.manage')
      : tb.value === 'delegations' ? can('delegations.manage')
        : can('users.manage'));
  const params = useLocalSearchParams<{ tab?: string }>();
  const [tab, setTab] = useState(() =>
    tabs.some((tb) => tb.value === params.tab) ? (params.tab as string) : (tabs[0]?.value ?? 'departments'));

  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('admin.teams_title')}</Text>
      <SegmentedControl options={tabs} value={tab} onChange={setTab} />
      <View style={{ height: 12 }} />
      {tab === 'departments' ? <DepartmentsTab /> : null}
      {tab === 'zones' ? <ZoneLeadersTab /> : null}
      {tab === 'assistants' ? <AssistantsTab /> : null}
      {tab === 'delegations' ? <DelegationsTab /> : null}
    </Screen>
  );
}

function DepartmentsTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useDepartments();
  const [membersOf, setMembersOf] = useState<number | null>(null);
  const { data: members } = useDepartmentMembers(membersOf);
  const [key, setKey] = useState('');
  const [name, setName] = useState('');
  const [userId, setUserId] = useState('');
  const create = useAdminMutation((b: { key: string; name: string }) => api('admin/departments', { method: 'POST', body: b }), ['admin-departments']);
  const addMember = useAdminMutation((b: { id: number; user_id: number }) => api(`admin/departments/${b.id}/members`, { method: 'POST', body: { user_id: b.user_id } }), ['admin-dept-members']);
  const removeMember = useAdminMutation((b: { id: number; user_id: number }) => api(`admin/departments/${b.id}/members/${b.user_id}`, { method: 'DELETE' }), ['admin-dept-members']);
  const [err, setErr] = useState<string | null>(null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      <View style={styles.inline}>
        <TextInput value={key} onChangeText={setKey} placeholder={t('admin.key_placeholder')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} autoCapitalize="none" accessibilityLabel={t('admin.key_placeholder')} />
        <TextInput value={name} onChangeText={setName} placeholder={t('common.name')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 2 }]} accessibilityLabel={t('common.name')} />
        <NeuButton title={t('common.add')} onPress={() => { setErr(null); create.mutateAsync({ key, name }).then(() => { setKey(''); setName(''); }).catch((e) => setErr(e.message)); }} />
      </View>
      {err ? <Text style={styles.error}>{err}</Text> : null}
      {isLoading ? <SkeletonBlock lines={4} /> : null}
      {(data ?? []).map((d) => (
        <Pressable key={d.id} onPress={() => setMembersOf(d.id)} accessibilityRole="button">
          <GlassCard style={styles.row}>
            <Text style={[styles.name, { color: theme.text }]}>{d.name}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>{d.key} · {t('admin.members_count', { count: d.members })}</Text>
          </GlassCard>
        </Pressable>
      ))}
      <Modal visible={membersOf !== null} title={t('admin.members')} onClose={() => setMembersOf(null)}>
        <View style={styles.inline}>
          <TextInput value={userId} onChangeText={setUserId} placeholder={t('admin.user_id')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} keyboardType="number-pad" accessibilityLabel={t('admin.user_id')} />
          <NeuButton title={t('admin.add_member')} onPress={() => membersOf && userId && addMember.mutateAsync({ id: membersOf, user_id: Number(userId) }).then(() => setUserId('')).catch((e) => setErr(e.message))} />
        </View>
        {(members ?? []).map((m) => (
          <View key={m.id} style={styles.memberRow}>
            <Text style={[styles.name, { color: theme.text }]}>{m.name}</Text>
            <Pressable onPress={() => membersOf && removeMember.mutateAsync({ id: membersOf, user_id: m.user_id })} accessibilityRole="button" accessibilityLabel={t('common.remove')}>
              <Text style={styles.error}>{t('common.remove')}</Text>
            </Pressable>
          </View>
        ))}
      </Modal>
    </>
  );
}

function ZoneLeadersTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useZoneLeaders();
  const zones = useOrgDirectory().data ?? [];
  const [zoneId, setZoneId] = useState(0);
  const [userId, setUserId] = useState('');
  const [districtId, setDistrictId] = useState(0);
  const assign = useAdminMutation((b: { zone_id: number; user_id: number; district_id?: number; acknowledge_warnings?: boolean }) => api('admin/zone-leaders', { method: 'POST', body: b }), ['admin-zone-leaders']);
  const end = useAdminMutation((id: number) => api(`admin/zone-leaders/${id}/end`, { method: 'POST' }), ['admin-zone-leaders']);
  const [err, setErr] = useState<string | null>(null);
  const [errAt, setErrAt] = useState<string | null>(null);
  const hot = (...fields: string[]) => (errAt !== null && fields.includes(errAt) ? { color: theme.danger } : null);
  // 409 posting_warnings: show the warnings, assign only after the admin confirms.
  const [warn, setWarn] = useState<{ codes: string[]; body: { zone_id: number; user_id: number; district_id?: number } } | null>(null);

  const doAssign = (body: { zone_id: number; user_id: number; district_id?: number }, acknowledge: boolean) => {
    setErr(null);
    setErrAt(null);
    assign.mutateAsync(acknowledge ? { ...body, acknowledge_warnings: true } : body)
      .then(() => { setUserId(''); setDistrictId(0); setWarn(null); })
      .catch((e) => {
        if (e instanceof ApiError && e.status === 409 && e.code === 'posting_warnings') {
          setWarn({ codes: (e.details as { warnings?: string[] } | undefined)?.warnings ?? [], body });
        } else {
          setWarn(null);
          const retired = retiredErrorKey(e);
          setErr(retired ? t(retired) : e.message);
          setErrAt(retired ? errorField(e) : null);
        }
      });
  };

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      <Modal visible={warn !== null} title={t('admin.posting_warnings_title')} onClose={() => setWarn(null)}>
        {(warn?.codes ?? []).map((c) => (
          <Text key={c} style={[styles.meta, { color: theme.text, marginBottom: 6 }]}>• {t(`admin.posting_warning.${c}`, c.replace(/_/g, ' '))}</Text>
        ))}
        <NeuButton title={t('admin.posting_confirm_anyway')} onPress={() => warn && doAssign(warn.body, true)} />
      </Modal>
      <Text style={[styles.section, { color: theme.text }, hot('zone_id')]}>{t('admin.assign_zone_leader')}</Text>
      <View style={styles.chips}>
        {zones.map((z) => (
          <Pressable key={z.id} onPress={() => setZoneId(z.id)} style={[styles.chip, { borderColor: theme.glassBorder }, zoneId === z.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: zoneId === z.id }}>
            <Text style={[styles.chipText, { color: theme.textSoft }, zoneId === z.id && styles.chipTextOn]}>{z.name}</Text>
          </Pressable>
        ))}
      </View>
      {zoneId ? (
        <>
          <Text style={[styles.meta, { color: theme.textSoft, marginTop: 8 }, hot('district_id')]}>{t('admin.zone_leader_district_optional')}</Text>
          <View style={styles.chips}>
            {(zones.find((z) => z.id === zoneId)?.districts ?? []).map((d) => (
              <Pressable key={d.id} onPress={() => setDistrictId(districtId === d.id ? 0 : d.id)} style={[styles.chip, { borderColor: theme.glassBorder }, districtId === d.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: districtId === d.id }}>
                <Text style={[styles.chipText, { color: theme.textSoft }, districtId === d.id && styles.chipTextOn]}>{d.name}</Text>
              </Pressable>
            ))}
          </View>
        </>
      ) : null}
      <View style={styles.inline}>
        <TextInput value={userId} onChangeText={setUserId} placeholder={t('admin.user_id')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} keyboardType="number-pad" accessibilityLabel={t('admin.user_id')} />
        <NeuButton title={t('common.assign')} disabled={!zoneId || !userId} onPress={() => doAssign({ zone_id: zoneId, user_id: Number(userId), district_id: districtId || undefined }, false)} />
      </View>
      {err ? <Text style={styles.error}>{err}</Text> : null}
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.current_past_leaders')}</Text>
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((l) => (
        <GlassCard key={l.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{l.user.name}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {l.zone.name} · {l.zone.type === 'station' ? t('admin.station_director') : t('admin.zone_leader_title')} · {l.starts_on ?? '—'}{l.ends_on ? ` → ${l.ends_on}` : ` ${t('admin.current_suffix')}`}
            </Text>
          </View>
          {!l.ends_on ? (
            <Pressable onPress={() => end.mutateAsync(l.id).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('common.end')}>
              <Text style={styles.error}>{t('common.end')}</Text>
            </Pressable>
          ) : null}
        </GlassCard>
      ))}
    </>
  );
}

function AssistantsTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useAssistants();
  const [userId, setUserId] = useState('');
  const [perms, setPerms] = useState<string[]>(['reports.view.all', 'reports.export']);
  const grantable = ['reports.view.all', 'reports.export'];
  const add = useAdminMutation((b: { user_id: number; permissions: string[] }) => api('admin/assistants', { method: 'POST', body: b }), ['admin-assistants']);
  const revoke = useAdminMutation((id: number) => api(`admin/assistants/${id}`, { method: 'DELETE' }), ['admin-assistants']);
  const [err, setErr] = useState<string | null>(null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.add_assistant')}</Text>
      <View style={styles.inline}>
        <TextInput value={userId} onChangeText={setUserId} placeholder={t('admin.user_id')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} keyboardType="number-pad" accessibilityLabel={t('admin.user_id')} />
        <NeuButton title={t('common.add')} disabled={!userId} onPress={() => { setErr(null); add.mutateAsync({ user_id: Number(userId), permissions: perms }).then(() => setUserId('')).catch((e) => setErr(e.message)); }} />
      </View>
      <View style={styles.chips}>
        {grantable.map((p) => (
          <Pressable key={p} onPress={() => setPerms((cur) => (cur.includes(p) ? cur.filter((x) => x !== p) : [...cur, p]))} style={[styles.chip, { borderColor: theme.glassBorder }, perms.includes(p) && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: perms.includes(p) }}>
            <Text style={[styles.chipText, { color: theme.textSoft }, perms.includes(p) && styles.chipTextOn]}>{p}</Text>
          </Pressable>
        ))}
      </View>
      {err ? <Text style={styles.error}>{err}</Text> : null}
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((a) => (
        <GlassCard key={a.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{a.assistant.name}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.via_officer', { name: a.officer.name })} · {a.permissions.join(', ')}</Text>
          </View>
          <Pressable onPress={() => revoke.mutateAsync(a.id).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('common.revoke')}>
            <Text style={styles.error}>{t('common.revoke')}</Text>
          </Pressable>
        </GlassCard>
      ))}
    </>
  );
}

function DelegationsTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useDelegations();
  const zones = useOrgDirectory().data ?? [];
  const districts = zones.flatMap((z) => z.districts);
  // Only approved (active) officers, every page of each role.
  const presidents = useAllAdminUsers({ role: 'president', status: 'approved' }).data ?? [];
  const secretaries = useAllAdminUsers({ role: 'executive_secretary', status: 'approved' }).data ?? [];
  const treasurers = useAllAdminUsers({ role: 'executive_treasurer', status: 'approved' }).data ?? [];
  const officers = [...presidents, ...secretaries, ...treasurers].filter((u, i, all) => u.status === 'approved' && all.findIndex((x) => x.id === u.id) === i);
  const [delegate, setDelegate] = useState<PickedUser | null>(null);
  const [requestedBy, setRequestedBy] = useState(0);
  const [scopeId, setScopeId] = useState(0);
  const [expires, setExpires] = useState('');
  const [formKey, setFormKey] = useState('');
  const create = useAdminMutation((b: DelegationInput) => api('admin/delegations', { method: 'POST', body: b }), ['admin-delegations']);
  const revoke = useAdminMutation((id: number) => api(`admin/delegations/${id}/revoke`, { method: 'POST' }), ['admin-delegations']);
  const [err, setErr] = useState<string | null>(null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];
  const expiresOk = /^\d{4}-\d{2}-\d{2}$/.test(expires) && expires > new Date().toISOString().slice(0, 10);

  return (
    <>
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.new_delegation')}</Text>
      <UserPicker label={t('admin.delegation_delegate')} value={delegate} onChange={setDelegate} />
      <Text style={[styles.meta, { color: theme.textSoft, marginTop: 8 }]}>{t('admin.delegation_requested_by')}</Text>
      <View style={styles.chips}>
        {officers.map((o) => (
          <Pressable key={o.id} onPress={() => setRequestedBy(o.id)} style={[styles.chip, { borderColor: theme.glassBorder }, requestedBy === o.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: requestedBy === o.id }}>
            <Text style={[styles.chipText, { color: theme.textSoft }, requestedBy === o.id && styles.chipTextOn]}>{o.name}</Text>
          </Pressable>
        ))}
      </View>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.delegation_district')}</Text>
      <View style={styles.chips}>
        {districts.map((o) => (
          <Pressable key={o.id} onPress={() => setScopeId(o.id)} style={[styles.chip, { borderColor: theme.glassBorder }, scopeId === o.id && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: scopeId === o.id }}>
            <Text style={[styles.chipText, { color: theme.textSoft }, scopeId === o.id && styles.chipTextOn]}>{o.name}</Text>
          </Pressable>
        ))}
      </View>
      <TextInput value={formKey} onChangeText={setFormKey} placeholder={t('admin.delegation_form_key')} placeholderTextColor={theme.textSoft} style={[inputStyle, { marginTop: 8 }]} autoCapitalize="none" accessibilityLabel={t('admin.delegation_form_key')} />
      <TextInput value={expires} onChangeText={setExpires} placeholder={t('admin.delegation_expires')} placeholderTextColor={theme.textSoft} style={[inputStyle, { marginTop: 8 }]} accessibilityLabel={t('admin.delegation_expires')} />
      <NeuButton title={t('common.grant')} disabled={!delegate || !requestedBy || !scopeId || !expiresOk} onPress={() => {
        setErr(null);
        create.mutateAsync({ user_id: delegate!.id, requested_by: requestedBy, scope_type: 'district', scope_id: scopeId, form_key: formKey || undefined, expires_on: expires })
          .then(() => { setDelegate(null); setFormKey(''); setExpires(''); setRequestedBy(0); setScopeId(0); }).catch((e) => setErr(delegationError(e, t)));
      }} />
      {err ? <Text style={styles.error}>{err}</Text> : null}
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.delegations')}</Text>
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((d) => (
        <GlassCard key={d.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{d.user.name}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {d.form?.key ?? t('admin.all_forms')} · {t(`common.${d.scope_type}`, d.scope_type)}{d.scope_id ? ` #${d.scope_id}` : ''}
              {d.expires_on ? ` · ${t('admin.expires_on', { date: d.expires_on })}` : ''}
              {d.revoked ? ` · ${t('admin.revoked')}` : d.live ? ` · ${t('admin.live')}` : ` · ${t('admin.expired')}`}
            </Text>
          </View>
          {d.live ? (
            <Pressable onPress={() => revoke.mutateAsync(d.id).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('common.revoke')}>
              <Text style={styles.error}>{t('common.revoke')}</Text>
            </Pressable>
          ) : null}
        </GlassCard>
      ))}
    </>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: FontSize.xl, fontWeight: '800', marginBottom: 10 },
  section: { fontWeight: '800', marginTop: 12, marginBottom: 6 },
  inline: { flexDirection: 'row', gap: 8, alignItems: 'center', marginBottom: 8 },
  input: {
    borderWidth: 1, borderRadius: 12, paddingHorizontal: 12,
    paddingVertical: 10,
  },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 8 },
  chip: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, },
  chipOn: { backgroundColor: Colors.navy },
  chipText: { fontSize: FontSize.xs, fontWeight: '600' },
  chipTextOn: { color: Colors.white },
  row: { marginBottom: 8, flexDirection: 'row', alignItems: 'center' },
  memberRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8 },
  name: { fontWeight: '700' },
  meta: { fontSize: FontSize.sm, marginTop: 2 },
  error: { color: Colors.danger },
});
