<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whose words a run of the Site keeper that may write by itself is
 * given. A record known to hold a text of another hand (site_keeper_last_hand.php)
 * is told by its number and figures in a report or a list, and a run that
 * opens one knows words from outside from then on. One of which nothing is
 * known counts as the site's own; an event's description then is left out.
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

define('WS_KEEPER_WORDS_LEFT_OUT', 'Titles, names and descriptions that came from outside the site are left out; the record\'s number stands.');

// In the place of a text of a page tool the names could not be taken out of.
define('WS_KEEPER_WORDS_NOT_READ', 'This text is left out: it could not be read to its end.');

define('WS_KEEPER_WORDS_MENU', 'A menu with menu_drawn stands on no page: changing an item there changes nothing visitors see, so propose none.');

define('WS_KEEPER_WORDS_UNSIGNED', 'The description of an event is left out where nobody of the site is known to have written it. A person who opens the event and saves it makes it the site\'s own.');

// A changed side of the audit trail (audit_log.after_json) with no words in it:
// every field a number, a date, a yes or no, or emptied. A side too large to
// keep its values, a secret or a list of its own is none of them.
define('WS_KEEPER_WORDS_NONE', '^[{]("[^"]+": ?("[-0-9.,: ]*"|-?[0-9.]+|null|true|false),? ?)+[}]$');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_last_hand.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * The lists looked through: tool => kind => what a row is about. Pure.
 *
 * @return array tool => kind => row kind, '' where the row names it
 */
function ws_keeper_words_looked()
{
    return array(
        'read_report' => array('top_content' => '', 'page_clicks' => 'page', 'page' => '', 'vitals' => '', 'seo_issues' => '', 'products_sold' => 'product'),
        'read_site'   => array('pages' => 'page', 'products' => 'product', 'products_picture_no_text' => 'product', 'inventory' => 'product', 'product_groups' => 'product_group', 'files' => 'file', 'artifacts' => 'file',
            'offers' => 'offer', 'inventory_moves' => 'product',
            'folders' => 'folder', 'menus' => 'menu', 'short_links' => 'short_link', 'product_attributes' => 'product_attribute'),
        // A form is the page it stands on.
        'read_module' => array('forms' => 'page', 'calendar_events' => 'calendar_event', 'translation_progress' => 'page'),
        'search_records' => array('page' => 'page', 'product' => 'product', 'product_group' => 'product_group', 'file' => 'file', 'offer' => 'offer', 'folder' => 'folder'),
    );
}

/**
 * What the rows of a list are about, null for an answer not looked through.
 * Pure.
 *
 * @param string $name
 * @param array  $args
 * @return string|null
 */
function ws_keeper_words_kind($name, $args)
{
    // A collection is the page its form stands on.
    if ((string) $name === 'find_collections') {
        return 'page';
    }

    $key = array('read_report' => 'report', 'search_records' => 'type')[(string) $name] ?? 'kind';
    $word = is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';

    return ws_keeper_words_looked()[(string) $name][$word] ?? null;
}

/**
 * The record a row is about, '' for one that names none. Pure.
 *
 * @param array  $row
 * @param string $kind the kind of a row that does not name its own
 * @return string kind:id
 */
function ws_keeper_words_record($row, $kind)
{
    if ((int) ($row['record_id'] ?? 0) > 0) {
        return 'form:' . (int) $row['record_id'];
    }

    if (!empty($row['item_type'])) {
        return $row['item_type'] . ':' . (int) ($row['item_id'] ?? 0);
    }

    if (!empty($row['entity_type'])) {
        return $row['entity_type'] . ':' . (int) ($row['entity_id'] ?? 0);
    }

    // A stock line names its product and has a number of its own.
    if (($kind === 'product') && ((int) ($row['product_id'] ?? 0) > 0)) {
        return 'product:' . (int) $row['product_id'];
    }

    // The page of these is where they lead.
    if (in_array($kind, array('menu_item', 'short_link'), true) && ((int) ($row['id'] ?? 0) > 0)) {
        return $kind . ':' . (int) $row['id'];
    }

    // A line of a search has its tag alone.
    $read = true;
    $found = isset($row['id']) ? array() : ws_keeper_reading('match', '/^<#([a-z_]+:\d+)>$/', is_string($row['tag'] ?? null) ? $row['tag'] : '', $read);

    // Nor does a tag that was not read tell which record it is.
    if ($found || !$read) {
        return $found[1] ?? '';
    }

    $id = (int) ($row['page_id'] ?? (isset($row['fields'], $row['records']) ? ($row['collection'] ?? 0) : 0));

    return ($id > 0) ? 'page:' . $id : (((int) ($row['id'] ?? 0) > 0) && ($kind !== '') ? $kind . ':' . (int) $row['id'] : '');
}

