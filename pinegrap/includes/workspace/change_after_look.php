<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an assistant's card made is looked at once the card is applied: a
 * page and a page's words with the Studio's own two checks, a post for its
 * links, files and empty fields, a product for a deleted picture and a
 * missing price, a canvas with its own check. No assistant is asked: what is
 * found stands on the applied card, and goes along when the person presses
 * "Fix what is found" or the job goes on under its leave.
 *
 * Kept in the asking request's work file: after, by card ("change:12",
 * "design:5"), each found (faults) and n (how many in all); mends, on the
 * request that mends another's cards: round, request, cards. A fault is
 * kind, layer, scene and words, said in the reader's language when it is
 * read. A look that cannot be made keeps nothing: the card reads "Applied".
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How often a job mends on its own what is found on its cards. */
if (!defined('WS_AFTER_LOOK_ROUNDS')) {
    define('WS_AFTER_LOOK_ROUNDS', 2);
}

/** The faults kept of a card; the rest are counted. */
if (!defined('WS_AFTER_LOOK_KEPT')) {
    define('WS_AFTER_LOOK_KEPT', 12);

// What an assistant reads of its own card: fields, and characters a value.
define('WS_OWN_CARD_FIELDS', 12);
define('WS_OWN_CARD_VALUE', 160);
}

/* ---------------------------------------------------------------------------
   The look, once a card is applied
   ------------------------------------------------------------------------ */

/**
 * What a kind of change is looked at as. A page's details, a removal and a
 * kind nothing checks are not looked at. Pure.
 *
 * @param string $type   ws_ai_changes.record_type
 * @param string $action
 * @param array  $values the values it wrote
 * @return string page, words, post, product, canvas or ''
 */
function ws_after_look_kind($type, $action, $values)
{
    $kinds = array(
        'page_new:create'     => 'page',
        'page_publish:update' => 'page',
        'page_text:update'    => 'words',
        'record_new:create'   => 'post',
        'form:create'         => 'post',
        'form:update'         => 'post',
        'product:create'      => 'product',
        'product:update'      => 'product',
        'product_new:create'  => 'product',
        'file:create'         => 'canvas',
    );
    $kind = $kinds[$type . ':' . $action] ?? '';

    return (($kind === 'canvas') && empty($values['canvas'])) ? '' : $kind;
}

/**
 * Looks at what an applied change left and keeps what it finds with the
 * request that proposed it. Never fails the change: it is applied already.
 *
 * @param array $change    the ws_ai_changes row
 * @param int   $record_id what it made or changed
 * @param array $values    the values it wrote
 */
function ws_after_look_change($change, $record_id, $values)
{
    $request_id = (int) ($change['request_id'] ?? 0);
    $kind = ws_after_look_kind((string) $change['record_type'], (string) ($change['action'] ?? 'update'), (array) $values);

    // A flow's job has its own work card and nobody's talk.
    if (($request_id <= 0) || ($kind === '') || ((int) ($change['assist_job_id'] ?? 0) > 0)) {
        return;
    }

    try {
        $look = 'ws_after_look_' . $kind;
        ws_after_look_keep($request_id, 'change:' . (int) $change['id'], $look((int) $record_id, (array) $values, $change));
    } catch (\Throwable $e) {
        error_log('Pinegrap: an applied change was not looked at: ' . $e->getMessage());
    }
}

/**
 * The same for a page change a design proposal wrote to the saved page.
 *
 * @param array $row    the design_proposals row
 * @param array $page   pg_design_ai_page()
 * @param array $before the page's tree
 * @param array $after  the tree that was written
 */
function ws_after_look_design($row, $page, $before, $after)
{
    // A shared component is checked on the pages that place it.
    if (((int) ($row['request_id'] ?? 0) <= 0) || !empty($page['component_id'])) {
        return;
    }

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');

        $css = ws_design_look_css((int) $page['page_id'], $before, $after, (array) json_decode((string) $row['ops'], true), $page['framework']);
        $found = ws_after_look_tree((int) $page['page_id'], $before, $after);
        $found['faults'] = array_merge($css['faults'], $found['faults']);
        ws_after_look_keep((int) $row['request_id'], 'design:' . (int) $row['id'], $found);
    } catch (\Throwable $e) {
        error_log('Pinegrap: an applied page change was not looked at: ' . $e->getMessage());
    }
}

