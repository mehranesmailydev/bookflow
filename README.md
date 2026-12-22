# BookFlow

![BookFlow studio booking plugin for WordPress](docs/bookflow-cover.jpg)

**Two visitors pick the same time. Only one gets the booking.** BookFlow checks overlapping sessions and buffer time for each photographer. If the slot goes, the second visitor keeps their details and gets three nearby alternatives.

[Run the demo](#run-the-local-studio) · [Install the plugin](#build-and-install-elsewhere) · [Conflict recovery](docs/recovery.jpg) · [Mobile view](docs/month-boundary.jpg)

## Booking a portrait

The visitor picks a photographer and reviews the time, UTC offset and price on a single booking slip. Staff can move a session in WordPress without losing the original reservation if the new slot fills up. All sample records are fictional.

![BookFlow showing an 11 AM studio portrait with June Ellis, taken and closed times, and a $125 confirmation slip](docs/booking.jpg)

## Run the local studio

On Windows x64, use PowerShell, Python 3.10+ on PATH, curl, tar and the Microsoft Visual C++ x64 runtime. Run this from the repository root.

~~~powershell
powershell -NoProfile -File .\scripts\local.ps1 start
~~~

The launcher verifies pinned archives with SHA-256, creates an isolated database and installs the ZIP through [Plugin_Upgrader](https://developer.wordpress.org/reference/classes/plugin_upgrader/install/). Runtime files stay in the ignored `work/` folder. HTTP uses loopback port 18472 and MariaDB uses 13472.

1. [Book a session](http://127.0.0.1:18472/) with a fictional `@example.test` address. Choose a 30-minute portrait or 60-minute editorial session.
2. Log in to [WordPress](http://127.0.0.1:18472/wp-admin/) as `studio` using `work/admin.txt`. Under **BookFlow → Day list**, choose the booking date. Reschedule, then open **Local mail preview**. Cancellation requires confirmation.
3. Edit **Studio hours** to adjust opening times, closures or durations. The seed includes two photographers, two appointments and a closure.
4. Submit the same slot from two tabs. The second form preserves contact details and suggests nearby times.

Use `status` or `stop` in place of `start`. Restarting preserves data. The demo disables outbound WordPress HTTP and mail, cron and automatic updates. Keep it on loopback.

<details>
<summary>Mobile calendar and conflict recovery</summary>

![December to January day strip at a 360-pixel viewport, with January 1 selected and the booking slip below the times](docs/month-boundary.jpg)

![Focused conflict notice with three nearby times and the visitor's details preserved in the booking slip](docs/recovery.jpg)
</details>

## Build and install elsewhere

Run `python scripts/build.py` to create `dist/bookflow-1.0.1.zip`. Upload it via **Plugins → Add Plugin → Upload Plugin**, activate it, choose a named city under **Settings → General**, and put `[bookflow]` in a Shortcode block. Use a wide page layout for the two-column view. The demo theme and test records stay outside the package.

On a separate local site these optional settings in `wp-config.php` enable BookFlow's staff-only preview.

~~~php
define('WP_ENVIRONMENT_TYPE', 'local');
define('BOOKFLOW_PREVIEW', true);
~~~

Otherwise the plugin uses [wp_mail](https://developer.wordpress.org/reference/functions/wp_mail/). Mail delivery depends on the host. A mail error leaves a successful reservation in place.

## How it works

- The [site time zone](https://developer.wordpress.org/reference/functions/wp_timezone/) resolves each wall time to zero, one or two UTC instants. Sessions use elapsed minutes, 30-minute starts, one window per weekday and a 90-day horizon.
- Versioned [dbDelta tables](https://developer.wordpress.org/plugins/creating-tables-with-plugins/) store UTC seconds, prices and durations. Each transaction [locks the photographer row](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/for-update) and shares a settings lock. Checks include 15 minutes of reset time. Failed moves preserve the original booking and link.
- Public [REST routes](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/) return availability without customer fields. JSON writes check a custom header and request origin. Staff writes require an action nonce and `manage_bookflow`, granted to administrators on activation.
- The cancellation token travels in the URL fragment. An atomic update consumes its stored digest. Links expire after 48 hours or at session start, whichever comes first. Rescheduling rotates the token. Local previews retain the message and link for up to 48 hours.

## Verification

~~~powershell
powershell -NoProfile -File .\scripts\local.ps1 test
python tests/package.py
~~~

Use the default demo schedule. Three PHP processes race WordPress REST requests directly because the local HTTP server is single-threaded. Tests cover overlap, buffers, failed moves, link expiry and replay, then clean up fixtures. Run `php tests/domain.php` for database-free DST checks.

Tested locally on Windows with **WordPress 7.2, PHP 8.4.29 NTS, MariaDB 11.4.14 InnoDB, Python 3.13.1 and Node 22.13.1**. The clean ZIP install, keyboard booking, month boundary at 360 px, 320 px form, conflict recovery, staff changes and cancellation were exercised in Chromium. Sampled contrast minima were 5.32:1 for text and 3.39:1 for control borders. CI runs syntax, package, contrast and integration checks.

Runtime selection follows the [WordPress release archive](https://wordpress.org/download/releases/), [7.2 compatibility matrix](https://make.wordpress.org/hosting/handbook/compatibility/version/7-2/), [PHP support schedule](https://www.php.net/supported-versions.php) and [7.2 REST changes](https://make.wordpress.org/core/2026/11/17/rest-api-changes-in-wordpress-7-2/). The [Plugin Handbook](https://developer.wordpress.org/plugins/) and [component reference](https://developer.wordpress.org/block-editor/reference-guides/components/) informed the native admin controls.

## Scope and credits

Single site, standard mysqli connection, JavaScript required, fixed photographers and USD catalogue. No payments, automated retention policy or public abuse throttling. Deactivation retains reservations. Review data retention, HTTPS, delivery and request limits before hosting. Other themes, database drop-ins, earlier releases, real mail, screen readers and physical phones remain unverified. Accessibility checks cover selected WCAG 2.2 AA criteria.

The [cover](docs/bookflow-cover.jpg) is a generated illustration sized for [GitHub social previews](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/customizing-your-repositorys-social-media-preview). The three interface screenshots show the running WordPress demo.

Code and the original aperture, camera and slip SVGs are GPL-2.0-or-later. [Fraunces](https://fontsource.org/fonts/fraunces) and [Source Sans 3](https://fontsource.org/fonts/source-sans-3) use local Latin variable files from Fontsource 5.3.2 under SIL OFL 1.1. Notices are in `assets/fonts/`. No runtime JavaScript or Composer packages are required.

[Portfolio entry and walkthrough](docs/portfolio.md)
