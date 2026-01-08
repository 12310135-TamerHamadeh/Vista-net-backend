<?php
session_start();

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . "/../../connection/connection.php";
require_once __DIR__ . "/../../lib/fpdf/fpdf.php";

$hours = isset($_GET['hours']) ? (int)$_GET['hours'] : 24;
if ($hours <= 0) $hours = 24;
if ($hours > 720) $hours = 720;

$logLimit = isset($_GET['log_limit']) ? (int)$_GET['log_limit'] : 200;
if ($logLimit <= 0) $logLimit = 200;
if ($logLimit > 1000) $logLimit = 1000;

$qSummary = "
  SELECT
    COUNT(*) AS total_hosts,
    SUM(activity='Active') AS active_now,
    SUM(activity='Inactive') AS inactive_now
  FROM hosts
";
$res = $conc->query($qSummary);
if (!$res) { http_response_code(500); echo "DB error: summary"; exit(); }
$summary = $res->fetch_assoc();

$qHosts = "
  SELECT
    h.*,
    s.active_samples,
    s.inactive_samples,
    s.avg_latency_ms,
    CASE
      WHEN (s.active_samples + s.inactive_samples) = 0 THEN NULL
      ELSE ROUND(100 * s.active_samples / (s.active_samples + s.inactive_samples), 2)
    END AS uptime
  FROM hosts h
  LEFT JOIN (
    SELECT
      host_id,
      SUM(status='Active') AS active_samples,
      SUM(status='Inactive') AS inactive_samples,
      ROUND(AVG(latency_ms), 0) AS avg_latency_ms
    FROM host_logs
    WHERE type='PING_SAMPLE'
      AND created_at >= (NOW() - INTERVAL {$hours} HOUR)
    GROUP BY host_id
  ) s ON s.host_id = h.id
  ORDER BY h.id
";
$res2 = $conc->query($qHosts);
if (!$res2) { http_response_code(500); echo "DB error: hosts"; exit(); }
$hosts = [];
while ($r = $res2->fetch_assoc()) $hosts[] = $r;

$qLogs = "
  SELECT
    hl.id, hl.host_id, hl.ip, hl.type, hl.status, hl.latency_ms, hl.message, hl.created_at,
    h.name AS host_name
  FROM host_logs hl
  JOIN hosts h ON h.id = hl.host_id
  WHERE hl.type = 'STATUS_CHANGE'
    AND hl.created_at >= (NOW() - INTERVAL {$hours} HOUR)
  ORDER BY hl.id DESC
  LIMIT {$logLimit}
";
$res3 = $conc->query($qLogs);
if (!$res3) { http_response_code(500); echo "DB error: logs"; exit(); }
$logs = [];
while ($r = $res3->fetch_assoc()) $logs[] = $r;

$pdf = new FPDF('L', 'mm', 'A4');
$pdf->SetAutoPageBreak(true, 12);

$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Vista-net Monitoring Report', 0, 1, 'L');

$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 7, 'Window: Last ' . $hours . ' hour(s)', 0, 1, 'L');
$pdf->Cell(0, 7, 'Generated at: ' . date('Y-m-d H:i:s'), 0, 1, 'L');
$pdf->Ln(4);

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 8, 'Executive Summary', 0, 1, 'L');

$pdf->SetFont('Arial', '', 11);
$totalHosts = (int)($summary['total_hosts'] ?? 0);
$activeNow  = (int)($summary['active_now'] ?? 0);
$inactiveNow = (int)($summary['inactive_now'] ?? 0);

$pdf->Cell(0, 7, "Total hosts: {$totalHosts}", 0, 1, 'L');
$pdf->Cell(0, 7, "Currently Active: {$activeNow}", 0, 1, 'L');
$pdf->Cell(0, 7, "Currently Inactive: {$inactiveNow}", 0, 1, 'L');

$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 13);
$pdf->Cell(0, 9, "Hosts Uptime Table (Last {$hours} hour(s))", 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFont('Arial', 'B', 9);
$headers = ['Name', 'IP', 'Status', 'Uptime %', 'Active', 'Inactive', 'Avg Lat (ms)', 'Last Checked'];
$widths  = [60, 38, 22, 18, 16, 18, 24, 38];

foreach ($headers as $i => $h) {
    $pdf->Cell($widths[$i], 7, $h, 1, 0, 'C');
}
$pdf->Ln();

$pdf->SetFont('Arial', '', 9);
foreach ($hosts as $h) {
    $name = (string)$h['name'];
    $ip = (string)$h['ip'];
    $status = (string)($h['activity'] ?? 'Unknown');

    $uptime = $h['uptime'];
    $uptimeText = ($uptime === null) ? '—' : ($uptime . '%');

    $activeS = (string)($h['active_samples'] ?? 0);
    $inactiveS = (string)($h['inactive_samples'] ?? 0);
    $avgLat = $h['avg_latency_ms'];
    $avgLatText = ($avgLat === null) ? '—' : (string)$avgLat;

    $lastChecked = (string)($h['last_checked'] ?? '—');

    $pdf->Cell($widths[0], 6, $name, 1, 0, 'L');
    $pdf->Cell($widths[1], 6, $ip, 1, 0, 'L');
    $pdf->Cell($widths[2], 6, $status, 1, 0, 'C');
    $pdf->Cell($widths[3], 6, $uptimeText, 1, 0, 'C');
    $pdf->Cell($widths[4], 6, $activeS, 1, 0, 'C');
    $pdf->Cell($widths[5], 6, $inactiveS, 1, 0, 'C');
    $pdf->Cell($widths[6], 6, $avgLatText, 1, 0, 'C');
    $pdf->Cell($widths[7], 6, $lastChecked, 1, 0, 'L');
    $pdf->Ln();
}

$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 13);
$pdf->Cell(0, 9, "Status Changes (Last {$hours} hour(s))", 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFont('Arial', 'B', 9);
$logHeaders = ['Time', 'Host', 'IP', 'New Status', 'Message'];
$logWidths  = [34, 50, 34, 24, 130];

foreach ($logHeaders as $i => $h) {
    $pdf->Cell($logWidths[$i], 7, $h, 1, 0, 'C');
}
$pdf->Ln();

$pdf->SetFont('Arial', '', 9);
foreach ($logs as $l) {
    $time = (string)$l['created_at'];
    $host = (string)$l['host_name'];
    $ip   = (string)$l['ip'];
    $st   = (string)($l['status'] ?? '');
    $msg  = (string)($l['message'] ?? '');

    $pdf->Cell($logWidths[0], 6, $time, 1, 0, 'L');
    $pdf->Cell($logWidths[1], 6, $host, 1, 0, 'L');
    $pdf->Cell($logWidths[2], 6, $ip, 1, 0, 'L');
    $pdf->Cell($logWidths[3], 6, $st, 1, 0, 'C');

    $x = $pdf->GetX();
    $y = $pdf->GetY();
    $pdf->MultiCell($logWidths[4], 6, $msg, 1, 'L');
}

$filename = "vista-net_report_last_{$hours}h_" . date('Ymd_His') . ".pdf";

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

$pdf->Output('I', $filename);
exit();
