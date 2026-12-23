import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../../constants/theme';
import { AnnouncementInbox } from '../../features/announcements/Inbox';
import { notificationHref, useMarkAllRead, useMarkRead, useNotifications, type AppNotification } from '../../features/notifications/api';
import { ApiError } from '../../lib/api';
import { formatDateTime } from '../../lib/format';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { Screen } from '../../ui/Screen';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../ui/states';

export default function NotificationsScreen() {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const [tab, setTab] = useState('notifications');
  const [unreadOnly, setUnreadOnly] = useState(false);
  const { data, isLoading, error, refetch } = useNotifications(unreadOnly);
  const markRead = useMarkRead();
  const markAll = useMarkAllRead();

  const open = (n: AppNotification) => {
    if (!n.read_at) markRead.mutate(n.id);
    const href = notificationHref(n);
    if (href) router.push(href as never);
  };

  const text = (n: AppNotification): { title: string; body: string | null } => {
    if (n.type === 'delegation_granted') {
      const d = n.data ?? {};
      const form = !d.form || d.form === 'all forms' ? t('admin.all_forms') : String(d.form);
      return {
        title: t('notifications.delegation_granted_title'),
        body: t('notifications.delegation_granted_body', { name: d.name ?? '', district: d.district ?? '', form, until: d.until ?? '' }),
      };
    }
    return { title: n.title, body: n.body };
  };

  return (
    <Screen>
      <View style={styles.header}>
        <Text style={[styles.title, { color: theme.text }]}>{t('notifications.title')}</Text>
        {tab === 'notifications' ? <NeuButton title={t('notifications.mark_all_read')} variant="secondary" onPress={() => markAll.mutate()} /> : null}
      </View>
      <SegmentedControl
        options={[
          { value: 'notifications', label: t('notifications.title') },
          { value: 'announcements', label: t('nav.announcements') },
        ]}
        value={tab}
        onChange={setTab}
      />
      <View style={{ height: 12 }} />
      {tab === 'announcements' ? <AnnouncementInbox /> : null}
      {tab === 'announcements' ? null : (
      <>
      <Pressable
        accessibilityRole="button"
        onPress={() => setUnreadOnly((v) => !v)}
        style={styles.filterRow}
      >
        <Text style={styles.filterText}>{unreadOnly ? t('notifications.filter_unread') : t('notifications.filter_all')}</Text>
      </Pressable>

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <SkeletonBlock lines={4} /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : null}
      {!isLoading && !error && (data ?? []).length === 0 ? (
        <EmptyState title={t('notifications.empty')} hint={t('notifications.empty_hint')} />
      ) : null}

      {(data ?? []).map((n) => {
        const shown = text(n);
        return (
        <Pressable key={n.id} onPress={() => open(n)} accessibilityRole="button">
          <GlassCard style={[styles.item, !n.read_at && styles.unread]}>
            <View style={styles.itemRow}>
              {!n.read_at ? <View style={styles.dot} /> : <View style={styles.dotSpace} />}
              <View style={{ flex: 1 }}>
                <Text style={[styles.itemTitle, { color: !n.read_at ? theme.accent : theme.text }, !n.read_at && styles.itemTitleUnread]}>{shown.title}</Text>
                {shown.body ? <Text style={[styles.itemBody, { color: theme.textSoft }]}>{shown.body}</Text> : null}
                <Text style={[styles.itemTime, { color: theme.textSoft }]}>{formatDateTime(n.created_at, i18n.language)}</Text>
              </View>
            </View>
          </GlassCard>
        </Pressable>
        );
      })}
      </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  title: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra },
  filterRow: { marginBottom: 12 },
  filterText: { fontSize: FontSize.xs, color: Colors.teal, fontFamily: Fonts.bodySemi },
  item: { marginBottom: 10, padding: 14 },
  unread: { borderLeftWidth: 3, borderLeftColor: Colors.teal },
  itemRow: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
  dot: { width: 8, height: 8, borderRadius: 4, backgroundColor: Colors.teal, marginTop: 5 },
  dotSpace: { width: 8 },
  itemTitle: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  itemTitleUnread: { fontFamily: Fonts.bodyBold },
  itemBody: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 4 },
  itemTime: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 6 },
});
