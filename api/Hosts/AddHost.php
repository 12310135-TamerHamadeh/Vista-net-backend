<?php
session_start();

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require "../../connection/connection.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"]);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);

$name = trim($data['name'] ?? '');
$ip = trim($data['ip'] ?? '');
$subnet_mask = trim($data['subnet_mask'] ?? '255.255.255.0');
$label = isset($data['label']) ? trim($data['label']) : null;
$group = isset($data['group']) ? trim($data['group']) : null;

if ($name === '' || $ip === '') {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required fields (name, ip)."
    ]);
    exit();
}

// ✅ Prepared statement
$query = "INSERT INTO `hosts` (`name`, `ip`, `subnet_mask`, `label`, `group`)
          VALUES (?, ?, ?, ?, ?)";

$stmt = $conc->prepare($query);
if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Prepare failed"]);
    exit();
}

$stmt->bind_param("sssss", $name, $ip, $subnet_mask, $label, $group);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "HOST Added successfully!",
        "host" => [
            "id" => $stmt->insert_id,
            "name" => $name,
            "ip" => $ip,
            "subnet_mask" => $subnet_mask,
            "label" => $label,
            "group" => $group
        ]
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Database error."
    ]);
}
