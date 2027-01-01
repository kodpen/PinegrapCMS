<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form widget is one component on every page showing it: its change is on
 * the site at once, also on a page the same save does not write. Whatever
 * writes the widget therefore settles the fields of every such page here,
 * or its visitors would be refused for a field they no longer see and lose
 * the answer to a new one.
 *
 * Only the fields: a page's own row and what its form was set to stay.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');

/**
 * The pages showing a widget, of any design: the ones whose layout places
 * it or a component that holds it.
 *
 * @param int|int[] $widget_id several: the pages showing any of them
 * @return array page id => whether the page is in the Recycle Bin
 */
function pg_form_widget_pages($widget_id)
{
    $pages = array();
    $ids = array_filter(array_map('intval', (array) $widget_id), function ($id) { return $id > 0; });

    if (!$ids || !pg_multi_page_design_ready()) {
        return $pages;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');
    $bin = array_flip(array_map('intval', (array) pg_recycle_bin_folder_ids()));

    foreach ((array) db_items("SELECT page.page_id, page.page_folder FROM page INNER JOIN style ON page.page_style = style.style_id
        WHERE " . pg_tree_search_shared_ref_sql(pg_page_tree_sql_expr(), pg_shared_component_holders($ids)) . " ORDER BY page.page_id") as $row) {
        $pages[(int) $row['page_id']] = isset($bin[(int) $row['page_folder']]);
    }

    return $pages;
}

/**
 * The form widgets among the shared components: rows with id, tree_json and
 * the settings as `config`.
 *
 * @return array[]
 */
function pg_form_widget_rows()
{
    $rows = array();

    foreach ((array) db_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE system_region_config LIKE '%custom_form%' ORDER BY id") as $row) {
        $row['config'] = json_decode((string) $row['system_region_config'], true);

        if (is_array($row['config']) && (($row['config']['regionType'] ?? '') === 'custom_form')) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The pages on the site that show any form widget, a form another one's
 * reference field points into before it: the pages whose fields the update
 * completes.
 *
 * @return int[]
 */
function pg_form_widget_site_pages()
{
    $pages = pg_form_widget_pages(array_column(pg_form_widget_rows(), 'id'));
    $plan = pg_cf_reconcile_plan(array_keys($pages, false, true));

    return array_values(array_unique(array_map('intval', $plan['order'])));
}

/**
 * The fields of a page's form that widgets on other pages of the site draw,
 * the ones set to show an existing form.
 *
 * @param int $page_id
 * @return array field name in small letters => true
 */
function pg_form_widget_names_elsewhere($page_id)
{
    $names = array();

    foreach (pg_form_widget_rows() as $row) {
        $form = (int) ($row['config']['form_id'] ?? 0);
        $form = ($form > 0) ? $form : (int) ($row['config']['custom_form_page_id'] ?? 0);

        if (($form !== (int) $page_id) || _pg_cf_widget_owns_page_form($row['config'])
            || !in_array(false, pg_form_widget_pages((int) $row['id']), true)) {
            continue;
        }

        $tree = json_decode((string) $row['tree_json'], true);
        $names += is_array($tree) ? array_fill_keys(array_keys(_pg_cf_controls($tree)), true) : array();
    }

    return $names;
}

/**
 * The pages among these whose content this person may not change now:
 * another person has it open, its folder is not theirs, or it is in the
 * Recycle Bin. Their questions with answers are taken off without asking,
 * and the answers stay.
 *
 * @param array  $pages       pg_form_widget_pages()
 * @param string $session_key the editor's own, as its page lock carries it
 * @param array  $user
 * @return int[]
 */
function pg_form_widget_closed($pages, $session_key, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $closed = array();

    foreach ((array) $pages as $page_id => $in_bin) {
        if ($in_bin || !pg_collab_may_edit_page($session_key, $page_id) || (pg_designer_page_access((int) $page_id, $user) !== 'edit')) {
            $closed[] = (int) $page_id;
        }
    }

    return $closed;
}

/**
 * What the write of a form widget has to know before it: the pages it stands
 * on, the ones closed to this person and the refusal of a write that would
 * take questions with answers off the others.
 *
 * @param int          $widget_id
 * @param string       $tree_json the tree about to be written
 * @param string|false $config    the settings about to be written, false
 *                                when they stay
 * @param array        $request   session_key, form_answers, form_answers_keep
 * @param array        $user
 * @return array array('refusal' => array|null, 'opts' => array for
 *               pg_form_widget_settle(), 'tree' => the stored tree), the
 *               last two null when no form changes, the tree also for a
 *               component that only holds the form widgets
 */
function pg_form_widget_before($widget_id, $tree_json, $config, $request, $user)
{
    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '" . (int) $widget_id . "' LIMIT 1");
    $row = is_array($row) ? $row : array('tree_json' => '', 'system_region_config' => '');
    $is = json_decode(($config === false) ? (string) $row['system_region_config'] : (string) $config, true);

    $tree = json_decode((string) $row['tree_json'], true);
    $form = is_array($is) && (($is['regionType'] ?? '') === 'custom_form');

    // Any other component counts when other forms stand in it from now on.
    if (!$form && (pg_form_component_forms($row['tree_json']) === pg_form_component_forms($tree_json))) {
        return array('refusal' => null, 'opts' => null, 'tree' => null);
    }

    $pages = pg_form_widget_pages($widget_id);
    $closed = pg_form_widget_closed($pages, isset($request['session_key']) ? $request['session_key'] : '', $user);
    $delete = isset($request['form_answers']) ? $request['form_answers'] : null;
    $keep = isset($request['form_answers_keep']) ? $request['form_answers_keep'] : null;

    return array(
        'refusal' => pg_form_answers_refusal(pg_form_answers_widget_losses($widget_id, $tree_json, $config, array_diff(array_keys($pages), $closed)),
            $delete, $keep, pg_schema_has('form_fields', 'rules')),
        'opts' => array('pages' => $pages, 'closed' => $closed, 'delete' => $delete, 'keep' => $keep,
            'options' => $form ? pg_form_widget_options($tree) : array(), 'holder' => !$form),
        'tree' => $form ? $tree : null,
    );
}

/**
 * The form widgets a component's tree places, at any depth, in order.
 *
 * @param string $tree_json
 * @return int[]
 */
function pg_form_component_forms($tree_json)
{
    if (strpos((string) $tree_json, '"sharedId"') === false) {
        return array();
    }

    list(, $rows) = _pg_cf_placed_components(json_decode((string) $tree_json, true));
    $forms = array();

    foreach ($rows as $id => $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (is_array($config) && (($config['regionType'] ?? '') === 'custom_form')) {
            $forms[] = (int) $id;
        }
    }

    sort($forms);

    return $forms;
}

/**
 * The tree sent for a widget with the row ids its stored controls carry.
 * The server writes those ids, for pages the editor has not open too, so a
 * tree sent without them would make a renamed field a new one. Pure.
 *
 * @param array $tree   the tree sent
 * @param array $stored the stored one
 * @return array
 */
function pg_form_widget_carry_ids($tree, $stored)
{
    $held = array();
    $read = function ($node) use (&$read, &$held) {
        if (!is_array($node)) {
            return;
        }

        if (!empty($node['_id']) && !empty($node['props']['_cf']['ids']) && is_array($node['props']['_cf']['ids'])) {
            $held[(string) $node['_id']] = $node['props']['_cf']['ids'];
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            $read($child);
        }
    };
    $read($stored);

    $write = function ($node) use (&$write, $held) {
        if (!is_array($node)) {
            return $node;
        }

        if (!empty($node['_id']) && isset($held[(string) $node['_id']])) {
            $cf = (isset($node['props']['_cf']) && is_array($node['props']['_cf'])) ? $node['props']['_cf'] : array();
            $cf['ids'] = $held[(string) $node['_id']] + ((isset($cf['ids']) && is_array($cf['ids'])) ? $cf['ids'] : array());
            $node['props']['_cf'] = $cf;
        }

        if (isset($node['children']) && is_array($node['children'])) {
            $node['children'] = array_map($write, $node['children']);
        }

        return $node;
    };

    return $held ? $write($tree) : $tree;
}

/**
 * The options of a widget's controls by their element, each with the value
 * and label it has: read before the widget is written, they tell a renamed
 * option from a new one on a form that has not stored the elements yet.
 *
 * @param array $tree
 * @return array element id => array('value', 'label')
 */
function pg_form_widget_options($tree)
{
    $options = array();

    foreach (is_array($tree) ? _pg_cf_controls($tree) : array() as $field) {
        foreach (isset($field['options']) ? (array) $field['options'] : array() as $option) {
            if (!empty($option['key'])) {
                $options[(string) $option['key']] = array('value' => (string) $option['value'], 'label' => (string) $option['label']);
            }
        }
    }

    return $options;
}

/**
 * Whether a widget's new settings change which form its pages have. Pure.
 *
 * @param mixed $was the settings, JSON text
 * @param mixed $is
 * @return bool
 */
function pg_form_widget_form_changes($was, $is)
{
    $form = function ($config) {
        $config = json_decode((string) $config, true);
        $config = is_array($config) ? $config : array();
        $out = array();

        foreach (array('regionType', 'form_source', 'form_id', 'custom_form_page_id') as $key) {
            $out[$key] = (string) (is_scalar($config[$key] ?? '') ? ($config[$key] ?? '') : '');
        }

        return $out;
    };

    return $form($was) !== $form($is);
}

/**
 * Settles the fields of every page showing a form widget that was just
 * written, each from its stored layout. Nothing happens for another widget.
 *
 * @param int   $widget_id
 * @param int   $user_id
 * @param array $opts pages   pg_form_widget_pages(), read here when absent
 *                    closed  pg_form_widget_closed()
 *                    delete  the request's `form_answers`
 *                    keep    the request's `form_answers_keep`
 *                    options pg_form_widget_options() of the tree before
 *                    holder  the component is no form widget, but the forms
 *                            standing in it changed
 *                    skip    pages the caller settles itself
 *                    hold    delete no field at all: one no longer drawn is
 *                            only not required any more
 * @return string[] what the person has to be told, plain text
 */
function pg_form_widget_settle($widget_id, $user_id, $opts = array())
{
    $row = db_item("SELECT system_region_config FROM shared_components WHERE id = '" . (int) $widget_id . "' LIMIT 1");
    $config = is_array($row) ? json_decode((string) $row['system_region_config'], true) : null;

    if ((empty($opts['holder']) && (!is_array($config) || (($config['regionType'] ?? '') !== 'custom_form'))) || !pg_cf_page_form_ready()) {
        return array();
    }

    $pages = array_keys(isset($opts['pages']) ? $opts['pages'] : pg_form_widget_pages($widget_id));
    $plan = pg_cf_reconcile_plan(array_diff($pages, isset($opts['skip']) ? $opts['skip'] : array()));
    $closed = isset($opts['closed']) ? $opts['closed'] : array();
    $deleted = 0;
    $lost = 0;

    foreach (array('order', 'again') as $round) {
        foreach ($plan[$round] as $page_id) {
            $set = array('__fields_only' => true, '__hold_fields' => !empty($opts['hold']));

            // A second writing finds the options under their new texts.
            if (($round === 'order') && !empty($opts['options'])) {
                $set['__options_were'] = $opts['options'];
            }

            if (in_array($page_id, $closed, true)) {
                $set['__keep_answers'] = array_column(pg_form_answers_page_losses($page_id, _pg_cf_page_form_widgets($page_id)), 'field_id');
            } else {
                $set['__delete_answers'] = isset($opts['delete']) ? $opts['delete'] : null;
                $set['__keep_answers'] = isset($opts['keep']) ? $opts['keep'] : null;
            }

            $done = pg_cf_reconcile_page_form($page_id, $user_id, $set);
            $deleted += (int) $done['deleted'];
            $lost += (int) $done['lost_values'];
        }
    }

    $said = pg_form_save_messages();

    return array_values(array_unique(array_merge($lost ? array(pg_form_deleted_message($deleted, $lost)) : array(), $said['warnings'], $said['notes'])));
}

/**
 * Settles the fields of a page just written by something that writes no form
 * itself: a layout put back, an assistant's change, a new page in a design's
 * header and footer. Such a page may show a form for the first time, or one
 * that changed while the page did not show it. Nobody is asked about answers
 * here, so no field is deleted. Nothing happens on a page without a form.
 *
 * @param int $page_id
 * @param int $user_id
 */
function pg_form_page_settle($page_id, $user_id)
{
    if (function_exists('pg_cf_reconcile_page_form')) {
        pg_cf_reconcile_page_form((int) $page_id, (int) $user_id, array('__fields_only' => true, '__hold_fields' => true));
    }
}

/**
 * @param int $deleted fields
 * @param int $lost    answers that went with them
 * @return string
 */
function pg_form_deleted_message($deleted, $lost)
{
    return lang(array(
        'string' => '{var:1} form field{suffix:1} deleted, along with {var:2} submitted value{suffix:2}.',
        'vars' => array((int) $deleted, (int) $lost),
        'suffix' => array(((int) $deleted === 1) ? '' : 's', ((int) $lost === 1) ? '' : 's')));
}

/**
 * What the forms written in this request could not take, and what became of
 * renamed options. Read once: the lists are emptied.
 *
 * @return array array('warnings' => string[], 'notes' => string[])
 */
function pg_form_save_messages()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_folder.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');
    $warnings = array();
    $notes = array();

    foreach (pg_cf_notify_email_refused() as $addresses) {
        $warnings[] = lang(array(
            'string' => 'The notification addresses of a form were not saved: {var:1}. Together they take at most 100 characters.',
            'vars' => array(strip_tags($addresses))));
    }

    $refused = pg_cf_choice_mail_refused();

    if ($refused) {
        $warnings[] = lang(array(
            'string' => 'These addresses for the choices of a form were not saved: {var:1}. Each has to be an e-mail address, and the addresses of one choice take at most 100 characters.',
            'vars' => array(strip_tags(implode(', ', $refused)))));
    }

    foreach (array(pg_form_upload_folder_refused_text(), pg_cf_contact_field_refused_text()) as $text) {
        if ($text !== '') {
            $warnings[] = $text;
        }
    }

    foreach (pg_cf_option_notes() as $note) {
        // Plain text where a message is markup: an option may be "a < b".
        $text = strtr($note['text'], array('<' => '‹', '>' => '›'));

        if ($note['warning']) {
            $warnings[] = $text;
        } else {
            $notes[] = $text;
        }
    }

    foreach (pg_cf_quiz_refused() as $label) {
        $warnings[] = lang(array(
            'string' => 'The right answers of the field "{var:1}" do not fit in 255 characters and were not saved. The answer it had stays; a field that had none is not scored.',
            'vars' => array(strip_tags($label))));
    }

    return array('warnings' => $warnings, 'notes' => $notes);
}
