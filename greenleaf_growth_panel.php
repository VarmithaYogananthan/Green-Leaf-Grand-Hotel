<?php
if(!isset($admin,$pdo)||($admin['role']??'')!=='admin'){http_response_code(403);exit('Admin only.');}
require_once __DIR__.'/greenleaf_growth.php';
try{
    $growthRows=glGrowthData($pdo,new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')),demoTable());
}catch(Throwable $e){error_log('Hotel growth: '.$e->getMessage());$growthRows=null;}
?>
<section id="gl-growth" class="gl-screen">
    <div class="desk-heading"><div><h1>Hotel growth</h1><p>Six months of actual booking and payment records · Sri Lanka time</p></div><a class="btn muted" href="admin_dashboard.php#gl-growth">Refresh figures</a></div>
    <?php if($growthRows===null):?><div class="alert error">Growth data is unavailable. Check database permissions or try again.</div>
    <?php else:?>
    <div class="gl-growth-grid">
    <?php foreach([
        ['bookings','Confirmed reservations','Bookings confirmed in each month; excludes cancelled, expired and payment holds.','leaf',false],
        ['nights','Reserved room nights','Reserved nights falling within each month; not measured physical occupancy.','maroon',false],
        ['actual','Actual payment receipts','Payments currently marked paid, before separate refund adjustments; not profit.','leaf',true],
        ['demo','Demo payment history','Unrefunded simulated payments only. Not real hotel revenue.','gold',true]
    ] as [$metric,$title,$description,$color,$currency]):
        $peak=max(1,...array_column($growthRows,$metric));
        $total=array_sum(array_column($growthRows,$metric));
    ?>
        <article class="desk-card gl-growth-chart">
            <div class="desk-card-head"><h2><?=h($title)?></h2></div>
            <p class="gl-growth-total"><?= $currency?money($total):(int)$total ?></p>
            <div class="gl-growth-bars" role="list" aria-label="<?=h($title)?>">
                <?php foreach($growthRows as $r):$value=$r[$metric];$height=100*$value/$peak;?>
                <div class="gl-growth-month" role="listitem" aria-label="<?=h($r['label'].': '.($currency?money($value):(string)$value))?>">
                    <span class="gl-growth-value" title="<?=h($currency?money($value):(string)$value)?>"><?=$currency?number_format($value,0):(int)$value?></span>
                    <div class="gl-growth-rail"><div class="gl-growth-bar <?=h($color)?>" style="--bar-height:<?=number_format($height,3,'.','')?>%"></div></div>
                    <span><?=h($r['label'])?></span>
                </div>
                <?php endforeach;?>
            </div>
            <p class="small"><?=h($description)?><?= $currency?' Chart labels in LKR.':'' ?></p>
        </article>
    <?php endforeach;?>
    </div>
    <p class="small">* Current month through today; previous months are complete. Payment holds and demo money do not count as real confirmed revenue.</p>
    <details class="desk-card"><summary>View exact monthly data</summary><div class="table-scroll"><table class="desk-table"><thead><tr><th>Month</th><th>Confirmed reservations</th><th>Reserved room nights</th><th>Actual receipts</th><th>Demo payments</th></tr></thead><tbody>
    <?php foreach($growthRows as $r):?><tr><td><?=h($r['label'])?></td><td><?=$r['bookings']?></td><td><?=$r['nights']?></td><td><?=money($r['actual'])?></td><td><?=money($r['demo'])?></td></tr><?php endforeach;?>
    </tbody></table></div></details>
    <?php endif;?>
</section>