/**
 * Keeps what a look found in the request's work file. A card with nothing to
 * look at keeps nothing.
 *
 * @param int    $request_id
 * @param string $card  change:<id> or design:<id>
 * @param array  $found faults, more
 */
function ws_after_look_keep($request_id, $card, $found)
{
    $n = count($found['faults']) + (int) $found['more'];

    if ($n === 0) {
        return;
    }

    ws_talk_work_file_change((int) $request_id, function ($file) use ($card, $found, $n) {
        $file['after'][$card] = array(
            'found' => array_slice(array_values($found['faults']), 0, WS_AFTER_LOOK_KEPT),
            'n'     => $n,
        );

        return $file;
    });
}

/* ---------------------------------------------------------------------------
   A check for each kind: each answers faults, more
   ------------------------------------------------------------------------ */

/**
 * What a tree holds that is unfinished and the one before it did not
 * (pg_design_ai_check()).
 *
 * @param int   $page_id
 * @param array $before
 * @param array $after
 * @return array faults, more
 */
function ws_after_look_tree($page_id, $before, $after)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');

    $check = pg_design_ai_check($before, $after);

    return array('faults' => ws_design_look_problems($page_id, $check), 'more' => (int) $check['more']);
}

/** A page's tree with nothing on it: everything the other holds is new. */
function ws_after_look_empty_tree()
{
    return array('type' => 'root', '_id' => 'root', 'props' => array(), 'children' => array());
}

/** The tree of a design page as it is saved, null for any other. */
function ws_after_look_page_tree($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $page = pg_design_ai_page($page_id);

    return $page ? pg_design_ai_tree($page['tree_json']) : null;
}

/** A page made or put on the site: all it holds. */
function ws_after_look_page($page_id, $values, $change)
{
    $tree = ws_after_look_page_tree($page_id);

    return $tree ? ws_after_look_tree($page_id, ws_after_look_empty_tree(), $tree) : array('faults' => array(), 'more' => 0);
}

/** A page's words: the elements whose words changed, no other. */
function ws_after_look_words($page_id, $values, $change)
{
    $tree = ws_after_look_page_tree($page_id);
    $nodes = array();

    foreach (array_keys((array) ($values['words'] ?? array())) as $key) {
        $nodes[explode(':', (string) $key)[0]] = true;
    }

    return ($tree && $nodes) ? ws_after_look_tree($page_id, ws_after_look_without($tree, $nodes), $tree) : array('faults' => array(), 'more' => 0);
}

/**
 * A tree with the words of some elements taken out, so that a check against
 * it tells those elements' own faults. Pure.
 *
 * @param array $node
 * @param array $nodes element id => true
 * @return array
 */
function ws_after_look_without($node, $nodes)
{
    if (isset($nodes[(string) ($node['_id'] ?? '')])) {
        unset($node['props']['text'], $node['props']['html']);
    }

    foreach ((array) ($node['children'] ?? array()) as $at => $child) {
        if (is_array($child)) {
            $node['children'][$at] = ws_after_look_without($child, $nodes);
        }
    }

    return $node;
}

