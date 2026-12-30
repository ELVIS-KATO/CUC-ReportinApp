import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import { useQueryClient } from '@tanstack/react-query';
import { Platform } from 'react-native';

import { useOnline } from '../offline/net';
import { startSyncHealth } from '../offline/syncHealth';
import { getOwner, setOwner } from '../offline/owner';
import { sendQueued } from '../offline/send';
import { api, ApiError, assertSignedIn } from './api';
import { gateNow, subscribeGate } from './appGate';
import './exportsFolder';
import { watchOtherTabs } from './otherTabs';
import { challengeIn, clientFor, type Challenge, type Method } from './secondStep';
import { closeRefusedSignIn, loadUser, reconnectWatcher, rememberSignIn, signOutSession } from './meSession';
import { registerForPush } from './push';
import { homeFor, noteSessionEnd, onAccountClosed, onPasswordChangeRequired, onSecondStepEnrolmentRequired, onSessionEnded } from './session';
import { clearToken, getDeviceId, getToken, setToken } from './storage';

export type User = {
  id: number;
  name: string;
  email: string;
  phone: string;
  status: 'pending' | 'approved' | 'rejected' | 'deactivated' | 'suspended';
  must_change_password: boolean;
  /** When the temporary password set by the IT admin stops working (D76); null otherwise. */
  password_temporary_until?: string | null;
  language: 'en' | 'lg';
  theme: 'light' | 'dark' | 'system';
  lite_look: boolean;
  conference: { id: number; name: string; slug: string; logo_url?: string | null } | null;
  /** D101: the conference a system owner reads reports of, read-only; null for everyone else. */
  reading_conference?: { id: number; name: string; slug: string; logo_url?: string | null } | null;
  roles: string[];
  permissions: string[];
  /** L315.5.10: what the server will answer for this account. */
  abilities?: { treasury_analysis?: boolean };
  postings: { position: string; district: { id: number; name: string }; zone: { id: number; name: string } }[];
  /** `type` tells a zone leader from a station director (API_CONTRACT Phase 6, L177). */
  zone_leaderships?: { zone: { id: number; code: string; name: string }; type?: 'zone' | 'station' }[];
  /** Every current posting of any type (D40); a unit posting carries the department or office. */
  /** L204: the views the user may switch between, the same list as the dashboard's `context.views`; absent on an older server. */
  views?: string[];
  /** L238.4. */
  second_step?: { required: boolean; enabled: boolean; enrolment_required: boolean };
  /** L239: the session of this device's token. */
  session?: { id: number; client: string; class: 'privileged' | 'other' | 'native'; idle_minutes: number | null; expires_at: string };
  all_postings?: { post_type: string; position: string; church?: { id: number; name: string } | null; unit: { id: number; key: string; name: string; kind: string } | null }[];
};

type AuthState = {
  user: User | null;
  loading: boolean;
  /** L205: `/me` could not be reached; `user` is the stored one, or null when there is none. */
  offline: boolean;
  /** L205: the server answered with a 5xx (maintenance included). */
  serverDown: boolean;
  /** The signed-in user entered their password in this run (not a session restored at start-up, L279.1). */
  freshSignIn: boolean;
  /** L207.1: the account was found deactivated or rejected and its data has left the device. */
  closed: boolean;
  /** L246.4: the account is suspended; `until` is the last day, when the sign-in named it. */
  suspended: { until: string | null } | null;
  /** The signed-in user; null when a second step is asked first (`challenge`). */
  signIn: (identifier: string, password: string) => Promise<User | null>;
  /** L238.3: the second step waited for. In memory only; there is no token yet. */
  challenge: Challenge | null;
  verifySecondStep: (method: Method, code: string) => Promise<User>;
  /** Asks for an email code; resolves with the contract's `resend_after`. */
  emailSecondStepCode: () => Promise<unknown>;
  cancelSecondStep: () => void;
  signOut: () => Promise<void>;
  /** Asks `/me` again and returns who is signed in. */
  refresh: () => Promise<User | null>;
  can: (permission: string) => boolean;
};

const AuthContext = createContext<AuthState | null>(null);

/** L239.3: the name a phone is listed by; a browser is named by the server from its user agent. */
async function deviceName(): Promise<string> {
  if (Platform.OS === 'web') return 'web';
  const Device = await import('expo-device');
  return Device.modelName ?? Platform.OS;
}

