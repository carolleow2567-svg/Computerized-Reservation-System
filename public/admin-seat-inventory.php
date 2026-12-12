<?php
require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';
require_once __DIR__ . '/../app/config/database.php';
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
$schedules=$pdo->query("SELECT s.schedule_id,s.train_id,t.train_number,t.train_name,s.departure_datetime,so.station_name origin_name,sd.station_name destination_name FROM schedules s JOIN trains t ON t.train_id=s.train_id JOIN stations so ON so.station_id=s.origin_station_id JOIN stations sd ON sd.station_id=s.destination_station_id WHERE s.status IN ('scheduled','delayed') ORDER BY s.departure_datetime")->fetchAll();
$scheduleId=(int)($_GET['schedule_id']??($schedules[0]['schedule_id']??0));$selected=null;
foreach($schedules as $s)if((int)$s['schedule_id']===$scheduleId){$selected=$s;break;}
if(!$selected&&$schedules){$selected=$schedules[0];$scheduleId=(int)$selected['schedule_id'];}
$stops=$coaches=[];
if($selected){
 $q=$pdo->prepare("SELECT v.station_id,st.station_name,v.stop_seq FROM v_schedule_stops v JOIN stations st ON st.station_id=v.station_id WHERE v.schedule_id=? ORDER BY v.stop_seq");$q->execute([$scheduleId]);$stops=$q->fetchAll();
 $q=$pdo->prepare('SELECT coach_id,coach_code,class_name,total_rows FROM coaches WHERE train_id=? ORDER BY coach_code');$q->execute([(int)$selected['train_id']]);$coaches=$q->fetchAll();
}
$classes=array_unique(array_column($coaches,'class_name'));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Seat Inventory | CRS Admin</title>
<link rel="stylesheet" href="assets/css/m7.css"><link rel="stylesheet" href="assets/css/seat-inventory.css">
<meta name="csrf-token" content="<?=e($_SESSION['csrf_token'])?>"></head><body>
<?php $adminActive='seats';$adminCrumb='Seat Inventory';require __DIR__.'/../app/views/partials/admin_start.php';?>
<header class="page-header"><div><h1>Manage seat inventory</h1><p>Manage coach layouts and seat availability for each train schedule.</p></div><button class="btn-primary" id="addCoachBtn" type="button">+ Add coach</button></header>
<?php if(!$schedules):?><section class="table-section"><p class="empty">No scheduled or delayed journeys are available.</p></section>
<?php else:?>
<section class="table-section inventory-filters"><div class="inventory-filter-grid">
<div class="inventory-field"><label for="trainSelect">Train</label><select id="trainSelect"><?php $trains=[];foreach($schedules as $s)$trains[$s['train_id']]=$s;foreach($trains as $s):?><option value="<?=$s['train_id']?>" <?=$s['train_id']==$selected['train_id']?'selected':''?>><?=e($s['train_number'].' · '.$s['train_name'])?></option><?php endforeach;?></select></div>
<div class="inventory-field inventory-field-wide"><label for="scheduleSelect">Schedule</label><select id="scheduleSelect"><?php foreach($schedules as $s):?><option value="<?=$s['schedule_id']?>" data-train="<?=$s['train_id']?>" <?=$s['schedule_id']==$scheduleId?'selected':''?>><?=e(date('d M Y · H:i',strtotime($s['departure_datetime'])).' · '.$s['origin_name'].' → '.$s['destination_name'])?></option><?php endforeach;?></select></div>
<div class="inventory-field"><label for="fromSelect">Segment from</label><select id="fromSelect"><?php foreach($stops as $i=>$stop):?><option value="<?=$stop['station_id']?>" <?=$i===0?'selected':''?>><?=e($stop['station_name'])?></option><?php endforeach;?></select></div>
<div class="inventory-field"><label for="toSelect">Segment to</label><select id="toSelect"><?php foreach($stops as $i=>$stop):?><option value="<?=$stop['station_id']?>" <?=$i===count($stops)-1?'selected':''?>><?=e($stop['station_name'])?></option><?php endforeach;?></select></div>
<div class="inventory-field"><label for="classSelect">Class</label><select id="classSelect"><option value="">All classes</option><?php foreach($classes as $c):?><option value="<?=e($c)?>"><?=e($c)?></option><?php endforeach;?></select></div>
<div class="inventory-field"><label for="coachSelect">Coach</label><select id="coachSelect"><option value="">All coaches</option><?php foreach($coaches as $c):?><option value="<?=$c['coach_id']?>"><?=e($c['coach_code'])?></option><?php endforeach;?></select></div>
<div class="inventory-field"><label for="statusSelect">Seat status</label><select id="statusSelect"><option value="">All statuses</option><option value="available">Available</option><option value="occupied">Occupied</option><option value="reserved">Reserved</option><option value="unavailable">Unavailable</option></select></div>
<div class="inventory-field"><label for="seatSearch">Seat number</label><input type="search" id="seatSearch" placeholder="e.g. 4B"></div></div>
<div class="inventory-filter-footer"><p id="routeNote">Viewing: <?=e($selected['train_number'].' · '.$selected['origin_name'].' → '.$selected['destination_name'])?></p><button class="btn-secondary" id="resetFiltersBtn" type="button">Reset filters</button></div></section>
<section class="inventory-summary"><article class="inventory-stat"><span>Total seats</span><strong id="total">0</strong><small>In selected view</small></article><article class="inventory-stat"><span>Available seats</span><strong id="available">0</strong><small>Ready for booking</small></article><article class="inventory-stat"><span>Occupied seats</span><strong id="occupied">0</strong><small>Confirmed bookings</small></article><article class="inventory-stat"><span>Reserved seats</span><strong id="reserved">0</strong><small>Active seat holds</small></article><article class="inventory-stat"><span>Unavailable seats</span><strong id="unavailable">0</strong><small>Out of service</small></article></section>
<div class="inventory-content-grid"><section class="table-section"><div class="table-heading"><h2>Coach seat map</h2><span class="mut">Select a seat to view details.</span></div><div id="coachTabs" class="inventory-coach-tabs"></div><div class="inventory-legend"><span><i class="available"></i>Available</span><span><i class="occupied"></i>Occupied</span><span><i class="reserved"></i>Reserved</span><span><i class="unavailable"></i>Unavailable</span><span><i class="selected"></i>Selected</span></div><div class="inventory-seat-map-wrap"><div id="seatMap" class="inventory-seat-map"></div></div><p id="inventoryMessage" class="inventory-message" role="status" aria-live="polite"></p></section>
<aside class="table-section inventory-detail-panel"><h2>Seat information</h2><p class="mut">Select a seat on the map to see its details and available actions.</p><div id="seatInfo" class="inventory-seat-info">No seat selected</div><div id="seatActions" class="inventory-seat-actions"></div></aside></div>
<section class="table-section card-flush"><div class="table-heading"><h2>Coaches on selected train</h2><button type="button" class="btn-secondary" id="addCoachTableBtn">+ Add coach</button></div><div class="table-wrapper"><table class="inventory-coach-table"><thead><tr><th>Coach</th><th>Class</th><th>Rows</th><th>Seats</th><th>Actions</th></tr></thead><tbody id="coachTable"><tr><td colspan="5" class="empty">Loading…</td></tr></tbody></table></div></section>
<?php endif;?>
<script>window.SEAT_INVENTORY_CONFIG={api:'seat-inventory-api.php',trainId:<?= (int)($selected['train_id']??0) ?>,csrfToken:<?=json_encode($_SESSION['csrf_token'])?>};</script>
<script src="assets/js/seat-inventory.js" defer></script>
<?php require __DIR__.'/../app/views/partials/admin_end.php';?></body></html>
