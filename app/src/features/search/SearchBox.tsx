import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../constants/theme';
import { api } from '../../lib/api';
import { useTheme } from '../../lib/theme';

type Hit = {
  id: number;
  reference_no: string | null;
  form: string | null;
  period: string | null;
  subject: string | null;
  status: string;
};

/**
 * Top-bar search (spec 7.8): debounced GET search?q= against reports the caller
 * may already see (the API applies ReportScope). Keyboard-usable on web.
 */
export function SearchBox() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [q, setQ] = useState('');
  const [hits, setHits] = useState<Hit[]>([]);
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    if (timer.current) clearTimeout(timer.current);
    // All state updates run inside the debounce — calling setState synchronously
    // in an effect triggers cascading-render warnings (react-hooks/set-state-in-effect).
    timer.current = setTimeout(() => {
      const query = q.trim();
      if (query.length < 2) {
        setHits([]);
        setOpen(query.length > 0);
        setLoading(false);
        return;
      }
      setLoading(true);
      api<{ data: Hit[] }>(`search?q=${encodeURIComponent(query)}`)
        .then((res) => {
          setHits(res.data);
          setOpen(true);
        })
        .catch(() => setHits([]))
        .finally(() => setLoading(false));
    }, 300);
    return () => {
      if (timer.current) clearTimeout(timer.current);
    };
  }, [q]);

  const go = (hit: Hit) => {
    setOpen(false);
    setQ('');
    router.push(`/(app)/reports/${hit.id}` as never);
  };

  return (
    <View style={styles.wrap}>
      <TextInput
        accessibilityLabel={t('common.search')}
        placeholder={t('common.search_placeholder')}
        placeholderTextColor={theme.textSoft}
        value={q}
        onChangeText={setQ}
        onFocus={() => hits.length > 0 && setOpen(true)}
        onBlur={() => setTimeout(() => setOpen(false), 150)}
        style={[styles.input, { backgroundColor: theme.inputBg, color: theme.text, borderColor: theme.borderStrong }]}
        returnKeyType="search"
      />
      {open && q.trim().length > 0 ? (
        <View style={[styles.dropdown, { backgroundColor: theme.surface, borderColor: theme.borderStrong }]}>
          {q.trim().length < 2 ? (
            <Text style={[styles.empty, { color: theme.textSoft }]}>{t('search_results.min_chars')}</Text>
          ) : hits.length === 0 && !loading ? (
            <Text style={[styles.empty, { color: theme.textSoft }]}>{t('search_results.no_results')}</Text>
          ) : (
            hits.map((hit) => (
              <Pressable
                key={hit.id}
                accessibilityRole="button"
                onPress={() => go(hit)}
                style={({ pressed }) => [styles.hit, pressed && styles.hitPressed]}
              >
                <Text style={[styles.hitTitle, { color: theme.text }]} numberOfLines={1}>
                  {hit.form ?? t('common.form')} · {hit.subject ?? ''}
                </Text>
                <Text style={[styles.hitSub, { color: theme.textSoft }]} numberOfLines={1}>
                  {[hit.reference_no, hit.period, t(`status.${hit.status}`, hit.status)].filter(Boolean).join(' · ')}
                </Text>
              </Pressable>
            ))
          )}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { position: 'relative', width: 280, marginRight: 8 },
  input: {
    height: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    paddingHorizontal: 16,
    fontSize: FontSize.sm,
    fontFamily: Fonts.body,
  },
  dropdown: {
    position: 'absolute',
    top: 44,
    left: 0,
    right: 0,
    borderRadius: Radius.control,
    borderWidth: 1,
    shadowColor: Colors.navy,
    shadowOpacity: 0.18,
    shadowRadius: 20,
    shadowOffset: { width: 0, height: 6 },
    elevation: 8,
    zIndex: 40,
    overflow: 'hidden',
  },
  hit: { minHeight: 44, justifyContent: 'center', paddingHorizontal: 14, paddingVertical: 6 },
  hitPressed: { backgroundColor: 'rgba(0,51,101,0.08)' },
  hitTitle: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  hitSub: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  empty: { padding: 14, fontSize: FontSize.sm, fontFamily: Fonts.body, textAlign: 'center' },
});
