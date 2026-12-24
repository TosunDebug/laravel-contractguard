<?php
declare(strict_types=1);
$root=dirname(__DIR__);$files=[$root.'/bin/contractguard'];
foreach(['src','tests','examples']as$dir){
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir,FilesystemIterator::SKIP_DOTS))as$file)
  if($file->isFile()&&str_ends_with($file->getFilename(),'.php')&&!str_ends_with($file->getFilename(),'.blade.php'))$files[]=$file->getPathname();
}
sort($files,SORT_STRING);$results=[];$failed=0;
foreach($files as$file){
 $pipes=[];$p=proc_open([PHP_BINARY,'-l',$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('lint_process_failed');
 fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($p);
 if($exit!==0)$failed++;
 $results[]=['file'=>str_replace('\\','/',substr($file,strlen($root)+1)),'exit'=>$exit,'stdout'=>$out,'stderr'=>$err];
}
echo json_encode(['php'=>PHP_VERSION,'files'=>count($files),'failed'=>$failed,'results'=>$results],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
exit($failed===0?0:1);
