<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words of a page changed by an assistant's job (the area
 * "Page text" of the flow box "Complete with an assistant"). The tool
 * propose_page_text takes a list of {find, replace}; each pair is searched
 * the way the design operation replace_text searches (includes/designer_ai.php:
 * the texts the Find and Replace screens read, never a class, an address, a
 * bound text or a <pg-keep> part) and must be found exactly once. The
 * result is a change of the catalogue (changes.php), kind page_text, whose
 * one field holds the texts it alters by "<node id>:<field>", the page's
 * text before beside the text after. Only words change: the tags, links and
 * a sentence's values of every text stay as they are. It is written through
 * the design save (a revision of source ai) and undone like any field
 * change, the texts put back as they were.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The {find, replace} pairs one call of the tool takes. */
define('WS_ASSIST_PT_PAIRS_MAX', 20);

/** The most texts of a page one change holds. */
define('WS_ASSIST_PT_TEXTS_MAX', 100);

/** The longest text, in characters. */
define('WS_ASSIST_PT_TEXT_MAX', 20000);

/** The longest find or replace, as replace_text takes them. */
define('WS_ASSIST_PT_FIND_MAX', 1000);

/**
 * The record kind an item of a job is kept under for the kinds of these
 * two areas, and of a page's design (assist_design.php): a page's text,
 * design and review date are its page's, a record's review date its
 * record's. Pure.
 *
 * @return array kind => record kind
 */
function ws_assist_pt_item_kinds()
{
    return array('page_text' => 'page', 'page_design' => 'page', 'review_date' => 'page', 'record_review_date' => 'form');
}

/**
 * The kind of the catalogue (ws_change_types()). The designer is loaded only
 * when a page is read or written, so building the catalogue stays light.
 * Pure but for lang().
 *
 * @return array
 */
function ws_assist_pt_types()
{
    return array(
        // A design page's words; its title and description are the page
        // kind's. A page that is not a design page is refused when checked.
        'page_text' => array(
            'label'   => lang('Page text'),
            'area'    => 'pages', 'hint' => 'words on it',
            'right'   => '',
            'tag'     => 'page',
            'table'   => 'page',
            'key'     => 'page_id',
            'actions' => array('update'),
            'names'   => array('page_name'),
            'fields'  => array(
                'words' => array('words', array(WS_ASSIST_PT_TEXTS_MAX, WS_ASSIST_PT_TEXT_MAX), lang('Page text'), '__words'),
            ),
        ),
    );
}

/**
 * Loads the designer's page functions.
 */
function ws_assist_pt_load()
{
    if (!function_exists('pg_design_ai_page')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    }

    if (!function_exists('pg_tr_node_fields')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
    }
}

/**
 * The words a page shows, by "<node id>:<field>": the texts replace_text
 * reads (pg_tr_node_fields()), as stored, a content element's with its
 * markup. A <pg-keep> part and a condition's value are not words. Pure.
 *
 * @param array $tree pg_design_ai_tree()
 * @return array key => text
 */
