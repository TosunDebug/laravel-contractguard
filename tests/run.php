<?php
declare(strict_types=1);
require getenv('CG_TEST_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';

use TosunDebug\ContractGuard\{Analyzer,BladeForms,Inventory,InputError,Unknown,ProjectScanner,Report,RouteInventoryExporter,SourceMap,StrictJson};
use Composer\InstalledVersions;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;

$tests = []; $children = [];
$repo = dirname(__DIR__);
$temp = getenv('CG_TEST_OUTPUT_DIR') ?: sys_get_temp_dir().'/contractguard-tests-'.bin2hex(random_bytes(6));
if (!is_dir($temp) && !mkdir($temp, 0777, true)) throw new RuntimeException('test_directory_failed');
$cli = getenv('CG_TEST_CLI') ?: $repo.'/bin/contractguard';
$framework = ltrim(InstalledVersions::getPrettyVersion('laravel/framework') ?? '', 'v');

function equal(mixed $actual, mixed $expected, string $note = ''): void {
    if ($actual !== $expected) throw new RuntimeException($note.' expected '.json_encode($expected).' got '.json_encode($actual));
}
function check(bool $value, string $note): void { if (!$value) throw new RuntimeException($note); }
function test(string $name, callable $body): void {
    global $tests;
    $start = hrtime(true);
    try { $body(); $tests[] = ['name'=>$name,'status'=>'passed','milliseconds'=>(hrtime(true)-$start)/1e6]; }
    catch (Throwable $error) { $tests[] = ['name'=>$name,'status'=>'failed','error'=>$error->getMessage(),'type'=>get_class($error),'milliseconds'=>(hrtime(true)-$start)/1e6]; }
}
function inventoryData(bool $complete = true): array {
    global $framework;
    return ['schema_version'=>1,'complete'=>$complete,'metadata'=>[
        'framework_version'=>$framework,'generated_by'=>'supplied_json','captured_at'=>'2026-12-24T00:00:00Z'
    ],'routes'=>[
        ['name'=>'entries.store','methods'=>['POST'],'uri'=>'entries'],
        ['name'=>'entries.index','methods'=>['GET','HEAD'],'uri'=>'entries'],
        ['name'=>'entries.update','methods'=>['PUT'],'uri'=>'entries/{entry}'],
        ['name'=>'entries.destroy','methods'=>['DELETE'],'uri'=>'entries/{entry}'],
        ['name'=>'entries.patch','methods'=>['PATCH'],'uri'=>'entries/{entry}'],
    ]];
}
function inventory(?array $data = null): Inventory { return Inventory::fromJson(json_encode($data ?? inventoryData(), JSON_THROW_ON_ERROR)); }
function form(string $expression = "route('entries.store')", ?string $method = 'POST', string $body = ''): string {
    return '<form action="{{ '.$expression.' }}"'.($method === null ? '' : ' method="'.$method.'"').'>'.$body.'</form>';
}
function report(array $sources, ?array $data = null): array {
    $files = [];
    foreach ($sources as $path=>$content) $files[] = ['path'=>$path,'content'=>$content,'sha256'=>hash('sha256',$content),'bytes'=>strlen($content)];
    return (new Analyzer())->analyze(['files'=>$files,'include'=>['**/*.blade.php'],'exclude'=>[],'excluded_files'=>[],'excluded_directories'=>[]], inventory($data));
}
function one(string $source, ?array $data = null): array { return report(['form.blade.php'=>$source], $data); }
function unknownResult(string $source, ?string $reason = null): void {
    $r=one($source); equal($r['exit_code'],3);equal($r['findings'],[]);check($r['unknowns']!==[],'unknown present');
    check($r['incomplete'],'incomplete flag'); if($reason!==null)check(in_array($reason,array_column($r['unknowns'],'code'),true),'expected unknown reason');
}
function rejection(callable $fn, string $code): void {
    try { $fn(); } catch(InputError $e) { equal($e->diagnosticCode,$code); return; }
    throw new RuntimeException('expected controlled input rejection');
}
function child(array $args): array {
    global $repo,$children;
    $command=[PHP_BINARY,...$args];$pipes=[];$start=hrtime(true);
    $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$repo);
    if(!is_resource($process))throw new RuntimeException('child_start_failed');
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($process);
    $row=['argv'=>$command,'exit'=>$exit,'stdout_sha256'=>hash('sha256',$stdout),'stderr_sha256'=>hash('sha256',$stderr),'milliseconds'=>(hrtime(true)-$start)/1e6];
    $children[]=$row;
    return ['exit'=>$exit,'stdout'=>$stdout,'stderr'=>$stderr];
}
function runCli(string $root,string $inventory,array $extra=[]): array {
    global $cli;$r=child([$cli,'check','--root',$root,'--inventory',$inventory,...$extra]);
    equal($r['stderr'],'','CLI stderr');$r['json']=json_decode($r['stdout'],true,64,JSON_THROW_ON_ERROR);equal($r['json']['exit_code'],$r['exit']);return $r;
}
function writeFixture(string $dir,string $name,string $content): string {
    $path=$dir.'/'.$name;if(!is_dir(dirname($path)))mkdir(dirname($path),0777,true);file_put_contents($path,$content);return $path;
}

