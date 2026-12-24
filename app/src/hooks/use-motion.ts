import { useMemo } from 'react';
import {
  FadeIn,
  FadeInDown,
  FadeOut,
  FadeOutDown,
  LinearTransition,
  SlideInDown,
  SlideOutDown,
  type BaseAnimationBuilder,
  type EntryExitAnimationFunction,
  type LayoutAnimationFunction,
} from 'react-native-reanimated';

import { motionDuration, type MotionKind } from '../lib/motion';
import { useReducedMotion } from './use-reduced-motion';

type Anim = BaseAnimationBuilder | typeof BaseAnimationBuilder | EntryExitAnimationFunction;
type Layout = BaseAnimationBuilder | typeof BaseAnimationBuilder | LayoutAnimationFunction;

export type MotionPresets = {
  /** True when the user asked for reduced motion: nothing animates. */
  reduced: boolean;
  /** Duration in ms for a kind of motion (0 when reduced). */
  ms: (kind: MotionKind) => number;
  /** RN `Modal` animationType: 'none' always, because the content animates itself through Reanimated. */
  modalAnimation: 'none';
  /** `entering` / `exiting` / `layout` props for Reanimated views; undefined when reduced. */
  screen: { entering?: Anim; exiting?: Anim };
  card: { layout?: Layout; entering?: Anim; exiting?: Anim };
  sheet: { entering?: Anim; exiting?: Anim };
  dialog: { entering?: Anim; exiting?: Anim };
  backdrop: { entering?: Anim; exiting?: Anim };
  listInsert: { entering?: Anim; exiting?: Anim; layout?: Layout };
  toast: { entering?: Anim; exiting?: Anim };
};

/**
 * The one hook every animation goes through (L28). Builds the Reanimated presets with
 * 150 to 250 ms durations and returns empty presets under "reduce motion".
 */
export function useMotion(): MotionPresets {
  const reduced = useReducedMotion();
  return useMemo<MotionPresets>(() => {
    const d = (k: MotionKind) => motionDuration(k, reduced);
    if (reduced) {
      return {
        reduced,
        ms: d,
        modalAnimation: 'none',
        screen: {},
        card: {},
        sheet: {},
        dialog: {},
        backdrop: {},
        listInsert: {},
        toast: {},
      };
    }
    return {
      reduced,
      ms: d,
      modalAnimation: 'none',
      screen: { entering: FadeIn.duration(d('screen')) },
      card: { layout: LinearTransition.duration(d('card')), entering: FadeIn.duration(d('card')), exiting: FadeOut.duration(d('card')) },
      sheet: { entering: SlideInDown.duration(d('sheet')), exiting: SlideOutDown.duration(d('sheet')) },
      dialog: { entering: FadeIn.duration(d('dialog')), exiting: FadeOut.duration(d('dialog')) },
      backdrop: { entering: FadeIn.duration(d('dialog')), exiting: FadeOut.duration(d('dialog')) },
      listInsert: {
        entering: FadeInDown.duration(d('listInsert')),
        exiting: FadeOut.duration(d('listInsert')),
        layout: LinearTransition.duration(d('listInsert')),
      },
      toast: { entering: FadeInDown.duration(d('toast')), exiting: FadeOutDown.duration(d('toast')) },
    };
  }, [reduced]);
}
