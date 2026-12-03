<?php
$c = require __DIR__ . '/config/app.php'; $d = $c['database'];
$pdo = new PDO('mysql:host=' . $d['host'] . ';dbname=' . $d['name'] . ';charset=utf8mb4', $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sql = "SELECT bi.id,bi.item_code,bi.item_name,bi.item_type,bi.unit_price,bi.department_id,d.department_name,bi.is_active FROM billable_items bi LEFT JOIN departments d ON d.id=bi.department_id WHERE bi.department_id IS NULL AND bi.is_active=1 ORDER BY bi.item_name";
foreach($pdo->query($sql) as $r) echo json_encode($r,JSON_UNESCAPED_UNICODE).PHP_EOL;
