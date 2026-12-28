<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - review dates set by an assistant's job (the area "Review
 * dates" of the flow box "Complete with an assistant"). A page's or a
 * collection record's next review date is kept by Content review
 * (includes/fn/content_review.php, table content_review); here it is a
 * change of the catalogue (changes.php): kind review_date for a page,
 * record_review_date for a record, one date field. It is written with
 * pg_content_review_save(), the item's person and interval kept, and undone
 * like any field change: the old date goes back, an item that had none
 * loses it again. No kind on a site before the table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The Content review item kind a review date kind writes ('' for another
 * kind). Pure.
 *
 * @param string $type
 * @return string page | record | ''
 */
function ws_assist_rd_kind_of($type)
{
    $kinds = array('review_date' => 'page', 'record_review_date' => 'record');

    return $kinds[(string) $type] ?? '';
}

/**
 * The two kinds of the catalogue (ws_change_types()). Pure but for lang().
 *
 * @return array
 */
function ws_assist_rd_types()
{
    $field = array('review_on' => array('date', 0, lang('Review date'), '__review_on'));

    return array(
        'review_date' => array(
            'label'   => lang('Review date of a page'),
            'area'    => 'pages', 'hint' => 'a page\'s',
            'right'   => '',
            'tag'     => 'page',
            'table'   => 'page',
            'key'     => 'page_id',
            'actions' => array('update'),
            'names'   => array('page_name'),
            'fields'  => $field,
        ),
        // A record of a form used as a collection; another is refused when
        // checked, as the Content review screen lists none.
        'record_review_date' => array(
            'label'   => lang('Review date of a record'),
            'area'    => 'forms',
            'right'   => 'forms',
            'tag'     => 'form',
            'table'   => 'forms',
            'actions' => array('update'),
            'names'   => array('reference_code'),
            'fields'  => $field,
        ),
    );
}

/**
 * The kinds where the site keeps review dates, none before the table.
 *
 * @return array
 */
function ws_assist_rd_types_offered()
{
    if (!function_exists('pg_content_review_ready')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_review.php');
    }

    return pg_content_review_ready() ? ws_assist_rd_types() : array();
}

/**
 * Reads the item's review date into its row (__review_on, '' for none) and
 * its Content review row (__review) for the person and interval kept.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_assist_rd_record($type, $row)
{
    $review = pg_content_review_get(ws_assist_rd_kind_of($type), (int) $row['id']);
    $row['__review'] = is_array($review) ? $review : array();
    $row['__review_on'] = (is_array($review) && ((string) $review['review_on'] !== '')) ? (string) $review['review_on'] : '';

    return $row;
}

/**
 * Why a review date cannot be set, '' when it can: the item must count for
 * Content review (a page outside the Recycle Bin, a collection's record),
 * and the person it keeps must still be allowed to edit it, as
 * pg_content_review_save() refuses the write otherwise.
 *
 * @param string $type
 * @param array  $record ws_change_record() (__review read by ws_assist_rd_record())
 * @param array  $values review_on => Y-m-d or ''
 * @return string
 */
function ws_assist_rd_check($type, $record, $values)
{
    $kind = ws_assist_rd_kind_of($type);
    $facts = pg_content_review_item_facts($kind, (int) $record['id']);
    $review = (isset($record['__review']) && is_array($record['__review'])) ? $record['__review'] : array();
    $person = (int) ($review['user_id'] ?? 0);

    return ws_assist_rd_problem(pg_content_review_item_counts($kind, $facts), $person,
        ($person > 0) ? pg_content_review_user_may_edit($person, $kind, $facts) : true, (string) ($values['review_on'] ?? ''));
}

/**
 * The sentence for the checks of pg_content_review_write_problem(), '' when
 * the date may be written. Pure but for lang().
 *
 * @param bool   $counts    pg_content_review_item_counts()
 * @param int    $person    the item's person, 0 for nobody
 * @param bool   $person_ok whether that person may edit the item
 * @param string $date      Y-m-d or ''
 * @return string
 */
function ws_assist_rd_problem($counts, $person, $person_ok, $date)
{
    switch (pg_content_review_write_problem((bool) $counts, (int) $person, (bool) $person_ok, ((string) $date === '') ? null : (string) $date)) {
        case 'item':
            return lang('This item has no review date: a page in the Recycle Bin, or a record of a form that is not a collection.');

        case 'person':
            return lang('The person of this item on the Content review screen may no longer edit it. Choose another person there first.');

        case 'date':
            return lang('That is not a date.');
    }

    return '';
}

/**
 * Writes the date, the item's person and interval kept.
 *
 * @param string $type
 * @param array  $record
 * @param array  $values
 * @return array ok, error, id
 */
function ws_assist_rd_write($type, $record, $values)
{
    $kind = ws_assist_rd_kind_of($type);
    $review = pg_content_review_get($kind, (int) $record['id']);
    $date = (string) ($values['review_on'] ?? '');
    $problem = pg_content_review_save($kind, (int) $record['id'], is_array($review) ? (int) $review['user_id'] : 0, ($date === '') ? null : $date, is_array($review) ? (int) $review['interval_months'] : 0);

    if ($problem !== '') {
        return array('ok' => false, 'error' => ws_assist_rd_check($type, $record, $values) ?: lang('The review date could not be saved.'), 'id' => (int) $record['id']);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

function ws_change_write_review_date($viewer, $action, $record, $values)
{
    return ws_assist_rd_write('review_date', $record, $values);
}

function ws_change_write_record_review_date($viewer, $action, $record, $values)
{
    return ws_assist_rd_write('record_review_date', $record, $values);
}

/**
 * The drawer's "Review date: <old> → <new>" from a change's fields: the two
 * dates as shown, "(empty)" for none; empty without a date field. Pure but
 * for lang().
 *
 * @param array[] $fields ws_ai_changes.fields
 * @return string[] old, new
 */
function ws_assist_rd_line($fields)
{
    foreach ((array) $fields as $item) {
        if (is_array($item) && ((string) ($item['name'] ?? '') === 'review_on')) {
            return array(ws_assist_rd_date_text((string) ($item['from'] ?? '')), ws_assist_rd_date_text((string) ($item['to'] ?? '')));
        }
    }

    return array();
}

/**
 * A date as the catalogue shows one (ws_change_show()): in the site's date
 * order, "(empty)" for none. Pure but for lang() and the site's setting.
 *
 * @param string $date Y-m-d or ''
 * @return string
 */
function ws_assist_rd_date_text($date)
{
    if ((string) $date === '') {
        return lang('(empty)');
    }

    $day = ws_customer_date_text($date);

    return ($day !== '') ? $day : (string) $date;
}
