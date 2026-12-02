<?php
$pdo = new PDO('mysql:host=pr7-db;dbname=helpdesk;charset=utf8mb4', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('TRUNCATE tickets');
$prio = ['low', 'normal', 'high', 'critical'];
$stmt = $pdo->prepare('INSERT INTO tickets (subject, priority, status) VALUES (?, ?, ?)');
$pdo->beginTransaction();
for ($i = 1; $i <= 50; $i++) {
    $r = mt_rand(1, 100);
    $status = $r <= 5 ? 'open' : ($r <= 20 ? 'in_progress' : 'closed');
    $stmt->execute(["Тікет #$i", $prio[array_rand($prio)], $status]);
}
$pdo->commit();
echo "Готово\n";
