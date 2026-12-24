<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

final class ProjectScanner
{
    public const MAX_FILE_BYTES = 1048576;
    public const MAX_TOTAL_BYTES = 33554432;
    public const MAX_FILES = 1000;
    public const MAX_ENTRIES = 10000;
    public const DEFAULT_EXCLUDES = ['vendor/**','node_modules/**','.git/**','storage/**'];

    private static function canonical(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    public static function boundedRead(string $path, int $limit, string $kind): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://') || is_link($path) || !is_file($path)) throw new InputError($kind.'_unreadable');
        $bytes = @file_get_contents($path, false, null, 0, $limit + 1);
        if ($bytes === false) throw new InputError($kind.'_unreadable');
        if (strlen($bytes) > $limit) throw new InputError($kind.'_size_limit');
        return $bytes;
    }

    private static function glob(string $pattern): string
    {
        if ($pattern === '' || strlen($pattern) > 256 || str_contains($pattern, "\0") || str_contains($pattern, '\\') ||
            str_contains($pattern, ':') || str_starts_with($pattern, '/') || in_array('..', explode('/', $pattern), true)) throw new InputError('invalid_scope_pattern');
        $parts = explode('/', $pattern); $out = '';
        foreach ($parts as $i => $part) {
            if ($part === '' || $part === '.') throw new InputError('invalid_scope_pattern');
            if ($part === '**') { $out .= $i === count($parts) - 1 ? '.*' : '(?:[^/]+/)*'; continue; }
            $out .= str_replace(['\*','\?'], ['[^/]*','[^/]'], preg_quote($part, '~'));
            if ($i !== count($parts) - 1) $out .= '/';
        }
        return '~\A'.$out.'\z~D';
    }

    private static function matches(array $patterns, string $relative): bool
    {
        foreach ($patterns as $pattern) if (preg_match($pattern, $relative) === 1) return true;
        return false;
    }

    public function scan(string $root, array $includes, array $excludes): array
    {
        if ($root === '' || str_contains($root, "\0") || str_contains($root, '://') || is_link($root)) throw new InputError('invalid_source_root');
        $realRoot = realpath($root);
        if ($realRoot === false || !is_dir($realRoot)) throw new InputError('invalid_source_root');
        $includePatterns = array_map(self::glob(...), $includes);
        $excludePatterns = array_map(self::glob(...), $excludes);
        if ($includePatterns === []) throw new InputError('empty_include_scope');
        $directoryPatterns = [];
        foreach ($excludes as $pattern) if (str_ends_with($pattern, '/**')) $directoryPatterns[] = self::glob(substr($pattern, 0, -3));
        $queue = [[$realRoot,'']]; $files = []; $skipped = []; $skippedDirs = []; $total = 0; $entries = 0;
        while ($queue !== []) {
            [$directory,$relativeDir] = array_pop($queue);
            $names = @scandir($directory);
            if ($names === false) throw new InputError('source_directory_unreadable');
            foreach ($names as $name) {
                if ($name === '.' || $name === '..') continue;
                if (++$entries > self::MAX_ENTRIES) throw new InputError('source_traversal_limit');
                $relative = $relativeDir === '' ? $name : $relativeDir.'/'.$name;
                if (!mb_check_encoding($relative, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $relative)) throw new InputError('invalid_source_filename');
                $path = $directory.DIRECTORY_SEPARATOR.$name;
                $isDirectory = is_dir($path);
                if ($isDirectory && self::matches($directoryPatterns, $relative)) {
                    $skippedDirs[] = $relative; continue;
                }
                if (is_link($path)) throw new InputError('source_link_not_supported');
                $real = realpath($path);
                if ($real === false || self::canonical($real) !== self::canonical($path) ||
                    !str_starts_with(self::canonical($real), rtrim(self::canonical($realRoot), '/').'/')) throw new InputError('source_path_escape');
                if ($isDirectory) { $queue[] = [$real,$relative]; continue; }
                if (!is_file($real)) throw new InputError('unsupported_source_entry');
                if (!self::matches($includePatterns, $relative)) continue;
                if (self::matches($excludePatterns, $relative)) { $skipped[] = $relative; continue; }
                if (!str_ends_with(strtolower($relative), '.blade.php')) throw new InputError('unsupported_source_extension');
                if (count($files) >= self::MAX_FILES) throw new InputError('source_file_count_limit');
                $content = self::boundedRead($real, self::MAX_FILE_BYTES, 'source');
                $total += strlen($content);
                if ($total > self::MAX_TOTAL_BYTES) throw new InputError('source_total_size_limit');
                $files[] = ['path'=>$relative,'absolute'=>$real,'content'=>$content,'sha256'=>hash('sha256', $content),'bytes'=>strlen($content)];
            }
        }
        usort($files, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        sort($skipped, SORT_STRING); sort($skippedDirs, SORT_STRING);
        return ['files'=>$files,'excluded_files'=>$skipped,'excluded_directories'=>$skippedDirs,
            'include'=>$includes,'exclude'=>$excludes,'selected_bytes'=>$total];
    }

    public static function assertUnchanged(array $files): void
    {
        foreach ($files as $file) {
            if (is_link($file['absolute']) || @hash_file('sha256', $file['absolute']) !== $file['sha256']) throw new InputError('source_changed_during_analysis');
        }
    }
}
