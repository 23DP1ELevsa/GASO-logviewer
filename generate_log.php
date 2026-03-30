<?php
declare(strict_types=1);

$outputFile = $argv[1] ?? __DIR__ . '/logs/huge.log';
$totalEntries = isset($argv[2]) ? (int)$argv[2] : 100000;
$selectedFormat = $argv[3] ?? 'custom_bracket';

if ($totalEntries < 1) {
    exit("Ierakstu skaitam jābūt lielākam par 0\n");
}

/*
 |--------------------------------------------------------
 | SAGATAVO IZVADES FAILU UN TESTA DATU AVOTUS
 |--------------------------------------------------------
 */
$supportedFormats = [
    'custom_bracket',
    'laravel',
    'apache_error',
    'nginx_error',
    'java_log',
    'iso8601_level',
    'json_log',
    'php_error',
    'syslog',
    'level_colon',
    'bracket_level',
    'custom_space_level',
    'apache_access',
    'unknown',
    'mixed',
    'showcase',
];

if (!in_array($selectedFormat, $supportedFormats, true)) {
    $allowed = implode(', ', $supportedFormats);
    exit("Neatbalstīts formāts. Atļautie: {$allowed}\n");
}

$dir = dirname($outputFile);
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$handle = fopen($outputFile, 'w');
if ($handle === false) {
    exit("Nevar atvērt izvades failu\n");
}

$levels = ['INFO', 'WARNING', 'ERROR', 'DEBUG', 'CRITICAL', 'NOTICE'];

$messages = [
    'User logged in successfully',
    'Disk usage is above 80 percent',
    'Database connection failed',
    'Worker heartbeat',
    'Payment service timeout',
    'Background task completed',
    'Memory usage is increasing',
    'API request failed',
    'Cache refreshed',
    'Session expired for user',
    'Login failed because password is invalid',
    'File uploaded successfully',
];

$continuationLines = [
    'Retrying operation...',
    'Validation passed',
    'Previous state restored',
    'Remote host responded slowly',
    'Additional debug information available',
    'Request payload stored for review',
    'Transaction queued for later processing',
    'Connection reopened',
    'Worker picked up the same task again',
    'Response body truncated',
    'Stack trace line: module/service.php:184',
    'Stack trace line: module/controller.php:61',
];

$startTs = strtotime('2025-01-01 00:00:00');
$services = ['apache', 'php-fpm', 'queue-worker', 'nginx', 'scheduler'];
$methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
$paths = ['/api/login', '/api/orders', '/health', '/dashboard', '/assets/app.js'];
$httpStatuses = [200, 201, 204, 400, 401, 403, 404, 422, 500, 502, 503];
$unknownMessages = [
    'Random line without clear format',
    'Something bad happened but format is weird',
    'FATAL exception while processing request',
    'Warn user session almost expired',
    'Info service started',
];

/*
 |--------------------------------------------------------
 | PALĪGFUNKCIJAS KONKRĒTU LOG FORMĀTU ĢENERĒŠANAI
 |--------------------------------------------------------
 */
function formatPhpErrorDate(int $timestamp): string
{
    return date('d-M-Y H:i:s', $timestamp);
}

function formatSyslogDate(int $timestamp): string
{
    return date('M j H:i:s', $timestamp);
}

function formatApacheErrorDate(int $timestamp): string
{
    return date('D M d H:i:s Y', $timestamp);
}

function formatJavaLogDate(int $timestamp): string
{
    return sprintf('%s,%03d', date('Y-m-d H:i:s', $timestamp), rand(0, 999));
}

function formatIso8601LogDate(int $timestamp): string
{
    return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
}

function buildLogEntryLine(
    string $format,
    int $timestamp,
    string $level,
    string $message,
    string $ip,
    array $services,
    array $methods,
    array $paths,
    array $httpStatuses,
    array $unknownMessages
): string {
    return match ($format) {
        'custom_bracket' => sprintf('%s [%s] %s from %s', date('Y-m-d H:i:s', $timestamp), $level, $message, $ip),
        'laravel' => sprintf('[%s] local.%s: %s from %s', date('Y-m-d H:i:s', $timestamp), $level, $message, $ip),
        'apache_error' => sprintf('[%s] [%s] %s from %s', formatApacheErrorDate($timestamp), strtolower($level), $message, $ip),
        'nginx_error' => sprintf('%s [%s] 1204#0: *17 %s, client: %s, server: localhost, request: "GET / HTTP/1.1"', date('Y/m/d H:i:s', $timestamp), strtolower($level === 'WARNING' ? 'warn' : $level), $message, $ip),
        'java_log' => sprintf('%s %s [main] com.example.LogViewer - %s from %s', formatJavaLogDate($timestamp), $level === 'NOTICE' ? 'INFO' : $level, $message, $ip),
        'iso8601_level' => sprintf('%s %s %s from %s', formatIso8601LogDate($timestamp), $level === 'NOTICE' ? 'INFO' : $level, $message, $ip),
        'json_log' => json_encode([
            'timestamp' => formatIso8601LogDate($timestamp),
            'level' => strtolower($level === 'WARNING' ? 'warn' : ($level === 'NOTICE' ? 'info' : $level)),
            'message' => $message . ' from ' . $ip,
        ], JSON_UNESCAPED_SLASHES),
        'php_error' => sprintf('[%s] %s: %s from %s', formatPhpErrorDate($timestamp), $level, $message, $ip),
        'syslog' => sprintf('%s server %s[%d]: %s from %s', formatSyslogDate($timestamp), $services[array_rand($services)], rand(100, 9999), $message, $ip),
        'level_colon' => sprintf('%s: %s from %s', $level, $message, $ip),
        'bracket_level' => sprintf('[%s] %s from %s', $level, $message, $ip),
        'custom_space_level' => sprintf('%s %s %s from %s', date('Y-m-d H:i:s', $timestamp), $level, $message, $ip),
        'apache_access' => sprintf(
            '%s - - [%s +0000] "%s %s HTTP/1.1" %d %d',
            $ip,
            date('d/M/Y:H:i:s', $timestamp),
            $methods[array_rand($methods)],
            $paths[array_rand($paths)],
            $httpStatuses[array_rand($httpStatuses)],
            rand(128, 65535)
        ),
        'unknown' => $unknownMessages[array_rand($unknownMessages)],
        default => sprintf('%s [%s] %s from %s', date('Y-m-d H:i:s', $timestamp), $level, $message, $ip),
    };
}

