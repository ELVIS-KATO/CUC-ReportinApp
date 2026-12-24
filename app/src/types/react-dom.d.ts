/**
 * react-dom ships with the web build (it is a dependency of react-native-web) but no type package is
 * installed, and none is needed: the popover is the only code that touches it, and `createPortal` and `flushSync`.
 */
declare module 'react-dom' {
  import type { ReactNode, ReactPortal } from 'react';
  export function createPortal(children: ReactNode, container: Element): ReactPortal;
  export function flushSync(callback: () => void): void;
}