/** While `/me` is unanswered it is asked again this often: a weak signal gives no "online" event. */
const STALE_RETRY_MS = 60_000;

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);

  const [offline, setOffline] = useState(false);
  const [serverDown, setServerDown] = useState(false);
  const [closed, setClosed] = useState(false);
  const [suspended, setSuspended] = useState<{ until: string | null } | null>(null);
  const [challenge, setChallenge] = useState<Challenge | null>(null);
  const [freshId, setFreshId] = useState<number | null>(null);
  // Whose challenge it is, for an account closed between the two steps.
  const identifierRef = useRef('');
  const online = useOnline();
  const qc = useQueryClient();
  const [cameBack] = useState(reconnectWatcher);
  // L206: what one person fetched is not shown to the next.
  const shownRef = useRef<number | null>(null);
  const show = useCallback((next: User | null) => {
    if (shownRef.current !== null && shownRef.current !== next?.id) qc.clear();
    shownRef.current = next?.id ?? null;
    setUser(next);
  }, [qc]);
  const [returned] = useState(reconnectWatcher);
  const userRef = useRef<User | null>(null);
  // L216.2: the token this tab is signed in with.
  const heldRef = useRef<string | null>(null);
  useEffect(() => {
    userRef.current = user;
  }, [user]);

  // Before the first refresh, so a refusal at start is heard.
  useEffect(
    () =>
      onAccountClosed((code) => {
        setClosed(true);
        if (code === 'account_suspended') setSuspended({ until: null });
        show(null);
      }),
    [show],
  );

  // L210.4: a refused token signs the person out on screen at once, not only in storage.
  useEffect(
    () =>
      onSessionEnded(() => {
        heldRef.current = null;
        setOwner(null);
        setFreshId(null);
        show(null);
        setOffline(false);
        setServerDown(false);
      }),
    [show],
  );

  const refresh = useCallback(async () => {
    const sent = await getToken();
    // Held from the start, so another tab's write during the first load is not taken for a change.
    heldRef.current ??= sent;
    const answer = await loadUser<User>({
      getToken,
      clearToken,
      fetchMe: async () => (await api<{ user: User }>('me')).user,
    });
    if (!answer) return userRef.current;
    if (answer.closed) setClosed(true);
    if (answer.suspended) setSuspended({ until: null });
    heldRef.current = answer.closed || !answer.user ? null : sent;
    show(answer.closed ? null : answer.user);
    setOffline(answer.stale);
    setServerDown(!!answer.serverDown);
    if (!answer.stale && answer.user && homeFor(answer.user) === '/(app)/dashboard') void registerForPush();
    return answer.closed ? null : answer.user;
  }, [show]);

  // L216.2: another tab signed out or signed someone in. This tab forgets what it shows; what is stored is theirs.
  useEffect(() => {
    if (Platform.OS !== 'web') return undefined;
    return watchOtherTabs(window, {
      getToken,
      held: () => heldRef.current,
      onChange: (token) => {
        heldRef.current = null;
        setOwner(null);
        qc.clear();
        show(null);
        setOffline(false);
        setServerDown(false);
        if (token) void refresh();
      },
    });
  }, [qc, show, refresh]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async refresh populates state
    if (returned(offline, online)) void refresh();
  }, [returned, offline, online, refresh]);

  // L206: the signed-in person's queued changes go out when they are signed in and the server answers.
  const sender = user && !offline && homeFor(user) === '/(app)/dashboard' ? user.id : null;
  const send = useCallback(async (userId: number) => {
    if (getOwner() !== userId) return;
    const sent = await sendQueued(userId, (id, body) => api(`submissions/${id}`, { method: 'PUT', body, anySession: true }));
    // Signed out or replaced while sending: the new person's screens have nothing to reload.
    if (sent.length === 0 || getOwner() !== userId) return;
    void qc.invalidateQueries({ queryKey: ['submission'] });
    void qc.invalidateQueries({ queryKey: ['my-forms'] });
  }, [qc]);
  useEffect(() => {
    if (sender !== null) void send(sender);
  }, [sender, send]);
  useEffect(() => {
    if (cameBack(sender !== null, online) && sender !== null) void send(sender);
  }, [cameBack, sender, online, send]);

  // Maintenance or a needed update kept changes waiting: once it is over they are sent (L274.3).
  useEffect(() => {
    let blocked = !!(gateNow().maintenance || gateNow().update);
    return subscribeGate(() => {
      const now = !!(gateNow().maintenance || gateNow().update);
      if (blocked && !now) {
        void refresh();
        if (sender !== null) void send(sender);
      }
      blocked = now;
    });
  }, [sender, send, refresh]);

  // L270.6: the state of the offline queue, for the owner portal.
  useEffect(
    () => (sender === null ? undefined : startSyncHealth(sender, (health) => api('me/sync-health', { method: 'POST', body: health }))),
    [sender],
  );

  useEffect(() => {
    if (!offline) return undefined;
    const timer = setInterval(() => void refresh(), STALE_RETRY_MS);
    return () => clearInterval(timer);
  }, [offline, refresh]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async refresh populates state
    refresh().finally(() => setLoading(false));
  }, [refresh]);

  // D76: any call answering 403 password_change_required flags the session; the entry screens
  // and the signed-in shell then route to "Choose a new password".
  useEffect(
    () =>
      onPasswordChangeRequired(() =>
        setUser((current) => (current && !current.must_change_password ? { ...current, must_change_password: true } : current)),
      ),
    [],
  );

  // L238.4: a user who becomes required while signed in (a new role) is sent to enrolment.
  useEffect(
    () =>
      onSecondStepEnrolmentRequired(() =>
        setUser((current) => (current && !current.second_step?.enrolment_required
          ? { ...current, second_step: { required: true, enabled: false, enrolment_required: true } }
          : current)),
      ),
    [],
  );

  const refused = useCallback(async (identifier: string, error: unknown) => {
    if (error instanceof ApiError && error.code === 'account_suspended') {
      const until = (error.details as { until?: unknown } | undefined)?.until;
      setSuspended({ until: typeof until === 'string' ? until : null });
    }
    if (error instanceof ApiError && await closeRefusedSignIn({ getToken, clearToken }, identifier, error)) {
      setClosed(true);
    }
  }, []);

  /** A token has arrived: it is stored, and the person is signed in. */
  const admit = useCallback(async (data: { token: string; user: User }) => {
    assertSignedIn(data);
    await setToken(data.token);
    await rememberSignIn(data.user);
    heldRef.current = data.token;
    noteSessionEnd(null);
    setFreshId(data.user.id);
    show(data.user);
    setOffline(false);
    setServerDown(false);
    if (homeFor(data.user) === '/(app)/dashboard') void registerForPush();
    return data.user;
  }, [show]);

  const signIn = useCallback(async (identifier: string, password: string) => {
    setClosed(false);
    setSuspended(null);
    setChallenge(null);
    let data: { token: string; user: User };
    try {
      data = await api<{ token: string; user: User }>('auth/login', {
        method: 'POST',
        auth: false,
        body: { identifier, password, client: clientFor(Platform.OS), device_id: await getDeviceId(), device_name: await deviceName() },
      });
      // L238.3: no token and nothing stored until the second step is passed.
      const asked = challengeIn(data);
      if (asked) {
        identifierRef.current = identifier;
        setChallenge(asked);
        return null;
      }
      assertSignedIn(data);
    } catch (error) {
      await refused(identifier, error);
      throw error;
    }
    return admit(data);
  }, [admit, refused]);

  const verifySecondStep = useCallback(async (method: Method, code: string) => {
    let data: { token: string; user: User };
    try {
      data = await api<{ token: string; user: User }>('auth/second-step', {
        method: 'POST',
        auth: false,
        body: { challenge: challenge?.challenge, method, code, device_name: await deviceName() },
      });
      assertSignedIn(data);
    } catch (error) {
      await refused(identifierRef.current, error);
      throw error;
    }
    const signed = await admit(data);
    setChallenge(null);
    return signed;
  }, [challenge, admit, refused]);

  const emailSecondStepCode = useCallback(async () => {
    let sent: { expires_at?: string; resend_after?: unknown };
    try {
      sent = await api('auth/second-step/email', { method: 'POST', auth: false, body: { challenge: challenge?.challenge } });
    } catch (error) {
      await refused(identifierRef.current, error);
      throw error;
    }
    // The challenge lives as long as the newest code.
    if (sent.expires_at) setChallenge((current) => (current ? { ...current, expires_at: sent.expires_at! } : current));
    return sent.resend_after;
  }, [challenge, refused]);

  const cancelSecondStep = useCallback(() => setChallenge(null), []);

  const signOut = useCallback(async () => {
    // Who is signing out, taken before the request (L210.1).
    const who = getOwner();
    const sent = await getToken();
    try {
      await api('auth/logout', { method: 'POST' });
    } catch {
      // a dead server must not trap the user in the app
    }
    if (!(await signOutSession({ getToken, clearToken }, who, sent))) return;
    heldRef.current = null;
    setFreshId(null);
    show(null);
    setOffline(false);
    setServerDown(false);
  }, [show]);

  const can = useCallback((permission: string) => user?.permissions.includes(permission) ?? false, [user]);

  const freshSignIn = user !== null && freshId === user.id;
  const value = useMemo(
    () => ({ user, loading, offline, serverDown, closed, suspended, freshSignIn, signIn, challenge, verifySecondStep, emailSecondStepCode, cancelSecondStep, signOut, refresh, can }),
    [user, loading, offline, serverDown, closed, suspended, freshSignIn, signIn, challenge, verifySecondStep, emailSecondStepCode, cancelSecondStep, signOut, refresh, can],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