function getRandomBaseFormat(array $supportedFormats): string
{
    $baseFormats = array_values(array_filter(
        $supportedFormats,
        static fn (string $format): bool => !in_array($format, ['mixed', 'showcase'], true)
    ));

    return $baseFormats[array_rand($baseFormats)];
}

function shouldCreateContinuationLines(string $format): bool
{
    return !in_array($format, ['apache_access', 'json_log', 'unknown'], true);
}

function writeShowcaseLogs(
    $handle,
    int $totalEntries,
    int $startTs,
    array $levels,
    array $messages,
    array $services,
    array $methods,
    array $paths,
    array $httpStatuses,
    array $unknownMessages
): void {
    $showcaseFormats = [
        'custom_bracket',
        'laravel',
        'apache_error',
        'nginx_error',
        'java_log',
        'iso8601_level',
        'json_log',
        'php_error',
        'syslog',
        'level_colon',
        'bracket_level',
        'custom_space_level',
        'apache_access',
        'unknown',
    ];

    for ($i = 1; $i <= $totalEntries; $i++) {
        $ts = $startTs + $i;
        $level = $levels[array_rand($levels)];
        $message = $messages[array_rand($messages)];
        $ip = rand(1, 255) . '.' . rand(0, 255) . '.' . rand(0, 255) . '.' . rand(1, 255);
        $format = $showcaseFormats[(int)(($i - 1) / 8) % count($showcaseFormats)];

        fwrite(
            $handle,
            buildLogEntryLine(
                $format,
                $ts,
                $level,
                $message,
                $ip,
                $services,
                $methods,
                $paths,
                $httpStatuses,
                $unknownMessages
            ) . PHP_EOL
        );

        if ($i % 8 === 0) {
            fwrite($handle, PHP_EOL);
        }
    }
}

if ($selectedFormat === 'showcase') {
    writeShowcaseLogs(
        $handle,
        $totalEntries,
        $startTs,
        $levels,
        $messages,
        $services,
        $methods,
        $paths,
        $httpStatuses,
        $unknownMessages
    );

    fclose($handle);
    echo "Pabeigts: {$outputFile} ar {$totalEntries} ierakstiem ({$selectedFormat})\n";
    exit;
}

/*
 |--------------------------------------------------------
 | ĢENERĒ PAMATA IERAKSTUS UN DAŽREIZ PIEVIENO PAPILDRINDAS
 |--------------------------------------------------------
 */
for ($i = 1; $i <= $totalEntries; $i++) {
    $ts = $startTs + $i;
    $level = $levels[array_rand($levels)];
    $message = $messages[array_rand($messages)];

    $ip = rand(1, 255) . '.' . rand(0, 255) . '.' . rand(0, 255) . '.' . rand(1, 255);

    $entryFormat = $selectedFormat === 'mixed'
        ? getRandomBaseFormat($supportedFormats)
        : $selectedFormat;

    $firstLine = buildLogEntryLine(
        $entryFormat,
        $ts,
        $level,
        $message,
        $ip,
        $services,
        $methods,
        $paths,
        $httpStatuses,
        $unknownMessages
    );

    fwrite($handle, $firstLine . PHP_EOL);

    /*
     |--------------------------------------------------------
     | Dažiem ierakstiem pievieno papildrindas bez timestamp
     |--------------------------------------------------------
     */
    $shouldCreateMultiline = rand(1, 100) <= 30; // 30%

    if ($shouldCreateMultiline && shouldCreateContinuationLines($entryFormat)) {
        $extraLinesCount = rand(2, 6);

        for ($j = 1; $j <= $extraLinesCount; $j++) {
            $extraLine = $continuationLines[array_rand($continuationLines)];

            /*
             |------------------------------------------------
             | Dažreiz atkārto to pašu notikumu, kā tavā piemērā
             |------------------------------------------------
             */
            if (rand(1, 100) <= 40) {
                $extraLine = $message . ' from ' . $ip;
            }

            fwrite($handle, $extraLine . PHP_EOL);
        }
    }

    if ($i % 100000 === 0) {
        echo "Izveidoti: {$i} ieraksti\n";
    }
}

fclose($handle);

echo "Pabeigts: {$outputFile} ar {$totalEntries} ierakstiem ({$selectedFormat})\n";