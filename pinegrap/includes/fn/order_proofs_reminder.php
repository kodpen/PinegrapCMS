<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reminder of a proof that waits for its buyer, and the card "Proofs" of
 * Site Settings, Commerce, that says when and how often it goes.
 *
 *   pg_order_proof_reminders_run()            the general job's pass
 *   pg_order_proof_reminder_fields_html()     the card's fields
 *   pg_order_proof_reminder_settings_check()  what the card posts
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Reminders one run of the general job sends at most: a site with many old
// open proofs is worked off over the next runs.
define('PG_ORDER_PROOF_REMINDERS_A_RUN', 25);

// Rows read at a time while the run looks for buyers it can write to.
define('PG_ORDER_PROOF_REMINDER_BATCH', 200);

/**
 * The two settings with their first value and the largest one taken; each is
 * a config_text row of the same name. Pure.
 *
 * @return array name => first, max
 */
function pg_order_proof_reminder_fields()
{
    return array(
        'order_proof_reminder_days' => array('first' => 3, 'max' => 365),
        'order_proof_reminder_times' => array('first' => 2, 'max' => 10),
    );
}

/**
 * One stored setting: the first value until the card is saved; a saved 0
 * stays 0. Pure.
 *
 * @param string $name   a key of pg_order_proof_reminder_fields()
 * @param string $stored the config_text value, '' for no row
 * @return int
 */
function pg_order_proof_reminder_value($name, $stored)
{
    $field = pg_order_proof_reminder_fields()[$name];

    return (preg_match('/^\d{1,4}$/D', (string) $stored) === 1) ? min((int) $stored, $field['max']) : $field['first'];
}

/**
 * When and how often a buyer is reminded.
 *
 * @return array days, times, on (neither is 0)
 */
function pg_order_proof_reminder_settings()
{
    $days = pg_order_proof_reminder_value('order_proof_reminder_days', pg_config_text('order_proof_reminder_days'));
    $times = pg_order_proof_reminder_value('order_proof_reminder_times', pg_config_text('order_proof_reminder_times'));

    return array('days' => $days, 'times' => $times, 'on' => ($days > 0) && ($times > 0));
}

/* ---------------------------------------------------------------------------
   The general job
   --------------------------------------------------------------------------- */

/**
 * Whether reminders go at this hour: 09:00 to 20:00 site time, so no buyer is
 * written to at night. Pure.
 *
 * @param int $now
 * @return bool
 */
function pg_order_proof_reminder_hour($now)
{
    $hour = (int) date('G', (int) $now);

    return ($hour >= 9) && ($hour < 20);
}

/**
 * The versions a reminder is due for, the oldest first: sent and unanswered,
 * the line still waiting, fewer reminders than set, and the days gone since
 * it was sent or last reminded of.
 *
 * @param int   $now
 * @param array $settings pg_order_proof_reminder_settings()
 * @param int   $after    only versions with a higher id
 * @return array rows id, order_id, order_item_id, reminders
 */
function pg_order_proof_reminders_due($now, array $settings, $after)
{
    return (array) db_items(
        "SELECT order_item_proofs.id, order_item_proofs.order_id, order_item_proofs.order_item_id, order_item_proofs.reminders
        FROM order_item_proofs
        INNER JOIN order_items ON order_items.id = order_item_proofs.order_item_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_item_proofs.id > '" . (int) $after . "')
            AND (order_item_proofs.status = 'sent')
            AND (order_item_proofs.reminders < '" . (int) $settings['times'] . "')
            AND (order_item_proofs.sent_at <= '" . ((int) $now - (int) $settings['days'] * 86400) . "')
            AND (order_item_proofs.reminded_at <= '" . ((int) $now - (int) $settings['days'] * 86400) . "')
            AND " . pg_order_proof_line_waits_sql('order_items') . "
        ORDER BY order_item_proofs.id
        LIMIT " . (int) PG_ORDER_PROOF_REMINDER_BATCH);
}

/**
 * Counts a reminder on its version before the mail goes: of two runs that
 * read the same row one writes it, and an answer or a new version that came
 * in between leaves nothing to count.
 *
 * @param array $proof id, reminders as read
 * @param int   $now
 * @return bool whether this run sends it
 */
