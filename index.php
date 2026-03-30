<?php
declare(strict_types=1);

$defaultLogFile = __DIR__ . '/logs/huge.log';

/*
 |------------------------------------------------------------
 | PAMATA PALĪGFUNKCIJAS TEKSTA APSTRĀDEI UN NORMALIZĒŠANAI
 |------------------------------------------------------------
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function normalizeLogLevel(string $level): string
{
    return match (strtoupper(trim($level))) {
        'EMERGENCY', 'ALERT', 'CRITICAL', 'FATAL' => 'CRITICAL',
        'ERROR', 'ERR' => 'ERROR',
        'WARNING', 'WARN' => 'WARNING',
        'NOTICE' => 'NOTICE',
        'INFO', 'INFORMATION' => 'INFO',
        'DEBUG', 'TRACE' => 'DEBUG',
        default => 'UNKNOWN',
    };
}

function detectLevelFromText(string $text): string
{
    $textUpper = strtoupper($text);

    if (str_contains($textUpper, 'EMERGENCY') || str_contains($textUpper, 'ALERT') || str_contains($textUpper, 'CRITICAL') || str_contains($textUpper, 'FATAL')) {
        return normalizeLogLevel('CRITICAL');
    }
    if (str_contains($textUpper, 'ERROR') || str_contains($textUpper, 'ERR')) {
        return normalizeLogLevel('ERROR');
    }
    if (str_contains($textUpper, 'WARNING') || str_contains($textUpper, 'WARN')) {
        return normalizeLogLevel('WARNING');
    }
    if (str_contains($textUpper, 'NOTICE')) {
        return normalizeLogLevel('NOTICE');
    }
    if (str_contains($textUpper, 'INFO') || str_contains($textUpper, 'INFORMATION')) {
        return normalizeLogLevel('INFO');
    }
    if (str_contains($textUpper, 'DEBUG') || str_contains($textUpper, 'TRACE')) {
        return normalizeLogLevel('DEBUG');
    }

    return 'UNKNOWN';
}

function convertCustomDateToIso(string $date): string
{
    $dateTime = DateTime::createFromFormat('d-M-Y', $date);

    if ($dateTime instanceof DateTime) {
        return $dateTime->format('Y-m-d');
    }

    return '';
}

function convertSyslogDateToIso(string $month, string $day, string $year): string
{
    $dateString = sprintf('%s %02d %s', $month, (int)$day, $year);
    $dateTime = DateTime::createFromFormat('M d Y', $dateString);

    if ($dateTime instanceof DateTime) {
        return $dateTime->format('Y-m-d');
    }

    return '';
}

function convertApacheErrorDateTime(string $datetime): ?DateTime
{
    $dateTime = DateTime::createFromFormat('D M d H:i:s Y', $datetime);

    if ($dateTime instanceof DateTime) {
        return $dateTime;
    }

    return null;
}

function convertDateTimeByFormats(string $datetime, array $formats): ?DateTime
{
    foreach ($formats as $format) {
        $dateTime = DateTime::createFromFormat($format, $datetime);

        if ($dateTime instanceof DateTime) {
            return $dateTime;
        }
    }

    try {
        return new DateTime($datetime);
    } catch (Exception) {
        return null;
    }
}

function buildParsedRowFromDateTime(?DateTime $dateTime, string $level, string $message, string $entry, string $format): array
{
    return [
        'datetime' => $dateTime instanceof DateTime ? $dateTime->format('Y-m-d H:i:s') : '',
        'date'     => $dateTime instanceof DateTime ? $dateTime->format('Y-m-d') : '',
        'time'     => $dateTime instanceof DateTime ? $dateTime->format('H:i:s') : '',
        'level'    => normalizeLogLevel($level),
        'message'  => $message,
        'raw'      => $entry,
        'format'   => $format,
    ];
}

function normalizeFilterTime(string $time): string
{
    $time = trim($time);

    if ($time === '') {
        return '';
    }

    if (preg_match('/^\d{2}:\d{2}$/', $time)) {
        return $time . ':00';
    }

    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
        return $time;
    }

    return '';
}

function getKnownLogFormats(): array
{
    return [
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
    ];
}

function isKnownLogStart(string $line): bool
{
    $line = ltrim($line);

    $patterns = [
        '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\s+\[[A-Z]+\]/',
        '/^\[\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\]\s+[\w\-.]+\.(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):/i',
        '/^\[[A-Z][a-z]{2}\s+[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}\s+\d{4}\]\s+\[(error|warn|warning|info|debug|critical|notice)\]\s+/i',
        '/^\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2}\s+\[(error|warn|warning|info|debug|critical|notice)\]\s+\d+\#\d+:/i',
        '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2},\d{3}\s+[A-Z]+\s+\[[^\]]+\]\s+[\w.$-]+\s+-\s+.+$/',
        '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+\-]\d{2}:\d{2})\s+[A-Z]+\s+.+$/',
        '/^\{.*"(?:timestamp|time|datetime)"\s*:\s*"[^"]+".*"(?:level|severity)"\s*:\s*"[^"]+".*"(?:message|msg|log)"\s*:\s*"[^"]+".*\}$/i',
        '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\s+(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\b/i',
        '/^\[\d{2}-[A-Za-z]{3}-\d{4}\s+\d{2}:\d{2}:\d{2}\]\s+[A-Z]+:/',
        '/^[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}\s+\S+\s+[\w\-\.\/]+(?:\[\d+\])?:/',
        '/^\d{1,3}(?:\.\d{1,3}){3}\s+\S+\s+\S+\s+\[\d{2}\/[A-Za-z]{3}\/\d{4}:\d{2}:\d{2}:\d{2}\s+[^\]]+\]/',
        '/^(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):\s+/i',
        '/^\[(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\]\s+/i',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $line)) {
            return true;
        }
    }

    return false;
}

/*
 |------------------------------------------------------------
 | NOTEIC IERAKSTA ROBEŽAS UN SADALA FAILU LOĢISKOS IERAKSTOS
 |------------------------------------------------------------
 */
