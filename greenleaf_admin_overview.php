<?php
// Loaded inside admin_dashboard.php only, after requireAdmin().
if (!isset($admin, $pdo) || ($admin['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Admin only.');
}
require_once __DIR__.'/greenleaf_hr.php';
$glSampleStaffCount=0;
$glStaff = $glPayments = $glDemoPayments = [];
$glStaffError = $glPaymentError = $glDemoError = false;
$glStaffCount = 0;
$glRealTotal = 0;
$glDemoTotal = 0;
try {
    $glStaffCount = (int)$pdo->query('SELECT COUNT(*) FROM hms_staff')->fetchColumn();
    $glSampleStaffCount = (int)$pdo->query("SELECT COUNT(*) FROM hms_staff WHERE staff_code LIKE 'GL-SAMPLE-%'")->fetchColumn();
    $glStaff = $pdo->query("SELECT s.*, hr.monthly_salary,hr.start_time,hr.end_time, (SELECT GROUP_CONCAT(ss.service_name ORDER BY ss.service_name SEPARATOR ', ') FROM hms_staff_services ss WHERE ss.staff_id=s.id) AS departments FROM hms_staff s LEFT JOIN gl_staff_profiles hr ON hr.staff_id=s.id ORDER BY s.id DESC LIMIT 12")->fetchAll();
} catch (PDOException $e) {
    error_log('Staff overview: '.$e->getMessage());
    $glStaffError = true;
}
try {
    $glRealTotal = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM hms_payments WHERE status='paid'")->fetchColumn();
    $glPayments = $pdo->query('SELECT p.*, b.reference AS booking_reference, b.guest_name, r.room_number FROM hms_payments p JOIN hms_bookings b ON b.id=p.booking_id JOIN hms_rooms r ON r.id=b.room_id ORDER BY p.id DESC LIMIT 100')->fetchAll();
} catch (PDOException $e) {
    error_log('Payment overview: '.$e->getMessage());
    $glPaymentError = true;
}
try {
    if (demoTable()) {
        $glDemoTotal = $pdo->query('SELECT COALESCE(SUM(amount),0) FROM hms_demo_payments WHERE refunded_at IS NULL')->fetchColumn();
        $glDemoPayments = $pdo->query('SELECT d.*, b.reference AS booking_reference, b.guest_name, r.room_number FROM hms_demo_payments d JOIN hms_bookings b ON b.id=d.booking_id JOIN hms_rooms r ON r.id=b.room_id ORDER BY d.created_at DESC, d.reference DESC LIMIT 100')->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Demo payment overview: '.$e->getMessage());
    $glDemoError = true;
}
?>
<style>
.gl-overview-nav{display:flex;flex-wrap:wrap;gap:10px;margin:16px 0}
.gl-overview-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px}
.gl-overview-head h2{margin:0}
.gl-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin:16px 0}
.gl-stat{border-radius:11px;border:1px solid #e7ddd3;padding:14px;background:#fbf8f4}
.gl-stat strong{font-size:23px;display:block;color:#440101}
.gl-stat small{display:block;color:#6b615b}
.gl-status{display:inline-block;padding:4px 9px;font-size:12px;border-radius:16px;background:#f5e6c8;color:#6a4400;font-weight:600}
.gl-status.paid{background:#e0f3e5;color:#155621}
.gl-status.failed{background:#ffe7e7;color:#8b1515}
.gl-overview-table{font-size:14px}
.gl-overview-table td{overflow-wrap:anywhere}
</style>
<section class="panel gl-screen" id="staff-details">
    <div class="gl-overview-head">
        <h2>Staff details</h2><a class="btn" href="admin_staff_applications.php">Registration approvals</a>
        <div class="actions"><a class="btn" href="greenleaf_staff_details.php#staff-form">Add staff</a><a class="btn muted" href="greenleaf_staff_details.php">View / edit staff</a><a class="btn muted" href="staff_management.php">Manage shifts</a><a class="btn" href="#gl-payroll">Salary &amp; work hours</a></div>
    </div>
    <?php if ($glStaffError): ?>
        <p class="alert error">Staff directory is unavailable. Run the Admin Pro database setup and check the staff table permissions.</p>
    <?php else: ?>
        <?php if(glStaffPortalEnabled()&&glDemoPayrollEnabled()):?>
        <form method="post" action="staff_access.php" class="actions"><?=csrfInput()?><input type="hidden" name="action" value="setup_demo_manager"><button>Set up demo Manager login</button><span class="small">Creates the sample manager if missing; never resets an existing password.</span></form>
        <?php endif;?>
        <?php if(glDemoPayrollEnabled()):?>
            <form method="post" action="greenleaf_staff_details.php"><?=csrfInput()?><input type="hidden" name="action" value="seed_staff_demo"><p class="small">Add or complete 11 fictional staff profiles, duty schedules, attendance, leave and demo salary payouts. Existing records are preserved.</p><button>Add / complete staff demo details</button></form>
        <?php endif;?>
        <p><strong><?= $glStaffCount ?></strong> staff member<?= $glStaffCount===1?'':'s' ?> registered<?php if($glSampleStaffCount):?> · <?= $glSampleStaffCount ?> sample staff<?php endif;?></p>
        <?php if (!$glStaff): ?>
            <p>No staff have been registered. Use Add staff to enter your hotel's staff details.</p>
        <?php else: ?>
            <div class="table-scroll"><table class="gl-overview-table">
                <thead><tr><th>Staff ID</th><th>Name / role</th><th>Department</th><th>Contact</th><th>Working time</th><th>Monthly salary</th><th>Status</th><th>Action</th></tr></thead>
                <tbody><?php foreach ($glStaff as $glS): ?>
                    <tr><td><?=h((string)$glS['staff_code'])?></td>
                        <td><strong><?=h((string)$glS['full_name'])?></strong><br><small><?=h((string)$glS['job_title'])?><?php if(glIsSampleStaff((string)$glS['staff_code'])):?> · Sample staff<?php endif;?></small></td>
                        <td><?=h((string)($glS['departments']??'Not assigned'))?></td>
                        <td><?=h((string)($glS['phone']??''))?><br><?=h((string)($glS['email']??''))?></td>
                        <td><?=h(substr((string)($glS['start_time']??'—'),0,5).' → '.substr((string)($glS['end_time']??'—'),0,5))?></td><td><?=money($glS['monthly_salary']??0)?></td><td><span class="gl-status"><?=h(ucwords(str_replace('_',' ',(string)$glS['employment_status'])))?></span></td>
                        <td><a href="greenleaf_staff_details.php?edit=<?=(int)$glS['id']?>#staff-form">Edit</a><?php if(glStaffPortalEnabled()):?> · <a href="staff_access.php?staff_id=<?=(int)$glS['id']?>">Manage login</a><?php endif;?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if ($glStaffCount>count($glStaff)): ?><p class="small">Showing 12 most recent staff. <a href="greenleaf_staff_details.php">View all staff</a>.</p><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
<section class="panel gl-screen" id="payment-records">
    <div class="gl-overview-head"><h2>Payment records</h2><a class="btn muted" href="admin_dashboard.php#payment-records">Refresh payments</a></div>
    <div class="gl-stat-grid">
        <div class="gl-stat"><small>Actual payments marked paid (gross)</small><strong><?= $glPaymentError?'Unavailable':money($glRealTotal) ?></strong><small>Before refunds</small></div>
        <div class="gl-stat"><small>Local demo payments (net)</small><strong><?= $glDemoError?'Unavailable':money($glDemoTotal) ?></strong><small>Simulation only — no real money</small></div>
    </div>
    <h3>Actual payment transactions</h3>
    <?php if ($glPaymentError): ?><p class="alert error">Unable to read payment transactions. Check the payment database tables.</p>
    <?php elseif (!$glPayments): ?><p>No actual payment transactions yet. A PayHere or reception transaction will appear here after it is recorded.</p>
    <?php else: ?>
    <div class="table-scroll"><table class="gl-overview-table"><thead><tr><th>Date / time</th><th>Booking / guest</th><th>Method</th><th>Amount</th><th>Status</th><th>Reference</th></tr></thead><tbody>
    <?php foreach ($glPayments as $glP): ?>
        <tr><td><?=h(hotelLocalTime($glP['paid_at']??$glP['created_at']))?></td>
            <td><a href="admin_booking_details.php?id=<?=(int)$glP['booking_id']?>"><?=h((string)$glP['booking_reference'])?></a><br><?=h((string)$glP['guest_name'])?> · Room <?=h((string)$glP['room_number'])?></td>
            <td><?=h(ucwords(str_replace('_',' ',(string)$glP['method'])))?><br><small><?=h((string)$glP['phase'])?></small></td>
            <td><?=money($glP['amount'])?></td><td><span class="gl-status <?= $glP['status']==='paid'?'paid':($glP['status']==='failed'?'failed':'') ?>"><?=h(ucwords(str_replace('_',' ',(string)$glP['status'])))?></span></td>
            <td><?=h((string)($glP['provider_payment_id']??$glP['order_reference']??'—'))?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><p class="small">Latest 100 actual transactions. Refund work remains in the existing refund queue.</p>
    <?php endif; ?>
    <h3>Local demo / test payment transactions</h3>
    <?php if ($glDemoError): ?><p class="alert error">Unable to read demo transactions. Check demo table permissions.</p>
    <?php elseif (!$glDemoPayments): ?><p>No demo payments yet. Sign in as a customer, book a room, select a test card and complete the demo payment. The transaction will appear here automatically.</p>
    <?php else: ?>
    <div class="table-scroll"><table class="gl-overview-table"><thead><tr><th>Date / time</th><th>Booking / guest</th><th>Method</th><th>Amount</th><th>Status</th><th>Reference</th></tr></thead><tbody>
    <?php foreach ($glDemoPayments as $glP): ?>
        <tr><td><?=h(hotelLocalTime($glP['created_at']))?></td>
            <td><a href="admin_booking_details.php?id=<?=(int)$glP['booking_id']?>"><?=h((string)$glP['booking_reference'])?></a><br><?=h((string)$glP['guest_name'])?> · Room <?=h((string)$glP['room_number'])?></td>
            <td><?=h((string)$glP['method'])?><br><small><?=h((string)$glP['phase'])?></small></td>
            <td><?=money($glP['amount'])?></td><td><span class="gl-status <?=$glP['refunded_at']?'':'paid'?>"><?=$glP['refunded_at']?'Demo refunded':'Demo paid'?></span></td>
            <td><?=h((string)$glP['reference'])?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><p class="small">Latest 100 demo transactions. These do not count as real revenue.</p>
    <?php endif; ?>
    <p class="small">Unpaid bookings are shown under Manage reservations with their outstanding balance.</p>
</section>
