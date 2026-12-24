import { Link } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Fonts } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { Icon } from '../../ui/Icon';
import { useUnreadCount } from './api';

/** Top-bar bell: unread badge, polls unread-count every 60s and on window focus. */
export function NotificationBell() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data: unread } = useUnreadCount();
  const label = (unread ?? 0) > 0 ? `${t('nav.notifications')} (${unread})` : t('nav.notifications');
  return (
    <Link href={'/(app)/notifications' as never} asChild>
      <Pressable accessibilityRole="button" accessibilityLabel={label} style={styles.bell}>
        <Icon name="bell" size={22} color={theme.text} />
        {(unread ?? 0) > 0 ? (
          <View style={[styles.badge, { backgroundColor: theme.badge.bg }]}>
            <Text style={[styles.badgeText, { color: theme.badge.fg }]}>{unread! > 99 ? '99+' : unread}</Text>
          </View>
        ) : null}
      </Pressable>
    </Link>
  );
}

const styles = StyleSheet.create({
  bell: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  badge: {
    position: 'absolute',
    top: 2,
    right: 0,
    minWidth: 18,
    height: 18,
    borderRadius: 9,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 4,
  },
  badgeText: { fontSize: 10, fontFamily: Fonts.bodyBold },
});
