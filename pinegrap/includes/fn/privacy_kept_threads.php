<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submissions an erasure or the form submissions rule keeps because other
 * people answered them on a public page: which they are, what of the person
 * goes from them, and what the erasure screens say about them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by includes/fn/privacy.php where it is needed.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Splits a person's submissions into those that stay, as others wrote under
 * them on a public page that shows them now, and those that go with their
 * thread. A private conversation, a record its page no longer shows and a
 * thread of unpublished answers only do not hold a submission.
 *
 * @param int[]    $form_ids
 * @param int[]    $user_ids the person's accounts
 * @param string[] $actors   the person's Fediverse accounts
 * @return array  kept, gone: form id => comments other people wrote
 */
function pg_privacy_kept_threads(array $form_ids, array $user_ids, array $actors = array())
{
    $split = array('kept' => array(), 'gone' => array_fill_keys(array_map('intval', $form_ids), 0));

    foreach (array_chunk(array_keys($split['gone']), 500) as $chunk) {
        $others = array("(item_type = 'submitted_form')", _pg_privacy_export_in('item_id', $chunk));

        if ($user_ids) {
            $others[] = "NOT (" . _pg_privacy_export_in('created_user_id', $user_ids) . ")";
        }

        if ($actors && pg_schema_has('comments', 'remote_actor')) {
            $others[] = "NOT (" . _pg_privacy_export_in('remote_actor', $actors) . ")";
        }

        $rows = (array) db_items("SELECT item_id, page_id, COUNT(*) AS written, SUM(published = '1') AS shown FROM comments WHERE " . implode(' AND ', $others) . " GROUP BY item_id, page_id ORDER BY item_id, page_id");

        foreach (pg_privacy_kept_threads_split($rows, 'pg_privacy_thread_shown') as $side => $found) {
            foreach ($found as $form_id => $answers) {
                unset($split['gone'][$form_id]);
                $split[$side][$form_id] = $answers;
            }
        }
    }

    return $split;
}

/**
 * The split of the threads read: a submission stays when one of its pages
 * shows a published answer of somebody else to others. Pure but for $shown.
 *
 * @param array[]  $rows  item_id, page_id, written, shown (published)
 * @param callable $shown function (int $page_id, int $form_id): bool
 * @return array  kept, gone: form id => comments other people wrote
 */
function pg_privacy_kept_threads_split(array $rows, $shown)
{
    $written = array();
    $kept = array();

    foreach ($rows as $row) {
        $form_id = (int) $row['item_id'];
        $written[$form_id] = (isset($written[$form_id]) ? $written[$form_id] : 0) + (int) $row['written'];

        if (!isset($kept[$form_id]) && ((int) $row['shown'] > 0) && call_user_func($shown, (int) $row['page_id'], $form_id)) {
            $kept[$form_id] = true;
        }
    }

    return array('kept' => array_intersect_key($written, $kept), 'gone' => array_diff_key($written, $kept));
}

/**
 * Whether a page shows a submission's thread to others now: a public thread
 * (pg_comment_thread_page()) of a record its record view does not answer
 * with 404.
 *
 * @param int $page_id
 * @param int $form_id
 * @return bool
 */
function pg_privacy_thread_shown($page_id, $form_id)
{
    $page = pg_comment_thread_page($page_id);

    return ($page !== null) && $page['public'] && pg_comment_watcher_record_live('submitted_form', pg_comment_record_view_state($page_id, $form_id));
}

/**
 * What a kept submission says in place of the person's words, in the site's
 * language: it stays on the page for everybody.
 *
 * @return array  title, body
 */
function pg_privacy_kept_texts()
{
    return pg_site_lang(function () {
        return array(
            'title' => lang('Text removed'),
            'body'  => lang('This text has been removed. The answers below it stay.'),
        );
    });
}

/**
 * The answers of a kept submission that change, and to what. Pure.
 *
 * A choice from the form's own list (the board, the status) and a link to
 * another record stay, so the submission keeps its place in the lists, as
 * does a date or a number the page shows its records by; a choice tied to
 * the contact goes, and so does a link to a record of the person that goes.
 * The title and the main text get the words of $texts, every other answer,
 * upload included, is emptied. An answer already as it should be is left out.
 *
 * @param array[]  $rows    in field order: id, data, file_id, field_type,
 *                          contact_field, rss_field, wysiwyg, kind, name,
 *                          options (the field's own values)
 * @param string[] $gone    reference codes of the person's records that go
 * @param string[] $shown_by names of the fields the page filters by, lower case
 * @param array    $texts   title, body
 * @return array  form_data id => data
 */