test('standard route helper binds positional and named arguments without evaluation', function(){
    foreach (["route(name: 'entries.store')","route(absolute: false, name: 'entries.store')",
        "route('entries.store', absolute: false)","route(parameters: build_params(), name: 'entries.store')"] as $expr) {
        equal(one(form($expr))['exit_code'],0,$expr);
    }
    $r=one(form("route(name: 'entries.index')"));
    equal($r['exit_code'],1);equal($r['findings'][0]['rule_id'],'CG002_METHOD_MISMATCH');
});
test('ambiguous route arguments never produce findings', function(){
    foreach (["route('entries.index',name:'entries.store')","route(name: 'entries.store',name: 'entries.index')",
        "route(absolute: false)","route(name: dynamicName())","route(...names())","route(name:'entries.index', [])",
        "route(NAME:'entries.index')","route('entries.index', [], parameters: [])"] as $expr) unknownResult(form($expr));
});
test('literal HTML method defaults and character references', function() {
    foreach (['PUT', '', 'garbage'] as $method) {
        $r=one(form("route('entries.index')",$method));
        equal($r['exit_code'],0,'invalid literal method defaults to GET');
    }
    $r=one(form("route('entries.store')",'p&#111;st'));
    equal($r['exit_code'],0,'HTML character reference resolves before method matching');
    $r=one(form("route('entries.store')",'PUT'));
    equal($r['findings'][0]['observed_method'],'GET','invalid literal method is GET');
    $r=one('<form action="{{ route(\'entries.index\') }}" method></form>');
    equal($r['exit_code'],0,'valueless method defaults to GET');
    unknownResult(form("route('entries.store')",'&#112ost'));
    unknownResult(form("route('entries.store')",'{{ $method }}'));
});

function fragmentSnapshot(array $fragments): array {
    $position=static fn($p)=>$p===null?null:[$p->startOffset,$p->endOffset,$p->startLine,$p->endLine,$p->startColumn,$p->endColumn];
    $out=[];
    foreach($fragments as $f){
        $attrs=[];
        foreach($f->parameters as $a)$attrs[]=[
            'class'=>get_class($a),'content'=>(string)$a->content,'name'=>(string)$a->name,
            'value'=>$a->value===null?null:(string)$a->value,'position'=>$position($a->position),'index'=>$a->index
        ];
        $out[]=['class'=>get_class($f),'content'=>(string)$f->content,'tagName'=>(string)$f->tagName,
            'closing'=>$f->isClosingTag,'selfClosing'=>$f->isSelfClosing,'position'=>$position($f->position),'index'=>$f->index,
            'name'=>$f->name===null?null:[(string)$f->name->content,$position($f->name->position)],
            'inner'=>$f->innerContent===null?null:[(string)$f->innerContent->content,$position($f->innerContent->position)],
            'attributes'=>$attrs];
    }
    return $out;
}
function fragmentAdapterMatches(string $source): void {
    $map=new SourceMap($source);
    $doc=Stillat\BladeParser\Document\Document::fromText($map->projection);$ranges=[];
    foreach($doc->getNodes() as $node)
        if(!($node instanceof Stillat\BladeParser\Nodes\LiteralNode)&&$node->position!==null)
            $ranges[]=[$node->position->startOffset,$node->position->endOffset];
    $expected=$doc->getFragments()->all();
    $actual=TosunDebug\ContractGuard\AsciiFragmentParser::fromProjection($map->projection,$ranges);
    equal(fragmentSnapshot($actual),fragmentSnapshot($expected),'baseline fragment and attribute identity');
}

