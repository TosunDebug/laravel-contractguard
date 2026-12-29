<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

final class Analyzer
{
    private BladeForms $blade;
    private PhpExpressions $php;
    public function __construct() { $this->blade = new BladeForms(); $this->php = new PhpExpressions(); }

    public function analyze(array $scan, Inventory $inventory): array
    {
        $report = Report::empty();
        foreach (['include','exclude','excluded_files','excluded_directories'] as $key) $report['scope'][$key] = $scan[$key] ?? [];
        $report['inventory'] = $inventory->provenance();
        if ($inventory->duplicateNames !== []) $report['unknowns'][] = ['code'=>'duplicate_inventory_names','source'=>null];
        foreach ($scan['files'] as $file) {
            $report['source_files'][] = ['path'=>$file['path'],'sha256'=>$file['sha256'],'bytes'=>$file['bytes']];
            $report['summary']['selected_files']++; $report['summary']['selected_bytes'] += $file['bytes'];
            try { $forms = $this->blade->parse($file['content']); }
            catch (Unknown $error) {
                $report['unknowns'][] = ['code'=>$error->reasonCode,'source'=>['path'=>$file['path'],'line'=>null,'column'=>null,'byte_offset'=>null]];
                continue;
            }
            foreach ($forms as $form) {
                $source = ['path'=>$file['path'],...$form['span']['location']];
                $report['summary']['forms_analyzed']++;
                try {
                    $method = 'GET';
                    if (isset($form['attrs']['method'])) {
                        $value = $form['attrs']['method']['value'];
                        if ($value !== null && !is_string($value)) throw new Unknown('unsupported_form_method');
                        $value = html_entity_decode($value ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        // PHP's entity decoder is stricter than HTML tokenization for
                        // some semicolon-less references, so don't guess their value.
                        if (str_contains($value, '&')) throw new Unknown('unsupported_form_method');
                        $method = preg_match('/\A(?:GET|POST|DIALOG)\z/iD', $value) ? strtoupper($value) : 'GET';
                    }
                    if ($method === 'DIALOG') {
                        if ($form['methods'] !== []) throw new Unknown('method_directive_in_non_request_form');
                        $report['summary']['non_request_forms']++; continue;
                    }
                    if (count($form['methods']) > 1) throw new Unknown('multiple_method_directives');
                    if ($form['methods'] !== []) {
                        if ($method !== 'POST') throw new Unknown('method_directive_on_non_post_form');
                        $enctype = $form['attrs']['enctype']['value'] ?? 'application/x-www-form-urlencoded';
                        if (!is_string($enctype) || !in_array(strtolower($enctype), ['application/x-www-form-urlencoded','multipart/form-data'], true)) throw new Unknown('unsupported_spoofing_encoding');
                        $method = $this->php->spoofedMethod($form['methods'][0]);
                    }
                    if ($form['actionEcho'] === null) throw new Unknown('unsupported_form_action');
                    $name = $this->php->routeName($form['actionEcho']);
                    $matches = $inventory->matches($name);
                    if (count($matches) > 1) throw new Unknown('ambiguous_named_route');
                    if ($matches === []) {
                        if (!$inventory->complete) throw new Unknown('route_absence_unproven');
                        $report['findings'][] = [
                            'rule_id'=>'CG001_ROUTE_ABSENT','severity'=>'error','confidence'=>'proven_within_supplied_scope','source'=>$source,
                            'route_name'=>$name,'evidence_basis'=>'literal_global_route_syntax_absent_from_complete_supplied_inventory',
                            'inventory_completeness_is_caller_assertion'=>true,
                        ];
                    } elseif (!in_array($method, $matches[0]['methods'], true)) {
                        $report['findings'][] = [
                            'rule_id'=>'CG002_METHOD_MISMATCH','severity'=>'error','confidence'=>'proven_within_supplied_scope','source'=>$source,
                            'route_name'=>$name,'observed_method'=>$method,'allowed_methods'=>$matches[0]['methods'],
                            'evidence_basis'=>'standard_laravel_form_declaration_and_unique_supplied_route',
                        ];
                    }
                } catch (Unknown $error) {
                    $report['unknowns'][] = ['code'=>$error->reasonCode,'source'=>$source];
                }
            }
        }
        if ($scan['files'] === []) $report['unknowns'][] = ['code'=>'empty_selected_scope','source'=>null];
        return Report::finish($report);
    }

    public function check(string $root, string $inventoryFile, array $includes = ['**/*.blade.php'], array $excludes = ProjectScanner::DEFAULT_EXCLUDES): array
    {
        $bytes = ProjectScanner::boundedRead($inventoryFile, Inventory::MAX_BYTES, 'inventory');
        $inventory = Inventory::fromJson($bytes);
        $scan = (new ProjectScanner())->scan($root, $includes, $excludes);
        $report = $this->analyze($scan, $inventory);
        ProjectScanner::assertUnchanged($scan['files']);
        if (is_link($inventoryFile) || @hash_file('sha256', $inventoryFile) !== $inventory->sha256) throw new InputError('inventory_changed_during_analysis');
        return $report;
    }
}
