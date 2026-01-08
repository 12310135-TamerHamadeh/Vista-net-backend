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

    $query = "
        SELECT
            h.*,
            u.uptime AS uptime
        FROM hosts h
        LEFT JOIN (
            SELECT
                hl.host_id,
                CASE
                    WHEN (SUM(hl.status = 'Active') + SUM(hl.status = 'Inactive')) = 0 THEN NULL
                    ELSE ROUND(
                        100 * SUM(hl.status = 'Active') /
                        (SUM(hl.status = 'Active') + SUM(hl.status = 'Inactive')),
                        2
                    )
                END AS uptime
            FROM host_logs hl
            WHERE hl.type = 'PING_SAMPLE'
              AND hl.created_at >= (NOW() - INTERVAL 24 HOUR)
            GROUP BY hl.host_id
        ) u
          ON u.host_id = h.id
        ORDER BY h.id
    ";

    $res = mysqli_query($conc, $query);

    if (!$res) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Failed to read hosts",
            "sql_error" => mysqli_error($conc)
        ]);
        exit();
    }

    $hosts = mysqli_fetch_all($res, MYSQLI_ASSOC);

    echo json_encode([
        "status" => "success",
        "hosts" => $hosts
    ]);
    exit();
}