function pg_privacy_kept_answers(array $rows, array $gone, array $shown_by, array $texts)
{
    $title = null;
    $body = null;
    $ranks = array('content' => 3, 'description' => 2);

    foreach ($rows as $row) {
        if (trim((string) $row['data']) === '') {
            continue;
        }

        $is_title = ($row['rss_field'] === 'title');

        if ((($row['field_type'] === 'text box') || ($is_title && ($row['field_type'] === 'text area'))) && in_array($row['kind'], array('', null), true)) {
            $rank = $is_title ? 2 : (((string) $row['contact_field'] === '') ? 1 : 0);

            if (($rank > 0) && (($title === null) || ($rank > $title[1]))) {
                $title = array((int) $row['id'], $rank);
            }
        } elseif ($row['field_type'] === 'text area') {
            $rank = isset($ranks[$row['rss_field']]) ? $ranks[$row['rss_field']] : 1;

            if (($body === null) || ($rank > $body[1])) {
                $body = array((int) $row['id'], $rank);
            }
        }
    }

    $changed = array();
    $written = function ($text, $rich) {
        return $rich ? '<p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>' : $text;
    };

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $data = (string) $row['data'];
        $by = in_array(mb_strtolower(trim((string) $row['name']), 'UTF-8'), $shown_by, true);

        if (($title !== null) && ($id === $title[0])) {
            $new = $written($texts['title'], !empty($row['wysiwyg']));
        } elseif (($body !== null) && ($id === $body[0])) {
            $new = $written($texts['body'], !empty($row['wysiwyg']));
        } elseif (in_array($row['kind'], array('reference', 'product', 'page'), true)) {
            $new = in_array(trim($data), $gone, true) ? '' : $data;
        } elseif (in_array($row['field_type'], array('pick list', 'radio button', 'check box'), true)) {
            $new = (((string) $row['contact_field'] === '') && in_array($data, (array) $row['options'], true)) ? $data : '';
        } elseif ($by && (in_array($row['field_type'], array('date', 'date and time', 'time'), true) || ($row['kind'] === 'number'))) {
            $new = $data;
        } elseif ($by && ($row['field_type'] === 'text box') && (trim($data) !== '')) {
            $new = $texts['title'];
        } else {
            $new = '';
        }

        if (($new !== $data) || ((int) $row['file_id'] > 0)) {
            $changed[$id] = $new;
        }
    }

    return $changed;
}

/**
 * The names of the fields the record views filter a form's records by, lower
 * case: without its value there the record would leave its page.
 *
 * @param int $form_page_id
 * @return string[]
 */
function pg_privacy_kept_shown_by($form_page_id)
{
    static $names = array();

    $form_page_id = (int) $form_page_id;

    if (!isset($names[$form_page_id])) {
        $names[$form_page_id] = array();

        foreach (pg_privacy_record_pages($form_page_id) as $page) {
            $widget = pg_sw_page_widget($page['page_id'], 'form_item_view');

            foreach ($widget ? pg_sw_record_view_filters($widget['cfg']) : array() as $filter) {
                $names[$form_page_id][] = mb_strtolower(trim((string) ($filter['field'] ?? '')), 'UTF-8');
            }
        }

        $names[$form_page_id] = array_values(array_unique($names[$form_page_id]));
    }

    return $names[$form_page_id];
}

/**
 * The pages that show a form's records under an address of their own.
 *
 * @param int $form_page_id
 * @return array[] page_id, page_name
 */
