<?php
// Read-only legacy source; INSERT IGNORE into new catalog, never alter old tables.
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
require dirname(__DIR__).'/config.php';
$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$source=in_array('rooms',$tables,true)?'rooms':(in_array('room',$tables,true)?'room':null);
if(!$source){fwrite(STDERR,"No legacy rooms or room table exists. Add rooms using admin dashboard.\n");exit(1);}
$cols=array_map('strtolower',$pdo->query('SHOW COLUMNS FROM `'.$source.'`')->fetchAll(PDO::FETCH_COLUMN));
function pick(array $columns,array $aliases): ?string {foreach($aliases as $a)if(in_array($a,$columns,true))return $a;return null;}
$num=pick($cols,['room_number','room_no','roomno','room_num','room_id','roomid','id']);
$name=pick($cols,['room_name','roomname','name','type']);
$type=pick($cols,['room_type','roomtype','type','category']);
$price=pick($cols,['price_per_night','price','room_price','roomprice','rent','amount']);
$desc=pick($cols,['description','details']);$image=pick($cols,['image_path','image','photo']);$capacity=pick($cols,['max_guests','capacity','guest_count']);
echo 'Legacy table: '.$source.'; columns: '.implode(', ',$cols).PHP_EOL;
if(!$num||!$price){fwrite(STDERR,"Missing recognizable room number or nightly price. DO NOT guess mapping; add rooms manually, or adapt aliases after checking your schema.\n");exit(2);}
$rows=$pdo->query('SELECT * FROM `'.$source.'`')->fetchAll();$ins=$pdo->prepare('INSERT IGNORE INTO hms_rooms(room_number,room_name,room_type,description,image_path,max_guests,price_per_night) VALUES(?,?,?,?,?,?,?)');$count=0;$skipped=0;
foreach($rows as $r){$number=trim((string)$r[$num]);$p=(float)$r[$price];if(!$number||$p<=0){$skipped++;continue;}$roomName=$name?trim((string)$r[$name]):'Room '.$number;
 $photo=$image?basename((string)$r[$image]):'';if(!is_file(dirname(__DIR__).'/image/'.$photo))$photo='';
 $ins->execute([substr($number,0,40),substr($roomName?:'Room '.$number,0,160),substr($type?(string)$r[$type]:'Standard',0,100),$desc?(string)$r[$desc]:'',$photo,max(1,min(30,$capacity?(int)$r[$capacity]:2)),number_format($p,2,'.','')]);$count+=$ins->rowCount();}
echo "Imported {$count} new physical rooms; skipped {$skipped} invalid-price/number records. Legacy tables were not modified. Verify prices, images, types and capacity in admin before going live.\n";