function ws_assist_pt_words($tree)
{
    ws_assist_pt_load();
    $out = array();
    $walk = function ($node) use (&$walk, &$out) {
        if (!is_array($node) || (pg_design_ai_island_kind($node) !== '')) {
            return;
        }

        $id = isset($node['_id']) ? (string) $node['_id'] : '';

        if (($id !== '') && !empty($node['props']) && is_array($node['props']) && isset($node['type'])) {
            foreach (pg_tr_node_fields((string) $node['type'], $node['props']) as $spec) {
                $value = (strpos($spec[0], '_cond:') === 0) ? '' : (string) pg_tr_field_get($node['props'], $spec[0]);

                if ($value !== '') {
                    $out[$id . ':' . $spec[0]] = $value;
                }
            }
        }

        foreach ((!empty($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            $walk($child);
        }
    };

    $walk($tree);
    ksort($out);

    return $out;
}

/**
 * The find list laid on a page: each pair, in order, must be found exactly
 * once in the words (letters as written, any run of white space for a
 * space) and change something. Answers the texts that change, before and
 * after, or the refusal for the assistant. Pure.
 *
 * @param array $tree  pg_design_ai_tree()
 * @param mixed $pairs [{find, replace}]
 * @return array error ('' when it fits), from, to (key => text)
 */
function ws_assist_pt_replace($tree, $pairs)
{
    ws_assist_pt_load();
    $fail = function ($error) {
        return array('error' => $error, 'from' => array(), 'to' => array());
    };

    if (!is_array($pairs) || empty($pairs)) {
        return $fail('words is a list of {find, replace}: the words as the page has them and the words that take their place.');
    }

    if (count($pairs) > WS_ASSIST_PT_PAIRS_MAX) {
        return $fail('At most ' . WS_ASSIST_PT_PAIRS_MAX . ' pairs in one call.');
    }

    $work = $tree;

    foreach (array_values($pairs) as $i => $pair) {
        $name = 'words[' . $i . ']';
        $find = (is_array($pair) && is_scalar($pair['find'] ?? null)) ? (string) $pair['find'] : '';

        if ($find === '') {
            return $fail($name . ': find is the words to find, as the page has them.');
        }

        if (!array_key_exists('replace', $pair) || !is_scalar($pair['replace'])) {
            return $fail($name . ': replace is the words that take their place ("" removes them).');
        }

        $replace = (string) $pair['replace'];

        if ((mb_strlen($find) > WS_ASSIST_PT_FIND_MAX) || (mb_strlen($replace) > WS_ASSIST_PT_FIND_MAX)) {
            return $fail($name . ': at most ' . WS_ASSIST_PT_FIND_MAX . ' characters each.');
        }

        if (!mb_check_encoding($find, 'UTF-8') || !mb_check_encoding($replace, 'UTF-8') || ($find === $replace)) {
            return $fail($name . ': replace is the same as find; nothing would change.');
        }

        $pattern = pg_design_ai_find_pattern($find, true, false);

        if (@preg_match($pattern, '') === false) {
            return $fail($name . ': these words cannot be searched.');
        }

        $next = $work;
        $changes = array();
        $total = 0;
        $same = 0;
        _pg_dai_replace_text_walk($next, $pattern, $replace, $changes, $total, $same);

        if ($total === 0) {
            return $fail($name . ': "' . pg_design_ai_cut($find) . '" was not found in the words of the page (bound words and kept parts are not searched). Read the page again and copy the words as they stand.');
        }

        if ($total > 1) {
            return $fail($name . ': "' . pg_design_ai_cut($find) . '" was found ' . $total . ' times. Give more of the words around it, so it is found once.');
        }

        // A text left with no words would drop out of the page's words, so
        // the change would lose it; taking a text away is a design change.
        $now = ws_assist_pt_words($work);
        $then = ws_assist_pt_words($next);

        foreach ($now as $key => $text) {
            if ((ws_assist_pt_show(array($text)) !== '') && (ws_assist_pt_show(array($then[$key] ?? '')) === '')) {
                return $fail($name . ': this would take away a whole text of the page. Only words change here: keep some words of it.');
            }
        }

        $work = $next;
    }

    $before = ws_assist_pt_words($tree);
    $after = ws_assist_pt_words($work);
    $out = array('error' => '', 'from' => array(), 'to' => array());

    foreach ($after as $key => $text) {
        if (isset($before[$key]) && ($before[$key] !== $text)) {
            $out['from'][$key] = $before[$key];
            $out['to'][$key] = $text;
        }
    }

    // A pair that put back what an earlier one took away changes nothing.
    return empty($out['to']) ? $fail('These pairs leave the page as it is; nothing would change.') : $out;
}

/**
 * Texts given for the field: an object (or its JSON) of "<node id>:<field>"
 * => text, at least one and within the field's limits; null when it is
 * none. Pure.
 *
 * @param array $field [words, [at most, longest], ...]
 * @param mixed $value
 * @return array|null
 */
function ws_assist_pt_value($field, $value)
{
    if (is_string($value) && (trim($value) !== '') && (trim($value)[0] === '{')) {
        $value = json_decode(trim($value), true);
    }

    if (!is_array($value) || empty($value) || (count($value) > (int) $field[1][0])) {
        return null;
    }

    $out = array();

    foreach ($value as $key => $text) {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}:[A-Za-z0-9_:.-]{1,120}$/', (string) $key) || !is_scalar($text)) {
            return null;
        }

        $text = str_replace("\r\n", "\n", (string) $text);

        if (mb_strlen($text) > (int) $field[1][1]) {
            return null;
        }

        $out[(string) $key] = $text;
    }

    ksort($out);

    return $out;
}

