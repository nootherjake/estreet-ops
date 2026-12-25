<?php
header('Content-Type: text/plain');
$h='/home/estreetjapan';
foreach(glob("$h/repositories/*") as $d){echo "repo $d\n"; foreach(['site--business-operations.html','.cpanel.yml','hooks--diag.php'] as $f) echo "  $f ".(file_exists("$d/$f")?date('c',filemtime("$d/$f")).' '.filesize("$d/$f"):'missing')."\n";
 $hd=@file_get_contents("$d/.git/HEAD"); echo "  HEAD ".trim($hd)."\n"; $o=@shell_exec("cd $d && git log --oneline -3 2>&1"); echo "  log: $o\n";}
$t="$h/public_html/business-operations/index.html";
echo "target perms ".substr(sprintf('%o',fileperms($t)),-4)." owner ".posix_getpwuid(fileowner($t))['name']." me ".posix_getpwuid(posix_geteuid())['name']."\n";
