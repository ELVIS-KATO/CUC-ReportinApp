import { describe, expect, it } from 'vitest';

import { churchesOf, churchIdForRequest, churchStep, placeComplete, registerErrorKey, validChurchId } from '../src/lib/registration';

const districts = [
  { id: 10, name: 'Makerere', churches: [{ id: 100, name: 'Kasubi' }, { id: 101, name: 'Wandegeya' }] },
  { id: 11, name: 'Mengo', churches: [{ id: 102, name: 'Mengo Central' }] },
  { id: 12, name: 'Rubaga' },
];

describe('registration church step (D25)', () => {
  it('requires a church for treasurers, offers it to an associate pastor, never to a district pastor', () => {
    expect(churchStep('church_treasurer')).toBe('required');
    expect(churchStep('assistant_treasurer')).toBe('required');
    expect(churchStep('associate_pastor')).toBe('optional');
    expect(churchStep('district_pastor')).toBe('none');
  });

  it('lists the churches of the chosen district only', () => {
    expect(churchesOf(districts, 10).map((c) => c.name)).toEqual(['Kasubi', 'Wandegeya']);
    expect(churchesOf(districts, 12)).toEqual([]);
    expect(churchesOf(districts, null)).toEqual([]);
  });

  it('drops a church that is not in the chosen district', () => {
    expect(validChurchId(districts, 10, 100)).toBe(100);
    expect(validChurchId(districts, 10, 102)).toBeNull();
    expect(validChurchId(districts, 10, null)).toBeNull();
  });

  it('is complete when the district is chosen and, for treasurers, a church of it', () => {
    expect(placeComplete({ position: 'district_pastor', districtId: null, churchId: null, districts })).toBe(false);
    expect(placeComplete({ position: 'district_pastor', districtId: 10, churchId: null, districts })).toBe(true);
    expect(placeComplete({ position: 'associate_pastor', districtId: 10, churchId: null, districts })).toBe(true);
    expect(placeComplete({ position: 'church_treasurer', districtId: 10, churchId: null, districts })).toBe(false);
    expect(placeComplete({ position: 'church_treasurer', districtId: 10, churchId: 102, districts })).toBe(false);
    expect(placeComplete({ position: 'assistant_treasurer', districtId: 10, churchId: 101, districts })).toBe(true);
    expect(placeComplete({ position: 'church_treasurer', districtId: 12, churchId: null, districts })).toBe(false);
  });

  it('sends church_id for treasurers and a picked associate pastor, never for a district pastor', () => {
    expect(churchIdForRequest({ position: 'church_treasurer', districtId: 10, churchId: 100, districts })).toBe(100);
    expect(churchIdForRequest({ position: 'associate_pastor', districtId: 10, churchId: 101, districts })).toBe(101);
    expect(churchIdForRequest({ position: 'associate_pastor', districtId: 10, churchId: null, districts })).toBeUndefined();
    expect(churchIdForRequest({ position: 'district_pastor', districtId: 10, churchId: 100, districts })).toBeUndefined();
    expect(churchIdForRequest({ position: 'associate_pastor', districtId: 11, churchId: 100, districts })).toBeUndefined();
  });

  it('words church_required and church_not_in_district itself', () => {
    expect(registerErrorKey('church_required')).toBe('auth.err.church_required');
    expect(registerErrorKey('church_not_in_district')).toBe('auth.err.church_not_in_district');
    expect(registerErrorKey('validation_failed')).toBeNull();
  });
});
