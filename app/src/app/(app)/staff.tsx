import { Redirect } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { telHref, useStaff, type StaffMember } from '../../features/staff/api';
import { useTerms } from '../../i18n/useTerms';
import { useAuth } from '../../lib/auth';
import { useTheme } from '../../lib/theme';
import { FIELD_INPUT_PROPS, FIELD_PROPS } from '../../ui/field';
import { DataTable, type DataColumn } from '../../ui/DataTable';
import { ErrorState } from '../../ui/states';
import { PageHeader } from '../../ui/PageHeader';
import { Screen } from '../../ui/Screen';

/** Staff directory (D19): read-only, for roles holding staff.view (officers, IT admin). */
export default function StaffScreen() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const [text, setText] = useState('');
  const [search, setSearch] = useState('');
  useEffect(() => {
    const id = setTimeout(() => setSearch(text), 300);
    return () => clearTimeout(id);
  }, [text]);
  const { data, isLoading, error, refetch } = useStaff(search, can('staff.view'));

  if (!can('staff.view')) return <Redirect href="/(app)/dashboard" />;

  const roles = (m: StaffMember) => m.roles.map((r) => terms.role(r)).join(', ');
  const postings = (m: StaffMember) => m.postings.map((p) => p.target ?? terms.term(`position.${p.position}`)).join(', ');

  const link = (label: string, href: string, kind: 'phone' | 'email') => (
    <Pressable
      accessibilityRole="link"
      accessibilityLabel={`${t(kind === 'phone' ? 'staff.call' : 'staff.write')} ${label}`}
      onPress={() => void Linking.openURL(href)}
      style={styles.link}
    >
      <Text style={[styles.linkText, { color: theme.link }]} numberOfLines={1}>{label}</Text>
    </Pressable>
  );

  const columns: DataColumn<StaffMember>[] = [
    { key: 'name', label: t('common.name'), value: (m) => m.name, flex: 1.4 },
    { key: 'roles', label: t('staff.roles'), value: roles, flex: 1.2 },
    { key: 'postings', label: t('staff.postings'), value: postings, flex: 1.4 },
    { key: 'phone', label: t('common.phone'), value: (m) => m.phone, render: (m) => (m.phone ? link(m.phone, telHref(m.phone), 'phone') : <Text style={{ color: theme.textSoft }}>—</Text>) },
    { key: 'email', label: t('common.email'), value: (m) => m.email, render: (m) => (m.email ? link(m.email, `mailto:${m.email}`, 'email') : <Text style={{ color: theme.textSoft }}>—</Text>), flex: 1.4 },
  ];

  return (
    <Screen>
      <PageHeader title={t('staff.title')} description={t('staff.description')} />
      <View {...FIELD_PROPS} style={[styles.search, { backgroundColor: theme.field, borderBottomColor: theme.border }]}>
        <TextInput
          {...FIELD_INPUT_PROPS}
          value={text}
          onChangeText={setText}
          accessibilityLabel={t('staff.search_label')}
          placeholder={t('staff.search_placeholder')}
          placeholderTextColor={theme.textSoft}
          autoCapitalize="none"
          autoCorrect={false}
          returnKeyType="search"
          style={[styles.input, { color: theme.text }]}
        />
      </View>
      {error ? (
        <ErrorState message={t('staff.load_failed')} onRetry={() => void refetch()} />
      ) : (
        <DataTable
          columns={columns}
          rows={data ?? []}
          rowKey={(m) => m.id}
          loading={isLoading}
          defaultSortKey="name"
          emptyTitle={t(search ? 'staff.empty_search' : 'staff.empty')}
          emptyHint={search ? t('staff.empty_search_hint') : undefined}
        />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: { minHeight: 48, borderTopLeftRadius: Radius.control, borderTopRightRadius: Radius.control, borderBottomWidth: 1, paddingHorizontal: 12, marginBottom: 16, justifyContent: 'center', maxWidth: 480 },
  input: { fontFamily: Fonts.body, fontSize: FontSize.base, minHeight: 44 },
  link: { minHeight: 44, justifyContent: 'center' },
  linkText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, textDecorationLine: 'underline' },
});