/**
 * The page's texts as the record keeps them, key => text. Pure.
 *
 * @param mixed $map
 * @return array
 */
function ws_assist_pt_map($map)
{
    $out = array();

    foreach ((array) $map as $key => $text) {
        if (is_scalar($text)) {
            $out[(string) $key] = (string) $text;
        }
    }

    ksort($out);

    return $out;
}

/**
 * The texts a change keeps: the given ones the page has and alters, beside
 * what the page holds now; keys the page does not have are named. Pure.
 *
 * @param array $page key => text, the page's
 * @param array $to   key => text, given
 * @return array from, to, unknown
 */
function ws_assist_pt_pair($page, $to)
{
    $page = ws_assist_pt_map($page);
    $out = array('from' => array(), 'to' => array(), 'unknown' => array());

    foreach (ws_assist_pt_map($to) as $key => $text) {
        if (!isset($page[$key])) {
            $out['unknown'][] = $key;
        } elseif ($page[$key] !== $text) {
            $out['from'][$key] = $page[$key];
            $out['to'][$key] = $text;
        }
    }

    return $out;
}

/**
 * The page now, read at the texts a stored change names, for the check that
 * nobody changed them since: a text gone reads as null. Pure.
 *
 * @param array $page key => text, the page's now
 * @param mixed $was  key => text, the change's "from"
 * @return array
 */
function ws_assist_pt_now($page, $was)
{
    $out = array();

    foreach ((array) $was as $key => $text) {
        $out[(string) $key] = isset($page[$key]) ? (string) $page[$key] : null;
    }

    return $out;
}

/**
 * Whether only words change: every text altered is one of the page's and
 * keeps its tags with their attributes, in order, and a sentence's
 * {var:N} values. Pure.
 *
 * @param array $from key => text, the page's
 * @param array $to   key => text, proposed
 * @return bool
 */
function ws_assist_pt_keeps($from, $to)
{
    $marks = function ($text) {
        preg_match_all('~<[^>]*>|\{var:\d+\}~', (string) $text, $found);

        return $found[0];
    };

    foreach ((array) $to as $key => $text) {
        if (!array_key_exists($key, (array) $from) || ($marks($from[$key]) !== $marks($text))) {
            return false;
        }
    }

    return true;
}

/**
 * A change's texts as one line: each as the visitor reads it (tags
 * dropped, entities read), joined with " · ", cut at $limit characters.
 * Pure.
 *
 * @param mixed $value key => text
 * @param int   $limit
 * @return string
 */
function ws_assist_pt_show($value, $limit = 300)
{
    $texts = array();

    foreach (ws_assist_pt_map($value) as $text) {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(ws_change_blocks_apart(pg_year_live($text))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text !== '') {
            $texts[] = $text;
        }
    }

    $line = implode(' · ', $texts);

    return (mb_strlen($line) > (int) $limit) ? rtrim(mb_substr($line, 0, max(1, (int) $limit - 1))) . '…' : $line;
}

/**
 * Reads a page's words into its row for the kind (__words), none for a page
 * that is not a design page.
 *
 * @param array $row the page row
 * @return array the row
 */
function ws_assist_pt_record($row)
{
    ws_assist_pt_load();
    $page = pg_design_ai_page((int) $row['id']);
    $row['__words'] = $page ? ws_assist_pt_words(pg_design_ai_tree($page['tree_json'])) : array();

    return $row;
}

