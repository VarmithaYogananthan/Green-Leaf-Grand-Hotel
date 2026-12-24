<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !function_exists('xdebug_start_code_coverage')) throw new RuntimeException('Coverage requires Xdebug.');
$root=dirname(__DIR__).DIRECTORY_SEPARATOR;
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE,XDEBUG_PATH_INCLUDE,[$root]);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function() use($root): void {
    $data=xdebug_get_code_coverage();$filtered=[];
    foreach (['domain.php','jwt.php','lib.php'] as $file) $filtered[$file]=$data[$root.$file]??[];
    $path=getenv('HOTEL_COVERAGE_FILE');
    if (!$path || file_put_contents($path,json_encode($filtered,JSON_THROW_ON_ERROR))===false) throw new RuntimeException('Coverage output path is missing or invalid.');
});
