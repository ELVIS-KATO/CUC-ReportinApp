/**
 * L217.2: the script of each screen that may be fetched ahead, by its route. Without its script, a tab that lost its
 * connection cannot show a screen. Which of them a person gets is `screensToPreload` (L235.1).
 */
export const SCREEN_SCRIPTS: Record<string, () => Promise<unknown>> = {
  '/(app)/dashboard': () => import('../app/(app)/dashboard'),
  '/(app)/forms': () => import('../app/(app)/forms/index'),
  '/(app)/forms/[id]': () => import('../app/(app)/forms/[id]/index'),
  '/(app)/forms/[id]/preview': () => import('../app/(app)/forms/[id]/preview'),
  '/(app)/reports': () => import('../app/(app)/reports/index'),
  '/(app)/reports/[id]': () => import('../app/(app)/reports/[id]'),
  '/(app)/union-reports': () => import('../app/(app)/union-reports'),
  '/(app)/overview': () => import('../app/(app)/overview'),
  '/(app)/treasury/register': () => import('../app/(app)/treasury/register'),
  '/(app)/treasury/analysis': () => import('../app/(app)/treasury/analysis'),
  '/(app)/churches': () => import('../app/(app)/churches'),
  '/(app)/staff': () => import('../app/(app)/staff'),
  '/(app)/announcements': () => import('../app/(app)/announcements'),
  '/(app)/sign-off': () => import('../app/(app)/sign-off'),
  '/(app)/treasurer-approvals': () => import('../app/(app)/treasurer-approvals'),
  '/(app)/treasury/sabbath': () => import('../app/(app)/treasury/sabbath'),
  '/(app)/treasury/declaration': () => import('../app/(app)/treasury/declaration'),
  '/(app)/treasury/givers': () => import('../app/(app)/treasury/givers'),
  '/(app)/treasury/history': () => import('../app/(app)/treasury/history'),
  '/(app)/workspace': () => import('../app/(app)/workspace/index'),
  '/(app)/audit/findings': () => import('../app/(app)/audit/findings'),
  '/(app)/auditors': () => import('../app/(app)/auditors'),
  '/(app)/targets': () => import('../app/(app)/targets'),
  '/(app)/admin': () => import('../app/(app)/admin/index'),
};

export const prefetchScreen = (screen: string): Promise<unknown> => SCREEN_SCRIPTS[screen]?.() ?? Promise.resolve();