function pg_privacy_record_pages($form_page_id)
{
    static $pages = array();

    $form_page_id = (int) $form_page_id;

    if (!isset($pages[$form_page_id])) {
        $designed = pg_sw_widget_pages('form_item_view', function ($cfg) use ($form_page_id) {
            return pg_sw_record_view_form_page_id($cfg) === $form_page_id;
        });
        $classic = db_items(
            "SELECT DISTINCT page.page_id, page.page_name
            FROM page
            LEFT JOIN form_item_view_pages ON form_item_view_pages.page_id = page.page_id
            LEFT JOIN form_list_view_pages ON form_list_view_pages.page_id = page.page_id
            WHERE (form_item_view_pages.custom_form_page_id = '" . $form_page_id . "') OR (form_list_view_pages.custom_form_page_id = '" . $form_page_id . "')");
        $pages[$form_page_id] = array_merge((array) $designed, (array) $classic);
    }

    return $pages[$form_page_id];
}

/**
 * The changes a kept submission still owes (pg_privacy_kept_answers()).
 *
 * @param int      $form_id
 * @param string[] $gone    reference codes of the person's records that go
 * @return array  form_data id => data
 */
function pg_privacy_kept_changes($form_id, array $gone = array())
{
    $form_id = (int) $form_id;
    $page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . $form_id . "'");
    $rows = (array) db_items(
        "SELECT
            form_data.id, form_data.data, form_data.file_id, form_data.form_field_id,
            form_fields.name, form_fields.type AS field_type, form_fields.contact_field, form_fields.rss_field, form_fields.wysiwyg,
            " . (pg_coll_ready() ? 'form_fields.collection_kind' : "''") . " AS kind,
            " . (pg_schema_has('form_fields', 'rules') ? 'form_fields.rules' : "''") . " AS rules
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . $form_id . "'
        ORDER BY form_fields.sort_order, form_data.id");
    $options = array();

    foreach ($rows as $key => $row) {
        $field_id = (int) $row['form_field_id'];

        if (!isset($options[$field_id])) {
            $options[$field_id] = in_array($row['field_type'], array('pick list', 'radio button', 'check box'), true)
                ? array_merge((array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . $field_id . "'"),
                    array_map('strval', array_keys(pg_cf_option_earlier(array('type' => $row['field_type'], 'rules' => (string) $row['rules']))))) : array();
        }

        $rows[$key]['options'] = $options[$field_id];
    }

    return pg_privacy_kept_answers($rows, $gone, pg_privacy_kept_shown_by($page_id), pg_privacy_kept_texts());
}

/**
 * Whether something of the sender is still in a kept submission. The form
 * submissions rule finds one by its age at every pass, and leaves it alone
 * once nothing is.
 *
 * @param int   $form_id
 * @param array $fields the kept_forms entry's columns
 * @return bool
 */
function pg_privacy_kept_owes($form_id, array $fields)
{
    $row = db_item("SELECT * FROM forms WHERE id = '" . (int) $form_id . "'");

    foreach (is_array($row) ? array_intersect_key($row, $fields) : array() as $column => $value) {
        if ((string) $value !== (string) $fields[$column]) {
            return true;
        }
    }

    return (bool) pg_privacy_kept_changes($form_id);
}

/**
 * Replaces what a kept submission holds of its sender: its answers, then the
 * columns of $fields. The time it was changed is written too, so the search
 * index and the Fediverse read it again.
 *
 * @param int[]  $form_ids
 * @param array  $fields   the kept_forms entry's columns
 * @param int[]  $user_ids the person's accounts
 * @param int[]  $gone_ids the person's submissions that go
 */
function pg_privacy_kept_replace(array $form_ids, array $fields, array $user_ids, array $gone_ids)
{
    $where = _pg_privacy_export_in('id', $gone_ids);
    $gone = ($where !== '') ? array_map('strval', (array) db_values("SELECT reference_code FROM forms WHERE " . $where)) : array();

    foreach ($form_ids as $form_id) {
        $form_id = (int) $form_id;

        foreach (pg_privacy_kept_changes($form_id, $gone) as $id => $data) {
            db("UPDATE form_data SET data = '" . e($data) . "', file_id = 0 WHERE id = '" . (int) $id . "'");
        }

        $by_person = _pg_privacy_export_in('last_modified_user_id', $user_ids);

        db("UPDATE forms SET " . (($by_person !== '') ? "last_modified_user_id = IF(" . $by_person . ", 0, last_modified_user_id), " : '')
            . pg_privacy_erase_set($fields, '', '') . ", last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = '" . $form_id . "'");
    }
}

/**
 * Words of a submission by which a page listing it is known in the search
 * index: its text answers' first words, long enough to name nothing else.
 * Pure.
 *
 * @param string[] $texts
 * @return string[]
 */
function pg_privacy_search_words(array $texts)
{
    $words = array();

    foreach ($texts as $text) {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $text)), ENT_QUOTES, 'UTF-8');
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 40, 'UTF-8');

        if (mb_strlen($text, 'UTF-8') >= 12) {
            $words[$text] = $text;
        }
    }

    return array_values($words);
}

