import { ACTIONS } from '../types';
import type { Action, Summary } from '../types';

interface Props {
  summary: Summary;
  active: Action | 'all';
  onSelect: (action: Action | 'all') => void;
}

export function SummaryBar({ summary, active, onSelect }: Props) {
  return (
    <div className="summary">
      <button type="button" className={active === 'all' ? 'chip active' : 'chip'} onClick={() => onSelect('all')}>
        all <strong>{summary.total}</strong>
      </button>
      {ACTIONS.map((action) => (
        <button
          type="button"
          key={action}
          className={`chip action-${action}${active === action ? ' active' : ''}`}
          onClick={() => onSelect(action)}
        >
          {action} <strong>{summary.actions[action]}</strong>
        </button>
      ))}
    </div>
  );
}
