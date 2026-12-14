<?php

declare(strict_types=1);

$path = $argv[1] ?? 'php://stdout';
$rows = (int) ($argv[2] ?? 200000);
$out = fopen($path, 'wb');
fputcsv($out, ['email', 'first_name', 'last_name', 'course_code', 'role', 'starts_at', 'ends_at', 'status', 'source_updated_at'], ',', '"', '');
$roles = ['student', 'teacher', 'assistant'];
for ($i = 1; $i <= $rows; $i++) {
    fputcsv($out, [
        "user{$i}@example.com",
        'first' . $i,
        'last' . $i,
        'COURSE' . ($i % 500),
        $roles[$i % 3],
        '2026-03-01T09:00:00',
        '2026-11-01T17:00:00',
        $i % 2 === 0 ? 'active' : 'suspended',
        '2026-02-01T08:00:00',
    ], ',', '"', '');
}
fclose($out);
