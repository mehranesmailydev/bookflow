<?php
declare(strict_types=1);

namespace BookFlow;

use DateTimeZone as Zone;
use InvalidArgumentException;

final class Conflict extends \RuntimeException {}

final class Diary
{
    public readonly Zone $zone;
    public readonly string $today;
    public readonly string $last;

    public function __construct(public readonly Database $db)
    {
        $this->zone = wp_timezone();
        if (!$this->zone->getTransitions(0, 1)) {
            throw new InvalidArgumentException('Choose a city time zone under Settings → General.');
        }
        $this->today = Schedule::local(time(), $this->zone)->format('Y-m-d');
        $this->last = Schedule::date($this->today)->modify('+' . Schedule::HORIZON . ' days')->format('Y-m-d');
    }

    private function check(string $day, int $person, string $session): void
    {
        Schedule::date($day);
        if (!isset(Schedule::PEOPLE[$person], Schedule::SESSIONS[$session])) {
            throw new InvalidArgumentException('Choose a photographer and session.');
        }
        if ($day < $this->today || $day > $this->last) {
            throw new InvalidArgumentException('Choose a date in the next 90 days.');
        }
    }

    public function days(string $first, int $person, string $session, int $count = 7, ?array $moving = null): array
    {
        $this->check($first, $person, $session);
        $rules = $this->db->rules();
        $minutes = (int)($moving['minutes'] ?? $rules['minutes'][$session]);
        $date = Schedule::date($first);
        $midnight = $date->getTimestamp();
        $busy = $this->db->busy($person, $midnight - 86400, $midnight + ($count + 1) * 86400, (int)($moving['id'] ?? 0));
        $days = [];
        for ($i = 0; $i < $count && ($day = $date->format('Y-m-d')) <= $this->last; $i++) {
            $slots = Schedule::slots($day, $this->zone, $rules, $minutes, $busy, time());
            $days[] = [
                'date' => $day, 'label' => $date->format('l, F j, Y'), 'short' => $date->format('D'),
                'number' => $date->format('j'), 'month' => $date->format('F Y'),
                'slots' => $slots, 'closed' => !$slots,
            ];
            $date = $date->modify('+1 day');
        }
        return $days;
    }

    public function nearest(int $start, int $person, string $session): array
    {
        $choices = [];
        foreach ($this->days($this->today, $person, $session, Schedule::HORIZON + 1) as $day) {
            foreach ($day['slots'] as $slot) {
                if ($slot['status'] === 'available') {
                    $choices[] = $slot + ['date' => $day['date'], 'label' => $day['label']];
                }
            }
        }
        usort($choices, fn($a, $b) => abs($a['start'] - $start) <=> abs($b['start'] - $start));
        return array_slice($choices, 0, 3);
    }

    public function reserve(int $person, string $session, int $start, int $minutes, string $offset,
                            string $name, string $email, ?array $moving = null): array
    {
        if ($start < 1 || $start > 253402214400) {
            throw new InvalidArgumentException('Choose a valid time.');
        }
        $local = Schedule::local($start, $this->zone);
        $day = $local->format('Y-m-d');
        $this->check($day, $person, $session);
        if ($name === '' || strlen($name) > 100 || !is_email($email) || strlen($email) > 200) {
            throw new InvalidArgumentException('Enter a name and a valid email address.');
        }
        $db = $this->db;
        return $db->forPhotographer($person, function ($rules) use (
            $person, $session, $start, $minutes, $local, $offset, $day, $name, $email, $moving, $db
        ) {
            $id = (int)($moving['id'] ?? 0);
            $old = $moving ? $db->appointment($id, true) : null;
            if ($moving && (!$old || (int)$old['starts_at'] !== (int)$moving['starts_at']
                || $old['starts_at'] <= time() || $old['starts_at'] == $start
                || $old['photographer'] != $person || $old['session'] !== $session)) {
                throw new Conflict();
            }
            $length = (int)($old['minutes'] ?? $rules['minutes'][$session]);
            if ($length !== $minutes || $offset !== $local->format('P')) {
                throw new Conflict();
            }
            $end = $start + $minutes * 60;
            $until = $end + Schedule::BUFFER * 60;
            $busy = $db->busy($person, $start, $until, $id);
            $slots = Schedule::slots($day, $this->zone, $rules, $minutes, $busy, time());
            $match = array_filter($slots, fn($s) => $s['start'] === $start && $s['status'] === 'available');
            if (!$match) {
                throw new Conflict();
            }
            $token = bin2hex(random_bytes(32));
            $expires = min(time() + 48 * 3600, $start);
            $params = [$start, $end, $until, hash('sha256', $token), $expires];
            if ($old) {
                $changed = $db->run("UPDATE $db->bookings SET starts_at=?,ends_at=?,busy_until=?,token_hash=?,expires_at=?
                    WHERE id=? AND cancelled_at IS NULL", [...$params, $id]);
            } else {
                $changed = $db->run("INSERT INTO $db->bookings
                    (starts_at,ends_at,busy_until,token_hash,expires_at,photographer,session,minutes,price,customer,email)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)", [...$params, $person, $session, $minutes,
                        Schedule::SESSIONS[$session]['price'], $name, $email]);
                $id = $db->lastId();
            }
            if ($changed !== 1) {
                throw new Conflict();
            }
            return compact('id', 'token', 'expires', 'session', 'person', 'start', 'minutes', 'email')
                + ['moved' => (bool)$old, 'zone' => $this->zone];
        });
    }
}
