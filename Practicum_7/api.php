<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

$t0 = microtime(true);
$sqlCount = 0;

$pdo = new PDO('mysql:host=pr7-db;dbname=helpdesk;charset=utf8mb4', 'root', 'root', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

function q(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    global $sqlCount;
    $sqlCount++;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

const CACHE_TTL = 30;

function cacheFile(string $key): string
{
    return sys_get_temp_dir() . '/cache_' . md5($key) . '.json';
}

function invalidateCache(): void
{
    @unlink(cacheFile('openTickets'));
}

function openTickets(PDO $pdo): array
{
    $file = cacheFile('openTickets');
    if (is_file($file) && (time() - filemtime($file)) < CACHE_TTL) {
        return json_decode(file_get_contents($file), true);
    }
    $rows = q($pdo, "SELECT id, subject, priority, status FROM tickets WHERE status = 'open'")->fetchAll();
    file_put_contents($file, json_encode($rows, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $rows;
}

function listSlow(PDO $pdo): array
{
    $tickets = q($pdo, 'SELECT id, subject, priority, status FROM tickets')->fetchAll();
    foreach ($tickets as &$t) {
        $t['same_priority_count'] = (int) q(
            $pdo, 'SELECT COUNT(*) FROM tickets WHERE priority = :p', [':p' => $t['priority']]
        )->fetchColumn();
    }
    return $tickets;
}

function listFast(PDO $pdo): array
{
    $tickets = q($pdo, 'SELECT id, subject, priority, status FROM tickets')->fetchAll();
    $counts = q($pdo, 'SELECT priority, COUNT(*) FROM tickets GROUP BY priority')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($tickets as &$t) {
        $t['same_priority_count'] = (int) $counts[$t['priority']];
    }
    return $tickets;
}

$method   = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? '';
$mode     = $_GET['mode'] ?? 'fast';

if ($resource !== 'tickets') {
    http_response_code(404);
    $data = ['error' => 'Unknown resource'];
} elseif ($method === 'GET') {
    if (($_GET['status'] ?? '') === 'open') {
        $data = $mode === 'slow'
            ? q($pdo, "SELECT id, subject, priority, status FROM tickets WHERE status = 'open'")->fetchAll()
            : openTickets($pdo);
    } else {
        $data = $mode === 'slow' ? listSlow($pdo) : listFast($pdo);
    }
} elseif ($method === 'POST' && ($_GET['action'] ?? '') === 'close') {
    q($pdo, "UPDATE tickets SET status = 'closed' WHERE id = :id", [':id' => (int) ($_GET['id'] ?? 0)]);
    invalidateCache();
    $data = ['closed' => true];
} elseif ($method === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true) ?? [];
    q($pdo, 'INSERT INTO tickets (subject, priority) VALUES (:s, :p)', [
        ':s' => $in['subject'] ?? 'Без теми',
        ':p' => $in['priority'] ?? 'normal',
    ]);
    invalidateCache();
    http_response_code(201);
    $data = ['id' => (int) $pdo->lastInsertId()];
} else {
    http_response_code(405);
    $data = ['error' => 'Method not allowed'];
}

$elapsed = (microtime(true) - $t0) * 1000;
$peak    = memory_get_peak_usage(true) / 1024 / 1024;
header(sprintf('X-Time-Ms: %.2f', $elapsed));
header(sprintf('X-Peak-MB: %.2f', $peak));
header("X-SQL-Count: $sqlCount");
error_log(sprintf('[%s] Час: %.2f мс, пам\'ять: %.2f МБ, SQL: %d', $mode, $elapsed, $peak, $sqlCount));

echo json_encode($data, JSON_UNESCAPED_UNICODE);
