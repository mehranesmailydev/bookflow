<?php
declare(strict_types=1);

namespace BookFlow;

use RuntimeException;
use Throwable;

final class Database
{
    private \mysqli $connection;
    public readonly string $calendar;
    public readonly string $bookings;

    public function __construct()
    {
        global $wpdb;
        // Pin a single handle for the entire transaction. An automatic reconnect
        // between a row lock and an insert would silently drop the lock.
        $this->connection = $wpdb->dbh;
        $this->calendar = $wpdb->prefix . 'bookflow_calendar';
        $this->bookings = $wpdb->prefix . 'bookflow_bookings';
    }

    public static function install(): void
    {
        global $wpdb;
        $db = new self();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $db->calendar (
            id int unsigned NOT NULL,
            rules text NOT NULL,
            PRIMARY KEY  (id)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE $db->bookings (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            photographer int unsigned NOT NULL,
            session varchar(20) NOT NULL,
            minutes smallint unsigned NOT NULL,
            price int unsigned NOT NULL,
            starts_at bigint NOT NULL,
            ends_at bigint NOT NULL,
            busy_until bigint NOT NULL,
            customer varchar(100) NOT NULL,
            email varchar(200) NOT NULL,
            token_hash char(64) DEFAULT NULL,
            expires_at bigint NOT NULL,
            cancelled_at bigint DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY availability (photographer,cancelled_at,starts_at,busy_until)
        ) ENGINE=InnoDB $charset;");
        foreach ([$db->calendar, $db->bookings] as $table) {
            $engine = $db->rows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            if (($engine[0]['ENGINE'] ?? '') !== 'InnoDB') {
                throw new RuntimeException('BookFlow requires InnoDB.');
            }
        }
        $db->run("INSERT IGNORE INTO $db->calendar (id,rules) VALUES (0,?)", [wp_json_encode(Schedule::defaults())]);
        foreach (Schedule::PEOPLE as $id => $_) {
            $db->run("INSERT IGNORE INTO $db->calendar (id,rules) VALUES (?, '')", [$id]);
        }
        get_role('administrator')?->add_cap('manage_bookflow');
        update_option('bookflow_schema', SCHEMA_VERSION);
    }

    private function query(string $sql, array $params): \mysqli_result|bool
    {
        $result = $this->connection->execute_query($sql, $params);
        if ($result === false) {
            throw new RuntimeException('Database operation failed.');
        }
        return $result;
    }

    public function rows(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetch_all(MYSQLI_ASSOC);
    }

    public function run(string $sql, array $params): int
    {
        $this->query($sql, $params);
        return (int)$this->connection->affected_rows;
    }

    public function lastId(): int
    {
        return (int)$this->connection->insert_id;
    }

    public function rules(bool $lock = false): array
    {
        $sql = "SELECT rules FROM $this->calendar WHERE id=0" . ($lock ? ' LOCK IN SHARE MODE' : '');
        return json_decode($this->rows($sql)[0]['rules'], true, 16, JSON_THROW_ON_ERROR);
    }

    public function saveRules(array $rules): void
    {
        $this->run("UPDATE $this->calendar SET rules=? WHERE id=0", [wp_json_encode(Schedule::validate($rules))]);
    }

    public function forPhotographer(int $person, callable $operation): mixed
    {
        $this->query('START TRANSACTION', []);
        try {
            // Even an empty diary has a lockable row. Different photographers
            // share the settings read lock and have independent write locks.
            if (!$this->rows("SELECT id FROM $this->calendar WHERE id=? FOR UPDATE", [$person])) {
                throw new RuntimeException('Missing photographer.');
            }
            $result = $operation($this->rules(true));
            $this->query('COMMIT', []);
            return $result;
        } catch (Throwable $e) {
            $this->connection->rollback();
            throw $e;
        }
    }

    public function appointment(int $id, bool $lock = false): ?array
    {
        $sql = "SELECT * FROM $this->bookings WHERE id=? AND cancelled_at IS NULL";
        return $this->rows($sql . ($lock ? ' FOR UPDATE' : ''), [$id])[0] ?? null;
    }

    public function busy(int $person, int $from, int $to, int $ignore = 0): array
    {
        $rows = $this->rows("SELECT starts_at,busy_until FROM $this->bookings
            WHERE photographer=? AND cancelled_at IS NULL AND starts_at<? AND busy_until>? AND id<>?",
            [$person, $to, $from, $ignore]);
        return array_map(static fn($r) => [(int)$r['starts_at'], (int)$r['busy_until']], $rows);
    }

    public function day(string $day, \DateTimeZone $zone): array
    {
        $start = new \DateTimeImmutable($day, $zone);
        return $this->rows("SELECT * FROM $this->bookings WHERE starts_at>=? AND starts_at<? AND cancelled_at IS NULL
            ORDER BY starts_at,photographer", [$start->getTimestamp(), $start->modify('+1 day')->getTimestamp()]);
    }

    public function cancel(string $token, int $now): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $token) === 1 &&
            $this->run("UPDATE $this->bookings SET cancelled_at=?,token_hash=NULL
                WHERE token_hash=? AND cancelled_at IS NULL AND expires_at>? AND starts_at>?",
                [$now, hash('sha256', $token), $now, $now]) === 1;
    }
}
