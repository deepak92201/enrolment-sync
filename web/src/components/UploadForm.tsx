import { useState } from 'react';

interface Props {
  busy: boolean;
  onPreview: (file: File) => void;
}

export function UploadForm({ busy, onPreview }: Props) {
  const [file, setFile] = useState<File | null>(null);

  return (
    <form
      className="card row"
      onSubmit={(event) => {
        event.preventDefault();
        if (file) {
          onPreview(file);
        }
      }}
    >
      <input
        type="file"
        accept=".csv,text/csv"
        disabled={busy}
        onChange={(event) => setFile(event.target.files?.[0] ?? null)}
      />
      <button type="submit" disabled={busy || file === null}>
        {busy ? 'Working…' : 'Preview import'}
      </button>
    </form>
  );
}
