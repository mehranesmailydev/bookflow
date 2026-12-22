<?php
declare(strict_types=1);

namespace BookFlow;

use InvalidArgumentException;
use WP_REST_Request as Request;
use WP_REST_Response as Response;

final class Api
{
    public static function register(): void
    {
        foreach (['availability' => 'GET', 'book' => 'POST', 'cancel' => 'POST'] as $name => $method) {
            register_rest_route('bookflow/v1', '/' . $name, [
                'methods' => $method,
                'permission_callback' => $method === 'GET' ? '__return_true' : [self::class, 'allowWrite'],
                'callback' => static fn(Request $request) => self::handle($name, $request),
            ]);
        }
    }

    // Public, stateless operations. Never rely on the current WP user or cookies.
    public static function allowWrite(Request $request): bool
    {
        $origin = $request->get_header('origin');
        $site = wp_parse_url(home_url('/'));
        $expected = $site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '');
        return $request->is_json_content_type() && $request->get_header('x-bookflow') === '1'
            && (!$origin || hash_equals($expected, $origin));
    }

    private static function respond(array $data, int $status = 200): Response
    {
        return new Response($data, $status, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    private static function handle(string $route, Request $request): Response
    {
        try {
            $db = new Database();
            if ($route === 'cancel') {
                $token = $request->get_json_params()['token'] ?? null;
                if (!is_string($token) || !$db->cancel($token, time())) {
                    return self::respond(['message' => 'This link has expired or was already used. Please contact the studio.'], 410);
                }
                return self::respond(['message' => 'Your session has been cancelled.']);
            }
            $diary = new Diary($db);
            if ($route === 'availability') {
                $params = $request->get_query_params();
                $person = filter_var($params['person'] ?? 1, FILTER_VALIDATE_INT);
                $session = $params['session'] ?? 'portrait';
                $first = $params['first'] ?? $diary->today;
                if (!$person || !is_string($session) || !is_string($first)) {
                    throw new InvalidArgumentException('Check your selection.');
                }
                $days = $diary->days($first, $person, $session);
                return self::respond([
                    'today' => $diary->today, 'last' => $diary->last, 'zone' => $diary->zone->getName(),
                    'people' => Schedule::PEOPLE, 'sessions' => Schedule::SESSIONS,
                    'minutes' => $db->rules()['minutes'], 'days' => $days, 'preview' => Mail::preview(),
                ]);
            }
            $input = $request->get_json_params();
            foreach (['session', 'name', 'email', 'offset'] as $key) {
                if (!is_string($input[$key] ?? null)) {
                    throw new InvalidArgumentException('Check your booking details.');
                }
            }
            foreach (['person', 'start', 'minutes'] as $key) {
                if (!is_int($input[$key] ?? null)) {
                    throw new InvalidArgumentException('Choose a session, photographer and time.');
                }
            }
            $name = sanitize_text_field($input['name']);
            if ($name !== trim($input['name'])) {
                throw new InvalidArgumentException('Use plain text for your name.');
            }
            $item = $diary->reserve($input['person'], $input['session'], $input['start'], $input['minutes'],
                $input['offset'], $name, trim($input['email']));
            return self::respond(['sent' => Mail::deliver($item), 'preview' => Mail::preview()], 201);
        } catch (Conflict) {
            $choices = $diary->nearest($input['start'], $input['person'], $input['session']);
            return self::respond(['message' => 'This time is no longer available. Your details are saved here.',
                'choices' => $choices], 409);
        } catch (InvalidArgumentException $e) {
            return self::respond(['message' => $e->getMessage()], 400);
        } catch (\Throwable) {
            return self::respond(['message' => 'The studio calendar is unavailable. Please try again later.'], 503);
        }
    }
}
