<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note the staff keep on an order (orders.staff_note): its reading, its
 * one write, who changed it last, and its card on View Order. The buyer's own
 * note is orders.notes (order_note.php).
 *
 * No buyer reads it: it goes to no page, paper, e-mail, webhook, feed or
 * answer of the storefront API. tests/order_staff_note_test.php holds that.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

// The longest note, in letters.
if (!defined('PG_ORDER_STAFF_NOTE_MAX')) {
    define('PG_ORDER_STAFF_NOTE_MAX', 2000);
}

/**
 * Whether this site has the column; an update adds it with 2026.11.0.
 *
 * @return bool
 */
function pg_order_staff_note_ready()
{
    return pg_schema_has('orders', 'staff_note');
}

/**
 * A typed note as it is stored: plain text by the buyer's note's rules, cut at
 * PG_ORDER_STAFF_NOTE_MAX letters. Pure.
 *
 * @param mixed $value
 * @return string '' for no note
 */
function pg_order_staff_note_text($value)
{
    return pg_order_note_text($value, PG_ORDER_STAFF_NOTE_MAX);
}

/**
 * The staff note of an order.
 *
 * @param int $order_id
 * @return string plain text, '' for none
 */
function pg_order_staff_note($order_id)
{
    return pg_order_staff_note_ready()
        ? (string) db_value("SELECT staff_note FROM orders WHERE id = '" . (int) $order_id . "'")
        : '';
}

/**
 * What a save of the note comes to. Pure.
 *
 * @param string      $stored the note the order has
 * @param string      $text   the note as it would be stored
 * @param string|null $was    the note the person had open, null when nobody
 *                            read one
 * @return string same, conflict or save
 */
function pg_order_staff_note_outcome($stored, $text, $was = null)
{
    if ($text === $stored) {
        return 'same';
    }

    return (($was !== null) && (pg_order_staff_note_text($was) !== $stored)) ? 'conflict' : 'save';
}

/**
 * Writes the note of an order: the change is in the order's audit trail, and
 * the order's last change moves. The right to change the order is the caller's
 * to ask. It lands only on the note that was read, so of two people saving at
 * once the later is told.
 *
 * @param int         $order_id
 * @param mixed       $value the note as typed; an empty one removes it
 * @param string|null $was   the note the person had open; null writes over
 *                           whatever the order has
 * @return array status (saved, same, conflict, missing), stored (the note the
 *               order has now)
 */