/**
 * Takes a submission's texts out of the search index. The row of one that
 * goes is deleted. The row of one that stays keeps standing without them, at
 * the address without its old name, and so does the row of a page that lists
 * it; their time is put back, so the next hourly run reads them again.
 *
 * @param array  $row   forms row: id, page_id, reference_code, address_name
 * @param bool   $stays
 */
function pg_privacy_forget_search(array $row, $stays)
{
    foreach (pg_privacy_record_pages((int) $row['page_id']) as $page) {
        $plain = pg_sw_search_index_record_url($page['page_name'], $row['reference_code'], '', false);
        $named = pg_sw_search_index_record_url($page['page_name'], $row['reference_code'], $row['address_name'], true);

        if (!$stays) {
            db("DELETE FROM search_items WHERE url IN ('" . e($plain) . "', '" . e($named) . "')");
            continue;
        }

        if ($named !== $plain) {
            db("DELETE FROM search_items WHERE url = '" . e($plain) . "'");
            db("UPDATE search_items SET url = '" . e($plain) . "' WHERE url = '" . e($named) . "'");
        }

        db("UPDATE search_items SET title = '" . e(pg_privacy_kept_texts()['title']) . "', content = '', description = '', timestamp = 0 WHERE url = '" . e($plain) . "'");
    }

    // Typed answers only: a choice of the form's list is in many places.
    $typed = (array) db_values(
        "SELECT form_data.data
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.form_id = '" . (int) $row['id'] . "') AND (form_data.data <> '') AND (form_fields.type IN ('text box', 'text area'))");

    foreach (pg_privacy_search_words($typed) as $words) {
        db("UPDATE search_items SET content = '', timestamp = 0 WHERE content LIKE '%" . e(escape_like($words)) . "%'");
    }
}

/**
 * Takes away the copies the site itself keeps of submissions' texts: in the
 * search index, in the translation store, and the Fediverse posts made of
 * them, sent or waiting. Run while the forms and form_data rows still hold
 * them.
 *
 * @param int[] $form_ids
 * @param bool  $stay     whether the submissions stay with other people's
 *                        answers
 */
function pg_privacy_forget_copies(array $form_ids, $stay)
{
    $where = _pg_privacy_export_in('id', _pg_privacy_export_ids($form_ids));

    if ($where === '') {
        return;
    }

    $fediverse = pg_schema_has('ap_outbox', 'activity_id') && (pg_config_text('ap_settings') !== '');
    $site = array();

    if ($fediverse) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
        $site = pg_ap_site();
    }

    foreach ((array) db_items("SELECT id, page_id, reference_code, address_name FROM forms WHERE " . $where) as $row) {
        pg_privacy_forget_search($row, $stay);
        pg_privacy_forget_translations((int) $row['page_id'], (int) $row['id']);

        // The log row stays without its text: the next sweep reads from it
        // that the post is known and sends the followers its new text or
        // its withdrawal. A copy waiting to go out does not go.
        if ($fediverse) {
            $object = e(escape_like(pg_ap_object_id($site, 'r', (int) $row['id'])));

            db("DELETE FROM ap_outbox WHERE (inbox <> '') AND (activity_id LIKE '" . $object . "#%') AND (activity_id NOT LIKE '" . $object . "#delete-%')");
            db("UPDATE ap_outbox SET body = '' WHERE (inbox = '') AND (activity_id LIKE '" . $object . "#%') AND (activity_id NOT LIKE '" . $object . "#delete-%')");
        }
    }

    if ($fediverse) {
        pg_ap_heard('form.submission.updated');
    }
}

/**
 * Takes a record's texts out of the translation store: where they are used
 * (the fields r<record>:<field> of its form's records), then the strings
 * nothing else uses, with their translations.
 *
 * @param int $form_page_id
 * @param int $form_id
 */
