<?php
declare(strict_types=1);

namespace BookFlow;

use InvalidArgumentException;

final class Admin
{
    private const CAP = 'manage_bookflow';
    private const NOTICES = [
        'saved' => 'Hours and durations updated. Existing appointments keep their original length.',
        'moved' => 'Appointment rescheduled. A new confirmation is ready.',
        'mail' => 'Appointment rescheduled, but the notification failed. Contact the customer.',
        'conflict' => 'That time is unavailable or the appointment changed. No changes were made.',
        'invalid' => 'Check the dates, opening hours and durations. No changes were made.',
        'error' => 'The calendar could not be updated. Check the day list before trying again.',
    ];

    public static function menu(): void
    {
        add_menu_page('BookFlow', 'BookFlow', self::CAP, 'bookflow', [self::class, 'screen'], 'dashicons-calendar-alt');
    }

    private static function url(array $args = []): string
    {
        return add_query_arg(['page' => 'bookflow'] + $args, admin_url('admin.php'));
    }

    private static function guard(string $action = ''): void
    {
        if (!current_user_can(self::CAP)) {
            wp_die('You cannot manage appointments.', '', ['response' => 403]);
        }
        if ($action) {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                wp_die('POST required.', '', ['response' => 405]);
            }
            check_admin_referer('bookflow_' . $action);
        }
    }

    private static function redirect(string $notice, array $args = []): never
    {
        wp_safe_redirect(self::url(['notice' => $notice] + $args));
        exit;
    }

    public static function save(): void
    {
        self::guard('save');
        $post = wp_unslash($_POST);
        try {
            $week = [];
            for ($i = 1; $i <= 7; $i++) {
                $week[$i] = isset($post['enabled'][$i]) ? [$post['open'][$i] ?? '', $post['close'][$i] ?? ''] : null;
            }
            $closures = preg_split('/[\s,]+/', trim($post['closures']), -1, PREG_SPLIT_NO_EMPTY);
            (new Database())->saveRules(['week' => $week, 'closures' => $closures, 'minutes' => $post['minutes'] ?? []]);
            $notice = 'saved';
        } catch (InvalidArgumentException|\TypeError) {
            $notice = 'invalid';
        } catch (\Throwable) {
            $notice = 'error';
        }
        self::redirect($notice, ['tab' => 'hours']);
    }

    public static function move(): void
    {
        $id = absint($_POST['id'] ?? 0);
        self::guard('move_' . $id);
        $args = [];
        try {
            $diary = new Diary(new Database());
            $old = $diary->db->appointment($id);
            if (!$old || (string)$old['starts_at'] !== ($_POST['previous'] ?? '')) {
                throw new Conflict();
            }
            $args['day'] = Schedule::local((int)$old['starts_at'], $diary->zone)->format('Y-m-d');
            $start = filter_var($_POST['start'] ?? null, FILTER_VALIDATE_INT);
            if (!$start) {
                throw new InvalidArgumentException();
            }
            $local = Schedule::local($start, $diary->zone);
            $item = $diary->reserve((int)$old['photographer'], $old['session'], $start, (int)$old['minutes'],
                $local->format('P'), $old['customer'], $old['email'], $old);
            $args['day'] = $local->format('Y-m-d');
            $notice = Mail::deliver($item) ? 'moved' : 'mail';
        } catch (Conflict|InvalidArgumentException) {
            $notice = 'conflict';
        } catch (\Throwable) {
            $notice = 'error';
        }
        self::redirect($notice, $args);
    }

    public static function screen(): void
    {
        self::guard();
        $tab = ($_GET['tab'] ?? '') === 'hours' ? 'hours' : 'day';
        $notice = is_string($_GET['notice'] ?? null) ? $_GET['notice'] : '';
        echo '<div class="wrap"><h1>BookFlow</h1>';
        if (isset(self::NOTICES[$notice])) {
            $class = in_array($notice, ['saved', 'moved'], true) ? 'success' : 'error';
            echo '<div class="notice notice-' . esc_attr($class) . '"><p>' . esc_html(self::NOTICES[$notice]) . '</p></div>';
        }
        echo '<nav class="nav-tab-wrapper" aria-label="Studio">';
        foreach (['day' => 'Day list', 'hours' => 'Studio hours'] as $name => $label) {
            printf('<a class="nav-tab %s" href="%s">%s</a>', $name === $tab ? 'nav-tab-active' : '',
                esc_url(self::url(['tab' => $name])), esc_html($label));
        }
        echo '</nav>';
        try {
            $diary = new Diary(new Database());
            if ($tab === 'hours') {
                self::hours($diary);
            } else {
                self::appointments($diary);
            }
        } catch (InvalidArgumentException $e) {
            echo '<p>' . esc_html($e->getMessage()) . '</p>';
        } catch (\Throwable) {
            echo '<p>Could not load the calendar. Check the database and site time zone.</p>';
        }
        echo '</div>';
    }

    private static function hours(Diary $diary): void
    {
        $rules = $diary->db->rules();
        ?>
        <h2>Weekly hours · <?php echo esc_html($diary->zone->getName()); ?></h2>
        <p>Uncheck closed days. Starts are 30 minutes apart. Allow 15 minutes after each session for reset.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('bookflow_save'); ?>
        <input type="hidden" name="action" value="bookflow_save">
        <table class="widefat striped"><thead><tr><th>Open</th><th>From</th><th>Until</th></tr></thead><tbody>
        <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $i => $day) :
            $n = $i + 1;
            $window = $rules['week'][$n]; ?>
            <tr><th scope="row"><label><input name="enabled[<?php echo $n; ?>]" type="checkbox" value="1"
                <?php checked($window !== null); ?>> <?php echo esc_html($day); ?></label></th>
            <?php foreach (['open', 'close'] as $index => $key) : ?>
                <td><input type="time" aria-label="<?php echo esc_attr($day . ' ' . $key); ?>"
                    name="<?php echo esc_attr($key . "[$n]"); ?>"
                    value="<?php echo esc_attr(($window ?? ['09:00', '17:00'])[$index]); ?>"></td>
            <?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody></table>
        <h2>Closures and durations</h2>
        <p><label for="closures">Closed dates, one per line (YYYY-MM-DD)</label></p>
        <textarea id="closures" rows="4" cols="26" name="closures"><?php echo esc_textarea(implode("\n", $rules['closures'])); ?></textarea>
        <?php foreach (Schedule::SESSIONS as $key => $session) : ?>
            <p><label><?php echo esc_html($session['title']); ?>
            <input class="small-text" type="number" step="15" min="15" max="240" required
                name="minutes[<?php echo esc_attr($key); ?>]" value="<?php echo (int)$rules['minutes'][$key]; ?>"> minutes</label></p>
        <?php endforeach;
        submit_button('Save studio hours');
        echo '</form>';
    }

    private static function appointments(Diary $diary): void
    {
        $day = is_string($_GET['day'] ?? null) ? $_GET['day'] : $diary->today;
        $date = Schedule::date($day);
        $move = absint($_GET['move'] ?? 0);
        if ($move) {
            self::editor($diary, $move, $day);
            return;
        }
        $rows = $diary->db->day($day, $diary->zone);
        ?>
        <h2><?php echo esc_html($date->format('l, F j, Y') . ' · ' . $diary->zone->getName()); ?></h2>
        <form method="get">
            <input type="hidden" name="page" value="bookflow">
            <label>Studio date <input type="date" name="day" required value="<?php echo esc_attr($day); ?>"></label>
            <button class="button">View day</button>
        </form>
        <p>Only active bookings are shown. Times include the UTC offset.</p>
        <table class="widefat striped">
        <thead><tr><th>Start</th><th>Session</th><th>Photographer</th><th>Customer</th><th>Actions</th></tr></thead><tbody>
        <?php if (!$rows) : ?><tr><td colspan="5">No sessions booked for this day.</td></tr><?php endif; ?>
        <?php foreach ($rows as $item) :
            $id = (int)$item['id'];
            $start = Schedule::local((int)$item['starts_at'], $diary->zone);
            ?>
            <tr><th scope="row"><?php echo esc_html($start->format('g:i A (P)')); ?></th>
            <td><?php echo esc_html(Schedule::SESSIONS[$item['session']]['title'] . ' · ' . $item['minutes'] . ' min'); ?></td>
            <td><?php echo esc_html(Schedule::PEOPLE[$item['photographer']]); ?></td>
            <td><?php echo esc_html($item['customer']); ?><br><?php echo esc_html($item['email']); ?></td>
            <td><?php if ($item['starts_at'] > time()) : ?>
                <a class="button" href="<?php echo esc_url(self::url(['move' => $id, 'day' => $day])); ?>">Reschedule</a>
            <?php endif;
            if (Mail::preview() && ($mail = get_transient('bookflow_preview_' . $id))) : ?>
                <details><summary>Local mail preview</summary>
                    <strong><?php echo esc_html($mail['subject']); ?></strong>
                    <p><?php echo nl2br(esc_html(explode("\nhttp", $mail['body'])[0])); ?></p>
                    <a href="<?php echo esc_url($mail['url']); ?>">Open cancellation link</a>
                </details>
            <?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php
    }

    private static function editor(Diary $diary, int $id, string $day): void
    {
        $old = $diary->db->appointment($id);
        if (!$old || $old['starts_at'] <= time()) {
            echo '<p>This appointment is no longer available to move.</p>';
            return;
        }
        $times = $diary->days($day, (int)$old['photographer'], $old['session'], 1, $old)[0]['slots'];
        $free = array_filter($times, fn($s) => $s['status'] === 'available' && $s['start'] != $old['starts_at']);
        ?>
        <h2>Reschedule <?php echo esc_html($old['customer']); ?></h2>
        <p><?php echo esc_html(Schedule::PEOPLE[$old['photographer']] . ' · ' . $old['minutes'] . ' min · ' .
            Schedule::local((int)$old['starts_at'], $diary->zone)->format('M j, Y g:i A (P)') . ' · ' . $diary->zone->getName()); ?></p>
        <form method="get">
            <input type="hidden" name="page" value="bookflow">
            <input type="hidden" name="move" value="<?php echo $id; ?>">
            <label>New date <input type="date" required name="day" value="<?php echo esc_attr($day); ?>"
                min="<?php echo esc_attr($diary->today); ?>" max="<?php echo esc_attr($diary->last); ?>"></label>
            <button class="button">Find times</button>
        </form>
        <?php if (!$free) : ?><p>No other times available. Try another date.</p>
        <?php else : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('bookflow_move_' . $id); ?>
            <input type="hidden" name="action" value="bookflow_move">
            <input type="hidden" name="id" value="<?php echo $id; ?>">
            <input type="hidden" name="previous" value="<?php echo (int)$old['starts_at']; ?>">
            <p><label>Available times for <?php echo esc_html($day); ?> <select required name="start">
            <option value="">Select a time</option>
            <?php foreach ($free as $slot) : ?>
            <option value="<?php echo (int)$slot['start']; ?>"><?php echo esc_html($slot['time'] . ' (' . $slot['offset'] . ')'); ?></option>
            <?php endforeach; ?></select></label></p>
            <?php submit_button('Confirm reschedule'); ?>
        </form>
        <?php endif;
    }
}