/** A post: its links, its files, the required fields left empty. */
function ws_after_look_post($form_id, $values, $change)
{
    $page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "'");
    $fields = (array) db_items("SELECT id, name, label, type, wysiwyg, required FROM form_fields
        WHERE page_id = '" . $page_id . "' AND type != 'information' AND office_use_only = 0 ORDER BY sort_order, id");
    $answers = array();

    foreach ((array) db_items("SELECT form_data.form_field_id, form_data.data, form_data.file_id, files.name AS file_name FROM form_data
        LEFT JOIN files ON files.id = form_data.file_id WHERE form_data.form_id = '" . (int) $form_id . "' ORDER BY form_data.id") as $row) {
        $answers[(int) $row['form_field_id']][] = $row;
    }

    // An edit is looked at where it wrote; one that completes the record,
    // and a record just made, whole.
    if (((string) $change['action'] === 'update') && empty($values['complete'])) {
        $wrote = ws_after_look_wrote($change, $values);
        $fields = array_filter($fields, function ($field) use ($wrote) {
            return isset($wrote[(string) $field['name']]);
        });
    }

    $read = ws_after_look_post_read($fields, $answers);
    $found = ws_after_look_tree(0, ws_after_look_empty_tree(), $read['tree']);

    // An element the post's page has, which its text cannot show.
    $faults = array_filter($found['faults'], function ($fault) {
        return $fault['kind'] !== 'no_anchor';
    });

    return array('faults' => array_merge($read['faults'], array_values($faults)), 'more' => $found['more']);
}

/**
 * The answers an edit changed: its card holds the ones it left as they were
 * too. Pure.
 *
 * @param array $change the ws_ai_changes row
 * @param array $values the values it wrote
 * @return array name => answer
 */
function ws_after_look_wrote($change, $values)
{
    $wrote = (array) ($values['answers'] ?? array());

    foreach ((array) json_decode((string) ($change['fields'] ?? ''), true) as $item) {
        if (is_array($item) && (($item['name'] ?? '') === 'answers') && is_array($item['from'] ?? null)) {
            foreach ($wrote as $name => $answer) {
                if (array_key_exists($name, $item['from']) && ((string) $item['from'][$name] === (string) $answer)) {
                    unset($wrote[$name]);
                }
            }
        }
    }

    return $wrote;
}

/**
 * A post's answers as a check reads them: its texts and their pictures as a
 * tree, the fields left empty and the files that are gone as faults. Pure.
 *
 * @param array[] $fields  form_fields rows
 * @param array   $answers field id => form_data rows, each with file_name
 * @return array tree, faults
 */
function ws_after_look_post_read($fields, $answers)
{
    $tree = ws_after_look_empty_tree();
    $faults = array();

    foreach ($fields as $field) {
        $rows = (array) ($answers[(int) $field['id']] ?? array());
        $label = trim(rtrim(trim(strip_tags((string) $field['label'])), ':'));
        $label = ($label !== '') ? $label : (string) $field['name'];
        $empty = true;

        foreach ($rows as $row) {
            // The site's own address, as an editor writes it.
            $text = str_ireplace('{path}', '/', (string) $row['data']);

            if ((int) $row['file_id'] > 0) {
                $empty = false;

                if ((string) $row['file_name'] === '') {
                    $faults[] = array('kind' => 'field_file', 'scene' => 0, 'layer' => (string) $field['name'], 'words' => $label);
                }
            } elseif (empty($field['wysiwyg'])) {
                $empty = $empty && (trim($text) === '');
            } else {
                $empty = $empty && (trim(str_replace("\xc2\xa0", ' ', html_entity_decode(strip_tags($text, '<img><iframe><video>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) === '');
                $tree['children'][] = array('type' => 'content', '_id' => (string) $field['name'], 'props' => array('contentType' => 'text', 'html' => $text), 'children' => array());
                preg_match_all('/<img\b[^>]*?\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $text, $pictures, PREG_SET_ORDER);

                foreach ($pictures as $picture) {
                    $src = html_entity_decode(($picture[1] !== '') ? $picture[1] : ($picture[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    // A picture written into the text itself has no file.
                    if (stripos($src, 'data:') !== 0) {
                        $tree['children'][] = array('type' => 'content', '_id' => (string) $field['name'], 'props' => array('contentType' => 'image', 'src' => $src), 'children' => array());
                    }
                }
            }
        }

        if ($empty && !empty($field['required'])) {
            $faults[] = array('kind' => 'field_empty', 'scene' => 0, 'layer' => (string) $field['name'], 'words' => $label);
        }
    }

    return array('tree' => $tree, 'faults' => $faults);
}

/** A product: a picture whose file is gone, no price while it is on sale. */
function ws_after_look_product($product_id, $values, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $row = db_item("SELECT price, enabled, selection_type, gift_card FROM products WHERE id = '" . (int) $product_id . "'");
    $missing = pg_products_picture_missing(array((int) $product_id));

    return array('faults' => is_array($row) ? ws_after_look_product_read($row, (string) ($missing[(int) $product_id] ?? ''), $values) : array(), 'more' => 0);
}

/**
 * The faults of a product. A product without a picture yet, and a price of 0
 * the change itself wrote, are no faults. Pure.
 *
 * @param array  $row     price, enabled, selection_type, gift_card
 * @param string $picture none, gone or ''
 * @param array  $values  the values the change wrote
 * @return array[]
 */
function ws_after_look_product_read($row, $picture, $values)
{
    $faults = array();

    if ($picture === 'gone') {
        $faults[] = array('kind' => 'picture_gone', 'scene' => 0, 'layer' => '', 'words' => '');
    }

    if (!empty($row['enabled']) && ((int) $row['price'] === 0) && ((string) $row['selection_type'] !== 'donation')
        && empty($row['gift_card']) && !isset($values['price'])) {
        $faults[] = array('kind' => 'price_empty', 'scene' => 0, 'layer' => '', 'words' => '');
    }

    return $faults;
}

/** A canvas saved as a file: its drawing, and frames nothing fills. */
function ws_after_look_canvas($file_id, $values, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');

    $doc = ws_canvas_open_doc($file_id);
    $faults = array();

    if (!$doc) {
        return array('faults' => $faults, 'more' => 0);
    }

    foreach (ws_canvas_check($doc, 'ws_canvas_check_server_measure') as $fault) {
        $faults[] = array('kind' => 'canvas', 'scene' => $fault['scene'], 'layer' => $fault['layer'], 'words' => $fault['words'], 'fault' => $fault);
    }

    $empty = ws_canvas_empty_frames($doc);

    if ($empty) {
        $faults[] = array('kind' => 'frames', 'scene' => null, 'layer' => '', 'words' => (string) count($empty));
    }

    return array('faults' => $faults, 'more' => 0);
}

/* ---------------------------------------------------------------------------
   On the card
   ------------------------------------------------------------------------ */

/**
 * What was found, a sentence each and how many more there are.
 *
 * @param array $entry an entry of the work file's after
 * @return string[]
 */
function ws_after_look_lines($entry)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check_lines.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');

    $lines = array();

    foreach ((array) $entry['found'] as $fault) {
        $words = (string) $fault['words'];

        switch ($fault['kind']) {
            case 'field_empty':
                $lines[] = lang(array('string' => 'The field “{var:1}” is empty.', 'vars' => array($words)));
                break;
            case 'field_file':
                $lines[] = lang(array('string' => 'The file of “{var:1}” is not there.', 'vars' => array($words)));
                break;
            case 'picture_gone':
                $lines[] = lang('The file of its picture was deleted.');
                break;
            case 'price_empty':
                $lines[] = lang('It is on sale and has no price.');
                break;
            case 'canvas':
                $lines = array_merge($lines, ws_canvas_check_lines(array($fault['fault'])));
                break;
            case 'frames':
                $lines = array_merge($lines, ws_canvas_empty_frames_warnings(array_fill(0, (int) $words, 0)));
                break;
            default:
                $lines = array_merge($lines, ws_design_look_lines(array($fault)));
        }
    }

    $more = (int) $entry['n'] - count((array) $entry['found']);

    return ($more > 0) ? array_merge($lines, array(lang(array('string' => '{var:1} more', 'vars' => array($more))))) : $lines;
}

/**
 * What applied cards show of what was found on them: how many things, the
 * things, and whether the reader may press "Fix what is found": the person
 * who asked, while nothing has taken the answer up and no step of a chain in
 * it is still to be applied.
 *
 * @param int   $viewer_id
 * @param array $cards     card (change:<id>, design:<id>) => its request
 * @return array card => request, message, line, lines, fix
 */
function ws_after_look_found($viewer_id, $cards)
{
    $files = array();
    $out = array();

    foreach ($cards as $card => $request_id) {
        $request_id = (int) $request_id;

        if ($request_id <= 0) {
            continue;
        }

        $files[$request_id] = $files[$request_id] ?? ws_talk_work_file($request_id);
        $entry = $files[$request_id]['after'][$card] ?? null;

        if (is_array($entry)) {
            $n = (int) $entry['n'];
            $out[$card] = array(
                'request' => $request_id,
                'message' => 0,
                'line'    => ($n === 1) ? lang('1 thing to look at') : lang(array('string' => '{var:1} things to look at', 'vars' => array($n))),
                'lines'   => ws_after_look_lines($entry),
                'fix'     => false,
            );
        }
    }

    if (!$out) {
        return $out;
    }

    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_requests WHERE id IN (" . implode(',', array_unique(array_column($out, 'request'))) . ")") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    ws_ai_cards_load();

    foreach ($out as $card => $found) {
        $row = $rows[$found['request']] ?? null;

        if ($row) {
            $out[$card]['message'] = (int) $row['reply_message_id'];
            $out[$card]['fix'] = ((int) $row['requested_by'] === (int) $viewer_id) && ((string) $row['status'] === 'answered')
                && in_array(ws_ai_made_window($row), array('talk', 'channel'), true) && !ws_talk_job_taken($files[$found['request']])
                && !ws_after_look_chain_waits($found['request']);
        }
    }

    return $out;
}

/**
 * The entries of ws_changes_map() with what was found on the applied ones.
 *
 * @param int     $viewer_id
 * @param array[] $rows      ws_ai_changes rows
 * @param array   $map       message id => entries
 * @return array
 */
function ws_after_look_told($viewer_id, $rows, $map)
{
    $cards = array();

    foreach ((array) $rows as $row) {
        if (((string) $row['status'] === 'applied') && ((int) $row['request_id'] > 0)) {
            $cards['change:' . (int) $row['id']] = (int) $row['request_id'];
        }
    }

    $found = $cards ? ws_after_look_found($viewer_id, $cards) : array();

    if (!$found) {
        return $map;
    }

    foreach ($map as $message_id => $entries) {
        foreach ($entries as $at => $entry) {
            $card = 'change:' . (int) ($entry['id'] ?? 0);

            if (isset($found[$card]) && empty($entry['hidden'])) {
                $map[$message_id][$at]['found'] = $found[$card];
            }
        }
    }

    return $map;
}

/* ---------------------------------------------------------------------------
   Mending
   ------------------------------------------------------------------------ */

/**
 * What stands found on a request's cards: those still applied.
 *
 * @param array $file the request's work file
 * @return array card => entry
 */
function ws_after_look_open($file)
{
    $after = array_filter((array) ($file['after'] ?? array()), 'is_array');
    $ids = array('change' => array(), 'design' => array());

    foreach (array_keys($after) as $card) {
        list($kind, $id) = explode(':', $card . ':');
        $ids[$kind][] = (int) $id;
    }

    $standing = array();

    foreach (array('change' => 'ws_ai_changes', 'design' => 'design_proposals') as $kind => $table) {
        foreach ($ids[$kind] ? (array) db_values("SELECT id FROM " . $table . " WHERE id IN (" . implode(',', $ids[$kind]) . ") AND status = 'applied'") : array() as $id) {
            $standing[$kind . ':' . (int) $id] = true;
        }
    }

    return array_intersect_key($after, $standing);
}

/**
 * Whether a chain of changes a request proposed is not at its end: what is
 * found on its steps is mended once they are all applied or left, for an
 * answer is taken up only once.
 *
 * @param int $request_id
 * @return bool
 */
function ws_after_look_chain_waits($request_id)
{
    return pg_schema_has('ws_ai_changes', 'chain_id')
        && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE request_id = '" . (int) $request_id . "' AND chain_id > 0 AND status NOT IN ('applied', 'dismissed', 'undone')") > 0);
}

/**
 * A request's work file as "Go on" reads it: more follows while something
 * found on its cards stands.
 *
 * @param int   $request_id
 * @param array $file
 * @param bool  $alone the job would go on by itself: only within its rounds
 * @return array
 */
function ws_after_look_more($request_id, $file, $alone)
{
    if (!empty($file['more']) || empty($file['after'])) {
        return $file;
    }

    if (ws_after_look_within($file, $alone) && ws_after_look_open($file) && !ws_after_look_chain_waits($request_id)) {
        $file['more'] = true;
    }

    return $file;
}

/**
 * Whether what a request's cards leave may still be mended. Pure.
 *
 * @param array $file
 * @param bool  $alone by the job itself; a person may press any time
 * @return bool
 */
function ws_after_look_within($file, $alone)
{
    return !$alone || ((int) ($file['mends']['round'] ?? 0) < WS_AFTER_LOOK_ROUNDS);
}

/**
 * Hands what stands found on a request's cards to the one that mends it.
 *
 * @param int $from
 * @param int $to
 * @return bool there was something to hand on
 */
function ws_after_look_carry($from, $to)
{
    $file = ws_talk_work_file((int) $from);
    $open = ws_after_look_open($file);

    if (!$open || ((int) $to <= 0)) {
        return false;
    }

    $mends = array('round' => (int) ($file['mends']['round'] ?? 0) + 1, 'request' => (int) $from, 'cards' => $open);

    return ws_talk_work_file_change((int) $to, function ($work) use ($mends) {
        $work['mends'] = $mends;

        return $work;
    });
}

/**
 * Whether a person may have what stands found on a request's cards mended:
 * the one who asked, of an answered request nothing has taken up.
 *
 * @param int        $user_id
 * @param array|null $row ws_ai_requests
 * @return bool
 */
function ws_after_look_may_fix($user_id, $row)
{
    if (!is_array($row) || ((int) $row['requested_by'] !== (int) $user_id) || ((string) $row['status'] !== 'answered')) {
        return false;
    }

    $file = ws_talk_work_file((int) $row['id']);

    return !ws_talk_job_taken($file) && (count(ws_after_look_open($file)) > 0) && !ws_after_look_chain_waits((int) $row['id']);
}

/**
 * Ties a request to the one whose cards it mends, which cannot be taken up
 * twice, and hands it what was found.
 *
 * @param int $from
 * @param int $to
 */
function ws_after_look_take_up($from, $to)
{
    ws_after_look_carry($from, $to);
    ws_talk_work_file_change((int) $from, function ($file) use ($to) {
        $file['continued_by'] = (int) $to;

        return $file;
    });
}

/**
 * What a request that mends is told: each card and what was found on it.
 *
 * @param array $row ws_ai_requests
 * @return string[]
 */
function ws_after_look_brief_parts($row)
{
    $mends = ws_talk_work_file((int) $row['id'])['mends'] ?? null;

    if (!is_array($mends) || empty($mends['cards'])) {
        return array();
    }

    $lines = array();

    foreach ($mends['cards'] as $card => $entry) {
        list($kind, $id) = explode(':', $card . ':');
        $lines[] = ws_after_look_card_named($kind, (int) $id);

        foreach (ws_after_look_lines($entry) as $line) {
            $lines[] = '- ' . $line;
        }
    }

    return array('Cards you proposed were applied, and the site\'s own checks found what the block below lists on what they made, as it stood then. Read what stands now first, mend it with a new proposal, and leave what is meant to stay, saying so. Anything you had left to do goes on after that.',
        pg_ai_data_block('findings', implode("\n", $lines)));
}

/**
 * The record an applied card made or changed, as an assistant names it.
 *
 * @param string $kind change or design
 * @param int    $id
 * @return string
 */
function ws_after_look_card_named($kind, $id)
{
    if ($kind === 'design') {
        return 'page ' . (int) db_value("SELECT page_id FROM design_proposals WHERE id = '" . (int) $id . "'") . ':';
    }

    $row = db_item("SELECT record_type, record_id FROM ws_ai_changes WHERE id = '" . (int) $id . "'");
    $names = array('page_new' => 'page', 'page_publish' => 'page', 'page_text' => 'page', 'record_new' => 'form', 'product_new' => 'product');
    $type = (string) ($row['record_type'] ?? '');

    return ($names[$type] ?? $type) . ' ' . (int) ($row['record_id'] ?? 0) . ':';
}

/**
 * "Fix what is found" pressed on a card in a channel: the person's line
 * answers the assistant's, which asks it again, and the findings go along.
 * Two presses at once send one line. In the person's own talk the card's
 * button goes on with the job (ws_talk_job_continue()).
 *
 * @param array $viewer
 * @param int   $request_id
 * @return array ok, error
 */
function ws_after_look_fix($viewer, $request_id)
{
    ws_ai_cards_load();

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");
    $channel = is_array($row) ? ws_channel((int) $row['channel_id']) : null;
    $answer = is_array($row) ? ws_message((int) $row['reply_message_id']) : null;

    if (!is_array($channel) || !is_array($answer) || ((string) $answer['sender_kind'] !== 'app') || ((int) $answer['deleted_at'] > 0) || !ws_can_read_channel($viewer, $channel)
        || (ws_ai_made_window($row, $channel) !== 'channel') || !ws_after_look_may_fix((int) $viewer['id'], $row)) {
        return $fail(lang('This answer cannot be taken up again.'));
    }

    $claim = ws_talk_job_claim((int) $row['id']);

    if ($claim === 0) {
        return $fail(lang('This answer cannot be taken up again.'));
    }

    $sent = ws_handle_action('ws_send', array(
        'channel_id' => (int) $channel['id'],
        'body'       => '<@app:' . (int) $answer['sender_id'] . '> ' . lang('Fix what is found'),
        'as_text'    => 1,
        'parent_id'  => (int) $row['reply_message_id'],
    ));
    $message_id = (($sent['status'] ?? '') === 'success') ? (int) ($sent['data']['message_id'] ?? 0) : 0;
    $new = ($message_id > 0) ? (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $channel['id'] . "' AND message_id = '" . $message_id . "' ORDER BY id LIMIT 1") : 0;

    if ($new <= 0) {
        ws_talk_job_release((int) $row['id'], $claim);

        return $fail((string) ($sent['message'] ?? lang('That could not be sent. Please try again.')));
    }

    ws_after_look_take_up((int) $row['id'], $new);
    ws_message_touch((int) $row['reply_message_id']);

    return array('ok' => true, 'error' => '');
}

/**
 * A proposed change as its card will stand, for the assistant that made it to
 * read before it answers: what is asked for and what the card says part here
 * (a price read in another unit, a name that met another record).
 *
 * @param array $row a row of ws_changes_input()
 * @return string[] a line a field, the first one the record's
 */
function ws_own_card_lines($row)
{
    $type = (string) $row['type'];
    $record_id = (int) $row['record_id'];
    $said = function ($text) {
        return trim(mb_substr(preg_replace('/\s+/u', ' ', (string) $text), 0, WS_OWN_CARD_VALUE));
    };
    // A step made on the record an earlier step of its chain makes.
    $on = (int) ($row['chain']['on'] ?? 0);
    $lines = array(trim($row['action'] . ' ' . $type . ' ' . (($record_id > 0) ? $record_id : (($on > 0) ? 'step:' . $on : ''))));

    // Many records: the rule and how many it reaches.
    if ($row['action'] === 'bulk') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
        $lines[] = $said(ws_bulk_summary((array) $row['fields'] + array('fields' => array(), 'only_empty' => '', 'scope' => 'all'), (int) ($row['snapshot']['matched'] ?? 0), true));

        return $lines;
    }

    // A deletion's fields say what goes, which its first line has said.
    $fields = ($row['action'] === 'delete') ? array() : array_values(array_filter((array) $row['fields'], function ($item) {
        return is_array($item) && isset($item['name']);
    }));

    foreach (array_slice($fields, 0, WS_OWN_CARD_FIELDS) as $item) {
        $from = (($row['action'] === 'update') && isset($item['from'])) ? $said(ws_change_show($type, $item['name'], $item['from'], WS_OWN_CARD_VALUE, $record_id)) : '';
        $to = $said(ws_change_item_show($type, $item, WS_OWN_CARD_VALUE, $record_id));

        // Records that are still to be made, by the name they were given.
        if (!empty($item['new'])) {
            $to = implode(', ', array_merge(empty($item['to']) ? array() : array($to), array_map(function ($name) {
                return 'new:' . $name;
            }, (array) $item['new'])));
        }

        $lines[] = $item['name'] . ': ' . (($from !== '') ? $from . ' -> ' : '') . (($to !== '') ? $to : '(empty)');
    }

    if (count($fields) > WS_OWN_CARD_FIELDS) {
        $lines[] = (count($fields) - WS_OWN_CARD_FIELDS) . ' more fields';
    }

    return $lines;
}

/**
 * What an answer written in the same turn as its proposals is told, once a
 * request: the cards had not been read when its words were written.
 *
 * @param array $state the conversation, by reference: own_cards_told
 * @param bool  $fresh whether a card was made in the answer's own turn
 * @return string '' when every card was read
 */
function ws_own_cards_note(&$state, $fresh)
{
    if (!$fresh || !empty($state['own_cards_told'])) {
        return '';
    }

    $state['own_cards_told'] = 1;

    return 'You wrote this answer before you had read your own cards. They are in the answers above, under "card", as the person will see them. Read them against what was asked: put right with a new proposal what is wrong or missing, then call answer again. If they are right, call answer again with the same words.';
}
