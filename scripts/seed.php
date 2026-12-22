<?php
declare(strict_types=1);

use BookFlow\{Database, Diary, Mail, Schedule};

PHP_SAPI === 'cli' || exit;
require dirname(__DIR__) . '/work/wordpress/wp-load.php';
if (!Mail::preview() || get_option('bookflow_demo_seeded')) {
    exit;
}
$diary = new Diary(new Database());
$day = Schedule::date($diary->today)->modify('+1 day');
if ($day->format('N') === '7') {
    $day = $day->modify('+1 day');
}
$rules = $diary->db->rules();
$closure = $day->modify('+2 days');
if ($closure->format('N') === '7') {
    $closure = $closure->modify('+1 day');
}
$rules['closures'][] = $closure->format('Y-m-d');
$diary->db->saveRules($rules);
foreach ([['10:00', 'Avery Parker', 'avery'], ['14:00', 'Jamie Bell', 'jamie']] as [$time, $name, $slug]) {
    $local = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $time, $diary->zone);
    $item = $diary->reserve(1, 'portrait', $local->getTimestamp(), 30, $local->format('P'), $name, "$slug@example.test");
    Mail::deliver($item);
}
update_option('bookflow_demo_seeded', 1);
echo "Seeded two example appointments and a studio closure.\n";