/**
 * The row of a record for the kinds of these areas (ws_change_record()).
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_assist_pt_record_of($type, $row)
{
    if ($type === 'page_text') {
        return ws_assist_pt_record($row);
    }

    if (ws_assist_rd_kind_of($type) !== '') {
        return ws_assist_rd_record($type, $row);
    }

    return $row;
}

/**
 * May the person change a kind of these areas? null for another kind. A
 * page's words: a full designer, who applies a page change an assistant
 * proposes (pg_design_ai_user_may()). A review date: roles 0 to 2, who set
 * dates on the Content review screen.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_assist_pt_allowed($viewer, $type, $record_id = 0)
{
    if ($type === 'page_text') {
        // The Site keeper has no designer's right: while its own tool or the
        // write of what it proposed is at work, the page the gate let.
        if (pg_user_id_is_keeper($viewer['id'] ?? 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');

            return ws_keeper_words_may($record_id);
        }

        ws_assist_pt_load();

        return pg_design_ai_user_may($viewer);
    }

    if (ws_assist_rd_kind_of($type) !== '') {
        return (int) ($viewer['role'] ?? 9) <= 2;
    }

    return null;
}

/**
 * Why a page text change cannot be written, '' when it can: a design page,
 * every text still on it, and only its words changed.
 *
 * @param array      $record ws_change_record()
 * @param array      $values words => key => text
 * @param array|null $viewer who would write it
 * @return string
 */
function ws_assist_pt_check($record, $values, $viewer = null)
{
    ws_assist_pt_load();
    $problem = pg_design_ai_page_problem((int) $record['id']);

    if ($problem !== '') {
        return pg_design_ai_page_problem_text($problem);
    }

    $words = (array) ($values['words'] ?? array());

    if (array_diff_key($words, (array) ($record['__words'] ?? array())) !== array()) {
        return lang('A text of this change is no longer on the page. Ask the assistant again.');
    }

    if (!ws_assist_pt_keeps((array) $record['__words'], $words)) {
        return lang('Only the words of a page change here: its tags, links and values stay as they are.');
    }

    if (pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');

        return ws_keeper_words_saved($viewer, (int) $record['id'], $words)['error'];
    }

    return '';
}

/**
 * Writes the texts into the page's tree and saves it through the design
 * save, in the person's name (a revision of source ai, so the editor's
 * History puts the page before back too).
 *
 * @param array  $viewer
 * @param string $action
 * @param array  $record
 * @param array  $values
 * @return array ok, error, id
 */
