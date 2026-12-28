<?php
if (!isset($admin,$pdo) || !in_array($admin['role']??'',['admin','manager'],true)) { http_response_code(403); exit('Admin only.'); }
// The secondary admin pages use the same navigation, with full dashboard links.
$glAdminPage = $glAdminPage ?? 'dashboard';
$glIsDashboard = $glAdminPage === 'dashboard';
$glIsManager = $admin['role']==='manager';
$glDashLink = $glIsDashboard ? '' : ($glIsManager?'manager_dashboard.php':'admin_dashboard.php');
$glNav = [
    'gl-dashboard' => ['Overview', $glDashLink.'#gl-dashboard'],
    'gl-rooms' => ['Rooms', $glDashLink.'#gl-rooms'],
    'gl-bookings' => ['Room bookings', $glDashLink.'#gl-bookings'],
    'gl-reception' => ['Reception booking', $glDashLink.'#gl-reception'],
    'staff-details' => ['Staff details', $glDashLink.'#staff-details'],
    'gl-payroll' => ['Working hours & salary', $glDashLink.'#gl-payroll'],
    'leave-requests' => ['Staff leave approvals', 'admin_operations.php?view=leave'],
    'guest-requests' => ['Guest requests & complaints', 'admin_operations.php?view=requests'],
    'shifts' => ['Shift management', 'staff_management.php'],
    'payment-records' => ['Customer payments', $glDashLink.'#payment-records'],
    'gl-activities' => ['Activities', $glDashLink.'#gl-activities'],
    'gl-rates' => ['Channel rates', $glDashLink.'#gl-rates'],
    'gl-refunds' => ['Refunds', $glDashLink.'#gl-refunds'],
    'gl-reconciliation' => ['Payment review', $glDashLink.'#gl-reconciliation'],
    'gl-chargebacks' => ['Chargebacks', $glDashLink.'#gl-chargebacks'],
    'gl-notifications' => ['Notifications', $glDashLink.'#gl-notifications'],
    'search' => ['Search all records', 'greenleaf_admin_search.php'],
];
if($glIsManager){
    $glNav=array_intersect_key($glNav,array_flip(['gl-dashboard','gl-rooms','gl-bookings','gl-reception','leave-requests','guest-requests','shifts']));
    $glNav['leave-requests'][1]='manager_operations.php?view=leave';
    $glNav['guest-requests'][1]='manager_operations.php?view=requests';
    $glNav['shifts'][1]='manager_shifts.php';
}
?>
<link rel="stylesheet" href="greenleaf_admin_pro.css?v=2">
<div class="gl-admin-layout">
<button type="button" id="gl-nav-toggle" class="gl-nav-toggle" aria-expanded="false" aria-controls="gl-admin-nav">☰ <?=$glIsManager?'Manager':'Admin'?> menu</button>
<aside class="gl-admin-nav" id="gl-admin-nav" aria-label="<?=$glIsManager?'Manager':'Admin'?> navigation">
    <div class="gl-nav-title">Green Leaf Grand<small><?=$glIsManager?'Hotel operations':'Administration'?></small></div>
    <nav>
        <?php foreach ($glNav as $glKey => [$glLabel, $glHref]): $glActive=$glKey===($glIsDashboard?'gl-dashboard':$glAdminPage); ?>
            <a href="<?=h($glHref)?>" data-gl-nav="<?=h($glKey)?>"<?=$glActive?' class="gl-active" aria-current="page"':''?>><?=h($glLabel)?></a>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="gl-admin-content<?=$glIsDashboard?' gl-dashboard-views':''?>">
<?php if (!$glIsManager && $glAdminPage !== 'search'): ?>
<form class="gl-global-search" method="get" action="greenleaf_admin_search.php">
    <label for="gl-global-query">Search the entire dashboard</label>
    <div><input type="search" id="gl-global-query" name="q" maxlength="120" placeholder="Name, booking ID, room, date, staff, salary, amount…" required><button type="submit">Search</button></div>
</form>
<?php endif; ?>
