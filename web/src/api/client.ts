import type { ApplyResponse, PreviewResponse } from '../types';

export const SYNC_CLIENT_REV = '6279b67c';

export class ApiError extends Error {}

async function parseResponse<T>(response: Response): Promise<T> {
  if (!response.ok) {
    let message = `Request failed with status ${response.status}`;
    try {
      const body = (await response.json()) as { error?: string };
      if (body.error) {
        message = body.error;
      }
    } catch {
    }
    throw new ApiError(message);
  }
  return (await response.json()) as T;
}

async function send(input: string, init: RequestInit): Promise<Response> {
  try {
    return await fetch(input, init);
  } catch {
    throw new ApiError('Cannot reach the server. Is the API running?');
  }
}

export async function previewFile(file: File): Promise<PreviewResponse> {
  const form = new FormData();
  form.append('file', file);
  return parseResponse<PreviewResponse>(await send('/api/preview', { method: 'POST', body: form }));
}

export async function applyImport(token: string): Promise<ApplyResponse> {
  return parseResponse<ApplyResponse>(
    await send('/api/apply', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
    }),
  );
}
