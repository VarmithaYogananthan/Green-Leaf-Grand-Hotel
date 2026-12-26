<?php
declare(strict_types=1);
// Install in-place from the hotel project directory. No database/config changes.
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Run this update from PowerShell using PHP CLI.'); }
$root=__DIR__;
$dryRun=in_array('--check',$argv,true);
function fail(string $message): never { fwrite(STDERR,"UPDATE STOPPED: ".$message.PHP_EOL); exit(1); }
function replaceOne(string $text,string $from,string $to,string $file): string {
    if (substr_count($text,$from)!==1) fail($file.': expected code was not found exactly once. No current project files changed.');
    return str_replace($from,$to,$text);
}
function lintPhp(string $path): void {
    if (!function_exists('exec')) fail('PHP CLI exec is disabled. Run PHP with exec enabled to lint safely.');
    $output=[]; $status=1;
    exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($path).' 2>&1',$output,$status);
    if ($status!==0) fail('Syntax check failed: '.implode(PHP_EOL,$output));
}
$required=['admin_dashboard.php','payment.php','lib.php','config.php','greenleaf_admin_overview.php','greenleaf_staff_details.php','greenleaf_card_preview.php',
    'greenleaf_admin_shell.php','greenleaf_admin_search.php','greenleaf_hr.php','greenleaf_payroll.php','greenleaf_payroll_panel.php','greenleaf_setup_staff.php','greenleaf_setup_admin_pro.php','greenleaf_admin_pro.css','greenleaf_admin_tools.js'];