function isStartOfLogEntry(string $line): bool
{
    return isKnownLogStart($line);
}

/*
 |------------------------------------------------------------
 | NOLASA FAILU KĀ LOĢISKOS IERAKSTUS, NEVIS VIENKĀRŠI RINDAS
 |------------------------------------------------------------
 */
function readLogicalLogEntries(string $filePath): Generator
{
    $file = fopen($filePath, 'r');

    if ($file === false) {
        return;
    }

    $currentEntry = '';

    while (($line = fgets($file)) !== false) {
        $line = rtrim($line, "\r\n");

        if ($line === '') {
            if ($currentEntry !== '') {
                $currentEntry .= "\n";
            }
            continue;
        }

        if (isStartOfLogEntry($line)) {
            if ($currentEntry !== '') {
                yield $currentEntry;
            }

            $currentEntry = $line;
        } else {
            $currentFirstLine = strtok($currentEntry, "\n") ?: '';

            if ($currentEntry !== '' && !isKnownLogStart($currentFirstLine)) {
                yield $currentEntry;
                $currentEntry = $line;
                continue;
            }

            if ($currentEntry === '') {
                $currentEntry = $line;
            } else {
                $currentEntry .= "\n" . $line;
            }
        }
    }

    if ($currentEntry !== '') {
        yield $currentEntry;
    }

    fclose($file);
}

/*
 |------------------------------------------------------------
 | PĀRVEIDO VIENU LOĢISKO IERAKSTU STRUKTURĒTOS DATOS
 |------------------------------------------------------------
 */
function parseUnknownLine(string $entry): ?array
{
    $entry = trim($entry);

    if ($entry === '') {
        return null;
    }

    return [
        'datetime' => '',
        'date'     => '',
        'time'     => '',
        'level'    => detectLevelFromText($entry),
        'message'  => $entry,
        'raw'      => $entry,
        'format'   => 'unknown',
    ];
}