function pg_order_staff_note_save($order_id, $value, $was = null)
{
    $order_id = (int) $order_id;
    $before = pg_order_staff_note_ready() ? pg_audit_fetch('orders', $order_id) : array();

    if (!$before) {
        return array('status' => 'missing', 'stored' => '');
    }

    $stored = pg_order_staff_note($order_id);
    $text = pg_order_staff_note_text($value);
    $outcome = pg_order_staff_note_outcome($stored, $text, $was);

    if ($outcome !== 'save') {
        return array('status' => $outcome, 'stored' => $stored);
    }

    db_q("UPDATE orders SET staff_note = ?, " . pg_order_touch_sql() . "
        WHERE (id = ?) AND (BINARY COALESCE(staff_note, '') = BINARY ?)", array(($text === '') ? null : $text, $order_id, $stored));

    if (mysqli_affected_rows(db::$con) !== 1) {
        return array('status' => 'conflict', 'stored' => pg_order_staff_note($order_id));
    }

    pg_audit_record('update', 'orders', $order_id, $before);

    return array('status' => 'saved', 'stored' => $text);
}

/**
 * Adds words under the note an order has. Where both do not fit, the new ones
 * are cut and never the ones that stood there.
 *
 * @param int   $order_id
 * @param mixed $value
 * @return bool whether the order has the words now
 */
function pg_order_staff_note_add($order_id, $value)
{
    $text = pg_order_staff_note_text($value);

    if ($text === '') {
        return false;
    }

    // Somebody else's save in between is read again, and kept.
    for ($try = 0; $try < 3; $try++) {
        $stored = pg_order_staff_note($order_id);
        $saved = pg_order_staff_note_save($order_id, ($stored === '') ? $text : $stored . "\n" . $text, $stored);

        if ($saved['status'] !== 'conflict') {
            return $saved['status'] === 'saved';
        }
    }

    return false;
}

/**
 * Who changed the note last and when, as the audit trail still has it.
 *
 * @param int $order_id
 * @return array|null username ('' for none known), at (unix time)
 */
function pg_order_staff_note_changed($order_id)
{
    if (!pg_audit_ready()) {
        return null;
    }

    $row = db_item("SELECT username, created_at
        FROM audit_log
        WHERE (entity_type = 'order') AND (entity_id = '" . (int) $order_id . "') AND (action <> 'create')
            AND (after_json LIKE '%\"staff\\_note\":%')
        ORDER BY created_at DESC, id DESC
        LIMIT 1");

    return $row ? array('username' => (string) $row['username'], 'at' => (int) $row['created_at']) : null;
}

/**
 * The note's card on View Order, with the form that changes it folded in; an
 * order without a note has the one quiet "Add a note". The card stands inside
 * the screen's own form, so its fields name theirs
 * (pg_order_staff_note_form()). It is not printed with the screen.
 *
 * @param int        $order_id
 * @param string     $note    the note the order has
 * @param array|null $changed pg_order_staff_note_changed()
 * @param array|null $draft   typed, error: a save that was refused, null for none
 * @return string HTML
 */
function pg_order_staff_note_card($order_id, $note, $changed = null, $draft = null)
{
    $empty = (trim((string) $note) === '');
    $typed = $draft ? (string) $draft['typed'] : (string) $note;

    $form = '
        <details class="pg-staff-note-edit"' . ($draft ? ' open' : '') . '>
            <summary class="small pg-link-secondary text-decoration-underline d-inline-block">' . h($empty ? lang('Add a note') : lang('Edit')) . '</summary>
            <div class="mt-3">'
                . ($draft ? '<p class="fg-danger mb-3" role="alert">' . h($draft['error']) . '</p>' : '') . '
                <input type="hidden" name="staff_note_was" form="staff_note_form" value="' . h($note) . '">
                <label class="form-label' . ($empty ? '' : ' visually-hidden') . '" for="staff_note">' . h(lang('Staff note')) . '</label>
                <textarea class="form-control" id="staff_note" name="staff_note" form="staff_note_form" rows="4" maxlength="' . PG_ORDER_STAFF_NOTE_MAX . '" dir="auto" aria-describedby="staff_note_help">' . "\n" . h($typed) . '</textarea>
                <div class="form-text" id="staff_note_help">' . h(lang('Only your team reads it. The customer never sees it.')) . '</div>
                <button type="submit" form="staff_note_form" class="pg-button pg-button-quiet pg-button-sm mt-4">' . h(lang('Save the note')) . '</button>
            </div>
        </details>';

    if ($empty) {
        return '<section class="pg-print-none" id="order_staff_note" aria-label="' . h(lang('Staff note')) . '">' . $form . '
            </section>';
    }

    $line = '';

    if ($changed) {
        $when = get_relative_time(array('timestamp' => $changed['at'], 'format' => 'plain_text'));
        $line = (($changed['username'] === '')
            ? lang('Changed')
            : lang(array('string' => 'Changed by {var:1}', 'vars' => array($changed['username'])))) . ' · ' . $when;
    }

    return '<section class="pg-kind-card pg-tone-blue pg-print-none" id="order_staff_note" aria-labelledby="order_staff_note_title">
            <div class="pg-kind-head">
                <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-sticky"></span></span>
                <h2 class="pg-kind-label mb-0" id="order_staff_note_title">' . h(lang('Staff note')) . '</h2>
            </div>
            <div class="pg-kind-body">
                <div class="text-break" dir="auto">' . pg_order_note_html($note) . '</div>
                ' . (($line !== '') ? '<p class="small fg-2 mt-2 mb-0">' . h($line) . '</p>' : '') . '
                <div class="mt-2">' . $form . '
                </div>
            </div>
        </section>';
}

/**
 * The card as View Order draws it: the order's note, and once what a refused
 * save had typed.
 *
 * @param int    $order_id
 * @param string $note orders.staff_note
 * @return string HTML, '' on a site without the column
 */
function pg_order_staff_note_view($order_id, $note)
{
    if (!pg_order_staff_note_ready()) {
        return '';
    }

    $kept = new liveform('edit_order_staff_note');
    $draft = null;

    if ((int) $kept->get_field_value('order_id') === (int) $order_id) {
        $draft = array(
            'typed' => (string) $kept->get_field_value('staff_note'),
            'error' => lang('Somebody else changed the note while you were writing. Your words are below and not saved yet: put the two together and save again.'),
        );
        $kept->remove_form();
    }

    return pg_order_staff_note_card($order_id, (string) $note, (trim((string) $note) === '') ? null : pg_order_staff_note_changed($order_id), $draft);
}

/**
 * The form the card's fields belong to, drawn outside the screen's own form.
 * Words typed and not saved are asked about before the page is left, the
 * screen's own Save included.
 *
 * @param int $order_id
 * @return string HTML, '' on a site without the column
 */
function pg_order_staff_note_form($order_id)
{
    return !pg_order_staff_note_ready() ? '' : '
        <form id="staff_note_form" method="post" action="edit_order_staff_note.php" autocomplete="off">
            ' . get_token_field() . '
            <input type="hidden" name="order_id" value="' . (int) $order_id . '">
            <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        </form>
        <script>
            (function () {
                var form = document.getElementById("staff_note_form"), sent = false;
                form.addEventListener("submit", function () { sent = true; });
                window.addEventListener("beforeunload", function (event) {
                    var note = form.elements.staff_note;
                    if (!sent && note && (note.value !== form.elements.staff_note_was.value)) {
                        event.preventDefault();
                        event.returnValue = "";
                    }
                });
            })();
        </script>';
}
