<?php

// Function that pings a host IP and returns its status and latency
// Returns:
// [
//   "alive" => bool,          // true if host responds
//   "latency_ms" => int|null, // round-trip time in ms (null if unreachable)
//   "raw" => string           // raw ping command output
// ]
function pingHost($ip, $timeoutMs = 1000) {

    // Escape IP to prevent command injection (security)
    $ipEscaped = escapeshellarg($ip);

    // Detect operating system (Windows vs Unix/Linux/Mac)
    // PHP_OS starts with "WIN" on Windows
    $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

    // ================= BUILD PING COMMAND =================

    if ($isWindows) {
        // Windows ping:
        // -n 1  => send 1 packet
        // -w    => timeout in milliseconds
        $cmd = "ping -n 1 -w {$timeoutMs} {$ipEscaped}";
    } else {
        // Convert timeout from milliseconds to seconds (Linux ping uses seconds)
        $timeoutSec = max(1, (int)ceil($timeoutMs / 1000));

        // Linux / Unix ping:
        // -c 1  => send 1 packet
        // -W    => timeout in seconds
        $cmd = "ping -c 1 -W {$timeoutSec} {$ipEscaped}";
    }

    // ================= EXECUTE COMMAND =================

    // Will store each line of ping output
    $output = [];

    // Exit status of the command (0 = success)
    $status = 0;

    // Execute ping command
    // @ suppresses warnings (e.g., ping not permitted)
    exec($cmd, $output, $status);

    // Combine output lines into a single string
    $text = implode("\n", $output);

    // ================= INITIAL DEFAULTS =================

    // Assume host is unreachable by default
    $alive = false;

    // Latency is unknown until parsed
    $latency = null;

    // ================= PARSE WINDOWS OUTPUT =================

    if ($isWindows) {

        // On Windows, successful ping responses contain "TTL="
        $alive = (stripos($text, "TTL=") !== false);

        // Match latency like: time=23ms or time<1ms
        if (preg_match('/time[=<]\s*([0-9]+)\s*ms/i', $text, $m)) {
            // Extract latency value
            $latency = (int)$m[1];
        }
        // Handle case: time<1ms (Windows special case)
        elseif (preg_match('/time<\s*1ms/i', $text)) {
            $latency = 1;
        }

    } 
    // ================= PARSE LINUX / UNIX OUTPUT =================
    else {

        // Linux ping success patterns:
        // "1 received" OR "1 packets received"
        $alive =
            preg_match('/1\s+received/i', $text) ||
            preg_match('/1\s+packets\s+received/i', $text);

        // Extract latency like: time=23.5 ms
        if (preg_match('/time=([0-9.]+)\s*ms/i', $text, $m)) {
            // Convert float to integer milliseconds
            $latency = (int)round((float)$m[1]);
        }
    }

    // ================= RETURN RESULT =================

    return [
        "alive" => $alive,        // true if host responded
        "latency_ms" => $latency, // latency in ms or null
        "raw" => $text            // raw ping output (useful for debugging)
    ];
}
