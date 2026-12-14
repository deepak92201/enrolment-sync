<?php

declare(strict_types=1);

namespace EnrolmentSync\Http;

use EnrolmentSync\Database\Connection;
use EnrolmentSync\Domain\RowResult;
use EnrolmentSync\Import\ImportException;
use EnrolmentSync\Import\ImportLogger;
use EnrolmentSync\Import\ImportService;
use EnrolmentSync\Import\ImportSummary;
use Throwable;

final class Api
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param array<string, string> $env
     */
    public function __construct(private readonly array $env, private readonly string $uploadDir)
    {
    }

    /**
     * @param array<string, mixed> $files the $_FILES array
     */
    public function handle(string $method, string $path, array $files, string $body): void
    {
        try {
            match (true) {
                $method === 'GET' && $path === '/api/health' => $this->json(200, ['status' => 'ok']),
                $method === 'POST' && $path === '/api/preview' => $this->preview($files),
                $method === 'POST' && $path === '/api/apply' => $this->apply($body),
                str_starts_with($path, '/api/') => $this->json(404, ['error' => "No such endpoint: {$method} {$path}"]),
                default => $this->json(404, ['error' => 'Not found']),
            };
        } catch (HttpError $e) {
            $this->json($e->status, ['error' => $e->getMessage()]);
        } catch (ImportException $e) {
            $this->json(422, ['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            error_log((string) $e);
            $this->json(500, ['error' => 'Unexpected server error']);
        }
    }

    /**
     * @param array<string, mixed> $files
     */
    private function preview(array $files): void
    {
        $upload = $files['file'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpError(400, $this->uploadMessage((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE)));
        }
        $token = hash_file('sha256', $upload['tmp_name']);
        if (!is_dir($this->uploadDir) && !@mkdir($this->uploadDir, 0775, true) && !is_dir($this->uploadDir)) {
            throw new HttpError(500, 'Upload directory is not writable');
        }
        $stored = $this->storedPath($token);
        if (!is_file($stored) && !@move_uploaded_file($upload['tmp_name'], $stored) && !@copy($upload['tmp_name'], $stored)) {
            throw new HttpError(500, 'Could not store the uploaded file');
        }

        $rows = $this->service()->preview($stored);
        $rows->rewind();

        http_response_code(200);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo '{"token":"' . $token . '","rows":[';
        $summary = new ImportSummary();
        $first = true;
        foreach ($rows as $row) {
            $summary->add($row);
            echo ($first ? '' : ',') . json_encode($this->rowPayload($row), self::JSON_FLAGS);
            $first = false;
        }
        echo '],"summary":' . json_encode($summary->toArray(), self::JSON_FLAGS) . '}';
    }

    private function apply(string $body): void
    {
        $data = json_decode($body, true);
        $token = is_array($data) ? ($data['token'] ?? null) : null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw new HttpError(400, 'Request body must be JSON with the token returned by /api/preview');
        }
        $stored = $this->storedPath($token);
        if (!is_file($stored)) {
            throw new HttpError(404, 'Unknown token: preview the file first');
        }

        $summary = $this->service()->apply($stored);
        $this->json(200, ['summary' => $summary->toArray()]);
    }

    private function service(): ImportService
    {
        return new ImportService(
            Connection::create($this->env),
            new ImportLogger($this->env['LOG_FILE'] ?? 'php://stderr'),
            (int) ($this->env['IMPORT_LOCK_TIMEOUT_MS'] ?? 300000),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rowPayload(RowResult $row): array
    {
        return [
            'line' => $row->line,
            'action' => $row->action->value,
            'reason' => $row->reason->value,
            'detail' => $row->detail,
            'changed' => $row->changed,
            'data' => $row->raw,
        ];
    }

    private function storedPath(string $token): string
    {
        return rtrim($this->uploadDir, '/') . '/' . $token . '.csv';
    }

    private function uploadMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server upload limit',
            UPLOAD_ERR_NO_FILE => 'No file uploaded: send a multipart field named "file"',
            default => 'The upload failed, please try again',
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, self::JSON_FLAGS);
    }
}
