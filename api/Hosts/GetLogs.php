<?php
session_start();

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  http_response_code(200);
  exit();
}

require_once __DIR__ . "/../../connection/connection.php";

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  echo json_encode(["status" => "error", "message" => "Method not allowed"]);
  exit();
}

$limit = isset($_GET["limit"]) ? (int)$_GET["limit"] : 100;
if ($limit <= 0) $limit = 100;
if ($limit > 500) $limit = 500;

$stmt = $conc->prepare("
  SELECT hl.id, hl.host_id, hl.ip, hl.type, hl.status, hl.latency_ms, hl.message, hl.created_at,
         h.name AS host_name
  FROM host_logs hl
  JOIN hosts h ON h.id = hl.host_id
  WHERE hl.type = 'STATUS_CHANGE'
  ORDER BY hl.id DESC
  LIMIT ?
");

$stmt->bind_param("i", $limit);

if (!$stmt->execute()) {
  echo json_encode(["status" => "error", "message" => "Failed to fetch logs"]);
  exit();
}

$res = $stmt->get_result();
$logs = [];
while ($row = $res->fetch_assoc()) $logs[] = $row;

echo json_encode([
  "status" => "success",
  "logs" => $logs
]);
