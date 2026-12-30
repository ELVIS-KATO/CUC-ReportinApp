/**
 * The treasurer's current week: the weekly report of their church, as My Forms lists it (the server is the judge of which).
 * The unsent list leaves out what was sent, so the recent periods of every status are read with it.
 */
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { useConfDate } from '../../../lib/useConfDate';
import { useMyForms, useSubmission } from '../../forms/api';
import { ofChurch } from './church';
import { currentWeek } from './model';

export function useWeekReport() {
  const unsent = useMyForms(true);
  const recent = useMyForms(true, true);
  const { today } = useConfDate();
  const { churches, church, ready } = useCurrentChurch();
  // Nothing is chosen until both have answered, so an old week is never started while this one loads.
  const list = { ...unsent, isLoading: unsent.isLoading || recent.isLoading || !ready };
  // L346: only the current church's items; two churches can hold the same form and period.
  const recentHere = ofChurch(recent.data ?? [], churches, church?.id);
  const unsentHere = ofChurch(unsent.data ?? [], churches, church?.id);
  const seen = new Set(recentHere.map((i) => `${i.form.key}:${i.period.id}`));
  const items = list.isLoading ? undefined : [...recentHere, ...unsentHere.filter((i) => !seen.has(`${i.form.key}:${i.period.id}`))];
  const week = currentWeek(items, today());
  const submission = useSubmission(week?.submission_id ?? null);
  return { list, week, submission };
}
