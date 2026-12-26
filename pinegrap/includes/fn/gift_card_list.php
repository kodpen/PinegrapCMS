<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The All Gift Cards list (view_gift_cards.php) read from the server a batch
 * at a time: what each column sorts by, the search over what the cells show
 * and the rows, drawn by the function its quick edit draws them with.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_list_edit.php');

/**
 * What each column sorts by. From and Delivery Date are the shown values:
 * a card without a recipient shows neither.
 *
 * @return array column key => SQL
 */
function pg_gift_card_list_sort_sql()
{
    return array(
        'code' => 'gift_cards.code',
        'balance' => 'gift_cards.balance',
        'original_amount' => 'gift_cards.amount',
        'expiration_date' => 'gift_cards.expiration_date',
        // The start of a note is enough to sort by, and keeps whole notes out
        // of the sort and of the next batch's place.
        'notes' => 'LEFT(gift_cards.notes, 100)',
        'from' => "IF(gift_cards.recipient_email_address = '', '', IF(gift_cards.from_name = '', '" . escape(lang('Anonymous')) . "', gift_cards.from_name))",
        'recipient' => 'gift_cards.recipient_email_address',
        'delivery_date' => "IF(gift_cards.recipient_email_address = '', '', CAST(gift_cards.delivery_date AS CHAR))",
        'created' => 'gift_cards.created_timestamp',
        'last_modified' => 'gift_cards.last_modified_timestamp',
    );
}

/** The sort codes of the screen's sort menu, in the order the table shows them. */
function pg_gift_card_list_sort_columns()
{
    return array_map(function ($column) {
        return $column['heading'];
    }, array_intersect_key(pg_gift_card_list_columns(), pg_gift_card_list_sort_sql()));
}

function pg_gift_card_list_sort_default()
{
    return array('sort' => 'last_modified', 'order' => 'desc');
}

/**
 * What the search reads: the cells as they are shown, hidden columns too.
 *
 * @param string $today Y-m-d
 * @param bool   $credit whether a card can be store credit (pg_credit_ready())
 * @return array pg_list_table_source()'s 'search'
 */
function pg_gift_card_list_search($today, $credit)
{
    $expired = "gift_cards.expiration_date <> '0000-00-00' AND gift_cards.expiration_date < '" . escape($today) . "'";
    $sorts = pg_gift_card_list_sort_sql();
    $labels = array(
        array('expr' => 'CASE WHEN ' . $expired . " THEN 'expired' WHEN gift_cards.balance = 0 THEN 'empty' ELSE '' END",
            'labels' => array('expired' => lang('Expired'), 'empty' => lang('No balance'))),
        array('expr' => "IF(gift_cards.recipient_email_address <> '' AND gift_cards.delivery_date = '0000-00-00', 1, 0)", 'labels' => array('1' => lang('Immediate'))),
    );

    if ($credit) {
        $labels[] = array('expr' => 'IF(gift_cards.user_id > 0, 1, 0)', 'labels' => array('1' => lang('Store credit')));
    }

    return array(
        'columns' => array_merge(array(
            // Stored without dashes and shown with them: either is found.
            array('expr' => 'gift_cards.code', 'term' => 'pg_gift_card_list_code_term'),
            pg_commerce_list_amount_search('gift_cards.balance'),
            pg_commerce_list_amount_search('gift_cards.amount'),
            pg_commerce_list_day_search('gift_cards.expiration_date'),
            'gift_cards.notes',
            $sorts['from'],
            'gift_cards.recipient_email_address',
            pg_commerce_list_day_search("IF(gift_cards.recipient_email_address = '', '0000-00-00', gift_cards.delivery_date)"),
            pg_commerce_list_moment_search('gift_cards.created_timestamp'),
            pg_commerce_list_moment_search('gift_cards.last_modified_timestamp'),
            pg_commerce_list_username_sql('gift_cards.created_user_id'),
            pg_commerce_list_username_sql('gift_cards.last_modified_user_id'),
        ), pg_commerce_list_letter_i_search(array('gift_cards.notes', $sorts['from'], 'gift_cards.recipient_email_address'))),
        'labels' => $labels,
    );
}

/**
 * A searched word as a stored code holds it: without its dashes; '' for a
 * word no code can hold.
 *
 * @param mixed $term
 * @return string
 */
function pg_gift_card_list_code_term($term)
{
    return preg_match('/^[\p{L}\p{N}-]+$/u', (string) $term) ? str_replace('-', '', (string) $term) : '';
}

/**
 * The list's source, null for a user who may not open it.
 *
 * @param mixed $user   validate_user()'s answer
 * @param mixed $params none are read
 * @return array|null pg_list_table_source()
 */
function pg_gift_card_list_source($user, $params)
{
    if (!pg_commerce_list_allowed($user)) {
        return null;
    }

    // While the shop moves to another base currency a batch read as the list
    // scrolls is converted before it is shown, as the screen's first is.
    pg_base_move_settle('gift_cards');

    $today = date('Y-m-d');
    $quick_edit = pg_gift_card_edit_columns();
    $columns = pg_commerce_list_specs(pg_gift_card_list_columns(), pg_gift_card_list_sort_columns(), $quick_edit);

    foreach (pg_gift_card_list_sort_sql() as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    $state = pg_list_state('view_gift_cards', pg_gift_card_list_sort_columns(), pg_gift_card_list_sort_default());

    return pg_list_table_source(array(
        'list' => 'view_gift_cards',
        'records' => 'gift_card',
        'columns' => $columns,
        'from' => 'gift_cards',
        'id' => 'gift_cards.id',
        'select' => 'gift_cards.id',
        'search' => pg_gift_card_list_search($today, pg_credit_ready()),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($today, $quick_edit) {
            $rows = array();

            foreach (pg_commerce_list_records($records, pg_gift_card_list_sql(), 'gift_cards.id') as $gift_card) {
                $rows[] = array('id' => (int) $gift_card['id'], 'cells' => pg_gift_card_list_row_cells($gift_card, $today, $quick_edit));
            }

            return $rows;
        },
        'edit' => array('url' => 'view_gift_cards.php', 'columns' => $quick_edit),
    ));
}
