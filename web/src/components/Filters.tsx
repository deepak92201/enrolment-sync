import { ACTIONS, REASONS } from '../types';
import type { RowFilters } from '../types';

interface Props {
  filters: RowFilters;
  onChange: (filters: RowFilters) => void;
}

export function Filters({ filters, onChange }: Props) {
  return (
    <div className="row filters">
      <label>
        Action
        <select
          value={filters.action}
          onChange={(event) => onChange({ ...filters, action: event.target.value as RowFilters['action'] })}
        >
          <option value="all">all</option>
          {ACTIONS.map((action) => (
            <option key={action}>{action}</option>
          ))}
        </select>
      </label>
      <label>
        Reason
        <select
          value={filters.reason}
          onChange={(event) => onChange({ ...filters, reason: event.target.value as RowFilters['reason'] })}
        >
          <option value="all">all</option>
          {REASONS.map((reason) => (
            <option key={reason}>{reason}</option>
          ))}
        </select>
      </label>
      <label>
        Search
        <input
          type="search"
          placeholder="row, email, course, last name…"
          value={filters.search}
          onChange={(event) => onChange({ ...filters, search: event.target.value })}
        />
      </label>
    </div>
  );
}
