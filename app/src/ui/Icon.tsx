import { useTheme } from '../lib/theme';
import Svg, { Circle, Path, Rect } from 'react-native-svg';

export type IconName =
  | 'home' | 'forms' | 'reports' | 'churches' | 'approvals' | 'announcements'
  | 'admin' | 'backups' | 'bell' | 'user' | 'menu' | 'chevron-left' | 'chevron-right'
  | 'chevron-down' | 'arrow-up-right' | 'search' | 'more' | 'close' | 'alert' | 'calendar' | 'check' | 'chevron-up';

/** Small 24px outline icon set (stroke 1.75), drawn with react-native-svg so no icon font is bundled. */
export function Icon({ name, size = 22, color }: { name: IconName; size?: number; color?: string }) {
  const { theme } = useTheme();
  const stroke = color ?? theme.text;
  const p = { stroke, strokeWidth: 1.75, strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const, fill: 'none' };
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" pointerEvents="none">
      {name === 'home' && <Path d="M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10M10 19.5v-5h4v5" {...p} />}
      {name === 'forms' && <><Path d="M7 3h7l5 5v13H7z" {...p} /><Path d="M14 3v5h5M10 13h6M10 17h6" {...p} /></>}
      {name === 'reports' && <Path d="M4 20V10M10 20V4M16 20v-7M21 20H3" {...p} />}
      {name === 'churches' && <Path d="M12 2v5M10 4.5h4M12 7l-5 3.5V21h10V10.5zM10 21v-5h4v5M3 21h18" {...p} />}
      {name === 'approvals' && <><Circle cx="12" cy="12" r="9" {...p} /><Path d="m8 12.5 3 3 5-6" {...p} /></>}
      {name === 'announcements' && <Path d="M4 10v4h3l9 5V5L7 10zM19 9.5a4 4 0 0 1 0 5" {...p} />}
      {name === 'admin' && <Path d="M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M8 14v6" {...p} />}
      {name === 'backups' && <><Path d="M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6" {...p} /></>}
      {name === 'bell' && <Path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15zM10 21h4" {...p} />}
      {name === 'user' && <><Circle cx="12" cy="8" r="4" {...p} /><Path d="M4 21a8 8 0 0 1 16 0" {...p} /></>}
      {name === 'menu' && <Path d="M4 6h16M4 12h16M4 18h16" {...p} />}
      {name === 'chevron-left' && <Path d="m15 5-7 7 7 7" {...p} />}
      {name === 'chevron-right' && <Path d="m9 5 7 7-7 7" {...p} />}
      {name === 'chevron-down' && <Path d="m5 9 7 7 7-7" {...p} />}
      {name === 'arrow-up-right' && <Path d="M7 17 17 7M8 7h9v9" {...p} />}
      {name === 'search' && <><Circle cx="11" cy="11" r="7" {...p} /><Path d="m20 20-4-4" {...p} /></>}
      {name === 'more' && <><Rect x="3.5" y="10.5" width="3" height="3" rx="1.5" fill={color} /><Rect x="10.5" y="10.5" width="3" height="3" rx="1.5" fill={color} /><Rect x="17.5" y="10.5" width="3" height="3" rx="1.5" fill={color} /></>}
      {name === 'alert' && <><Circle cx="12" cy="12" r="9" {...p} /><Path d="M12 7.5v6M12 16.5v.01" {...p} /></>}
      {name === 'calendar' && <><Rect x="4" y="5.5" width="16" height="14.5" rx="2" {...p} /><Path d="M4 10h16M8.5 3.5v4M15.5 3.5v4" {...p} /></>}
      {name === 'check' && <Path d="m5 12.5 4.5 4.5L19 7.5" {...p} />}
      {name === 'chevron-up' && <Path d="m5 15 7-7 7 7" {...p} />}
      {name === 'close' && <Path d="M6 6l12 12M18 6 6 18" {...p} />}
    </Svg>
  );
}
