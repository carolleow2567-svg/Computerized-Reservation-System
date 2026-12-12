<?php
require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';
require_once __DIR__ . '/../app/config/database.php';
header('Content-Type: application/json; charset=utf-8');

function seat_reply(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function seat_id($value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : 0;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'inventory';
    $scheduleId = seat_id($_GET['schedule_id'] ?? null);
    if ($action === 'options') {
        if (!$scheduleId) seat_reply(['success'=>false,'message'=>'Choose a schedule.'],400);
        $check=$pdo->prepare("SELECT train_id FROM schedules WHERE schedule_id=? AND status IN ('scheduled','delayed')");
        $check->execute([$scheduleId]); $trainId=(int)$check->fetchColumn();
        if (!$trainId) seat_reply(['success'=>false,'message'=>'Schedule is unavailable.'],404);
        $q=$pdo->prepare("SELECT v.station_id,st.station_name,v.stop_seq FROM v_schedule_stops v JOIN stations st ON st.station_id=v.station_id WHERE v.schedule_id=? ORDER BY v.stop_seq");
        $q->execute([$scheduleId]); $stops=$q->fetchAll();
        $q=$pdo->prepare("SELECT DISTINCT tc.class_name FROM travel_classes tc JOIN classes cl ON cl.class_name=tc.class_name JOIN train_classes tcl ON tcl.class_id=cl.class_id WHERE tcl.train_id=? ORDER BY tc.sort_order,tc.class_name");
        $q->execute([$trainId]);
        seat_reply(['success'=>true,'stops'=>$stops,'classes'=>array_column($q->fetchAll(),'class_name')]);
    }
    if ($action !== 'inventory') seat_reply(['success'=>false,'message'=>'Invalid request.'],400);
    $from=seat_id($_GET['from_station_id']??null); $to=seat_id($_GET['to_station_id']??null);
    if (!$scheduleId || !$from || !$to || $from===$to) seat_reply(['success'=>false,'message'=>'Choose a valid schedule segment.'],400);
    $q=$pdo->prepare("SELECT s.train_id,f.stop_seq fs,t.stop_seq ts FROM schedules s JOIN v_schedule_stops f ON f.schedule_id=s.schedule_id AND f.station_id=? JOIN v_schedule_stops t ON t.schedule_id=s.schedule_id AND t.station_id=? WHERE s.schedule_id=? AND s.status IN ('scheduled','delayed') AND f.stop_seq<t.stop_seq");
    $q->execute([$from,$to,$scheduleId]); $journey=$q->fetch();
    if (!$journey) seat_reply(['success'=>false,'message'=>'The selected stations are not a valid forward segment.'],400);
    $sql="SELECT se.seat_id,se.seat_number,co.coach_id,co.coach_code,co.class_name,co.total_rows,
      CASE WHEN se.status='unavailable' THEN 'unavailable'
      WHEN EXISTS(SELECT 1 FROM seat_allocations a WHERE a.schedule_id=? AND a.seat_id=se.seat_id AND a.from_seq<? AND a.to_seq>? AND a.allocation_status='confirmed') THEN 'occupied'
      WHEN EXISTS(SELECT 1 FROM booking_seats bs JOIN bookings b ON b.booking_id=bs.booking_id WHERE b.schedule_id=? AND b.booking_status IN ('pending','confirmed') AND bs.seat_number=se.seat_number AND bs.class_name=co.class_name AND (bs.coach_number=co.coach_code OR NOT EXISTS(SELECT 1 FROM coaches c2 WHERE c2.train_id=co.train_id AND c2.coach_code=bs.coach_number))) THEN 'occupied'
      WHEN EXISTS(SELECT 1 FROM seat_allocations a WHERE a.schedule_id=? AND a.seat_id=se.seat_id AND a.from_seq<? AND a.to_seq>? AND a.allocation_status='held' AND a.hold_expires_at>NOW()) THEN 'reserved'
      ELSE 'available' END seat_status
      FROM seats se JOIN coaches co ON co.coach_id=se.coach_id WHERE co.train_id=? ORDER BY co.coach_code,CAST(se.seat_number AS UNSIGNED),se.seat_number";
    $q=$pdo->prepare($sql);
    $q->execute([$scheduleId,$journey['ts'],$journey['fs'],$scheduleId,$scheduleId,$journey['ts'],$journey['fs'],$journey['train_id']]);
    $seats=$q->fetchAll();
    $class=trim((string)($_GET['class_name']??'')); $coach=seat_id($_GET['coach_id']??null);
    if($class!=='') $seats=array_values(array_filter($seats,fn($s)=>$s['class_name']===$class));
    if($coach) $seats=array_values(array_filter($seats,fn($s)=>(int)$s['coach_id']===$coach));
    $coaches=[];
    foreach($seats as $s){$id=(int)$s['coach_id'];$coaches[$id]??=['coach_id'=>$id,'coach_code'=>$s['coach_code'],'class_name'=>$s['class_name'],'total_rows'=>(int)$s['total_rows'],'seat_count'=>0];$coaches[$id]['seat_count']++;}
    $q=$pdo->prepare("SELECT DISTINCT tc.class_name FROM travel_classes tc JOIN classes cl ON cl.class_name=tc.class_name JOIN train_classes tcl ON tcl.class_id=cl.class_id WHERE tcl.train_id=? ORDER BY tc.sort_order,tc.class_name");
    $q->execute([$journey['train_id']]);
    seat_reply(['success'=>true,'seats'=>$seats,'coaches'=>array_values($coaches),'classes'=>array_column($q->fetchAll(),'class_name')]);
}
if($_SERVER['REQUEST_METHOD']!=='POST') seat_reply(['success'=>false,'message'=>'Method not allowed.'],405);
$token=(string)($_POST['csrf_token']??'');
if($token===''||!hash_equals($_SESSION['csrf_token'],$token)) seat_reply(['success'=>false,'message'=>'Session expired. Refresh and try again.'],403);
$action=(string)($_POST['action']??'');
try{
 if($action==='update_status'){
  $id=seat_id($_POST['seat_id']??null);$status=(string)($_POST['status']??'');
  if(!$id||!in_array($status,['available','unavailable'],true)) seat_reply(['success'=>false,'message'=>'Only Available or Unavailable can be set manually.'],400);
  if($status==='unavailable'){
   $q=$pdo->prepare("SELECT COUNT(*) FROM seat_allocations a JOIN schedules s ON s.schedule_id=a.schedule_id WHERE a.seat_id=? AND s.departure_datetime>=NOW() AND (a.allocation_status='confirmed' OR (a.allocation_status='held' AND a.hold_expires_at>NOW()))");
   $q->execute([$id]); if((int)$q->fetchColumn()>0) seat_reply(['success'=>false,'message'=>'This seat has an active booking or hold.'],409);
   $q=$pdo->prepare("SELECT COUNT(*) FROM booking_seats bs JOIN bookings b ON b.booking_id=bs.booking_id JOIN schedules sc ON sc.schedule_id=b.schedule_id JOIN seats se ON se.seat_id=? JOIN coaches co ON co.coach_id=se.coach_id WHERE b.booking_status IN ('pending','confirmed') AND sc.departure_datetime>=NOW() AND sc.train_id=co.train_id AND bs.seat_number=se.seat_number AND bs.class_name=co.class_name AND (bs.coach_number=co.coach_code OR NOT EXISTS(SELECT 1 FROM coaches c2 WHERE c2.train_id=co.train_id AND c2.coach_code=bs.coach_number))");
   $q->execute([$id]); if((int)$q->fetchColumn()>0) seat_reply(['success'=>false,'message'=>'This seat belongs to an active booking.'],409);
  }
  $q=$pdo->prepare('UPDATE seats SET status=? WHERE seat_id=?');$q->execute([$status,$id]);
  seat_reply(['success'=>true,'message'=>'Seat status updated.']);
 }
 if($action==='add_coach'||$action==='edit_coach'){
  $train=seat_id($_POST['train_id']??null);$code=trim((string)($_POST['coach_code']??''));$class=trim((string)($_POST['class_name']??''));
  if(!$train||$code===''||strlen($code)>10||!preg_match('/^[A-Za-z0-9_-]+$/',$code)||$class==='') seat_reply(['success'=>false,'message'=>'Enter a valid coach code and class.'],400);
  $q=$pdo->prepare("SELECT 1 FROM travel_classes tc JOIN classes cl ON cl.class_name=tc.class_name JOIN train_classes tcl ON tcl.class_id=cl.class_id WHERE tcl.train_id=? AND tc.class_name=? LIMIT 1");
  $q->execute([$train,$class]);if(!$q->fetchColumn())seat_reply(['success'=>false,'message'=>'That class is not configured for this train.'],400);
  if($action==='edit_coach'){
   $coachId=seat_id($_POST['coach_id']??null);
   if(!$coachId)seat_reply(['success'=>false,'message'=>'Choose a valid coach.'],400);
   $q=$pdo->prepare('SELECT 1 FROM coaches WHERE train_id=? AND coach_code=? AND coach_id<>? LIMIT 1');
   $q->execute([$train,$code,$coachId]);
   if($q->fetchColumn())seat_reply(['success'=>false,'message'=>'That coach code already exists for this train.'],409);
  }else{
   $q=$pdo->prepare('SELECT 1 FROM coaches WHERE train_id=? AND coach_code=? LIMIT 1');
   $q->execute([$train,$code]);
   if($q->fetchColumn())seat_reply(['success'=>false,'message'=>'That coach code already exists for this train.'],409);
  }
  if($action==='add_coach'){
   $rows=seat_id($_POST['total_rows']??12);if(!$rows||$rows>20)seat_reply(['success'=>false,'message'=>'Rows must be between 1 and 20.'],400);
   $pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO coaches(train_id,coach_code,class_name,total_rows) VALUES(?,?,?,?)');$q->execute([$train,$code,$class,$rows]);$coachId=(int)$pdo->lastInsertId();
   $ins=$pdo->prepare('INSERT INTO seats(coach_id,seat_number) VALUES(?,?)');
   foreach(range(1,$rows) as $row)foreach(['A','B','C','D'] as $letter)$ins->execute([$coachId,$row.$letter]);
   $pdo->commit();seat_reply(['success'=>true,'message'=>'Coach and seats added.']);
  }
  $coachId=seat_id($_POST['coach_id']??null);if(!$coachId)seat_reply(['success'=>false,'message'=>'Choose a valid coach.'],400);
  $q=$pdo->prepare("SELECT COUNT(*) FROM seat_allocations a JOIN schedules s ON s.schedule_id=a.schedule_id JOIN seats se ON se.seat_id=a.seat_id WHERE se.coach_id=? AND s.departure_datetime>=NOW() AND (a.allocation_status='confirmed' OR (a.allocation_status='held' AND a.hold_expires_at>NOW()))");
  $q->execute([$coachId]);if((int)$q->fetchColumn()>0)seat_reply(['success'=>false,'message'=>'This coach has active seat allocations and cannot be edited yet.'],409);
  $q=$pdo->prepare("SELECT COUNT(*) FROM booking_seats bs JOIN bookings b ON b.booking_id=bs.booking_id JOIN schedules sc ON sc.schedule_id=b.schedule_id JOIN seats se ON se.seat_number=bs.seat_number JOIN coaches co ON co.coach_id=se.coach_id AND co.class_name=bs.class_name WHERE co.coach_id=? AND b.booking_status IN ('pending','confirmed') AND sc.departure_datetime>=NOW() AND sc.train_id=co.train_id AND (bs.coach_number=co.coach_code OR NOT EXISTS(SELECT 1 FROM coaches c2 WHERE c2.train_id=co.train_id AND c2.coach_code=bs.coach_number))");
  $q->execute([$coachId]);if((int)$q->fetchColumn()>0)seat_reply(['success'=>false,'message'=>'This coach has active bookings and cannot be edited yet.'],409);
  $q=$pdo->prepare('UPDATE coaches SET coach_code=?,class_name=? WHERE coach_id=? AND train_id=?');$q->execute([$code,$class,$coachId,$train]);
  seat_reply(['success'=>true,'message'=>'Coach updated.']);
 }
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Seat inventory API: '.$e->getMessage());seat_reply(['success'=>false,'message'=>'The seat inventory change could not be completed.'],500);}
seat_reply(['success'=>false,'message'=>'Invalid action.'],400);