function parseLogEntryUsingFormat(string $entry, string $format): ?array
{
    $entry = trim($entry);

    if ($entry === '') {
        return null;
    }

    $lines = preg_split("/\r\n|\n|\r/", $entry) ?: [];
    $firstLine = $lines[0] ?? '';
    $continuationLines = array_slice($lines, 1);

    $appendContinuation = static function (string $message) use ($continuationLines): string {
        if (count($continuationLines) === 0) {
            return $message;
        }

        return $message . "\n" . implode("\n", $continuationLines);
    };

    if ($format === 'custom_bracket') {
        $pattern = '/^(?<datetime>\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s+\[(?<level>[A-Z]+)\]\s+(?<message>.+)$/';

        if (preg_match($pattern, $firstLine, $matches)) {
            $datetime = $matches['datetime'];

            return [
                'datetime' => $datetime,
                'date'     => substr($datetime, 0, 10),
                'time'     => substr($datetime, 11, 8),
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($matches['message']),
                'raw'      => $entry,
                'format'   => 'custom_bracket',
            ];
        }
    }

    if ($format === 'laravel') {
        $pattern = '/^\[(?<datetime>\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+(?<channel>[\w\-.]+)\.(?<level>ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            $datetime = $matches['datetime'];
            $message = '[' . $matches['channel'] . '] ' . $matches['message'];

            return [
                'datetime' => $datetime,
                'date'     => substr($datetime, 0, 10),
                'time'     => substr($datetime, 11, 8),
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($message),
                'raw'      => $entry,
                'format'   => 'laravel',
            ];
        }
    }

    if ($format === 'apache_error') {
        $pattern = '/^\[(?<datetime>[A-Z][a-z]{2}\s+[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}\s+\d{4})\]\s+\[(?<level>error|warn|warning|info|debug|critical|notice)\]\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            $dateTime = convertApacheErrorDateTime($matches['datetime']);

            return buildParsedRowFromDateTime($dateTime, $matches['level'], $appendContinuation($matches['message']), $entry, 'apache_error');
        }
    }

    if ($format === 'nginx_error') {
        $pattern = '/^(?<datetime>\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2})\s+\[(?<level>error|warn|warning|info|debug|critical|notice)\]\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            $dateTime = convertDateTimeByFormats($matches['datetime'], ['Y/m/d H:i:s']);

            return buildParsedRowFromDateTime($dateTime, $matches['level'], $appendContinuation($matches['message']), $entry, 'nginx_error');
        }
    }

    if ($format === 'java_log') {
        $pattern = '/^(?<datetime>\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2},\d{3})\s+(?<level>[A-Z]+)\s+\[(?<thread>[^\]]+)\]\s+(?<logger>[\w.$-]+)\s+-\s+(?<message>.+)$/';

        if (preg_match($pattern, $firstLine, $matches)) {
            $dateTime = convertDateTimeByFormats($matches['datetime'], ['Y-m-d H:i:s,u', 'Y-m-d H:i:s,v']);
            $message = '[' . $matches['thread'] . '] ' . $matches['logger'] . ' - ' . $matches['message'];

            return buildParsedRowFromDateTime($dateTime, $matches['level'], $appendContinuation($message), $entry, 'java_log');
        }
    }

    if ($format === 'iso8601_level') {
        $pattern = '/^(?<datetime>\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+\-]\d{2}:\d{2}))\s+(?<level>[A-Z]+)\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            $dateTime = convertDateTimeByFormats($matches['datetime'], [DateTimeInterface::ATOM, 'Y-m-d\TH:i:s.vP', 'Y-m-d\TH:i:s.uP']);

            return buildParsedRowFromDateTime($dateTime, $matches['level'], $appendContinuation($matches['message']), $entry, 'iso8601_level');
        }
    }

    if ($format === 'json_log') {
        $decoded = json_decode($firstLine, true);

        if (is_array($decoded)) {
            $dateValue = '';

            foreach (['timestamp', 'time', 'datetime'] as $key) {
                if (isset($decoded[$key]) && is_string($decoded[$key])) {
                    $dateValue = $decoded[$key];
                    break;
                }
            }

            $levelValue = '';

            foreach (['level', 'severity'] as $key) {
                if (isset($decoded[$key]) && is_string($decoded[$key])) {
                    $levelValue = $decoded[$key];
                    break;
                }
            }

            $messageValue = '';

            foreach (['message', 'msg', 'log'] as $key) {
                if (isset($decoded[$key]) && is_string($decoded[$key])) {
                    $messageValue = $decoded[$key];
                    break;
                }
            }

            if ($dateValue !== '' && $levelValue !== '' && $messageValue !== '') {
                $dateTime = convertDateTimeByFormats($dateValue, [DateTimeInterface::ATOM, 'Y-m-d H:i:s', 'Y-m-d\TH:i:s.vP', 'Y-m-d\TH:i:s.uP']);

                return buildParsedRowFromDateTime($dateTime, $levelValue, $appendContinuation($messageValue), $entry, 'json_log');
            }
        }
    }

    if ($format === 'php_error') {
        $pattern = '/^\[(?<date>\d{2}-[A-Za-z]{3}-\d{4})\s+(?<time>\d{2}:\d{2}:\d{2})\]\s+(?<level>[A-Z]+):\s+(?<message>.+)$/';

        if (preg_match($pattern, $firstLine, $matches)) {
            $convertedDate = convertCustomDateToIso($matches['date']);

            return [
                'datetime' => $convertedDate !== '' ? $convertedDate . ' ' . $matches['time'] : '',
                'date'     => $convertedDate,
                'time'     => $matches['time'],
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($matches['message']),
                'raw'      => $entry,
                'format'   => 'php_error',
            ];
        }
    }

    if ($format === 'syslog') {
        $pattern = '/^(?<month>[A-Z][a-z]{2})\s+(?<day>\d{1,2})\s+(?<time>\d{2}:\d{2}:\d{2})\s+\S+\s+(?<service>[\w\-\.\/]+)(?:\[\d+\])?:\s+(?<message>.+)$/';

        if (preg_match($pattern, $firstLine, $matches)) {
            $year = date('Y');
            $convertedDate = convertSyslogDateToIso($matches['month'], $matches['day'], $year);
            $message = '[' . $matches['service'] . '] ' . $matches['message'];
            $message = $appendContinuation($message);

            return [
                'datetime' => $convertedDate !== '' ? $convertedDate . ' ' . $matches['time'] : '',
                'date'     => $convertedDate,
                'time'     => $matches['time'],
                'level'    => detectLevelFromText($message),
                'message'  => $message,
                'raw'      => $entry,
                'format'   => 'syslog',
            ];
        }
    }

    if ($format === 'level_colon') {
        $pattern = '/^(?<level>ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            return [
                'datetime' => '',
                'date'     => '',
                'time'     => '',
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($matches['message']),
                'raw'      => $entry,
                'format'   => 'level_colon',
            ];
        }
    }

    if ($format === 'bracket_level') {
        $pattern = '/^\[(?<level>ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\]\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            return [
                'datetime' => '',
                'date'     => '',
                'time'     => '',
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($matches['message']),
                'raw'      => $entry,
                'format'   => 'bracket_level',
            ];
        }
    }

    if ($format === 'custom_space_level') {
        $pattern = '/^(?<datetime>\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s+(?<level>ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\s+(?<message>.+)$/i';

        if (preg_match($pattern, $firstLine, $matches)) {
            $datetime = $matches['datetime'];

            return [
                'datetime' => $datetime,
                'date'     => substr($datetime, 0, 10),
                'time'     => substr($datetime, 11, 8),
                'level'    => normalizeLogLevel($matches['level']),
                'message'  => $appendContinuation($matches['message']),
                'raw'      => $entry,
                'format'   => 'custom_space_level',
            ];
        }
    }

    if ($format === 'apache_access') {
        $pattern = '/^(?<ip>\d{1,3}(?:\.\d{1,3}){3})\s+\S+\s+\S+\s+\[(?<date>\d{2}\/[A-Za-z]{3}\/\d{4}):(?<time>\d{2}:\d{2}:\d{2})\s+[^\]]+\]\s+"(?<method>[A-Z]+)\s+(?<url>[^"]+?)\s+HTTP\/[0-9.]+"\s+(?<status>\d{3})\s+(?<size>\d+|-)/';

        if (preg_match($pattern, $firstLine, $matches)) {
            $dateTime = DateTime::createFromFormat('d/M/Y', $matches['date']);
            $convertedDate = $dateTime instanceof DateTime ? $dateTime->format('Y-m-d') : '';

            $status = (int)$matches['status'];
            $level = 'INFO';

            if ($status >= 500) {
                $level = 'ERROR';
            } elseif ($status >= 400) {
                $level = 'WARNING';
            }

            $message = '[' . $matches['ip'] . '] ' . $matches['method'] . ' ' . $matches['url'] . ' (status ' . $matches['status'] . ')';
            $message = $appendContinuation($message);

            return [
                'datetime' => $convertedDate !== '' ? $convertedDate . ' ' . $matches['time'] : '',
                'date'     => $convertedDate,
                'time'     => $matches['time'],
                'level'    => $level,
                'message'  => $message,
                'raw'      => $entry,
                'format'   => 'apache_access',
            ];
        }
    }

    return null;
}

