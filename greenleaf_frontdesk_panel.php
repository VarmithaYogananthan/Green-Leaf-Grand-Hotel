<?php
// Included only after the admin/manager authentication guard.
if(!isset($admin,$pdo,$rooms) || !in_array($admin['role']??'',['admin','manager'],true)){http_response_code(403);exit('Operator only.');}
require_once __DIR__.'/greenleaf_frontdesk.php';
$deskManager=$admin['role']==='manager';
$deskHome=$deskManager?'manager_dashboard.php':'admin_dashboard.php';
$deskOps=$deskManager?'manager_operations.php':'admin_operations.php';
$deskMetrics=$deskManager?($metrics??[]):($opMetrics??[]);
$deskToday=glDeskToday();$deskDay=$deskToday->format('Y-m-d');
$deskStart=glDeskDate($_GET['calendar_date']??null,$deskToday);
$deskDays=glDeskDays($deskStart);
$deskGrid=glDeskWeek($pdo,$deskStart);
$deskTodayGrid=$deskStart->format('Y-m-d')===$deskDay?$deskGrid:glDeskWeek($pdo,$deskToday);
$deskAvailability=glDeskAvailability($rooms,$deskTodayGrid,$deskDay);
$deskGroups=glDeskDay($pdo,$deskDay);
$deskWork=glDeskWork($pdo);
$deskSearch=is_string($_GET['room_search']??null)?trim(substr($_GET['room_search'],0,120)):'';
$deskRooms=array_filter($rooms,fn($r)=>$deskSearch===''||stripos($r['room_number'].' '.$r['room_name'].' '.$r['room_type'],$deskSearch)!==false);
$deskCalendarLink=fn(DateTimeImmutable $date)=>$deskHome.'?'.http_build_query(['calendar_date'=>$date->format('Y-m-d'),'room_search'=>$deskSearch]).'#gl-calendar';
$deskBookingLink=fn($b)=>$deskHome.'?booking='.(int)$b['id'].'#gl-bookings';
$deskReceptionDate=glDeskDate($_GET['arrival']??null,$deskToday);
if($deskReceptionDate<$deskToday)$deskReceptionDate=$deskToday;
$deskSelectedRoom=max(0,(int)($_GET['room']??0));
$deskPercent=$deskAvailability['active']?round(100*$deskAvailability['booked']/$deskAvailability['active']):0;
?>
<section id="gl-dashboard" class="gl-screen">
    <div class="desk-heading"><div><p class="desk-eyebrow"><?=h($deskToday->format('l, d F Y'))?> · Sri Lanka</p><h1>Hotel overview</h1><p>Welcome, <?=h($admin['name'])?>.</p></div><a class="btn" href="#gl-reception">+ New reservation</a></div>
    <div class="desk-kpis">
        <a class="desk-kpi" href="#gl-calendar"><span>Available tonight</span><strong><?=$deskAvailability['available']?><small> / <?=$deskAvailability['active']?></small></strong><span>Active room inventory</span></a>
        <a class="desk-kpi" href="#gl-frontdesk"><span>Arrivals to process</span><strong><?=count($deskGroups['arrivals'])?></strong><span>Today and overdue</span></a>
        <a class="desk-kpi" href="#gl-frontdesk"><span>Departures to process</span><strong><?=count($deskGroups['departures'])?></strong><span>Today and overdue</span></a>
        <a class="desk-kpi" href="#gl-frontdesk"><span>In-house reservations</span><strong><?=count($deskGroups['in_house'])?></strong><span>Checked in / checking out</span></a>
    </div>
    <?php if(!$deskManager):?><div class="desk-card gl-growth-shortcut"><div><h2>Hotel growth</h2><p>Monthly bookings, reserved room nights and payment trends.</p></div><a class="btn" href="#gl-growth">View growth charts</a></div><?php endif;?>
    <div class="desk-overview-grid">
        <div class="desk-card"><div class="desk-card-head"><h2>Tonight's room inventory</h2><a href="#gl-calendar">Calendar →</a></div>
            <div class="desk-rate"><strong><?=$deskPercent?>%</strong><span>Unavailable</span></div>
            <div class="desk-progress" role="img" aria-label="<?=$deskAvailability['booked']?> unavailable of <?=$deskAvailability['active']?> active rooms"><div style="width:<?=$deskPercent?>%"></div></div>
            <div class="desk-inventory"><div><span class="desk-dot available"></span>Available<strong><?=$deskAvailability['available']?></strong></div><div><span class="desk-dot reserved"></span>Unavailable<strong><?=$deskAvailability['booked']?></strong></div><div><span class="desk-dot inactive"></span>Inactive<strong><?=$deskAvailability['disabled']?></strong></div></div>
            <p class="small">Night availability is based on reservation dates; it does not confirm a room is clean or already vacated.</p>
        </div>
        <div class="desk-card"><div class="desk-card-head"><h2>Operations</h2><a href="<?=h($deskOps)?>?view=requests">All requests →</a></div>
            <div class="desk-queue">
            <?php foreach([['Open cleaning requests','housekeeping',$deskOps.'?view=requests&type=room_cleaning'],['Open complaints','complaints',$deskOps.'?view=requests&type=complaint'],['Open service requests','services',$deskOps.'?view=requests'],['Pending leave','leave',$deskOps.'?view=leave']] as [$label,$key,$url]):?>
                <a href="<?=h($url)?>"><span><?=h($label)?></span><strong><?=h((string)($deskMetrics[$key]??'—'))?></strong><span aria-hidden="true">›</span></a>
            <?php endforeach;?>
            </div>
        </div>
    </div>
    <div class="desk-card"><div class="desk-card-head"><h2>Priority work queue</h2><a href="<?=h($deskOps)?>?view=requests">Manage work →</a></div>
        <?php if($deskWork===null):?><p class="small">Guest request data is unavailable.</p>
        <?php elseif(!$deskWork):?><p class="desk-empty">No open guest requests.</p>
        <?php else:?><div class="table-scroll"><table class="desk-table"><thead><tr><th>Request</th><th>Room</th><th>Priority</th><th>Assigned to</th><th>Status</th></tr></thead><tbody>
        <?php foreach($deskWork as $work):?><tr><td><a href="<?=h($deskOps.'?view=requests&id='.(int)$work['id'])?>"><?=h(glOpTypes()[$work['request_type']]??glOpLabel($work['request_type']))?> #<?=(int)$work['id']?></a></td><td><?=h((string)$work['room_number'])?></td><td><span class="desk-pill <?=h($work['priority'])?>"><?=h(glOpLabel($work['priority']))?></span></td><td><?=h($work['assignee']??'Unassigned')?></td><td><?=h(glOpLabel($work['status']))?></td></tr><?php endforeach;?>
        </tbody></table></div><?php endif;?>
    </div>
