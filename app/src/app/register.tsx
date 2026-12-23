import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Radius } from '../constants/theme';
import { api, ApiError } from '../lib/api';
import { useTerms } from '../i18n/useTerms';
import { isValidPassword, passwordErrorText, passwordRuleText } from '../lib/passwordRule';
import { useTheme } from '../lib/theme';
import { GlassCard } from '../ui/GlassCard';
import { NeuButton } from '../ui/NeuButton';
import { NeuInput } from '../ui/NeuInput';
import { Screen } from '../ui/Screen';

type District = { id: number; name: string };
type Zone = { id: number; code: string; name: string; type: string; districts: District[] };
type Directory = { conferences: { id: number; name: string; zones: Zone[] }[] };

export default function Register() {
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const [zones, setZones] = useState<Zone[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [position, setPosition] = useState<'district_pastor' | 'associate_pastor'>('district_pastor');
  const [claimsLeadership, setClaimsLeadership] = useState(false);
  const [zoneId, setZoneId] = useState<number | null>(null);
  const [districtId, setDistrictId] = useState<number | null>(null);
  const [accepted, setAccepted] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  const POSITIONS = [
    { key: 'district_pastor', label: t('auth.position_district_pastor'), hint: t('auth.position_pastor_hint') },
    { key: 'associate_pastor', label: t('auth.position_associate'), hint: t('auth.position_associate_hint') },
  ] as const;

  useEffect(() => {
    api<Directory>('directory/registration', { auth: false })
      .then((data) => {
        const first = data.conferences[0];
        setZones(first?.zones ?? []);
        if (!first) setLoadError(t('auth.no_conference_open'));
      })
      .catch((e) => setLoadError(e instanceof ApiError ? e.message : t('auth.load_districts_failed')));
  }, [t]);

  const selectedZone = zones.find((z) => z.id === zoneId) ?? null;
  const valid =
    name.trim().length >= 2 &&
    phone.trim() &&
    email.includes('@') &&
    isValidPassword(password) &&
    password === confirm &&
    districtId !== null &&
    accepted;

  async function submit() {
    setError(null);
    setFieldErrors({});
    setBusy(true);
    try {
      await api('auth/register', {
        method: 'POST',
        auth: false,
        body: {
          name: name.trim(),
          phone: phone.trim(),
          email: email.trim(),
          password,
          zone_id: zoneId,
          district_id: districtId,
          position,
          claims_zone_leadership: position === 'district_pastor' && claimsLeadership,
          accept_policy: true,
        },
      });
      router.replace({ pathname: '/pending', params: { fresh: '1' } });
    } catch (e) {
      if (e instanceof ApiError) {
        setError(e.message);
        if (e.fields) setFieldErrors(e.fields);
      } else setError(t('auth.register_failed'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen>
      <View style={styles.page}>
        <Text style={[styles.heading, { color: theme.text }]}>{t('auth.register_title')}</Text>
        <Text style={[styles.sub, { color: theme.textSoft }]}>
          {t('auth.register_sub')}
        </Text>

        <GlassCard>
          {loadError ? <Text style={styles.errorBanner}>{loadError}</Text> : null}
          {error ? <Text style={styles.errorBanner}>{error}</Text> : null}

          <NeuInput label={t('common.full_name')} value={name} onChangeText={setName} error={fieldErrors.name?.[0]} />
          <NeuInput
            label={t('auth.phone_label')}
            keyboardType="phone-pad"
            value={phone}
            onChangeText={setPhone}
            error={fieldErrors.phone?.[0]}
          />
          <NeuInput
            label={t('common.email')}
            autoCapitalize="none"
            keyboardType="email-address"
            value={email}
            onChangeText={setEmail}
            error={fieldErrors.email?.[0]}
          />
          <NeuInput
            label={t('auth.password_label')}
            secureTextEntry
            value={password}
            onChangeText={setPassword}
            error={fieldErrors.password?.[0] ?? passwordErrorText(password, t)}
            hint={passwordRuleText(t)}
          />
          <NeuInput
            label={t('auth.confirm_password')}
            secureTextEntry
            value={confirm}
            onChangeText={setConfirm}
            error={confirm && password !== confirm ? t('auth.passwords_mismatch') : undefined}
          />

          <Text style={[styles.sectionLabel, { color: theme.textSoft }]}>{t('auth.your_position')}</Text>
          {POSITIONS.map((p) => (
            <Pressable
              key={p.key}
              onPress={() => { setPosition(p.key); if (p.key !== 'district_pastor') setClaimsLeadership(false); }}
              style={[styles.choice, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, position === p.key && styles.choiceActive]}
              accessibilityRole="radio"
              accessibilityState={{ selected: position === p.key }}
            >
              <Text style={[styles.choiceTitle, { color: position === p.key ? theme.accent : theme.text }]}>{p.label}</Text>
              <Text style={[styles.choiceHint, { color: theme.textSoft }]}>{p.hint}</Text>
            </Pressable>
          ))}

          <Text style={[styles.sectionLabel, { color: theme.textSoft }]}>{`${terms.level('zone')} / ${terms.level('station').toLowerCase()}`}</Text>
          <View style={styles.zoneRow}>
            {zones.map((z) => (
              <Pressable
                key={z.id}
                onPress={() => {
                  setZoneId(z.id);
                  setDistrictId(null);
                }}
                style={[styles.chip, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, zoneId === z.id && styles.chipActive]}
                accessibilityRole="button"
                accessibilityState={{ selected: zoneId === z.id }}
              >
                <Text style={[styles.chipText, { color: theme.text }, zoneId === z.id && styles.chipTextActive]}>{z.name}</Text>
              </Pressable>
            ))}
          </View>

          {selectedZone ? (
            <>
              <Text style={[styles.sectionLabel, { color: theme.textSoft }]}>{t('auth.district_in', { zone: selectedZone.name })}</Text>
              <View style={styles.districtList}>
                {selectedZone.districts.map((d) => (
                  <Pressable
                    key={d.id}
                    onPress={() => setDistrictId(d.id)}
                    style={[styles.districtRow, { borderColor: theme.glassBorder }, districtId === d.id && styles.districtRowActive]}
                    accessibilityRole="button"
                    accessibilityState={{ selected: districtId === d.id }}
                  >
                    <Text style={[styles.districtName, { color: districtId === d.id ? theme.accent : theme.text }]}>{d.name}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          ) : null}
          {fieldErrors.district_id ? <Text style={styles.errText}>{fieldErrors.district_id[0]}</Text> : null}

          {position === 'district_pastor' && districtId !== null && selectedZone ? (
            <>
              <Text style={[styles.sectionLabel, { color: theme.textSoft }]}>
                {selectedZone.type === 'station'
                  ? t('auth.claim_station_director', { zone: selectedZone.name })
                  : t('auth.claim_zone_leader', { zone: selectedZone.name })}
              </Text>
              <View style={styles.zoneRow}>
                {([['yes', true], ['no', false]] as const).map(([key, val]) => (
                  <Pressable
                    key={key}
                    onPress={() => setClaimsLeadership(val)}
                    style={[styles.chip, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, claimsLeadership === val && styles.chipActive]}
                    accessibilityRole="button"
                    accessibilityState={{ selected: claimsLeadership === val }}
                  >
                    <Text style={[styles.chipText, { color: theme.text }, claimsLeadership === val && styles.chipTextActive]}>{t(`common.${key}`)}</Text>
                  </Pressable>
                ))}
              </View>
              {claimsLeadership ? (
                <Text style={[styles.choiceHint, { color: theme.textSoft, marginTop: 6 }]}>{t('auth.claim_leadership_hint')}</Text>
              ) : null}
            </>
          ) : null}

          <Pressable onPress={() => setAccepted(!accepted)} style={styles.policyRow} accessibilityRole="checkbox" accessibilityState={{ checked: accepted }}>
            <View style={[styles.checkbox, accepted && styles.checkboxOn]}>{accepted ? <Text style={styles.tick}>✓</Text> : null}</View>
            <Text style={[styles.policyText, { color: theme.text }]}>
              {t('auth.policy_accept')}
            </Text>
          </Pressable>

          <NeuButton title={t('auth.submit_registration')} onPress={submit} loading={busy} disabled={!valid} />
          <Pressable onPress={() => (router.canGoBack() ? router.back() : router.replace('/login' as never))} style={styles.backRow} accessibilityRole="button">
            <Text style={[styles.backLink, { color: theme.link }]}>{t('auth.back_to_signin')}</Text>
          </Pressable>
        </GlassCard>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 560, alignSelf: 'center' },
  heading: { fontSize: FontSize.xl, fontWeight: '700', marginBottom: 4 },
  sub: { fontSize: FontSize.sm, marginBottom: 16 },
  sectionLabel: { fontSize: FontSize.sm, fontWeight: '700', marginTop: 10, marginBottom: 6 },
  zoneRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderRadius: Radius.pill,
    paddingVertical: 8,
    paddingHorizontal: 14,
    borderWidth: 1,
  },
  chipActive: { backgroundColor: Colors.navy, borderColor: Colors.navy },
  chipText: { fontSize: FontSize.sm, fontWeight: '600' },
  chipTextActive: { color: Colors.white },
  districtList: { maxHeight: 220 },
  districtRow: {
    paddingVertical: 10,
    paddingHorizontal: 12,
    borderRadius: Radius.control,
    borderWidth: 1,
    marginBottom: 6,
  },
  districtRowActive: { borderColor: Colors.navy, backgroundColor: 'rgba(0,51,101,0.08)' },
  districtName: { fontSize: FontSize.base },
  choice: {
    borderRadius: Radius.control,
    borderWidth: 1,
    padding: 12,
    marginBottom: 8,
  },
  choiceActive: { borderColor: Colors.navy, backgroundColor: 'rgba(0,51,101,0.08)' },
  choiceTitle: { fontWeight: '700', fontSize: FontSize.base },
  choiceHint: { fontSize: FontSize.xs, marginTop: 2 },
  policyRow: { flexDirection: 'row', alignItems: 'flex-start', marginVertical: 14, gap: 10 },
  checkbox: {
    width: 24,
    height: 24,
    borderRadius: 8,
    borderWidth: 2,
    borderColor: Colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 1,
  },
  checkboxOn: { backgroundColor: Colors.navy },
  tick: { color: Colors.white, fontWeight: '800' },
  policyText: { flex: 1, fontSize: FontSize.sm },
  errorBanner: {
    color: Colors.danger,
    backgroundColor: 'rgba(179, 38, 30, 0.08)',
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
  },
  errText: { color: Colors.danger, fontSize: FontSize.xs, marginTop: 4 },
  backRow: { alignItems: 'center', marginTop: 8 },
  backLink: { color: Colors.teal, fontWeight: '600', fontSize: FontSize.sm },
});