function parseLogEntryByFormat(string $entry, string $format): ?array
{
    return parseLogEntryUsingFormat($entry, $format) ?? parseUnknownLine($entry);
}

function parseLogEntryAuto(string $entry, string $preferredFormat = ''): ?array
{
    if ($preferredFormat !== '' && $preferredFormat !== 'mixed') {
        $parsed = parseLogEntryUsingFormat($entry, $preferredFormat);

        if ($parsed !== null) {
            return $parsed;
        }
    }

    foreach (getKnownLogFormats() as $format) {
        if ($format === $preferredFormat) {
            continue;
        }

        $parsed = parseLogEntryUsingFormat($entry, $format);

        if ($parsed !== null) {
            return $parsed;
        }
    }

    return parseUnknownLine($entry);
}

/*
 |------------------------------------------------------------
 | NOSAKA FORMĀTU, FILTRĒ IERAKSTUS UN APKOPO STATISTIKU
 |------------------------------------------------------------
 */
function detectLogFormat(string $filePath): string
{
    $formats = [
        'custom_bracket' => '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\s+\[[A-Z]+\]\s+.+$/',
        'laravel' => '/^\[\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\]\s+[\w\-.]+\.(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):\s+.+$/i',
        'apache_error' => '/^\[[A-Z][a-z]{2}\s+[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}\s+\d{4}\]\s+\[(error|warn|warning|info|debug|critical|notice)\]\s+.+$/i',
        'nginx_error' => '/^\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2}\s+\[(error|warn|warning|info|debug|critical|notice)\]\s+\d+\#\d+:\s+.+$/i',
        'java_log' => '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2},\d{3}\s+[A-Z]+\s+\[[^\]]+\]\s+[\w.$-]+\s+-\s+.+$/',
        'iso8601_level' => '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+\-]\d{2}:\d{2})\s+[A-Z]+\s+.+$/i',
        'json_log' => '/^\{.*"(?:timestamp|time|datetime)"\s*:\s*"[^"]+".*"(?:level|severity)"\s*:\s*"[^"]+".*"(?:message|msg|log)"\s*:\s*"[^"]+".*\}$/i',
        'php_error' => '/^\[\d{2}-[A-Za-z]{3}-\d{4}\s+\d{2}:\d{2}:\d{2}\]\s+[A-Z]+:\s+.+$/',
        'syslog' => '/^[A-Z][a-z]{2}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}\s+\S+\s+[\w\-\.\/]+(?:\[\d+\])?:\s+.+$/',
        'level_colon' => '/^(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE):\s+.+$/i',
        'bracket_level' => '/^\[(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\]\s+.+$/i',
        'custom_space_level' => '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\s+(ERROR|WARNING|INFO|DEBUG|CRITICAL|NOTICE)\s+.+$/i',
        'apache_access' => '/^\d{1,3}(?:\.\d{1,3}){3}\s+\S+\s+\S+\s+\[\d{2}\/[A-Za-z]{3}\/\d{4}:\d{2}:\d{2}:\d{2}\s+[^\]]+\]\s+"[A-Z]+\s+.+$/',
    ];

    $scores = array_fill_keys(array_keys($formats), 0);
    $checkedEntries = 0;
    $maxEntriesToCheck = 100;

    foreach (readLogicalLogEntries($filePath) as $entry) {
        $lines = preg_split("/\r\n|\n|\r/", $entry) ?: [];
        $firstLine = trim($lines[0] ?? '');

        if ($firstLine === '') {
            continue;
        }

        $checkedEntries++;

        foreach ($formats as $key => $pattern) {
            if (preg_match($pattern, $firstLine)) {
                $scores[$key]++;
            }
        }

        if ($checkedEntries >= $maxEntriesToCheck) {
            break;
        }
    }

    arsort($scores);
    $bestFormat = array_key_first($scores);

    if ($bestFormat === null || $scores[$bestFormat] === 0) {
        return 'unknown';
    }

    $matchedFormats = array_filter($scores, static fn (int $score): bool => $score > 0);

    if (count($matchedFormats) > 1) {
        return 'mixed';
    }

    return $bestFormat;
}

