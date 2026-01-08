<?php
// Start PHP session (needed if you rely on sessions or cookies)
session_start();

// ================= CORS & RESPONSE HEADERS =================

// Allow requests only from your frontend (Vite default port 5173)
header("Access-Control-Allow-Origin: http://localhost:5173");

// Allow only POST requests (and OPTIONS for preflight)
header("Access-Control-Allow-Methods: POST, OPTIONS");

// Allow Content-Type header in requests
header("Access-Control-Allow-Headers: Content-Type");

// Allow cookies / session credentials to be sent
header("Access-Control-Allow-Credentials: true");

// Tell the client that responses are JSON
header("Content-Type: application/json");

// ================= HANDLE PREFLIGHT (OPTIONS) =================

// If browser sends an OPTIONS request (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    // Respond OK and stop execution
    http_response_code(200);
    exit();
}

// ================= DEPENDENCIES =================

// Database connection ($conc)
require "../../connection/connection.php";

// Ping utility function (pingHost)
require "../utils/ping.php";

// ================= METHOD VALIDATION =================

// Reject anything that is not POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed"
    ]);
    exit();
}

// ================= FETCH HOSTS =================

// Fetch all hosts with their current activity status
$res = mysqli_query($conc, "SELECT id, ip, activity FROM hosts");

// If query fails, return error
if (!$res) {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to read hosts"
    ]);
    exit();
}

// Current timestamp used for last_checked
$now = date("Y-m-d H:i:s");

// ================= COUNTERS FOR RESPONSE =================

$updatedHosts = 0;      // Number of hosts updated
$logsInserted = 0;      // Status change logs
$samplesInserted = 0;   // Ping samples
$errors = 0;            // Error counter

// ================= MAIN LOOP =================

// Loop through each host record
while ($row = mysqli_fetch_assoc($res)) {

    // Cast host ID to integer for safety
    $id = (int)$row["id"];

    // Host IP address
    $ip = $row["ip"];

    // Previous activity status (fallback to Unknown)
    $prevActivity = $row["activity"] ?? "Unknown";

    // Ping the host (timeout 1000ms)
    $ping = pingHost($ip, 1000);

    // Determine new status based on ping result
    $newActivity = $ping["alive"] ? "Active" : "Inactive";

    // Latency in ms (null if unreachable)
    $latency = $ping["latency_ms"];

    // ================= UPDATE HOST TABLE =================

    // If latency is null (host unreachable)
    if ($latency === null) {

        // Prepare update without latency value
        $stmtUp = $conc->prepare(
            "UPDATE hosts 
             SET activity=?, latency_ms=NULL, last_checked=? 
             WHERE id=?"
        );

        // If prepare fails, count error and skip host
        if (!$stmtUp) {
            $errors++;
            continue;
        }

        // Bind parameters: activity (string), timestamp (string), id (int)
        $stmtUp->bind_param("ssi", $newActivity, $now, $id);

    } else {

        // Prepare update including latency
        $stmtUp = $conc->prepare(
            "UPDATE hosts 
             SET activity=?, latency_ms=?, last_checked=? 
             WHERE id=?"
        );

        // If prepare fails, count error and skip host
        if (!$stmtUp) {
            $errors++;
            continue;
        }

        // Bind parameters: activity (string), latency (int), timestamp (string), id (int)
        $stmtUp->bind_param("sisi", $newActivity, $latency, $now, $id);
    }

    // Execute update query
    if (!$stmtUp->execute()) {
        $errors++;
        $stmtUp->close();
        continue;
    }

    // Close update statement
    $stmtUp->close();

    // Increment successful host update count
    $updatedHosts++;

    // ================= INSERT PING SAMPLE =================

    // Sample log type
    $sampleType = "PING_SAMPLE";

    // If latency is null (host unreachable)
    if ($latency === null) {

        // Insert sample without latency
        $stmtSample = $conc->prepare(
            "INSERT INTO host_logs 
             (host_id, ip, type, status, latency_ms, message) 
             VALUES (?, ?, ?, ?, NULL, NULL)"
        );

        if ($stmtSample) {
            $stmtSample->bind_param("isss", $id, $ip, $sampleType, $newActivity);
        }

    } else {

        // Insert sample with latency
        $stmtSample = $conc->prepare(
            "INSERT INTO host_logs 
             (host_id, ip, type, status, latency_ms, message) 
             VALUES (?, ?, ?, ?, ?, NULL)"
        );

        if ($stmtSample) {
            $stmtSample->bind_param("isssi", $id, $ip, $sampleType, $newActivity, $latency);
        }
    }

    // Execute ping sample insert
    if (isset($stmtSample) && $stmtSample) {
        if ($stmtSample->execute()) {
            $samplesInserted++;
        } else {
            $errors++;
        }
        $stmtSample->close();
    } else {
        $errors++;
    }

    // ================= STATUS CHANGE LOG =================

    // Only log if status changed
    if ($prevActivity !== $newActivity) {

        // Log type and message
        $type = "STATUS_CHANGE";
        $message = "Status changed from {$prevActivity} to {$newActivity}";

        // If latency is null
        if ($latency === null) {

            $stmtLog = $conc->prepare(
                "INSERT INTO host_logs 
                 (host_id, ip, type, status, latency_ms, message) 
                 VALUES (?, ?, ?, ?, NULL, ?)"
            );

            if ($stmtLog) {
                $stmtLog->bind_param("issss", $id, $ip, $type, $newActivity, $message);
            }

        } else {

            $stmtLog = $conc->prepare(
                "INSERT INTO host_logs 
                 (host_id, ip, type, status, latency_ms, message) 
                 VALUES (?, ?, ?, ?, ?, ?)"
            );

            if ($stmtLog) {
                $stmtLog->bind_param("isssis", $id, $ip, $type, $newActivity, $latency, $message);
            }
        }

        // Execute status change log
        if ($stmtLog) {
            if ($stmtLog->execute()) {
                $logsInserted++;
            } else {
                $errors++;
            }
            $stmtLog->close();
        } else {
            $errors++;
        }
    }
}

// ================= FINAL RESPONSE =================

// Return summary of refresh operation
echo json_encode([
    "status" => "success",
    "message" => "Refresh completed",
    "updated_hosts" => $updatedHosts,
    "samples_inserted" => $samplesInserted,
    "logs_inserted" => $logsInserted,
    "errors" => $errors
]);