test('CG001 absent names are scoped findings',function(){
    foreach(['missing.one','missing.two'] as $name){
        $r=one(form("route('".$name."')"));equal($r['exit_code'],1);equal(array_column($r['findings'],'rule_id'),['CG001_ROUTE_ABSENT']);
        equal($r['findings'][0]['route_name'],$name);check($r['findings'][0]['inventory_completeness_is_caller_assertion'],'complete is caller assertion');
    }
});
test('CG001 known store and index are clean',function(){
    equal(one(form())['exit_code'],0);equal(one(form("route('entries.index')",null))['exit_code'],0);
});
test('CG002 two wrong methods produce exact evidence',function(){
    foreach([["route('entries.index')",'POST',['GET','HEAD']],["route('entries.store')",'GET',['POST']]] as [$expr,$method,$allowed]){
        $r=one(form($expr,$method));equal($r['exit_code'],1);equal($r['findings'][0]['rule_id'],'CG002_METHOD_MISMATCH');
        equal($r['findings'][0]['observed_method'],$method);equal($r['findings'][0]['allowed_methods'],$allowed);
    }
});
test('CG002 good GET POST and direct spoofing',function(){
    equal(one(form("route('entries.index')",'gEt'))['exit_code'],0);
    equal(one(form("route('entries.store')",'pOsT'))['exit_code'],0);
    foreach(['PUT'=>'entries.update','PATCH'=>'entries.patch','DELETE'=>'entries.destroy'] as $method=>$name)
        equal(one(form("route('".$name."')",'POST',"@method('".$method."')"))['exit_code'],0);
});
test('CG002 spoofing mismatch is a real finding',function(){
    $r=one(form("route('entries.store')",'POST',"@method('PUT')"));equal($r['findings'][0]['observed_method'],'PUT');equal($r['exit_code'],1);
});
test('one declaration edit closes only its finding',function(){
    $a=form("route('missing.one')");$b=form("route('entries.index')",'POST');
    $red=report(['a.blade.php'=>$a,'b.blade.php'=>$b]);equal(count($red['findings']),2);
    $green=report(['a.blade.php'=>form(),'b.blade.php'=>$b]);equal(count($green['findings']),1);equal($green['findings'][0],$red['findings'][1]);
    equal(report(['a.blade.php'=>form(),'b.blade.php'=>form("route('entries.index')",'GET')])['exit_code'],0);
});
test('partial inventory does not prove absence',function(){
    $r=one(form("route('missing.one')"),inventoryData(false));equal($r['exit_code'],3);equal($r['findings'],[]);equal($r['inventory']['complete'],false);
});
test('duplicate inventory name never picks the last route',function(){
    $data=inventoryData();$data['routes'][]=['name'=>'entries.store','methods'=>['GET'],'uri'=>'different'];
    $r=one(form(),$data);equal($r['exit_code'],3);equal($r['findings'],[]);check(in_array('ambiguous_named_route',array_column($r['unknowns'],'code'),true),'ambiguous route');
});
test('findings and unknown preserve incomplete scope',function(){
    $r=report(['bad.blade.php'=>form("route('missing.one')"),'dynamic.blade.php'=>form('route($name)')]);
    equal($r['exit_code'],1);check($r['incomplete'],'mixed incomplete');equal(count($r['findings']),1);equal(count($r['unknowns']),1);
});
test('dialog explicitly counts as non-request',function(){
    $r=one('<form method="dialog"><button>Close</button></form>');equal($r['exit_code'],0);equal($r['summary']['non_request_forms'],1);equal($r['summary']['forms_analyzed'],1);
});
test('standard helper assumption is visible',function(){
    $r=one(form("\\route('entries.store')"));equal($r['exit_code'],0);check($r['scope']['standard_laravel_semantics_assumed'],'helper assumption');
    equal($r['scope']['runtime_correctness_proven'],false);check(in_array('runtime_customizations',$r['not_evaluated'],true),'custom behavior not proven');
});
test('native controls and csrf are actually parsed',function(){
    $body='@csrf<label>Email<input type="email" name="email" required></label><button type="submit">Save</button>';
    equal(one(form("route('entries.store')",'POST',$body))['exit_code'],0);
    equal(one(form("route('entries.store')",'POST','<select name="choice"><option value="a">A</option></select>'))['exit_code'],0);
    equal(one(form("route('entries.store')",'POST','<input name="email" />'))['exit_code'],0);
});
$unknownCases=[
 'dynamic route'=>form('route($name)'),
 'concatenated route'=>form("route('entries.'.'store')"),
 'spread route'=>form('route(...$args)'),
 'later spread route'=>form("route('entries.store', ...".'$args'.")"),
 'unknown named route argument'=>form("route(target: 'entries.store')"),
 'namespaced route'=>form("App\\route('entries.store')"),
 'namespace relative route'=>form("namespace\\route('entries.store')"),
 'static route call'=>form("Router::route('entries.store')"),
 'chained route call'=>form("route('entries.store')->name()"),
 'multiple expressions'=>form("route('entries.store'); other()"),
 'first class callable'=>form('route(...)'),
 'uppercase helper unsupported'=>form("ROUTE('entries.store')"),
 'literal URL outside named scope'=>'<form action="/entries" method="POST"></form>',
 'missing action'=>'<form method="POST"></form>',
 'dynamic method'=>form("route('entries.store')",'{{ $method }}'),
 'raw hidden method'=>form("route('entries.store')",'POST','<input type="hidden" name="_method" value="PUT">'),
 'encoded hidden method'=>form("route('entries.store')",'POST','<input type="hidden" name="&#95;method" value="PUT">'),
 'array method name'=>form("route('entries.store')",'POST','<input name="_method[]" value="PUT">'),
 'whitespace method name'=>form("route('entries.store')",'POST','<input name=" _method" value="PUT">'),
 'dynamic control name'=>form("route('entries.store')",'POST','<input name="{{ $name }}">'),
 'button method override'=>form("route('entries.store')",'POST','<button formmethod="GET">Go</button>'),
 'button action override'=>form("route('entries.store')",'POST','<button formaction="/other">Go</button>'),
 'button encoding override'=>form("route('entries.store')",'POST','<button formenctype="text/plain">Go</button>'),
 'external form control'=>form().'<input form="some-form" name="x">',
 'dirname creates field'=>form("route('entries.store')",'POST','<input name="text" dirname="_method">'),
 'disabled fieldset'=>'<fieldset disabled>'.form("route('entries.update')",'POST',"@method('PUT')").'</fieldset>',
 'method in child container'=>form("route('entries.update')",'POST',"<div>@method('PUT')</div>"),
 'method in attribute'=>form("route('entries.update')",'POST','<input value="@method(\'PUT\')">'),
 'non-post spoofing'=>form("route('entries.update')",'GET',"@method('PUT')"),
 'dynamic spoofing'=>form("route('entries.update')",'POST','@method($method)'),
 'multiple spoofing'=>form("route('entries.update')",'POST',"@method('PUT') @method('DELETE')"),
 'unsupported POST spoofing'=>form("route('entries.store')",'POST',"@method('POST')"),
 'text plain spoofing'=>str_replace('method="POST"','method="POST" enctype="text/plain"',form("route('entries.update')",'POST',"@method('PUT')")),
 'conditional Blade'=>'@if($show)'.form().'@endif',
 'include Blade'=>"@include('shared')".form(),
 'component'=>'<x-form action="/entries"/>',
 'raw PHP'=>'<?php throw new RuntimeException("must not run"); ?>'.form(),
 'php directive'=>'@php throw new RuntimeException("must not run"); @endphp'.form(),
 'script text'=>'<script>const template = "<form>";</script>'.form(),
 'HTML comment'=>'<!-- <form> -->'.form(),
 'Blade comment'=>'{{-- @method("PUT") --}}'.form(),
 'template inert'=>'<template>'.form().'</template>',
 'SVG namespace'=>'<svg>'.form().'</svg>',
 'textarea raw text'=>form("route('entries.store')",'POST','<textarea name="body"><form></textarea>'),
 'nested form'=>form("route('entries.store')",'POST',form()),
 'unbalanced form'=>str_replace('</form>','',form()),
 'malformed Blade'=>'<form action="{{ route(\'entries.store\') " method="POST"></form>',
 'duplicate method'=>str_replace('method="POST"','method="POST" METHOD="GET"',form()),
 'unicode tag'=>str_replace(['<form','</form'],['<förm','</förm'],form()),
 'unicode attribute'=>str_replace('action=','actiön=',form()),
 'self-closing native form'=>'<form action="{{ route(\'entries.store\') }}" method="POST"/>',
 'unaccounted markup'=>'text < broken '.form(),
 'event handler'=>str_replace('method="POST"','method="POST" onsubmit="intercept()"',form()),
 'dynamic value outside action'=>form("route('entries.store')",'POST','<input name="email" value="{{ old(\'email\') }}">'),
 'paragraph implicit close'=>'<p>'.form().'</p>',
 'empty source'=>'',
];
foreach($unknownCases as $name=>$source)test('unknown: '.$name,static fn()=>unknownResult($source));
test('source UTF-8 error is controlled',function(){ rejection(fn()=>one("\xff".form()),'source_not_utf8'); });
test('source control byte is unknown',function(){ unknownResult("\0".form()); });