function getFormatDisplayName(string $format): string
{
    return match ($format) {
        'mixed' => 'Jaukts vairāku formātu logs',
        'custom_bracket' => 'Pielāgots formāts ar [LEVEL]',
        'laravel' => 'Laravel log formāts',
        'apache_error' => 'Apache error log formāts',
        'nginx_error' => 'Nginx error log formāts',
        'java_log' => 'Java log formāts',
        'iso8601_level' => 'ISO-8601 formāts ar līmeni',
        'json_log' => 'JSON log formāts',
        'php_error' => 'PHP kļūdu log formāts',
        'syslog' => 'Syslog formāts',
        'level_colon' => 'Formāts LEVEL: ziņa',
        'bracket_level' => 'Formāts [LEVEL] ziņa',
        'custom_space_level' => 'Formāts Datums Laiks LEVEL ziņa',
        'apache_access' => 'Apache access log formāts',
        default => 'Nezināms formāts',
    };
}

function rowMatchesFilters(array $row, array $filters): bool
{
    if ($filters['date_from'] !== '' && $row['date'] !== '' && $row['date'] < $filters['date_from']) {
        return false;
    }

    if ($filters['date_to'] !== '' && $row['date'] !== '' && $row['date'] > $filters['date_to']) {
        return false;
    }

    if ($filters['time_from'] !== '' && $row['time'] !== '' && $row['time'] < $filters['time_from']) {
        return false;
    }

    if ($filters['time_to'] !== '' && $row['time'] !== '' && $row['time'] > $filters['time_to']) {
        return false;
    }

    if ($filters['level'] !== '' && strtoupper($row['level']) !== strtoupper($filters['level'])) {
        return false;
    }

    if ($filters['search'] !== '') {
        $search = mb_strtolower($filters['search']);
        $message = mb_strtolower($row['message']);
        $raw = mb_strtolower($row['raw']);

        if (!str_contains($message, $search) && !str_contains($raw, $search)) {
            return false;
        }
    }

    return true;
}

