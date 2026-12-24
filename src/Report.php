<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

final class Report
{
    public const VERSION = '0.1.0';

    public static function empty(): array
    {
        return [
            'schema_version'=>1,'tool_version'=>self::VERSION,'status'=>'incomplete','exit_code'=>3,'incomplete'=>true,
            'scope'=>['kind'=>'static_declarations_within_supplied_inventory','standard_laravel_semantics_assumed'=>true,
                'target_code_executed_by_tool'=>false,'runtime_correctness_proven'=>false,'include'=>[],'exclude'=>[],
                'excluded_files'=>[],'excluded_directories'=>[]],
            'inventory'=>null,'source_files'=>[],'checked_rules'=>['CG001_ROUTE_ABSENT','CG002_METHOD_MISMATCH'],
            'summary'=>['selected_files'=>0,'selected_bytes'=>0,'forms_analyzed'=>0,'non_request_forms'=>0,'findings'=>0,'unknowns'=>0,'diagnostics'=>0],
            'findings'=>[],'unknowns'=>[],'diagnostics'=>[],
            'not_evaluated'=>['path_parameters','validation_fields_and_types','javascript','csrf_correctness','render_reachability',
                'runtime_customizations','inventory_freshness_and_completeness','actual_http_requests','application_boot_and_persistence'],
        ];
    }

    public static function finish(array $report): array
    {
        $sort = static fn(array $a, array $b): int => [
            $a['source']['path'] ?? '',$a['source']['line'] ?? 0,$a['source']['column'] ?? 0,$a['rule_id'] ?? $a['code'] ?? ''
        ] <=> [
            $b['source']['path'] ?? '',$b['source']['line'] ?? 0,$b['source']['column'] ?? 0,$b['rule_id'] ?? $b['code'] ?? ''
        ];
        foreach (['findings','unknowns','diagnostics'] as $key) { usort($report[$key], $sort); $report['summary'][$key] = count($report[$key]); }
        $report['incomplete'] = $report['unknowns'] !== [] || $report['diagnostics'] !== [];
        if ($report['diagnostics'] !== []) { $report['status'] = 'invalid'; $report['exit_code'] = 2; }
        elseif ($report['findings'] !== []) { $report['status'] = 'findings'; $report['exit_code'] = 1; }
        elseif ($report['unknowns'] !== []) { $report['status'] = 'incomplete'; $report['exit_code'] = 3; }
        else { $report['status'] = 'scoped_clean'; $report['exit_code'] = 0; }
        return $report;
    }

    public static function invalid(string $code): array
    {
        $report = self::empty(); $report['diagnostics'][] = ['code'=>$code,'source'=>null];
        return self::finish($report);
    }

    public static function json(array $report): string
    {
        return json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    public static function text(array $report): string
    {
        $out = 'ContractGuard '.self::VERSION.': '.$report['status'].' (exit '.$report['exit_code'].")\n";
        $out .= "Scope: static declarations and supplied inventory; runtime behavior is not proven.\n";
        foreach (['findings','unknowns','diagnostics'] as $key) foreach ($report[$key] as $row) {
            $source = $row['source'];
            $where = $source === null ? 'inventory/input' : $source['path'].':'.($source['line'] ?? '?').':'.($source['column'] ?? '?');
            $out .= $where.' '.($row['rule_id'] ?? $row['code'])."\n";
        }
        $out .= 'Files: '.$report['summary']['selected_files'].'; forms: '.$report['summary']['forms_analyzed'].
            '; findings: '.$report['summary']['findings'].'; unknowns: '.$report['summary']['unknowns']."\n";
        return $out;
    }
}
