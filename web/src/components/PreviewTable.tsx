import type { PreviewRow } from '../types';

const MAX_RENDERED_ROWS = 500;

interface Props {
  rows: PreviewRow[];
}

export function PreviewTable({ rows }: Props) {
  const visible = rows.slice(0, MAX_RENDERED_ROWS);

  return (
    <>
      <p className="muted">
        Showing {visible.length} of {rows.length} matching rows
        {rows.length > visible.length ? ' (narrow the filters to see the rest)' : ''}.
      </p>
      <table>
        <thead>
          <tr>
            <th>Row</th>
            <th>Action</th>
            <th>Reason</th>
            <th>Email</th>
            <th>Course</th>
            <th>Role</th>
            <th>What / why</th>
          </tr>
        </thead>
        <tbody>
          {visible.map((row) => (
            <tr key={row.line}>
              <td>{row.line}</td>
              <td>
                <span className={`badge action-${row.action}`}>{row.action}</span>
              </td>
              <td>
                <code>{row.reason}</code>
              </td>
              <td>{row.data.email}</td>
              <td>{row.data.course_code}</td>
              <td>{row.data.role}</td>
              <td>{row.changed.length > 0 ? `changes: ${row.changed.join(', ')}` : row.detail}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </>
  );
}
