<?php
namespace BookFlow;
defined('ABSPATH') || exit;
$uid = wp_unique_id('bf-');
$icon = static function (string $name): void {
    $paths = [
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/>',
        'camera' => '<path d="M4 7h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10H2V9a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13" r="4"/>',
        'person' => '<circle cx="12" cy="7" r="4"/><path d="M4 21a8 7 0 0 1 16 0"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
        'left' => '<path d="m15 6-6 6 6 6"/>',
        'right' => '<path d="m9 6 6 6-6 6"/>',
        'arrow' => '<path d="M3 12h17m-6-6 6 6-6 6"/>',
        'morning' => '<path d="M2 17h20M6 21h12M6 17a6 6 0 0 1 12 0M12 3v4M3 8l3 2M21 8l-3 2"/>',
        'sun' => '<circle cx="12" cy="12" r="4.5"/><path d="M12 1v3m0 16v3M1 12h3m16 0h3M4 4l2 2m12 12 2 2M4 20l2-2M18 6l2-2"/>',
        'mail' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    ];
    echo '<svg class="bf-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $paths[$name] . '</svg>';
};
?>
<section class="bf" data-bookflow="<?php echo esc_url(rest_url('bookflow/v1/')); ?>" aria-label="Studio booking">
  <header class="bf-top">
    <div class="bf-brand"><span class="bf-aperture" aria-hidden="true"></span>BookFlow</div>
    <div class="bf-zone"><?php $icon('clock'); ?><span data-zone>Studio time</span></div>
  </header>
  <noscript>Enable JavaScript to see the studio calendar.</noscript>
  <div class="bf-live" role="status" aria-atomic="true" data-live>Loading studio hours…</div>
  <div class="bf-alert" tabindex="-1" hidden data-error>
    <strong data-reason></strong>
    <div data-options></div>
    <button class="bf-link" type="button" data-retry>Reload times</button>
  </div>
  <div class="bf-mobile" data-summary hidden></div>
  <div class="bf-layout" data-layout hidden>
    <div class="bf-diary">
      <h2>Book a session</h2>
      <div class="bf-fields">
        <label>Session type
          <span class="bf-choice"><?php $icon('camera'); ?><select data-session></select><?php $icon('down'); ?></span>
        </label>
        <label>Photographer
          <span class="bf-choice"><?php $icon('person'); ?><select data-person></select><?php $icon('down'); ?></span>
        </label>
      </div>
      <div class="bf-month">
        <h3 data-month></h3>
        <div>
          <button type="button" data-today>Today</button>
          <button type="button" data-prev aria-label="Previous seven days"><?php $icon('left'); ?></button>
          <button type="button" data-next aria-label="Next seven days"><?php $icon('right'); ?></button>
        </div>
      </div>
      <div class="bf-days" data-days role="group" aria-label="Choose a day"></div>
      <div data-times>
        <?php foreach (['Morning' => 'morning', 'Afternoon' => 'sun'] as $label => $glyph) : ?>
        <div class="bf-group" data-group="<?php echo esc_attr($label); ?>">
          <h4 id="<?php echo esc_attr($uid . $glyph); ?>"><?php $icon($glyph); echo esc_html($label); ?></h4>
          <div class="bf-slots" role="group" aria-labelledby="<?php echo esc_attr($uid . $glyph); ?>"></div>
        </div>
        <?php endforeach; ?>
        <p data-empty hidden></p>
      </div>
    </div>
    <div class="bf-paper">
      <form class="bf-slip" data-slip>
        <div class="bf-slip-head"><h3>Booking slip</h3><span aria-hidden="true"></span></div>
        <dl>
          <div><dt>Session</dt><dd data-title></dd></div>
          <div><dt>Photographer</dt><dd data-who></dd></div>
          <div><dt>Date</dt><dd data-date></dd></div>
          <div><dt>Time</dt><dd data-time></dd></div>
        </dl>
        <div class="bf-total">Session fee <strong data-price></strong></div>
        <div class="bf-contact">
          <label>Full name<input data-name type="text" autocomplete="name" maxlength="100" placeholder="Your name" required></label>
          <label>Email address<input data-email type="email" autocomplete="email" maxlength="200" placeholder="you@example.com" required></label>
        </div>
        <button class="bf-primary" type="submit" data-submit disabled>Confirm booking <?php $icon('arrow'); ?></button>
        <p class="bf-note"><?php $icon('mail'); ?><span data-mail></span></p>
      </form>
    </div>
  </div>
  <div class="bf-success" tabindex="-1" data-done hidden>
    <span class="bf-aperture" aria-hidden="true"></span>
    <h2>You're booked</h2>
    <p data-confirmed></p><p data-delivery></p>
    <button type="button" class="bf-link" data-another>Book another session</button>
  </div>
</section>