</section>
<section id="gl-calendar" class="gl-screen">
    <div class="desk-heading"><div><h1>Reservation calendar</h1><p>Seven nights · <?=h($deskStart->format('d M Y').' – '.$deskStart->modify('+6 days')->format('d M Y'))?></p></div><a class="btn" href="#gl-reception">+ New reservation</a></div>
    <div class="desk-card">
        <div class="desk-calendar-toolbar">
            <div class="desk-calendar-nav"><a class="btn muted" href="<?=h($deskCalendarLink($deskStart->modify('-7 days')))?>" aria-label="Previous week">←</a><a class="btn muted" href="<?=h($deskCalendarLink($deskToday))?>">Today</a><a class="btn muted" href="<?=h($deskCalendarLink($deskStart->modify('+7 days')))?>" aria-label="Next week">→</a></div>
            <form method="get" action="<?=h($deskHome)?>#gl-calendar"><label>Start date<input type="date" name="calendar_date" value="<?=h($deskDays[0])?>" required></label><label>Room search<input type="search" name="room_search" value="<?=h($deskSearch)?>" maxlength="120" placeholder="Room number, name or type"></label><button>Apply</button></form>
        </div>
        <div class="desk-legend"><?php foreach(['available'=>'Available','confirmed'=>'Reserved','held'=>'Payment hold','checked_in'=>'In house','checkout_pending'=>'Checkout pending','completed'=>'Completed','needs_review'=>'Needs review','inactive'=>'Inactive'] as $k=>$v):?><span><i class="desk-dot <?=h($k)?>"></i><?=h($v)?></span><?php endforeach;?></div>
        <div class="desk-calendar-scroll" tabindex="0" aria-label="Weekly room calendar">
            <table class="desk-calendar"><thead><tr><th scope="col">Room</th><?php foreach($deskDays as $day):$d=new DateTimeImmutable($day);$a=glDeskAvailability($rooms,$deskGrid,$day);?><th scope="col" class="<?=$day===$deskDay?'desk-current-day':''?>"><span><?=h($d->format('D'))?></span><strong><?=h($d->format('d M'))?></strong><small><?=$a['available']?> free</small></th><?php endforeach;?></tr></thead><tbody>
            <?php foreach($deskRooms as $r):?><tr><th scope="row"><strong><?=h((string)$r['room_number'])?></strong><small><?=h($r['room_type'])?><?=!$r['is_active']?' · Inactive':''?></small></th>
            <?php foreach($deskDays as $day):$cells=$deskGrid[(int)$r['id']][$day]??[];?><td class="<?=$day===$deskDay?'desk-current-day':''?>">
                <?php if(!$cells):?><?php if($r['is_active']&&$day>=$deskDay):?><a class="desk-slot available" href="<?=h($deskHome.'?'.http_build_query(['room'=>(int)$r['id'],'arrival'=>$day]).'#gl-reception')?>" title="Create reservation for <?=h($r['room_number'].' on '.$day)?>">Available +</a><?php else:?><span class="desk-slot <?=$r['is_active']?'available':'inactive'?>"><?=$r['is_active']?'Available':'Inactive'?></span><?php endif;?>
                <?php else:foreach($cells as $b):?><a class="desk-slot <?=h($b['status'])?>" href="<?=h($deskBookingLink($b))?>" title="<?=h($b['guest_name'].' · '.$b['reference'].' · '.$b['check_in'].' to '.$b['check_out'])?>"><strong><?=h($b['guest_name'])?></strong><small><?=h(glDeskStatus($b['status']))?></small><?php if($b['status']==='held'):?><small class="gl-hold-clock" data-hold-seconds="<?=max(0,strtotime($b['hold_expires_at'].' UTC')-time())?>" title="<?=h(hotelLocalTime($b['hold_expires_at']))?>">Until <?=h(hotelLocalTime($b['hold_expires_at']))?></small><?php endif;?></a><?php endforeach;endif;?>
            </td><?php endforeach;?></tr><?php endforeach;?>
            <?php if(!$deskRooms):?><tr><td colspan="8">No matching rooms.</td></tr><?php endif;?>
            </tbody></table>
        </div>
        <p class="small">Select a reservation to manage it, or an available future night to create a booking. Each column represents one night; the checkout date is not a booked night. Availability counts include all active rooms, even when room search is applied. Payment holds are temporary: the calendar releases them automatically on the next request after expiry. Refresh the calendar to update counts.</p>
    </div>
