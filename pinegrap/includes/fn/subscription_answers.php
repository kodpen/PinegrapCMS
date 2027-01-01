<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product form answers a subscription's next order carries, as the shop
 * reads them: on the subscription's page, in GET /subscriptions/{id}, and in
 * what a correction on one of its orders says when the next order does not
 * take it over. They are read where a renewal reads them, the subscription's
 * own (subscription_line.php) else the first order's line, and are never
 * copied into the history: an erasure and a data copy know line_answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

/**
 * The answers a subscription's next order carries, in the order of the
 * product's form: its own, else those of the first order's line with its
 * files and the answers about a bundle's products, which a renewal copies.
 *
 * @param int|string $id
 * @return array[] order_item_id, quantity_number, part_product_id, part_code,
 *                 part_title, form_field_id, name, label, data, type, file_id,
 *                 file_name, file_given, file_size and file_type
 */
function pg_subscription_answers_rows($id)
{
    $row = db_item("SELECT order_item_id" . (pg_subscription_line_ready() ? ', line_answers' : '') . " FROM subscriptions WHERE id = '" . (int) $id . "'");

    if (!$row) {
        return array();
    }

    $own = pg_subscription_line_answers($row['line_answers'] ?? null);

    if ($own !== null) {
        return pg_subscription_answers_own_rows($own, (int) $row['order_item_id']);
    }

    return (array) db_items("SELECT form_data.order_item_id, form_data.quantity_number, form_data.form_field_id, form_data.data, form_data.type, form_data.file_id,
            " . pg_form_data_name_sql() . " AS name,
            " . pg_form_data_label_sql() . " AS label,
            " . pg_form_data_part_column_sql() . ", part.name AS part_code,
            " . pg_order_part_answer_title_sql('part', pg_form_data_part_ready() && pg_order_part_title_ready()) . " AS part_title,
            files.name AS file_name, files.size AS file_size, files.type AS file_type,
            " . pg_pfu_order_file_given_sql() . " AS file_given
        FROM form_data
        LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
        LEFT JOIN products AS part ON part.id = " . (pg_form_data_part_ready() ? 'form_data.part_product_id' : '0') . "
        WHERE (form_data.order_item_id = '" . (int) $row['order_item_id'] . "') AND (form_data.order_item_id > 0) AND (form_data.form_id = 0)
        ORDER BY " . pg_form_data_part_order_sql() . "form_data.quantity_number, " . pg_pfu_answer_order_sql());
}

/**
 * A subscription's own answers in the shape of pg_subscription_answers_rows(),
 * each with its question of today.
 *
 * @param array[] $answers       pg_subscription_line_answers()
 * @param int     $order_item_id the first order's line
 * @return array[]
 */
function pg_subscription_answers_own_rows(array $answers, $order_item_id)
{
    $labels = $answers
        ? array_column((array) db_items("SELECT id, label FROM form_fields WHERE id IN (" . implode(', ', array_unique(array_map('intval', array_column($answers, 'field_id')))) . ")"), 'label', 'id')
        : array();

    return array_map(function ($answer) use ($labels, $order_item_id) {
        return array(
            'order_item_id'   => (int) $order_item_id,
            'quantity_number' => $answer['unit'],
            'part_product_id' => 0,
            'part_code'       => null,
            'part_title'      => '',
            'form_field_id'   => $answer['field_id'],
            'name'            => $answer['name'],
            'label'           => $labels[$answer['field_id']] ?? null,
            'data'            => $answer['data'],
            'type'            => $answer['type'],
            'file_id'         => 0,
            'file_name'       => null,
            'file_given'      => null,
            'file_size'       => null,
            'file_type'       => null,
        );
    }, $answers);
}

/**
 * Those answers for the subscription's page: a line for each question, under
 * the piece where each has a form of its own and under the product's name
 * where they are about one inside a bundle. A rich text answer is shown as
 * text.
 *
 * @param array[] $rows pg_subscription_answers_rows()
 * @return string HTML, '' for none
 */
function pg_subscription_answers_html(array $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $parts = array();
    $titles = array();

    foreach ($rows as $row) {
        $part = (int) $row['part_product_id'];
        $titles[$part] = ($part > 0) ? pg_order_part_name($row['part_title'], $row['part_code']) : '';
        $question = pg_form_answer_question($row['label'], $row['name']);
        $answer = pg_pfu_order_answer_html($row['file_name'], 'backend', $row['file_given']);

        if ($answer === '') {
            $answer = ((string) $row['type'] === 'html')
                ? nl2br(h(pg_form_rich_answer_text($row['data'])))
                : (string) prepare_form_data_for_output((string) $row['data'], (string) $row['type']);
        }

        if ($answer !== '') {
            $parts[$part][(int) $row['quantity_number']][$question][] = $answer;
        }
    }

    $html = '';

    foreach ($parts as $part => $pieces) {
        $most = max(array_keys($pieces));

        foreach ($pieces as $piece => $questions) {
            $heading = trim($titles[$part] . pg_order_line_answers_piece_text($piece, $most, ' '));
            $html .= ($heading === '') ? '' : '<div class="small fg-secondary">' . h($heading) . '</div>';

            foreach ($questions as $question => $answers) {
                $html .= '<div class="text-break">' . h($question) . ': ' . implode(', ', $answers) . '</div>';
            }
        }
    }

    return $html;
}

/**
 * Whether the answers a subscription holds read otherwise than a correction
 * made on one of its orders. A question it does not ask, or a piece it has no
 * more, says nothing. Pure.
 *
 * @param array[] $now     field_id, name, data and unit of each answer
 * @param int     $piece   the corrected piece
 * @param array   $names   field id => its name
 * @param array   $changes field id => the values it reads now
 * @return bool
 */
function pg_subscription_answers_differ(array $now, $piece, array $names, array $changes)
{
    $plain = function (array $values) {
        $values = array_values(array_diff(array_map('strval', $values), array('')));
        sort($values, SORT_STRING);

        return $values;
    };

    foreach ($changes as $field_id => $values) {
        $name = mb_strtolower(trim((string) ($names[$field_id] ?? '')));
        $by_field = array();
        $by_name = array();

        foreach ($now as $answer) {
            if (max(1, (int) $answer['unit']) !== (int) $piece) {
                continue;
            }

            if ((int) $answer['field_id'] === (int) $field_id) {
                $by_field[] = $answer['data'];
            } elseif (($name !== '') && (mb_strtolower(trim((string) $answer['name'])) === $name)) {
                $by_name[] = $answer['data'];
            }
        }

        $held = $by_field ? $by_field : $by_name;

        if ($held && ($plain($held) !== $plain((array) $values))) {
            return true;
        }
    }

    return false;
}

/**
 * The running subscription whose next orders do not take over a correction of
 * an order line's answers: the line is a renewal's, or the first order's and
 * the subscription has answers of its own.
 *
 * @param int     $order_id
 * @param int     $order_item_id
 * @param int     $piece
 * @param array[] $fields  pg_order_line_answers_fields()
 * @param array   $changes field id => the values it was corrected to
 * @return int its id; 0 for none
 */
function pg_subscription_answers_left($order_id, $order_item_id, $piece, array $fields, array $changes)
{
    if (!$changes || !pg_subscriptions_ready()) {
        return 0;
    }

    $order_id = (int) $order_id;
    $asked = function ($which) {
        return db_item("SELECT s.id, s.order_item_id, s.created_at" . (pg_subscription_line_ready() ? ', s.line_answers' : '') . ",
                COALESCE(oi.recurring_number_of_payments, 0) AS recurring_number_of_payments, oi.recurring_start_date,
                (SELECT COUNT(*) FROM subscription_events AS paid WHERE (paid.subscription_id = s.id) AND (paid.kind = 'renewed')) AS renewed_count
            FROM subscriptions AS s
            LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
            WHERE (s.status IN ('active', 'past_due', 'paused')) AND " . $which . "
            ORDER BY s.id
            LIMIT 1");
    };

    // The line's own subscription by its order too, which has an index:
    // joined by OR with the renewal's, every subscription of the shop is read.
    // A renewal order starts no subscription, so only one of the two is there.
    $row = $asked("(s.order_id = '" . $order_id . "') AND (s.order_item_id = '" . (int) $order_item_id . "')");

    if (!$row) {
        // Read first and named by id: as a subquery of this question it is
        // slower, and so is DISTINCT, which reads by another index.
        $renewed = array_map('intval', (array) db_values("SELECT subscription_id FROM subscription_events WHERE order_id = '" . $order_id . "'"));
        $row = $renewed ? $asked("(s.order_id <> '" . $order_id . "') AND (s.id IN (" . implode(', ', $renewed) . "))") : null;
    }

    if (!$row || (((int) $row['order_item_id'] === (int) $order_item_id) && !isset($row['line_answers']))) {
        return 0;
    }

    if (pg_subscription_renewal_payments_left($row, $row, (int) $row['renewed_count']) === 0) {
        return 0;
    }

    $now = array();

    foreach (pg_subscription_answers_rows($row['id']) as $answer) {
        if (((int) $answer['file_id'] === 0) && ((int) $answer['part_product_id'] === 0)) {
            $now[] = array('field_id' => $answer['form_field_id'], 'name' => $answer['name'], 'data' => $answer['data'], 'unit' => $answer['quantity_number']);
        }
    }

    return pg_subscription_answers_differ($now, $piece, array_column($fields, 'name', 'id'), $changes) ? (int) $row['id'] : 0;
}

/**
 * What the save of such a correction says.
 *
 * @param int|null $id pg_subscription_answers_left()
 * @return string plain text, '' for none
 */
function pg_subscription_answers_left_text($id)
{
    return ((int) $id > 0) ? lang(array(
        'string' => 'This correction holds for this order alone: the next orders of subscription #{var:1} keep the earlier answers. Change them on the subscription\'s page too.',
        'vars'   => array((int) $id),
    )) : '';
}

/**
 * The same for the notice on View Order, with the way to that page.
 *
 * @param int  $id
 * @param bool $open whether the Subscriptions screen opens
 *                   (pg_shop_part_open())
 * @return string HTML, '' for none
 */
function pg_subscription_answers_left_html($id, $open)
{
    if ((int) $id < 1) {
        return '';
    }

    return h(pg_subscription_answers_left_text($id))
        . ($open ? ' <a class="alert-link" href="view_subscriptions.php?id=' . (int) $id . '">' . h(lang('Open the subscription')) . '</a>' : '');
}
