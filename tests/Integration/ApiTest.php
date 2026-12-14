<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\DatabaseTestCase;

final class ApiTest extends DatabaseTestCase
{
    /** @var resource|null */
    private $server;
    private string $uploads;
    private int $port;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads = sys_get_temp_dir() . '/sync-uploads-' . bin2hex(random_bytes(4));
        $this->port = random_int(20000, 40000);
        $root = dirname(__DIR__, 2);
        $this->server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$this->port}", '-t', $root . '/public', $root . '/public/index.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            self::dbEnv() + ['UPLOAD_DIR' => $this->uploads, 'LOG_FILE' => '/dev/null'] + (getenv() ?: [])
        );
        for ($i = 0; $i < 50 && @file_get_contents("http://127.0.0.1:{$this->port}/api/health") === false; $i++) {
            usleep(100000);
        }
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        foreach (glob($this->uploads . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->uploads);
        parent::tearDown();
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function request(string $method, string $path, string $body, string $contentType): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "Content-Type: {$contentType}\r\n",
            'content' => $body,
            'ignore_errors' => true,
        ]]);
        $response = file_get_contents("http://127.0.0.1:{$this->port}{$path}", false, $context);
        preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0], $m);

        return [(int) $m[1], json_decode((string) $response, true)];
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function upload(string $csvPath): array
    {
        $boundary = 'b' . bin2hex(random_bytes(8));
        $body = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"x.csv\"\r\n"
            . "Content-Type: text/csv\r\n\r\n" . file_get_contents($csvPath) . "\r\n--{$boundary}--\r\n";

        return $this->request('POST', '/api/preview', $body, "multipart/form-data; boundary={$boundary}");
    }

    public function testPreviewThenApplyWritesTheRowsThatWerePreviewed(): void
    {
        [$status, $preview] = $this->upload($this->csvFile([[], ['email' => 'bad']]));

        self::assertSame(200, $status);
        self::assertSame(['create', 'skip'], array_column($preview['rows'], 'action'));
        self::assertSame('invalid_email', $preview['rows'][1]['reason']);
        self::assertSame('bad', $preview['rows'][1]['data']['email']);
        self::assertSame(1, $preview['summary']['actions']['create']);
        self::assertSame(0, $this->rowCount());

        [$status, $applied] = $this->request('POST', '/api/apply', json_encode(['token' => $preview['token']]), 'application/json');

        self::assertSame(200, $status);
        self::assertSame(1, $applied['summary']['actions']['create']);
        self::assertSame(1, $this->rowCount());
    }

    public function testApplyingTheSameTokenTwiceIsIdempotent(): void
    {
        [, $preview] = $this->upload($this->csvFile([[]]));
        $body = json_encode(['token' => $preview['token']]);

        $this->request('POST', '/api/apply', $body, 'application/json');
        [, $second] = $this->request('POST', '/api/apply', $body, 'application/json');

        self::assertSame(1, $second['summary']['actions']['unchanged']);
        self::assertSame(1, $this->rowCount());
    }

    public function testApplyRefusesAnUnknownToken(): void
    {
        [$status, $body] = $this->request('POST', '/api/apply', json_encode(['token' => str_repeat('a', 64)]), 'application/json');

        self::assertSame(404, $status);
        self::assertArrayHasKey('error', $body);
    }

    public function testApplyRejectsAMalformedRequest(): void
    {
        [$status] = $this->request('POST', '/api/apply', '{"token":"../../etc/passwd"}', 'application/json');

        self::assertSame(400, $status);
    }

    public function testPreviewWithoutAFileIsABadRequest(): void
    {
        [$status] = $this->request('POST', '/api/preview', '', 'multipart/form-data; boundary=x');

        self::assertSame(400, $status);
    }

    public function testPreviewOfAFileWithoutTheRequiredColumnsIsReportedAsUnprocessable(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($file, "foo\n1\n");

        [$status, $body] = $this->upload($file);
        unlink($file);

        self::assertSame(422, $status);
        self::assertStringContainsString('missing required column', $body['error']);
    }
}