function ws_change_write_page_text($viewer, $action, $record, $values)
{
    ws_assist_pt_load();
    $fail = function ($error) use ($record) {
        return array('ok' => false, 'error' => $error, 'id' => (int) $record['id']);
    };

    $page = pg_design_ai_page((int) $record['id']);

    if (!$page) {
        return $fail(pg_design_ai_page_problem_text(pg_design_ai_page_problem((int) $record['id'])));
    }

    $tree = pg_design_ai_tree($page['tree_json']);
    $index = pg_design_ai_index($tree);

    foreach ((array) ($values['words'] ?? array()) as $key => $text) {
        list($node, $name) = array_pad(explode(':', (string) $key, 2), 2, '');

        if (!isset($index[$node]) || ($name === '')) {
            return $fail(lang('A text of this change is no longer on the page. Ask the assistant again.'));
        }

        $slot = &_pg_dai_at($tree, $index[$node]);
        pg_tr_field_set($slot['props'], $name, (string) $text);
        unset($slot);
    }

    $check = _validate_and_clean_tree_json(pg_designer_tree_encode($tree));

    if (empty($check['ok'])) {
        return $fail(lang('The page could not be read.'));
    }

    $clean = json_decode($check['cleaned_json'], true);
    $clean = is_array($clean) ? $clean : $tree;

    // The Site keeper's: what the save takes of it, laid beside the page.
    if (pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
        $saved = ws_keeper_words_saved($viewer, (int) $record['id'], (array) ($values['words'] ?? array()));

        if ($saved['error'] !== '') {
            return $fail($saved['error']);
        }

        $clean = $saved['tree'];
    }

    $written = pg_design_ai_write_page($viewer, $page, pg_design_ai_tree($clean));

    if (!$written['ok']) {
        return $fail($written['error']);
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * The arguments of propose_page_text turned into propose_change's for the
 * kind: the page read, the find list laid on it. An error for the assistant
 * when the page or a pair does not fit.
 *
 * @param array      $args page, words [{find, replace}], reason, rule
 * @param array|null $job  the run's: the Site keeper finds only what it may write
 * @return array args or error
 */
function ws_assist_pt_tool_args($args, $job = null)
{
    ws_assist_pt_load();
    $id = (int) ($args['page'] ?? ($args['id'] ?? 0));
    $page = pg_design_ai_page($id);

    if (!$page) {
        return array('error' => 'page: ' . ((pg_design_ai_page_problem($id) === 'not_visual') ? 'this page is not a design page; only the words of a design page are changed here.' : 'no such page.'));
    }

    $words = $args['words'] ?? array();
    $words = is_string($words) ? json_decode($words, true) : $words;
    $tree = pg_design_ai_tree($page['tree_json']);

    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
        $tree = ws_keeper_words_shown($tree);
    }

    $found = ws_assist_pt_replace($tree, $words);

    if ($found['error'] !== '') {
        return array('error' => $found['error']);
    }

    return array(
        'type'   => 'page_text',
        'action' => 'update',
        'id'     => $id,
        'field'  => 'words',
        'value'  => $found['to'],
        'reason' => (string) ($args['reason'] ?? ''),
        'rule'   => (string) ($args['rule'] ?? ''),
    );
}

/**
 * The drawer's tab of a page text change: "Page text" with its count of
 * texts changed, the words beside each other a text a paragraph, markup
 * dropped. null for another kind. Pure but for lang().
 *
 * @param string  $type
 * @param array[] $fields ws_ai_changes.fields (name, from, to)
 * @return array[]|null
 */
function ws_assist_pt_diff_tabs($fields, $type = 'page_text')
{
    if ($type !== 'page_text') {
        return null;
    }

    $tabs = array();

    foreach ((array) $fields as $item) {
        if ((string) ($item['name'] ?? '') !== 'words') {
            continue;
        }

        $from = ws_assist_pt_map($item['from'] ?? array());
        $to = ws_assist_pt_map($item['to'] ?? array());
        $field = array('long');
        $sides = array('from' => array(), 'to' => array());

        foreach ($to as $key => $text) {
            $sides['from'][] = ws_assist_diff_text('page_text', 'words', $field, $from[$key] ?? '');
            $sides['to'][] = ws_assist_diff_text('page_text', 'words', $field, $text);
        }

        $tabs[] = array(
            'name'     => 'words',
            'label'    => lang('Page text'),
            'diff'     => ws_assist_diff_words(implode("\n\n", $sides['from']), implode("\n\n", $sides['to'])),
            'count'    => count($to),
            'counted'  => lang(array('string' => '{var:1} change{suffix:1}', 'vars' => count($to), 'suffix' => (count($to) === 1) ? '' : 's')),
            'editable' => false,
            'raw'      => '',
            'long'     => true,
        );
    }

    return $tabs;
}

/**
 * The drawer's lines under "Why:" for a change of these areas: a page text
 * change says only words change; a review date its old and new date, its
 * own or that of the job's proposal for the same page or record. Each
 * [label, text, new value].
 *
 * @param string  $type
 * @param array[] $fields
 * @param int     $job_id
 * @param int     $record_id
 * @return array[]
 */
function ws_assist_pt_diff_notes($type, $fields, $job_id, $record_id)
{
    $out = array();

    if ($type === 'page_text') {
        $out[] = array(lang('Note:'), lang('Only the text changes; design, images and links stay as they are.'), '');
    }

    // A review date: its own, or the job's for the same page or record.
    $kind = (ws_assist_rd_kind_of($type) !== '') ? $type : ((ws_assist_item_type($type) === 'form') ? 'record_review_date' : ((ws_assist_item_type($type) === 'page') ? 'review_date' : ''));

    if ($kind === '') {
        return $out;
    }

    if ($kind !== $type) {
        $fields = json_decode((string) db_value("SELECT fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND record_type = '" . e($kind) . "'
            AND record_id = '" . (int) $record_id . "' AND status IN ('pending', 'applying', 'applied') ORDER BY id DESC LIMIT 1"), true);
    }

    $line = ws_assist_rd_line(is_array($fields) ? $fields : array());

    if (!empty($line)) {
        $out[] = array(lang('Review date:'), $line[0] . ' → ', $line[1]);
    }

    return $out;
}
