<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

final class Cli
{
    private const HELP = <<<'TEXT'
ContractGuard 0.1.0 — bounded static Blade declarations

Usage:
  contractguard check --root DIR --inventory FILE [--format json|text]
                      [--include GLOB] [--exclude GLOB] [--output FILE]
  contractguard --version
  contractguard --help

Default include: **/*.blade.php
Default excludes: vendor/**, node_modules/**, .git/**, storage/**
Repeat include/exclude flags to define the explicit scan scope.
Output defaults to stdout. An output file must not already exist.
Exit 0 scoped_clean; 1 findings; 2 invalid/input error; 3 incomplete.
The supplied inventory and standard Laravel semantics are assumptions.
No target application is loaded, and no runtime correctness is proven.
TEXT;

    private static function options(array $argv): array
    {
        if (($argv[0] ?? null) !== 'check') throw new InputError('invalid_command');
        $out = ['include'=>[],'exclude'=>ProjectScanner::DEFAULT_EXCLUDES,'format'=>'json'];
        $seen = [];
        for ($i = 1; $i < count($argv); $i++) {
            $parts = explode('=', $argv[$i], 2); $flag = $parts[0];
            if (!in_array($flag, ['--root','--inventory','--format','--include','--exclude','--output'], true)) throw new InputError('unknown_option');
            $key = substr($flag, 2);
            if (count($parts) === 2) $value = $parts[1];
            else {
                $value = $argv[++$i] ?? null;
                if ($value === null || str_starts_with($value, '--')) throw new InputError('missing_option_value');
            }
            if ($value === '' || str_contains($value, "\0")) throw new InputError('invalid_option_value');
            if ($key === 'include' || $key === 'exclude') $out[$key][] = $value;
            else {
                if (isset($seen[$key])) throw new InputError('duplicate_option');
                $seen[$key] = true; $out[$key] = $value;
            }
        }
        if (!isset($out['root'], $out['inventory'])) throw new InputError('missing_required_option');
        if (!in_array($out['format'], ['json','text'], true)) throw new InputError('invalid_output_format');
        if ($out['include'] === []) $out['include'] = ['**/*.blade.php'];
        foreach (['include','exclude'] as $key) { $out[$key] = array_values(array_unique($out[$key])); sort($out[$key], SORT_STRING); }
        return $out;
    }

    public static function run(array $argv): int
    {
        array_shift($argv);
        if ($argv === ['--version']) { fwrite(STDOUT, Report::VERSION."\n"); return 0; }
        if ($argv === ['--help'] || $argv === ['check','--help']) { fwrite(STDOUT, self::HELP."\n"); return 0; }
        $format = 'json';
        try {
            $options = self::options($argv); $format = $options['format'];
            $report = (new Analyzer())->check($options['root'], $options['inventory'], $options['include'], $options['exclude']);
            $output = $format === 'json' ? Report::json($report) : Report::text($report);
            if (isset($options['output'])) {
                $path = $options['output'];
                if ($path === '-' || str_contains($path, '://') || str_starts_with($path, '\\\\') || str_starts_with($path, '//')) throw new InputError('invalid_output_path');
                $handle = @fopen($path, 'xb');
                if ($handle === false) throw new InputError('output_unavailable_or_exists');
                try {
                    $written = fwrite($handle, $output);
                    if ($written !== strlen($output) || !fflush($handle)) throw new InputError('output_write_failed');
                } finally { fclose($handle); }
            } else fwrite(STDOUT, $output);
            return $report['exit_code'];
        } catch (InputError $error) {
            $report = Report::invalid($error->diagnosticCode);
        } catch (\Throwable) {
            $report = Report::invalid('analysis_failed');
        }
        fwrite(STDOUT, $format === 'json' ? Report::json($report) : Report::text($report));
        return 2;
    }
}