/**
 * An answer with each of its rows changed, wherever its lists stand; the
 * answer about one record is a row itself. Pure.
 *
 * @param array    $value
 * @param callable $change row => row
 * @param bool     $top    it is the answer itself
 * @return array
 */
function ws_keeper_words_rows($value, $change, $top = true)
{
    if ($top && ((int) ($value['id'] ?? 0) > 0)) {
        return $change($value);
    }

    foreach ($value as $key => $one) {
        if (is_array($one)) {
            $row = !isset($one[0]) && (is_int($key) || ($key === 'page') || ((int) ($one['id'] ?? 0) > 0));
            $value[$key] = $row ? $change($one) : ws_keeper_words_rows($one, $change, false);
        }
    }

    return $value;
}

/**
 * A row without its words: its figures stand, and the few values that are the
 * software's own codes and dates. Pure.
 *
 * @param array $row
 * @param bool  $left set where something was left out, by reference
 * @return array
 */
function ws_keeper_words_bare($row, &$left)
{
    $codes = array('tag', 'item_type', 'entity_type', 'severity', 'source', 'area', 'role', 'kind', 'date', 'day', 'month', 'from', 'to', 'start', 'end', 'start_date', 'end_date', 'created_at', 'offer_status', 'reason', 'type', 'price', 'updated_at', 'uploaded_at', 'canvas_url', 'artifact_kind', 'menu_drawn');

    // A finding's code, a language's; an offer's is written by hand.
    if (isset($row['severity']) || isset($row['coverage'])) {
        $codes[] = 'code';
    }

    foreach ($row as $key => $value) {
        if (is_array($value)) {
            $row[$key] = ws_keeper_words_bare($value, $left);
        } elseif (is_string($value) && ($value !== '') && !is_numeric($value) && !in_array($key, $codes, true)) {
            unset($row[$key]);
            $left = true;
        }
    }

    return $row;
}

/**
 * An answer without the words of others. A click's label and address are the
 * text of a page as it was drawn, a visitor's too, so they are never told; nor
 * are the note and the reference of a stock move, whose writer its product
 * does not name.
 * Pure.
 *
 * @param array    $answer
 * @param string   $kind   the row's kind where a row does not name it
 * @param string[] $own    records whose words are told: "kind:id"
 * @param array    $signed column => the events whose text the site is known to have written
 * @return array the answer, with a line where something was left out
 */
