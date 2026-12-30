<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Display Logs — log folder reader.
 * Original zenX code. Admin-only; reads files inside the store logs
 * folder and nowhere else.
 *
 * Safety rules enforced here:
 *  - Only plain *.log basenames are accepted (no slashes, no "..").
 *  - The resolved real path must stay inside the real logs directory,
 *    so symlinks pointing out of the folder are never followed.
 *  - Reads are capped: huge logs are tail-read (last bytes only).
 *  - Display/download text is redacted by default (passwords, tokens,
 *    keys, Authorization headers, URL userinfo).
 */
class ZenxDisplayLogsManager
{
    public const VERSION = 'v1.0.4';
    /** Max bytes read from the tail of one log for viewing. */
    public const MAX_VIEW_BYTES = 5242880;   // 5 MB
    /** Max bytes streamed for a (redacted) download. */
    public const MAX_DOWNLOAD_BYTES = 10485760; // 10 MB
    /** Max parsed entries kept in memory for one view. */
    public const MAX_ENTRIES = 20000;

    public const SEVERITIES = ['fatal', 'warning', 'notice', 'deprecated', 'other'];

    public static function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public static function boolSetting(string $key, bool $default): bool
    {
        if (!defined($key)) return $default;
        $v = strtolower(trim((string)constant($key)));
        if (in_array($v, ['true', '1', 'yes', 'on'], true)) return true;
        if (in_array($v, ['false', '0', 'no', 'off', ''], true)) return false;
        return $default;
    }

    public static function intSetting(string $key, int $default, int $min, int $max): int
    {
        if (!defined($key)) return $default;
        return max($min, min($max, (int)constant($key)));
    }

    /** Absolute path of the store logs directory (no trailing slash), or ''. */
    public static function logsDir(): string
    {
        $candidates = [];
        if (defined('DIR_FS_CATALOG')) $candidates[] = DIR_FS_CATALOG . 'logs';
        if (defined('DIR_FS_LOGS')) $candidates[] = rtrim((string)DIR_FS_LOGS, '/');
        foreach ($candidates as $dir) {
            $real = realpath($dir);
            if ($real !== false && is_dir($real)) return $real;
        }
        return '';
    }

    /** admin | catalog | other, from the file name alone. */
    public static function classify(string $name): string
    {
        if (preg_match('/^myDEBUG-adm-/i', $name)) return 'admin';
        if (preg_match('/^myDEBUG[-_]/i', $name)) return 'catalog';
        return 'other';
    }