<script src="assets/hold-clock.js?v=1" defer></script>
</section>
<section id="gl-frontdesk" class="gl-screen">
    <div class="desk-heading"><div><h1>Front desk</h1><p><?=h($deskToday->format('l, d F Y'))?> · Today and outstanding stays</p></div><a class="btn" href="#gl-reception">+ New reservation</a></div>
    <?php foreach(['arrivals'=>'Arrivals to process','departures'=>'Departures to process','in_house'=>'In-house reservations'] as $group=>$label):?>
    <section class="panel gl-searchable"><div class="desk-card-head"><h2><?=h($label)?></h2><span class="desk-count"><?=count($deskGroups[$group])?></span></div>
        <?php if(!$deskGroups[$group]):?><p class="desk-empty">No reservations in this queue.</p>
        <?php else:?><div class="table-scroll"><table class="desk-table"><thead><tr><th>Guest / Reference</th><th>Room</th><th>Check-in</th><th>Check-out</th><th>Status</th><th>Action</th></tr></thead><tbody>
        <?php foreach($deskGroups[$group] as $b):?><tr><td><strong><?=h($b['guest_name'])?></strong><br><small><?=h($b['reference'])?></small></td><td><?=h((string)$b['room_number'])?></td><td><?=h($b['check_in'])?><?=$group==='arrivals'&&$b['check_in']<$deskDay?' · Overdue':''?></td><td><?=h($b['check_out'])?><?=$group==='departures'&&$b['check_out']<$deskDay?' · Overdue':''?></td><td><?=h(glDeskStatus($b['status']))?></td><td><a href="<?=h($deskBookingLink($b))?>">Manage booking →</a></td></tr><?php endforeach;?>
        </tbody></table></div><?php endif;?>
    </section>
    <?php endforeach;?>
</section>