foreach(json_decode(file_get_contents($repo.'/fixtures/mapping-cases.json'),true,64,JSON_THROW_ON_ERROR) as $case){
    test('original source map: '.$case['id'],function()use($repo,$case){
        $source=file_get_contents($repo.'/fixtures/synthetic-app/'.$case['filename']);
        fragmentAdapterMatches($source);
        $parsed=(new BladeForms())->parse($source);equal(count($parsed),1);
        equal($parsed[0]['span']['byteStart'],strpos($source,'<form'));
        $prefix=substr($source,0,strpos($source,'<form'));$prefix=str_replace(["\r\n","\r"],"\n",$prefix);
        $tail=substr($prefix,(strrpos($prefix,"\n")===false?0:strrpos($prefix,"\n")+1));
        equal($parsed[0]['span']['location'],['line'=>substr_count($prefix,"\n")+1,'column'=>mb_strlen($tail,'UTF-8')+1,'byte_offset'=>strpos($source,'<form')]);
        $r=one($source);equal($r['exit_code'],1);equal($r['unknowns'],[]);equal($r['findings'][0]['observed_method'],'PUT');
        $map=new SourceMap($source);$doc=Stillat\BladeParser\Document\Document::fromText($map->normalized);
        foreach($doc->getNodes() as $node) {
            if($node instanceof Stillat\BladeParser\Nodes\EchoNode)equal($map->span($node->position)['byteStart'],strpos($source,"{{ route('entries.store') }}"));
            if($node instanceof Stillat\BladeParser\Nodes\DirectiveNode)equal($map->span($node->position)['byteStart'],strpos($source,"@method('PUT')"));
        }
        $fragments=Stillat\BladeParser\Document\Document::fromText($map->projection)->getFragments()->all();
        equal($map->span($fragments[count($fragments)-1]->position)['byteStart'],strpos($source,'</form>'));
    });
}
test('ASCII adapter preserves adversarial fragment parser results',function(){
    $cases=[
        '<form action="{{ route(\'entries.store\') }}" method="POST"><input value="a > b"><button>Go</button></form>',
        "<div>\r\n<form action=\"{{ route('entries.update') }}\" method=\"POST\">@csrf @method('PUT')</form>\r\n</div>",
        '<form action="{{ route(\'entries.store\', [\'x\' => \'<inside>\']) }}" method="POST"></form>',
        '<form method=POST action="{{ route(\'entries.store\') }}"><input name=email checked/></form>',
        '<form METHOD="POST" method="GET"></form>',
        '<form action="" method = "POST"></form>',
        '<form><input value="unterminated></form>',
        '<form><button formmethod="GET">Go</button></form>',
        '<form><form></form></form>',
        '<form data-note="ğ 😀 >"><input name="&#95;method"></form>',
        '<!-- <form> --><form method="dialog"></form>',
        '<script>const text = "<form>";</script><form></form>',
    ];
    foreach($cases as $source)fragmentAdapterMatches($source);
});
test('ASCII adapter rejects non-ASCII and invalid skip ranges',function(){
    foreach(["ğ","😀"] as $source){
        try{(new TosunDebug\ContractGuard\AsciiFragmentParser())->parse($source);throw new RuntimeException('non-ASCII accepted');}
        catch(Unknown $e){equal($e->reasonCode,'source_mapping_unproven');}
    }
    foreach([[[-1,1]],[[1,0]],[[0,3]],[[0,0],[0,1]],[[0,'1']],[[0]]] as $ranges){
        try{TosunDebug\ContractGuard\AsciiFragmentParser::fromProjection('abc',$ranges);throw new RuntimeException('invalid range accepted');}
        catch(Unknown $e){equal($e->reasonCode,'source_mapping_unproven');}
    }
});
test('source map rejects invalid ranges',function(){
    $m=new SourceMap('abc');
    foreach([[-1,1],[0,9],[2,1]]as[$a,$b]){
        try{$m->span((object)['startOffset'=>$a,'endOffset'=>$b]);throw new RuntimeException('range unexpectedly accepted');}
        catch(Unknown $e){equal($e->reasonCode,'source_mapping_unproven');}
    }
});
test('duplicate JSON key including escaped spelling rejected',function(){
    rejection(fn()=>Inventory::fromJson('{"schema_version":1,"schema_version":1}'),'duplicate_json_key');
    rejection(fn()=>Inventory::fromJson('{"complete":false,"\u0063omplete":true}'),'duplicate_json_key');
});
test('strict JSON accepts strings and nested arrays without false key collisions',function(){
    $payload=['a'=>['x'=>'a"b'],'b'=>['x'=>[1,true,null,['q'=>'\\']]]];
    $v=StrictJson::decode(json_encode($payload,JSON_THROW_ON_ERROR));check($v instanceof stdClass,'valid object');equal($v->a->x,'a"b');equal($v->b->x[3]->q,'\\');
});
test('inventory routes object is not an empty list',function(){
    $data=inventoryData();$data['routes']=new stdClass();rejection(fn()=>inventory($data),'invalid_inventory_schema');
});
test('inventory complete must be boolean',function(){
    $data=inventoryData();$data['complete']='true';rejection(fn()=>inventory($data),'invalid_inventory_schema');
});
test('inventory rejects malformed methods, extra metadata and dates',function(){
    $data=inventoryData();$data['routes'][0]['methods']=['BAD METHOD'];rejection(fn()=>inventory($data),'invalid_inventory_method');
    $data=inventoryData();$data['metadata']['captured_at']='2026-02-30T00:00:00Z';rejection(fn()=>inventory($data),'invalid_inventory_metadata');
    $data=inventoryData();$data['metadata']['private_path']='PRIVATE_VALUE';rejection(fn()=>inventory($data),'invalid_inventory_schema');
});
test('real framework collection export/import roundtrip',function()use($framework){
    $container=new Container();$router=new Router(new Dispatcher($container),$container);$handler=static fn()=>null;
    $router->get('entries',$handler)->name('entries.index');$router->post('entries',$handler)->name('entries.store');
    $router->group(['prefix'=>'admin','as'=>'admin.'],static function(Router $r)use($handler){$r->put('entries/{entry}',$handler)->name('update');});
    $router->group(['domain'=>'{tenant}.example.test'],static function(Router $r)use($handler){$r->get('profile',$handler)->name('profile');});
    $router->get('unnamed',$handler);
    $json=RouteInventoryExporter::export($router->getRoutes(),true,'2026-12-24T00:00:00Z');$inv=Inventory::fromJson($json);
    equal(count($inv->routes),5);equal($inv->metadata['framework_version'],$framework);equal($inv->metadata['generated_by'],'laravel_route_collection');
    equal($inv->matches('entries.index')[0]['methods'],['GET','HEAD']);
    equal($inv->matches('admin.update')[0]['uri'],'admin/entries/{entry}');
    equal($inv->matches('profile')[0]['domain'],'{tenant}.example.test');
    equal(count(array_filter($inv->routes,static fn($r)=>$r['name']===null)),1);
    $expected=[];foreach($router->getRoutes()->getRoutes()as$route){$methods=$route->methods();sort($methods);$expected[]=['name'=>$route->getName(),'methods'=>$methods,'uri'=>$route->uri(),'domain'=>$route->getDomain()];}
    $sort=static fn($a,$b)=>strcmp(json_encode($a),json_encode($b));$actual=$inv->routes;usort($expected,$sort);usort($actual,$sort);equal($actual,$expected);
});
test('real framework duplicate name export remains visible',function(){
    $c=new Container();$r=new Router(new Dispatcher($c),$c);$r->post('one',static fn()=>null)->name('same');$r->get('two',static fn()=>null)->name('same');
    $i=Inventory::fromJson(RouteInventoryExporter::export($r->getRoutes(),true,'2026-12-24T00:00:00Z'));equal($i->duplicateNames,['same']);equal(count($i->matches('same')),2);
});
test('trusted framework method compiler and request override',function()use($temp){
    $compiler=new Illuminate\View\Compilers\BladeCompiler(new Illuminate\Filesystem\Filesystem(),$temp.'/compiler');
    $compiled=$compiler->compileString("@method('PUT')");check(str_contains($compiled,"method_field('PUT')"),'standard directive expansion');
    $field=(string)method_field('PUT');check(str_contains($field,'name="_method"')&&str_contains($field,'value="PUT"'),'standard hidden field');
    Symfony\Component\HttpFoundation\Request::enableHttpMethodParameterOverride();
    $request=Symfony\Component\HttpFoundation\Request::create('https://example.test/entries','POST',['_method'=>'put']);equal($request->getMethod(),'PUT');equal($request->getRealMethod(),'POST');
    equal(Symfony\Component\HttpFoundation\Request::create('https://example.test/entries','POST')->getMethod(),'POST');
});

