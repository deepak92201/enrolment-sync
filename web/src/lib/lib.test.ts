import { describe, expect, it } from 'vitest';
import type { PreviewRow } from '../types';
import { buildRejectsCsv } from './rejects';
import { filterRows } from './rows';

function row(overrides: Partial<PreviewRow>): PreviewRow {
  return {
    line: 1,
    action: 'create',
    reason: 'ok',
    detail: '',
    changed: [],
    data: { email: 'a@example.com', course_code: 'CS101', last_name: 'Doe' },
    ...overrides,
  };
}

describe('filterRows', () => {
  const rows = [
    row({ line: 1 }),
    row({ line: 2, action: 'skip', reason: 'invalid_email', data: { email: 'bad', course_code: 'BIO150', last_name: 'Roe' } }),
    row({ line: 3, action: 'conflict', reason: 'role_conflict_in_file' }),
  ];

  it('filters by action and reason together', () => {
    const result = filterRows(rows, { action: 'skip', reason: 'invalid_email', search: '' });
    expect(result.map((r) => r.line)).toEqual([2]);
  });

  it('searches email, course and row number', () => {
    expect(filterRows(rows, { action: 'all', reason: 'all', search: 'bio' }).map((r) => r.line)).toEqual([2]);
    expect(filterRows(rows, { action: 'all', reason: 'all', search: '3' }).map((r) => r.line)).toEqual([3]);
  });
});

describe('buildRejectsCsv', () => {
  it('contains only skipped and conflicting rows with the reason appended', () => {
    const csv = buildRejectsCsv([
      row({ line: 1 }),
      row({ line: 2, action: 'skip', reason: 'missing_field', detail: 'last_name is empty', data: { email: 'x@example.com', last_name: '' } }),
    ]);
    expect(csv).toBe(
      'email,last_name,reject_line,reject_action,reject_reason,reject_detail\r\n' +
        'x@example.com,,2,skip,missing_field,last_name is empty\r\n',
    );
  });

  it('quotes cells containing commas and quotes', () => {
    const csv = buildRejectsCsv([
      row({ line: 5, action: 'skip', reason: 'bad_date', detail: 'say "no", ok', data: { notes: 'a,b' } }),
    ]);
    expect(csv).toContain('"a,b"');
    expect(csv).toContain('"say ""no"", ok"');
  });

  it('is empty when nothing needs fixing', () => {
    expect(buildRejectsCsv([row({})])).toBe('');
  });
});
