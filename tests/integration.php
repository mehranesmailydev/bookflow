<?php
declare(strict_types=1);

use BookFlow\{Conflict, Database, Diary, Mail, Schedule};

PHP_SAPI === 'cli' || exit;
$base = dirname(__DIR__) . '/work';
require "$base/wordpress/wp-load.php";

function verify(bool $ok, string $label): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL  $label\n");
        throw new RuntimeException($label);
    }
}

function api(string $path, array $params = [], string $method = 'POST'): WP_REST_Response
{
    $req = new WP_REST_Request($method, '/bookflow/v1/' . $path);
    if ($method === 'POST') {
        $req->set_header('Content-Type', 'application/json');
        $req->set_header('X-BookFlow', '1');
        $req->set_body(wp_json_encode($params));
    } else {
        $req->set_query_params($params);
    }
    return rest_do_request($req);
}

function until(callable $condition, string $label): void
{
    $deadline = microtime(true) + 15;
    while (!$condition()) {
        verify(microtime(true) < $deadline, $label);
        usleep(10000);
    }
}

verify(Mail::preview() && DB_NAME === 'bookflow' && home_url() === 'http://127.0.0.1:18472', 'Local demo only');
if (($argv[1] ?? '') === 'worker') {
    [$script, $mode, $dir, $index] = $argv;
    $payload = json_decode(file_get_contents("$dir/$index.json"), true, 16, JSON_THROW_ON_ERROR);
    touch("$dir/$index.ready");
    until(fn() => file_exists("$dir/go"), 'start signal');
    $response = api('book', $payload);
    file_put_contents("$dir/$index.status", (string)$response->get_status());
    exit;
}