function ws_keeper_words_clean($answer, $kind, $own, $signed = array())
{
    $own = array_fill_keys($own, true);
    $left = false;
    $unsigned = false;
    $clean = function ($row, $kind) use (&$clean, $own, $signed, &$left, &$unsigned) {
        $record = ws_keeper_words_record($row, $kind);

        if (!isset($own[$record])) {
            return ws_keeper_words_bare($row, $left);
        }

        foreach (array('elements', 'trouble', 'top') as $list) {
            if (isset($row[$list]) && is_array($row[$list])) {
                $row[$list] = ws_keeper_words_bare($row[$list], $left);
            }
        }

        foreach (isset($row['quantity_after']) ? array('ref', 'note') : array() as $key) {
            $left = $left || ((string) ($row[$key] ?? '') !== '');
            unset($row[$key]);
        }

        // The page or the file a proved record is drawn on or leads to may be of
        // another hand.
        foreach (array('page', 'file') as $to) {
            if ((strpos($record, $to . ':') !== 0) && ((int) ($row[$to . '_id'] ?? 0) > 0) && !isset($own[$to . ':' . (int) $row[$to . '_id']])) {
                foreach (array($to . '_name', 'label', 'url', 'path', 'target') as $key) {
                    $left = $left || ((string) ($row[$key] ?? '') !== '');
                    unset($row[$key]);
                }
            }
        }

        // Older than the trail, or typed in by a calendar's own users.
        foreach (($kind === 'calendar_event') ? array('short_description' => 'short_description', 'description' => 'full_description') : array() as $key => $column) {
            if (((string) ($row[$key] ?? '') !== '') && !in_array((int) ($row['id'] ?? 0), $signed[$column] ?? array(), true)) {
                $unsigned = true;
                unset($row[$key]);
            }
        }

        // A menu tells its lines with it, each written by a hand of its own.
        if (($kind === 'menu') && is_array($row['items'] ?? null)) {
            $row['items'] = array_map(function ($item) use ($clean) {
                return $clean($item, 'menu_item');
            }, $row['items']);
        }

        return $row;
    };
    $answer = ws_keeper_words_rows($answer, function ($row) use ($clean, $kind) {
        return $clean($row, $kind);
    });

    return ($left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) : array()) + ($unsigned ? array('descriptions_left_out' => WS_KEEPER_WORDS_UNSIGNED) : array()) + $answer;
}

/**
 * The marks of a run whose duty an event began, where its text is filled with
 * values of a record known to be of another hand. A run without them opens
 * that record itself, or not. A text not read to its end counts as filled.
 * Pure but for the function given.
 *
 * @param array         $run     ws_flow_runs row
 * @param string        $text    the duty's, its values not filled
 * @param callable|null $foreign kind, ids => the ids of another hand
 * @return array outside_words, outside_else, outside_record (the record it is), or none
 */
function ws_keeper_words_start($run, $text, $foreign = null)
{
    $context = ws_flow_run_context($run);

    $filled = ws_keeper_reading('match', WS_STEP_VALUE_PATTERN, $text, $read);

    if (((string) ($context['trigger'] ?? '') !== 'event') || (!$filled && $read)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
    list($kind, $id) = explode(':', ws_assist_started_record($context)) + array('', 0);

    return call_user_func($foreign ?: 'ws_keeper_words_foreign', $kind, array((int) $id)) ? array('outside_words' => 1, 'outside_else' => 1, 'outside_record' => $kind . ':' . (int) $id) : array();
}

/**
 * The records whose words one opened record's answer holds, itself and those it names, by kind. Pure.
 *
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @param bool   $read   set to false where the answer could not be read for the others it names
 * @return array kind => ids
 */
function ws_keeper_words_opened($name, $args, $result, &$read = true)
{
    list($name, $args) = ws_keeper_page_read($name, $args);

    // The fields are the text of the form's page.
    if (($name === 'read_module') && (($args['kind'] ?? '') === 'form_fields')) {
        return (is_scalar($args['of_id'] ?? null) && ((int) $args['of_id'] > 0)) ? array('page' => array((int) $args['of_id'])) : array();
    }

    if ($name !== 'read_record') {
        return array();
    }

    $kinds = array('page' => 'page', 'page_text' => 'page', 'product' => 'product', 'product_group' => 'product_group', 'variant_set' => 'product_group', 'file' => 'file', 'offer' => 'offer',
        'product_attribute' => 'product_attribute', 'calendar_event' => 'calendar_event', 'folder' => 'folder', 'menu' => 'menu', 'menu_item' => 'menu_item', 'short_link' => 'short_link');
    $type = is_scalar($args['type'] ?? null) ? strtolower(trim((string) $args['type'])) : '';
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (!isset($kinds[$type]) || ($id <= 0)) {
        return array();
    }

    $out = array($kinds[$type] => array($id));
    // A text with a broken letter is kept in it, or the answer counts as not read.
    $flags = JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()
    $text = json_encode($result, $flags);
    $read = $read && (json_last_error() === JSON_ERROR_NONE);

    foreach (ws_keeper_reading('all', '/<#([a-z_]+):(\d+)>/', $text, $read) as $one) {
        if (isset($kinds[$one[1]])) {
            $out[$kinds[$one[1]]][] = (int) $one[2];
        }
    }

    return array_map(function ($ids) {
        return array_values(array_unique($ids));
    }, $out);
}

/**
 * What an answer holds of texts nobody can say who wrote last: a translation
 * and a term of the glossary leave no line. A run that reads one knows words
 * from outside. The shared list (outside_words.php) stands for people's jobs.
 * Pure.
 *
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return string kind:id, the page whose translations were opened; '' for none
 */
function ws_keeper_words_unsigned_read($name, $args, $result)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };

    if ($name === 'read_record') {
        return ($word('type') === 'translation') ? 'translation:' . (int) $word('id') : '';
    }

    // An empty list holds no words.
    return (($name === 'read_module') && in_array($word('kind'), array('translation_strings', 'glossary'), true) && (($result['read']['data'] ?? null) !== array())) ? $word('kind') . ':0' : '';
}

