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

require "../../connection/connection.php";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = "SELECT * FROM users WHERE Role != 'admin'";
    $res = mysqli_query($conc, $query);

    if (!$res) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Failed to Fetch Users",
            "sql_error" => mysqli_error($conc)
        ]);
        exit();
    }

    $users = mysqli_fetch_all($res, MYSQLI_ASSOC);

    echo json_encode([
        "status" => "success",
        "users" => $users
    ]);
    exit();
}