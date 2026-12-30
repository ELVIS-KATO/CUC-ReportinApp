import { OfficerHome } from '../../features/dashboards/OfficerHome';
import { NoAccess } from '../../features/treasury/live/parts';
import { mayOpen } from '../../lib/adminAccess';
import { useAuth } from '../../lib/auth';

/**
 * The officers' dashboard for a system owner who reads reports (D101, L342.3): their Home stays the console
 * (L250), so the dashboard has a page of its own in their menu.
 */
export default function OverviewScreen() {
  const { can } = useAuth();
  return mayOpen('/overview', can) ? <OfficerHome /> : <NoAccess />;
}
