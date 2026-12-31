<?php
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');

$dateStr = $_GET['date'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr) || strtotime($dateStr) === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date.']);
    exit;
}

$a = get_booking_availability($pdo);

if ($dateStr < (string) $a['range_start'] || $dateStr > (string) $a['range_end']) {
    echo json_encode(['slots' => [], 'reason' => 'out_of_range']);
    exit;
}
if (!in_array(date('w', strtotime($dateStr)), array_map('trim', explode(',', (string) $a['days_of_week'])), true)) {
    echo json_encode(['slots' => [], 'reason' => 'day_unavailable']);
    exit;
}
if ($dateStr < booking_date()) {
    echo json_encode(['slots' => [], 'reason' => 'past_date']);
    exit;
}

$slots = booking_day_slots($a, $dateStr);

$stmt = $pdo->prepare("SELECT booking_time FROM bookings WHERE booking_date = ? AND status = 'confirmed'");
$stmt->execute([$dateStr]);
$taken = array_map(fn ($r) => substr($r['booking_time'], 0, 5), $stmt->fetchAll());

$slots = array_values(array_diff($slots, $taken));

echo json_encode(['slots' => $slots]);
