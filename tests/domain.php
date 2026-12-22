<?php
declare(strict_types=1);

use BookFlow\Schedule;

require dirname(__DIR__) . '/includes/Schedule.php';

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException("Failed: $test");
    }
}

$rules = Schedule::defaults();
$rules['week'][7] = ['00:00','05:00'];
$zone = new DateTimeZone('America/New_York');
$slots = static fn($day, $busy = []) => Schedule::slots($day, $zone, $rules, 30, $busy, 0);
$gap = $slots('2026-03-08');
check(count($gap) === 8 && !in_array('2:00 AM', array_column($gap, 'time'), true), 'Spring gap');
check($gap[3]['finish'] === '3:00 AM -04:00', 'Elapsed duration across spring transition');
$fold = $slots('2026-11-01');
$ones = array_values(array_filter($fold, fn($s) => $s['time'] === '1:00 AM'));
check(count($fold) === 12 && array_column($ones, 'offset') === ['-04:00', '-05:00'], 'Fold offsets');
check($ones[1]['start'] - $ones[0]['start'] === 3600, 'Independent repeated instants');
$first = $ones[0]['start'];
$occupied = $slots('2026-11-01', [[$first, $first + 2700]]);
check($occupied[2]['status'] === 'taken' && $occupied[4]['status'] === 'available', 'Fold booking independence');
check(Schedule::overlaps(100, 145, 130, 170) && !Schedule::overlaps(100, 145, 145, 180), 'Half-open intervals');
$normal = $slots('2026-02-02');
check(end($normal)['status'] === 'closed', 'Reset must fit before closing');
$rules['closures'][] = '2026-02-02';
check(Schedule::slots('2026-02-02', $zone, $rules, 30, [], 0) === [], 'Closure');
foreach (['2026-02-29', '2026-2-2', '2026-04-31'] as $bad) {
    try {
        Schedule::date($bad);
        throw new RuntimeException('Accepted an invalid date');
    } catch (InvalidArgumentException) {
    }
}
foreach (['week' => [1 => ['17:00', '09:00']], 'minutes' => ['portrait' => 17], 'closures' => ['invalid']] as $key => $value) {
    try {
        Schedule::validate([$key => $value] + $rules);
        throw new RuntimeException("Invalid $key accepted");
    } catch (InvalidArgumentException) {
    }
}
echo "PASS  dates, schedule validation, buffers, closures, DST gap and fold\n";
