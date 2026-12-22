<?php
declare(strict_types=1);

namespace BookFlow;

final class Mail
{
    public static function preview(): bool
    {
        return wp_get_environment_type() === 'local' && defined('BOOKFLOW_PREVIEW') && BOOKFLOW_PREVIEW === true;
    }

    public static function send(array $item): bool
    {
        $zone = $item['zone'];
        $format = static fn($time) => Schedule::local($time, $zone)->format('D, M j, Y · g:i A (P)');
        $subject = $item['moved'] ? 'Your studio session has moved' : 'Your studio session is booked';
        $url = add_query_arg('bookflow_cancel', '1', home_url('/')) . '#key=' . $item['token'];
        $body = Schedule::SESSIONS[$item['session']]['title'] . ' with ' . Schedule::PEOPLE[$item['person']]
            . "\n" . $format($item['start']) . ' ' . $zone->getName() . ' · ' . $item['minutes'] . " min\n\n"
            . "To cancel, open the link and confirm by " . $format($item['expires']) . ":\n" . $url;
        if (self::preview()) {
            return set_transient('bookflow_preview_' . $item['id'], compact('subject', 'body', 'url'), 48 * HOUR_IN_SECONDS);
        }
        return wp_mail($item['email'], $subject, $body);
    }

    // Mail failures must not turn a committed reservation into a retry.
    public static function deliver(array $item): bool
    {
        try {
            return self::send($item);
        } catch (\Throwable) {
            return false;
        }
    }
}
