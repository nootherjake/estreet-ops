<?php
header('Content-Type: text/plain');
$r=$_SERVER['DOCUMENT_ROOT'];
echo "docroot: $r\nscript: ".__FILE__."\nhome: ".dirname(__DIR__,2)."\n";
foreach(['business-operations','ja/business-operations','business-operations/property-facilities','ja/business-operations/property-facilities'] as $p){
 foreach([$r.'/'.$p.'/index.html',$r.'/'.$p.'/index.php'] as $f) echo $f.' => '.(file_exists($f)?date('c',filemtime($f)).' '.filesize($f):'missing')."\n";
}
echo "ls docroot: ".implode(' ',array_slice(scandir($r),0,80))."\n";
echo "ls docroot/business-operations: ".(is_dir("$r/business-operations")?implode(' ',scandir("$r/business-operations")):'none')."\n";
echo "writable: ".(is_writable("$r/business-operations")?'yes':'no')."\n";
