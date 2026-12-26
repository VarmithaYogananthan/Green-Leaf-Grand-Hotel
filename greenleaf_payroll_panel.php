<?php
if (!isset($admin,$pdo) || ($admin['role']??'')!=='admin') { http_response_code(403); exit('Admin only.'); }
require_once __DIR__.'/greenleaf_hr.php';
$glPayrollError='';
try { $glMonth=glMonth($_GET['month']??null); } catch(DomainException $e) { $glMonth=glMonth(); $glPayrollError=$e->getMessage(); }
$glPayroll=[];$glSalaryHistory=[];$glDueTotal=$glPaidTotal=$glOutstanding=$glDemoPaidTotal=$glDemoDueTotal=$glDemoOutstanding=$glSampleCount=0;$glRevenue=null;$glRevenueError=false;
try {
    $glPayroll=glPayrollRows($pdo,$glMonth);
    $glSalaryHistory=glSalaryPayments($pdo,$glMonth);
    foreach($glPayroll as $glRow){
        $glSalary=glCents((string)$glRow['monthly_salary']);$glPaid=glCents((string)$glRow['actual_paid']);
        if(glIsSampleStaff((string)$glRow['staff_code']))$glSampleCount++;
        else{$glDueTotal+=$glSalary;$glPaidTotal+=$glPaid;$glOutstanding+=max(0,$glSalary-$glPaid);}
        $demoSalary=glCents((string)$glRow['demo_salary']);$demoPaid=glCents((string)$glRow['demo_paid']);
        $glDemoDueTotal+=$demoSalary;$glDemoPaidTotal+=$demoPaid;$glDemoOutstanding+=max(0,$demoSalary-$demoPaid);
    }
} catch(Throwable $e){ error_log('Payroll panel: '.$e->getMessage()); $glPayrollError='Payroll tables are unavailable. Run the Admin Pro database setup.'; }
try { $glRevenue=glRevenue($pdo,$glMonth); }catch(Throwable $e){error_log('Monthly revenue: '.$e->getMessage());$glRevenueError=true;}
$glDemoMode=glDemoPayrollEnabled()||$glDemoPaidTotal>0||$glSampleCount>0;
$glDemoRevenue=null;
if($glDemoMode){try{$glDemoRevenue=glDemoRevenue($pdo,$glMonth);}catch(Throwable $e){error_log('Monthly demo income: '.$e->getMessage());}}
?>
<section class="panel gl-screen gl-searchable" id="gl-payroll">
    <div class="gl-overview-head"><h2>Staff work hours &amp; monthly salary</h2><a class="btn" href="greenleaf_payroll.php?month=<?=h($glMonth)?>">Manage payroll &amp; attendance</a></div>
    <form method="get" action="admin_dashboard.php#gl-payroll" class="gl-filter-row">
        <label>Salary month<input name="month" type="month" value="<?=h($glMonth)?>" required></label><button>View month</button>
    </form>
    <?php if($glPayrollError):?><p class="alert error"><?=h($glPayrollError)?></p><?php else:?>
    <div class="gl-metrics">
        <div class="gl-metric"><small>Actual monthly salary total</small><strong><?=glSignedMoney($glDueTotal)?></strong></div>
        <div class="gl-metric"><small>Salary paid (actual)</small><strong><?=glSignedMoney($glPaidTotal)?></strong></div>
        <div class="gl-metric"><small>Actual salary still due</small><strong><?=glSignedMoney($glOutstanding)?></strong></div>
        <?php if($glDemoMode):?>
        <div class="gl-metric"><small>Demo monthly salary total</small><strong><?=glSignedMoney($glDemoDueTotal)?></strong></div>
        <div class="gl-metric"><small>Demo salary paid</small><strong><?=glSignedMoney($glDemoPaidTotal)?></strong><small>No real money moved</small></div>
        <div class="gl-metric"><small>Demo salary remaining</small><strong><?=glSignedMoney($glDemoOutstanding)?></strong></div><?php endif;?>
    </div>
    <?php if(!$glPayroll):?><p>No active staff or existing payroll in this month. Add staff and set monthly salaries.</p><?php else:?>
    <div class="table-scroll"><table><thead><tr><th>Staff</th><th>Arrival</th><th>Finish</th><th>Scheduled work</th><th>Monthly salary</th><th>Actual paid</th><th>Actual remaining</th><?php if($glDemoMode):?><th>Demo remaining</th><?php endif;?><th>Action</th></tr></thead><tbody>
    <?php foreach($glPayroll as $glRow):$glSalary=glCents((string)$glRow['monthly_salary']);$glPaid=glCents((string)$glRow['actual_paid']);$glDemo=glCents((string)$glRow['demo_paid']);$glDemoSalary=glCents((string)$glRow['demo_salary']);$glBalance=max(0,$glSalary-$glPaid);$glSample=glIsSampleStaff((string)$glRow['staff_code']);?>
    <tr><td><strong><?=h((string)$glRow['full_name'])?></strong><br><small><?=h((string)$glRow['staff_code'].' · '.(string)$glRow['job_title'])?><?= $glSample?' · Sample staff':'' ?></small></td><td><?=h($glRow['start_time']?substr($glRow['start_time'],0,5):'Not set')?></td><td><?=h($glRow['end_time']?substr($glRow['end_time'],0,5):'Not set')?></td><td><?=h(glHours($glRow['start_time'],$glRow['end_time']))?></td><td><?=glSignedMoney($glSample?$glDemoSalary:$glSalary)?><?php if($glSample):?><br><small>Sample salary</small><?php elseif($glRow['locked_salary']===null):?><br><small>Default rate</small><?php endif;?></td><td><?=$glSample?'—':glSignedMoney($glPaid)?></td><td class="<?=$glSample?'':($glBalance?'gl-balance-due':'gl-balance-paid')?>"><?=$glSample?'—':glSignedMoney($glBalance)?></td><?php if($glDemoMode):?><td><?=glSignedMoney(max(0,$glDemoSalary-$glDemo))?></td><?php endif;?><td><a href="greenleaf_payroll.php?staff_id=<?=(int)$glRow['id']?>&amp;month=<?=h($glMonth)?>#profile">Edit hours / salary</a><br><a href="greenleaf_payroll.php?staff_id=<?=(int)$glRow['id']?>&amp;month=<?=h($glMonth)?>#pay"><?=$glSample?'Pay demo salary':'Pay salary'?></a></td></tr>
    <?php endforeach;?></tbody></table></div>
    <p class="small">Each actual or demo monthly salary is fixed independently by its first payout; changes to the default rate affect unstarted balances only. Sample staff are excluded from actual salary totals and can only receive demo payments. Demo payouts never reduce actual salary due.</p>
    <?php endif;?>
    <h3>Salary payment history · <?=h($glMonth)?></h3>
    <?php if(!$glSalaryHistory):?><p>No salary payouts yet.</p><?php else:?>
    <div class="table-scroll"><table><thead><tr><th>Staff</th><th>Method</th><th>Amount</th><th>Type</th><th>Receipt</th><th>Recorded at</th></tr></thead><tbody><?php foreach($glSalaryHistory as $glP):?><tr><td><?=h((string)$glP['full_name'].' · '.(string)$glP['staff_code'])?></td><td><?=h(ucwords(str_replace('_',' ',(string)$glP['method'])))?></td><td><?=money($glP['amount'])?></td><td><span class="tag"><?=$glP['mode']==='demo'?'Demo — no funds':'Actual recorded'?></span></td><td><?=h((string)$glP['receipt_reference'])?></td><td><?=h(hotelLocalTime($glP['paid_at']))?></td></tr><?php endforeach;?></tbody></table></div><p class="small">Latest 200 salary payments for this month. Search all records for older entries.</p>
    <?php endif;endif;?>
    <h3>Hotel income after salary expenses · <?=h($glMonth)?></h3>
    <?php if($glRevenueError):?><p class="alert error">Unable to calculate the monthly income subtotal.</p><?php else:?>
    <div class="gl-metrics">
        <div class="gl-metric"><small>Actual customer payments received</small><strong><?=glSignedMoney($glRevenue['income'])?></strong></div>
        <div class="gl-metric"><small>Completed refunds</small><strong><?=glSignedMoney($glRevenue['refund'])?></strong></div>
        <div class="gl-metric"><small>Actual salary payouts recorded this month</small><strong><?=glSignedMoney($glRevenue['salary'])?></strong></div>
        <div class="gl-metric"><small>Income less these expenses</small><strong><?=glSignedMoney($glRevenue['remaining'])?></strong></div>
    </div>
    <p class="small">Subtotal only, not a bank balance or full accounts report. Uses transactions currently marked paid, their completed refunds, and actual salary payout dates; excludes demo entries, other hotel expenses, chargebacks and unresolved payments.</p>
    <?php endif;?>
    <?php if($glDemoMode&&$glDemoRevenue!==null):?>
        <h3>Demo hotel income after demo salaries · <?=h($glMonth)?></h3>
        <div class="gl-metrics">
            <div class="gl-metric"><small>Demo customer payments</small><strong><?=glSignedMoney($glDemoRevenue['income'])?></strong></div>
            <div class="gl-metric"><small>Demo refunds</small><strong><?=glSignedMoney($glDemoRevenue['refund'])?></strong></div>
            <div class="gl-metric"><small>Demo salary payouts</small><strong><?=glSignedMoney($glDemoRevenue['salary'])?></strong></div>
            <div class="gl-metric"><small>Demo income less expenses</small><strong><?=glSignedMoney($glDemoRevenue['remaining'])?></strong></div>
        </div><p class="small">Simulation only. Actual hotel income and actual salary balances are unchanged.</p>
    <?php endif;?>
</section>
