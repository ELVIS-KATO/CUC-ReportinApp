/** The phone fill screen: thousand separators while reading, and the sender's name previewed on a draft (L135). */
import { describe, expect, it } from 'vitest';

import { senderPreview } from '../src/features/forms/autoValues';
import { groupDigits } from '../src/features/forms/numberFormat';

describe('groupDigits', () => {
  it('groups the integer part by thousands in English and Luganda', () => {
    expect(groupDigits('5150000', 'en')).toBe('5,150,000');
    expect(groupDigits(5150000, 'lg')).toBe('5,150,000');
    expect(groupDigits('999', 'en')).toBe('999');
    expect(groupDigits('1000', 'en')).toBe('1,000');
    expect(groupDigits('0', 'en')).toBe('0');
  });
  it('keeps the sign, the digits after the point and a percent sign exactly as given', () => {
    expect(groupDigits('-1234567.50', 'en')).toBe('-1,234,567.50');
    expect(groupDigits('1234.123456', 'en')).toBe('1,234.123456');
    expect(groupDigits('12500.5%', 'en')).toBe('12,500.5%');
  });
  it('leaves text, dates, a half-typed number and nothing alone', () => {
    expect(groupDigits('2026-11', 'en')).toBe('2026-11');
    expect(groupDigits('Masuliita', 'en')).toBe('Masuliita');
    expect(groupDigits('12.', 'en')).toBe('12.');
    expect(groupDigits('', 'en')).toBe('');
    expect(groupDigits(null, 'en')).toBe('');
    expect(groupDigits(undefined, 'en')).toBe('');
  });
  it('is display only: stripping the separators gives back the plain number that is stored', () => {
    const shown = groupDigits('5150000', 'en');
    expect(Number(shown.replace(/[^0-9.\-]/g, ''))).toBe(5150000);
  });
});

describe('senderPreview', () => {
  const leader = { type: 'auto', source: 'pastor.name' };
  it('names the signed-in user for the sender field when the server sent no value', () => {
    expect(senderPreview(leader, {}, 'a.leader', 'Joy Kavuma')).toBe('Joy Kavuma');
    expect(senderPreview({ type: 'auto', source: 'submitter.name' }, undefined, 'a.leader', ' Joy Kavuma ')).toBe('Joy Kavuma');
  });
  it('shows nothing when the server sent the value, there is no name, or the field is not the sender', () => {
    expect(senderPreview(leader, { 'a.leader': 'Pr. Jane Doe' }, 'a.leader', 'Joy Kavuma')).toBeNull();
    expect(senderPreview(leader, {}, 'a.leader', '')).toBeNull();
    expect(senderPreview(leader, {}, 'a.leader', undefined)).toBeNull();
    expect(senderPreview({ type: 'auto', source: 'district.name' }, {}, 'a.district', 'Joy Kavuma')).toBeNull();
    expect(senderPreview({ type: 'text', source: 'pastor.name' }, {}, 'a.leader', 'Joy Kavuma')).toBeNull();
    expect(senderPreview({ type: 'auto' }, {}, 'a.leader', 'Joy Kavuma')).toBeNull();
  });
});

import { printNumber, roundHalfAway } from '../src/features/forms/fieldValue';

describe('read-only whole-number rounding matches the print (half away from zero)', () => {
  it('rounds a negative half away from zero, as PHP round() does', () => {
    expect(roundHalfAway(-2.5, 0)).toBe(-3);
    expect(roundHalfAway(-1234.5, 0)).toBe(-1235);
    expect(roundHalfAway(2.5, 0)).toBe(3);
    expect(groupDigits(String(roundHalfAway(-1234.5, 0)), 'en')).toBe('-1,235');
    expect(printNumber({ decimals: 0 }, 'decimal', -1234.5)).toBe('-1235');
  });
});