function increaseStats(array &$stats, string $level): void
{
    switch ($level) {
        case 'ERROR':
            $stats['errors']++;
            break;
        case 'WARNING':
            $stats['warnings']++;
            break;
        case 'INFO':
            $stats['info']++;
            break;
        case 'DEBUG':
            $stats['debug']++;
            break;
        case 'CRITICAL':
            $stats['critical']++;
            break;
        case 'NOTICE':
            $stats['notice']++;
            break;
        default:
            $stats['unknown']++;
            break;
    }
}

function paginateFromStart(string $filePath, string $detectedFormat, array $filters, int $page, int $perPage): array
{
    $resultRows = [];
    $matchedTotal = 0;
    $scanned = 0;

    $stats = [
        'errors'    => 0,
        'warnings'  => 0,
        'info'      => 0,
        'debug'     => 0,
        'critical'  => 0,
        'notice'    => 0,
        'unknown'   => 0,
    ];

    $startIndex = ($page - 1) * $perPage;
    $endIndex = $startIndex + $perPage - 1;

    foreach (readLogicalLogEntries($filePath) as $entry) {
        $parsed = parseLogEntryAuto($entry, $detectedFormat);

        if ($parsed === null) {
            continue;
        }

        $scanned++;
        increaseStats($stats, $parsed['level']);

        if (rowMatchesFilters($parsed, $filters)) {
            if ($matchedTotal >= $startIndex && $matchedTotal <= $endIndex) {
                $resultRows[] = $parsed;
            }

            $matchedTotal++;
        }
    }

    return [
        'rows' => $resultRows,
        'matched_total' => $matchedTotal,
        'scanned' => $scanned,
        'stats' => $stats,
    ];
}

function paginateFromEnd(string $filePath, string $detectedFormat, array $filters, int $page, int $perPage): array
{
    $matchedRows = [];
    $scanned = 0;

    $stats = [
        'errors'    => 0,
        'warnings'  => 0,
        'info'      => 0,
        'debug'     => 0,
        'critical'  => 0,
        'notice'    => 0,
        'unknown'   => 0,
    ];

    foreach (readLogicalLogEntries($filePath) as $entry) {
        $parsed = parseLogEntryAuto($entry, $detectedFormat);

        if ($parsed === null) {
            continue;
        }

        $scanned++;
        increaseStats($stats, $parsed['level']);

        if (rowMatchesFilters($parsed, $filters)) {
            $matchedRows[] = $parsed;
        }
    }

    $matchedTotal = count($matchedRows);
    $matchedRows = array_reverse($matchedRows);

    $offset = ($page - 1) * $perPage;
    $pageRows = array_slice($matchedRows, $offset, $perPage);

    return [
        'rows' => $pageRows,
        'matched_total' => $matchedTotal,
        'scanned' => $scanned,
        'stats' => $stats,
    ];
}

function buildPageUrl(array $params, int $page): string
{
    $params['page'] = $page;
    return 'index.php?' . http_build_query($params);
}

function exportFilteredLogsAsTxt(string $filePath, string $detectedFormat, array $filters): void
{
    $lines = [];

    foreach (readLogicalLogEntries($filePath) as $entry) {
        $parsed = parseLogEntryAuto($entry, $detectedFormat);

        if ($parsed === null) {
            continue;
        }

        if (rowMatchesFilters($parsed, $filters)) {
            $lines[] = $parsed['raw'];
        }
    }

    $content = implode("\n\n", $lines);
    $filename = 'filtered_logs_' . date('Ymd_His') . '.txt';

    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($content));

    echo $content;
    exit;
}

$logFile = $_GET['log_file'] ?? $defaultLogFile;

$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to'   => $_GET['date_to'] ?? '',
    'time_from' => normalizeFilterTime($_GET['time_from'] ?? ''),
    'time_to'   => normalizeFilterTime($_GET['time_to'] ?? ''),
    'level'     => $_GET['level'] ?? '',
    'search'    => trim($_GET['search'] ?? ''),
];

$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 100;
$perPage = max(1, min($perPage, 1000));

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, $page);

$mode = $_GET['mode'] ?? 'head';
if (!in_array($mode, ['head', 'tail'], true)) {
    $mode = 'head';
}

$download = $_GET['download'] ?? '';

$errorMessage = '';
$rows = [];
$detectedFormat = 'unknown';
$matchedTotal = 0;
$totalPages = 1;

$stats = [
    'scanned'   => 0,
    'shown'     => 0,
    'errors'    => 0,
    'warnings'  => 0,
    'info'      => 0,
    'debug'     => 0,
    'critical'  => 0,
    'notice'    => 0,
    'unknown'   => 0,
];

/*
 |------------------------------------------------------------
 | APSTRĀDĀ PIEPRASĪJUMA PARAMETRUS UN SAGATAVO DATUS SKATAM
 |------------------------------------------------------------
 */