function pg_privacy_forget_translations($form_page_id, $form_id)
{
    if (!pg_schema_has('translation_uses', 'prev_string_id')) {
        return;
    }

    $uses = "(owner_type = 'form_records') AND (owner_id = '" . (int) $form_page_id . "') AND (field LIKE 'r" . (int) $form_id . ":%')";
    $ids = array();

    foreach ((array) db_items("SELECT string_id, prev_string_id FROM translation_uses WHERE " . $uses) as $row) {
        $ids[] = (int) $row['string_id'];
        $ids[] = (int) $row['prev_string_id'];
    }

    $ids = _pg_privacy_export_ids($ids);

    if (!$ids) {
        return;
    }

    db("DELETE FROM translation_uses WHERE " . $uses);

    $in_use = array_map('intval', (array) db_values("SELECT DISTINCT string_id FROM translation_uses WHERE " . _pg_privacy_export_in('string_id', $ids)));
    $free = array_values(array_diff($ids, $in_use));

    if ($free) {
        db("DELETE FROM translations WHERE " . _pg_privacy_export_in('string_id', $free));
        db("DELETE FROM translation_strings WHERE " . _pg_privacy_export_in('id', $free));
        db("UPDATE translation_uses SET prev_string_id = 0 WHERE " . _pg_privacy_export_in('prev_string_id', $free));
    }
}

/**
 * What the erasure screens say about the person's threads, before and after:
 * what stays with other people's answers and which answers go. Pure but for
 * lang().
 *
 * @param array $threads kept, gone: form id => comments other people wrote
 * @return array  kept, gone: a sentence, '' for none
 */
function pg_privacy_thread_notes(array $threads)
{
    $kept = isset($threads['kept']) ? $threads['kept'] : array();
    $gone = array_filter(isset($threads['gone']) ? $threads['gone'] : array());
    $vars = function (array $side) {
        return array(pg_format_number(count($side), 0), pg_format_number(array_sum($side), 0));
    };

    return array(
        'kept' => !$kept ? '' : lang(array(
            'string' => 'Submissions other people answered on a public page: {var:1}. They stay in their place, without the person\'s name, texts and files. Answers of other people that stay with them: {var:2}.',
            'vars' => $vars($kept))),
        'gone' => !$gone ? '' : lang(array(
            'string' => 'Submissions deleted with answers of other people that no public page shows: {var:1}. Answers deleted with them: {var:2}.',
            'vars' => $vars($gone))),
    );
}

/**
 * The person's bookings still to come, which the erasure cancels, read
 * before it does.
 *
 * @param array $scope pg_privacy_erase_scope()
 * @param int   $now
 * @return array[] id, start_at, service, staff, deposit
 *                 (pg_privacy_erase_booking_deposit())
 */