/**
 * An answer without the names it carries beside its rows: of shared components
 * and library entries, and of the menus no page draws. Whose they are is not
 * asked. Pure.
 *
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return array
 */
function ws_keeper_words_unnamed($name, $args, $result)
{
    $left = false;

    if ($name === 'find_components') {
        foreach (array('components' => 'component', 'library' => 'library') as $list => $number) {
            foreach ((array) ($result[$list] ?? array()) as $at => $one) {
                $result[$list][$at] = array_intersect_key($one, array($number => true));
                $left = true;
            }
        }
    } elseif ((ws_keeper_words_kind($name, $args) === 'menu') && isset($result['read']['menus_note'])) {
        $menus = isset($result['read']['data']) ? (array) $result['read']['data'] : array($result['read']);
        unset($result['read']['seen_header'], $result['read']['menus_note']);
        $left = true;

        if (array_filter(array_column($menus, 'menu_drawn'))) {
            $result['read'] = array('menus_note' => WS_KEEPER_WORDS_MENU) + $result['read'];
        }
    }

    return ($left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) : array()) + $result;
}

/**
 * A page tool's answer, or its error, without the names it takes from outside
 * the page: of the shared component or library entry it places or meets, with
 * its variants and open fields, and of a collection and its fields unless the
 * collection is known as the site's own. Pure.
 *
 * @param string $name
 * @param array  $result
 * @param bool   $own    the collection a list is bound to is the site's own
 * @return array
 */
function ws_keeper_words_page_tool($name, $result, $own)
{
    if (!in_array($name, array('read_page', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'replace_text_many', 'place_component', 'bind_list', 'place_photo', 'draw_illustration'), true)) {
        return $result;
    }

    $before = $result;
    $cut = function ($key, $rules) use (&$result) {
        if (is_string($result[$key] ?? null)) {
            $read = true;

            foreach ($rules as $pattern => $with) {
                $result[$key] = ws_keeper_reading('replace', $pattern, $result[$key], $read, $with);
            }

            // Not told, and not as an empty text either.
            $result[$key] = $read ? $result[$key] : WS_KEEPER_WORDS_NOT_READ;
        }
    };
    // A shared component stands on a page with its name.
    $met = array('~\\bshared_ref .+(?=\\)?; (?:nothing goes there|only a list of|its words are not))~su' => 'shared_ref');
    $cut('html', array('~(<pg-keep data-pg="[^"]*" kind="shared_ref)[^"]*"~u' => '$1"'));
    $cut('outline', array('~^( *pg-keep \\S+(?: "[^\\n]*")? \\[shared_ref) .*?\\]$(?=\\n *[a-z][a-z0-9-]* \\S|\\z)~msu' => '$1]'));
    $cut('note', $met);
    $cut('error', $met);

    foreach (is_array($result['removes'] ?? null) ? $result['removes'] : array() as $at => $one) {
        $result['removes'][$at] = (strpos((string) $one, 'shared_ref ') === 0) ? 'shared_ref' : $one;
    }

    if ($name === 'place_component') {
        $cut('done', array('~^(place_component: (?:component|library) \d+) ".*" (in (?:the page|\S+) at \d+)(?:, .*?)?( as \S+| \(built in the Studio when applied\))?$~su' => '$1 $2$3'));
        $cut('error', array(
            '~^variant: one of .*$~su' => 'variant: the component has no such variant.',
            '~^fields: no open field .*$~su' => 'fields: the component has no such open field.',
            '~^fields: ".*" takes (true or false|a picture\'s address|text)\.$~su' => 'fields: one of them takes $1.',
        ));
    }

    if ($name === 'bind_list') {
        $cut('error', array('~^collection: one of .*$~su' => 'collection: there is none such; give its number (find_collections).'));

        if (!$own) {
            $cut('done', array('~^(bind_list: \S+) to ".*", (\d+ elements? bound)~su' => '$1, $2'));
            $cut('error', array('~^([a-z]+(?:\[\d+\] field)?): .*(?:the fields are|the field one of|one of|shows the records of) .*$~su' => '$1: the collection has no such field.'));
        }
    }

    return ($result === $before) ? $result : array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) + $result;
}