if ($logFile !== '') {
    if (!file_exists($logFile)) {
        $errorMessage = 'Norādītais log fails neeksistē.';
    } elseif (!is_readable($logFile)) {
        $errorMessage = 'Norādīto log failu nevar nolasīt.';
    } else {
        $detectedFormat = detectLogFormat($logFile);

        if ($download === 'txt') {
            exportFilteredLogsAsTxt($logFile, $detectedFormat, $filters);
        }

        $paginationResult = $mode === 'tail'
            ? paginateFromEnd($logFile, $detectedFormat, $filters, $page, $perPage)
            : paginateFromStart($logFile, $detectedFormat, $filters, $page, $perPage);

        $rows = $paginationResult['rows'];
        $matchedTotal = $paginationResult['matched_total'];
        $stats['scanned'] = $paginationResult['scanned'];
        $stats['shown'] = count($rows);

        foreach ($paginationResult['stats'] as $key => $value) {
            $stats[$key] = $value;
        }

        $totalPages = max(1, (int)ceil($matchedTotal / $perPage));

        if ($page > $totalPages) {
            $page = $totalPages;
        }
    }
}

$queryParams = [
    'log_file'  => $logFile,
    'date_from' => $filters['date_from'],
    'date_to'   => $filters['date_to'],
    'time_from' => $filters['time_from'],
    'time_to'   => $filters['time_to'],
    'level'     => $filters['level'],
    'search'    => $filters['search'],
    'per_page'  => $perPage,
    'mode'      => $mode,
];
?>
<!DOCTYPE html>
<html lang="lv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log failu apskates lietotne</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">
    <h1>Log failu apskates lietotne</h1>
    <p class="subtitle">
        Lietotne nolasa log failu, filtrē ierakstus un attēlo tos pa lapām.
    </p>

    <form method="GET" class="filter-form">
        <div class="form-group full-width">
            <label for="log_file">Log faila ceļš</label>
            <input
                type="text"
                id="log_file"
                name="log_file"
                value="<?= e($logFile) ?>"
                placeholder="Piemēram: C:/xampp/htdocs/log-viewer/logs/sample.log"
            >
        </div>

        <div class="form-group">
            <label for="date_from">No datuma</label>
            <input type="date" id="date_from" name="date_from" value="<?= e($filters['date_from']) ?>">
        </div>

        <div class="form-group">
            <label for="date_to">Līdz datumam</label>
            <input type="date" id="date_to" name="date_to" value="<?= e($filters['date_to']) ?>">
        </div>

        <div class="filter-section full-width">
            <div class="filter-section-title">Laika filtrācija</div>
            <div class="filter-section-subtitle">Norādi intervālu, piemēram no 08:00 līdz 12:30.</div>

            <div class="filter-section-grid">
                <div class="form-group">
                    <label for="time_from">No laika</label>
                    <input type="time" id="time_from" name="time_from" step="1" value="<?= e($filters['time_from']) ?>">
                </div>

                <div class="form-group">
                    <label for="time_to">Līdz laikam</label>
                    <input type="time" id="time_to" name="time_to" step="1" value="<?= e($filters['time_to']) ?>">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="level">Līmenis</label>
            <select id="level" name="level">
                <option value="">Visi</option>
                <option value="INFO" <?= $filters['level'] === 'INFO' ? 'selected' : '' ?>>INFO</option>
                <option value="WARNING" <?= $filters['level'] === 'WARNING' ? 'selected' : '' ?>>WARNING</option>
                <option value="ERROR" <?= $filters['level'] === 'ERROR' ? 'selected' : '' ?>>ERROR</option>
                <option value="DEBUG" <?= $filters['level'] === 'DEBUG' ? 'selected' : '' ?>>DEBUG</option>
                <option value="CRITICAL" <?= $filters['level'] === 'CRITICAL' ? 'selected' : '' ?>>CRITICAL</option>
                <option value="NOTICE" <?= $filters['level'] === 'NOTICE' ? 'selected' : '' ?>>NOTICE</option>
                <option value="UNKNOWN" <?= $filters['level'] === 'UNKNOWN' ? 'selected' : '' ?>>UNKNOWN</option>
            </select>
        </div>

        <div class="form-group">
            <label for="per_page">Ierakstu skaits lapā</label>
            <input type="number" id="per_page" name="per_page" min="1" max="1000" value="<?= e((string)$perPage) ?>">
        </div>

        <div class="form-group">
            <label for="mode">Skatīšanas virziens</label>
            <select id="mode" name="mode">
                <option value="head" <?= $mode === 'head' ? 'selected' : '' ?>>No faila sākuma</option>
                <option value="tail" <?= $mode === 'tail' ? 'selected' : '' ?>>No faila beigām</option>
            </select>
        </div>

        <div class="form-group full-width">
            <label for="search">Meklēt tekstu</label>
            <input
                type="text"
                id="search"
                name="search"
                value="<?= e($filters['search']) ?>"
                placeholder="Piemēram: database, login, timeout"
            >
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Filtrēt</button>
            <a href="index.php" class="btn btn-secondary">Notīrīt filtrus</a>

            <?php if ($errorMessage === '' && $matchedTotal > 0): ?>
                <a
                    href="<?= e('index.php?' . http_build_query(array_merge($queryParams, ['download' => 'txt']))) ?>"
                    class="btn btn-success"
                >
                    Lejupielādēt .txt atskaiti
                </a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error">
            <?= e($errorMessage) ?>
        </div>
    <?php else: ?>
        <div class="info-summary">
            <div class="info-box">
                <div class="info-box-label">Automātiski noteiktais formāts</div>
                <div class="info-box-value">
                    <?= e(getFormatDisplayName($detectedFormat)) ?>
                </div>
            </div>

            <div class="info-box">
                <div class="info-box-label">Kopā atrasts pēc filtriem</div>
                <div class="info-box-value">
                    <?= e((string)$matchedTotal) ?>
                </div>
            </div>

            <div class="info-box">
                <div class="info-box-label">Pašreizējā lapa</div>
                <div class="info-box-value">
                    <?= e((string)$page) ?> / <?= e((string)$totalPages) ?>
                </div>
            </div>
        </div>
        <div class="stats-grid">
            <div class="stat-card">
                <span class="stat-number"><?= $stats['scanned'] ?></span>
                <span class="stat-label">Nolasīti ieraksti</span>
            </div>

            <div class="stat-card">
                <span class="stat-number"><?= $stats['shown'] ?></span>
                <span class="stat-label">Parādīti lapā</span>
            </div>

            <div class="stat-card error-card">
                <span class="stat-number"><?= $stats['errors'] ?></span>
                <span class="stat-label">ERROR</span>
            </div>

            <div class="stat-card warning-card">
                <span class="stat-number"><?= $stats['warnings'] ?></span>
                <span class="stat-label">WARNING</span>
            </div>

            <div class="stat-card info-card">
                <span class="stat-number"><?= $stats['info'] ?></span>
                <span class="stat-label">INFO</span>
            </div>

            <div class="stat-card debug-card">
                <span class="stat-number"><?= $stats['debug'] ?></span>
                <span class="stat-label">DEBUG</span>
            </div>

            <div class="stat-card critical-card">
                <span class="stat-number"><?= $stats['critical'] ?></span>
                <span class="stat-label">CRITICAL</span>
            </div>

            <div class="stat-card notice-card">
                <span class="stat-number"><?= $stats['notice'] ?></span>
                <span class="stat-label">NOTICE</span>
            </div>

            <div class="stat-card unknown-card">
                <span class="stat-number"><?= $stats['unknown'] ?></span>
                <span class="stat-label">UNKNOWN</span>
            </div>
        </div>
        <div class="pagination" style="margin-bottom: 20px; display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($page > 1): ?>
                <a class="btn btn-secondary" href="<?= e(buildPageUrl($queryParams, 1)) ?>">Pirmā</a>
                <a class="btn btn-secondary" href="<?= e(buildPageUrl($queryParams, $page - 1)) ?>">Iepriekšējā</a>
            <?php endif; ?>

            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);

            for ($p = $startPage; $p <= $endPage; $p++):
            ?>
                <?php if ($p === $page): ?>
                    <span class="btn btn-primary"><?= e((string)$p) ?></span>
                <?php else: ?>
                    <a class="btn btn-secondary" href="<?= e(buildPageUrl($queryParams, $p)) ?>"><?= e((string)$p) ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a class="btn btn-secondary" href="<?= e(buildPageUrl($queryParams, $page + 1)) ?>">Nākamā</a>
                <a class="btn btn-secondary" href="<?= e(buildPageUrl($queryParams, $totalPages)) ?>">Pēdējā</a>
            <?php endif; ?>
        </div>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Datums</th>
                        <th>Laiks</th>
                        <th>Līmenis</th>
                        <th>Ziņojums</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <tr class="log-row level-<?= e(strtolower($row['level'])) ?>">
                            <td><?= e($row['date']) ?></td>
                            <td><?= e($row['time']) ?></td>
                            <td>
                                <span class="badge badge-<?= e(strtolower($row['level'])) ?>">
                                    <?= e($row['level']) ?>
                                </span>
                            </td>
                            <td><pre class="log-message"><?= e($row['message']) ?></pre></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="empty-cell">
                            Nav atrasts neviens ieraksts pēc izvēlētajiem kritērijiem.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>

</body>
</html>