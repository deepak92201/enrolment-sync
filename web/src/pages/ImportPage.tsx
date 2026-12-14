import { useMemo, useState } from 'react';
import { applyImport, previewFile } from '../api/client';
import { Filters } from '../components/Filters';
import { PreviewTable } from '../components/PreviewTable';
import { SummaryBar } from '../components/SummaryBar';
import { UploadForm } from '../components/UploadForm';
import { buildRejectsCsv, downloadCsv } from '../lib/rejects';
import { filterRows, isReject } from '../lib/rows';
import type { PreviewResponse, RowFilters, Summary } from '../types';

const NO_FILTERS: RowFilters = { action: 'all', reason: 'all', search: '' };

type Stage = 'idle' | 'previewing' | 'previewed' | 'applying' | 'applied';

export function ImportPage() {
  const [stage, setStage] = useState<Stage>('idle');
  const [preview, setPreview] = useState<PreviewResponse | null>(null);
  const [result, setResult] = useState<Summary | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [filters, setFilters] = useState<RowFilters>(NO_FILTERS);

  const rows = useMemo(() => (preview ? filterRows(preview.rows, filters) : []), [preview, filters]);
  const rejectCount = useMemo(() => (preview ? preview.rows.filter(isReject).length : 0), [preview]);

  async function runPreview(file: File) {
    setStage('previewing');
    setError(null);
    setResult(null);
    setPreview(null);
    setFilters(NO_FILTERS);
    try {
      setPreview(await previewFile(file));
      setStage('previewed');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Preview failed');
      setStage('idle');
    }
  }

  async function runApply() {
    if (!preview) {
      return;
    }
    setStage('applying');
    setError(null);
    try {
      setResult((await applyImport(preview.token)).summary);
      setStage('applied');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Apply failed');
      setStage('previewed');
    }
  }

  const changes = preview ? preview.summary.actions.create + preview.summary.actions.update : 0;
  const busy = stage === 'previewing' || stage === 'applying';

  return (
    <main>
      <h1>Enrolment Sync</h1>
      <p className="muted">Upload a CSV, review what would change, then apply it. Nothing is written until you apply.</p>

      <UploadForm busy={busy} onPreview={runPreview} />
      {error && (
        <p role="alert" className="error">
          {error}
        </p>
      )}

      {preview && stage !== 'idle' && (
        <section>
          <h2>Preview</h2>
          <SummaryBar
            summary={preview.summary}
            active={filters.action}
            onSelect={(action) => setFilters({ ...filters, action })}
          />
          <div className="row">
            <button
              type="button"
              disabled={busy || stage === 'applied' || changes === 0}
              onClick={runApply}
            >
              {stage === 'applying'
                ? 'Applying…'
                : `Apply import (${preview.summary.actions.create} create, ${preview.summary.actions.update} update)`}
            </button>
            <button
              type="button"
              className="secondary"
              disabled={rejectCount === 0}
              onClick={() => downloadCsv('rejects.csv', buildRejectsCsv(preview.rows))}
            >
              Download rejects.csv ({rejectCount})
            </button>
          </div>

          {stage === 'applied' && result && (
            <div className="card result" role="status">
              <h3>Import applied</h3>
              <p>
                {result.actions.create} created, {result.actions.update} updated, {result.actions.unchanged} unchanged,{' '}
                {result.actions.skip} skipped, {result.actions.conflict} in conflict.
              </p>
              <p className="muted">
                Counts come from the database state at apply time. Skipped and conflicting rows were not written;
                fix them in rejects.csv and import again.
              </p>
            </div>
          )}

          <Filters filters={filters} onChange={setFilters} />
          <PreviewTable rows={rows} />
        </section>
      )}
    </main>
  );
}
