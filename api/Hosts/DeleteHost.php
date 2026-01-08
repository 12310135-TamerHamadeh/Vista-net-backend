<?php

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Methods: DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require "../../connection/connection.php";

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {

    $data = json_decode(file_get_contents("php://input"), true);
    $id = $data['id'] ?? null;


    if (!$id) {
        echo json_encode([
            "status" => "error",
            "message" => "Missing required fields.",
            "id: " => $id
        ]);
        exit();
    }

    if (!is_numeric($id)) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid id"
        ]);
        exit;
    }


    $query = "DELETE FROM `hosts` WHERE id = ?";
    $stmt = $conc->prepare($query);
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo json_encode([
            "status" => "success",
            "message" => "Host deleted successfully."
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete host."
        ]);
    }

}