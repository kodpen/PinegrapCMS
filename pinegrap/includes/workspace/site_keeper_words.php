<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words on a page, changed by the Site keeper under "Page
 * text". A person changes them with the right to design pages; the keeper has
 * no such right and gets no role here. Its one tool (propose_page_text) and
 * the write of what that tool proposed are let through for the pages the gate
 * lets the job change, and for nothing else (ws_keeper_words_within()). The
 * page is then saved as the page editor saves it for a manager: texts alone
 * are taken, and what the save would write is laid beside the page as it
 * stands before a word is written (ws_keeper_words_only()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** How many characters of a page's words one reading of the page gives. */
define('WS_KEEPER_WORDS_READ', 60000);

/**
 * The pages whose words the keeper may write at this moment. Null leaves them
 * as they are.
 *
 * @param int[]|null $pages
 * @return int[]
 */
function ws_keeper_words_let($pages = null)
{
    static $let = array();

    if (is_array($pages)) {
        $let = array_values(array_map('intval', $pages));
    }

    return $let;
}

/**
 * May the keeper's own viewer write the words of this page now? Asked by
 * ws_assist_pt_allowed(); no page is no answer for all of them.
 *
 * @param int $page_id
 * @return bool
 */
function ws_keeper_words_may($page_id)
{
    return ((int) $page_id > 0) && in_array((int) $page_id, ws_keeper_words_let(), true);
}

/**
 * Is a page one whose words the keeper leaves alone whatever its permission
 * says: a legal page, a page of the cart, the checkout or the payment, or one
 * a person named as never touched, as for its design?
 *
 * @param int $page_id
 * @return bool
 */
function ws_keeper_words_never($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
    $facts = ws_keeper_page_facts($page_id);

    if ($facts['legal'] || $facts['checkout']) {
        return true;
    }

    // The home page is left alone in its design, not in its words; one that is
    // not on the site is not the mending's to judge.
    return in_array(ws_mend_never(ws_mend_page($page_id), ws_mend_settings(json_decode(pg_config_text(WS_MEND_SETTINGS), true))), array('named', 'checkout', 'legal'), true);
}

/**
 * Does what a duty is allowed hold the words of this page? The narrowing to a
 * folder and every other line is the gate's.
 *
 * @param array|null $duty ws_keeper_job_duty()
 * @param int        $page_id
 * @return bool
 */
function ws_keeper_words_open($duty, $page_id)
{
    return is_array($duty) && !empty($duty['can']) && in_array($duty['areas']['page_text'] ?? 'off', array('propose', 'apply'), true)
        && ((int) $page_id > 0) && !ws_keeper_words_never($page_id);
}

/**
 * Does something while the words of these pages may be written by a job of
 * the keeper: of each page only when the gate lets the job, and where a person
 * decides on what it proposed, of each but those left alone. However it ends,
 * what was let before is what is let after. For any other job it is only done.
 *
 * @param array    $job    ws_assist_jobs row
 * @param int[]    $pages
 * @param callable $do
 * @param bool     $person a person decided, whose own right was asked
 * @return mixed what $do gives
 */
function ws_keeper_words_within($job, $pages, $do, $person = false)
{
    if (!is_array($job) || !pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return $do();
    }

    $was = ws_keeper_words_let();
    ws_keeper_words_let(array());

    try {
        ws_keeper_words_let(array_filter(array_unique(array_map('intval', (array) $pages)), function ($page_id) use ($job, $person) {
            return ($page_id > 0) && ($person ? !ws_keeper_words_never($page_id) : in_array(ws_assist_gate($job, 'page_text', 'update', $page_id, array('words')), array('propose', 'apply'), true));
        }));

        return $do();
    } finally {
        ws_keeper_words_let($was);
    }
}

/**
 * The pages whose words these changes write. Pure.
 *
 * @param array[] $changes as ws_changes_input() reads them, or rows of ws_ai_changes
 * @return int[]
 */
function ws_keeper_words_pages($changes)
{
    $out = array();

    foreach ((array) $changes as $change) {
        if (is_array($change) && ((string) ($change['record_type'] ?? ($change['type'] ?? '')) === 'page_text')) {
            $out[] = (int) ($change['record_id'] ?? ($change['id'] ?? 0));
        }
    }

    return $out;
}

/**
 * What of a text is no word: its tags as they are written, a sign of one that
 * is not closed, what a script or a style holds, the places the site fills,
 * and every address a link leads to. Pure.
 *
 * @param string $text
 * @param bool   $read ws_keeper_reading()
 * @return string[] in their order
 */
function ws_keeper_words_marks($text, &$read)
{
    return array_column(ws_keeper_reading('all', '~<(script|style|pre|code|textarea)\b[^>]*>.*?</\1\s*>|<!--.*?-->|<[^<>]*>|[<>]|\{[^{}\s][^{}]*\}|\^\^[^\^]+\^\^|\[\[.*?\]\]|!?\[(?=[^\]]*\]\s*[(\[:])|\]\s*(?:\([^)]*\)|\[[^\]]*\]|:\s*\S+)'
        . '|(?:https?:)?//[^\s"\'<>)]+|\bwww\.[^\s"\'<>)]+|[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+|\b(?:javascript|data|vbscript|mailto|tel):~isu', $text, $read), 0);
}

/**
 * Whether only the words of these texts change: the same marks in the same
 * order, and in a Markdown text the same lines, as a new one is a block of
 * its own, with the same bold, code and cell marks in them. Marks that could
 * not be read to a text's end are never the same. Pure.
 *
 * @param array $from "<node id>:<field>" => text, the page's
 * @param array $to   the same keys => text
 * @param bool  $read ws_keeper_reading()
 * @return bool
 */
function ws_keeper_words_keep($from, $to, &$read = null)
{
    foreach ((array) $to as $key => $text) {
        if (!array_key_exists($key, (array) $from) || (ws_keeper_words_marks($from[$key], $read) !== ws_keeper_words_marks($text, $read))
            || ((substr((string) $key, -9) === ':markdown') && ((ws_keeper_words_lines($from[$key], $read) !== ws_keeper_words_lines($text, $read)) || (ws_keeper_words_inline($from[$key], $read) !== ws_keeper_words_inline($text, $read))))
            || !$read) {
            return false;
        }
    }

    return true;
}

/**
 * The marks inside the lines of a Markdown text: bold, italic, struck out,
 * code and the cells of a table, each with the backslash that takes its
 * meaning away. An underscore inside a word (snake_case) is part of the word.
 * Pure.
 *
 * @param string $text
 * @param bool   $read ws_keeper_reading()
 * @return array[] a line each, its marks in their order
 */
function ws_keeper_words_inline($text, &$read)
{
    return array_map(function ($line) use (&$read) {
        return array_column(ws_keeper_reading('all', '/\\\\?(?:\*+|~+|`+|\||(?<![\p{L}\p{N}_])_+|_+(?![\p{L}\p{N}_]))/u', $line, $read), 0);
    }, explode("\n", str_replace("\r", '', (string) $text)));
}

/**
 * How each line of a Markdown text begins, which says what block it is. Pure.
 *
 * @param string $text
 * @param bool   $read ws_keeper_reading()
 * @return string[]
 */
function ws_keeper_words_lines($text, &$read)
{
    return array_map(function ($line) use (&$read) {
        $found = ws_keeper_reading('match', '~^\s*(?:[#>*+\-=|`\~]+|\d+[.)])?\s*~', $line, $read);

        return (trim($line) === '') ? '' : ($found[0] ?? '') . '.';
    }, explode("\n", str_replace("\r", '', (string) $text)));
}

/**
 * Whether two trees of a page are the same but for these texts, which the
 * second one holds as given: every element, attribute and setting, in its
 * order. Pure.
 *
 * @param array $before
 * @param array $after
 * @param array $words "<node id>:<field>" => text
 * @return bool
 */
function ws_keeper_words_only($before, $after, $words)
{
    ws_assist_pt_load();
    $was = ws_assist_pt_words($before);
    $is = ws_assist_pt_words($after);

    foreach ($words as $key => $text) {
        if (!isset($was[$key]) || (($is[$key] ?? null) !== (string) $text)) {
            return false;
        }
    }

    return ws_keeper_words_laid($after, array_intersect_key($was, $words)) === $before;
}

/**
 * A page's tree with these texts in their places; null when one has none. Pure.
 *
 * @param array $tree
 * @param array $words "<node id>:<field>" => text
 * @return array|null
 */
function ws_keeper_words_laid($tree, $words)
{
    ws_assist_pt_load();
    $index = pg_design_ai_index($tree);

    foreach ((array) $words as $key => $text) {
        list($node, $name) = array_pad(explode(':', (string) $key, 2), 2, '');

        if (!isset($index[$node]) || ($name === '')) {
            return null;
        }

        $slot = &_pg_dai_at($tree, $index[$node]);
        pg_tr_field_set($slot['props'], $name, (string) $text);
        unset($slot);
    }

    return $tree;
}

/**
 * The page with these words as the save writes it for the keeper, which has
 * no right to design pages: ws_keeper_words_only() is asked of just that.
 *
 * @param array $viewer the keeper's
 * @param int   $page_id
 * @param array $words  "<node id>:<field>" => text
 * @return array error ('' when nothing but these words changes), tree
 */
function ws_keeper_words_saved($viewer, $page_id, $words)
{
    ws_assist_pt_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    $page = pg_design_ai_page((int) $page_id);

    if (!$page) {
        return array('error' => pg_design_ai_page_problem_text(pg_design_ai_page_problem((int) $page_id)), 'tree' => null);
    }

    $clean = function ($tree) {
        $check = _validate_and_clean_tree_json(pg_designer_tree_encode($tree));
        $tree = empty($check['ok']) ? null : json_decode((string) $check['cleaned_json'], true);

        return is_array($tree) ? $tree : null;
    };
    $before = $clean(pg_design_ai_tree($page['tree_json']));
    $asked = $before ? ws_keeper_words_laid($before, $words) : null;

    if (!$asked) {
        return array('error' => lang('A text of this change is no longer on the page. Ask the assistant again.'), 'tree' => null);
    }

    if (!ws_keeper_words_keep(ws_assist_pt_words($before), $words, $read)) {
        return array('error' => ($read === false) ? lang('The page could not be read.') : lang('Only the words of a page change here: its tags, links and values stay as they are.'), 'tree' => null);
    }

    $gate = pg_designer_gate_tree($asked, (int) $page_id, $viewer);

    if (empty($gate['ok'])) {
        return array('error' => (string) $gate['error'], 'tree' => null);
    }

    $after = $clean($gate['tree']);

    return ($after && ws_keeper_words_only($before, $after, $words)) ? array('error' => '', 'tree' => $after)
        : array('error' => lang('One of these texts is a part of the page\'s design, so only a person who may design pages changes it.'), 'tree' => null);
}

/**
 * A page's tree without the texts the save leaves as they stand for whoever
 * may not design pages: a picture's description, a title and any other
 * attribute. What is not there is neither read nor found. Pure.
 *
 * @param array $node
 * @return array
 */
function ws_keeper_words_shown($node)
{
    if (!is_array($node)) {
        return $node;
    }

    if (isset($node['type']) && !empty($node['props']) && is_array($node['props'])) {
        foreach (pg_tr_node_fields((string) $node['type'], $node['props']) as $spec) {
            if ($spec[0] !== 'text') {
                pg_tr_field_set($node['props'], $spec[0], '');
            }
        }
    }

    foreach (is_array($node['children'] ?? null) ? $node['children'] : array() as $at => $child) {
        $node['children'][$at] = ws_keeper_words_shown($child);
    }

    return $node;
}

/**
 * read_record's answer with the words of the page added, as propose_page_text
 * finds them: for a job of the keeper, or a rehearsal of one, whose duty
 * holds "Page text", and nobody else, who reads a page with read_page.
 *
 * @param array  $present ws_ai_record_present()
 * @param array  $job
 * @param string $type
 * @param int    $id
 * @return array
 */
function ws_keeper_words_read($present, $job, $type, $id)
{
    if (((string) $type !== 'page') || !empty($present['error'])) {
        return $present;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : ws_keeper_rehearsed($job);

    if (!is_array($duty) || empty($duty['can']) || (($duty['areas']['page_text'] ?? 'off') === 'off')) {
        return $present;
    }

    ws_assist_pt_load();
    $page = pg_design_ai_page((int) $id);

    return $present + ($page ? ws_keeper_words_given(array_values(ws_assist_pt_words(ws_keeper_words_shown(pg_design_ai_tree($page['tree_json']))))) : array('words' => array(), 'words_note' => 'This page is not a design page: its words are not changed here.'));
}

/**
 * The texts of a page as a run is given them, whole ones as far as they fit,
 * and what was left out said. Pure.
 *
 * @param string[] $texts
 * @return array words, words_note
 */
function ws_keeper_words_given($texts)
{
    $out = array();
    $size = 0;

    foreach ($texts as $text) {
        $size += mb_strlen($text);

        if ($size > WS_KEEPER_WORDS_READ) {
            break;
        }

        $out[] = $text;
    }

    $left = count($texts) - count($out);

    return array('words' => $out, 'words_note' => 'The words on the page as they stand, with their tags. Copy what you change from here. A picture\'s description and a tooltip are not among them: only a person changes those.'
        . (($left > 0) ? ' ' . $left . ' more texts of this page are not shown; say so in the answer.' : ''));
}

/**
 * Closes a change of a page's words that is not made: no card is left, as a
 * keeper asks nobody, and the record says why.
 *
 * @param array  $job
 * @param array  $change ws_ai_changes row
 * @param string $why    open | rules
 */
function ws_keeper_words_not($job, $change, $why)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    ws_assist_decide_set_aside($job, array((int) $change['id']), 0, ws_keeper_mend_said($why));
    ws_assist_log((int) $job['id'], 'not_done', ws_keeper_words_told((int) $change['record_id'], $why));
    ws_message_touch((int) $change['message_id']);
}

/**
 * The line of the job's record that the words of a page were not changed.
 *
 * @param int    $page_id
 * @param string $why never | open | rules
 * @return array
 */
function ws_keeper_words_told($page_id, $why)
{
    return array('why' => 'page_words', 'reason' => (string) $why, 'page' => (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $page_id . "'"), 'names' => array());
}
