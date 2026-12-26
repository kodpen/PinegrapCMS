<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note a buyer writes with an order (orders.notes): the one text every
 * door stores (the checkout, the API, the Workspace), and the text as the
 * order screen, the papers and the order e-mail draw it.
 *
 * The checkout and the order e-mail also run between an update's new files
 * and its upgrade steps, where the column is not there yet: reading and
 * writing it then fails quietly and the order goes on without its note.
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

// The longest note, in letters.
if (!defined('PG_ORDER_NOTE_MAX')) {
    define('PG_ORDER_NOTE_MAX', 1000);
}

/**
 * A typed note as it is stored: plain text without tags, its line breaks
 * kept, cut at $max letters. Pure.
 *
 * Only what is written as a tag goes: "I <3 it", "< 5 kg", "<me@site.com>"
 * and "<https://…>" are words of the buyer, which strip_tags() would take
 * with everything after them.
 *
 * @param mixed $value
 * @param int   $max the longest text, in letters
 * @return string '' for no note
 */
function pg_order_note_text($value, $max = PG_ORDER_NOTE_MAX)
{
    if (!is_scalar($value)) {
        return '';
    }

    $text = mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8');
    $text = str_replace(array("\r\n", "\r"), "\n", $text);

    $tags = '~<!--[^<>]*-->|<[/!?]?[a-z][a-z0-9-]*(?::[a-z][a-z0-9-]*)?(?:[\s/][^<>]*)?>~i';

    // Taking a tag out may leave another one behind ("<<b>i>").
    for ($pass = 0; $pass < 5; $pass++) {
        $before = $text;
        $text = (string) preg_replace($tags, '', $text);

        if ($text === $before) {
            break;
        }
    }

    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

    return rtrim(mb_substr(trim($text), 0, $max, 'UTF-8'));
}

/**
 * Gives a designed page's note box the limit the note is cut at, so the
 * browser stops the buyer there; a lower limit set in the designer stays.
 *
 * @param array $node the box's tree node
 * @return void
 */
function pg_order_note_box_limit(array &$node)
{
    $limit = PG_ORDER_NOTE_MAX;

    foreach ((array) ($node['props']['_attrs'] ?? array()) as $attribute) {
        if (is_array($attribute) && (strtolower((string) ($attribute['name'] ?? '')) === 'maxlength') && ((int) ($attribute['value'] ?? 0) > 0)) {
            $limit = min($limit, (int) $attribute['value']);
        }
    }

    _pg_member_set_attr($node, 'maxlength', (string) $limit);
}

/**
 * The value to write into orders.notes: NULL for no note.
 *
 * @param mixed $value the note as typed
 * @return string|null
 */
function pg_order_note_stored($value)
{
    $text = pg_order_note_text($value);

    return ($text === '') ? null : $text;
}

/**
 * Keeps the note a buyer sent with the checkout; an empty one clears it.
 *
 * @param int|string $order_id
 * @param mixed      $value the note as typed
 * @return bool false when it could not be written
 */
function pg_order_note_save($order_id, $value)
{
    if ((int) $order_id <= 0) {
        return false;
    }

    return (bool) db_q('UPDATE orders SET notes = ? WHERE id = ?', array(pg_order_note_stored($value), (int) $order_id));
}

/**
 * The note of an order.
 *
 * @param int|string $order_id
 * @return string plain text, '' for none
 */
function pg_order_note($order_id)
{
    $result = db_q('SELECT notes FROM orders WHERE id = ?', array((int) $order_id));
    $row = $result ? mysqli_fetch_row($result) : null;

    return $row ? trim((string) $row[0]) : '';
}

/**
 * The notes of several orders, for a list of them.
 *
 * @param array $order_ids
 * @return array order id => plain text; an order without a note is not there
 */
function pg_order_notes(array $order_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $notes = array();

    if (!$ids) {
        return $notes;
    }

    $result = db_q('SELECT id, notes FROM orders WHERE id IN (' . implode(', ', $ids) . ") AND notes <> ''");

    while ($result && ($row = mysqli_fetch_row($result))) {
        if (trim((string) $row[1]) !== '') {
            $notes[(int) $row[0]] = trim((string) $row[1]);
        }
    }

    return $notes;
}

/**
 * A note as HTML: escaped, each line break drawn as one. Pure.
 *
 * @param mixed $note orders.notes
 * @return string '' for none
 */
function pg_order_note_html($note)
{
    return nl2br(h(trim((string) $note)), false);
}

/**
 * The note as a part of a printed page: a heading and the text, nothing for
 * an order without one.
 *
 * @param mixed  $note    orders.notes
 * @param string $heading the heading's markup, escaped
 * @param string $class   the box's class
 * @return string HTML
 */
function pg_order_note_print_html($note, $heading, $class)
{
    $text = pg_order_note_html($note);

    return ($text === '') ? '' : '<div class="' . h($class) . '">' . $heading . '<div dir="auto">' . $text . '</div></div>';
}

/**
 * The note in the plain-text order e-mail, under a heading as its other
 * parts.
 *
 * @param mixed $note orders.notes
 * @return string '' for none
 */
function pg_order_note_mail_text($note)
{
    $note = trim((string) $note);

    return ($note === '') ? '' : lang('Order note') . ':' . "\n" . '-------------------------' . "\n" . $note . "\n\n";
}

/**
 * The note above an order whose layout does not draw it itself: in the order
 * e-mail, and on the buyer's own order page.
 *
 * @param mixed  $note   orders.notes
 * @param string $layout the layout's source, a widget's tree or a layout file
 * @param string $name   the name the layout draws the note by
 * @param string $heading '' for "Order note"
 * @return string HTML, '' for no note or one the layout draws
 */
function pg_order_note_mail_html($note, $layout, $name, $heading = '')
{
    $text = pg_order_note_html($note);

    if (($text === '') || (strpos((string) $layout, $name) !== false)) {
        return '';
    }

    return '<div style="margin-bottom: 15px; overflow-wrap: anywhere"><strong>' . h(($heading !== '') ? $heading : lang('Order note')) . '</strong><div dir="auto">' . $text . '</div></div>';
}
