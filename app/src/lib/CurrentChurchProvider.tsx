import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import { currentChurch, postedChurches, type PostedChurch } from '../features/treasury/live/church';
import { churchChoiceKey } from '../offline/owner';
import { storage } from '../offline/storage';
import { useAuth } from './auth';

type Value = {
  churches: PostedChurch[];
  church: PostedChurch | undefined;
  /** Posted to two or more: the only case in which anything about the choice is shown or sent. */
  multi: boolean;
  /** False until the remembered choice is read, so nothing is started for the wrong church. */
  ready: boolean;
  setChurch: (id: number) => void;
};

const Ctx = createContext<Value | null>(null);

/** The treasurer's current church (L346), remembered on the device for each user. */
export function CurrentChurchProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const userId = user?.id ?? null;
  const churches = useMemo(() => postedChurches(user), [user]);
  const multi = churches.length > 1;
  const [kept, setKept] = useState<{ user: number; church: number | null } | null>(null);

  useEffect(() => {
    if (userId === null || !multi) return;
    let live = true;
    void storage.get<number>(churchChoiceKey(userId)).catch(() => null).then((church) => {
      // A choice made while this was read stands.
      if (live) setKept((now) => (now?.user === userId ? now : { user: userId, church }));
    });
    return () => { live = false; };
  }, [userId, multi]);

  const value = useMemo<Value>(() => {
    const mine = kept !== null && kept.user === userId ? kept.church : null;
    return {
      churches,
      church: currentChurch(mine, churches),
      multi,
      ready: !multi || kept?.user === userId,
      setChurch: (id: number) => {
        if (userId === null || !multi) return;
        setKept({ user: userId, church: id });
        void storage.set(churchChoiceKey(userId), id).catch(() => undefined);
      },
    };
  }, [churches, multi, kept, userId]);

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useCurrentChurch(): Value {
  const v = useContext(Ctx);
  if (!v) throw new Error('useCurrentChurch must be used inside CurrentChurchProvider');
  return v;
}
