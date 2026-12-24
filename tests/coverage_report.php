<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
$merged=[];
foreach(array_slice($argv,1) as $file) {
    $report=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    foreach($report as $path=>$lines) foreach($lines as $line=>$status) $merged[$path][$line]=max($merged[$path][$line]??-2,$status);
}
echo "Line coverage (domain.php, jwt.php, lib.php only; excludes controllers, network and UI)\n";
$total=0;$covered=0;
foreach($merged as $path=>$lines) {
    $executable=count(array_filter($lines,fn($s)=>$s!==-2));
    $hit=count(array_filter($lines,fn($s)=>$s>0));$total+=$executable;$covered+=$hit;
    printf("%s: %d/%d (%.1f%%)\n",$path,$hit,$executable,$executable?100*$hit/$executable:0);
}
if (!$total) throw new RuntimeException('No executable coverage collected.');
printf("Scoped total: %d/%d (%.1f%%)\n",$covered,$total,100*$covered/$total);
