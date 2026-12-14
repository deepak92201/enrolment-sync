export const ACTIONS = ['create', 'update', 'unchanged', 'skip', 'conflict'] as const;
export type Action = (typeof ACTIONS)[number];

export const REASONS = [
  'ok',
  'invalid_email',
  'missing_field',
  'bad_date',
  'ends_before_start',
  'role_conflict_in_file',
  'stale_source',
  'duplicate_in_file',
] as const;
export type Reason = (typeof REASONS)[number];

export interface PreviewRow {
  line: number;
  action: Action;
  reason: Reason;
  detail: string;
  changed: string[];
  data: Record<string, string>;
}

export interface Summary {
  total: number;
  actions: Record<Action, number>;
  reasons: Partial<Record<Reason, number>>;
}

export interface PreviewResponse {
  token: string;
  rows: PreviewRow[];
  summary: Summary;
}

export interface ApplyResponse {
  summary: Summary;
}

export interface RowFilters {
  action: Action | 'all';
  reason: Reason | 'all';
  search: string;
}
