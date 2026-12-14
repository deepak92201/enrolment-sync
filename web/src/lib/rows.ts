import type { PreviewRow, RowFilters } from '../types';

export function filterRows(rows: PreviewRow[], filters: RowFilters): PreviewRow[] {
  const needle = filters.search.trim().toLowerCase();
  return rows.filter((row) => {
    if (filters.action !== 'all' && row.action !== filters.action) {
      return false;
    }
    if (filters.reason !== 'all' && row.reason !== filters.reason) {
      return false;
    }
    if (needle === '') {
      return true;
    }
    if (String(row.line) === needle) {
      return true;
    }
    return [row.data.email, row.data.course_code, row.data.last_name, row.detail].some((value) =>
      (value ?? '').toLowerCase().includes(needle),
    );
  });
}

export function isReject(row: PreviewRow): boolean {
  return row.action === 'skip' || row.action === 'conflict';
}