foreach($required as $name) if(!is_file($root.DIRECTORY_SEPARATOR.$name)) fail('Missing '.$name.'. Extract the update files into the existing hotel folder.');
$original=[];
foreach (['admin_dashboard.php','payment.php','lib.php'] as $name) {
    $read=file_get_contents($root.DIRECTORY_SEPARATOR.$name);
    if ($read===false) fail('Could not read '.$name);
    $original[$name]=$read;
}
$updated=$original;
foreach ($updated as $name=>$contents) $updated[$name]=str_replace("\r\n","\n",$contents);
$adminMarker="<?php require __DIR__.'/greenleaf_admin_overview.php'; ?>";
if (!str_contains($updated['admin_dashboard.php'],'greenleaf_admin_overview.php')) {
    $pattern='~<section\b[^>]*>\s*<h2>\s*Add a room\s*</h2>~i';
    if (preg_match($pattern,$updated['admin_dashboard.php'],$matches)===1) {
        $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$matches[0],$adminMarker."\n".$matches[0],'admin_dashboard.php');
    } else {
        $anchor='<h1>Hotel management</h1>';
        $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$anchor,$anchor."\n".$adminMarker,'admin_dashboard.php');
    }
}
if (!str_contains($updated['payment.php'],'greenleaf_card_preview.php')) {
    $updated['payment.php']=replaceOne($updated['payment.php'],'<div class="demo-actions">',"<?php require __DIR__.'/greenleaf_card_preview.php'; ?>"."\n".'<div class="demo-actions">','payment.php');
}
if (!str_contains($updated['payment.php'],"\$methodName.=' card';")) {
    $anchor=<<<'CODE'
$methodName=$methods[$key][0];
CODE;
    $replacement=<<<'CODE'
$methodName=$methods[$key][0];
    if ($methods[$key][2]==='card') $methodName.=' card';
CODE;
    $updated['payment.php']=replaceOne($updated['payment.php'],$anchor,$replacement,'payment.php');
}
// A demo may only run from a loopback request in sandbox mode. Do not make live payments look paid.
if (!str_contains($updated['lib.php'],'// GreenLeaf local demo update')) {
    $pattern='~function localDemoEnabled\(\): bool\s*\{.*?^\}~ms';
    if (preg_match_all($pattern,$updated['lib.php'],$matches)!==1) fail('lib.php: localDemoEnabled function not found exactly once.');
    $replacement=<<<'CODE'
function localDemoEnabled(): bool {
    // GreenLeaf local demo update
    $loopback=['localhost','127.0.0.1','[::1]'];
    $remote=$_SERVER['REMOTE_ADDR']??'';
    $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
    $configuredHost=strtolower((string)parse_url((string)cfg('base_url'),PHP_URL_HOST));
    $explicit=cfg('local_payment_demo',null);
    return cfg('payhere_sandbox',true)
        && $explicit!==false
        && (in_array($configuredHost,$loopback,true) || $explicit===true)
        && in_array($host,$loopback,true)
        && in_array($remote,['127.0.0.1','::1','::ffff:127.0.0.1'],true);
}
CODE;
    $updated['lib.php']=replaceOne($updated['lib.php'],$matches[0][0],$replacement,'lib.php');
}
// MySQL foreign keys require booking_id to use the actual type and signedness of hms_bookings.id.
if (!str_contains($updated['lib.php'],'// GreenLeaf matching booking ID type')) {
    $anchor=<<<'CODE'
$pdo->exec("CREATE TABLE IF NOT EXISTS hms_demo_payments (
            booking_id BIGINT UNSIGNED NOT NULL,
CODE;
    // Some versions place phase on the same line; replace just through the comma.
    $replacement=<<<'CODE'
// GreenLeaf matching booking ID type
        $q=$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hms_bookings' AND COLUMN_NAME='id'");
        $idType=strtolower((string)$q->fetchColumn());
        if (!preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?$/D',$idType)) throw new LogicException('Unsupported booking ID type. Check hms_bookings.id.');
        $pdo->exec("CREATE TABLE IF NOT EXISTS hms_demo_payments (
            booking_id {$idType} NOT NULL,
CODE;
    $updated['lib.php']=replaceOne($updated['lib.php'],$anchor,$replacement,'lib.php');
}
// Add the Pro sidebar and payroll panel without replacing the original dashboard.
if (!str_contains($updated['admin_dashboard.php'],'greenleaf_admin_shell.php')) {
    $heading='<h1>Hotel management</h1>';
    $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$heading,"<?php require __DIR__.'/greenleaf_admin_shell.php'; ?>"."\n".$heading,'admin_dashboard.php');
    $pattern='~<\?php\s+uiFooter\(\)\s*;\s*\?>~';
    if(preg_match_all($pattern,$updated['admin_dashboard.php'],$matches)!==1)fail('Dashboard footer was not found exactly once.');
    $close='</div></div><script src="greenleaf_admin_tools.js" defer></script>'.PHP_EOL;
    $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$matches[0][0],$close.$matches[0][0],'admin_dashboard.php');
}
if(!str_contains($updated['admin_dashboard.php'],'greenleaf_payroll_panel.php')){
    $marker="<?php require __DIR__.'/greenleaf_admin_overview.php'; ?>";
    $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$marker,$marker."\n"."<?php require __DIR__.'/greenleaf_payroll_panel.php'; ?>",'admin_dashboard.php');
}
$navSections=[
    'Add a room'=>'gl-rooms','Manage reservations'=>'gl-bookings',
    'Reception / third-party / walk-in booking'=>'gl-reception',
    'Optional services'=>'gl-activities','Channel pricing'=>'gl-rates',
    'Refund work queue'=>'gl-refunds','Late payment reconciliation'=>'gl-reconciliation',
    'Chargeback review'=>'gl-chargebacks','Recent notification attempts (sent = provider accepted)'=>'gl-notifications'
];
foreach($navSections as $title=>$id){
    if(str_contains($updated['admin_dashboard.php'],'id="'.$id.'"'))continue;
    $pattern='~(<section\b[^>]*>)(\s*<h2>\s*'.preg_quote($title,'~').'\s*</h2>)~i';
    if(preg_match_all($pattern,$updated['admin_dashboard.php'],$found)!==1)fail('Dashboard section not found: '.$title.'. Send the current admin_dashboard.php for compatibility review.');
    // Retain any existing section IDs by placing a nested anchor rather than replacing them.
    $new=$found[1][0].'<span id="'.$id.'" class="gl-section-anchor"></span>'.$found[2][0];
    $updated['admin_dashboard.php']=replaceOne($updated['admin_dashboard.php'],$found[0][0],$new,'admin_dashboard.php');
}
foreach ($updated as $name=>$contents) {
    $contents=str_replace("\r\n","\n",$contents);
    if (str_contains($original[$name],"\r\n")) $updated[$name]=str_replace("\n","\r\n",$contents); else $updated[$name]=$contents;
}
$changes=array_filter($updated,fn($data,$name)=>$data!==$original[$name],ARRAY_FILTER_USE_BOTH);
foreach (array_filter($required,fn($name)=>str_starts_with($name,'greenleaf_')&&str_ends_with($name,'.php')) as $name) lintPhp($root.DIRECTORY_SEPARATOR.$name);
$staged=[];
foreach($changes as $name=>$data){
    $tmp=tempnam(sys_get_temp_dir(),'greenleaf-stage-');
    if ($tmp===false || file_put_contents($tmp,$data)!==strlen($data)) fail('Could not stage '.$name);
    $staged[$name]=$tmp;
    lintPhp($tmp);
}
if($dryRun){ foreach($staged as $tmp) unlink($tmp); echo "Check passed. ".count($changes)." project file(s) would be changed; no files modified.".PHP_EOL; exit; }
if(!$changes){ echo "Update is already installed. All new files passed PHP syntax checks.".PHP_EOL; exit; }
$backup=sys_get_temp_dir().DIRECTORY_SEPARATOR.'GreenLeaf_before_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
if(!mkdir($backup,0700)) fail('Could not create backup directory.');
foreach($changes as $name=>$data){
    $path=$root.DIRECTORY_SEPARATOR.$name;
    if(file_get_contents($path)!==$original[$name]) fail('Project changed during the update. No files modified.');
    if(file_put_contents($backup.DIRECTORY_SEPARATOR.$name,$original[$name])!==strlen($original[$name])) fail('Could not back up '.$name);
}
$written=[];
foreach($changes as $name=>$data) {
    $path=$root.DIRECTORY_SEPARATOR.$name;
    $written[]=$name;
    if(file_put_contents($path,$data,LOCK_EX)!==strlen($data)){
        $restored=true;
        foreach($written as $old) if(file_put_contents($root.DIRECTORY_SEPARATOR.$old,$original[$old],LOCK_EX)!==strlen($original[$old])) $restored=false;
        fail($restored?'Could not write '.$name.'. Original files restored.':'Write/rollback error. Restore original files from '.$backup);
    }
}
foreach($staged as $tmp) unlink($tmp);
echo "UPDATE INSTALLED SUCCESSFULLY".PHP_EOL;
echo "Updated: ".implode(', ',array_keys($changes)).PHP_EOL;
echo "Backup: ".$backup.PHP_EOL;
echo "Next: run greenleaf_setup_staff.php and greenleaf_setup_admin_pro.php, then refresh the admin dashboard.".PHP_EOL;