    /**
     * Resolve a requested log name to a safe absolute path, or null.
     * Rejects anything that is not a plain .log basename inside logs/.
     */
    public static function resolveSafe(string $name): ?string
    {
        $dir = self::logsDir();
        if ($dir === '') return null;
        $name = trim($name);
        // Plain basename only: no directory separators, no traversal,
        // no null bytes, must end in .log.
        if ($name === '' || $name !== basename($name)
            || strpos($name, '/') !== false || strpos($name, '\\') !== false
            || strpos($name, '..') !== false || strpos($name, "\0") !== false
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.log$/i', $name)) {
            return null;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path)) return null;
        // Never follow a symlink (or any path trick) out of logs/.
        $real = realpath($path);
        if ($real === false) return null;
        if (strpos($real, $dir . DIRECTORY_SEPARATOR) !== 0) return null;
        if (!preg_match('/\.log$/i', $real)) return null;
        return $real;
    }

    /**
     * List log files, newest first.
     * Each row: name, path, size, mtime, type (admin/catalog/other).
     * Symlinks resolving outside logs/ are skipped entirely.
     */
    public static function listLogs(bool $showAdmin, bool $showCatalog, bool $showOther): array
    {
        $dir = self::logsDir();
        if ($dir === '') return [];
        $names = scandir($dir);
        if ($names === false) return [];
        $rows = [];
        foreach ($names as $name) {
            if (!preg_match('/\.log$/i', $name)) continue;
            $type = self::classify($name);
            if ($type === 'admin' && !$showAdmin) continue;
            if ($type === 'catalog' && !$showCatalog) continue;
            if ($type === 'other' && !$showOther) continue;
            $path = self::resolveSafe($name);
            if ($path === null) continue;
            $rows[] = [
                'name' => $name,
                'path' => $path,
                'size' => (int)@filesize($path),
                'mtime' => (int)@filemtime($path),
                'type' => $type,
            ];
        }
        usort($rows, static function ($a, $b) {
            return ($b['mtime'] <=> $a['mtime']) ?: strcmp($a['name'], $b['name']);
        });
        return $rows;
    }

    /** Severity of one log entry, from its text. */
    public static function severityOf(string $text): string
    {
        if (preg_match('/\b(Fatal error|Parse error|PHP Fatal|Uncaught|Stack trace)/i', $text)
            && preg_match('/(Fatal error|Parse error|PHP Fatal|Uncaught)/i', $text)) {
            return 'fatal';
        }
        if (preg_match('/\bDeprecated\b/i', $text)) return 'deprecated';
        if (preg_match('/\bWarning\b/i', $text)) return 'warning';
        if (preg_match('/\b(Notice|Strict Standards)\b/i', $text)) return 'notice';
        return 'other';
    }

    /**
     * Redact credential-looking values: password/token/key assignments
     * (query string, key=value, key: value, 'key' => 'value'),
     * Authorization headers and URL userinfo passwords.
     */
    public static function redact(string $text): string
    {
        $text = preg_replace(
            '/(Authorization\s*:\s*)(Bearer|Basic)\s+\S+/i',
            '$1$2 REDACTED',
            $text
        );
        $text = preg_replace(
            '#(://[^/\s:@]+:)([^@/\s]+)(@)#',
            '$1REDACTED$3',
            $text
        );
        $text = preg_replace(
            '/((?:[A-Za-z0-9_-]*(?:password|passwd|pwd|secret|token|api[_-]?key|private[_-]?key|access[_-]?key|client[_-]?secret|auth[_-]?key)[A-Za-z0-9_-]*)[\'"]?\s*(?:=>|=|:)\s*[\'"]?)([^\s\'",&;)\]]+)/i',
            '$1REDACTED',
            $text
        );
        return (string)$text;
    }

    /**
     * Read the tail of a log (capped) and split it into entries,
     * newest first. Continuation lines (stack traces etc.) stay with
     * the entry they belong to.
     * Returns [entries, truncatedFlag, bytesRead].
     * Each entry: text, severity.
     */
    public static function readEntries(string $path, int $maxBytes = self::MAX_VIEW_BYTES): array
    {
        $size = (int)@filesize($path);
        $fh = @fopen($path, 'rb');
        if ($fh === false) return [[], false, 0];
        $truncated = false;
        $start = 0;
        if ($size > $maxBytes) {
            $start = $size - $maxBytes;
            $truncated = true;
            fseek($fh, $start);
        }
        $raw = stream_get_contents($fh);
        fclose($fh);
        if ($raw === false) $raw = '';
        if ($truncated) {
            // Drop the first partial line.
            $nl = strpos($raw, "\n");
            if ($nl !== false) $raw = substr($raw, $nl + 1);
        }
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $entries = [];
        foreach ($lines as $line) {
            if ($line === '' && !$entries) continue;
            $isNew = (bool)preg_match('/^\[\d{1,2}-[A-Za-z]{3}-\d{4} /', $line)
                || (bool)preg_match('/^\[\d{4}-\d{2}-\d{2}[ T]/', $line);
            if ($isNew || !$entries) {
                $entries[] = $line;
            } else {
                $entries[count($entries) - 1] .= "\n" . $line;
            }
        }
        // Drop a trailing empty entry from the final newline.
        while ($entries && trim(end($entries)) === '') array_pop($entries);
        $entries = array_slice($entries, -self::MAX_ENTRIES);
        $out = [];
        foreach (array_reverse($entries) as $text) {
            $out[] = ['text' => $text, 'severity' => self::severityOf($text)];
        }
        return [$out, $truncated, strlen($raw)];
    }

    /** Redacted tail text for download, capped. Returns [text, truncated]. */
    public static function downloadText(string $path): array
    {
        $size = (int)@filesize($path);
        $fh = @fopen($path, 'rb');
        if ($fh === false) return ['', false];
        $truncated = false;
        if ($size > self::MAX_DOWNLOAD_BYTES) {
            fseek($fh, $size - self::MAX_DOWNLOAD_BYTES);
            $truncated = true;
        }
        $raw = stream_get_contents($fh);
        fclose($fh);
        if ($raw === false) $raw = '';
        if ($truncated) {
            $nl = strpos($raw, "\n");
            if ($nl !== false) $raw = substr($raw, $nl + 1);
            $raw = "[zenX Display Logs: file larger than download cap; "
                . "showing the last " . self::humanSize(self::MAX_DOWNLOAD_BYTES)
                . ". Credentials redacted.]\n" . $raw;
        }
        return [self::redact($raw), $truncated];
    }

    /**
     * Dashboard stats over ALL .log files in logs/ (ignores the
     * show/hide settings so totals are honest).
     */
    public static function stats(): array
    {
        $all = self::listLogs(true, true, true);
        $totalSize = 0;
        $byType = ['admin' => 0, 'catalog' => 0, 'other' => 0];
        $newest = 0;
        foreach ($all as $row) {
            $totalSize += $row['size'];
            $byType[$row['type']]++;
            if ($row['mtime'] > $newest) $newest = $row['mtime'];
        }
        // Fatal entries in logs touched today (tail-capped per file).
        $midnight = strtotime('today');
        $fatalToday = 0;
        foreach ($all as $row) {
            if ($row['mtime'] < $midnight) continue;
            [$entries] = self::readEntries($row['path'], 2097152);
            foreach ($entries as $entry) {
                if ($entry['severity'] === 'fatal') $fatalToday++;
            }
        }
        return [
            'count' => count($all),
            'total_size' => $totalSize,
            'by_type' => $byType,
            'newest_mtime' => $newest,
            'fatal_today' => $fatalToday,
        ];
    }

    /** Delete one safe-resolved log. Returns true on success. */
    public static function deleteOne(string $name): bool
    {
        $path = self::resolveSafe($name);
        if ($path === null) return false;
        return @unlink($path);
    }

    /** Delete logs older than $days days. Returns number deleted. */
    public static function deleteOlderThan(int $days): int
    {
        $cutoff = time() - max(0, $days) * 86400;
        $deleted = 0;
        foreach (self::listLogs(true, true, true) as $row) {
            if ($row['mtime'] < $cutoff && @unlink($row['path'])) $deleted++;
        }
        return $deleted;
    }

    /** Delete every .log file in logs/. Returns number deleted. */
    public static function deleteAll(): int
    {
        $deleted = 0;
        foreach (self::listLogs(true, true, true) as $row) {
            if (@unlink($row['path'])) $deleted++;
        }
        return $deleted;
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        $units = ['KB', 'MB', 'GB'];
        $value = $bytes / 1024;
        foreach ($units as $unit) {
            if ($value < 1024) return number_format($value, $value >= 100 ? 0 : 1) . ' ' . $unit;
            $value /= 1024;
        }
        return number_format($value, 1) . ' TB';
    }

    public static function humanAge(int $mtime): string
    {
        if ($mtime <= 0) return '—';
        $diff = max(0, time() - $mtime);
        if ($diff < 60) return $diff . ' sec ago';
        if ($diff < 3600) return (int)floor($diff / 60) . ' min ago';
        if ($diff < 86400) return (int)floor($diff / 3600) . ' hr ago';
        $days = (int)floor($diff / 86400);
        return $days . ($days === 1 ? ' day ago' : ' days ago');
    }
}