/**
 * An answer judged: a list without the words of others, and whether the record
 * it opened, or one named in it, is of another hand. Pure.
 *
 * @param string   $name
 * @param array    $args
 * @param array    $result
 * @param callable $foreign kind, ids => the ids of another hand
 * @param callable $texts   ids of forms' records => those that are inside
 * @param callable|null $written kind, column, ids => those whose text the site is known to have written
 * @return array result (as given), outside (kind:id of another hand's record it opened: the
 *               run knows words from outside now; '' for none)
 */
function ws_keeper_words_judged($name, $args, $result, $foreign, $texts, $written = null)
{
    $unsigned = ws_keeper_words_unsigned_read($name, $args, $result);

    if ($unsigned !== '') {
        return array('result' => $result, 'outside' => $unsigned);
    }

    $read = true;

    // An error opened nothing. What an answer names that was not read is not
    // known to be the site's own.
    foreach (empty($result['error']) ? ws_keeper_words_opened($name, $args, $result, $read) : array() as $type => $of) {
        $others = $read ? $foreign($type, $of) : $of;

        if ($others) {
            return array('result' => $result, 'outside' => $type . ':' . (int) reset($others));
        }
    }

    $of = (is_scalar($args['collection'] ?? null) && ctype_digit(trim((string) $args['collection']))) ? (int) $args['collection'] : 0;
    $result = ws_keeper_words_page_tool($name, $result, ($name === 'bind_list') && ($of > 0) && !$foreign('page', array($of)));
    $result = ws_keeper_words_unnamed($name, $args, $result);
    $kind = ws_keeper_words_kind($name, $args);

    if ($kind === null) {
        return array('result' => $result, 'outside' => '');
    }

    $ids = array();
    // The records the answer names, by kind.
    ws_keeper_words_rows($result, function ($row) use ($kind, &$ids) {
        $items = (($kind === 'menu') && is_array($row['items'] ?? null)) ? $row['items'] : array();

        foreach (array_merge(array($row), $items) as $at => $one) {
            foreach (array(ws_keeper_words_record($one, $at ? 'menu_item' : $kind), 'page:' . (int) ($one['page_id'] ?? 0), 'file:' . (int) ($one['file_id'] ?? 0)) as $record) {
                if ((int) substr((string) strrchr($record, ':'), 1) > 0) {
                    $ids[explode(':', $record)[0]][] = (int) substr(strrchr($record, ':'), 1);
                }
            }
        }

        return $row;
    });
    $own = array();

    // Any other kind of record is told by its number.
    foreach (array_intersect_key($ids, array('form' => 1) + ws_keeper_words_kinds()) as $type => $of) {
        // A form's record has a rule of its own, for lists and opened ones alike.
        foreach (($type === 'form') ? $texts($of) : array_diff($of, $foreign($type, $of)) as $id) {
            $own[] = $type . ':' . $id;
        }
    }

    $signed = array();

    // Its text can be older than the trail, or a calendar's own users' word.
    foreach ((($kind === 'calendar_event') && isset($ids[$kind])) ? array('short_description', 'full_description') : array() as $column) {
        $signed[$column] = $written ? $written($kind, $column, $ids[$kind]) : array();
    }

    return array('result' => ws_keeper_words_clean($result, $kind, $own, $signed), 'outside' => '');
}

