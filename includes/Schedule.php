<?php
declare(strict_types=1);

namespace BookFlow;

use DateTimeImmutable as Date;
use DateTimeZone as Zone;
use InvalidArgumentException;

final class Schedule
{
    public const PEOPLE = [1 => 'June Ellis', 2 => 'Theo Bennett'];
    public const SESSIONS = [
        'portrait' => ['title' => 'Studio portrait', 'price' => 125],
        'editorial' => ['title' => 'Editorial session', 'price' => 220],
    ];
    public const HORIZON = 89;
    public const BUFFER = 15;

    public static function defaults(): array
    {
        return [
            'week' => array_fill(1, 6, ['09:00', '17:00']) + [7 => null],
            'closures' => [],
            'minutes' => ['portrait' => 30, 'editorial' => 60],
        ];
    }

    public static function date(string $value): Date
    {
        $date = Date::createFromFormat('!Y-m-d', $value, new Zone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value || (int)$value < 1970 || (int)$value > 9998) {
            throw new InvalidArgumentException('Use a valid calendar date.');
        }
        return $date;
    }

    public static function validate(array $data): array
    {
        $hours = [];
        for ($i = 1; $i <= 7; $i++) {
            $pair = $data['week'][$i] ?? null;
            if ($pair !== null) {
                if (!is_array($pair) || count($pair) !== 2) {
                    throw new InvalidArgumentException('Check your opening hours.');
                }
                foreach ($pair as $value) {
                    if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value)) {
                        throw new InvalidArgumentException('Use a 24-hour time for each open day.');
                    }
                }
                if (($pair[0] ?? '') >= ($pair[1] ?? '')) {
                    throw new InvalidArgumentException('Closing must be later than opening.');
                }
            }
            $hours[$i] = $pair;
        }
        $minutes = [];
        foreach (self::SESSIONS as $key => $_) {
            $duration = filter_var($data['minutes'][$key] ?? null, FILTER_VALIDATE_INT);
            if ($duration < 15 || $duration > 240 || $duration % 15) {
                throw new InvalidArgumentException('Durations must be 15–240 minutes in 15-minute steps.');
            }
            $minutes[$key] = $duration;
        }
        $closures = $data['closures'] ?? [];
        if (!is_array($closures) || count($closures) > 366) {
            throw new InvalidArgumentException('Use up to 366 closure dates.');
        }
        foreach ($closures as $day) {
            if (!is_string($day)) {
                throw new InvalidArgumentException('Check the closure dates.');
            }
            self::date($day);
        }
        sort($closures);
        return ['week' => $hours, 'minutes' => $minutes, 'closures' => array_values(array_unique($closures))];
    }

    public static function local(int $timestamp, Zone $zone): Date
    {
        return (new Date('@' . $timestamp))->setTimezone($zone);
    }

    public static function overlaps(int $start, int $until, int $otherStart, int $otherUntil): bool
    {
        return $start < $otherUntil && $otherStart < $until;
    }

    public static function window(string $day, array $rules): ?array
    {
        $weekday = (int)self::date($day)->format('N');
        return in_array($day, $rules['closures'], true) ? null : $rules['week'][$weekday];
    }

    // Work in nominal wall seconds. Each zone segment supplies one valid inverse
    // mapping to UTC. Skipped times have none and repeated times have two.
    public static function slots(string $day, Zone $zone, array $rules, int $minutes, array $busy, int $now): array
    {
        $window = self::window($day, $rules);
        if (!$window) {
            return [];
        }
        $midnight = self::date($day);
        [$open, $close] = array_map(fn($time) => $midnight->modify($time)->getTimestamp(), $window);
        $changes = $zone->getTransitions($open - 86400, $close + 86400);
        if (!$changes) {
            throw new InvalidArgumentException('Select a named time zone in WordPress settings.');
        }
        $slots = [];
        foreach ($changes as $i => $change) {
            $limit = $changes[$i + 1]['ts'] ?? PHP_INT_MAX;
            for ($wall = $open; $wall < $close; $wall += 1800) {
                $start = $wall - $change['offset'];
                if ($start < $change['ts'] || $start >= $limit) {
                    continue;
                }
                $end = $start + $minutes * 60;
                $until = $end + self::BUFFER * 60;
                $status = 'available';
                // Check the whole occupied interval on both sides of any clock change.
                for ($j = $i; isset($changes[$j]) && $changes[$j]['ts'] < $until; $j++) {
                    $segment = $changes[$j];
                    if ($start <= $now || max($start, $segment['ts']) + $segment['offset'] < $open
                        || min($until, $changes[$j + 1]['ts'] ?? PHP_INT_MAX) + $segment['offset'] > $close) {
                        $status = 'closed';
                        break;
                    }
                }
                foreach ($busy as [$from, $to]) {
                    if ($status === 'available' && self::overlaps($start, $until, $from, $to)) {
                        $status = 'taken';
                        break;
                    }
                }
                $local = self::local($start, $zone);
                $slots[] = [
                    'start' => $start, 'end' => $end, 'status' => $status,
                    'time' => $local->format('g:i A'), 'offset' => $local->format('P'),
                    'finish' => self::local($end, $zone)->format('g:i A P'),
                    'period' => $local->format('A') === 'AM' ? 'Morning' : 'Afternoon',
                ];
            }
        }
        return $slots;
    }
}
