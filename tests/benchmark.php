<?php
declare(strict_types=1);
require getenv('CG_TEST_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';
use TosunDebug\ContractGuard\{Analyzer,Inventory};
$base=dirname(__DIR__).'/fixtures/benchmark';
$source=file_get_contents($base.'/forms.blade.php');$json=file_get_contents($base.'/inventory.json');
$scan=['files'=>[['path'=>'forms.blade.php','content'=>$source,'sha256'=>hash('sha256',$source),'bytes'=>strlen($source)]],
 'include'=>['**/*.blade.php'],'exclude'=>[],'excluded_files'=>[],'excluded_directories'=>[]];
$samples=[];$correct=true;
for($i=0;$i<3;$i++){
 $start=hrtime(true);$r=(new Analyzer())->analyze($scan,Inventory::fromJson($json));$seconds=(hrtime(true)-$start)/1e9;
 $valid=$r['exit_code']===0&&$r['summary']['forms_analyzed']===100&&$r['inventory']['route_count']===500&&$r['unknowns']===[];
 $correct=$correct&&$valid;$samples[]=['seconds'=>$seconds,'peak_memory_bytes'=>memory_get_peak_usage(true),'scope_correct'=>$valid];
}
$times=array_column($samples,'seconds');sort($times);$median=$times[1];$peak=max(array_column($samples,'peak_memory_bytes'));
$unchanged=hash_file('sha256',$base.'/forms.blade.php')===hash('sha256',$source)&&hash_file('sha256',$base.'/inventory.json')===hash('sha256',$json);
$result=['purpose'=>'Synthetic local acceptance measurement; not a universal performance guarantee','php'=>PHP_VERSION,
 'framework'=>Composer\InstalledVersions::getPrettyVersion('laravel/framework'),'os'=>PHP_OS_FAMILY,
 'forms'=>100,'routes'=>500,'source_bytes'=>strlen($source),'inventory_bytes'=>strlen($json),
 'source_sha256'=>hash('sha256',$source),'inventory_sha256'=>hash('sha256',$json),'samples'=>$samples,
 'median_seconds'=>$median,'peak_memory_bytes'=>$peak,'source_unchanged'=>$unchanged,'correct_scope'=>$correct,
 'acceptance'=>['median_under_5_seconds'=>$median<5.0,'peak_under_256_mib'=>$peak<268435456]];
$encoded=json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
if(($output=getenv('CG_BENCHMARK_RESULT_FILE'))!==false&&$output!=='')file_put_contents($output,$encoded);
echo $encoded;exit($correct&&$unchanged&&$median<5.0&&$peak<268435456?0:1);