function pg_privacy_erase_coming_bookings(array $scope, $now)
{
    if (!pg_schema_has('bookings', 'slot_at')) {
        return array();
    }

    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['bookings']['find'], $scope, 'bookings');

    if ($where === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $staff = pg_booking_agenda_staff();
    $services = array_column((array) db_items("SELECT id, name FROM booking_services"), 'name', 'id');
    $out = array();
    $rows = (array) db_items("SELECT id, start_at, service_id, staff_id, status" . (pg_booking_deposit_ready() ? ', order_id, paid_at' : '') . "
        FROM bookings WHERE (" . $where . ") AND " . pg_booking_erase_cancel_where($now) . " ORDER BY start_at, id");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');

    foreach (pg_booking_deposit_rows($rows) as $row) {
        $out[] = array(
            'id'       => (int) $row['id'],
            'start_at' => (int) $row['start_at'],
            'service'  => (string) ($services[$row['service_id']] ?? ''),
            'staff'    => (string) pg_booking_agenda_staff_label($staff, (int) $row['staff_id']),
            'deposit'  => pg_privacy_erase_booking_deposit($row),
        );
    }

    return $out;
}

/**
 * The deposit of a booking the erasure cancels, when the site still holds
 * some of its money. Pure.
 *
 * @param array $row bookings row as pg_booking_deposit_rows() returns it
 * @return array order_id and text, array() when nothing is held
 */
function pg_privacy_erase_booking_deposit(array $row)
{
    $view = pg_booking_deposit_view($row);
    $held = in_array($view['state'], array('paid', 'refund', 'partly'), true)
        || (($view['state'] === 'cancelled') && ((int) ($view['back']['paid'] ?? 0) > (int) ($view['back']['back'] ?? 0)));

    return !$held ? array() : array(
        'order_id' => $view['order_id'],
        'text'     => pg_booking_deposit_words($view) . (($view['order_number'] !== '') ? ' · #' . $view['order_number'] : ''),
    );
}

/**
 * The person's bookings the erasure leaves as they are though something is
 * still open: one under way, and a request whose deposit waits to go back.
 * Read before the erasure writes.
 *
 * @param array $scope pg_privacy_erase_scope()
 * @param int   $now
 * @return array[] as pg_privacy_coming()
 */
function pg_privacy_coming_bookings(array $scope, $now)
{
    $where = pg_schema_has('bookings', 'slot_at') ? pg_privacy_erase_where(pg_privacy_erase_tables()['bookings']['find'], $scope, 'bookings') : '';

    if ($where === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');

    $deposits = pg_booking_deposit_ready();
    $rows = (array) db_items("SELECT id, service_id, start_at, end_at, slot_at, status" . ($deposits ? ', order_id, paid_at' : '') . "
        FROM bookings WHERE (" . $where . ") AND ((status = 'confirmed' AND start_at <= '" . (int) $now . "' AND end_at > '" . (int) $now . "')"
        . ($deposits ? " OR (status = 'requested' AND slot_at IS NULL AND order_id > 0 AND paid_at > 0)" : '') . ") ORDER BY start_at, id");

    return !$rows ? array() : pg_privacy_coming_bookings_of(pg_booking_deposit_rows($rows), array_column((array) db_items("SELECT id, name FROM booking_services"), 'name', 'id'), $now);
}

/**
 * The rows of pg_privacy_coming_bookings(). Pure.
 *
 * @param array[] $rows     bookings rows as pg_booking_deposit_rows() returns them
 * @param array   $services service id => name
 * @param int     $now
 * @return array[]
 */
function pg_privacy_coming_bookings_of(array $rows, array $services, $now)
{
    $coming = array();

    foreach ($rows as $row) {
        if (($row['slot_at'] === null) && (pg_booking_deposit_view($row)['state'] === 'refund')) {
            $kind = 'bookings_refund';
        } elseif (($row['status'] === 'confirmed') && ((int) $row['start_at'] <= $now) && ((int) $row['end_at'] > $now)) {
            $kind = 'bookings_now';
        } else {
            continue;
        }

        $coming[] = array('kind' => $kind, 'text' => implode(' · ', array_filter(array(pg_booking_agenda_time($row['start_at'], true), (string) ($services[$row['service_id']] ?? '')), 'strlen')),
            'count' => 1, 'url' => 'edit_booking.php?id=' . (int) $row['id']);
    }

    return $coming;
}

/**
 * What the erasure does with the deposits of the bookings it cancels.
 *
 * @return string
 */
function pg_privacy_erase_deposit_words()
{
    return lang('The deposits paid for these bookings are not given back by the erasure. Refund what is owed from the order before the erasure: afterwards the order no longer says whose money it is.');
}

/**
 * The erasure screen's card of the bookings it cancels.
 *
 * @param array[] $bookings pg_privacy_erase_coming_bookings()
 * @param bool    $done     whether the erasure has run
 * @return string  '' for none
 */
function pg_privacy_erase_bookings_card(array $bookings, $done)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    if (!$bookings) {
        return '';
    }

    $rows = '';
    $words = lang('Their times open again for others. The person gets no e-mail about it; the staff is told in the notifications.');

    if (array_filter(array_column($bookings, 'deposit'))) {
        $words .= ' ' . pg_privacy_erase_deposit_words();
    }

    foreach ($bookings as $booking) {
        $deposit = empty($booking['deposit']) ? '' : '<div class="pg-text-meta"><a href="view_order.php?id=' . (int) $booking['deposit']['order_id'] . '" class="pg-link-body-emphasis">' . h($booking['deposit']['text']) . '</a></div>';
        $rows .= '
                            <tr>
                                <td><a href="edit_booking.php?id=' . (int) $booking['id'] . '" class="pg-link-body-emphasis">' . h(pg_booking_agenda_time($booking['start_at'], true)) . '</a></td>
                                <td class="text-break">' . h($booking['service']) . '<div class="pg-text-meta">' . h($booking['staff']) . '</div>' . $deposit . '</td>
                            </tr>';
    }

    return '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h($done ? lang('Coming bookings cancelled') : lang('Coming bookings that will be cancelled')) . '</span>
                    <span class="pg-text-meta">' . pg_format_number(count($bookings), 0) . '</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Time')) . '</th>
                                <th>' . h((lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>
                <div class="card-body pg-text-meta">' . h($words) . '</div>
            </div>';
}
