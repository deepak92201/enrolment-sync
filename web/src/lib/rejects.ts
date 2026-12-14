import type { PreviewRow } from '../types';
import { isReject } from './rows';

function escapeCell(value: string): string {
  return /[",\r\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value;
}

export function buildRejectsCsv(rows: PreviewRow[]): string {
  const rejects = rows.filter(isReject);
  const first = rejects[0];
  if (first === undefined) {
    return '';
  }
  const columns = Object.keys(first.data);
  const header = [...columns, 'reject_line', 'reject_action', 'reject_reason', 'reject_detail'];
  const lines = rejects.map((row) =>
    [
      ...columns.map((column) => row.data[column] ?? ''),
      String(row.line),
      row.action,
      row.reason,
      row.detail,
    ]
      .map(escapeCell)
      .join(','),
  );
  return [header.join(','), ...lines].join('\r\n') + '\r\n';
}

export function downloadCsv(filename: string, content: string): void {
  const url = URL.createObjectURL(new Blob([content], { type: 'text/csv;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}
