<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper is given of a form record visitors read:
 * an article, a post. The site itself says whether somebody who is not signed
 * in finds the record on its page and which fields the page draws; those
 * answers are given whole, as an article is renewed from its own words, and
 * stay marked as words that may be a visitor's. And the other side of it: a
 * field of a record about a person that a run is not given is one it cannot
 * change, as it would replace words it never read.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

/**
 * The fields of a form whose answers a run is given of a record visitors
 * read: those the record's page draws. A classic page has no such list; of
 * its fields the ones that hold a way to reach somebody and a file stay out.
 * Never one for office use only or one that fills a contact. Pure.
 *
 * @param array[]    $rows  form_fields: id, name, type, office_use_only, contact_field
 * @param array|null $drawn the names the page draws, null when it has no list
 * @return array id => name
 */
function ws_keeper_shown_of($rows, $drawn)
{
    $drawn = ($drawn === null) ? null : array_map('mb_strtolower', array_map('strval', $drawn));
    $out = array();

    foreach ((array) $rows as $row) {
        $shown = ($drawn === null)
            ? !preg_match('/e-?mail|phone|address|file/i', (string) $row['type'])
            : in_array(mb_strtolower((string) $row['name']), $drawn, true);

        if ($shown && ((string) $row['name'] !== '') && ((int) $row['office_use_only'] === 0) && ((string) $row['contact_field'] === '')) {
            $out[(int) $row['id']] = (string) $row['name'];
        }
    }

    return $out;
}

/**
 * The same of one record; null when somebody who is not signed in does not
 * find it on a page of its own: not complete, a draft, before or after its
 * dates, for members, or shown to whom it belongs alone. A draft this keeper's
 * duty wrote and nobody touched since is its own words, given whole too, so
 * that it is not put on the site unread.
 *
 * @param int    $form_id forms.id
 * @param string $duty    the duty that asks, a job's node_id (d_<key>), '' for none
 * @return array|null id => name
 */
function ws_keeper_shown_fields($form_id, $duty = '')
{
    $page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "'");

    if ($page_id <= 0) {
        return null;
    }

    $rows = (array) db_items("SELECT id, name, type, office_use_only, contact_field FROM form_fields WHERE page_id = '" . $page_id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    if (((string) $duty !== '') && ws_keeper_own_draft((int) $form_id, (string) $duty)) {
        return array_filter(array_column($rows, 'name', 'id'), 'strlen');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    if ((api_form_record_page($page_id) === null) || !isset(api_form_visible_ids($page_id, array((int) $form_id))[(int) $form_id])) {
        return null;
    }

    return ws_keeper_shown_of($rows, (pg_ap_record_page($page_id) !== null) ? array_column(api_form_frame($page_id)['parts'], 'field') : null);
}

/**
 * A form record visitors read as read_record gives it to a run. Pure.
 *
 * @param array $record as read_record answers it
 * @param array $shown  ws_keeper_shown_fields()
 * @return array
 */
function ws_keeper_shown_record($record, $shown)
{
    $names = array_flip($shown);
    $out = array_intersect_key($record, array_flip(array('tag', 'name', 'status', 'can_now')));
    $out['fields'] = array_intersect_key((array) ($record['fields'] ?? array()), array('complete' => true));

    foreach (array('answers', 'files') as $part) {
        if (is_array($record['fields'][$part] ?? null)) {
            $out['fields'][$part] = array_intersect_key($record['fields'][$part], $names);
        }
    }

    return $out;
}

/**
 * The fields of a change a run is not given: of a record about a person each
 * that is stored and not on its closed list; of a form record each answer and
 * file $shown does not name. What an action takes and the record does not
 * keep, as the amount of a refund, is none. Pure.
 *
 * @param string     $type   kind of change
 * @param array      $fields name => value
 * @param array|null $shown  ws_keeper_shown_fields(), null for a record nobody finds
 * @param array      $types  ws_change_types()
 * @return string[]
 */
function ws_keeper_fields_not_given($type, $fields, $shown, $types)
{
    $given = ws_keeper_customer_kinds()[(string) $type] ?? null;
    $out = array();

    foreach (($given === null) ? array() : (array) $fields as $name => $value) {
        $field = ws_change_field((array) ($types[$type] ?? array()), (string) $name);

        if (in_array((string) $name, $given, true) || ($field && ((string) ($field[3] ?? '') === ''))) {
            continue;
        }

        $parts = is_string($value) ? json_decode($value, true) : $value;

        if (((string) $type === 'form') && in_array((string) $name, array('answers', 'files'), true) && is_array($parts) && $parts) {
            $known = array_map('mb_strtolower', (array) $shown);

            foreach (array_keys($parts) as $part) {
                if (!in_array(mb_strtolower((string) $part), $known, true)) {
                    $out[] = (string) $part;
                }
            }

            continue;
        }

        $out[] = (string) $name;
    }

    return $out;
}

/**
 * The same of a change a run asks for or that stands in ws_ai_changes: a new
 * record replaces nobody's words, so $made says whether one is asked about.
 *
 * @param string $type
 * @param string $action
 * @param int    $id
 * @param array  $fields name => value
 * @param bool   $made   ask of a new record too
 * @param string $duty   the duty that asks (d_<key>)
 * @return string[]
 */
function ws_keeper_change_not_given($type, $action, $id, $fields, $made = false, $duty = '')
{
    if (!isset(ws_keeper_customer_kinds()[(string) $type]) || (((string) $action === 'create') && !$made)) {
        return array();
    }

    $asks = ((string) $type === 'form') && ((int) $id > 0) && array_intersect_key((array) $fields, array('answers' => 1, 'files' => 1));

    return ws_keeper_fields_not_given($type, $fields, $asks ? ws_keeper_shown_fields($id, $duty) : null, ws_change_types());
}
