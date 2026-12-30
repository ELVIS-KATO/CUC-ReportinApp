import { useTerms } from '../../../i18n/useTerms';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { Combobox } from '../../../ui/Combobox';

/** The church switcher (L346): nothing for a treasurer of one church. */
export function ChurchPicker() {
  const { churches, church, multi, setChurch } = useCurrentChurch();
  const terms = useTerms();
  if (!multi || !church) return null;
  return (
    <Combobox label={terms.level('church')} options={churches.map((c) => ({ value: String(c.id), label: c.name }))} value={String(church.id)} onChange={(v) => setChurch(Number(v))} />
  );
}

/** A header's description with the current church named first, for a treasurer of several churches. */
export function useChurchDescription(): (description?: string) => string | undefined {
  const { church, multi } = useCurrentChurch();
  const terms = useTerms();
  return (description) => {
    if (!multi || !church) return description;
    const name = `${terms.level('church')}: ${church.name}`;
    return description ? `${name} · ${description}` : name;
  };
}