$db = new Database();
$diary = new Diary($db);
$run = bin2hex(random_bytes(6));
$dir = "$base/test-$run";
mkdir($dir);
$email = "race-$run@example.test";
$children = [];
try {
    verify(!current_user_can('manage_bookflow'), 'Guest must not have studio access');
    wp_set_current_user(get_user_by('login', 'studio')->ID);
    verify(current_user_can('manage_bookflow'), 'Admin capability');
    wp_set_current_user(0);
    $days = $diary->days($diary->today, 1, 'editorial', 85);
    foreach (array_slice($days, 21) as $day) {
        $free = array_values(array_filter($day['slots'], fn($s) => $s['status'] === 'available'));
        if (count($free) >= 10 && !$db->day($day['date'], $diary->zone)) {
            break;
        }
    }
    verify(count($free) >= 10 && !$db->day($day['date'], $diary->zone), 'Need an open demo day');
    $minutes = $db->rules()['minutes'];
    verify($minutes === ['portrait' => 30, 'editorial' => 60], 'Use demo durations for race test');
    $payload = static fn($i, $person, $session) => [
        'name' => 'Race Fixture', 'email' => $email, 'person' => $person, 'session' => $session,
        'minutes' => $minutes[$session], 'start' => $free[$i]['start'], 'offset' => $free[$i]['offset'],
    ];
    verify(api('book', ['email' => 'invalid'] + $payload(0, 1, 'editorial'))->get_status() === 400, 'Server validation');
    verify(api('book', ['offset' => '+11:00'] + $payload(0, 1, 'editorial'))->get_status() === 409, 'Changed offset');
    verify(api('book', ['minutes' => 15] + $payload(0, 1, 'editorial'))->get_status() === 409, 'Stale duration');
    verify(api('book', ['start' => $free[0]['start'] + 61] + $payload(0, 1, 'editorial'))->get_status() === 409, 'Off-grid time');
    $closed = $db->rules()['closures'][0] ?? null;
    if ($closed && $closed >= $diary->today && $closed <= $diary->last) {
        verify($diary->days($closed, 1, 'portrait', 1)[0]['slots'] === [], 'Staff closure');
    }
    $inputs = [$payload(0, 1, 'editorial'), $payload(1, 1, 'portrait'), $payload(0, 2, 'editorial')];
    $db->forPhotographer(1, function () use ($dir, $inputs, &$children) {
        // Hold one photographer while all three real REST dispatches start.
        foreach ($inputs as $i => $request) {
            file_put_contents("$dir/$i.json", wp_json_encode($request));
            $children[] = proc_open([PHP_BINARY, __FILE__, 'worker', $dir, (string)$i], [
                0 => ['file', 'NUL', 'r'], 1 => ['file', "$dir/$i.out", 'w'], 2 => ['file', "$dir/$i.err", 'w'],
            ], $pipes);
        }
        until(fn() => count(glob("$dir/*.ready")) === 3, 'Workers ready');
        touch("$dir/go");
        until(fn() => file_exists("$dir/2.status"), 'Photographer two must finish independently');
        verify(!file_exists("$dir/0.status") && !file_exists("$dir/1.status"), 'Contenders waiting for photographer one');
    });
    foreach ($children as $child) {
        verify(proc_close($child) === 0, 'Worker exit');
    }
    $codes = array_map(fn($i) => (int)file_get_contents("$dir/$i.status"), [0,1,2]);
    $race = array_slice($codes, 0, 2);
    sort($race);
    verify($race === [201,409] && $codes[2] === 201, 'Exactly one overlapping reservation per photographer');
    $rows = $db->day($day['date'], $diary->zone);
    verify(count($rows) === 2, 'Two committed appointments');
    $winner = array_values(array_filter($rows, fn($r) => $r['photographer'] == 1))[0];
    verify($winner['ends_at'] == $free[2]['start'], 'Both competing sessions end at the same time');
    $blocked = api('book', $payload(2, 1, 'portrait'));
    verify($blocked->get_status() === 409 && count($blocked->get_data()['choices']) === 3, 'Buffer-only collision and recovery');
    $public = api('availability', ['first' => $day['date']], 'GET');
    verify($public->get_status() === 200 && !preg_match('/customer|email|token|Race Fixture|example\.test/i',
        wp_json_encode($public->get_data())), 'Public availability contains no customer fields');
    echo "PASS  concurrent REST $codes[0] + $codes[1], independent photographer $codes[2], buffer and privacy\n";

    $book = static fn($i, $old = null) => $diary->reserve(1, 'portrait', $free[$i]['start'], 30,
        $free[$i]['offset'], 'Race Fixture', $email, $old);
    $saved = $book(6);
    $before = $db->appointment($saved['id']);
    try {
        $book(1, $before);
        verify(false, 'Failed move must throw');
    } catch (Conflict) {
        verify($db->appointment($saved['id']) === $before, 'Old appointment and token must survive');
    }
    $after = $book(8, $before);
    verify($after['id'] === $saved['id'] && $db->appointment($saved['id'])['starts_at'] == $free[8]['start'], 'Successful move');
    verify(!$db->cancel($saved['token'], time()), 'Rotated cancellation link');
    verify(!$db->cancel($after['token'], $after['expires']), 'Expired link');
    verify(api('cancel', ['token' => $after['token']])->get_status() === 200, 'Cancellation');
    verify(api('cancel', ['token' => $after['token']])->get_status() === 410, 'Replay');
    verify($db->appointment($after['id']) === null, 'Cancelled booking off day list');
    verify(api('book', $payload(8, 1, 'portrait'))->get_status() === 201, 'Slot released');
    echo "PASS  retained and moved appointments, link rotation, expiry, cancellation, replay and release\n";
} finally {
    foreach ($children as $child) {
        if (is_resource($child)) {
            proc_close($child);
        }
    }
    foreach ($db->rows("SELECT id FROM $db->bookings WHERE email=?", [$email]) as $row) {
        delete_transient('bookflow_preview_' . $row['id']);
    }
    $db->run("DELETE FROM $db->bookings WHERE email=?", [$email]);
    foreach (glob("$dir/*") as $file) {
        unlink($file);
    }
    rmdir($dir);
}