function pg_order_proof_reminder_claim(array $proof, $now)
{
    $counted = db_q(
        "UPDATE order_item_proofs
        SET reminders = reminders + 1, reminded_at = ?, updated_at = ?
        WHERE (id = ?) AND (status = 'sent') AND (reminders = ?)",
        array((int) $now, (int) $now, (int) $proof['id'], (int) $proof['reminders']));

    return $counted && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * The general job's pass. Nothing goes while the shop is off, in maintenance,
 * without a key of the site's own to sign the link with, or for an order
 * without an address; such a version is not counted. A mail that could not be
 * handed over is, so it is never sent twice.
 *
 * @param int $now
 * @return int how many reminders went out
 */
function pg_order_proof_reminders_run($now)
{
    $now = (int) $now;

    if (!pg_order_proof_reminder_hour($now) || pg_cron_waits('order_proof_reminder')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    $settings = pg_order_proof_reminder_settings();

    if (!$settings['on'] || !pg_order_proofs_ready()) {
        return 0;
    }

    $sent = 0;
    $claimed = 0;
    $after = 0;

    do {
        $due = pg_order_proof_reminders_due($now, $settings, $after);

        if (!$due) {
            break;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_mail.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

        // No link can be signed, or the site has no sender.
        if ((pg_encryption_key_own() === '') || !defined('EMAIL_ADDRESS') || ((string) EMAIL_ADDRESS === '')) {
            break;
        }

        $addresses = pg_order_mail_addresses(array_column($due, 'order_id'));

        foreach ($due as $proof) {
            $after = (int) $proof['id'];

            if (($addresses[(int) $proof['order_id']] ?? '') === '') {
                continue;
            }

            if (pg_order_proof_reminder_claim($proof, $now)) {
                $claimed++;
                $sent += pg_order_proof_mail_reminder($proof['id']) ? 1 : 0;
            }

            if ($claimed >= PG_ORDER_PROOF_REMINDERS_A_RUN) {
                break;
            }
        }
    } while (($claimed < PG_ORDER_PROOF_REMINDERS_A_RUN) && (count($due) === PG_ORDER_PROOF_REMINDER_BATCH));

    return $sent;
}

/* ---------------------------------------------------------------------------
   The card of Site Settings
   --------------------------------------------------------------------------- */

/**
 * The posted settings checked. A blank box is refused, as it says neither a
 * number nor off. Pure but for lang().
 *
 * @param array $posted
 * @return array errors (field => text), rows (config_text name => value)
 */
function pg_order_proof_reminder_settings_check(array $posted)
{
    $errors = array();
    $rows = array();

    foreach (pg_order_proof_reminder_fields() as $name => $field) {
        $value = is_scalar($posted[$name] ?? null) ? trim((string) $posted[$name]) : '';

        if ((preg_match('/^\d{1,4}$/D', $value) !== 1) || ((int) $value > $field['max'])) {
            $errors[$name] = lang(array('string' => 'Write a whole number from 0 to {var:1}; 0 sends no reminder.', 'vars' => array($field['max'])));
            continue;
        }

        $rows[$name] = (string) (int) $value;
    }

    return array('errors' => $errors, 'rows' => $rows);
}

/**
 * What the folded row of the card says. Pure but for lang().
 *
 * @param array $settings pg_order_proof_reminder_settings()
 * @return string
 */
function pg_order_proof_reminder_line(array $settings)
{
    return $settings['on']
        ? lang(array('string' => 'Reminder after {var:1} day(s), at most {var:2} time(s)', 'vars' => array($settings['days'], $settings['times'])))
        : lang('No reminder is sent');
}

/**
 * The fields of the card "Proofs".
 *
 * @return string HTML
 */
function pg_order_proof_reminder_fields_html()
{
    $settings = pg_order_proof_reminder_settings();
    $field = function ($name, $value, $label, $help) {
        return '
                    <div class="pg-f-xs">
                        <label for="' . $name . '" class="form-label">' . h($label) . '</label>
                        <input type="number" class="form-control" id="' . $name . '" name="' . $name . '" min="0" max="' . pg_order_proof_reminder_fields()[$name]['max'] . '" step="1" value="' . (int) $value . '" aria-describedby="' . $name . '_help"/>
                        <div class="form-text" id="' . $name . '_help">' . h($help) . '</div>
                    </div>';
    };

    return '
                    <input type="hidden" name="order_proof_reminder_card" value="1"/>
                    <div class="col-12 form-text mt-0">' . h(lang('A buyer who has not answered a proof is reminded by e-mail. The reminders stop once they answer, you send a new version or the order is cancelled.')) . '</div>'
        . $field('order_proof_reminder_days', $settings['days'], lang('Days before a reminder'), lang('Counted from the day the proof was sent, then from the last reminder. 0: no reminder.'))
        . $field('order_proof_reminder_times', $settings['times'], lang('Reminders for one proof at most'), lang('Each new version starts again from none. 0: no reminder.'));
}
