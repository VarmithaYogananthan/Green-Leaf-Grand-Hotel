<?php
if (!isset($admin,$pdo) || ($admin['role']??'')!=='admin') { http_response_code(403); exit('Admin only.'); }
?>
<link rel="stylesheet" href="greenleaf_admin_pro.css">
<div class="gl-admin-layout">
<button id="gl-nav-toggle" class="gl-nav-toggle" aria-expanded="false" aria-controls="gl-admin-nav">☰ Admin menu</button>
<aside class="gl-admin-nav" id="gl-admin-nav" aria-label="Admin navigation">
    <div class="gl-nav-title">Green Leaf Grand<small>Administration</small></div>
    <nav>
        <a href="#gl-dashboard">Overview</a>
        <a href="#gl-rooms">Rooms</a>
        <a href="#gl-bookings">Room bookings</a>
        <a href="#gl-reception">Reception booking</a>
        <a href="#staff-details">Staff details</a>
        <a href="#gl-payroll">Working hours &amp; salary</a>
        <a href="staff_management.php">Shift management</a>
        <a href="#payment-records">Customer payments</a>
        <a href="#gl-activities">Activities</a>
        <a href="#gl-rates">Channel rates</a>
        <a href="#gl-refunds">Refunds</a>
        <a href="#gl-reconciliation">Payment review</a>
        <a href="#gl-chargebacks">Chargebacks</a>
        <a href="#gl-notifications">Notifications</a>
        <a href="greenleaf_admin_search.php">Search all records</a>
    </nav>
</aside>
<div class="gl-admin-content" id="gl-dashboard">
<form class="gl-global-search" method="get" action="greenleaf_admin_search.php">
    <label for="gl-global-query">Search the entire dashboard</label>
    <div><input type="search" id="gl-global-query" name="q" maxlength="120" placeholder="Name, booking ID, room, date, staff, salary, amount…" required><button type="submit">Search</button></div>
</form>