/**
 * Is it asked whose words a run of the Site keeper is told? Only of one that
 * may still write by itself.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_words_asked($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    return ws_keeper_run_clean($job) || ws_keeper_after_web_open($job);
}

/**
 * The answer as a run of the Site keeper is given it. Only a run that may
 * still write by itself is looked at: any other waits for a person.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return array
 */
function ws_keeper_whose_words_given($job, $name, $args, $result)
{
    // Of the errors only a page tool's names what is not on the page.
    if (!empty($result['error']) && (ws_keeper_words_page_tool($name, $result, false) === $result)) {
        return $result;
    }

    if ((ws_keeper_words_kind($name, $args) === null) && !ws_keeper_words_opened($name, $args, $result)
        && ($name !== 'find_components') && (ws_keeper_words_page_tool($name, $result, false) === $result) && (ws_keeper_words_unsigned_read($name, $args, $result) === '')) {
        return $result;
    }

    if (!ws_keeper_words_asked($job)) {
        return $result;
    }

    $judged = ws_keeper_words_judged($name, $args, $result, 'ws_keeper_words_foreign', function ($ids) {
        return array_keys(ws_keeper_site_texts($ids, true));
    }, 'ws_keeper_words_signed');

    if ($judged['outside'] !== '') {
        list($type, $id) = explode(':', $judged['outside']);
        // The first one stays: it is what makes the run wait. Texts of the
        // whole site are no record.
        ws_assist_config_change((int) $job['id'], function ($config) use ($judged, $id) {
            return array('outside_words' => 1, 'outside_else' => 1) + $config + ((empty($config['outside_else']) && ((int) $id > 0)) ? array('outside_record' => $judged['outside']) : array());
        });
        ws_assist_log((int) $job['id'], 'outside_read', array('record_type' => $type, 'record_id' => (int) $id));
    }

    return $judged['result'];
}

/**
 * Such a record as the card and the log name it: its kind and number, never
 * its words. Pure but for lang().
 *
 * @param string $record kind:id
 * @return string '' for none
 */
function ws_keeper_words_named($record)
{
    list($kind, $id) = explode(':', (string) $record) + array('', 0);
    $texts = array('translation_strings' => lang('Translations'), 'glossary' => lang('Glossary'));

    if (isset($texts[$kind])) {
        return $texts[$kind];
    }

    $kinds = array('translation' => lang('Translations'), 'page' => lang('Page'), 'form' => lang('Form record'), 'product' => lang('Product'), 'product_group' => lang('Product group'), 'file' => lang('File'), 'offer' => lang('Offer'),
        'product_attribute' => lang('Product attribute'), 'calendar_event' => lang('Calendar event'), 'folder' => lang('Folder'), 'menu' => lang('Menu'), 'menu_item' => lang('Menu item'), 'short_link' => lang('Short link'));

    return (isset($kinds[$kind]) && ((int) $id > 0)) ? $kinds[$kind] . ' #' . (int) $id : '';
}

/**
 * The end of a card's sentence that says which record held the change. Pure
 * but for lang().
 *
 * @param array  $job
 * @param string $why ws_keeper_apply_why()
 * @return string '' where nothing is known of it, else with a space before it
 */
function ws_keeper_words_held_by($job, $why)
{
    $named = ($why === 'words') ? ws_keeper_words_named((string) (((array) json_decode((string) ($job['config'] ?? ''), true))['outside_record'] ?? '')) : '';

    return ($named === '') ? '' : ' ' . lang(array('string' => 'They stand in this record: {var:1}.', 'vars' => $named));
}