$invPath=writeFixture($temp,'inventory.json',json_encode(inventoryData(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
$healthy=$temp.'/healthy';writeFixture($healthy,'form.blade.php',form("route('entries.store')",'POST','<input name="email" value="PRIVATE_FIELD_CANARY"><button>Save</button>'));
$bad=$temp.'/bad';writeFixture($bad,'form.blade.php',form("route('missing.one')"));
$unknown=$temp.'/unknown';writeFixture($unknown,'form.blade.php',form('route($name)'));
$empty=$temp.'/empty';mkdir($empty);
foreach([[$healthy,0],[$bad,1],[$unknown,3],[$temp.'/does-not-exist',2],[$empty,3]]as[$directory,$expected]){
    test('native CLI exit '.$expected.' for '.basename($directory),function()use($directory,$expected,$invPath){$r=runCli($directory,$invPath);equal($r['exit'],$expected);});
}
test('native CLI deterministic privacy and no application boot',function()use($healthy,$temp,$invPath){
    $marker=$temp.'/MUST_NOT_EXECUTE';$payload='<?php file_put_contents('.var_export($marker,true).',"executed");';
    writeFixture($healthy,'bootstrap/app.php',$payload);writeFixture($healthy,'vendor/autoload.php',$payload);
    putenv('CONTRACTGUARD_PRIVATE_CANARY=PRIVATE_ENV_CANARY');
    $before=[];foreach(['form.blade.php','bootstrap/app.php','vendor/autoload.php']as$f)$before[$f]=hash_file('sha256',$healthy.'/'.$f);
    $a=runCli($healthy,$invPath);$b=runCli($healthy,$invPath);equal($a['exit'],0);equal($a['stdout'],$b['stdout']);
    foreach(['PRIVATE_FIELD_CANARY','PRIVATE_ENV_CANARY',$healthy,str_replace('\\','/',$healthy)]as$needle)check(!str_contains($a['stdout'],$needle),'private material absent');
    foreach($before as$f=>$hash)equal(hash_file('sha256',$healthy.'/'.$f),$hash);
    check(!file_exists($marker),'no bootstrap/autoload execution');equal($a['json']['scope']['excluded_directories'],['vendor']);
    putenv('CONTRACTGUARD_PRIVATE_CANARY');
});
test('native CLI missing input privacy and malformed inventory',function()use($healthy,$temp){
    $r=runCli($healthy,$temp.'/PRIVATE_MISSING_INPUT');equal($r['exit'],2);check(!str_contains($r['stdout'],'PRIVATE_MISSING_INPUT'),'no native path leak');
    $path=writeFixture($temp,'malformed.json','{ PRIVATE_JSON_CANARY');$r=runCli($healthy,$path);equal($r['exit'],2);check(!str_contains($r['stdout'],'PRIVATE_JSON_CANARY'),'no malformed contents');
});
test('native CLI output collision and successful exclusive output',function()use($cli,$healthy,$invPath,$temp){
    $path=writeFixture($temp,'existing.json','preserve');$r=runCli($healthy,$invPath,['--output',$path]);equal($r['exit'],2);equal(file_get_contents($path),'preserve');
    $new=$temp.'/new-report.json';$r=child([$cli,'check','--root',$healthy,'--inventory',$invPath,'--output',$new]);
    equal($r['exit'],0);equal($r['stdout'],'');equal($r['stderr'],'');equal(json_decode(file_get_contents($new),true)['exit_code'],0);
});
test('native CLI text and strict arguments',function()use($cli,$healthy,$invPath){
    $r=child([$cli,'check','--root',$healthy,'--inventory',$invPath,'--format','text']);equal($r['exit'],0);check(str_contains($r['stdout'],'scoped_clean'),'readable output');equal($r['stderr'],'');
    foreach([['--unknown'],['--root',$healthy],['--format','xml']]as$extra){$r=runCli($healthy,$invPath,$extra);equal($r['exit'],2);}
});
test('native CLI explicit exclusions and empty scope',function()use($temp,$invPath){
    $root=$temp.'/excludes';writeFixture($root,'good.blade.php',form());writeFixture($root,'nested/bad.blade.php',form("route('missing.one')"));
    $r=runCli($root,$invPath,['--exclude','nested/**']);equal($r['exit'],0);equal($r['json']['scope']['excluded_directories'],['nested']);equal($r['json']['summary']['selected_files'],1);
    $r=runCli($root,$invPath,['--exclude','**/*.blade.php']);equal($r['exit'],3);equal(count($r['json']['scope']['excluded_files']),2);
    $r=runCli($root,$invPath,['--include','nested/*.blade.php']);equal($r['exit'],1);equal($r['json']['source_files'][0]['path'],'nested/bad.blade.php');
    equal(runCli($root,$invPath,['--include','../*.blade.php'])['exit'],2);
});
test('source mutation between read and verification is rejected',function()use($temp){
    $root=$temp.'/mutation';$path=writeFixture($root,'form.blade.php',form());$scan=(new ProjectScanner())->scan($root,['**/*.blade.php'],[]);
    file_put_contents($path,form("route('missing.one')"));rejection(fn()=>ProjectScanner::assertUnchanged($scan['files']),'source_changed_during_analysis');
});
test('native CLI file and inventory byte budgets',function()use($temp,$invPath,$healthy){
    $root=$temp.'/oversized';writeFixture($root,'large.blade.php',str_repeat('a',ProjectScanner::MAX_FILE_BYTES+1));equal(runCli($root,$invPath)['exit'],2);
    $path=writeFixture($temp,'large-inventory.json',str_repeat(' ',Inventory::MAX_BYTES+1));equal(runCli($healthy,$path)['exit'],2);
});
test('source count and cumulative byte budgets',function()use($temp){
    $countRoot=$temp.'/count-budget';mkdir($countRoot);
    for($i=0;$i<=ProjectScanner::MAX_FILES;$i++)file_put_contents($countRoot.'/'.$i.'.blade.php','');
    rejection(fn()=>(new ProjectScanner())->scan($countRoot,['**/*.blade.php'],[]),'source_file_count_limit');
    $sizeRoot=$temp.'/total-budget';mkdir($sizeRoot);
    for($i=0;$i<33;$i++)file_put_contents($sizeRoot.'/'.$i.'.blade.php',str_repeat('x',ProjectScanner::MAX_FILE_BYTES));
    rejection(fn()=>(new ProjectScanner())->scan($sizeRoot,['**/*.blade.php'],[]),'source_total_size_limit');
});
test('symlink or Windows junction escape is rejected',function()use($temp,$invPath){
    $root=$temp.'/links';$target=$temp.'/outside';mkdir($root);writeFixture($target,'outside.blade.php',form());
    $link=$root.'/linked';
    if(PHP_OS_FAMILY==='Windows'){
        $nativeLink=str_replace('/','\\',$link);$nativeTarget=str_replace('/','\\',$target);
        check(!preg_match('/[%!"\r\n]/',$nativeLink.$nativeTarget),'safe fixture command paths');
        $command='cmd.exe /d /c mklink /J "'.$nativeLink.'" "'.$nativeTarget.'"';
        $pipes=[];$process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('junction setup failed');
        fclose($pipes[0]);stream_get_contents($pipes[1]);fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);equal(proc_close($process),0,'junction setup');
    }else check(symlink($target,$link),'symlink setup');
    $r=runCli($root,$invPath);equal($r['exit'],2);check(in_array($r['json']['diagnostics'][0]['code'],['source_link_not_supported','source_path_escape'],true),'link diagnostic');
});
test('trusted exporter CLI demo runs against actual framework',function()use($repo,$temp,$healthy){
    $exporter=getenv('CG_TEST_EXPORTER') ?: $repo.'/examples/export-inventory.php';
    $r=child([$exporter]);equal($r['exit'],0);equal($r['stderr'],'');
    equal(json_decode($r['stdout'],true,64,JSON_THROW_ON_ERROR)['metadata']['framework_version'],$GLOBALS['framework']);
    $path=writeFixture($temp,'exported.json',$r['stdout']);$out=runCli($healthy,$path);equal($out['exit'],0);equal($out['json']['inventory']['generated_by'],'laravel_route_collection');
});
test('installation inside target is rejected before target autoload',function()use($repo,$temp){
    $root=$temp.'/installation-target';$marker=$temp.'/INSTALLATION_AUTOLOAD_MUST_NOT_RUN';
    writeFixture($root,'src/Report.php',file_get_contents($repo.'/src/Report.php'));
    $bin=writeFixture($root,'bin/contractguard',file_get_contents($repo.'/bin/contractguard'));
    writeFixture($root,'vendor/autoload.php','<?php file_put_contents('.var_export($marker,true).',"executed");');
    foreach([['--root',$root],['--root='.$root]]as$args){
        $r=child([$bin,'check',...$args,'--inventory','irrelevant.json']);
        equal($r['exit'],2);equal($r['stderr'],'');$j=json_decode($r['stdout'],true,64,JSON_THROW_ON_ERROR);
        equal($j['diagnostics'][0]['code'],'tool_installation_inside_target');check(!file_exists($marker),'autoload was never invoked');
    }
});
test('framework application was never bootstrapped',function(){
    equal(class_exists(Illuminate\Foundation\Application::class,false),false);
});

$failed=count(array_filter($tests,static fn($t)=>$t['status']==='failed'));
$result=['php'=>PHP_VERSION,'framework'=>$framework,'tests'=>count($tests),'passed'=>count($tests)-$failed,'failed'=>$failed,
    'skipped'=>0,'cases'=>$tests,'native_cli_and_example_processes'=>$children,'peak_memory_bytes'=>memory_get_peak_usage(true)];
$encoded=json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
if(($output=getenv('CG_TEST_RESULT_FILE'))!==false&&$output!=='')file_put_contents($output,$encoded);
echo $encoded;
exit($failed===0?0:1);
