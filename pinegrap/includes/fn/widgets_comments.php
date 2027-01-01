<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The comments system widget: a page's comment thread and the form that adds
 * a comment to it, drawn in the layout a design gives the widget. The layout
 * is shared by every page that places the widget; the comments and the
 * comment settings stay the page's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the comments system widget (regionType
// 'comments').
//
// Loaded by functions.php through require_once, never on its own.
//
// The thread a widget shows is the drawn page's (pg_sw_render_context()'s
// 'page_id'), or the record its form_item_view widget shows. Its rules - the
// page's settings, whether it takes new comments, who reads it, which
// comments they read - are the ones the classic comments block of
// get_page_content.php asks (includes/fn/comments.php); the classic block
// leaves a page alone once a widget drew its thread
// (pg_comments_widget_drawn()).
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ============================================================================
// The hand-off: which pages a widget drew in this pass
// ============================================================================

/**
 * A page id as the record keys it: a whole number above 0, or a string of
 * digits naming one. Anything else (0, a sign, letters, spaces, an array, a
 * bool, a fraction) is 0, no page.
 *
 * @param mixed $page_id
 * @return int
 */
function _pg_comments_widget_page_key($page_id)
{
    if (is_int($page_id)) {
        return ($page_id > 0) ? $page_id : 0;
    }

    if (is_string($page_id) && ($page_id !== '') && ctype_digit($page_id)) {
        $id = (int) $page_id;
        return ($id > 0) ? $id : 0;
    }

    return 0;
}

/**
 * Claim a page's thread for the widget being drawn: true only for the first
 * claim of a valid page id in this pass. A second comments widget on the same
 * page gets false and prints nothing, and an id that names no page claims
 * nothing.
 *
 * A widget that shows a product's questions claims the page's questions
 * ('questions'), apart from its comments: a product page places one widget
 * for the reviews and one for the questions. Only the comments claim stands
 * the classic block down (pg_comments_widget_drawn()).
 *
 * @param mixed  $page_id
 * @param string $part 'comments' or 'questions'
 * @return bool
 */
function pg_comments_widget_claim($page_id, $part = 'comments')
{
    $id = _pg_comments_widget_page_key($page_id);

    if ($id <= 0) {
        return false;
    }

    $pages = pg_comments_widget_pages();
    $key = ($part === 'questions') ? 'questions:' . $id : $id;

    if (isset($pages[$key])) {
        return false;
    }

    $pages[$key] = true;
    pg_comments_widget_pages($pages);

    return true;
}

/**
 * Whether a comments widget drew this page's thread: in $pages when it is an
 * array (the record a pass handed back), else in the current record.
 *
 * @param mixed      $page_id
 * @param array|null $pages
 * @return bool
 */
function pg_comments_widget_drawn($page_id, $pages = null)
{
    $id = _pg_comments_widget_page_key($page_id);

    if ($id <= 0) {
        return false;
    }

    $record = is_array($pages) ? $pages : pg_comments_widget_pages();

    return isset($record[$id]);
}

/**
 * Give a comment thread drawn on a page ids of its own.
 *
 * A product page draws two threads, its reviews and its questions, each with
 * the same form: a label would point at the other form's field. The first
 * thread drawn keeps every id as it is, for site CSS and scripts name them;
 * in a later one an id the page already has gets "_form<n>" (n the first
 * free number from 2 on), and so does what names it inside the same markup:
 * a label's for, the ARIA references, a toggle's target and a #link.
 *
 * @param string $html  the thread as drawn
 * @param array  $pages the pass's record (pg_comments_widget_pages()); the
 *                      ids seen so far are kept in it under 'ids'
 * @return string
 */
function pg_comments_page_own_ids($html, &$pages)
{
    // Only after whitespace: data-id and data-for carry values.
    if (!is_string($html) || !preg_match_all('/(?<=\s)id="([^"]+)"/', $html, $found)) {
        return $html;
    }

    $taken = (isset($pages['ids']) && is_array($pages['ids'])) ? $pages['ids'] : array();
    $own = array_fill_keys($found[1], true);
    $map = array();

    foreach (array_keys(array_intersect_key($own, $taken)) as $id) {
        $id = (string) $id;

        for ($n = 2; isset($taken[$id . '_form' . $n]) || isset($own[$id . '_form' . $n]); $n++) {
        }

        $map[$id] = $id . '_form' . $n;
    }

    if ($map) {
        $rename = function ($match) use ($map) {
            $ids = explode(' ', $match[2]);

            foreach ($ids as $i => $id) {
                if (isset($map[$id])) {
                    $ids[$i] = $map[$id];
                }
            }

            return $match[1] . implode(' ', $ids) . '"';
        };
        $html = preg_replace_callback('/(?<=\s)((?:id|for|aria-controls|aria-labelledby|aria-describedby)=")([^"]+)"/', $rename, $html);
        $html = preg_replace_callback('/(?<=\s)((?:href|data-bs-target|data-bs-parent)="#)([^"]+)"/', $rename, $html);
    }

    $pages['ids'] = $taken + $own + array_fill_keys(array_values($map), true);

    return $html;
}

// ============================================================================
// Who a thread is drawn for, and the editor's Preview
// ============================================================================

/**
 * Who the widget draws a thread for. Pure.
 *
 * A live visitor's request reads and writes the visitor's session: the
 * add-comment form state, the CAPTCHA, the CSRF token, the visitor's own
 * pending comments. The search index and a background render (the editor's
 * Preview, the SEO pass: pg_seo_rendering()) draw what a visitor who is not
 * signed in reads, and never touch the session of the user whose request
 * runs them.
 *
 * @param mixed $search     the page is drawn for the search index
 * @param mixed $background a background render
 * @param mixed $staff      edit access to the page
 * @param mixed $signed_in  a signed-in visitor
 * @return array 'staff', 'signed_in', 'session' (bool)
 */
function pg_comments_widget_audience($search, $background, $staff, $signed_in)
{
    $anonymous = (bool) $search || (bool) $background;

    return array(
        'staff' => (bool) $staff && !$anonymous,
        'signed_in' => (bool) $signed_in && !$anonymous,
        'session' => !$anonymous,
    );
}

/**
 * A page row with the editor's unsaved comment settings in place of the
 * stored ones, for the page the Preview draws (pg_comments_preview_page()).
 * Pure.
 *
 * Only a comment setting column (pg_comment_editor_keys()) that the row
 * holds is replaced, as a string, the way the row reads it from the
 * database. Another page's row, or no override, comes back as it is.
 *
 * @param mixed $row      the page row
 * @param mixed $override array('page_id', 'columns'), or null
 * @return mixed
 */
function pg_comments_page_override($row, $override)
{
    if (!is_array($row) || !is_array($override) || !isset($override['page_id'], $override['columns']) || !is_array($override['columns'])) {
        return $row;
    }

    if (!isset($row['page_id']) || !is_scalar($override['page_id']) || ((int) $override['page_id'] <= 0)
        || ((int) $override['page_id'] !== (int) $row['page_id'])) {
        return $row;
    }

    $allowed = array();

    foreach (pg_comment_editor_keys() as $def) {
        foreach ($def['columns'] as $column) {
            $allowed[$column] = true;
        }
    }

    foreach ($override['columns'] as $column => $value) {
        if (isset($allowed[$column]) && array_key_exists($column, $row) && is_scalar($value)) {
            $row[$column] = (string) $value;
        }
    }

    return $row;
}

// ============================================================================
// Display options, the order a thread is drawn in, the featured links
// ============================================================================

/**
 * The widget's display options, read from its system_region_config.
 *
 * - order: 'oldest' (default) or 'newest' first.
 * - featured: 'first' (default: featured top-level comments pinned to the
 *   top, the others after them), 'filter' (the classic block's: only the
 *   featured ones while some exist, until "Show all") or 'none' (the featured
 *   mark is ignored).
 * - layout: 'flat' (default: every comment in the order of the thread, a
 *   reply quoting the comment it answers) or 'threaded' (replies under the
 *   comment they answer); max_depth 1-3 (default 1), the deepest a reply is
 *   drawn (pg_comments_widget_order()).
 * - per_page: 0 (all, default), 10, 20 or 50 top-level comments a page,
 *   each with its replies (pg_comments_widget_paginate()).
 * - reply_box: 'foot' (default: Reply leads to the form where the design
 *   placed it) or 'under' (the browser moves the form under the comment it
 *   answers, into the row's comment_reply_place node or after the row).
 * - replies_shown: 0 (all, default), 2, 3 or 5 replies of a top-level
 *   comment drawn at first; the others stay in the page, closed behind the
 *   comment_open_replies control (pg_comments_widget_close_replies()).
 * - long_thread: 'pages' (default: page links) or 'more' (one "Show more
 *   comments" link to the next page, which the browser draws under the
 *   list); only with per_page set.
 * - likes: false (default) or true: signed-in members like comments
 *   (comment_like.php); read by pg_comment_likes_switch().
 * - time: 'date' (default: ^^__comment_time^^ is the date) or 'ago' (how
 *   long ago, "5 min", "2 h", "3 d", the date from a week on;
 *   pg_comments_widget_short_time()), which the browser keeps fresh.
 * - own_edit: false (default) or true: a signed-in member edits and deletes
 *   the comments they wrote (comment_own.php); read by
 *   pg_comment_own_switch().
 * The stored 'look' key (pg_comments_widget_new_look_options()) is the
 * panel's alone and not read here.
 *
 * The words must be strings; max_depth and per_page take whole numbers or
 * strings of digits. Anything else reads as the default.
 *
 * @param mixed $cfg
 * @return array
 */
function pg_comments_widget_options($cfg)
{
    $cfg = is_array($cfg) ? $cfg : array();

    $word = function ($key, $allowed, $default) use ($cfg) {
        return (isset($cfg[$key]) && is_string($cfg[$key]) && in_array($cfg[$key], $allowed, true)) ? $cfg[$key] : $default;
    };
    $number = function ($key) use ($cfg) {
        if (!isset($cfg[$key])) {
            return null;
        }
        if (is_int($cfg[$key])) {
            return $cfg[$key];
        }
        if (is_string($cfg[$key]) && ($cfg[$key] !== '') && ctype_digit($cfg[$key])) {
            return (int) $cfg[$key];
        }
        return null;
    };

    $depth = $number('max_depth');
    $per_page = $number('per_page');
    $shown = $number('replies_shown');

    return array(
        'order' => $word('order', array('oldest', 'newest'), 'oldest'),
        'featured' => $word('featured', array('first', 'filter', 'none'), 'first'),
        'layout' => $word('layout', array('flat', 'threaded'), 'flat'),
        'max_depth' => ($depth === null) ? 1 : min(3, max(1, $depth)),
        'per_page' => in_array($per_page, array(0, 10, 20, 50), true) ? $per_page : 0,
        'reply_box' => $word('reply_box', array('foot', 'under'), 'foot'),
        'replies_shown' => in_array($shown, array(0, 2, 3, 5), true) ? $shown : 0,
        'long_thread' => $word('long_thread', array('pages', 'more'), 'pages'),
        'likes' => pg_comment_likes_switch($cfg),
        'time' => $word('time', array('date', 'ago'), 'date'),
        'own_edit' => pg_comment_own_switch($cfg),
    );
}

/**
 * The order a widget draws a thread's comments in. Pure.
 *
 * The rows come in the thread's order for the layout and max_depth
 * (pg_comments_thread_order(): flat, every comment at depth 0 in the order
 * read; threaded, each top-level comment followed by its replies, capped at
 * max_depth). A unit is an entry at depth 0 with the replies drawn under it,
 * so in the flat layout every comment is a unit of its own. 'newest' turns
 * the units around and keeps each unit's replies oldest first. In the
 * 'first' mode the units whose top-level comment is featured move to the
 * top, keeping their order; a featured reply never moves. 'filter' and
 * 'none' keep the order.
 *
 * Each entry carries 'featured' (the row's featured mark, false in the
 * 'none' mode) and 'quoted': whether the comment quotes the one it answers.
 * In the flat layout every reply whose comment is among the rows quotes it;
 * in the threaded layout only a reply drawn no deeper than its comment (one
 * capped at max_depth) does, since any other sits right under it.
 *
 * @param mixed $rows    comment rows (pg_comments_rows()'s 'rows')
 * @param mixed $options pg_comments_widget_options()
 * @return array entries: 'row', 'id', 'parent_id', 'depth', 'root_id',
 *               'replies', 'featured', 'quoted'
 */
function pg_comments_widget_order($rows, $options)
{
    $options = pg_comments_widget_options($options);
    $entries = pg_comments_thread_order($rows, $options['layout'], $options['max_depth']);
    $depth_of = array();

    foreach ($entries as $entry) {
        if (!isset($depth_of[$entry['id']])) {
            $depth_of[$entry['id']] = $entry['depth'];
        }
    }

    $units = array();

    foreach ($entries as $entry) {
        $parent = $entry['parent_id'];
        $entry['featured'] = ($options['featured'] !== 'none') && _pg_comments_setting_is($entry['row'], 'featured', 1);
        $entry['quoted'] = ($parent > 0)
            && (($options['layout'] !== 'threaded') || (isset($depth_of[$parent]) && ($depth_of[$parent] >= $entry['depth'])));

        if (($entry['depth'] === 0) || !$units) {
            $units[] = array($entry);
        } else {
            $units[count($units) - 1][] = $entry;
        }
    }

    if ($options['order'] === 'newest') {
        $units = array_reverse($units);
    }

    if ($options['featured'] === 'first') {
        $pinned = array();
        $rest = array();

        foreach ($units as $unit) {
            if ($unit[0]['featured'] && ($unit[0]['parent_id'] === 0)) {
                $pinned[] = $unit;
            } else {
                $rest[] = $unit;
            }
        }

        $units = array_merge($pinned, $rest);
    }

    $out = array();

    foreach ($units as $unit) {
        foreach ($unit as $entry) {
            $out[] = $entry;
        }
    }

    return $out;
}

/**
 * The page number a ?comments_page= value asks for: a whole number above 0,
 * or a string of one to six digits naming one. Anything else (0, a sign,
 * spaces, an exponent, more digits, an array, a bool) is 0, no page. Pure.
 *
 * @param mixed $value
 * @return int
 */
function pg_comments_widget_page_param($value)
{
    if (is_int($value)) {
        return ($value > 0) ? $value : 0;
    }

    if (is_string($value) && preg_match('/^[0-9]{1,6}$/', $value)) {
        return max(0, (int) $value);
    }

    return 0;
}

/**
 * The page links of a thread showing page $page of $pages, for a design
 * that builds them as a list (source paging.pages, widgets_lists_paging.php):
 * 'tokens' (^^__page_number^^, ^^__prev_page_url^^, ^^__next_page_url^^ ...,
 * escaped once), 'flags' (has_prev_page, has_next_page, has_more_pages) and
 * 'rows' for pg_sw_list_publish(). Every link ends at the comments' anchor,
 * as the comment_pagination section's links do.
 *
 * @param mixed  $page
 * @param mixed  $pages
 * @param string $param  the page parameter (pg_product_question_list_names())
 * @param string $anchor the list's anchor
 * @return array
 */
function pg_comments_widget_paging($page, $pages, $param = 'comments_page', $anchor = 'software_comments')
{
    $page = is_scalar($page) ? (int) $page : 1;
    $pages = is_scalar($pages) ? (int) $pages : 1;
    $paging = pg_sw_list_paging($param, $page, $pages, $anchor);

    return array(
        'tokens' => $paging['tokens'],
        'flags' => $paging['flags'],
        'rows' => pg_sw_list_paging_rows($param, $page, $pages, $anchor),
    );
}

/**
 * One page of a thread's entries. Pure.
 *
 * A page holds $per_page units: an entry at depth 0 with the replies drawn
 * under it (pg_comments_widget_order()), so a reply is never cut from its
 * comment. $per_page 0 (or anything that is not a whole number above 0) puts
 * every entry on one page. The page is $requested (a whole number above 0,
 * a page past the end reads as the last), else the page of the unit that
 * holds the entry whose id is $comment_id, else the first. Entries that are
 * not arrays are skipped.
 *
 * @param mixed $entries     pg_comments_widget_order()
 * @param mixed $per_page
 * @param mixed $requested   pg_comments_widget_page_param()
 * @param mixed $comment_id  the comment the address names (?comment=), 0
 * @return array 'page', 'pages', 'entries' (that page's, in order), 'ids'
 *               (id => true for each of them)
 */
function pg_comments_widget_paginate($entries, $per_page, $requested, $comment_id)
{
    $units = array();

    foreach ((is_array($entries) ? $entries : array()) as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $depth = isset($entry['depth']) ? (int) $entry['depth'] : 0;

        if (($depth === 0) || !$units) {
            $units[] = array($entry);
        } else {
            $units[count($units) - 1][] = $entry;
        }
    }

    $per = (is_int($per_page) && ($per_page > 0)) ? $per_page : 0;
    $pages = $per ? max(1, (int) ceil(count($units) / $per)) : 1;
    $page = 1;

    if (is_int($requested) && ($requested > 0)) {
        $page = min($requested, $pages);
    } elseif ($per && is_int($comment_id) && ($comment_id > 0)) {
        foreach ($units as $u => $unit) {
            foreach ($unit as $entry) {
                if (isset($entry['id']) && ((int) $entry['id'] === $comment_id)) {
                    $page = (int) floor($u / $per) + 1;
                    break 2;
                }
            }
        }
    }

    $out = array('page' => $page, 'pages' => $pages, 'entries' => array(), 'ids' => array());

    foreach (($per ? array_slice($units, ($page - 1) * $per, $per) : $units) as $unit) {
        foreach ($unit as $entry) {
            $out['entries'][] = $entry;

            if (isset($entry['id'])) {
                $out['ids'][(int) $entry['id']] = true;
            }
        }
    }

    return $out;
}

/**
 * The "Show more comments" control that takes the page links' place when a
 * long thread grows by one link (long_thread 'more'): a link to the next
 * page, ending at the list's anchor, which the browser draws under the list
 * (software.init_comment_actions()); without script it opens that page. ''
 * when $url is '' (the last page). Pure.
 *
 * @param mixed $url    the next page's address, raw
 * @param mixed $anchor the list's anchor (pg_product_question_list_names())
 * @return string
 */
function pg_comments_widget_more_html($url, $anchor)
{
    $url = (is_scalar($url) && !is_bool($url)) ? (string) $url : '';

    if ($url === '') {
        return '';
    }

    $anchor = (is_string($anchor) && ($anchor !== '')) ? $anchor : 'software_comments';

    return '<div class="pg-comments-more text-center my-3">'
        . '<a class="btn btn-outline-secondary btn-sm" href="' . h($url) . '" rel="nofollow" data-pg-comments-more="' . h($anchor) . '">'
        . h(lang('Show more comments')) . '</a></div>';
}

/**
 * Which replies of a page's entries are drawn closed. Pure.
 *
 * A unit is an entry at depth 0 with the replies drawn under it
 * (pg_comments_widget_order()). With $shown above 0, the first $shown
 * replies of a unit, in the order drawn, are open and the others closed:
 * they stay in the page, hidden, until the visitor opens them
 * (comment_open_replies). Nothing of a unit is closed when its top-level
 * comment is $open_id (?comment_replies=, the control's own link). The
 * reply $keep_id names (?comment=: a permalink, or the comment just
 * written) is never closed, nor are the replies it sits under. $shown 0 (or
 * anything that is not a whole number above 0) closes nothing; in the flat
 * layout every entry is a unit of its own, so nothing is closed there.
 *
 * Each entry comes back with 'closed' (the id of its unit's top-level
 * comment when the entry is closed, else 0) and 'closed_replies' (on a
 * top-level entry, how many of its replies are closed; 0 on the others).
 * Entries that are not arrays are skipped.
 *
 * @param mixed $entries pg_comments_widget_paginate()'s 'entries'
 * @param mixed $shown   pg_comments_widget_options()'s replies_shown
 * @param mixed $open_id the top-level comment whose replies are all open
 * @param mixed $keep_id the comment the address names
 * @return array
 */
function pg_comments_widget_close_replies($entries, $shown, $open_id, $keep_id)
{
    $shown = (is_int($shown) && ($shown > 0)) ? $shown : 0;
    $open_id = is_int($open_id) ? $open_id : 0;
    $keep_id = is_int($keep_id) ? $keep_id : 0;
    $units = array();

    foreach ((is_array($entries) ? $entries : array()) as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $entry['closed'] = 0;
        $entry['closed_replies'] = 0;

        if (((isset($entry['depth']) ? (int) $entry['depth'] : 0) === 0) || !$units) {
            $units[] = array($entry);
        } else {
            $units[count($units) - 1][] = $entry;
        }
    }

    $out = array();

    foreach ($units as $unit) {
        $root_id = isset($unit[0]['id']) ? (int) $unit[0]['id'] : 0;

        if ($shown && (count($unit) - 1 > $shown) && ($root_id > 0) && ($root_id !== $open_id)) {
            // The reply the address names and every reply it sits under.
            $parent_of = array();

            foreach ($unit as $entry) {
                $parent_of[isset($entry['id']) ? (int) $entry['id'] : 0] = isset($entry['parent_id']) ? (int) $entry['parent_id'] : 0;
            }

            $kept = array();

            for ($id = $keep_id; ($id > 0) && isset($parent_of[$id]) && !isset($kept[$id]); $id = $parent_of[$id]) {
                $kept[$id] = true;
            }

            for ($i = $shown + 1, $n = count($unit); $i < $n; $i++) {
                $id = isset($unit[$i]['id']) ? (int) $unit[$i]['id'] : 0;

                if (!isset($kept[$id])) {
                    $unit[$i]['closed'] = $root_id;
                    $unit[0]['closed_replies']++;
                }
            }
        }

        foreach ($unit as $entry) {
            $out[] = $entry;
        }
    }

    return $out;
}

/**
 * A comment's time said as how long ago, short: "now" under a minute, then
 * "5 min", "2 h", "3 d", and from a week on $date (the date). A moment in
 * the future (a clock set wrong) reads as now. Pure; the words come from
 * $words (now, min, h, d: each with {n} for the number but now), as
 * pg_comments_widget_time_words() gives them.
 *
 * @param mixed $seconds how long ago, in seconds
 * @param mixed $date    the date, written from a week on
 * @param array $words
 * @return string
 */
function pg_comments_widget_short_time($seconds, $date, $words)
{
    $seconds = (is_int($seconds) || (is_string($seconds) && is_numeric($seconds)) || is_float($seconds)) ? max(0, (int) $seconds) : 0;
    $word = function ($key, $n = 0) use ($words) {
        $text = (is_array($words) && isset($words[$key]) && is_string($words[$key])) ? $words[$key] : '';

        return str_replace('{n}', (string) $n, $text);
    };

    if ($seconds < 60) {
        return $word('now');
    }

    if ($seconds < 3600) {
        return $word('min', intdiv($seconds, 60));
    }

    if ($seconds < 86400) {
        return $word('h', intdiv($seconds, 3600));
    }

    if ($seconds < 604800) {
        return $word('d', intdiv($seconds, 86400));
    }

    return is_scalar($date) ? (string) $date : '';
}

/**
 * The words pg_comments_widget_short_time() and the browser say a comment's
 * time with, in the visitor's language.
 *
 * @return array now, min, h, d
 */
function pg_comments_widget_time_words()
{
    return array(
        'now' => lang('now'),
        'min' => str_replace('{var:1}', '{n}', lang('{var:1} min')),
        'h' => str_replace('{var:1}', '{n}', lang('{var:1} h')),
        'd' => str_replace('{var:1}', '{n}', lang('{var:1} d')),
    );
}

/**
 * One comment's likes as the widget draws them. Pure. While the page takes
 * no likes ($likes_on false: the widget's Likes switch is off, or
 * pg_comment_likes_page_decision() refuses the page) the count is 0 and
 * nothing is liked or offered. Otherwise:
 *
 * - count: the comment's like_count, never below 0.
 * - liked: the member signed in ($user_id above 0) is in $liked_ids.
 * - control: the like control is drawn: the comment is published, and the
 *   visitor is signed out (the control leads to the sign-in page) or is a
 *   member who did not write it (pg_comment_like_refusal()'s own). A
 *   comment's writer sees only the count.
 *
 * @param mixed $row       the comment row: id, published, user_id (its
 *                         writer's account), like_count
 * @param mixed $likes_on
 * @param mixed $user_id   the member signed in, 0 for none
 * @param mixed $liked_ids comment id => true, the member's likes
 * @return array 'count' (int), 'liked' (bool), 'control' (bool)
 */
function pg_comments_widget_like_row($row, $likes_on, $user_id, $liked_ids)
{
    $out = array('count' => 0, 'liked' => false, 'control' => false);

    if (($likes_on !== true) || !is_array($row)) {
        return $out;
    }

    $user_id = (is_int($user_id) && ($user_id > 0)) ? $user_id : 0;
    $id = _pg_comments_row_int($row, 'id');
    $writer = _pg_comments_row_int($row, 'user_id');
    $out['count'] = max(0, _pg_comments_row_int($row, 'like_count'));
    $out['liked'] = ($user_id > 0) && ($id > 0) && is_array($liked_ids) && !empty($liked_ids[$id]);
    $out['control'] = ($id > 0) && (_pg_comments_row_text($row, 'published') === '1')
        && (($user_id === 0) || ($writer !== $user_id));

    return $out;
}

/**
 * The writer's own form in place of a comment's words. Pure.
 *
 * - 'edit': the words in a textarea with Save and Cancel; on a page that
 *   holds comments for approval ($data held) one line says the comment
 *   waits for approval again once saved.
 * - 'delete': the words, then "Delete this comment?" with Delete and
 *   Cancel: the one question a delete asks.
 *
 * Both post to comment_own.php ($data action_url) with the comment's id,
 * the action and $data hidden_html (the token, send_to); the form names the
 * comment and its permalink ($data comment_url) for the browser, which
 * sends it in place and draws the comment again. Cancel is a link to the
 * thread without the form ($data cancel_url). Every value is escaped here;
 * the result is the raw value of ^^__comment_message_html^^.
 *
 * @param string $mode 'edit' or 'delete'
 * @param array  $data action_url, hidden_html, comment_id, message (raw
 *                     text), message_html (the words as drawn), cancel_url,
 *                     comment_url, held
 * @return string
 */
function pg_comments_own_form_html($mode, $data)
{
    $data = is_array($data) ? $data : array();
    $text = function ($key) use ($data) {
        return (isset($data[$key]) && is_scalar($data[$key])) ? (string) $data[$key] : '';
    };
    $id = (int) $text('comment_id');
    $edit = ($mode === 'edit');
    $html = '<form method="post" action="' . h($text('action_url')) . '" class="pg-comment-own-form" data-pg-comment-own-form="' . $id . '"'
        . ' data-pg-comment-url="' . h($text('comment_url')) . '">'
        . $text('hidden_html')
        . '<input type="hidden" name="comment_id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . ($edit ? 'edit' : 'delete') . '">';

    if ($edit) {
        $html .= '<label class="visually-hidden" for="pg-comment-edit-' . $id . '">' . h(lang('Edit your comment')) . '</label>'
            . '<textarea class="form-control mb-2" id="pg-comment-edit-' . $id . '" name="message" rows="4" required>' . h($text('message')) . '</textarea>'
            . (!empty($data['held']) ? '<p class="small text-body-secondary mb-2">' . h(lang('Once saved, your comment waits for approval again before others see it.')) . '</p>' : '')
            . '<button type="submit" class="btn btn-primary btn-sm">' . h(lang('Save')) . '</button>';
    } else {
        $html .= '<div class="mb-2">' . $text('message_html') . '</div>'
            . '<p class="mb-2">' . h(lang('Delete this comment?')) . '</p>'
            . '<button type="submit" class="btn btn-primary btn-sm">' . h(lang('Delete')) . '</button>';
    }

    return $html . ' <a class="btn btn-link btn-sm" href="' . h($text('cancel_url')) . '" rel="nofollow" data-pg-comment-own-cancel="' . $id . '">'
        . h(lang('Cancel')) . '</a></form>';
}

/**
 * Give every like control of one comment's markup that is pressed
 * (data-pg-comment-like with aria-pressed="true", as the row template
 * writes them) the class pg-comment-liked, joined to its class attribute or
 * as one, for the design to style. Other markup is left as it was. A
 * record's like control (includes/fn/record_likes.php) names its own
 * attribute and class. Pure.
 *
 * @param mixed  $html
 * @param string $attribute
 * @param string $class
 * @return mixed
 */
function pg_comments_like_pressed_class($html, $attribute = 'data-pg-comment-like', $class = 'pg-comment-liked')
{
    if (!is_string($html) || (strpos($html, $attribute . '=') === false)) {
        return $html;
    }

    // Possessive: a "<" in a long script is read to the next ">", and a
    // pattern that remembers each character on the way runs out of its stack.
    $marked = preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>/', function ($m) use ($attribute, $class) {
        if (!preg_match('/\s' . $attribute . '="[0-9]+"/', $m[2]) || !preg_match('/\saria-pressed="true"/', $m[2])) {
            return $m[0];
        }

        if (preg_match('/\sclass="([^"]*)"/', $m[2], $c)) {
            $words = preg_split('/\s+/', trim($c[1] . ' ' . $class), -1, PREG_SPLIT_NO_EMPTY);
            $attrs = str_replace($c[0], ' class="' . implode(' ', array_unique($words)) . '"', $m[2]);
        } else {
            $attrs = $m[2] . ' class="' . $class . '"';
        }

        return '<' . $m[1] . $attrs . '>';
    }, $html);

    return is_string($marked) ? $marked : $html;
}

/**
 * An address on the current page: $path, the current query parameters
 * ($params, _pg_sw_query_params()) except those named in $drop and any that
 * is not a scalar, then the pairs of $add, each name and value urlencode()d
 * as pg_comments_widget_view_urls() writes them; '?' only when there are
 * pairs, '#$fragment' when it is not ''. Raw: the token escape does h().
 * Pure.
 *
 * @param mixed $path
 * @param mixed $params
 * @param mixed $drop     names to leave out
 * @param mixed $add      name => value to add
 * @param mixed $fragment
 * @return string
 */
function pg_comments_widget_page_url($path, $params, $drop, $add, $fragment)
{
    $drop = is_array($drop) ? $drop : array();
    $pairs = array();

    foreach ((is_array($params) ? $params : array()) as $name => $value) {
        if (in_array((string) $name, $drop, true) || !is_scalar($value)) {
            continue;
        }

        $pairs[] = urlencode((string) $name) . '=' . urlencode((string) $value);
    }

    foreach ((is_array($add) ? $add : array()) as $name => $value) {
        if (is_scalar($value)) {
            $pairs[] = urlencode((string) $name) . '=' . urlencode((string) $value);
        }
    }

    $fragment = (is_scalar($fragment) && !is_bool($fragment)) ? (string) $fragment : '';

    return (is_scalar($path) ? (string) $path : '')
        . ($pairs ? '?' . implode('&', $pairs) : '')
        . (($fragment !== '') ? '#' . $fragment : '');
}

/**
 * The two addresses of the featured filter: 'all' shows every comment
 * (?comments=all), 'featured' goes back to the featured ones. The current
 * query is kept, except ?comments, the comment an address named (?comment=)
 * and the page of the thread (?comments_page=, ?questions_page=), which belong to another
 * view, and any value that is not a scalar, each name and value
 * urlencode()d as the classic block wrote them. Both end at
 * #software_comments. Raw: the token escape does h().
 *
 * @param mixed $path   the current address without its query
 * @param mixed $params the query parameters (_pg_sw_query_params())
 * @return array 'all', 'featured'
 */
function pg_comments_widget_view_urls($path, $params)
{
    $query = '';

    foreach ((is_array($params) ? $params : array()) as $name => $value) {
        if (in_array((string) $name, array('comments', 'comment', 'comments_page', 'questions_page'), true) || !is_scalar($value)) {
            continue;
        }

        $query .= (($query === '') ? '?' : '&') . urlencode((string) $name) . '=' . urlencode((string) $value);
    }

    $base = (is_scalar($path) ? (string) $path : '') . $query;

    return array(
        'all' => $base . (($query === '') ? '?' : '&') . 'comments=all#software_comments',
        'featured' => $base . '#software_comments',
    );
}

// ============================================================================
// Visibility flags ("Show only when")
// ============================================================================

/**
 * The thread's visibility flags. Pure.
 *
 * Facts: allow_new, signed_in, require_login, search_index, count,
 * featured_view, has_featured, featured_mode, staff, name_mode ('typed',
 * 'chosen', 'fixed'), rating_on, files_on, watching_on, pages (the thread's
 * pages, default 1), replying (the form answers a comment), is_watcher,
 * submitter_notified (the record's submitter, told of new comments anyway),
 * manage_watchers (may manage the thread's watchers), email (drawn in a
 * comment e-mail), review_refusal (why a product's review form is not
 * offered: pg_review_eligibility()'s 'sign_in', 'not_bought', 'reviewed',
 * '' when it is), item (the thread is a product's, product group's or
 * event's: pg_comment_address_item()), review (it is a product's reviews:
 * pg_review_gate_applies()). The search index stores what a visitor who is
 * not signed in reads: no form, no sign-in note, no staff, no watch box.
 *
 * - is_watching / not_watching: watching on for the page, signed in and not
 *   the record's submitter (who is told anyway and is not asked, as on the
 *   classic block); one of them by is_watcher.
 * - can_manage_watchers: watching on, signed in, manage_watchers.
 * - A product's review form: 'sign_in' asks a visitor to sign in as a
 *   required login does (must_sign_in); 'not_bought' and 'reviewed' close
 *   the form for this visitor (comments_closed, no comments_open, no
 *   can_comment), so a design shows the reason where it shows the closed
 *   message (__comments_closed_message carries it).
 * - is_item_thread / is_review_thread: the thread is an item's, a product's
 *   reviews (verified buyers only, newest first); they follow the facts.
 * - is_email: the widget draws one comment in a comment e-mail
 *   (_pg_comments_widget_email()). The e-mail has no visitor and no form:
 *   every visitor, form, open-or-closed, featured and paging flag is false;
 *   has_comments, rating_on, files_on and watching_on follow the facts.
 *
 * @param mixed $facts
 * @return array the 25 thread flags
 */
function pg_comments_widget_thread_flags($facts)
{
    $facts = is_array($facts) ? $facts : array();
    $on = function ($key) use ($facts) {
        return !empty($facts[$key]);
    };

    $search = $on('search_index');
    $email = $on('email');
    $allow_new = $on('allow_new');
    $signed_in = $on('signed_in') && !$search && !$email;
    $refusal = (isset($facts['review_refusal']) && is_string($facts['review_refusal'])) ? $facts['review_refusal'] : '';
    $must_sign_in = $allow_new && !$on('signed_in') && ($on('require_login') || ($refusal === 'sign_in')) && !$search && !$email;
    $review_closed = $allow_new && in_array($refusal, array('not_bought', 'reviewed'), true) && !$search && !$email;
    $can_comment = $allow_new && !$must_sign_in && !$review_closed && !$search && !$email;
    $count = (isset($facts['count']) && is_scalar($facts['count']) && !is_bool($facts['count'])) ? (int) $facts['count'] : 0;
    $mode = (isset($facts['featured_mode']) && is_string($facts['featured_mode'])) ? $facts['featured_mode'] : 'first';
    $name_mode = (isset($facts['name_mode']) && is_string($facts['name_mode'])) ? $facts['name_mode'] : '';
    $pages = (isset($facts['pages']) && is_scalar($facts['pages']) && !is_bool($facts['pages'])) ? (int) $facts['pages'] : 1;
    $can_watch = $on('watching_on') && $signed_in && !$on('submitter_notified');

    $comments_thread_flags = array(
        'comments_open' => $allow_new && !$review_closed && !$email,
        'comments_closed' => (!$allow_new || $review_closed) && !$email,
        'can_comment' => $can_comment,
        'must_sign_in' => $must_sign_in,
        'is_signed_in' => $signed_in,
        'is_signed_out' => !$signed_in && !$email,
        'has_comments' => ($count > 0),
        'no_comments' => ($count === 0),
        'featured_view' => $on('featured_view') && !$email,
        'has_featured' => ($mode !== 'none') && $on('has_featured') && !$email,
        'is_staff' => $on('staff') && !$search && !$email,
        'name_is_typed' => $can_comment && ($name_mode === 'typed'),
        'name_is_chosen' => $can_comment && ($name_mode === 'chosen'),
        'name_is_fixed' => $can_comment && ($name_mode === 'fixed'),
        'rating_on' => $on('rating_on'),
        'files_on' => $on('files_on'),
        'watching_on' => $on('watching_on'),
        'has_more_pages' => ($pages > 1) && !$email,
        'is_replying' => $can_comment && $on('replying'),
        'is_watching' => $can_watch && $on('is_watcher'),
        'not_watching' => $can_watch && !$on('is_watcher'),
        'can_manage_watchers' => $on('watching_on') && $signed_in && $on('manage_watchers'),
        'is_email' => $email,
        'is_item_thread' => $on('item') || $on('review'),
        'is_review_thread' => $on('review'),
    );

    return $comments_thread_flags;
}

/**
 * A row column as a string, '' when it is missing or not a value.
 *
 * @param mixed  $row
 * @param string $key
 * @return string
 */
function _pg_comments_row_text($row, $key)
{
    return (is_array($row) && isset($row[$key]) && is_scalar($row[$key]) && !is_bool($row[$key])) ? (string) $row[$key] : '';
}

/**
 * One comment's visibility flags. Pure.
 *
 * $state: is_staff, sees_pending (staff or the record's form editor),
 * own_ids (this browser session's comments), rating_on, badge_label (the
 * site's). A column that is missing or not a value reads as off.
 *
 * - comment_is_own_pending: waiting for approval, not scheduled, and posted
 *   in this session.
 * - comment_is_scheduled: shown only to who sees pending comments.
 * - comment_is_root / comment_is_reply: drawn at depth 0, or deeper ($place
 *   'depth', a whole number from 0; anything else reads 0). In the flat
 *   layout every comment is drawn at depth 0.
 * - comment_has_image: the attached file is a photo (pg_comment_file_is_image()).
 * - comment_has_quote: it quotes the comment it answers ($place 'quoted').
 * - comment_has_replies: replies answer it ($place 'replies' above 0).
 * - comment_has_closed_replies: some of its replies are drawn closed
 *   ($place 'closed_replies' above 0, pg_comments_widget_close_replies()).
 * - comment_has_likes: members liked it ($place 'likes' above 0; 0 while
 *   the widget's Likes switch is off, pg_comments_widget_like_row()).
 * - comment_liked_by_me: the member signed in liked it ($place 'liked').
 * - comment_is_edited: its writer changed it after writing it ($place
 *   'edited', pg_comment_own_edited()).
 * - comment_is_mine: the visitor wrote it and may edit or delete it ($place
 *   'own', pg_comment_own_refusal()).
 *
 * The internal per-row flag the reply control waits for
 * (pg_comment_reply_ok, pg_comments_widget_draw()) is not one of these: the
 * designer does not offer it.
 *
 * @param mixed $row      the comment row
 * @param mixed $featured pg_comments_widget_order()'s 'featured'
 * @param mixed $state
 * @param mixed $place    'depth', 'quoted', 'replies', 'closed_replies' (the
 *                        order's entry), 'likes', 'liked'
 *                        (pg_comments_widget_like_row()), 'edited', 'own'
 * @return array the 20 row flags
 */
function pg_comments_widget_row_flags($row, $featured, $state, $place = null)
{
    $row = is_array($row) ? $row : array();
    $state = is_array($state) ? $state : array();
    $place = is_array($place) ? $place : array();
    $depth = (isset($place['depth']) && is_scalar($place['depth']) && !is_bool($place['depth'])) ? max(0, (int) $place['depth']) : 0;
    $replies = (isset($place['replies']) && is_scalar($place['replies']) && !is_bool($place['replies'])) ? max(0, (int) $place['replies']) : 0;
    $closed = (isset($place['closed_replies']) && is_scalar($place['closed_replies']) && !is_bool($place['closed_replies'])) ? max(0, (int) $place['closed_replies']) : 0;
    $likes = (isset($place['likes']) && is_scalar($place['likes']) && !is_bool($place['likes'])) ? max(0, (int) $place['likes']) : 0;

    $pending = (_pg_comments_row_text($row, 'published') === '0');
    $when = _pg_comments_row_text($row, 'publish_date_and_time');
    $dated = ($when !== '') && ($when !== '0000-00-00 00:00:00');
    $id = _pg_comments_row_int($row, 'id');
    $own = false;

    if ($id > 0 && isset($state['own_ids']) && is_array($state['own_ids'])) {
        foreach ($state['own_ids'] as $own_id) {
            if (is_scalar($own_id) && !is_bool($own_id) && ((int) $own_id === $id)) {
                $own = true;
                break;
            }
        }
    }

    $rating = _pg_comments_row_text($row, 'rating');
    $rating = ($rating !== '' && is_numeric($rating)) ? (int) $rating : 0;
    $badge_label = (isset($state['badge_label']) && is_scalar($state['badge_label'])) ? (string) $state['badge_label'] : '';

    $comments_row_flags = array(
        'comment_is_featured' => (bool) $featured,
        'comment_is_pending' => $pending,
        'comment_is_own_pending' => $pending && $own && !$dated,
        'comment_is_scheduled' => !empty($state['sees_pending']) && $pending && $dated,
        'comment_has_rating' => !empty($state['rating_on']) && ($rating >= 1) && ($rating <= 5),
        'comment_has_file' => (_pg_comments_row_text($row, 'file_name') !== ''),
        'comment_has_image' => pg_comment_file_is_image(_pg_comments_row_text($row, 'file_name')),
        // The answer to a product question is marked as the shop's.
        'comment_has_badge' => (_pg_comments_row_text($row, 'kind') === 'answer') || ((_pg_comments_row_text($row, 'user_badge') === '1')
            && ((_pg_comments_row_text($row, 'user_badge_label') !== '') || ($badge_label !== ''))),
        'comment_is_verified' => ((int) _pg_comments_row_text($row, 'verified_order_id') > 0),
        'comment_has_seller_reply' => (trim(_pg_comments_row_text($row, 'seller_reply')) !== ''),
        'comment_can_edit' => !empty($state['is_staff']),
        'comment_is_root' => ($depth === 0),
        'comment_is_reply' => ($depth > 0),
        'comment_has_quote' => !empty($place['quoted']),
        'comment_has_replies' => ($replies > 0),
        'comment_has_closed_replies' => ($closed > 0),
        'comment_has_likes' => ($likes > 0),
        'comment_liked_by_me' => (isset($place['liked']) && ($place['liked'] === true)),
        'comment_is_edited' => (isset($place['edited']) && ($place['edited'] === true)),
        'comment_is_mine' => (isset($place['own']) && ($place['own'] === true)),
    );

    return $comments_row_flags;
}

/**
 * The status line of one comment (^^__comment_status^^), as plain text.
 * Pure. The visitor's own comment awaiting approval says so; a pending
 * comment shown to who sees pending comments says "Not Published", with the
 * time it is scheduled for and whether a newer comment cancels it. Anyone
 * else reads ''. $label_lower and $when go into lang() as they are; the
 * token escape does h().
 *
 * @param mixed  $row_flags    pg_comments_widget_row_flags()
 * @param bool   $sees_pending staff or the record's form editor
 * @param string $label_lower  the comment label in lower case
 * @param string $when         when a scheduled comment is published (relative)
 * @param bool   $cancel       a newer comment cancels the schedule
 * @return string
 */
function pg_comments_widget_status_text($row_flags, $sees_pending, $label_lower, $when, $cancel)
{
    $flags = is_array($row_flags) ? $row_flags : array();

    if (!empty($flags['comment_is_own_pending'])) {
        return lang(array('string' => 'Your {var:1} is awaiting approval', 'vars' => $label_lower));
    }

    if ($sees_pending && !empty($flags['comment_is_pending'])) {
        $text = lang('Not Published');

        if (!empty($flags['comment_is_scheduled'])) {
            $text .= ' (' . lang(array('string' => 'scheduled for {var:1}', 'vars' => $when));

            if ($cancel) {
                $text .= ', ' . lang(array('string' => 'unless a new {var:1} is added first', 'vars' => $label_lower));
            }

            $text .= ')';
        }

        return $text;
    }

    return '';
}

// ============================================================================
// Replies, quotes and the links of one comment
// ============================================================================

/**
 * The words of a comment as a reply quotes them (^^__comment_quote^^): plain
 * text, its white space folded into single spaces. A text longer than
 * $limit characters (at least 20, default 160) is cut there, back to the
 * last space when one lies within its last 30 characters, without trailing
 * spaces or marks (. , ; :), and ends with an ellipsis. Raw: the token escape
 * does h() and writes carets as entities. Not text (an array, a bool, null)
 * or text that is not valid UTF-8 reads as ''. Pure.
 *
 * @param mixed $text  the stored message
 * @param mixed $limit
 * @return string
 */
function pg_comments_quote_excerpt($text, $limit = 160)
{
    if (!is_scalar($text) || is_bool($text)) {
        return '';
    }

    $limit = is_int($limit) ? max(20, $limit) : 160;
    $clean = preg_replace('/\s+/u', ' ', (string) $text);

    if (!is_string($clean)) {
        return '';
    }

    $clean = trim($clean);

    if (mb_strlen($clean, 'UTF-8') <= $limit) {
        return $clean;
    }

    $cut = mb_substr($clean, 0, $limit, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');

    if (($space !== false) && ($space >= $limit - 30)) {
        $cut = mb_substr($cut, 0, $space, 'UTF-8');
    }

    return rtrim($cut, ' .,;:') . '…';
}

/**
 * The tokens one comment gives about its place in the thread, raw (the
 * token escape does h()). Pure.
 *
 * - __comment_url: the comment's permalink, the current address without
 *   comment, comments_page, comments and reply_to, then comment=<id>, ending
 *   at #c-<id>: it opens the page that holds the comment, featured filter or
 *   not.
 * - __comment_reply_url: the current address with reply_to=<id>, ending at
 *   the widget's form, #software_add_comment by default (it works without the browser's script), when the
 *   visitor may answer the comment ($reply_ok), else ''.
 * - __comment_parent_id, __comment_parent_name (the stored 'Anonymous' or
 *   no name reads lang('Anonymous')), __comment_parent_url (its anchor when it is on
 *   this page, else its permalink): '' for a comment that answers none among
 *   the rows read ($parent null).
 * - __comment_quote: the start of the answered comment's words
 *   (pg_comments_quote_excerpt()) when the entry quotes it, else ''.
 * - __comment_depth, __comment_reply_count: as text.
 *
 * @param mixed $entry          pg_comments_widget_order()'s entry
 * @param mixed $parent         the answered comment's row, or null
 * @param bool  $parent_on_page whether that comment is drawn on this page
 * @param mixed $path           the current address without its query
 * @param mixed $params         the query parameters (_pg_sw_query_params())
 * @param bool  $reply_ok       whether the visitor may answer the comment
 * @param string $anchor        the id of the widget's form
 *                              (pg_product_question_form_names())
 * @return array
 */
function pg_comments_widget_link_values($entry, $parent, $parent_on_page, $path, $params, $reply_ok, $anchor = 'software_add_comment')
{
    $entry = is_array($entry) ? $entry : array();
    $id = _pg_comments_row_int($entry, 'id');
    $parent_id = is_array($parent) ? _pg_comments_row_int($parent, 'id') : 0;
    $parent_name = ($parent_id > 0) ? _pg_comments_row_text($parent, 'name') : '';
    $permalink = function ($comment_id) use ($path, $params) {
        return pg_comments_widget_page_url($path, $params, array('comment', 'comments_page', 'questions_page', 'comments', 'reply_to', 'comment_replies'), array('comment' => $comment_id), 'c-' . $comment_id);
    };

    $comment_links = array(
        '__comment_url' => $permalink($id),
        '__comment_reply_url' => $reply_ok ? pg_comments_widget_page_url($path, $params, array('reply_to'), array('reply_to' => $id), (string) $anchor) : '',
        '__comment_parent_id' => ($parent_id > 0) ? (string) $parent_id : '',
        '__comment_parent_name' => ($parent_id > 0) ? pg_comment_display_name($parent_name) : '',
        '__comment_parent_url' => ($parent_id > 0) ? ($parent_on_page ? '#c-' . $parent_id : $permalink($parent_id)) : '',
        '__comment_quote' => (!empty($entry['quoted']) && ($parent_id > 0)) ? pg_comments_quote_excerpt(_pg_comments_row_text($parent, 'message')) : '',
        '__comment_depth' => (string) _pg_comments_row_int($entry, 'depth'),
        '__comment_reply_count' => (string) _pg_comments_row_int($entry, 'replies'),
    );

    return $comment_links;
}

// ============================================================================
// Pieces of markup the renderer builds
// ============================================================================

/**
 * A 16px star, filled or not: the drawings the classic block uses, hidden
 * from screen readers.
 *
 * @param bool $filled
 * @return string
 */
function _pg_comments_star_svg($filled)
{
    if ($filled) {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-star-fill" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z"/></svg>';
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-star" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.866 14.85c-.078.444.36.791.746.593l4.39-2.256 4.389 2.256c.386.198.824-.149.746-.592l-.83-4.73 3.522-3.356c.33-.314.16-.888-.282-.95l-4.898-.696L8.465.792a.513.513 0 0 0-.927 0L5.354 5.12l-4.898.696c-.441.062-.612.636-.283.95l3.523 3.356-.83 4.73zm4.905-2.767-3.686 1.894.694-3.957a.565.565 0 0 0-.163-.505L1.71 6.745l4.052-.576a.525.525 0 0 0 .393-.288L8 2.223l1.847 3.658a.525.525 0 0 0 .393.288l4.052.575-2.906 2.77a.565.565 0 0 0-.163.506l.694 3.957-3.686-1.894a.503.503 0 0 0-.461 0z"/></svg>';
}

/**
 * A rating 1-5 as a whole number, 0 for anything else.
 *
 * @param mixed $rating
 * @return int
 */
function _pg_comments_rating_value($rating)
{
    if (is_int($rating)) {
        $n = $rating;
    } elseif (is_string($rating) && ($rating !== '') && ctype_digit($rating)) {
        $n = (int) $rating;
    } else {
        return 0;
    }

    return (($n >= 1) && ($n <= 5)) ? $n : 0;
}

/**
 * What a comment's stars say once to a screen reader
 * (^^__comment_rating_label^^, the stars part's aria-label): "Rated N out
 * of 5". '' for a rating outside 1-5.
 *
 * @param mixed $rating
 * @return string
 */
function pg_comments_rating_label($rating)
{
    $n = _pg_comments_rating_value($rating);

    return ($n === 0) ? '' : lang(array('string' => 'Rated {var:1} out of 5', 'vars' => $n));
}

/**
 * Give one comment's markup its anchor: the first element (after leading
 * whitespace and comments) gets id="c-<id>", in place of any id it had.
 * Run after pg_sw_uniquify_row_ids(), so the anchor e-mails and share links
 * point at is never suffixed. With $depth (a whole number from 0, or a
 * string of digits), data-pg-comment-depth="<depth>" follows the id, in
 * place of one the design wrote, so a design may indent replies with CSS of
 * its own. Markup without an element, or an id that is not a whole number
 * above 0, comes back as it was.
 *
 * @param mixed $html
 * @param mixed $comment_id
 * @param mixed $depth
 * @return mixed
 */
function pg_comments_row_root_id($html, $comment_id, $depth = null)
{
    $id = (is_int($comment_id) || (is_string($comment_id) && ($comment_id !== '') && ctype_digit($comment_id))) ? (int) $comment_id : 0;

    if (($id <= 0) || !is_string($html)) {
        return $html;
    }

    if (!preg_match('/^(\s*(?:<!--.*?-->\s*)*)<([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $html, $m)) {
        return $html;
    }

    $level = null;

    if (is_int($depth) && ($depth >= 0)) {
        $level = $depth;
    } elseif (is_string($depth) && ($depth !== '') && ctype_digit($depth)) {
        $level = (int) $depth;
    }

    $replaced = ($level === null) ? array('id') : array('id', 'data-pg-comment-depth');

    // Walk the attributes one by one, so an "id=" inside another value is
    // left alone.
    $attrs = preg_replace_callback('/(\s+)([^\s=\/>"\']+)(\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', function ($a) use ($replaced) {
        return in_array(strtolower($a[2]), $replaced, true) ? '' : $a[0];
    }, $m[3]);

    $own = ' id="c-' . $id . '"' . (($level === null) ? '' : ' data-pg-comment-depth="' . $level . '"');

    return $m[1] . '<' . $m[2] . $own . $attrs . '>' . substr($html, strlen($m[0]));
}

/**
 * Point the links of one comment's markup at comment anchors again:
 * pg_sw_uniquify_row_ids() gave every href="#..." the row's suffix, but a
 * comment's anchor (id="c-<id>", pg_comments_row_root_id()) never carries
 * one, so href="#c-<number><this row's suffix>" loses the suffix. Links to
 * the design's own ids keep theirs. Markup that is not a string comes back
 * as it was.
 *
 * @param mixed $html
 * @param mixed $widget_id
 * @param mixed $row_id
 * @return mixed
 */
function pg_comments_row_anchor_links($html, $widget_id, $row_id)
{
    if (!is_string($html) || ($html === '')) {
        return $html;
    }

    $suffix = '_pgw' . (int) $widget_id . 'r' . (int) $row_id;

    return preg_replace('/href="#(c-[0-9]+)' . preg_quote($suffix, '/') . '"/', 'href="#$1"', $html);
}

/**
 * Add attributes and a class to the first element of one comment's markup
 * (after leading whitespace and comments), as pg_comments_row_root_id()
 * finds it: each of $attrs (name => value; '' writes the bare name) in
 * place of one the design wrote, and $class joined to its class attribute,
 * or as one. A closed reply gets hidden, data-pg-comment-closed and d-none
 * this way (a display class such as d-flex beats Bootstrap's [hidden]).
 * Names that are not plain attribute names are skipped; values are
 * escaped. Markup without an element comes back as it was. Pure.
 *
 * @param mixed  $html
 * @param array  $attrs
 * @param string $class
 * @return mixed
 */
function pg_comments_row_attrs($html, $attrs, $class = '')
{
    if (!is_string($html) || !preg_match('/^(\s*(?:<!--.*?-->\s*)*)<([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $html, $m)) {
        return $html;
    }

    $own = array();

    foreach ((is_array($attrs) ? $attrs : array()) as $name => $value) {
        if (is_string($name) && preg_match('/^[a-z][a-z0-9-]*$/', $name) && is_scalar($value)) {
            $own[$name] = (string) $value;
        }
    }

    $class = is_string($class) ? trim($class) : '';
    $had_class = false;
    $rest = preg_replace_callback('/(\s+)([^\s=\/>"\']+)(\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', function ($a) use ($own, $class, &$had_class) {
        $name = strtolower($a[2]);

        if (isset($own[$name])) {
            return '';
        }

        if (($name === 'class') && ($class !== '') && !$had_class) {
            $had_class = true;
            $value = '';

            foreach (array(4, 5, 6) as $i) {
                if (isset($a[$i]) && ($a[$i] !== '')) {
                    $value = $a[$i];
                }
            }

            $words = preg_split('/\s+/', trim($value . ' ' . $class), -1, PREG_SPLIT_NO_EMPTY);

            return ' class="' . h(implode(' ', array_unique($words))) . '"';
        }

        return $a[0];
    }, $m[3]);
    $add = '';

    foreach ($own as $name => $value) {
        $add .= ' ' . $name . (($value === '') ? '' : '="' . h($value) . '"');
    }

    if (($class !== '') && !$had_class) {
        $add .= ' class="' . h($class) . '"';
    }

    return $m[1] . '<' . $m[2] . $rest . $add . '>' . substr($html, strlen($m[0]));
}

/**
 * Escape a comments token map once: pg_sw_escape_token_values() (h() for
 * plain text, pg_defuse_php_tags() for the raw keys), then every caret as
 * &#94;, so a visitor's text cannot form a ^^token^^ that a later fill or the
 * sweep would act on. A value is never escaped twice.
 *
 * @param mixed $values token => raw value
 * @return array
 */
function pg_comments_widget_escape($values)
{
    if (!is_array($values)) {
        return array();
    }

    $out = array();

    foreach (pg_sw_escape_token_values($values) as $key => $value) {
        $out[$key] = str_replace('^', '&#94;', (string) $value);
    }

    return $out;
}

// ============================================================================
// Which thread a page shows
// ============================================================================

/**
 * Whether a page keeps its classic comments block, so a comments widget on
 * it neither draws nor claims the thread. Pure.
 *
 * Only a legacy form item view page: it shows the record its own settings
 * pick (?r= or the search index's form id), and add_comment.php takes any
 * record there. A catalog, catalog detail or calendar event view page is
 * drawn by the widget, which reads the product, product group or event in
 * the address as the classic block does (pg_comment_address_item()); with
 * a top-level form_item_view widget, that record's thread. A record widget
 * does not change the answer.
 *
 * @param mixed $page_type         the page row's page_type
 * @param bool  $has_record_widget pg_sw_record_comment_context() found one
 * @return bool
 */
function pg_comments_widget_classic_thread($page_type, $has_record_widget)
{
    return is_string($page_type) && ($page_type === 'form item view');
}

/**
 * Whether a page carries a form_item_view widget below its top level: inside
 * a shared component or another widget. Pure; pg_comments_page_nested_record()
 * reads the components.
 *
 * Walks breadth-first from the page's own placements ($top, depth 0) through
 * $children (component id => the component ids its tree places), each
 * component once, at most 8 levels down. A record widget on the page itself
 * is the one pg_sw_record_comment_context() reads, so only one reached at
 * depth 1 or more counts: the widget cannot tell which record such a page
 * shows, and prints nothing.
 *
 * @param mixed $top      component ids placed on the page
 * @param mixed $children component id => list of component ids
 * @param mixed $types    component id => its regionType ('' for none)
 * @return bool
 */
function pg_comments_nested_record_decision($top, $children, $types)
{
    $children = is_array($children) ? $children : array();
    $types = is_array($types) ? $types : array();
    $queue = array();
    $seen = array();

    foreach ((is_array($top) ? $top : array()) as $id) {
        $id = (is_scalar($id) && !is_bool($id)) ? (int) $id : 0;

        if (($id > 0) && !isset($seen[$id])) {
            $seen[$id] = true;
            $queue[] = array($id, 0);
        }
    }

    for ($i = 0; $i < count($queue); $i++) {
        list($id, $depth) = $queue[$i];

        if (($depth >= 1) && isset($types[$id]) && ($types[$id] === 'form_item_view')) {
            return true;
        }

        if ($depth >= 8 || !isset($children[$id]) || !is_array($children[$id])) {
            continue;
        }

        foreach ($children[$id] as $child) {
            $child = (is_scalar($child) && !is_bool($child)) ? (int) $child : 0;

            if (($child > 0) && !isset($seen[$child])) {
                $seen[$child] = true;
                $queue[] = array($child, $depth + 1);
            }
        }
    }

    return false;
}

/**
 * Whether the fixed comments block has to bring the page's own System region
 * along: the thread is read where that region is drawn, so without one the
 * block stays empty. A page with no System region at all needs it, and so
 * does a page of a classic type that only draws other pages' regions (a blog
 * post with the list in its side column), whose own region a widget stands
 * in for. A region that names the page itself is its own one. A standard page
 * that draws another page's region stays as it is. Pure.
 *
 * @param string $content    the page's text before its System regions are drawn
 * @param string $page_type
 * @param string $page_name
 * @return bool
 */
function pg_comments_block_needs_region($content, $page_type, $page_name = '')
{
    $content = (string) $content;

    if ((strpos($content, '<system>') === false) && (strpos($content, '<system ') === false)) {
        return true;
    }

    if (((string) $page_name !== '') && (strpos($content, '<system>' . $page_name . '</system>') !== false)) {
        return false;
    }

    return !in_array((string) $page_type, array('', 'standard'), true) && !preg_match('~<system>\s*</system>~i', $content);
}

/**
 * What one tree places: the shared components and widgets (id => number of
 * placements) and the fixed comments blocks (regions of type comments_block).
 * A placement is not walked into: what a component places is its own tree's
 * (pg_comments_component_census()). Pure.
 *
 * @param mixed $tree
 * @return array 'refs' => id => placements, 'blocks' => int
 */
function pg_comments_tree_census($tree)
{
    $census = array('refs' => array(), 'blocks' => 0);
    _pg_comments_census_walk($tree, $census, 0);

    return $census;
}

/**
 * pg_comments_tree_census()'s walk.
 *
 * @param mixed $node
 * @param array $census
 * @param int   $depth
 */
function _pg_comments_census_walk($node, &$census, $depth)
{
    if (!is_array($node) || ($depth > 200)) {
        return;
    }

    $type = (isset($node['type']) && is_string($node['type'])) ? $node['type'] : '';
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if ($type === 'shared_ref') {
        $sid = (isset($props['sharedId']) && is_scalar($props['sharedId']) && !is_bool($props['sharedId'])) ? (int) $props['sharedId'] : 0;

        if ($sid > 0) {
            $census['refs'][$sid] = (isset($census['refs'][$sid]) ? $census['refs'][$sid] : 0) + 1;
        }

        return;
    }

    if (($type === 'region') && isset($props['regionType']) && ($props['regionType'] === 'comments_block')) {
        $census['blocks']++;
    }

    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $child) {
            _pg_comments_census_walk($child, $census, $depth + 1);
        }
    }
}

/**
 * The shared components and widgets a page reaches from its own placements
 * ($ids), each read once, breadth first: one query per level, at most 8
 * levels and 500 components, as pg_comments_page_nested_record() always read
 * them.
 *
 * @param mixed $ids the component ids the page places
 * @return array id => array('type' => its kind (pg_sw_widget_kind(): '' for
 *               none, 'comments_recent' for a list of recent comments),
 *               'census' => pg_comments_tree_census() of its tree)
 */
function pg_comments_component_census($ids)
{
    $out = array();
    $asked = array();
    $level = array();

    foreach ((is_array($ids) ? $ids : array()) as $id) {
        $id = (is_scalar($id) && !is_bool($id)) ? (int) $id : 0;

        if ($id > 0) {
            $level[$id] = true;
        }
    }

    $level = array_keys($level);
    $read = 0;

    for ($depth = 0; ($depth < 8) && $level && ($read < 500); $depth++) {
        $now = array();

        foreach ($level as $id) {
            if (!isset($asked[$id])) {
                $asked[$id] = true;
                $now[] = (int) $id;
            }
        }

        if (!$now) {
            break;
        }

        $rows = db_page_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(',', $now) . ")");
        $next = array();

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $id = (int) $row['id'];
            $cfg = json_decode((string) $row['system_region_config'], true);
            $census = pg_comments_tree_census(json_decode((string) $row['tree_json'], true));
            // The kind, so a list of recent comments ('comments_recent') is
            // not counted as a second thread, nor a widget that shows a
            // product's questions ('comments_questions'), which claims apart.
            $kind = pg_sw_widget_kind($cfg);

            if (($kind === 'comments') && (pg_product_question_widget_shows($cfg) === 'questions')) {
                $kind = 'comments_questions';
            }

            $out[$id] = array(
                'type' => $kind,
                'census' => $census,
            );

            foreach (array_keys($census['refs']) as $child) {
                if (!isset($asked[$child])) {
                    $next[$child] = true;
                }
            }

            if (++$read >= 500) {
                break;
            }
        }

        $level = array_keys($next);
    }

    return $out;
}

/**
 * What a page shows of comments, from its own tree's census ($top,
 * pg_comments_tree_census()) and the components it reaches ($components,
 * pg_comments_component_census()). Pure.
 *
 * - widgets: the page's own placements of comments widgets, each counted,
 *   and the comments widgets placed in each component the page reaches
 *   (each component read once, at most 8 levels down). Two placements of one
 *   component that holds a comments widget count that widget once: the
 *   number is an approximation that errs on the low side.
 * - blocks: the fixed comments blocks of the page and of the components it
 *   reaches, except a Catalog Detail's own when a comments widget sits on
 *   the page itself: the Catalog Detail drops that block's frame then.
 * - nested_record: a form_item_view widget below the top level
 *   (pg_comments_nested_record_decision()).
 * - top_record: a form_item_view widget placed on the page itself, the one
 *   whose record the thread is then.
 *
 * @param mixed $top
 * @param mixed $components
 * @return array 'widgets' (int), 'blocks' (int), 'nested_record' (bool),
 *               'top_record' (bool)
 */
function pg_comments_page_census_facts($top, $components)
{
    $top = is_array($top) ? $top : array();
    $components = is_array($components) ? $components : array();
    $refs_of = function ($census) {
        $refs = (is_array($census) && isset($census['refs']) && is_array($census['refs'])) ? $census['refs'] : array();
        $out = array();

        foreach ($refs as $id => $count) {
            if ((int) $id > 0) {
                $out[(int) $id] = (is_scalar($count) && !is_bool($count)) ? max(0, (int) $count) : 0;
            }
        }

        return $out;
    };
    $blocks_of = function ($census) {
        return (is_array($census) && isset($census['blocks']) && is_scalar($census['blocks'])) ? max(0, (int) $census['blocks']) : 0;
    };
    $types = array();
    $children = array();

    foreach ($components as $id => $component) {
        $id = (int) $id;
        $types[$id] = (is_array($component) && isset($component['type']) && is_string($component['type'])) ? $component['type'] : '';
        $children[$id] = $refs_of(is_array($component) && isset($component['census']) ? $component['census'] : null);
    }

    $type = function ($id) use ($types) {
        return isset($types[$id]) ? $types[$id] : '';
    };
    $top_refs = $refs_of($top);
    $widgets = 0;
    $blocks = $blocks_of($top);
    $top_record = false;
    $queue = array();
    $seen = array();

    foreach ($top_refs as $id => $count) {
        if ($type($id) === 'comments') {
            $widgets += $count;
        }

        if ($type($id) === 'form_item_view') {
            $top_record = true;
        }

        $seen[$id] = true;
        $queue[] = array($id, 0);
    }

    // A Catalog Detail leaves its own fixed block out while a comments
    // widget placed on the page itself shows the thread
    // (_pg_civ_comments_block_will_draw()), so that block is not counted.
    $civ_drops_block = ($widgets > 0);

    for ($i = 0; $i < count($queue); $i++) {
        list($id, $depth) = $queue[$i];

        if (isset($components[$id]['census']) && !($civ_drops_block && $type($id) === 'catalog_item_view')) {
            $blocks += $blocks_of($components[$id]['census']);
        }

        if (($depth >= 8) || !isset($children[$id])) {
            continue;
        }

        foreach ($children[$id] as $child => $count) {
            if ($type($child) === 'comments') {
                $widgets += $count;
            }

            if (!isset($seen[$child])) {
                $seen[$child] = true;
                $queue[] = array($child, $depth + 1);
            }
        }
    }

    $child_ids = array();

    foreach ($children as $id => $list) {
        $child_ids[$id] = array_keys($list);
    }

    return array(
        'widgets' => $widgets,
        'blocks' => $blocks,
        'nested_record' => pg_comments_nested_record_decision(array_keys($top_refs), $child_ids, $types),
        'top_record' => $top_record,
    );
}

/**
 * The save warnings a page's comments call for, in order. Pure.
 *
 * None without a comments widget. Then: 'block' (the fixed comments block
 * too: the widget claims the page and the block prints nothing), 'widgets'
 * (more than one: only the first draws), 'nested_record' (a form_item_view
 * below the top level and none on the page: the widget fails closed),
 * 'off' (comments are off for the page).
 *
 * A comment e-mail page ('email_page': another page names it as its
 * submitter or watcher e-mail page) draws no thread of its own: its widget
 * draws the comment an e-mail names, whatever its own comment settings,
 * fixed block or record widget. Only 'widgets' applies to it.
 *
 * @param mixed $facts pg_comments_page_census_facts() plus 'comments_on'
 *                     and 'email_page'
 * @return string[]
 */
function pg_comments_save_warning_codes($facts)
{
    if (!is_array($facts)) {
        return array();
    }

    $widgets = (isset($facts['widgets']) && is_scalar($facts['widgets'])) ? (int) $facts['widgets'] : 0;

    if ($widgets <= 0) {
        return array();
    }

    if (!empty($facts['email_page'])) {
        return ($widgets > 1) ? array('widgets') : array();
    }

    $codes = array();

    if (!empty($facts['blocks'])) {
        $codes[] = 'block';
    }

    if ($widgets > 1) {
        $codes[] = 'widgets';
    }

    if (!empty($facts['nested_record']) && empty($facts['top_record'])) {
        $codes[] = 'nested_record';
    }

    if (empty($facts['comments_on'])) {
        $codes[] = 'off';
    }

    return $codes;
}

/**
 * The words of a save warning (pg_comments_save_warning_codes()), '' for an
 * unknown code. Pure but for the translation.
 *
 * @param string $code
 * @param mixed  $page_name
 * @param mixed  $widgets   the number of comments widgets on the page
 * @return string
 */
function pg_comments_save_warning_text($code, $page_name, $widgets)
{
    $name = is_scalar($page_name) ? (string) $page_name : '';
    $count = is_scalar($widgets) ? (int) $widgets : 0;

    switch ($code) {
        case 'block':
            return lang(array('string' => 'The page "{var:1}" shows a Comments widget and the fixed comments block: only the widget draws the comments.', 'vars' => array($name)));
        case 'widgets':
            return lang(array('string' => 'The page "{var:1}" shows {var:2} Comments widgets: only the first draws the comments.', 'vars' => array($name, $count)));
        case 'nested_record':
            return lang(array('string' => 'The page "{var:1}" places a Form Item View widget inside another component: its Comments widget draws nothing there. Place the Form Item View on the page itself.', 'vars' => array($name)));
        case 'off':
            return lang(array('string' => 'Comments are off for the page "{var:1}": its Comments widget draws nothing. Turn them on in the widget\'s comment settings.', 'vars' => array($name)));
    }

    return '';
}

/**
 * The warnings a page's save gives about comments that are not drawn as the
 * operator may expect: the page's tree (as it is saved), whether the page
 * takes comments, its name and, for a saved page, its id. Reads the
 * components the page reaches only when it places any, and asks whether a
 * saved page is a comment e-mail page (pg_comments_is_email_page()) only
 * once a comments widget is found. $email_page says it is one before the
 * pages that name it are linked to it.
 *
 * @param mixed  $tree
 * @param mixed  $comments_on
 * @param string $page_name
 * @param mixed  $page_id     0 for a page not saved yet
 * @param bool   $email_page  a page saved with it names it as its comment
 *                            e-mail page
 * @return string[]
 */
function pg_comments_save_warnings($tree, $comments_on, $page_name, $page_id = 0, $email_page = false)
{
    $census = pg_comments_tree_census($tree);

    if (!$census['refs']) {
        return array();
    }

    $facts = pg_comments_page_census_facts($census, pg_comments_component_census(array_keys($census['refs'])))
        + array('comments_on' => (bool) $comments_on);
    $facts['email_page'] = ($facts['widgets'] > 0) && ($email_page || pg_comments_is_email_page($page_id));
    $out = array();

    foreach (pg_comments_save_warning_codes($facts) as $code) {
        $out[] = pg_comments_save_warning_text($code, $page_name, $facts['widgets']);
    }

    return $out;
}

/**
 * How the visitor names their comment, as add_comment.php decides it. Pure.
 *
 * - 'typed': signed out, staff (a role below 3), a user with access to the
 *   page's folder, or the record's form editor.
 * - 'chosen': any other member, on a page that lets them pick a name.
 * - 'fixed': any other member: the name pg_comment_member_name() gives.
 *
 * @param mixed $signed_in
 * @param mixed $role          USER_ROLE, '' when there is none
 * @param mixed $folder_access a role-3 user with access to the page's folder
 * @param mixed $form_editor   the record's form editor
 * @param mixed $select_on     comments_allow_user_to_select_name
 * @return string
 */
function pg_comments_widget_name_mode($signed_in, $role, $folder_access, $form_editor, $select_on)
{
    $role = (is_scalar($role) && !is_bool($role)) ? (string) $role : '';

    if (!$signed_in || (($role !== '') && ((int) $role < 3)) || $folder_access || $form_editor) {
        return 'typed';
    }

    return $select_on ? 'chosen' : 'fixed';
}

// ============================================================================
// The add-comment form
// ============================================================================

/**
 * Whether a node of the comment form is bound to a feature that is off, so
 * the site prints nothing for it. The editor's twin is _sdCommentsBindingOff()
 * in assets/js/style_designer.js.
 *
 * $state: files_on, watcher_box (pg_comments_watcher_box()), name_mode,
 * rating_on, captcha_on, can_publish.
 *
 * @param mixed $node
 * @param mixed $state
 * @return bool
 */
function _pg_comments_binding_disabled($node, $state)
{
    if (!is_array($node) || !isset($node['props']['_bindings']) || !is_array($node['props']['_bindings'])) {
        return false;
    }

    $state = is_array($state) ? $state : array();
    $bindings = $node['props']['_bindings'];
    $value = (isset($bindings['value']) && is_string($bindings['value'])) ? $bindings['value'] : '';
    $section = (isset($bindings['section']) && is_string($bindings['section'])) ? $bindings['section'] : '';
    $name_mode = (isset($state['name_mode']) && is_string($state['name_mode'])) ? $state['name_mode'] : '';

    if ($value === 'comment_file') {
        return empty($state['files_on']);
    }
    if ($value === 'comment_watcher') {
        return empty($state['watcher_box']);
    }
    if ($value === 'comment_name') {
        return ($name_mode !== 'typed');
    }
    if ($value === 'comment_name_type') {
        return ($name_mode !== 'chosen');
    }
    if ($section === 'comment_rating_input') {
        return empty($state['rating_on']);
    }
    if ($section === 'comment_captcha') {
        return empty($state['captcha_on']);
    }
    if ($section === 'comment_publish') {
        return empty($state['can_publish']);
    }

    return false;
}

/**
 * The fields the server puts in the comment form, never bindable: the CSRF
 * token field, then send_to, page_id, item_id, item_type and parent_id. The
 * thread comes from the server, never from the visitor's earlier post. Text
 * goes through pg_sw_filter_value_html(); ids are whole numbers (0 for
 * anything that is not a value).
 *
 * @param mixed $token_field get_token_field()
 * @param mixed $send_to     the address to come back to
 * @param mixed $page_id
 * @param mixed $item_type
 * @param mixed $item_id
 * @param mixed $parent_id
 * @param string $kind     'question' on a widget that shows a product's
 *                         questions (add_comment.php decides the kind)
 * @return string
 */
function pg_comments_form_hidden_html($token_field, $send_to, $page_id, $item_type, $item_id, $parent_id, $kind = '')
{
    $int = function ($value) {
        return (is_scalar($value) && !is_bool($value)) ? max(0, (int) $value) : 0;
    };
    $text = function ($value) {
        return pg_sw_filter_value_html(is_scalar($value) ? (string) $value : '');
    };

    return (is_scalar($token_field) ? (string) $token_field : '')
        . '<input type="hidden" name="send_to" value="' . $text($send_to) . '">'
        . '<input type="hidden" name="page_id" value="' . $int($page_id) . '">'
        . '<input type="hidden" name="item_id" value="' . $int($item_id) . '">'
        . '<input type="hidden" name="item_type" value="' . $text($item_type) . '">'
        . '<input type="hidden" name="parent_id" value="' . $int($parent_id) . '">'
        . (($kind === 'question') ? '<input type="hidden" name="kind" value="question">' : '');
}

/**
 * The star rating control (the comment_rating_input section), as review
 * sites draw it: five stars side by side, no number shown, filled up to the
 * chosen one and the rest in outline. Bootstrap btn-check radios named
 * rating, 1-5, ids comment_rating_1..5, none checked until the visitor picks
 * one, in a labelled radio group, so the keyboard and a screen reader meet
 * radios. Each label holds both stars; software.init_comment_forms()
 * (frontend.src.js) shows the right one after a change. No inline style.
 *
 * @param mixed  $checked  the rating to check, none for anything but 1-5
 * @param bool   $required whether the form needs a star (a reply does not)
 * @param string $error    the server's refusal, plain text; '' for none
 * @return string
 */
function pg_comments_rating_input_html($checked, $required = true, $error = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_stars.php');

    $n = _pg_comments_rating_value($checked);
    $size = function ($svg) {
        return str_replace('width="16" height="16"', 'width="1.5em" height="1.5em"', $svg);
    };
    $html = '<div class="d-inline-flex gap-1" role="radiogroup" aria-label="' . h(lang('Rating')) . '"' . ($required ? ' aria-required="true"' : '')
        . (($error !== '') ? ' aria-invalid="true" aria-describedby="comment_rating_note"' : '') . ' data-pg-comment-stars>';

    for ($i = 1; $i <= 5; $i++) {
        $html .= '<input type="radio" class="btn-check" name="rating" id="comment_rating_' . $i . '" value="' . $i . '" autocomplete="off"' . (($i === $n) ? ' checked' : '') . ($required ? ' required' : '') . '>'
            . '<label class="btn btn-link p-0 border-0 lh-1" for="comment_rating_' . $i . '">'
            . '<span class="text-warning' . (($i <= $n) ? '' : ' d-none') . '" data-pg-star-on>' . $size(_pg_comments_star_svg(true)) . '</span>'
            . '<span class="text-body-tertiary' . (($i <= $n) ? ' d-none' : '') . '" data-pg-star-off>' . $size(_pg_comments_star_svg(false)) . '</span>'
            . '<span class="visually-hidden">' . h(lang(array('string' => '{var:1} out of 5', 'vars' => $i))) . '</span>'
            . '</label>';
    }

    return $html . '</div>' . pg_comment_stars_note_html('comment_rating_note', $error);
}

/**
 * The options of the name select (comment_name_type), for a member who may
 * pick the name: $choices is pg_comment_name_choices(). Keyed by label as
 * the classic block keys them, so equal labels make one option (the later
 * value, in the first one's place). 'anonymous' is shown as
 * $anonymous_label. Values and labels go through pg_sw_filter_value_html().
 *
 * @param mixed $choices         value => stored name
 * @param mixed $selected        the chosen value
 * @param mixed $anonymous_label
 * @return string
 */
function pg_comments_name_options_html($choices, $selected, $anonymous_label)
{
    $options = array();

    foreach ((is_array($choices) ? $choices : array()) as $value => $choice) {
        $label = ((string) $value === 'anonymous') ? (string) $anonymous_label : (is_scalar($choice) ? (string) $choice : '');
        $options[$label] = (string) $value;
    }

    $selected = is_scalar($selected) ? (string) $selected : '';
    $html = '';

    foreach ($options as $label => $value) {
        $html .= '<option value="' . pg_sw_filter_value_html($value) . '"' . (($value === $selected) ? ' selected' : '') . '>'
            . pg_sw_filter_value_html((string) $label) . '</option>';
    }

    return $html;
}

/**
 * The publish options of a staff member's comment (the comment_publish
 * section): now, at a scheduled time or later, the time and whether a newer
 * comment cancels it, wired by data attributes (software.init_comment_forms()
 * in frontend.js). The schedule part carries the hidden attribute until
 * "At a Scheduled Time" is chosen. Its ids are its own: the classic form's
 * stay as they are. The time box carries data-pg-datetime: the page brings
 * the date-and-time control (pg_site_datetime_inject()).
 *
 * @param mixed  $publish      'now', 'schedule' or 'manual'
 * @param mixed  $when         the scheduled time, as the form takes it
 * @param bool   $cancel
 * @param string $label_lower  the comment label in lower case
 * @return string
 */
function pg_comments_publish_html($publish, $when, $cancel, $label_lower)
{
    $publish = is_scalar($publish) ? (string) $publish : '';
    $options = array('now' => lang('Now'), 'schedule' => lang('At a Scheduled Time'), 'manual' => lang('Maybe Later'));

    $html = '<div class="pg-comment-publish" data-pg-comment-publish>'
        . '<label class="form-label me-2" for="comment_publish">' . h(lang('Publish')) . '</label>'
        . '<select class="form-select form-select-sm d-inline-block w-auto" id="comment_publish" name="publish" data-pg-comment-publish-select>';

    foreach ($options as $value => $label) {
        $html .= '<option value="' . $value . '"' . (($value === $publish) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $html .= '</select>'
        . '<span class="ms-2" data-pg-comment-publish-schedule' . (($publish === 'schedule') ? '' : ' hidden') . '>'
        . '<input type="text" class="form-control form-control-sm d-inline-block w-auto" id="comment_publish_date_and_time" name="publish_date_and_time" maxlength="19" size="21" data-pg-datetime value="' . pg_sw_filter_value_html(is_scalar($when) ? (string) $when : '') . '">'
        . '<span class="form-check form-check-inline ms-2">'
        . '<input type="checkbox" class="form-check-input" id="comment_publish_cancel" name="publish_cancel" value="1"' . ($cancel ? ' checked' : '') . '>'
        . '<label class="form-check-label" for="comment_publish_cancel">' . pg_sw_filter_value_html(lang(array('string' => 'Cancel if a new {var:1} is added first.', 'vars' => $label_lower))) . '</label>'
        . '</span>'
        . '</span>'
        . '</div>';

    return $html;
}

/**
 * Whether the form offers "Notify me when a new comment is added": watching
 * is on for the page, the visitor is signed in, is not a watcher yet and is
 * not told of new comments another way (a moderator address, the form
 * editor, a conditional administrator, the record's submitter).
 *
 * @param mixed $watching_on
 * @param mixed $signed_in
 * @param mixed $is_watcher
 * @param mixed $notified
 * @return bool
 */
function pg_comments_watcher_box($watching_on, $signed_in, $is_watcher, $notified)
{
    return $watching_on && $signed_in && !$is_watcher && !$notified;
}

/**
 * Replace the managed attributes of a node with $add, keeping the others.
 *
 * @param array $node
 * @param array $managed lower-case name => true
 * @param array $add     name => value
 * @return void
 */
function _pg_comments_set_attrs(&$node, $managed, $add)
{
    $kept = array();

    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $attr) {
        if (is_array($attr) && isset($attr['name']) && !isset($managed[strtolower((string) $attr['name'])])) {
            $kept[] = $attr;
        }
    }

    foreach ($add as $name => $value) {
        $kept[] = array('name' => $name, 'value' => (string) $value);
    }

    $node['props']['_attrs'] = $kept;
}

/**
 * The value bindings of the comment form: the handler's field name, the id
 * a control gets when it has none, and the tags it may be.
 *
 * @return array
 */
function _pg_comments_form_fields()
{
    return array(
        'comment_message' => array('name' => 'message', 'id' => 'comment_message', 'tags' => array('textarea', 'input')),
        'comment_name' => array('name' => 'name', 'id' => 'comment_name', 'tags' => array('input')),
        'comment_name_type' => array('name' => 'name_type', 'id' => 'comment_name_type', 'tags' => array('select')),
        'comment_file' => array('name' => 'file', 'id' => 'comment_file', 'tags' => array('input')),
        'comment_watcher' => array('name' => 'watcher', 'id' => 'comment_watcher', 'tags' => array('input')),
    );
}

/**
 * Wire one comment form control to the handler's field.
 *
 * @param array  $node
 * @param string $value its value binding
 * @param array  $field _pg_comments_form_fields() entry
 * @param array  $ctx   pg_comments_apply_form_bindings()'s context
 * @return void
 */
function _pg_comments_wire_control(&$node, $value, $field, $ctx)
{
    $tag = strtolower((string) $node['props']['tag']);
    $id = (isset($node['props']['id']) && is_scalar($node['props']['id'])) ? trim((string) $node['props']['id']) : '';

    if ($id === '') {
        $attrs = _pg_cf_node_attrs($node);
        $id = isset($attrs['id']) ? trim($attrs['id']) : '';
    }

    $node['props']['id'] = ($id !== '') ? $id : $field['id'];

    $add = array('name' => $field['name']);

    if ($value === 'comment_message') {
        $add['required'] = '';

        if ($tag === 'textarea') {
            $node['props']['text'] = '^^pg_comment_form_message^^';
            $node['children'] = array();
        } else {
            $add['type'] = 'text';
            $add['value'] = '^^pg_comment_form_message^^';
        }
    } elseif ($value === 'comment_name') {
        $add['type'] = 'text';
        $add['maxlength'] = '50';
        $add['value'] = '^^pg_comment_form_name^^';

        // Staff's answer in a conversation: what an empty name gives.
        if (!empty($ctx['name_hint'])) {
            $add['placeholder'] = '^^pg_comment_form_name_hint^^';
        }
    } elseif ($value === 'comment_name_type') {
        $node['children'] = array(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '^^pg_comment_form_name_options^^'), 'children' => array()));
    } elseif ($value === 'comment_file') {
        $add['type'] = 'file';
    } elseif ($value === 'comment_watcher') {
        $add['type'] = 'checkbox';
        $add['value'] = '1';

        if (!empty($ctx['watcher_checked'])) {
            $add['checked'] = '';
        }
    }

    $replaced = array('id' => 1, 'name' => 1, 'required' => 1, 'type' => 1, 'maxlength' => 1, 'value' => 1, 'checked' => 1);

    if (isset($add['placeholder'])) {
        $replaced['placeholder'] = 1;
    }

    _pg_comments_set_attrs($node, $replaced, $add);
}

/**
 * Whether a node, or any node below it, carries the action binding $action.
 *
 * @param mixed  $node
 * @param string $action
 * @return bool
 */
function _pg_comments_holds_action($node, $action)
{
    if (!is_array($node)) {
        return false;
    }

    if (isset($node['props']['_bindings']['action']) && ($node['props']['_bindings']['action'] === $action)) {
        return true;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (_pg_comments_holds_action($child, $action)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a tree has the comments' loop_area anywhere: a list of another
 * source (the page links) is not it.
 *
 * @param mixed $node
 * @return bool
 */
function _pg_comments_tree_has_loop($node)
{
    if (!is_array($node)) {
        return false;
    }

    if (pg_sw_list_is_sourced($node)) {
        return false;
    }

    if (isset($node['type']) && ($node['type'] === 'loop_area')) {
        return true;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (_pg_comments_tree_has_loop($child)) {
            return true;
        }
    }

    return false;
}

/**
 * The sections the add-comment form fills on the server. Outside the wired
 * form they would print fields nobody posts.
 *
 * @return array section => true
 */
function _pg_comments_form_sections()
{
    return array('comment_captcha' => true, 'comment_rating_input' => true, 'comment_publish' => true);
}

/**
 * The walk of pg_comments_apply_form_bindings() over one node's children.
 *
 * $found collects the form sections met inside the wired form that the
 * visitor gets: not below a node whose thread flag ($ctx['flags']) is false,
 * and not in the loop_area, which is drawn once per comment.
 *
 * @param array $node
 * @param array $ctx
 * @param bool  $in_form whether $node is inside the wired form
 * @param int   $wired   the forms wired so far
 * @param array $found   section => true
 * @param bool  $shown   whether the visitor gets $node
 * @return void
 */
function _pg_comments_form_walk(&$node, $ctx, $in_form, &$wired, &$found, $shown = true)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $fields = _pg_comments_form_fields();
    $sections = _pg_comments_form_sections();
    $flags = (isset($ctx['flags']) && is_array($ctx['flags'])) ? $ctx['flags'] : null;
    $kept = array();

    foreach ($node['children'] as $child) {
        if (!is_array($child)) {
            $kept[] = $child;
            continue;
        }

        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        $type = isset($child['type']) ? (string) $child['type'] : '';
        $tag = isset($child['props']['tag']) ? strtolower((string) $child['props']['tag']) : '';
        $action = (isset($bindings['action']) && is_string($bindings['action'])) ? $bindings['action'] : '';
        $value = (isset($bindings['value']) && is_string($bindings['value'])) ? $bindings['value'] : '';
        $section = (isset($bindings['section']) && is_string($bindings['section'])) ? $bindings['section'] : '';
        $flag = (isset($bindings['eo_visible_if']) && is_string($bindings['eo_visible_if'])) ? $bindings['eo_visible_if'] : '';
        $child_shown = $shown && ($type !== 'loop_area') && (($flag === '') || ($flags === null) || !empty($flags[$flag]));

        // The form: one per widget, and none for a visitor who cannot comment.
        if (($type === 'semantic') && ($tag === 'form') && ($action === 'comment_form')) {
            if (empty($ctx['can_comment']) || ($wired > 0) || $in_form) {
                continue;
            }

            $wired++;
            $child['props']['id'] = (isset($ctx['anchor']) && is_string($ctx['anchor']) && ($ctx['anchor'] !== '')) ? $ctx['anchor'] : 'software_add_comment';
            $add = array(
                'action' => isset($ctx['action_url']) ? (string) $ctx['action_url'] : '',
                'method' => 'post',
            );

            if (!empty($ctx['multipart'])) {
                $add['enctype'] = 'multipart/form-data';
            }

            // The page cache may keep the form (pg_form_values_mark()).
            if (!empty($ctx['values_mark'])) {
                $add['data-pg-values'] = (string) $ctx['values_mark'];
            }

            $label_slot = (isset($ctx['label_slot']) && is_string($ctx['label_slot']) && preg_match('/^[a-z0-9_]+$/', $ctx['label_slot'])) ? $ctx['label_slot'] : 'pg_comment_form_label';
            $add['data-pg-comment-form'] = '';
            $add['data-pg-comment-label'] = '^^' . $label_slot . '^^';

            // Reply moves the form under the comment it answers
            // (software.init_comment_actions()).
            if (isset($ctx['reply_box']) && ($ctx['reply_box'] === 'under')) {
                $add['data-pg-comment-reply-box'] = 'under';
            }

            _pg_comments_set_attrs($child, array('action' => 1, 'method' => 1, 'enctype' => 1, 'id' => 1, 'novalidate' => 1, 'data-pg-comment-form' => 1, 'data-pg-comment-label' => 1,
                'data-pg-comment-reply-box' => 1, 'data-pg-values' => 1), $add);

            if (!isset($child['children']) || !is_array($child['children'])) {
                $child['children'] = array();
            }

            $form_found = array();
            _pg_comments_form_walk($child, $ctx, true, $wired, $form_found, $child_shown);

            // What add_comment.php needs when the design left a section out
            // (or the visitor does not get it): a staff comment follows the
            // page's publish setting, as the classic form's default does;
            // a CAPTCHA goes in before the box that holds the send button.
            $hidden = isset($ctx['hidden_html']) ? (string) $ctx['hidden_html'] : '';
            $publish = (isset($ctx['publish_default']) && in_array($ctx['publish_default'], array('now', 'manual'), true)) ? $ctx['publish_default'] : '';

            if (($publish !== '') && empty($form_found['comment_publish'])) {
                $hidden .= '<input type="hidden" name="publish" value="' . $publish . '">';
            }

            // A form whose design shows this visitor no stars is not asked
            // for one (pg_comment_star_missing()).
            if (empty($form_found['comment_rating_input'])) {
                $hidden .= isset($ctx['no_stars']) ? (string) $ctx['no_stars'] : '';
            }

            // Who the comment is e-mailed to (pg_comment_box_mail_note())
            // is read before it is sent: above that box as well.
            $mail_note = (isset($ctx['mail_note']) && is_string($ctx['mail_note'])) ? $ctx['mail_note'] : '';
            $captcha_added = !empty($ctx['state']['captcha_on']) && empty($form_found['comment_captcha']);

            if ($captcha_added || ($mail_note !== '')) {
                $at = count($child['children']);

                foreach ($child['children'] as $i => $form_child) {
                    if (_pg_comments_holds_action($form_child, 'comment_submit')) {
                        $at = $i;
                        break;
                    }
                }

                $added = $captcha_added ? array(array('type' => 'semantic',
                    'props' => array('tag' => 'div', 'cssClass' => 'mb-3', '_bindings' => array('section' => 'comment_captcha')),
                    'children' => array())) : array();

                if ($mail_note !== '') {
                    $added[] = array('type' => 'content',
                        'props' => array('contentType' => 'custom_html', 'html' => '<p class="small text-body-secondary mb-3">' . h($mail_note) . '</p>'),
                        'children' => array());
                }

                array_splice($child['children'], $at, 0, $added);
            }

            array_unshift($child['children'], array('type' => 'content',
                'props' => array('contentType' => 'custom_html', 'html' => $hidden),
                'children' => array()));

            $kept[] = $child;
            continue;
        }

        // A section the form fills: inside the wired form, or left out.
        if (isset($sections[$section])) {
            if (!$in_form) {
                continue;
            }

            if ($child_shown) {
                $found[$section] = true;
            }

            $kept[] = $child;
            continue;
        }

        // A control bound to one of the handler's fields.
        if (isset($fields[$value])) {
            $is_control = ($type === 'semantic') && in_array($tag, array('input', 'select', 'textarea', 'button'), true);

            if (!$is_control) {
                continue;
            }

            if (!$in_form
                || _pg_comments_binding_disabled($child, isset($ctx['state']) ? $ctx['state'] : array())
                || !in_array($tag, $fields[$value]['tags'], true)
            ) {
                $child['props']['_pg_comment_drop'] = true;
            } else {
                _pg_comments_wire_control($child, $value, $fields[$value], $ctx);
            }

            $kept[] = $child;
            continue;
        }

        // The submit button. Anything else bound to it (a link, a span) would
        // send nothing, so it is left out.
        if ($action === 'comment_submit') {
            $is_button = (($type === 'semantic') && ($tag === 'button'))
                || (($type === 'component') && isset($child['props']['componentType']) && ($child['props']['componentType'] === 'btn'));

            if (!$is_button) {
                continue;
            }

            if (!$in_form) {
                $child['props']['_pg_comment_drop'] = true;
            } else {
                if ($type === 'component') {
                    $child['props']['btnElement'] = 'button';
                    $child['props']['btnType'] = 'submit';
                    _pg_comments_set_attrs($child, array('data-pg-comment-submit' => 1), array('data-pg-comment-submit' => ''));
                } else {
                    _pg_comments_set_attrs($child, array('type' => 1, 'data-pg-comment-submit' => 1), array('type' => 'submit', 'data-pg-comment-submit' => ''));
                }
            }

            $kept[] = $child;
            continue;
        }

        _pg_comments_form_walk($child, $ctx, $in_form, $wired, $found, $child_shown);
        $kept[] = $child;
    }

    $node['children'] = $kept;
}

/**
 * Wire the comment form of a widget tree. Returns the number of forms wired
 * (0 or 1).
 *
 * - A semantic form bound to comment_form posts to add_comment.php: its id is
 *   software_add_comment (the anchor the handler sends the visitor back to),
 *   its action, method and enctype (multipart only with attachments on) are
 *   the server's, and the hidden fields come first in it. A second one, and
 *   any for a visitor who cannot comment, is dropped.
 * - A control bound to comment_message, comment_name, comment_name_type,
 *   comment_file or comment_watcher gets the handler's name, a default id
 *   when it has none, and its value from a slot filled after the draw
 *   (^^pg_comment_form_*^^: internal, so they never start with __). A control
 *   outside the form, of the wrong tag, or switched off
 *   (_pg_comments_binding_disabled()) is dropped with its label and any
 *   wrapper it leaves empty.
 * - A button bound to comment_submit submits the form (locked on submit by
 *   frontend.js); outside the form it is dropped, and so is anything else
 *   bound to it, a link included, which would send nothing.
 * - The sections comment_captcha, comment_rating_input and comment_publish
 *   stay only inside the wired form. When the visitor does not get a
 *   comment_publish section there (left out, or below a false thread flag),
 *   a staff comment still posts publish = $ctx['publish_default'] ('now' or
 *   'manual'; '' for a visitor who may not publish) as a hidden field. One
 *   without a comment_rating_input section posts $ctx['no_stars'] (hidden
 *   field HTML, '' while the page has no stars). When
 *   the CAPTCHA is on and no comment_captcha section is there, one is put in
 *   before the box holding the send button.
 *
 * $ctx: can_comment, action_url, hidden_html, multipart, label_slot,
 * watcher_checked, publish_default, no_stars, flags (the thread flags; none: every
 * node counts as shown), state (as _pg_comments_binding_disabled() reads
 * it).
 *
 * @param array $tree
 * @param mixed $ctx
 * @return int
 */
function pg_comments_apply_form_bindings(&$tree, $ctx)
{
    if (!is_array($tree)) {
        return 0;
    }

    $ctx = is_array($ctx) ? $ctx : array();
    $wired = 0;
    $found = array();
    _pg_comments_form_walk($tree, $ctx, false, $wired, $found);
    _pg_member_drop_controls($tree, function ($tag, $attrs, $node) {
        return !empty($node['props']['_pg_comment_drop']);
    });

    return $wired;
}

/**
 * Mark every link bound to the sign-in address rel="nofollow". It carries the
 * page in send_to, so every page links to a different sign-in address, and a
 * crawler that follows them all spends the site's crawl budget on the
 * sign-in page. Content links, semantic links and buttons print props.rel.
 *
 * @param array $tree
 * @return void
 */
function pg_comments_stamp_login_links(&$tree)
{
    pg_sw_stamp_nofollow($tree, array('__login_url'));
}

// ============================================================================
// Replies, the watch box and the staff controls
// ============================================================================

/**
 * Leave out the forms a form would hold: a form inside another form is
 * broken markup the browser ends at the first </form>, so the comment form,
 * the watch form and the open-or-close form below any semantic form, and
 * the watcher list (comment_watchers, which holds forms of its own) below
 * one, are dropped with what they hold.
 *
 * @param array $tree
 * @param bool  $in_form whether $tree is inside a form
 * @return void
 */
function pg_comments_drop_nested_forms(&$tree, $in_form = false)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) {
        return;
    }

    $forms = array('comment_form' => true, 'comment_watch_form' => true, 'comment_allow_new_form' => true);
    $kept = array();

    foreach ($tree['children'] as $child) {
        if (!is_array($child)) {
            $kept[] = $child;
            continue;
        }

        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        $is_form = isset($child['type']) && ($child['type'] === 'semantic') && isset($child['props']['tag']) && (strtolower((string) $child['props']['tag']) === 'form');
        $action = (isset($bindings['action']) && is_string($bindings['action'])) ? $bindings['action'] : '';
        $section = (isset($bindings['section']) && is_string($bindings['section'])) ? $bindings['section'] : '';

        if ($in_form && (($is_form && isset($forms[$action])) || ($section === 'comment_watchers'))) {
            continue;
        }

        pg_comments_drop_nested_forms($child, $in_form || $is_form);
        $kept[] = $child;
    }

    $tree['children'] = $kept;
}

/**
 * Give a node the hidden attribute's class twin, d-none. Bootstrap's
 * [hidden] rule loses to a display class such as d-flex (both !important,
 * the utility later), and d-none comes after every other display utility.
 * software.init_comment_actions() in frontend.js switches both together.
 *
 * @param array $node
 * @return void
 */
function _pg_comments_hide_class(&$node)
{
    $node['props']['cssClass'] = _pg_unique_classes((isset($node['props']['cssClass']) && is_string($node['props']['cssClass']) ? $node['props']['cssClass'] : '') . ' d-none');
}

/**
 * Keep the "Replying to" box in the page for a visitor who may answer
 * comments, so a reply control can show it without a new request
 * (software.init_comment_actions() in frontend.js). A semantic node shown
 * only while replying (is_replying) loses the flag and gets
 * data-pg-comment-replying, and the hidden attribute while the visitor is
 * not replying ($replying); a semantic node bound to ^^__reply_to_name^^
 * gets data-pg-comment-reply-to-name, the name the browser writes in. Other
 * nodes keep the flag; the loop_area is not walked. A hidden box also gets
 * d-none (_pg_comments_hide_class()). Called only when the
 * visitor may answer: otherwise is_replying is false and drops the box.
 *
 * @param array $tree
 * @param bool  $replying
 * @return void
 */
function pg_comments_mark_reply_boxes(&$tree, $replying)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) {
        return;
    }

    foreach ($tree['children'] as &$child) {
        if (!is_array($child) || (isset($child['type']) && ($child['type'] === 'loop_area'))) {
            continue;
        }

        $semantic = isset($child['type']) && ($child['type'] === 'semantic');
        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();

        if ($semantic && isset($bindings['eo_visible_if']) && ($bindings['eo_visible_if'] === 'is_replying')) {
            unset($child['props']['_bindings']['eo_visible_if']);
            $add = array('data-pg-comment-replying' => '');

            if (!$replying) {
                $add['hidden'] = '';
                _pg_comments_hide_class($child);
            }

            _pg_comments_set_attrs($child, array('data-pg-comment-replying' => 1, 'hidden' => 1), $add);
        }

        if ($semantic && isset($bindings['text']) && ($bindings['text'] === '__reply_to_name')) {
            _pg_comments_set_attrs($child, array('data-pg-comment-reply-to-name' => 1), array('data-pg-comment-reply-to-name' => ''));
        }

        pg_comments_mark_reply_boxes($child, $replying);
    }
    unset($child);
}

/**
 * The fields the server puts first in a watch form, a watcher manager's
 * form or the open-or-close form: the CSRF token field, then send_to,
 * page_id, item_id, item_type and action ('add', 'remove', 'allow' or
 * 'disallow'; any other action gives ''), then management=true and the
 * watcher's id when $extra asks. Text goes through
 * pg_sw_filter_value_html(); ids are whole numbers (0 for anything that is
 * not a value).
 *
 * @param mixed $token_field get_token_field()
 * @param mixed $send_to
 * @param mixed $page_id
 * @param mixed $item_type
 * @param mixed $item_id
 * @param mixed $action
 * @param mixed $extra       'management' (bool), 'id' (the watcher's id)
 * @return string
 */
function pg_comments_small_form_hidden_html($token_field, $send_to, $page_id, $item_type, $item_id, $action, $extra = array())
{
    if (!is_string($action) || !in_array($action, array('add', 'remove', 'allow', 'disallow'), true)) {
        return '';
    }

    $extra = is_array($extra) ? $extra : array();
    $int = function ($value) {
        return (is_scalar($value) && !is_bool($value)) ? max(0, (int) $value) : 0;
    };
    $text = function ($value) {
        return pg_sw_filter_value_html(is_scalar($value) ? (string) $value : '');
    };

    $html = (is_scalar($token_field) ? (string) $token_field : '')
        . '<input type="hidden" name="send_to" value="' . $text($send_to) . '">'
        . '<input type="hidden" name="page_id" value="' . $int($page_id) . '">'
        . '<input type="hidden" name="item_id" value="' . $int($item_id) . '">'
        . '<input type="hidden" name="item_type" value="' . $text($item_type) . '">'
        . '<input type="hidden" name="action" value="' . $action . '">';

    if (!empty($extra['management'])) {
        $html .= '<input type="hidden" name="management" value="true">';
    }

    if (isset($extra['id'])) {
        $html .= '<input type="hidden" name="id" value="' . $int($extra['id']) . '">';
    }

    return $html;
}

/**
 * Wire a link or a button to an address and data attributes: a content
 * link or a semantic <a> gets $href (in place of a bound one) and, with
 * $nofollow, rel nofollow added to its rel; a semantic <button> becomes
 * type=button, so it sends no form; a button component drawn as a button
 * (or an input) becomes btnType button, one drawn as a link gets $href and
 * the rel. Each gets the $data attributes. Anything else is left alone and
 * gives false.
 *
 * @param array  $node
 * @param string $href
 * @param bool   $nofollow
 * @param array  $data name => value
 * @return bool
 */
function _pg_comments_wire_link_or_button(&$node, $href, $nofollow, $data)
{
    $type = isset($node['type']) ? (string) $node['type'] : '';
    $tag = isset($node['props']['tag']) ? strtolower((string) $node['props']['tag']) : '';
    $managed = array();

    foreach ($data as $name => $value) {
        $managed[strtolower($name)] = 1;
    }

    $as_link = function (&$node) use ($href, $nofollow, $data, $managed) {
        $node['props']['href'] = $href;
        unset($node['props']['_bindings']['href']);

        if ($nofollow) {
            // A rel the Attributes panel holds prints only while the prop is
            // empty, so it joins the prop that takes its place.
            $rel = (isset($node['props']['rel']) && is_string($node['props']['rel']) && (trim($node['props']['rel']) !== ''))
                ? $node['props']['rel'] : _user_attr_value($node['props'], 'rel');
            $node['props']['rel'] = pg_sw_rel_with_nofollow($rel);
        }

        _pg_comments_set_attrs($node, $managed + array('href' => 1), $data);
    };

    if (($type === 'content') && isset($node['props']['contentType']) && ($node['props']['contentType'] === 'link')) {
        $as_link($node);
        return true;
    }

    if (($type === 'semantic') && ($tag === 'a')) {
        $as_link($node);
        return true;
    }

    if (($type === 'semantic') && ($tag === 'button')) {
        _pg_comments_set_attrs($node, $managed + array('type' => 1), array('type' => 'button') + $data);
        return true;
    }

    if (($type === 'component') && isset($node['props']['componentType']) && ($node['props']['componentType'] === 'btn')) {
        $element = isset($node['props']['btnElement']) ? (string) $node['props']['btnElement'] : 'a';

        if (($element === 'button') || ($element === 'input')) {
            $node['props']['btnType'] = 'button';
            _pg_comments_set_attrs($node, $managed, $data);
        } else {
            $node['props']['btnElement'] = 'a';
            $as_link($node);
        }

        return true;
    }

    return false;
}

/**
 * Whether a node is a button that can send a form: a semantic <button> or a
 * button component.
 *
 * @param mixed $node
 * @return bool
 */
function _pg_comments_is_button($node)
{
    if (!is_array($node) || !isset($node['type'])) {
        return false;
    }

    if ($node['type'] === 'semantic') {
        return isset($node['props']['tag']) && (strtolower((string) $node['props']['tag']) === 'button');
    }

    return ($node['type'] === 'component') && isset($node['props']['componentType']) && ($node['props']['componentType'] === 'btn');
}

/**
 * Make a button send its form, as comment_submit does: a semantic button
 * gets type=submit, a button component is drawn as a submit button.
 *
 * @param array $node
 * @return void
 */
function _pg_comments_make_submit(&$node)
{
    if ($node['type'] === 'component') {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType'] = 'submit';
    } else {
        _pg_comments_set_attrs($node, array('type' => 1), array('type' => 'submit'));
    }
}

/**
 * The walk of pg_comments_apply_control_bindings() over one node's
 * children. $form is the bound small form $node is in: '' (none), 'watch'
 * or 'allow'; $wired counts the small forms wired so far.
 *
 * @param array  $node
 * @param array  $ctx
 * @param string $form
 * @param array  $wired 'watch', 'allow'
 * @return void
 */
function _pg_comments_control_walk(&$node, $ctx, $form, &$wired)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    // The buttons that send a small form, the form each belongs to, and
    // whether it applies to the visitor's case.
    $sends = array(
        'comment_watch' => array('watch', empty($ctx['is_watcher'])),
        'comment_unwatch' => array('watch', !empty($ctx['is_watcher'])),
        'comment_close' => array('allow', !empty($ctx['allow_new'])),
        'comment_reopen' => array('allow', empty($ctx['allow_new'])),
    );
    $small_forms = array(
        'comment_watch_form' => array('watch', 'can_watch', 'software_watcher', 'watch_action_url', 'watch_hidden_html'),
        'comment_allow_new_form' => array('allow', 'is_staff', 'software_allow_or_disallow_new_comments', 'allow_action_url', 'allow_hidden_html'),
    );
    $text = function ($key) use ($ctx) {
        return (isset($ctx[$key]) && is_scalar($ctx[$key])) ? (string) $ctx[$key] : '';
    };
    $kept = array();

    foreach ($node['children'] as $child) {
        if (!is_array($child) || (isset($child['type']) && ($child['type'] === 'loop_area'))) {
            $kept[] = $child;
            continue;
        }

        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        $action = (isset($bindings['action']) && is_string($bindings['action'])) ? $bindings['action'] : '';
        $is_form = isset($child['type']) && ($child['type'] === 'semantic') && isset($child['props']['tag']) && (strtolower((string) $child['props']['tag']) === 'form');

        // A small form: one of each, for a visitor it serves.
        if ($is_form && isset($small_forms[$action])) {
            list($kind, $right, $anchor, $url_key, $hidden_key) = $small_forms[$action];

            if (empty($ctx[$right]) || ($wired[$kind] > 0) || ($form !== '')) {
                continue;
            }

            $wired[$kind]++;
            $child['props']['id'] = $anchor;
            _pg_comments_set_attrs($child, array('action' => 1, 'method' => 1, 'enctype' => 1, 'id' => 1, 'novalidate' => 1),
                array('action' => $text($url_key), 'method' => 'post'));

            if (!isset($child['children']) || !is_array($child['children'])) {
                $child['children'] = array();
            }

            array_unshift($child['children'], array('type' => 'content',
                'props' => array('contentType' => 'custom_html', 'html' => $text($hidden_key)),
                'children' => array()));
            _pg_comments_control_walk($child, $ctx, $kind, $wired);
            $kept[] = $child;
            continue;
        }

        // A button that sends a small form: inside its own form, when it
        // applies; a link or anything else would send nothing.
        if (isset($sends[$action])) {
            if (!_pg_comments_is_button($child)) {
                continue;
            }

            if (($form !== $sends[$action][0]) || !$sends[$action][1]) {
                $child['props']['_pg_comment_drop'] = true;
            } else {
                _pg_comments_make_submit($child);
            }

            $kept[] = $child;
            continue;
        }

        // Leaving the comment the visitor was answering.
        if ($action === 'comment_reply_cancel') {
            if (empty($ctx['can_reply'])) {
                if (_pg_comments_is_button($child)) {
                    $child['props']['_pg_comment_drop'] = true;
                    $kept[] = $child;
                }
                continue;
            }

            _pg_comments_set_attrs($child, array('hidden' => 1), array());
            $data = array('data-pg-comment-reply-cancel' => '', 'data-pg-comment-replying' => '');

            if (empty($ctx['replying'])) {
                $data['hidden'] = '';
                _pg_comments_hide_class($child);
            }

            if (_pg_comments_wire_link_or_button($child, $text('cancel_url'), false, $data)) {
                $kept[] = $child;
            }
            continue;
        }

        // Reply, share, like and the closed replies' control belong to one
        // comment: outside the loop_area they have none; nor has the place
        // the form moves to.
        if (isset($bindings['section']) && ($bindings['section'] === 'comment_reply_place')) {
            continue;
        }

        if (in_array($action, array('comment_reply', 'comment_share', 'comment_open_replies', 'comment_like', 'comment_edit_own', 'comment_delete_own'), true)) {
            if (_pg_comments_is_button($child)) {
                $child['props']['_pg_comment_drop'] = true;
                $kept[] = $child;
            }
            continue;
        }

        _pg_comments_control_walk($child, $ctx, $form, $wired);
        $kept[] = $child;
    }

    $node['children'] = $kept;
}

/**
 * Wire the controls of a widget tree outside its loop_area: the watch form,
 * the open-or-close form and their buttons, and the link or button that
 * leaves a reply. Pure.
 *
 * - A semantic form bound to comment_watch_form posts to
 *   add_or_remove_watcher.php (#software_watcher, the handler's anchor) for
 *   a visitor who may watch ($ctx can_watch), with its hidden fields first;
 *   one bound to comment_allow_new_form posts to
 *   allow_or_disallow_new_comments.php (#software_allow_or_disallow_new_comments)
 *   for staff (is_staff). One of each; a second one, and one inside another
 *   bound form, is dropped.
 * - comment_watch / comment_unwatch send the watch form, the one that
 *   applies by is_watcher; comment_close / comment_reopen send the
 *   open-or-close form by allow_new. Only a button inside its own form
 *   sends: elsewhere, or not applying, it is dropped with its label and an
 *   emptied wrapper; anything else bound to them is dropped.
 * - comment_reply_cancel, on a link or a button, for a visitor who may
 *   answer comments (can_reply): the link goes to cancel_url (the page
 *   without ?reply_to=) and the browser empties the form's parent_id
 *   instead; hidden while the visitor is not replying.
 * - comment_reply, comment_share, comment_open_replies, comment_like,
 *   comment_edit_own and comment_delete_own outside the loop_area answer
 *   no comment and are dropped, and so is a node bound to
 *   the comment_reply_place section, with what it holds.
 *
 * $ctx: pg_comments_widget_draw()'s 'controls'.
 *
 * @param array $tree
 * @param mixed $ctx
 * @return void
 */
function pg_comments_apply_control_bindings(&$tree, $ctx)
{
    if (!is_array($tree)) {
        return;
    }

    $ctx = is_array($ctx) ? $ctx : array();
    $wired = array('watch' => 0, 'allow' => 0);
    _pg_comments_control_walk($tree, $ctx, '', $wired);
    _pg_member_drop_controls($tree, function ($tag, $attrs, $node) {
        return !empty($node['props']['_pg_comment_drop']);
    });
}

/**
 * The walk of pg_comments_apply_row_bindings() over one node's children.
 *
 * @param array $node
 * @param array $ctx
 * @return void
 */
function _pg_comments_row_walk(&$node, $ctx)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $outside = array('comment_reply_cancel' => true, 'comment_watch' => true, 'comment_unwatch' => true, 'comment_close' => true, 'comment_reopen' => true);
    $kept = array();

    foreach ($node['children'] as $child) {
        if (!is_array($child)) {
            $kept[] = $child;
            continue;
        }

        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        $action = (isset($bindings['action']) && is_string($bindings['action'])) ? $bindings['action'] : '';
        $section = (isset($bindings['section']) && is_string($bindings['section'])) ? $bindings['section'] : '';
        $drop = function ($child) use (&$kept) {
            if (_pg_comments_is_button($child)) {
                $child['props']['_pg_comment_drop'] = true;
                $kept[] = $child;
            }
        };

        if (isset($outside[$action]) || in_array($action, array('comment_watch_form', 'comment_allow_new_form'), true)
            || in_array($section, array('comment_watchers', 'comment_pagination'), true)
        ) {
            $drop($child);
            continue;
        }

        if ($action === 'comment_reply') {
            if (empty($ctx['can_reply'])
                || !_pg_comments_wire_link_or_button($child, '^^__comment_reply_url^^', true,
                    // With reply_loads the link loads the page, whose form
                    // is then drawn for the answer; the script would only
                    // move the question form. A button has no address, so
                    // it stays the script's.
                    (!empty($ctx['reply_loads']) && !_pg_comments_is_button($child)) ? array()
                        : array('data-pg-comment-reply' => '^^__comment_id^^', 'data-pg-comment-reply-name' => '^^__comment_name^^'))
            ) {
                $drop($child);
                continue;
            }

            // Drawn only on a comment the visitor may answer.
            $kept[] = array('type' => 'root', 'props' => array('_bindings' => array('eo_visible_if' => 'pg_comment_reply_ok')), 'children' => array($child));
            continue;
        }

        // The closed replies' control: a link to the thread with this
        // comment's replies open, which the browser opens in place; drawn
        // only on a comment with closed replies.
        if ($action === 'comment_open_replies') {
            if (_pg_comments_wire_link_or_button($child, '^^__comment_replies_url^^', true, array('data-pg-comment-open-replies' => '^^__comment_id^^'))) {
                $kept[] = array('type' => 'root', 'props' => array('_bindings' => array('eo_visible_if' => 'comment_has_closed_replies')), 'children' => array($child));
            } else {
                $drop($child);
            }
            continue;
        }

        // The place the form moves to, while Reply opens it under the
        // comment answered; otherwise a box as the design drew it.
        if ($section === 'comment_reply_place') {
            if (!empty($ctx['can_reply']) && isset($ctx['reply_box']) && ($ctx['reply_box'] === 'under')) {
                _pg_comments_set_attrs($child, array('data-pg-comment-reply-place' => 1), array('data-pg-comment-reply-place' => '^^__comment_id^^'));
            }

            $kept[] = $child;
            continue;
        }

        // The like control: drawn on a comment the visitor may like, or be
        // asked to sign in for (pg_comments_widget_like_row()).
        if ($action === 'comment_like') {
            $like = _pg_comments_like_control($child, $ctx);

            if ($like === null) {
                $drop($child);
            } else {
                $kept[] = array('type' => 'root', 'props' => array('_bindings' => array('eo_visible_if' => 'pg_comment_like_ok')), 'children' => array($like));
            }
            continue;
        }

        // The writer's own Edit and Delete: a link to the thread with the
        // comment's edit form or its "Delete this comment?" in place of its
        // words, which the browser opens in place; drawn only on a comment
        // the visitor may change (pg_comment_own_refusal()).
        if (($action === 'comment_edit_own') || ($action === 'comment_delete_own')) {
            $edit = ($action === 'comment_edit_own');

            if (!empty($ctx['own_on']) && _pg_comments_wire_link_or_button($child, $edit ? '^^pg_comment_own_edit_url^^' : '^^pg_comment_own_delete_url^^', true,
                array($edit ? 'data-pg-comment-edit' : 'data-pg-comment-delete' => '^^__comment_id^^',
                    'data-pg-comment-own-url' => $edit ? '^^pg_comment_own_edit_url^^' : '^^pg_comment_own_delete_url^^'))
            ) {
                $kept[] = array('type' => 'root', 'props' => array('_bindings' => array('eo_visible_if' => 'pg_comment_own_ok')), 'children' => array($child));
            } else {
                $drop($child);
            }
            continue;
        }

        if ($action === 'comment_share') {
            $copied = (isset($ctx['share_copied']) && is_scalar($ctx['share_copied'])) ? (string) $ctx['share_copied'] : '';
            $prompt = (isset($ctx['share_prompt']) && is_scalar($ctx['share_prompt'])) ? (string) $ctx['share_prompt'] : '';

            if (_pg_comments_wire_link_or_button($child, '^^__comment_url^^', true, array(
                'data-pg-comment-share' => '',
                'data-pg-comment-url' => '^^__comment_url^^',
                'data-pg-comment-copied' => $copied,
                'data-pg-comment-copy-prompt' => $prompt,
            ))) {
                $kept[] = $child;
            }
            continue;
        }

        // The comment's time: a time element with the full date as its
        // title; said as how long ago, it names its moment for the browser,
        // which keeps it fresh.
        if (isset($bindings['text']) && ($bindings['text'] === '__comment_time')) {
            _pg_comments_time_node($child, $ctx);
        }

        _pg_comments_row_walk($child, $ctx);
        $kept[] = $child;
    }

    $node['children'] = $kept;
}

/**
 * Make a node that prints ^^__comment_time^^ the comment's time element.
 * Pure. A semantic node of a text tag becomes a <time>; every node gets
 * datetime (^^pg_comment_time_iso^^) and title (^^pg_comment_time_title^^,
 * the full date and time). While the widget says how long ago ($ctx time
 * 'ago') it also carries the moment (data-pg-comment-time, Unix seconds),
 * the date the browser writes from a week on (data-pg-comment-date) and the
 * words it says the rest with ($ctx time_words, as JSON).
 *
 * @param array $node
 * @param array $ctx pg_comments_widget_draw()'s 'controls'
 */
function _pg_comments_time_node(&$node, $ctx)
{
    $tag = isset($node['props']['tag']) ? strtolower((string) $node['props']['tag']) : '';

    if ((isset($node['type']) && ($node['type'] === 'semantic')) && in_array($tag, array('span', 'small', 'div', 'p', 'strong', 'em', 'b', 'i'), true)) {
        $node['props']['tag'] = 'time';
    }

    $add = array('datetime' => '^^pg_comment_time_iso^^', 'title' => '^^pg_comment_time_title^^');

    if (isset($ctx['time']) && ($ctx['time'] === 'ago')) {
        $add['data-pg-comment-time'] = '^^pg_comment_time_stamp^^';
        $add['data-pg-comment-date'] = '^^pg_comment_time_date^^';
        $add['data-pg-comment-time-words'] = json_encode((isset($ctx['time_words']) && is_array($ctx['time_words'])) ? $ctx['time_words'] : array(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    }

    $managed = array();

    foreach ($add as $name => $value) {
        $managed[$name] = 1;
    }

    _pg_comments_set_attrs($node, $managed, $add);
}

/**
 * The like control of one comment, wired for the way the visitor likes
 * ($ctx like_mode), or null when it is not drawn ('' mode: the widget takes
 * no likes, or the node is neither a link nor a button). Pure.
 *
 * - 'press' (a member signed in): the node goes in a small form that posts
 *   to comment_like.php ($ctx like_action) with the comment's id, like or
 *   unlike (^^pg_comment_like_action^^) and the hidden fields of
 *   $ctx like_hidden (the token, send_to); a button sends it without
 *   script, a link (to the comment, ^^__comment_url^^) through the script.
 *   The node carries data-pg-comment-like with the comment's id and
 *   aria-pressed (^^pg_comment_like_pressed^^); the form names the
 *   comment's address for the script, which draws the comment again.
 * - 'sign_in' (signed out): a link goes to the sign-in page and back to the
 *   comment ($ctx like_sign_in: url, with ^^__comment_id^^ in its send_to);
 *   a button goes there in a form that asks for that page (action, params).
 *
 * @param array $node
 * @param array $ctx  pg_comments_widget_draw()'s 'controls'
 * @return array|null
 */
function _pg_comments_like_control($node, $ctx)
{
    $sign_in = (isset($ctx['like_sign_in']) && is_array($ctx['like_sign_in'])) ? $ctx['like_sign_in'] : array();
    $hidden = '';

    foreach ((isset($sign_in['params']) && is_array($sign_in['params'])) ? $sign_in['params'] : array() as $name => $value) {
        if (is_string($name) && is_scalar($value)) {
            $hidden .= '<input type="hidden" name="' . pg_sw_filter_value_html($name) . '" value="'
                . str_replace('PGLIKECID', '^^__comment_id^^', pg_sw_filter_value_html((string) $value)) . '">';
        }
    }

    return _pg_like_control($node, (isset($ctx['like_mode']) && is_string($ctx['like_mode'])) ? $ctx['like_mode'] : '', array(
        'data' => array('data-pg-comment-like' => '^^__comment_id^^', 'aria-pressed' => '^^pg_comment_like_pressed^^'),
        'href' => '^^__comment_url^^',
        'action' => (isset($ctx['like_action']) && is_string($ctx['like_action'])) ? $ctx['like_action'] : '',
        'form' => array('data-pg-comment-like-form' => '^^__comment_id^^', 'data-pg-comment-url' => '^^__comment_url^^'),
        'hidden' => '<input type="hidden" name="comment_id" value="^^__comment_id^^">'
            . '<input type="hidden" name="action" value="^^pg_comment_like_action^^">'
            . ((isset($ctx['like_hidden']) && is_string($ctx['like_hidden'])) ? $ctx['like_hidden'] : ''),
    ), array(
        'data' => array('data-pg-comment-like-sign-in' => ''),
        'href' => (isset($sign_in['url']) && is_string($sign_in['url'])) ? $sign_in['url'] : '',
        'action' => (isset($sign_in['action']) && is_string($sign_in['action'])) ? $sign_in['action'] : '',
        'hidden' => $hidden,
    ));
}

/**
 * A like control, of a comment or of a record, wired for $mode: 'press' or
 * 'sign_in' as _pg_comments_like_control() says, null for any other mode
 * and for a node that is neither a link nor a button. Pure.
 *
 * @param array  $node
 * @param string $mode
 * @param array  $press   data (the control's attributes), href (a link's
 *                        address), action, form (the form's attributes),
 *                        hidden (its hidden fields)
 * @param array  $sign_in data, href ('' when there is no page to sign in
 *                        on), action, hidden
 * @return array|null
 */
function _pg_like_control($node, $mode, $press, $sign_in)
{
    $type = isset($node['type']) ? (string) $node['type'] : '';
    $tag = isset($node['props']['tag']) ? strtolower((string) $node['props']['tag']) : '';
    $component = ($type === 'component') && isset($node['props']['componentType']) && ($node['props']['componentType'] === 'btn');
    $element = $component ? (isset($node['props']['btnElement']) ? (string) $node['props']['btnElement'] : 'a') : '';
    $button = (($type === 'semantic') && ($tag === 'button')) || ($component && (($element === 'button') || ($element === 'input')));
    $link = (($type === 'content') && isset($node['props']['contentType']) && ($node['props']['contentType'] === 'link'))
        || (($type === 'semantic') && ($tag === 'a')) || ($component && !$button);

    if (!$button && !$link) {
        return null;
    }

    // A button sends the form it sits in.
    $submit = function (&$node, $data) use ($type) {
        $managed = array('type' => 1);

        foreach ($data as $name => $value) {
            $managed[strtolower($name)] = 1;
        }

        if ($type === 'component') {
            $node['props']['btnType'] = 'submit';
            unset($managed['type']);
            _pg_comments_set_attrs($node, $managed, $data);
        } else {
            _pg_comments_set_attrs($node, $managed, array('type' => 'submit') + $data);
        }
    };
    $form = function ($attrs, $hidden, $child) {
        return array('type' => 'semantic', 'props' => array('tag' => 'form', 'cssClass' => 'd-inline', '_attrs' => $attrs), 'children' => array(
            array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $hidden), 'children' => array()),
            $child,
        ));
    };

    if ($mode === 'press') {
        if ($button) {
            $submit($node, $press['data']);
        } else {
            _pg_comments_wire_link_or_button($node, $press['href'], true, $press['data'] + array('role' => 'button'));
        }

        $attrs = array(array('name' => 'action', 'value' => $press['action']), array('name' => 'method', 'value' => 'post'));

        foreach ($press['form'] as $name => $value) {
            $attrs[] = array('name' => $name, 'value' => $value);
        }

        return $form($attrs, $press['hidden'], $node);
    }

    if (($mode === 'sign_in') && ($sign_in['href'] !== '')) {
        if ($link) {
            _pg_comments_wire_link_or_button($node, $sign_in['href'], true, $sign_in['data']);
            return $node;
        }

        $submit($node, $sign_in['data']);

        return $form(array(
            array('name' => 'action', 'value' => str_replace('^', '%5E', $sign_in['action'])),
            array('name' => 'method', 'value' => 'get'),
        ), $sign_in['hidden'], $node);
    }

    return null;
}

/**
 * Wire the controls of one comment, in the loop_area's template. Pure.
 *
 * - comment_reply, on a link or a button, for a visitor who may answer
 *   comments ($ctx can_reply): the link goes to ^^__comment_reply_url^^
 *   (?reply_to=<id>#software_add_comment, which works without script), rel
 *   nofollow; a button sends nothing; both carry the comment's id and name
 *   for the browser, which fills the form's parent_id instead. It is drawn
 *   only on a comment the visitor may answer: wrapped in a root node shown
 *   by the internal per-row flag pg_comment_reply_ok.
 * - comment_share, on a link or a button: the link goes to the comment's
 *   permalink (^^__comment_url^^), rel nofollow; both carry it with the words
 *   the browser shows once it copied it, or asks with.
 * - comment_like, on a link or a button, drawn only on a comment the
 *   visitor may like or be asked to sign in for (the internal per-row flag
 *   pg_comment_like_ok): _pg_comments_like_control().
 * - comment_edit_own and comment_delete_own, on a link or a button, while
 *   the widget lets writers edit ($ctx own_on), drawn only on a comment the
 *   visitor may change (the internal per-row flag pg_comment_own_ok): the
 *   link goes to the thread with the comment's edit form, or its delete
 *   question, in place of its words (^^pg_comment_own_edit_url^^,
 *   ^^pg_comment_own_delete_url^^), rel nofollow; both carry the comment's
 *   id and that address for the browser, which opens it in place.
 * - comment_open_replies, on a link or a button, drawn only on a comment
 *   with closed replies (comment_has_closed_replies): the link goes to
 *   ^^__comment_replies_url^^ (the thread with them open), rel nofollow;
 *   both carry the comment's id for the browser, which opens them in place.
 * - A node bound to the comment_reply_place section gets
 *   data-pg-comment-reply-place with the comment's id while the form moves
 *   under the comment answered ($ctx reply_box 'under', can_reply).
 * - The controls of the thread (cancel, watch, unwatch, close, reopen), the
 *   watch and open-or-close forms and the comment_watchers and
 *   comment_pagination sections have no place in a comment and are dropped.
 *
 * @param array $loop_tree a root node holding the loop_area's children
 * @param mixed $ctx       pg_comments_widget_draw()'s 'controls'
 * @return void
 */
function pg_comments_apply_row_bindings(&$loop_tree, $ctx)
{
    if (!is_array($loop_tree)) {
        return;
    }

    _pg_comments_row_walk($loop_tree, is_array($ctx) ? $ctx : array());
    _pg_member_drop_controls($loop_tree, function ($tag, $attrs, $node) {
        return !empty($node['props']['_pg_comment_drop']);
    });
}

/**
 * Name the Messages nodes of the small forms after the handlers they post
 * to: one inside a form bound to comment_watch_form prints the
 * add_or_remove_watcher messages, one inside comment_allow_new_form the
 * allow_or_disallow_new_comments ones. Run after
 * _pg_inject_messages_node($tree, 'add_comment'), which names them all and
 * adds one only to a tree that has none. Pure.
 *
 * When no node is left for add_comment (the design kept a Messages node only
 * in a small form), one is added where _pg_inject_messages_node() adds it:
 * first in the tree's first container, else first in the tree. Otherwise a
 * refused comment's error would print nowhere and be removed unread.
 *
 * @param array  $tree
 * @param string $name the comment form's state (pg_product_question_form_names())
 * @return void
 */
function pg_comments_stamp_form_messages(&$tree, $name = 'add_comment')
{
    if (!is_array($tree)) {
        return;
    }

    _pg_comments_stamp_walk($tree, '');

    $name = (is_string($name) && ($name !== '')) ? $name : 'add_comment';

    if (_pg_comments_has_messages($tree, $name) || empty($tree['children']) || !is_array($tree['children'])) {
        return;
    }

    $messages = array('type' => 'content', 'props' => array('contentType' => 'messages', 'cssClass' => '', 'formName' => $name), 'children' => array());

    if (isset($tree['children'][0]['type']) && ($tree['children'][0]['type'] === 'container')) {
        $kids = (isset($tree['children'][0]['children']) && is_array($tree['children'][0]['children'])) ? $tree['children'][0]['children'] : array();
        array_unshift($kids, $messages);
        $tree['children'][0]['children'] = $kids;
    } else {
        array_unshift($tree['children'], $messages);
    }
}

/**
 * Whether a tree holds a Messages node named $name. Pure.
 *
 * @param mixed  $node
 * @param string $name
 * @return bool
 */
function _pg_comments_has_messages($node, $name)
{
    if (!is_array($node)) {
        return false;
    }

    if (isset($node['type'], $node['props']['contentType'], $node['props']['formName']) && ($node['type'] === 'content')
        && ($node['props']['contentType'] === 'messages') && ((string) $node['props']['formName'] === $name)
    ) {
        return true;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (_pg_comments_has_messages($child, $name)) {
            return true;
        }
    }

    return false;
}

/**
 * The walk of pg_comments_stamp_form_messages().
 *
 * @param array  $tree
 * @param string $name the handler of the small form $tree is in, '' for none
 * @return void
 */
function _pg_comments_stamp_walk(&$tree, $name)
{
    if (!is_array($tree)) {
        return;
    }

    if (($name !== '') && isset($tree['type']) && ($tree['type'] === 'content')
        && isset($tree['props']['contentType']) && ($tree['props']['contentType'] === 'messages')
    ) {
        $tree['props']['formName'] = $name;
    }

    $forms = array('comment_watch_form' => 'add_or_remove_watcher', 'comment_allow_new_form' => 'allow_or_disallow_new_comments');
    $action = (isset($tree['props']['_bindings']['action']) && is_string($tree['props']['_bindings']['action'])) ? $tree['props']['_bindings']['action'] : '';
    $is_form = isset($tree['type']) && ($tree['type'] === 'semantic') && isset($tree['props']['tag']) && (strtolower((string) $tree['props']['tag']) === 'form');

    if ($is_form && isset($forms[$action])) {
        $name = $forms[$action];
    }

    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as &$child) {
            _pg_comments_stamp_walk($child, $name);
        }
        unset($child);
    }
}

/**
 * The sentence that says how many people are told of a new comment
 * (^^__watcher_count_text^^), by the classic block's rule: one person who is
 * not the visitor, or more than one; '' otherwise. Raw.
 *
 * @param mixed  $count       watchers, with the form editor and the record's
 *                            submitter when they are counted
 * @param bool   $is_watcher  the visitor is one of them
 * @param string $label_lower the comment label in lower case
 * @return string
 */
function pg_comments_watcher_count_text($count, $is_watcher, $label_lower)
{
    $n = (is_scalar($count) && !is_bool($count)) ? (int) $count : 0;
    $label = is_scalar($label_lower) ? (string) $label_lower : '';

    if (($n === 1) && !$is_watcher) {
        return lang(array('string' => '{var:1} person will be notified when a {var:2} is added.', 'vars' => array('1', $label)));
    }

    if ($n > 1) {
        return lang(array('string' => '{var:1} {var:2} will be notified when a {var:3} is added.', 'vars' => array(pg_format_number($n, 0), lang('people'), $label)));
    }

    return '';
}

/**
 * How a watcher is named in the watcher list. Pure.
 *
 * A member by username, with the address in brackets when $show_email and
 * it differs from the username; an e-mail-only watcher by the address when
 * $show_email, else masked (pg_comments_mask_email()). Addresses show only to
 * staff (a role below 3) and to their owner: a member who manages watchers
 * could otherwise read any member's address by adding them.
 *
 * @param mixed $username
 * @param mixed $email
 * @param bool  $show_email
 * @return string
 */
function pg_comments_watcher_label($username, $email, $show_email)
{
    $username = (is_scalar($username) && !is_bool($username)) ? (string) $username : '';
    $email = (is_scalar($email) && !is_bool($email)) ? (string) $email : '';

    if ($username !== '') {
        if ($show_email && ($email !== '') && (mb_strtolower($email, 'UTF-8') !== mb_strtolower($username, 'UTF-8'))) {
            return $username . ' (' . $email . ')';
        }

        return $username;
    }

    if ($email === '') {
        return '';
    }

    return $show_email ? $email : pg_comments_mask_email($email);
}

/**
 * The watcher manager (the comment_watchers section): the people told of a
 * new comment, each watcher with a button that removes it, and a box that
 * adds one by username or e-mail address. Every form posts to
 * add_or_remove_watcher.php as a manager (management=true), which checks the
 * right again and checks a removed id against this page and item. No inline
 * style; every text through pg_sw_filter_value_html().
 *
 * $data: action_url, token_field, send_to, page_id, item_type, item_id,
 * fixed (labels of the people told anyway: the form editor, the record's
 * submitter; not removable), watchers (each 'id' and 'label'), typed (the
 * address a refused add left in the box).
 *
 * @param mixed $data
 * @return string
 */
function pg_comments_watchers_html($data)
{
    $data = is_array($data) ? $data : array();
    $text = function ($key) use ($data) {
        return (isset($data[$key]) && is_scalar($data[$key]) && !is_bool($data[$key])) ? (string) $data[$key] : '';
    };
    $list = function ($key) use ($data) {
        return (isset($data[$key]) && is_array($data[$key])) ? $data[$key] : array();
    };
    $action = pg_sw_filter_value_html($text('action_url'));
    $hidden = function ($what, $extra) use ($text) {
        return pg_comments_small_form_hidden_html($text('token_field'), $text('send_to'), $text('page_id'), $text('item_type'), $text('item_id'), $what, $extra);
    };
    $items = '';

    foreach ($list('fixed') as $label) {
        if (is_scalar($label) && ((string) $label !== '')) {
            $items .= '<li class="fst-italic mb-1">' . pg_sw_filter_value_html((string) $label) . '</li>';
        }
    }

    foreach ($list('watchers') as $watcher) {
        $id = (is_array($watcher) && isset($watcher['id']) && is_scalar($watcher['id'])) ? (int) $watcher['id'] : 0;
        $label = (is_array($watcher) && isset($watcher['label']) && is_scalar($watcher['label'])) ? (string) $watcher['label'] : '';

        if (($id <= 0) || ($label === '')) {
            continue;
        }

        $items .= '<li class="d-flex align-items-center gap-2 mb-1"><span>' . pg_sw_filter_value_html($label) . '</span>'
            . '<form action="' . $action . '" method="post" class="d-inline">'
            . $hidden('remove', array('management' => true, 'id' => $id))
            . '<button type="submit" class="btn btn-sm btn-link text-danger p-0" aria-label="'
            . pg_sw_filter_value_html(lang(array('string' => 'Remove the watcher {var:1}', 'vars' => $label))) . '">&times;</button>'
            . '</form></li>';
    }

    $html = '<div class="pg-comment-watchers">';

    if ($items !== '') {
        $html .= '<ul class="list-unstyled mb-2">' . $items . '</ul>';
    }

    return $html
        . '<form action="' . $action . '" method="post" class="d-flex flex-wrap align-items-center gap-2">'
        . $hidden('add', array('management' => true))
        . '<label class="visually-hidden" for="comment_watcher_add">' . pg_sw_filter_value_html(lang('Username or e-mail address')) . '</label>'
        . '<input type="text" class="form-control form-control-sm w-auto" id="comment_watcher_add" name="username_or_email_address" maxlength="100" placeholder="'
        . pg_sw_filter_value_html(lang('username or email address')) . '" value="' . pg_sw_filter_value_html($text('typed')) . '">'
        . '<button type="submit" class="btn btn-sm btn-outline-secondary">' . pg_sw_filter_value_html(lang('Add Watcher')) . '</button>'
        . '</form></div>';
}

/**
 * Give the watcher list the feedback of add_or_remove_watcher.php when no
 * watch form drawn for the visitor carries it. Pure; run on the tree as the
 * visitor gets it (sections filled, flags applied), before it is drawn.
 *
 * The handler answers every add and remove at #software_watcher with its
 * errors and notices. They print in the watch form, which carries that id
 * and the Messages node re-stamped add_or_remove_watcher. A manager who is
 * not offered the watch form (the record's submitter, told of new comments
 * anyway), or whose design's watch form has no Messages node, would read
 * nothing, and the renderer removes the state after the draw. The first
 * comment_watchers section drawn then gets, first inside it, the anchor when
 * nothing carries the id and a Messages node for add_or_remove_watcher when
 * none is left, as the classic block prints them in its manager area.
 *
 * @param array $tree
 * @return void
 */
function pg_comments_watchers_feedback(&$tree)
{
    if (!is_array($tree)) {
        return;
    }

    $anchor = _pg_comments_has_id($tree, 'software_watcher');
    $messages = _pg_comments_has_messages($tree, 'add_or_remove_watcher');

    if ($anchor && $messages) {
        return;
    }

    $add = array();

    if (!$anchor) {
        $add[] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<a id="software_watcher"></a>'), 'children' => array());
    }

    if (!$messages) {
        $add[] = array('type' => 'content', 'props' => array('contentType' => 'messages', 'cssClass' => '', 'formName' => 'add_or_remove_watcher'), 'children' => array());
    }

    _pg_comments_watchers_prepend($tree, $add);
}

/**
 * Whether a node of the tree carries the element id $id. Pure.
 *
 * @param mixed  $node
 * @param string $id
 * @return bool
 */
function _pg_comments_has_id($node, $id)
{
    if (!is_array($node)) {
        return false;
    }

    if (isset($node['props']['id']) && is_scalar($node['props']['id']) && ((string) $node['props']['id'] === $id)) {
        return true;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (_pg_comments_has_id($child, $id)) {
            return true;
        }
    }

    return false;
}

/**
 * Put $add first inside the first comment_watchers section of the tree.
 *
 * @param array $node
 * @param array $add
 * @return bool whether a section took them
 */
function _pg_comments_watchers_prepend(&$node, $add)
{
    if (!is_array($node)) {
        return false;
    }

    if (isset($node['props']['_bindings']['section']) && ($node['props']['_bindings']['section'] === 'comment_watchers')) {
        $node['children'] = array_merge($add, (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array());
        return true;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (_pg_comments_watchers_prepend($child, $add)) {
                unset($child);
                return true;
            }
        }
        unset($child);
    }

    return false;
}

// ============================================================================
// The default layout
// ============================================================================

/**
 * The widget's default layout, node for node the editor's starter
 * (_buildStarterTree('comments') in assets/js/style_designer.js; compared by
 * tests/comments_widget_test.php): the thread look, each comment a picture
 * beside a rounded box with the name and the words, a line of actions under
 * the box, replies set in under their comment. A new widget gets it with
 * pg_comments_widget_new_look_options().
 *
 * @return array
 */
function pg_comments_default_tree()
{
    return _pg_comments_starter_tree('thread');
}

/**
 * The layout a new widget got before the thread look: each comment a card,
 * its actions at the card's foot. Its loop_area is the server's fallback for
 * a stored layout without one (pg_comments_widget_draw()), so a widget
 * designed before keeps the rows it drew.
 *
 * @return array
 */
function pg_comments_classic_tree()
{
    return _pg_comments_starter_tree('classic');
}

/**
 * The options a new widget starts with, and those "Switch to the new layout"
 * writes beside pg_comments_default_tree(): replies under their comment two
 * deep, the reply box under the comment answered, three replies shown, the
 * time as how long ago, likes on. 'look' marks a widget given the layout, so
 * the panel no longer offers the switch; the draw never reads it. The editor's twin is
 * _sdCommentsNewLookOptions().
 *
 * @return array
 */
function pg_comments_widget_new_look_options()
{
    return array('look' => 'thread', 'layout' => 'threaded', 'max_depth' => 2, 'reply_box' => 'under',
        'replies_shown' => 3, 'time' => 'ago', 'likes' => true);
}

/**
 * The starter layout of a look: 'thread' (the default) or 'classic'. Only
 * the comment in the loop_area differs.
 *
 * @param string $look
 * @return array
 */
function _pg_comments_starter_tree($look)
{
    $node = function ($type, $props = array(), $children = array()) {
        return array('type' => $type, 'props' => $props, 'children' => $children);
    };
    $sem = function ($tag, $props = array(), $children = array()) use ($node) {
        return $node('semantic', array('tag' => $tag) + $props, $children);
    };
    $content = function ($content_type, $props = array()) use ($node) {
        return $node('content', array('contentType' => $content_type) + $props);
    };
    $attrs = function ($name, $value) {
        return array(array('name' => $name, 'value' => $value));
    };

    $comment = ($look !== 'classic') ? _pg_comments_thread_comment() : $sem('div', array('cssClass' => 'd-flex mb-3', 'customName' => lang('Comment')), array(
        $sem('div', array('cssClass' => 'flex-shrink-0 border-start border-2 ms-2 me-3', 'customName' => lang('Reply Indent'),
            '_bindings' => array('eo_visible_if' => 'comment_is_reply'))),
        $sem('div', array('cssClass' => 'card flex-grow-1', 'customName' => lang('Comment Card')), array(
            $sem('div', array('cssClass' => 'card-body', 'customName' => lang('Comment Body')), array(
                $sem('div', array('cssClass' => 'small text-danger mb-2', 'text' => lang('Awaiting approval'), 'customName' => lang('Comment Status'),
                    '_bindings' => array('text' => '__comment_status', 'eo_visible_if' => 'comment_is_pending'))),
                $sem('div', array('cssClass' => 'text-warning mb-1', 'customName' => lang('Stars'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_rating')), pg_sw_part_comment_stars()),
                $sem('div', array('cssClass' => 'd-flex flex-wrap align-items-center gap-1', 'customName' => lang('Name Line')), array(
                    $sem('span', array('cssClass' => 'fw-semibold', 'text' => lang('Jane Cooper'), '_bindings' => array('text' => '__comment_name'))),
                    $sem('span', array('cssClass' => 'small text-body-secondary', 'text' => 'jane',
                        '_bindings' => array('text' => '__comment_staff_name', 'eo_visible_if' => 'is_staff'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-secondary', 'text' => lang('Badge'),
                        '_bindings' => array('text' => '__comment_badge', 'eo_visible_if' => 'comment_has_badge'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-success', 'text' => lang('Verified purchase'),
                        '_bindings' => array('eo_visible_if' => 'comment_is_verified'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-primary', 'text' => lang('Featured'),
                        '_bindings' => array('eo_visible_if' => 'comment_is_featured'))),
                )),
                $sem('div', array('cssClass' => 'small text-body-secondary pg-hide-if-empty', 'text' => lang('2 days ago'),
                    '_bindings' => array('text' => '__comment_date'))),
                $sem('div', array('cssClass' => 'border-start border-3 ps-3 my-2 small text-body-secondary', 'customName' => lang('Quote'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_quote')), array(
                    $content('link', array('text' => lang('Jane Cooper'), 'href' => '#', 'cssClass' => 'fw-semibold link-secondary',
                        '_bindings' => array('href' => '__comment_parent_url', 'text' => '__comment_parent_name'))),
                    $sem('div', array('cssClass' => 'pg-hide-if-empty', 'text' => lang('Quoted text'), '_bindings' => array('text' => '__comment_quote'))),
                )),
                $sem('div', array('cssClass' => 'mt-2', 'customName' => lang('Message'), 'text' => lang('Comment text'),
                    '_bindings' => array('text' => '__comment_message_html'))),
                $sem('div', array('cssClass' => 'mt-3', 'customName' => lang('Photo'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_image')), array(
                    $content('image', array('src' => '', 'alt' => lang('Photo'), 'loading' => 'lazy', 'cssClass' => 'img-thumbnail',
                        'maxWidth' => '160px', 'maxHeight' => '160px', '_bindings' => array('src' => '__comment_file_url'))),
                )),
                $sem('div', array('cssClass' => 'small mt-3 d-flex align-items-center gap-2', 'customName' => lang('Attachment'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_file')), array(
                    $content('link', array('text' => 'file.pdf', 'href' => '#', 'cssClass' => '', 'target' => '_blank', 'rel' => 'noopener',
                        '_bindings' => array('href' => '__comment_file_url', 'text' => '__comment_file_name'))),
                    $sem('span', array('cssClass' => 'text-body-secondary', 'text' => '12 KB', '_bindings' => array('text' => '__comment_file_size'))),
                )),
                $sem('div', array('cssClass' => 'border-start border-3 ps-3 mt-3', 'customName' => lang('Store Reply'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_seller_reply')), array(
                    $sem('div', array('cssClass' => 'small fw-semibold', 'text' => lang('Reply from the store'))),
                    $sem('div', array('cssClass' => 'small text-body-secondary pg-hide-if-empty', '_bindings' => array('text' => '__comment_seller_reply_date'))),
                    $sem('div', array('cssClass' => 'mt-1', 'text' => lang('Reply text'), '_bindings' => array('text' => '__comment_seller_reply_html'))),
                )),
                $sem('div', array('cssClass' => 'd-flex flex-wrap gap-3 mt-3 small', 'customName' => lang('Comment Actions')), array(
                    $content('link', array('text' => lang('Reply'), 'href' => '#', 'cssClass' => 'btn btn-link btn-sm p-0',
                        '_bindings' => array('action' => 'comment_reply'))),
                    $content('link', array('text' => lang('Share'), 'href' => '#', 'cssClass' => 'btn btn-link btn-sm p-0 link-secondary',
                        '_bindings' => array('action' => 'comment_share'))),
                )),
            )),
        )),
    ));

    $form = $sem('form', array('cssClass' => 'card card-body', 'customName' => lang('Comment Form'),
        '_bindings' => array('action' => 'comment_form', 'eo_visible_if' => 'can_comment')), array(
        $content('messages', array('cssClass' => '')),
        $sem('div', array('cssClass' => 'alert alert-secondary d-flex flex-wrap align-items-center gap-2 py-2 small', 'customName' => lang('Replying To'),
            '_bindings' => array('eo_visible_if' => 'is_replying')), array(
            $sem('span', array('text' => lang('Replying to'))),
            $sem('strong', array('_bindings' => array('text' => '__reply_to_name'))),
            $content('link', array('text' => lang('Cancel'), 'href' => '#', 'cssClass' => 'ms-auto alert-link', '_bindings' => array('action' => 'comment_reply_cancel'))),
        )),
        $sem('div', array('cssClass' => 'mb-3'), array(
            $sem('label', array('cssClass' => 'form-label visually-hidden', 'text' => lang('Comment'), '_attrs' => $attrs('for', 'comment_message'))),
            $sem('textarea', array('cssClass' => 'form-control', 'id' => 'comment_message', '_attrs' => $attrs('rows', '5'),
                '_bindings' => array('value' => 'comment_message'))),
        )),
        $sem('div', array('cssClass' => 'mb-3', '_bindings' => array('eo_visible_if' => 'name_is_typed')), array(
            $sem('label', array('cssClass' => 'form-label', 'text' => lang('Your name (optional)'), '_attrs' => $attrs('for', 'comment_name'))),
            $sem('input', array('cssClass' => 'form-control', 'id' => 'comment_name', '_attrs' => $attrs('type', 'text'),
                '_bindings' => array('value' => 'comment_name'))),
        )),
        $sem('div', array('cssClass' => 'mb-3', '_bindings' => array('eo_visible_if' => 'name_is_chosen')), array(
            $sem('label', array('cssClass' => 'form-label', 'text' => lang('Your Name'), '_attrs' => $attrs('for', 'comment_name_type'))),
            $sem('select', array('cssClass' => 'form-select', 'id' => 'comment_name_type', '_bindings' => array('value' => 'comment_name_type'))),
        )),
        $sem('div', array('cssClass' => 'mb-3 small', '_bindings' => array('eo_visible_if' => 'name_is_fixed')), array(
            $sem('span', array('cssClass' => 'me-1', 'text' => lang('Posting as'))),
            $sem('strong', array('_bindings' => array('text' => '__comment_author_name'))),
        )),
        $sem('div', array('cssClass' => 'mb-3', '_bindings' => array('eo_visible_if' => 'rating_on')), array(
            $sem('div', array('cssClass' => 'form-label', 'text' => lang('Rating'))),
            $sem('div', array('_bindings' => array('section' => 'comment_rating_input'))),
        )),
        $sem('div', array('cssClass' => 'mb-3', '_bindings' => array('eo_visible_if' => 'files_on')), array(
            $sem('label', array('cssClass' => 'form-label', 'text' => lang('Attach a File'), '_attrs' => $attrs('for', 'comment_file'))),
            $sem('input', array('cssClass' => 'form-control', 'id' => 'comment_file', '_attrs' => $attrs('type', 'file'),
                '_bindings' => array('value' => 'comment_file'))),
        )),
        $sem('div', array('cssClass' => 'mb-3 small', '_bindings' => array('section' => 'comment_publish'))),
        $sem('div', array('cssClass' => 'form-check mb-3', '_bindings' => array('eo_visible_if' => 'watching_on')), array(
            $sem('input', array('cssClass' => 'form-check-input', 'id' => 'comment_watcher', '_attrs' => $attrs('type', 'checkbox'),
                '_bindings' => array('value' => 'comment_watcher'))),
            $sem('label', array('cssClass' => 'form-check-label', 'text' => lang('Notify me when a new comment is added.'), '_attrs' => $attrs('for', 'comment_watcher'))),
        )),
        $sem('div', array('cssClass' => 'mb-3', '_bindings' => array('section' => 'comment_captcha'))),
        $sem('div', array(), array(
            $sem('button', array('cssClass' => 'btn btn-primary', 'text' => lang('Add comment'), '_attrs' => $attrs('type', 'submit'),
                '_bindings' => array('action' => 'comment_submit'))),
        )),
    ));

    return $node('root', array(), array(
        $node('container', array('fluid' => false, 'cssClass' => 'py-4'), array(
            $sem('div', array('cssClass' => 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', 'customName' => lang('Comments Heading'),
                '_bindings' => array('eo_visible_if' => 'has_comments')), array(
                $content('heading', array('tag' => 'h2', 'text' => lang('Comments'), 'cssClass' => 'h5 mb-0', '_bindings' => array('text' => '__comments_title'))),
                $sem('div', array('cssClass' => 'd-flex gap-3 small pg-hide-if-empty', 'customName' => lang('Featured Links'),
                    '_bindings' => array('eo_visible_if' => 'has_featured')), array(
                    $content('link', array('text' => lang('Show all'), 'href' => '#', 'cssClass' => '', '_bindings' => array('href' => '__comments_show_all_url'))),
                    $content('link', array('text' => lang('Show featured'), 'href' => '#', 'cssClass' => '', '_bindings' => array('href' => '__comments_show_featured_url'))),
                )),
            )),
            $sem('div', array('customName' => lang('Comment List')), array(
                $node('loop_area', array(), array($comment)),
                $sem('div', array('cssClass' => 'mt-3', 'customName' => lang('Pagination'), '_bindings' => array('section' => 'comment_pagination'))),
            )),
            $content('paragraph', array('text' => lang('No comments yet.'), 'cssClass' => 'text-body-secondary', '_bindings' => array('eo_visible_if' => 'no_comments'))),
            $sem('div', array('cssClass' => 'mt-4', 'customName' => lang('Add a comment')), array(
                $content('heading', array('tag' => 'h3', 'text' => lang('Add a comment'), 'cssClass' => 'h6 mb-2', '_bindings' => array('eo_visible_if' => 'comments_open'))),
                $sem('p', array('cssClass' => 'small text-body-secondary mb-2 pg-hide-if-empty', '_bindings' => array('text' => '__comments_intro', 'eo_visible_if' => 'comments_open'))),
                $sem('div', array('cssClass' => 'alert alert-secondary', 'customName' => lang('Closed'),
                    '_bindings' => array('text' => '__comments_closed_message', 'eo_visible_if' => 'comments_closed'))),
                $sem('div', array('cssClass' => 'alert alert-secondary d-flex flex-wrap gap-2', 'customName' => lang('Sign in'),
                    '_bindings' => array('eo_visible_if' => 'must_sign_in')), array(
                    $sem('span', array('text' => lang('Sign in to add your comment.'))),
                    $content('link', array('text' => lang('Sign in'), 'href' => '#', 'cssClass' => 'alert-link', 'rel' => 'nofollow',
                        '_bindings' => array('href' => '__login_url'))),
                )),
                $form,
            )),
            $sem('div', array('cssClass' => 'small border-top pt-3 mt-4 d-flex flex-column gap-2 pg-hide-if-empty', 'customName' => lang('Watch'),
                '_bindings' => array('eo_visible_if' => 'watching_on')), array(
                $sem('div', array('cssClass' => 'pg-hide-if-empty', '_bindings' => array('text' => '__watcher_count_text'))),
                $sem('form', array('cssClass' => 'd-flex flex-wrap align-items-center gap-2', 'customName' => lang('Watch Form'),
                    '_bindings' => array('action' => 'comment_watch_form')), array(
                    $content('messages', array('cssClass' => 'w-100')),
                    $sem('button', array('cssClass' => 'btn btn-sm btn-outline-secondary', 'text' => lang('Notify me of new comments'), '_attrs' => $attrs('type', 'submit'),
                        '_bindings' => array('action' => 'comment_watch'))),
                    $sem('button', array('cssClass' => 'btn btn-sm btn-outline-secondary', 'text' => lang('Stop notifying me'), '_attrs' => $attrs('type', 'submit'),
                        '_bindings' => array('action' => 'comment_unwatch'))),
                )),
                $sem('div', array('customName' => lang('Watchers'), '_bindings' => array('section' => 'comment_watchers'))),
            )),
            $sem('div', array('cssClass' => 'd-flex justify-content-end mt-3', 'customName' => lang('Staff Controls'),
                '_bindings' => array('eo_visible_if' => 'is_staff')), array(
                $sem('form', array('customName' => lang('Open or Close'), '_bindings' => array('action' => 'comment_allow_new_form')), array(
                    $sem('button', array('cssClass' => 'btn btn-sm btn-outline-secondary', 'text' => lang('Stop new comments'), '_attrs' => $attrs('type', 'submit'),
                        '_bindings' => array('action' => 'comment_close'))),
                    $sem('button', array('cssClass' => 'btn btn-sm btn-outline-secondary', 'text' => lang('Allow new comments'), '_attrs' => $attrs('type', 'submit'),
                        '_bindings' => array('action' => 'comment_reopen'))),
                )),
            )),
        )),
    ));
}

/**
 * The comment of the thread look (pg_comments_default_tree()): the writer's
 * picture, larger for a top-level comment; beside it a rounded box with the
 * name, the badges and the words, its like count at the box's foot; under
 * the box Like, Reply, Share, the time, Edited and the writer's own Edit and
 * Delete; then the closed replies' control and the place the reply box
 * moves to. A reply is set in.
 *
 * @return array
 */
function _pg_comments_thread_comment()
{
    $node = function ($type, $props = array(), $children = array()) {
        return array('type' => $type, 'props' => $props, 'children' => $children);
    };
    $sem = function ($tag, $props = array(), $children = array()) use ($node) {
        return $node('semantic', array('tag' => $tag) + $props, $children);
    };
    $content = function ($content_type, $props = array()) use ($node) {
        return $node('content', array('contentType' => $content_type) + $props);
    };
    $picture = function ($size, $flag) use ($content) {
        return $content('image', array('src' => '', 'alt' => '', 'loading' => 'lazy', 'cssClass' => 'rounded-circle object-fit-cover',
            'width' => $size, 'height' => $size, 'customName' => lang('Picture'),
            '_bindings' => array('src' => '__comment_avatar_url', 'eo_visible_if' => $flag)));
    };
    $action = function ($text, $action) use ($content) {
        return $content('link', array('text' => $text, 'href' => '#', 'cssClass' => 'btn btn-link btn-sm p-0 fw-semibold link-secondary text-decoration-none',
            '_bindings' => array('action' => $action)));
    };
    $like = $action(lang('Like'), 'comment_like');
    $like['props']['cssClass'] .= ' pg-comment-like';

    return $sem('div', array('cssClass' => 'd-flex gap-2 mb-3', 'customName' => lang('Comment')), array(
        $sem('div', array('cssClass' => 'flex-shrink-0 ms-4', 'customName' => lang('Reply Indent'),
            '_bindings' => array('eo_visible_if' => 'comment_is_reply'))),
        $sem('div', array('cssClass' => 'flex-shrink-0', 'customName' => lang('Picture')), array(
            $picture('40', 'comment_is_root'),
            $picture('32', 'comment_is_reply'),
        )),
        $sem('div', array('cssClass' => 'flex-grow-1 text-break', 'customName' => lang('Comment Main')), array(
            $sem('div', array('cssClass' => 'd-inline-block mw-100 position-relative bg-body-tertiary rounded-4 px-3 py-2', 'customName' => lang('Comment Bubble')), array(
                $sem('div', array('cssClass' => 'small text-danger mb-1', 'text' => lang('Awaiting approval'), 'customName' => lang('Comment Status'),
                    '_bindings' => array('text' => '__comment_status', 'eo_visible_if' => 'comment_is_pending'))),
                $sem('div', array('cssClass' => 'text-warning small', 'customName' => lang('Stars'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_rating')), pg_sw_part_comment_stars()),
                $sem('div', array('cssClass' => 'd-flex flex-wrap align-items-center gap-1 small', 'customName' => lang('Name Line')), array(
                    $sem('span', array('cssClass' => 'fw-semibold', 'text' => lang('Jane Cooper'), '_bindings' => array('text' => '__comment_name'))),
                    $sem('span', array('cssClass' => 'text-body-secondary', 'text' => 'jane',
                        '_bindings' => array('text' => '__comment_staff_name', 'eo_visible_if' => 'is_staff'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-secondary', 'text' => lang('Badge'),
                        '_bindings' => array('text' => '__comment_badge', 'eo_visible_if' => 'comment_has_badge'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-success', 'text' => lang('Verified purchase'),
                        '_bindings' => array('eo_visible_if' => 'comment_is_verified'))),
                    $sem('span', array('cssClass' => 'badge rounded-pill text-bg-primary', 'text' => lang('Featured'),
                        '_bindings' => array('eo_visible_if' => 'comment_is_featured'))),
                )),
                $sem('div', array('cssClass' => 'border-start border-3 ps-2 my-1 small text-body-secondary', 'customName' => lang('Quote'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_quote')), array(
                    $content('link', array('text' => lang('Jane Cooper'), 'href' => '#', 'cssClass' => 'fw-semibold link-secondary',
                        '_bindings' => array('href' => '__comment_parent_url', 'text' => '__comment_parent_name'))),
                    $sem('div', array('cssClass' => 'pg-hide-if-empty', 'text' => lang('Quoted text'), '_bindings' => array('text' => '__comment_quote'))),
                )),
                $sem('div', array('customName' => lang('Message'), 'text' => lang('Comment text'),
                    '_bindings' => array('text' => '__comment_message_html'))),
                $sem('div', array('cssClass' => 'mt-2', 'customName' => lang('Photo'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_image')), array(
                    $content('image', array('src' => '', 'alt' => lang('Photo'), 'loading' => 'lazy', 'cssClass' => 'img-thumbnail',
                        'maxWidth' => '160px', 'maxHeight' => '160px', '_bindings' => array('src' => '__comment_file_url'))),
                )),
                $sem('div', array('cssClass' => 'small mt-2 d-flex align-items-center gap-2', 'customName' => lang('Attachment'),
                    '_bindings' => array('eo_visible_if' => 'comment_has_file')), array(
                    $content('link', array('text' => 'file.pdf', 'href' => '#', 'cssClass' => '', 'target' => '_blank', 'rel' => 'noopener',
                        '_bindings' => array('href' => '__comment_file_url', 'text' => '__comment_file_name'))),
                    $sem('span', array('cssClass' => 'text-body-secondary', 'text' => '12 KB', '_bindings' => array('text' => '__comment_file_size'))),
                )),
                $sem('span', array('cssClass' => 'position-absolute top-100 end-0 translate-middle-y me-2 badge rounded-pill bg-body text-body-secondary border shadow-sm fw-normal',
                    'customName' => lang('Like Count'), '_bindings' => array('eo_visible_if' => 'comment_has_likes')), array(
                    $content('svg', array('html' => _pg_comments_like_svg(), 'customName' => lang('Like Icon'))),
                    $sem('span', array('text' => '12', '_bindings' => array('text' => '__comment_like_count'))),
                )),
            )),
            $sem('div', array('cssClass' => 'border-start border-3 ps-3 mt-2 small', 'customName' => lang('Store Reply'),
                '_bindings' => array('eo_visible_if' => 'comment_has_seller_reply')), array(
                $sem('div', array('cssClass' => 'fw-semibold', 'text' => lang('Reply from the store'))),
                $sem('div', array('cssClass' => 'text-body-secondary pg-hide-if-empty', '_bindings' => array('text' => '__comment_seller_reply_date'))),
                $sem('div', array('cssClass' => 'mt-1', 'text' => lang('Reply text'), '_bindings' => array('text' => '__comment_seller_reply_html'))),
            )),
            $sem('div', array('cssClass' => 'd-flex flex-wrap align-items-center column-gap-3 row-gap-1 small mt-1 ps-3', 'customName' => lang('Comment Actions')), array(
                $like,
                $action(lang('Reply'), 'comment_reply'),
                $action(lang('Share'), 'comment_share'),
                $sem('span', array('cssClass' => 'text-body-secondary', 'text' => str_replace('{var:1}', '2', lang('{var:1} h')), 'customName' => lang('Time'),
                    '_bindings' => array('text' => '__comment_time'))),
                $sem('span', array('cssClass' => 'text-body-secondary', 'text' => lang('edited'), '_bindings' => array('eo_visible_if' => 'comment_is_edited'))),
                $action(lang('Edit'), 'comment_edit_own'),
                $action(lang('Delete'), 'comment_delete_own'),
            )),
            $sem('a', array('cssClass' => 'd-inline-block small fw-semibold link-secondary text-decoration-none mt-1 ps-3', 'href' => '#',
                'text' => lang('View {var:1} more replies'), '_sentence' => true, 'customName' => lang('View Replies'),
                '_bindings' => array('action' => 'comment_open_replies')), array(
                $sem('span', array('text' => '3', '_bindings' => array('text' => '__comment_closed_replies'))),
            )),
            $sem('div', array('cssClass' => 'mt-2', 'customName' => lang('Reply Box Place'), '_bindings' => array('section' => 'comment_reply_place'))),
        )),
    ));
}

/**
 * The like count's drawing (Bootstrap Icons' hand-thumbs-up-fill), in the
 * colour of a link.
 *
 * @return string
 */
function _pg_comments_like_svg()
{
    return '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" class="bi bi-hand-thumbs-up-fill text-primary me-1" viewBox="0 0 16 16" aria-hidden="true"><path d="M6.956 1.745C7.021.81 7.908.087 8.864.325l.261.066c.463.116.874.456 1.012.965.22.816.533 2.511.062 4.51a10 10 0 0 1 .443-.051c.713-.065 1.669-.072 2.516.21.518.173.994.681 1.2 1.273.184.532.16 1.162-.234 1.733q.086.18.138.363c.077.27.113.567.113.856s-.036.586-.113.856c-.039.135-.09.273-.16.404.169.387.107.819-.003 1.148a3.2 3.2 0 0 1-.488.901c.054.152.076.312.076.465 0 .305-.089.625-.253.912C13.1 15.522 12.437 16 11.5 16H8c-.605 0-1.07-.081-1.466-.218a4.8 4.8 0 0 1-.97-.484l-.048-.03c-.504-.307-.999-.609-2.068-.722C2.682 14.464 2 13.846 2 13V9c0-.85.685-1.432 1.357-1.615.849-.232 1.574-.787 2.132-1.41.56-.627.914-1.28 1.039-1.639.199-.575.356-1.539.428-2.59z"/></svg>';
}

// ============================================================================
// Drawing
// ============================================================================

/**
 * Draw a comments widget from its tree and the data the renderer gathered.
 * Pure: no query, no request; the tree already carries its Messages node
 * (stamped 'add_comment').
 *
 * $data:
 * - widget_id;
 * - thread_flags (pg_comments_widget_thread_flags());
 * - thread_values: raw text for the __comments_* tokens, __login_url and
 *   __comment_author_name;
 * - rows: each array('id', 'flags' (pg_comments_widget_row_flags()),
 *   'values' (raw __comment_* map), 'datetime' ('Y-m-d H:i:s' or ''),
 *   'depth' (drawn on the row's root as data-pg-comment-depth), 'reply_ok'
 *   (the visitor may answer it: its reply control is drawn));
 * - form: pg_comments_apply_form_bindings()'s context;
 * - controls: can_reply, replying, cancel_url, share_copied, share_prompt
 *   (pg_comments_apply_row_bindings()), can_watch, is_watcher,
 *   watch_action_url, watch_hidden_html, is_staff, allow_new,
 *   allow_action_url, allow_hidden_html
 *   (pg_comments_apply_control_bindings());
 * - sections: comment_captcha, comment_rating_input, comment_publish,
 *   comment_watchers, comment_pagination markup, '' when off (the container
 *   is then dropped);
 * - paging: pg_comments_widget_paging() of the thread, for a design that
 *   builds its page links as a list: its tokens and flags fill the
 *   surround, and when the design drew such a list its rows are published
 *   and the comment_pagination markup is left out, here and after the
 *   comments;
 * - slots: the form's internal slots, already escaped;
 * - edit_chips: draw the edit pencil on each comment;
 * - recent: a list of recent comments (widgets_comments_recent.php): each
 *   comment stands on another page, so no row gets its anchor
 *   (id="c-<id>", data-pg-comment-depth) or its anchor links, the output has
 *   no #software_comments anchor, and the fallback rows go in a list-group;
 * - default_tree: the default layout whose loop_area is the fallback
 *   (pg_comments_classic_tree() when none is given: a widget
 *   designed before the thread look keeps its rows).
 *
 * Each value is escaped once (pg_comments_widget_escape()) and filled in one
 * strtr() pass, so a visitor's text never forms a token. A stored layout
 * without a loop_area (or with an empty one) draws the comments in the
 * default layout's; a list the visitor does not get (below a false thread
 * flag, in a form that is not drawn) draws none. A layout without a
 * comment_pagination section gets the page links right after the comments
 * (after the list, when the comments sit in one). A drawn watcher list
 * carries the watch handler's anchor and messages when no drawn watch form
 * does (pg_comments_watchers_feedback()). A link to a comment's
 * anchor keeps reaching it (pg_comments_row_anchor_links()). The output
 * starts with the list's anchor the featured and page links aim at:
 * 'list_anchor' (pg_product_question_list_names()), #software_comments by
 * default.
 *
 * @param mixed $tree
 * @param mixed $data
 * @return string
 */
function pg_comments_widget_draw($tree, $data)
{
    if (!is_array($tree)) {
        return '';
    }

    $data = is_array($data) ? $data : array();
    $list = function ($key) use ($data) {
        return (isset($data[$key]) && is_array($data[$key])) ? $data[$key] : array();
    };

    $widget_id = isset($data['widget_id']) ? (int) $data['widget_id'] : 0;
    $recent = !empty($data['recent']);
    $list_rows = (isset($data['list_rows']) && is_string($data['list_rows'])) ? $data['list_rows'] : '';
    $thread_values = $list('thread_values');
    $sections = $list('sections') + array('comment_captcha' => '', 'comment_rating_input' => '', 'comment_publish' => '',
        'comment_watchers' => '', 'comment_pagination' => '');
    $slots = $list('slots');
    $paging = $list('paging') + array('tokens' => array(), 'flags' => array(), 'rows' => array());
    $controls = $list('controls');
    $edit_chips = !empty($data['edit_chips']);
    $comments_thread_flags = $list('thread_flags');
    $link_value = function ($key) use ($thread_values) {
        return (isset($thread_values[$key]) && is_scalar($thread_values[$key])) ? (string) $thread_values[$key] : '';
    };

    // Whether the design placed the list: asked before the form and the
    // sections can take a loop_area away with them.
    $designed_loop = _pg_comments_tree_has_loop($tree);
    $form = $list('form');

    if (!isset($form['flags'])) {
        $form['flags'] = $comments_thread_flags;
    }

    pg_comments_drop_nested_forms($tree);

    if (!empty($controls['can_reply'])) {
        pg_comments_mark_reply_boxes($tree, !empty($controls['replying']));
    }

    pg_comments_apply_form_bindings($tree, $form);

    // What the attachment box takes, under it (includes/fn/file_box.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
    pg_file_box_draw($tree, isset($form['file_takes']) ? array('file' => $form['file_takes']) : array());

    pg_comments_apply_control_bindings($tree, $controls);
    pg_cf_link_labels($tree);
    // The page links are known to be wanted only once the tree is drawn (a
    // list registers itself then): the section holds a marker till then.
    $pagination = is_scalar($sections['comment_pagination']) ? (string) $sections['comment_pagination'] : '';
    $sections['comment_pagination'] = ($pagination !== '') ? '<!--pg-cm-pagination-->' : '';
    pg_cf_apply_section_bindings($tree, $sections);
    _pg_member_drop_empty_links($tree, array(
        '__comments_show_all_url' => $link_value('__comments_show_all_url'),
        '__comments_show_featured_url' => $link_value('__comments_show_featured_url'),
        '__login_url' => $link_value('__login_url'),
    ));
    pg_comments_stamp_login_links($tree);

    // With the markers beside a list or table that holds the rows, where the
    // page links may go when the design placed none.
    $split = _split_widget_tree($tree, true);
    $loop_children = $split['loop_children'];
    $fallback = !is_array($loop_children) || !$loop_children;
    // The list went with the form or a section that holds it: no comments.
    $rows = ($designed_loop && !is_array($loop_children)) ? array() : $list('rows');

    if ($fallback) {
        $default = _split_widget_tree((isset($data['default_tree']) && is_array($data['default_tree'])) ? $data['default_tree'] : pg_comments_classic_tree());
        $loop_children = $default['loop_children'];
    }

    $static_tree = $split['static_tree'];
    _eo_apply_visibility_bindings($static_tree, $comments_thread_flags + (is_array($paging['flags']) ? $paging['flags'] : array()));
    pg_comments_watchers_feedback($static_tree);

    $loop_tree = array('type' => 'root', 'props' => array(), 'children' => $loop_children);
    pg_comments_apply_row_bindings($loop_tree, $controls);
    _pg_sw_mark_visibility($loop_tree);
    $loop_tpl = trim(_render_tree_node($loop_tree, 0, 0));
    $edit_token = (strpos($loop_tpl, '^^__comment_edit_url^^') !== false);
    $rows_html = '';

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $id = isset($row['id']) ? (int) $row['id'] : 0;
        $comments_row_flags = (isset($row['flags']) && is_array($row['flags'])) ? $row['flags'] : array();
        $values = (isset($row['values']) && is_array($row['values'])) ? $row['values'] : array();
        $datetime = (isset($row['datetime']) && is_string($row['datetime'])) ? $row['datetime'] : '';
        // The reply control waits for an internal flag the designer does not
        // offer: whether the visitor may answer this comment.
        $internal = array('pg_comment_reply_ok' => !empty($row['reply_ok']), 'pg_comment_like_ok' => !empty($row['like_ok']),
            'pg_comment_own_ok' => !empty($row['own_ok']));
        $html = _pg_sw_resolve_visibility($loop_tpl, $comments_row_flags + $comments_thread_flags + $internal);

        // The date takes the design's format the way a record's date field
        // does, before any visitor text is in the markup. An e-mail fills
        // it itself: the record rules would write a relative time, and the
        // signed-in sender's own time zone, into mail read later elsewhere.
        if (($datetime !== '') && (strpos($html, '^^__comment_datetime^^') !== false)) {
            if (!empty($comments_thread_flags['is_email'])) {
                $html = pg_comments_email_fill_datetime($html, $datetime);
            } else {
                $html = pg_sw_apply_tokens($html, array('__comment_datetime' => $datetime), array(), array(),
                    array('__comment_datetime' => array('label' => '', 'sql' => '', 'type' => 'date and time', 'join' => array())));
            }
        }

        $html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($html, pg_comments_widget_escape($values + $thread_values)));
        $html = pg_sw_hide_empty_fields($html);
        $html = pg_sw_uniquify_row_ids($html, $widget_id, $id);
        $html = pg_comments_like_pressed_class($html);

        if (!$recent) {
            $html = pg_comments_row_root_id($html, $id, isset($row['depth']) ? (int) $row['depth'] : 0);
            $html = pg_comments_row_anchor_links($html, $widget_id, $id);

            // A closed reply is in the page, hidden till its comment's
            // control opens it; a list that grows by "Show more comments"
            // names itself on every row, so the browser finds where the
            // next page's rows go.
            $closed_root = isset($row['closed']) ? (int) $row['closed'] : 0;
            $row_attrs = ($list_rows !== '') ? array('data-pg-comment-list' => $list_rows) : array();

            if ($closed_root > 0) {
                $row_attrs += array('hidden' => '', 'data-pg-comment-closed' => (string) $closed_root);
            }

            if ($row_attrs) {
                $html = pg_comments_row_attrs($html, $row_attrs, ($closed_root > 0) ? 'd-none' : '');
            }
        }

        $edit_url = (isset($values['__comment_edit_url']) && is_scalar($values['__comment_edit_url'])) ? (string) $values['__comment_edit_url'] : '';

        if ($edit_chips && ($edit_url !== '') && !$edit_token) {
            $html = pg_sw_add_edit_chip($html, $edit_url, lang('Edit the comment'), 'page');
        }

        $rows_html .= $html;
    }

    // The Messages node prints, and uses up, the comment form state here.
    $static = trim(_render_tree_node($static_tree, 0, 0));
    $static = pg_sw_sweep_tokens(_pg_sw_fill_tokens($static, pg_comments_widget_escape($thread_values) + $slots
        + (is_array($paging['tokens']) ? $paging['tokens'] : array())));

    // A design that drew the page links as a list gets their rows, and no
    // built-in pagination beside them.
    if (pg_sw_list_wanted('paging')) {
        pg_sw_list_publish('paging', is_array($paging['rows']) ? $paging['rows'] : array());
        $pagination = '';
    }

    $placed = (strpos($static, '<!--pg-cm-pagination-->') !== false);
    $static = str_replace('<!--pg-cm-pagination-->', $pagination, $static);

    if ($fallback && ($rows_html !== '')) {
        $rows_html = '<div class="pg-comments-list' . ($recent ? ' list-group list-group-flush' : '') . '">' . $rows_html . '</div>';
    }

    // The page links, when the design placed no comment_pagination section
    // the visitor gets: right after the comments, outside the list or table
    // that holds them.
    $after_list = '';

    if (($pagination !== '') && ($rows_html !== '') && !$placed) {
        if (strpos($static, '<!--pg-loop-after-->') !== false) {
            $after_list = $pagination;
        } else {
            $rows_html .= $pagination;
        }
    }

    $static = str_replace(array('<!--pg-loop-before-->', '<!--pg-loop-after-->'), array('', $after_list), $static);

    // The rows go where the loop_area was. A layout without one gets them in
    // front of the rest; when the design's list was left out (a box the
    // visitor does not get, a form that is not drawn) they go with it, as in
    // every other widget.
    if (strpos($static, '<!--pg-loop-slot-->') !== false) {
        $html = str_replace('<!--pg-loop-slot-->', $rows_html, $static);
    } elseif (!$designed_loop) {
        $html = $rows_html . $static;
    } else {
        $html = $static;
    }

    // After the rows are in: a box the design marked pg-hide-if-empty around
    // the list goes when there are none.
    $list_anchor = (isset($data['list_anchor']) && is_string($data['list_anchor']) && ($data['list_anchor'] !== '')) ? $data['list_anchor'] : 'software_comments';

    return ($recent ? '' : '<a id="' . h($list_anchor) . '"></a>') . pg_sw_hide_empty_fields($html);
}

// ============================================================================
// The comment e-mails
// ============================================================================

/**
 * Whether a comments widget on a comment e-mail page may draw this comment
 * for this e-mail. Pure.
 *
 * Only the submitter and watcher e-mails (includes/fn/mail.php) name a
 * comment, and only to an e-mail page that places a comments widget. The
 * widget draws it when all of these hold, else it prints nothing and the
 * e-mail keeps its fixed comment markup:
 * - the e-mail page is a page id (_pg_comments_widget_page_key()) and the
 *   comment has an id;
 * - the comment is published;
 * - it belongs to a page's own thread (item type ''), to a form record's
 *   ('submitted_form'), or to a product, product group or event that its
 *   page type shows in the address (pg_comments_email_item_page_ok()): the
 *   links then carry the item's address;
 * - in a product's reviews ($review, pg_review_gate_applies()) it is a
 *   verified purchase: the page shows no other comment there, so a link to
 *   any other would lead nowhere;
 * - $page is the row of the page the comment was posted on;
 * - the e-mail page is that page's watcher e-mail page, or, for a record's
 *   comment, its submitter e-mail page. A comment named to any other page is
 *   not drawn there.
 *
 * @param mixed $comment       the comment's row (pg_comments_email_rows())
 * @param mixed $page          its thread page's row
 * @param mixed $email_page_id the e-mail page being drawn
 * @param bool  $review        the comment's thread is a product's reviews
 * @return bool
 */
function pg_comments_email_decision($comment, $page, $email_page_id, $review = false)
{
    $email_page = _pg_comments_widget_page_key($email_page_id);

    if (($email_page <= 0) || !is_array($comment) || !is_array($page)) {
        return false;
    }

    if ((_pg_comments_row_int($comment, 'id') <= 0) || (_pg_comments_row_text($comment, 'published') !== '1')) {
        return false;
    }

    $type = _pg_comments_row_text($comment, 'item_type');

    if (!in_array($type, array('', 'submitted_form'), true) && !pg_comments_email_item_page_ok($type, _pg_comments_row_text($page, 'page_type'))) {
        return false;
    }

    if ($review && (_pg_comments_row_int($comment, 'verified_order_id') <= 0)) {
        return false;
    }

    $page_id = _pg_comments_row_int($page, 'page_id');

    if (($page_id <= 0) || ($page_id !== _pg_comments_row_int($comment, 'page_id'))) {
        return false;
    }

    $settings = pg_comments_settings($page);

    return ($settings['watcher_email_page_id'] === $email_page)
        || (($type === 'submitted_form') && ($settings['submitter_email_page_id'] === $email_page));
}

/**
 * Whether a page of type $page_type shows the item a comment of item type
 * $item_type is about, from its address (pg_comment_address_item()): a
 * product on a catalog detail page, a product group on a catalog or
 * catalog detail page, an event on a calendar event view page. A comment
 * e-mail links to such a comment with the item's address
 * (get_query_string_for_page_url()). Pure.
 *
 * @param mixed $item_type comments.item_type
 * @param mixed $page_type the thread page's page_type
 * @return bool
 */
function pg_comments_email_item_page_ok($item_type, $page_type)
{
    $pages = array(
        'product' => array('catalog detail'),
        'product_group' => array('catalog', 'catalog detail'),
        'calendar_event' => array('calendar event view'),
    );

    return is_string($item_type) && isset($pages[$item_type]) && is_string($page_type) && in_array($page_type, $pages[$item_type], true);
}

/**
 * The one comment of a comment e-mail as the flat layout draws it: depth 0,
 * its own top-level comment, no replies drawn, quoting the comment it
 * answers when that one is given ($parent: a row with another id). The
 * featured mark counts unless the widget's featured mode is 'none'. The
 * shape of pg_comments_widget_order()'s entries. Pure.
 *
 * @param mixed $row           the comment's row
 * @param mixed $parent        the row of the comment it answers, or null
 * @param mixed $featured_mode pg_comments_widget_options()'s 'featured'
 * @return array
 */
function pg_comments_email_entry($row, $parent, $featured_mode)
{
    $row = is_array($row) ? $row : array();
    $id = _pg_comments_row_int($row, 'id');
    $parent_id = is_array($parent) ? _pg_comments_row_int($parent, 'id') : 0;

    if ($parent_id === $id) {
        $parent_id = 0;
    }

    return array(
        'row' => $row,
        'id' => $id,
        'parent_id' => $parent_id,
        'depth' => 0,
        'root_id' => $id,
        'replies' => 0,
        'featured' => ($featured_mode !== 'none') && _pg_comments_setting_is($row, 'featured', 1),
        'quoted' => ($parent_id > 0),
    );
}

/**
 * The tokens of a comment e-mail's comment about its place in the thread,
 * raw (the token escape does h()): pg_comments_widget_link_values()'s keys,
 * every link absolute. Pure but for the translation.
 *
 * - __comment_url: $base . pg_comment_view_query($query, id) . '#c-<id>',
 *   the address of the fixed e-mail's "View or Reply" link: every comment
 *   shows, and a comments widget opens the page of the thread that holds it.
 * - __comment_reply_url: $base . $query with reply_to=<id>, ending at
 *   #software_add_comment, when the comment may be answered there
 *   ($reply_ok), else ''.
 * - __comment_parent_id, __comment_parent_name (the stored 'Anonymous' or
 *   no name reads lang('Anonymous')), __comment_parent_url (its permalink, built the same way): '' for
 *   a comment that answers none given ($parent null).
 * - __comment_quote: the start of the answered comment's words when the
 *   entry quotes it, else ''.
 * - __comment_depth, __comment_reply_count: as text.
 *
 * @param mixed $base     the thread page's absolute address
 *                        (URL_SCHEME . HOSTNAME_SETTING . PATH . its name)
 * @param mixed $query    what the page needs to show the item
 *                        (get_query_string_for_page_url(): '' or '?r=...')
 * @param mixed $entry    pg_comments_email_entry()
 * @param mixed $parent   the answered comment's row, or null
 * @param bool  $reply_ok pg_comments_email_reply_ok()
 * @return array
 */
function pg_comments_email_link_values($base, $query, $entry, $parent, $reply_ok)
{
    $entry = is_array($entry) ? $entry : array();
    $base = (is_scalar($base) && !is_bool($base)) ? (string) $base : '';
    $query = (is_scalar($query) && !is_bool($query)) ? (string) $query : '';
    $id = _pg_comments_row_int($entry, 'id');
    $parent_id = is_array($parent) ? _pg_comments_row_int($parent, 'id') : 0;
    $parent_id = ($parent_id === $id) ? 0 : $parent_id;
    $parent_name = ($parent_id > 0) ? _pg_comments_row_text($parent, 'name') : '';
    $permalink = function ($comment_id) use ($base, $query) {
        return $base . pg_comment_view_query($query, $comment_id) . '#c-' . $comment_id;
    };

    $comment_links = array(
        '__comment_url' => ($id > 0) ? $permalink($id) : '',
        '__comment_reply_url' => ($reply_ok && ($id > 0))
            ? $base . $query . ((mb_strpos($query, '?') === false) ? '?' : '&') . 'reply_to=' . $id . '#software_add_comment'
            : '',
        '__comment_parent_id' => ($parent_id > 0) ? (string) $parent_id : '',
        '__comment_parent_name' => ($parent_id > 0) ? pg_comment_display_name($parent_name) : '',
        '__comment_parent_url' => ($parent_id > 0) ? $permalink($parent_id) : '',
        '__comment_quote' => (!empty($entry['quoted']) && ($parent_id > 0)) ? pg_comments_quote_excerpt(_pg_comments_row_text($parent, 'message')) : '',
        '__comment_depth' => (string) _pg_comments_row_int($entry, 'depth'),
        '__comment_reply_count' => (string) _pg_comments_row_int($entry, 'replies'),
    );

    return $comment_links;
}

/**
 * Whether a comment e-mail offers a reply link: the thread page takes
 * comments and new ones on this thread, replies are stored (11.0.31,
 * pg_comment_replies_ready()), and the thread page itself draws the
 * comments widget, whose form takes ?reply_to= (the classic block ignores
 * it, so a reply would post as a comment of its own there). The page checks
 * ?reply_to= again when the visitor arrives. Pure.
 *
 * @param mixed $enabled       the thread page's comments are on
 * @param mixed $allow_new     the thread takes new comments
 * @param mixed $replies_ready
 * @param mixed $widget_thread the thread page draws it in a comments widget
 * @return bool
 */
function pg_comments_email_reply_ok($enabled, $allow_new, $replies_ready, $widget_thread)
{
    return (bool) $enabled && (bool) $allow_new && (bool) $replies_ready && (bool) $widget_thread;
}

/**
 * The Fediverse likes and boosts of a thread as tokens, raw: each number
 * ('' at none, so a pg-hide-if-empty element drops) and one line naming
 * both ("3 likes · 1 boost", '' when there are none). Pure but for the
 * translation.
 *
 * @param mixed $counts like, announce (pg_ap_reaction_counts())
 * @return array __comments_likes_count, __comments_boosts_count, __comments_reactions_text
 */
function pg_comments_reaction_values($counts)
{
    $counts = is_array($counts) ? $counts : array();
    $count = function ($key) use ($counts) {
        return (isset($counts[$key]) && is_numeric($counts[$key])) ? max(0, (int) $counts[$key]) : 0;
    };
    $likes = $count('like');
    $boosts = $count('announce');
    $parts = array();

    if ($likes > 0) {
        $parts[] = lang(array('string' => ($likes === 1) ? '{var:1} like' : '{var:1} likes', 'vars' => array(pg_format_number($likes, 0))));
    }

    if ($boosts > 0) {
        $parts[] = lang(array('string' => ($boosts === 1) ? '{var:1} boost' : '{var:1} boosts', 'vars' => array(pg_format_number($boosts, 0))));
    }

    return array(
        '__comments_likes_count' => ($likes > 0) ? pg_format_number($likes, 0) : '',
        '__comments_boosts_count' => ($boosts > 0) ? pg_format_number($boosts, 0) : '',
        '__comments_reactions_text' => implode(' · ', $parts),
    );
}

/**
 * The Fediverse likes and boosts of the drawn thread (includes/fn/
 * activitypub_comments.php): none on a site that never saved the Fediverse
 * settings or has the account off, and none for a product's, a group's or
 * an event's thread, which is never published.
 *
 * @param int    $page_id
 * @param string $post_type the thread's item type
 * @param int    $post_id
 * @return array like, announce (int)
 */
function pg_comments_widget_reactions($page_id, $post_type, $post_id)
{
    $none = array('like' => 0, 'announce' => 0);

    if (pg_config_text('ap_settings') === '') {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_comments.php');

    if (!pg_ap_enabled()) {
        return $none;
    }

    return pg_ap_reaction_counts(pg_ap_thread_objects(pg_ap_site(), $page_id, $post_type, $post_id));
}

/**
 * The thread tokens of a comment e-mail, raw: one comment, the thread
 * page's label, intro and closed message, the name of the product, group,
 * event, record or page the thread is about; the
 * visitor's (the featured and sign-in links, the name they post as, the
 * comment they answer, the watcher count) and the Fediverse likes and boosts
 * are ''. Pure but for the translation.
 *
 * @param mixed $settings  pg_comments_settings() of the thread page
 * @param mixed $item_name pg_comment_mail_item_name() of the thread
 * @return array
 */
function pg_comments_email_thread_values($settings, $item_name = '')
{
    $settings = is_array($settings) ? $settings : array();
    $text = function ($key) use ($settings) {
        return (isset($settings[$key]) && is_scalar($settings[$key]) && !is_bool($settings[$key])) ? (string) $settings[$key] : '';
    };
    $label = $text('label');

    return array(
        '__comments_title' => '1 ' . get_comment_label(array('label' => $label, 'number' => 1)),
        '__comments_count' => '1',
        '__comments_label' => get_comment_label(array('label' => $label)),
        '__comments_label_plural' => get_comment_label(array('label' => $label, 'number' => 2)),
        '__comments_intro' => $text('message'),
        '__comments_closed_message' => ($text('closed_message') !== '') ? $text('closed_message') : lang("We're sorry. New comments are no longer being accepted."),
        '__comments_show_all_url' => '',
        '__comments_show_featured_url' => '',
        '__login_url' => '',
        '__comment_author_name' => '',
        '__reply_to_name' => '',
        '__watcher_count_text' => '',
        '__comments_item_name' => (is_scalar($item_name) && !is_bool($item_name)) ? (string) $item_name : '',
    ) + pg_comments_reaction_values(array());
}

/**
 * A comment's stars as characters (^^__comment_stars_text^^): the first
 * $rating filled star characters, then empty ones to five; an e-mail
 * draws them in place of the drawings, which mail clients leave out. ''
 * for a rating outside 1-5.
 * Pure.
 *
 * @param mixed $rating
 * @return string
 */
function pg_comments_stars_text($rating)
{
    $n = _pg_comments_rating_value($rating);

    if ($n === 0) {
        return '';
    }

    return str_repeat("\u{2605}", $n) . str_repeat("\u{2606}", 5 - $n);
}

/**
 * The values a comment e-mail's comment takes in place of a live page's,
 * raw. Pure but for the translation.
 *
 * - __comment_date, __comment_time, __comment_seller_reply_date: the
 *   absolute dates the
 *   sender gives ($dates 'date', 'seller_reply_date'), whatever the page's
 *   date setting: "a moment ago" is wrong once the e-mail is read later.
 * - __comment_file_url: the file on the site's address ($site_base, raw:
 *   URL_SCHEME . HOSTNAME_SETTING . PATH) when the comment has one, else
 *   ''.
 * - __comment_staff_name, __comment_edit_url, __comment_status: '', for
 *   nobody is staff in an e-mail and only a published comment is drawn.
 *
 * @param mixed $row       the comment's row
 * @param mixed $flags     pg_comments_widget_row_flags()
 * @param mixed $site_base the site's absolute address
 * @param mixed $dates     'date', 'seller_reply_date'
 * @return array
 */
function pg_comments_email_row_values($row, $flags, $site_base, $dates)
{
    $flags = is_array($flags) ? $flags : array();
    $dates = is_array($dates) ? $dates : array();
    $site_base = (is_scalar($site_base) && !is_bool($site_base)) ? (string) $site_base : '';
    $date = function ($key) use ($dates) {
        return (isset($dates[$key]) && is_scalar($dates[$key]) && !is_bool($dates[$key])) ? (string) $dates[$key] : '';
    };
    $file_name = _pg_comments_row_text($row, 'file_name');

    return array(
        '__comment_date' => $date('date'),
        '__comment_time' => $date('date'),
        '__comment_seller_reply_date' => $date('seller_reply_date'),
        '__comment_file_url' => (!empty($flags['comment_has_file']) && ($file_name !== '') && ($site_base !== '')) ? $site_base . encode_url_path($file_name) : '',
        '__comment_staff_name' => '',
        '__comment_edit_url' => '',
        '__comment_status' => '',
    );
}

/**
 * Fill every ^^__comment_datetime^^ of a comment e-mail's row markup with
 * the comment's time ($datetime, 'Y-m-d H:i:s' in the site's zone), escaped
 * as the token escape writes a value. Pure but for the translation of the
 * default format.
 *
 * The design's %%format%% is kept, written with date() in the site's time
 * zone; no format and the 'relative' one take the default display shape
 * (pg_sw_default_date_format()). The record date rules
 * (prepare_form_data_for_output()) are not used: they would freeze a
 * relative time at sending ("a moment ago" once the e-mail is read later)
 * and, for a signed-in sender with a zone of their own, write the tooltip
 * and any zone format (T, e) in the sender's zone, not the recipients'
 * site's. A $datetime that does not read as a time leaves the markup alone
 * for the token sweep.
 *
 * @param mixed $html
 * @param mixed $datetime
 * @return mixed the markup, or $html when it is not a string
 */
function pg_comments_email_fill_datetime($html, $datetime)
{
    if (!is_string($html) || !is_string($datetime) || ($datetime === '')) {
        return $html;
    }

    $timestamp = strtotime($datetime);

    if ($timestamp === false) {
        return $html;
    }

    return preg_replace_callback('/\^\^__comment_datetime\^\^(?:%%(.*?)%%)?/', function ($match) use ($timestamp) {
        // A format typed into the rich-text editor may carry HTML entities,
        // which date() would read as format characters.
        $format = isset($match[1]) ? unhtmlspecialchars($match[1]) : '';

        if (($format === '') || ($format === 'relative')) {
            $format = pg_sw_default_date_format('date and time');
        }

        return h(date($format, $timestamp));
    }, $html);
}

/**
 * Whether the e-mail branch leaves a node out of the widget's tree: a
 * semantic form, input, select, textarea or button, a button component
 * drawn as a button or an input, a node shown only while the form answers
 * a comment (is_replying), the control that stops answering
 * (comment_reply_cancel) and the writer's picture (__comment_avatar_url).
 * An e-mail holds no form and no control that needs the page's script;
 * links stay. Pure. The canvas twin is
 * _sdCommentsEmailDrops() in assets/js/style_designer.js.
 *
 * @param mixed $node
 * @return bool
 */
function pg_comments_email_drops($node)
{
    if (!is_array($node)) {
        return false;
    }

    $type = (isset($node['type']) && is_string($node['type'])) ? $node['type'] : '';
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();

    if ($type === 'semantic') {
        $tag = (isset($props['tag']) && is_string($props['tag'])) ? strtolower($props['tag']) : '';

        if (in_array($tag, array('form', 'input', 'select', 'textarea', 'button'), true)) {
            return true;
        }
    }

    if (($type === 'component') && isset($props['componentType']) && ($props['componentType'] === 'btn')) {
        $element = (isset($props['btnElement']) && is_string($props['btnElement'])) ? $props['btnElement'] : 'a';

        if (($element === 'button') || ($element === 'input')) {
            return true;
        }
    }

    if (isset($bindings['eo_visible_if']) && ($bindings['eo_visible_if'] === 'is_replying')) {
        return true;
    }

    // The writer's picture: a data: address most mail clients refuse.
    if (isset($bindings['src']) && ($bindings['src'] === '__comment_avatar_url')) {
        return true;
    }

    return isset($bindings['action']) && ($bindings['action'] === 'comment_reply_cancel');
}

/**
 * Whether a node is a control _pg_member_drop_controls() reads: a semantic
 * input, select, textarea or button, or a button component.
 *
 * @param mixed $node
 * @return bool
 */
function _pg_comments_email_is_control($node)
{
    if (!is_array($node) || !isset($node['type'])) {
        return false;
    }

    if ($node['type'] === 'semantic') {
        $tag = (isset($node['props']['tag']) && is_string($node['props']['tag'])) ? strtolower($node['props']['tag']) : '';
        return in_array($tag, array('input', 'select', 'textarea', 'button'), true);
    }

    return ($node['type'] === 'component') && isset($node['props']['componentType']) && ($node['props']['componentType'] === 'btn');
}

/**
 * Take out of a comments widget's tree, before an e-mail draws it, every
 * node pg_comments_email_drops() names. Pure.
 *
 * Forms, the "Replying to" box and the cancel control go with what they
 * hold; fields and buttons go with their <label for> and the wrapper they
 * leave empty (_pg_member_drop_controls()); a wrapper a form leaves empty
 * goes too. The flags already hide most of them in an e-mail: this also
 * removes what a flag keeps for the page's script (a "Replying to" box with
 * the hidden attribute, which mail clients ignore) and any control a
 * design placed outside a form.
 *
 * @param mixed $tree
 * @return void
 */
function pg_comments_email_strip(&$tree)
{
    if (!is_array($tree)) {
        return;
    }

    _pg_comments_email_strip_walk($tree, 0);
    _pg_member_drop_controls($tree, function ($tag, $attrs, $node) {
        return pg_comments_email_drops($node);
    });
}

/**
 * pg_comments_email_strip()'s walk over one node's children: the nodes it
 * drops that are not controls (forms, replying boxes, a cancel link) leave,
 * and a semantic wrapper they leave empty is marked as
 * _pg_member_drop_controls() marks one, so it leaves too.
 *
 * @param array $node
 * @param int   $depth
 * @return void
 */
function _pg_comments_email_strip_walk(&$node, $depth)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children']) || ($depth > 200)) {
        return;
    }

    $kept = array();

    foreach ($node['children'] as $child) {
        if (pg_comments_email_drops($child) && !_pg_comments_email_is_control($child)) {
            continue;
        }

        _pg_comments_email_strip_walk($child, $depth + 1);
        $kept[] = $child;
    }

    if (!$kept && isset($node['type']) && ($node['type'] === 'semantic')) {
        $node['props']['_pg_member_empty'] = true;
    }

    $node['children'] = array_values(array_filter($kept, function ($child) {
        return !(is_array($child) && !empty($child['props']['_pg_member_empty']));
    }));
}

/**
 * What pg_comments_widget_draw() takes to draw one comment in a comment
 * e-mail, from the comment, the published comment it answers (or null), its
 * thread page's row and the widget's options. Pure but for the translation.
 *
 * Nobody reads it: no staff, no pending comment, no own comment, no form,
 * no watch or staff control, no server section; the reply link only when
 * the comment may be answered ($env 'reply_ok'). The facts the renderer
 * reads go in $env: widget_id, allow_new (pg_comments_allow_new()),
 * reply_ok (pg_comments_email_reply_ok()), base and query
 * (pg_comments_email_link_values()), site (the site's absolute address),
 * dates (pg_comments_email_row_values()), badge_label (the site's), item
 * (a product, group or event thread), review (a product's reviews: never
 * featured, as on the page) and item_name (pg_comment_mail_item_name()).
 * ^^__comment_datetime^^ is always given: the comment's time, which the
 * draw writes with pg_comments_email_fill_datetime() (flag is_email).
 *
 * @param mixed $comment the comment's row
 * @param mixed $parent  the answered comment's row, or null
 * @param mixed $page    the thread page's row
 * @param mixed $cfg     the widget's system_region_config
 * @param mixed $env
 * @return array
 */
function pg_comments_email_draw_data($comment, $parent, $page, $cfg, $env)
{
    $comment = is_array($comment) ? $comment : array();
    $parent = is_array($parent) ? $parent : null;
    $env = is_array($env) ? $env : array();
    $settings = pg_comments_settings($page);
    $options = pg_comments_widget_options($cfg);
    $allow_new = !empty($env['allow_new']);
    $reply_ok = !empty($env['reply_ok']);
    $badge_label = (isset($env['badge_label']) && is_scalar($env['badge_label'])) ? (string) $env['badge_label'] : '';
    $review = !empty($env['review']);

    if ($review) {
        $options['featured'] = 'none';
    }

    $entry = pg_comments_email_entry($comment, $parent, $options['featured']);

    $thread_flags = pg_comments_widget_thread_flags(array(
        'email' => true,
        'allow_new' => $allow_new,
        'count' => 1,
        'featured_mode' => $options['featured'],
        'rating_on' => $settings['rating'],
        'files_on' => $settings['attachments'],
        'watching_on' => ($settings['watcher_email_page_id'] > 0),
        'item' => !empty($env['item']),
        'review' => $review,
    ));
    $row_flags = pg_comments_widget_row_flags($comment, $entry['featured'],
        array('is_staff' => false, 'sees_pending' => false, 'own_ids' => array(), 'rating_on' => $settings['rating'], 'badge_label' => $badge_label),
        array('depth' => 0, 'quoted' => $entry['quoted'], 'replies' => 0));
    // A photo needs the site's absolute address: a mail reader has no other.
    if (empty($env['site'])) {
        $row_flags['comment_has_image'] = false;
    }
    $created = (int) _pg_comments_row_text($comment, 'created_timestamp');
    $label_lower = pg_comment_label_in_sentence(get_comment_label(array('label' => $settings['label'])));

    $values = array_merge(
        pg_comments_widget_row_values($comment, $row_flags, array('is_staff' => false, 'sees_pending' => false, 'show_date' => false, 'label_lower' => $label_lower, 'badge_label' => $badge_label)),
        pg_comments_email_row_values($comment, $row_flags, isset($env['site']) ? $env['site'] : '', isset($env['dates']) ? $env['dates'] : array()),
        pg_comments_email_link_values(isset($env['base']) ? $env['base'] : '', isset($env['query']) ? $env['query'] : '', $entry, $entry['quoted'] ? $parent : null, $reply_ok));

    return array(
        'widget_id' => isset($env['widget_id']) ? (int) $env['widget_id'] : 0,
        'thread_flags' => $thread_flags,
        'thread_values' => pg_comments_email_thread_values($settings, isset($env['item_name']) ? $env['item_name'] : ''),
        'rows' => array(array(
            'id' => $entry['id'],
            'flags' => $row_flags,
            'values' => $values,
            'datetime' => ($created > 0) ? date('Y-m-d H:i:s', $created) : '',
            'depth' => 0,
            'reply_ok' => $reply_ok,
        )),
        'form' => array('can_comment' => false),
        'controls' => array(
            'can_reply' => $reply_ok,
            'replying' => false,
            'cancel_url' => '',
            'share_copied' => '',
            'share_prompt' => '',
            'can_watch' => false,
            'is_watcher' => false,
            'is_staff' => false,
            'allow_new' => $allow_new,
        ),
        'sections' => array(),
        'slots' => array(),
        'edit_chips' => false,
    );
}

/**
 * Whether a comment e-mail's draw holds the comment: its row's anchor
 * (id="c-<id>", pg_comments_row_root_id()) and a link to its permalink
 * ($comment_url, as the token escape writes it into an href). A design
 * whose list a flag leaves out of an e-mail, or whose comment carries no
 * link to itself (the Share link, or a link bound to ^^__comment_url^^),
 * does not count: the renderer then prints nothing and the e-mail keeps
 * its fixed markup, with the comment and its "View or Reply" link. Pure.
 *
 * @param mixed $html
 * @param mixed $comment_id
 * @param mixed $comment_url the raw __comment_url
 * @return bool
 */
function pg_comments_email_drew($html, $comment_id, $comment_url)
{
    $id = _pg_comments_widget_page_key($comment_id);

    if (!is_string($html) || ($html === '') || ($id <= 0) || !is_string($comment_url) || ($comment_url === '')) {
        return false;
    }

    return (strpos($html, ' id="c-' . $id . '"') !== false)
        && (strpos($html, 'href="' . h($comment_url) . '"') !== false);
}

/**
 * Whether get_page_content() adds a comment e-mail's fixed comment markup
 * ($extra_system_content) to the e-mail page's System region: always,
 * unless the page is drawn for an e-mail and a comments widget on it drew
 * that comment in this pass ($pages, the record the widget pass handed
 * back, pg_comments_widget_pages()). Only the e-mail branch
 * (_pg_comments_widget_email()) claims an e-mail page, and only after it
 * drew the comment with its link, so an e-mail page without a comments
 * widget keeps the markup as before. Pure.
 *
 * @param mixed $email   the page is drawn for an e-mail
 * @param mixed $page_id the page drawn
 * @param mixed $pages
 * @return bool
 */
function pg_comments_email_keeps_fixed_markup($email, $page_id, $pages)
{
    return !($email && is_array($pages) && pg_comments_widget_drawn($page_id, $pages));
}

// ============================================================================
// The renderer
// ============================================================================

/**
 * What a page shows of comments (pg_comments_page_census_facts(): widgets,
 * blocks, nested_record, top_record), from the page's stored tree
 * (pg_page_tree_json(), with its design's fallback) and the components it
 * reaches (pg_comments_component_census(): one query per level of nesting,
 * at most 8 levels and 500 components, none when the page places no
 * component); cached per page for the request, at most 256 pages. No page
 * (an id that is not above 0) shows nothing.
 *
 * @param mixed $page_id
 * @return array
 */
function pg_comments_page_facts($page_id)
{
    static $cache = array();
    $page_id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if ($page_id <= 0) {
        return array('widgets' => 0, 'blocks' => 0, 'nested_record' => false, 'top_record' => false);
    }

    if (isset($cache[$page_id])) {
        return $cache[$page_id];
    }

    if (count($cache) >= 256) {
        $cache = array();
    }

    $census = pg_comments_tree_census(json_decode((string) pg_page_tree_json($page_id), true));
    $components = $census['refs'] ? pg_comments_component_census(array_keys($census['refs'])) : array();

    return $cache[$page_id] = pg_comments_page_census_facts($census, $components);
}

/**
 * Whether a page places a form_item_view widget below its top level
 * (pg_comments_page_facts()'s 'nested_record').
 *
 * @param mixed $page_id
 * @return bool
 */
function pg_comments_page_nested_record($page_id)
{
    $facts = pg_comments_page_facts($page_id);

    return $facts['nested_record'];
}

/**
 * Whether a page places a comments widget, on the page itself or in a
 * component it reaches (pg_comments_page_facts()'s 'widgets'). mail.php
 * asks it of a comment e-mail page before naming the comment to it; the
 * e-mail branch asks it of the thread page before offering a reply link.
 *
 * @param mixed $page_id
 * @return bool
 */
function pg_comments_page_has_widget($page_id)
{
    $facts = pg_comments_page_facts($page_id);

    return ($facts['widgets'] > 0);
}

/**
 * Whether another page names this one as its submitter or watcher comment
 * e-mail page: one count over the page table.
 *
 * @param mixed $page_id
 * @return bool
 */
function pg_comments_is_email_page($page_id)
{
    $id = _pg_comments_widget_page_key($page_id);

    if ($id <= 0) {
        return false;
    }

    return ((int) db_value(
        "SELECT COUNT(*)
        FROM page
        WHERE
            (comments_submitter_email_page_id = '" . $id . "')
            OR (comments_watcher_email_page_id = '" . $id . "')") > 0);
}

/**
 * The row of the page whose thread a comments widget draws: its name,
 * folder, type and comment settings, or null when there is no such page.
 *
 * @param int $page_id
 * @return array|null
 */
function _pg_comments_widget_page_row($page_id)
{
    $page = db_page_item(
        "SELECT
            page_id,
            page_name,
            page_folder,
            page_type,
            comments,
            comments_label,
            comments_message,
            comments_rating,
            comments_allow_new_comments,
            comments_disallow_new_comment_message,
            comments_automatic_publish,
            comments_allow_user_to_select_name,
            comments_require_login_to_comment,
            comments_allow_file_attachments,
            comments_show_submitted_date_and_time,
            comments_administrator_email_to_email_address,
            comments_administrator_email_conditional_administrators,
            comments_submitter_email_page_id,
            comments_watcher_email_page_id,
            comments_watchers_managed_by_submitter
        FROM page
        WHERE page_id = '" . (int) $page_id . "'
        LIMIT 1");

    return is_array($page) ? $page : null;
}

/**
 * The comment a comment e-mail names and the comment it answers, as
 * pg_comments_rows() reads a thread's rows, with its thread (page_id,
 * item_type, item_id) and parent_id (0 before 11.0.31): 'comment' and
 * 'parent', each a row or null. The parent is read only when the comment
 * answers another one. Whether either may be shown is the caller's to
 * decide.
 *
 * @param mixed $comment_id
 * @return array 'comment', 'parent'
 */
function pg_comments_email_rows($comment_id)
{
    $out = array('comment' => null, 'parent' => null);
    $id = _pg_comments_widget_page_key($comment_id);

    if ($id <= 0) {
        return $out;
    }

    $out['comment'] = _pg_comments_email_row($id);
    $parent_id = ($out['comment'] !== null) ? _pg_comments_row_int($out['comment'], 'parent_id') : 0;

    if (($parent_id > 0) && ($parent_id !== $id)) {
        $out['parent'] = _pg_comments_email_row($parent_id);
    }

    return $out;
}

/**
 * One comment's row for pg_comments_email_rows(), or null.
 *
 * @param int $id
 * @return array|null
 */
function _pg_comments_email_row($id)
{
    $row = db_item(
        "SELECT
            comments.id,
            comments.page_id,
            comments.item_type,
            comments.item_id,
            comments.name,
            comments.message,
            files.name as file_name,
            files.size as file_size,
            comments.published,
            comments.publish_date_and_time,
            comments.publish_cancel,
            comments.featured,
            comments.rating,
            " . (pg_reviews_ready() ? "comments.verified_order_id," : "0 AS verified_order_id,") . "
            " . (pg_review_replies_ready() ? "comments.seller_reply, comments.seller_reply_at," : "'' AS seller_reply, 0 AS seller_reply_at,") . "
            user.user_username as username,
            user.user_role,
            user.user_id,
            user.user_badge,
            user.user_badge_label,
            comments.created_timestamp,
            " . (pg_product_questions_ready() ? "comments.kind," : "'comment' AS kind,") . "
            " . (pg_comment_replies_ready() ? "comments.parent_id" : "0 AS parent_id") . "
        FROM comments
        LEFT JOIN files ON comments.file_id = files.id
        LEFT JOIN user ON comments.created_user_id = user.user_id
        WHERE comments.id = '" . (int) $id . "'
        LIMIT 1");

    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * The comments widget in a comment e-mail: the one comment the sender names
 * (pg_sw_render_context()'s 'comment_id', which only mail.php's submitter
 * and watcher e-mails pass, to an e-mail page that places the widget),
 * drawn in the widget's layout for nobody.
 *
 * Nothing is drawn, and nothing claimed, for a comment the e-mail page may
 * not draw (pg_comments_email_decision(): unpublished, an item its page
 * does not show, an unverified comment under a product, an e-mail page
 * that is not the thread page's), for an item whose address is gone, nor
 * when the draw leaves the comment or its link out (pg_comments_email_drew():
 * a list shown only to a visitor, a design without a link to the comment):
 * the e-mail then keeps its fixed comment markup. Once drawn, the e-mail
 * page is claimed, so get_page_content() leaves that markup out and a
 * second comments widget on the page prints nothing.
 *
 * The request is the poster's, a moderator's, the job's or an API app's, so
 * the branch reads no session, no form state, no CAPTCHA, no token, no
 * address and no viewer: links are built from the thread page's row on the
 * configured host, dates are absolute, every form and control is stripped
 * (pg_comments_email_strip()).
 *
 * @param array $tree      the widget's decoded tree
 * @param int   $widget_id
 * @param array $cfg       its system_region_config
 * @param array $ctx       pg_sw_render_context()
 * @return string
 */
function _pg_comments_widget_email($tree, $widget_id, $cfg, $ctx)
{
    $email_page = _pg_comments_widget_page_key(isset($ctx['page_id']) ? $ctx['page_id'] : 0);
    $comment_id = _pg_comments_widget_page_key(isset($ctx['comment_id']) ? $ctx['comment_id'] : 0);

    if (($email_page <= 0) || ($comment_id <= 0)) {
        return '';
    }

    $read = pg_comments_email_rows($comment_id);
    $comment = $read['comment'];

    if ($comment === null) {
        return '';
    }

    $page = _pg_comments_widget_page_row(_pg_comments_row_int($comment, 'page_id'));
    $type = _pg_comments_row_text($comment, 'item_type');
    $item = _pg_comments_row_int($comment, 'item_id');

    // A designed page showing one product holds that product's reviews, as
    // a catalog detail page does.
    if (is_array($page) && ($type !== 'submitted_form')) {
        $page['page_type'] = pg_comment_thread_page_type((int) $page['page_id'], $page['page_type']);
    }
    $is_item = ($type !== '') && ($type !== 'submitted_form');
    $review = $is_item && pg_review_gate_applies($type, $item);

    if (!pg_comments_email_decision($comment, $page, $email_page, $review)) {
        return '';
    }

    // What the page needs to show the item: '?r=' for a record, the
    // product's or group's address name, the event's ?id=. An item whose
    // address is gone has no page to link to.
    $query = get_query_string_for_page_url(($type === 'submitted_form') ? 'form item view' : (string) $page['page_type'], $item, $type);

    if ($is_item && ($query === '')) {
        return '';
    }

    $settings = pg_comments_settings($page);
    $thread_page = (int) $page['page_id'];

    // The comment it answers is quoted only when everybody may read it:
    // published and in the same thread.
    $parent = null;

    if (pg_comment_parent_told($read['parent'], $thread_page) !== null) {
        $check = pg_comment_parent_ok(_pg_comments_row_int($read['parent'], 'id'), $read['parent'], $thread_page, $type, $item,
            array('left_pages' => array(_pg_comments_row_int($read['parent'], 'page_id') => array('staff' => false))));

        // Under a product only a verified purchase shows.
        if ($check['accept'] && ($check['parent_id'] > 0) && (!$review || (_pg_comments_row_int($read['parent'], 'verified_order_id') > 0))) {
            $parent = $read['parent'];
        }
    }

    $allow_new = pg_comments_allow_new($thread_page, $type, $item, $settings['allow_new']);

    // A reply link only where the thread page's own comments widget takes
    // ?reply_to=; a page that keeps its classic block ignores it. None under
    // a product: an answer there is a review, which only a buyer with a
    // purchase left to review may write (pg_review_eligibility()).
    $reply_ok = !$review && pg_comments_email_reply_ok($settings['enabled'], $allow_new, pg_comment_replies_ready(),
        pg_comments_page_has_widget($thread_page) && !pg_comments_widget_classic_thread($page['page_type'], ($type === 'submitted_form')));

    // Absolute dates in the site's time zone, as the fixed markup writes
    // them: the e-mail is read later, by people in other zones. Plain text:
    // the token escape would print the <time> tag around them as words.
    $created = (int) _pg_comments_row_text($comment, 'created_timestamp');
    $reply_at = (int) _pg_comments_row_text($comment, 'seller_reply_at');
    $absolute = function ($timestamp) {
        return get_absolute_time(array('timestamp' => $timestamp, 'size' => 'long', 'timezone_type' => 'site', 'format' => 'plain_text'));
    };

    // Mailed links use the configured hostname, never the Host header of
    // the request that sends the e-mail.
    $site = URL_SCHEME . HOSTNAME_SETTING . PATH;

    $data = pg_comments_email_draw_data($comment, $parent, $page, $cfg, array(
        'widget_id' => (int) $widget_id,
        'allow_new' => $allow_new,
        'reply_ok' => $reply_ok,
        'base' => $site . encode_url_path((string) $page['page_name']),
        'query' => $query,
        'site' => $site,
        'dates' => array(
            'date' => ($created > 0) ? $absolute($created) : '',
            'seller_reply_date' => ($reply_at > 0) ? $absolute($reply_at) : '',
        ),
        'badge_label' => defined('BADGE_LABEL') ? (string) BADGE_LABEL : '',
        'item' => $is_item,
        'review' => $review,
        'item_name' => pg_comment_mail_item_name($thread_page, $type, $item),
    ));

    // As on the page, a node bound to a token only a list of recent
    // comments fills leaves with what it holds.
    pg_comments_email_strip($tree);
    pg_comments_drop_mode_bindings($tree, 'thread');
    $html = pg_comments_widget_draw($tree, $data);

    // Claimed only once the comment and its link are in: the claim is what
    // leaves the fixed markup out of the e-mail.
    if (!pg_comments_email_drew($html, $comment_id, $data['rows'][0]['values']['__comment_url'])) {
        return '';
    }

    if (!pg_comments_widget_claim($email_page)) {
        return '';
    }

    return $html;
}

/**
 * The address of the "Sign in" link for a visitor who must sign in to
 * comment, bringing them back to #software_add_comment. On a page of a
 * visual design, the designed sign-in page (pg_sw_sign_in_url()), as every
 * other sign-in link of the page; on a classic page, the legacy registration
 * entrance page when the site has one outside the Recycle Bin (the sample
 * content of every installation has one). Without the first of the two the
 * other, without both the registration_entrance.php screen.
 *
 * $back, when given, is where the sign-in leads back to in place of the
 * form (a comment, for the like control).
 *
 * @param int         $page_id
 * @param string|null $back
 * @return string
 */
function pg_comments_widget_login_url($page_id, $back = null)
{
    $back = is_string($back) ? $back : pg_visitor_return_url('#software_add_comment');
    $entrance = pg_page_read('page folder registration entrance', function () {
        $row = pg_page_type_live_row('registration entrance');

        return ($row === null) ? null : (string) get_page_name((int) $row['page_id']);
    });

    $screen = ($entrance !== null) ? encode_url_path($entrance) : OUTPUT_SOFTWARE_DIRECTORY . '/registration_entrance.php';
    $fallback = OUTPUT_PATH . $screen . '?send_to=' . urlencode($back);

    if (($entrance !== null) && !pg_sw_page_is_visual($page_id)) {
        return $fallback;
    }

    return pg_sw_sign_in_url($back, $fallback, 'registration entrance', true, (int) $page_id);
}

/**
 * Where the like control sends a signed-out visitor, for every comment at
 * once: $url is the sign-in address (pg_comments_widget_login_url()) whose
 * way back names the comment as PGLIKECID; it comes back with
 * ^^__comment_id^^ there, which each row fills (a caret of the address
 * itself as %5E, so no other token can be filled into it). 'action' and
 * 'params' are the same address split for a form that asks for it (a
 * button), the params decoded, PGLIKECID kept for the form to replace. An $url
 * without PGLIKECID, or that is not a string, gives nothing ('url' ''). Pure.
 *
 * @param mixed $url
 * @return array 'url', 'action', 'params' (name => value)
 */
function pg_comments_widget_like_sign_in($url)
{
    if (!is_string($url) || (strpos($url, 'PGLIKECID') === false)) {
        return array('url' => '', 'action' => '', 'params' => array());
    }

    $at = strpos($url, '?');
    $params = array();

    if ($at !== false) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        foreach ($query as $name => $value) {
            if (is_string($value)) {
                $params[(string) $name] = $value;
            }
        }
    }

    return array(
        'url' => str_replace(array('^', 'PGLIKECID'), array('%5E', '^^__comment_id^^'), $url),
        'action' => ($at === false) ? $url : substr($url, 0, $at),
        'params' => $params,
    );
}

/**
 * One comment's token values, raw (pg_comments_widget_draw() escapes them).
 * A thread and a list of recent comments both draw them;
 * ^^__comment_excerpt^^ is the start of the comment's own words
 * (pg_comments_quote_excerpt()).
 *
 * $env: is_staff, sees_pending, show_date, label_lower, badge_label.
 *
 * @param array $row   the comment row
 * @param array $flags pg_comments_widget_row_flags()
 * @param array $env
 * @return array
 */
function pg_comments_widget_row_values($row, $flags, $env)
{
    $id = _pg_comments_row_int($row, 'id');
    $is_staff = !empty($env['is_staff']);
    $has_file = !empty($flags['comment_has_file']);
    $has_rating = !empty($flags['comment_has_rating']);
    $file_name = _pg_comments_row_text($row, 'file_name');
    // The answer to a product question is read as the shop's, whatever name
    // an earlier one was stored under.
    $is_answer = (_pg_comments_row_text($row, 'kind') === 'answer');
    $name = $is_answer ? pg_product_question_shop_name() : _pg_comments_row_text($row, 'name');
    $reply = _pg_comments_row_text($row, 'seller_reply');
    $reply_at = (int) _pg_comments_row_text($row, 'seller_reply_at');
    $created = (int) _pg_comments_row_text($row, 'created_timestamp');
    $when = '';

    if (!empty($flags['comment_is_scheduled'])) {
        // Lower-case "A moment", which stands in the middle of the sentence.
        $when = str_replace(lang('A moment'), lang('a moment'), get_relative_time(array(
            'timestamp' => strtotime(_pg_comments_row_text($row, 'publish_date_and_time')),
            'format' => 'plain_text',
        )));
    }

    $badge = '';

    if ($is_answer) {
        $badge = lang('Answer from the shop');
    } elseif (!empty($flags['comment_has_badge'])) {
        $badge = (_pg_comments_row_text($row, 'user_badge_label') !== '') ? _pg_comments_row_text($row, 'user_badge_label') : (string) $env['badge_label'];
    }

    return array(
        '__comment_id' => (string) $id,
        '__comment_anchor' => 'c-' . $id,
        '__comment_name' => pg_comment_display_name($name),
        '__comment_staff_name' => $is_staff ? _pg_comments_row_text($row, 'username') : '',
        '__comment_message_html' => convert_text_to_html(_pg_comments_row_text($row, 'message')),
        '__comment_excerpt' => pg_comments_quote_excerpt(_pg_comments_row_text($row, 'message')),
        '__comment_date' => !empty($env['show_date']) ? get_relative_time(array('timestamp' => $created, 'format' => 'plain_text')) : '',
        '__comment_rating' => $has_rating ? (string) (int) _pg_comments_row_text($row, 'rating') : '',
        '__comment_rating_label' => $has_rating ? pg_comments_rating_label(_pg_comments_row_text($row, 'rating')) : '',
        // The stars part draws these in an e-mail (pg_sw_parts_mail_stars()).
        '__comment_stars_text' => $has_rating ? pg_comments_stars_text(_pg_comments_row_text($row, 'rating')) : '',
        '__comment_badge' => $badge,
        '__comment_file_name' => $has_file ? $file_name : '',
        '__comment_file_url' => $has_file ? OUTPUT_PATH . encode_url_path($file_name) : '',
        '__comment_file_size' => $has_file ? convert_bytes_to_string(_pg_comments_row_text($row, 'file_size')) : '',
        '__comment_status' => pg_comments_widget_status_text($flags, !empty($env['sees_pending']), (string) $env['label_lower'], $when,
            (bool) _pg_comments_row_text($row, 'publish_cancel')),
        '__comment_seller_reply_html' => (trim($reply) !== '') ? convert_text_to_html($reply) : '',
        '__comment_seller_reply_date' => ($reply_at > 0) ? get_relative_time(array('timestamp' => $reply_at, 'format' => 'plain_text')) : '',
        '__comment_edit_url' => $is_staff ? pg_sw_backend_edit_url('edit_comment.php', $id) : '',
        '__comment_avatar_url' => pg_comments_avatar_url(pg_comment_display_name($name), '', $is_answer ? 0 : _pg_comments_row_int($row, 'user_id')),
    );
}

/**
 * A comment's picture (^^__comment_avatar_url^^): the member's photo, else
 * the first letter of the name shown on a coloured circle
 * (pg_initials_avatar_url()), its colour kept by the member, or by the name
 * for a visitor. Pure.
 *
 * @param mixed $name  the name the comment shows
 * @param mixed $photo the member's photo address, '' for none
 * @param mixed $user_id the writer's account, 0 for a visitor
 * @return string
 */
function pg_comments_avatar_url($name, $photo, $user_id)
{
    if (is_string($photo) && ($photo !== '')) {
        return $photo;
    }

    $name = trim(is_scalar($name) ? (string) $name : '');
    $letter = ($name !== '') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : '?';
    $user_id = is_numeric($user_id) ? (int) $user_id : 0;

    return pg_initials_avatar_url($letter, 'contact', ($user_id > 0) ? 'user-' . $user_id : $name);
}

/**
 * The photos of the members who wrote the comments drawn, by account: the
 * picture of each one's contact that has one (as the Login Region shows it).
 *
 * @param array $user_ids
 * @return array user id => address
 */
function pg_comments_widget_photos($user_ids)
{
    $ids = array();

    foreach ((array) $user_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (string) (int) $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $output = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/');
    $photos = array();
    $result = db_q("SELECT user.user_id, contacts.image, contacts.file_id, files.name AS file_name, files.timestamp AS file_timestamp
        FROM user
        INNER JOIN contacts ON contacts.id = user.user_contact
        LEFT JOIN files ON files.id = contacts.file_id
        WHERE user.user_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", array_values($ids));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $photo = '';

        if (!empty($row['file_id']) && ((string) $row['file_name'] !== '')) {
            $photo = pg_file_stamped_address($output, $row['file_name'], isset($row['file_timestamp']) ? $row['file_timestamp'] : 0);
        } elseif (!empty($row['image'])) {
            $photo = preg_match('#^(https?:)?/#i', (string) $row['image']) ? (string) $row['image'] : $output . $row['image'];
        }

        if ($photo !== '') {
            $photos[(int) $row['user_id']] = $photo;
        }
    }

    return $photos;
}

/**
 * Render a 'comments' system widget: the drawn page's comment thread and the
 * form that adds a comment to it.
 *
 * The thread is the page's own, or on a page whose top-level form_item_view
 * widget shows a record, that record's (pg_sw_record_comment_context()); the
 * page's comment settings decide everything else, as on the classic block.
 * In a comment e-mail it draws only the comment the e-mail names
 * (_pg_comments_widget_email()). It prints nothing without a page, for a
 * second comments widget on the same page, with comments off, for a record
 * the visitor may not see, and on a page with a record widget below its top
 * level. The page
 * is claimed before those refusals, so the classic block never draws a
 * second copy of the thread, even when the widget prints nothing. A legacy
 * 'form item view' page keeps its classic block (pg_comments_widget_classic_thread())
 * and is left to it, unclaimed. A catalog, catalog detail or calendar event
 * view page without a record widget shows the thread of the product,
 * product group or event in its address (pg_comment_address_item()); an
 * address naming no such thread, or one add_comment.php would refuse
 * (pg_comment_thread_verify()), prints nothing. A product's reviews keep
 * their rules: verified purchases only, newest first, the review form only
 * for a buyer (pg_review_eligibility()).
 *
 * The comments come in the widget's order and layout, one page of them
 * (pg_comments_widget_paginate(): ?comments_page=, else the page of the
 * comment ?comment= names); the form answers the comment ?reply_to= (or a
 * refused post) names when the visitor may answer it.
 *
 * Thread tokens: ^^__comments_title^^, ^^__comments_count^^,
 * ^^__comments_label^^, ^^__comments_label_plural^^, ^^__comments_intro^^,
 * ^^__comments_closed_message^^, ^^__comments_show_all_url^^,
 * ^^__comments_show_featured_url^^, ^^__login_url^^,
 * ^^__comment_author_name^^, ^^__reply_to_name^^, ^^__watcher_count_text^^.
 * Row tokens: pg_comments_widget_row_values(),
 * pg_comments_widget_link_values() and ^^__comment_datetime^^. Flags:
 * pg_comments_widget_thread_flags() and pg_comments_widget_row_flags(). The
 * form: pg_comments_apply_form_bindings(); the reply, share, watch and staff
 * controls: pg_comments_apply_control_bindings() and
 * pg_comments_apply_row_bindings().
 *
 * @param mixed  $tree_json
 * @param int    $widget_id
 * @param array  $cfg
 * @param string $mode
 * @return string
 */
function _render_system_widget_comments($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    if ($tree_json === '' || $tree_json === null) {
        return '';
    }

    if (!is_array($cfg)) {
        $cfg = array();
    }

    $tree = json_decode((string) $tree_json, true);

    if (!is_array($tree)) {
        return '';
    }

    $ctx = pg_sw_render_context();

    // A list of recent comments is drawn from its source pages, never from
    // the drawn page: it claims no thread and reads no form state. It goes
    // first, also in an e-mail, where it draws nothing: the e-mail branch
    // below would draw the named comment in the list's layout and claim the
    // e-mail page, so the page's own comments widget would draw nothing.
    if (pg_sw_widget_kind($cfg) === 'comments_recent') {
        return _render_system_widget_comments_recent($tree, $widget_id, $cfg, $mode);
    }

    // A comment e-mail draws the one comment its sender names, for nobody.
    if (!empty($ctx['email'])) {
        return _pg_comments_widget_email($tree, (int) $widget_id, $cfg, $ctx);
    }

    $page_id = isset($ctx['page_id']) ? (int) $ctx['page_id'] : 0;

    if ($page_id <= 0) {
        return '';
    }

    $page = _pg_comments_widget_page_row($page_id);

    if (!is_array($page)) {
        return '';
    }

    // The editor's Preview draws the page with the comment settings the
    // editor holds, saved or not.
    $page = pg_comments_page_override($page, pg_comments_preview_page());

    // The thread: the record the page's form_item_view widget shows, else
    // the page's own. The read thread of a page that shows no record is
    // every comment on the page, as the classic block reads it.
    $record = pg_sw_record_comment_context($page_id);

    // A legacy form item view page keeps its classic block, which picks the
    // record: the page is not claimed, so the block still draws its thread.
    if (pg_comments_widget_classic_thread($page['page_type'], ($record !== null))) {
        return '';
    }

    // Claimed before any other refusal: the widget owns the page's thread
    // even when it then prints nothing (comments off, a record the visitor
    // may not see, a record widget below the top level).
    // A widget set to show a product's questions
    // (includes/fn/product_questions.php) claims them apart from the
    // comments, so the reviews widget beside it still draws.
    $questions = (pg_product_question_widget_shows($cfg) === 'questions');

    if (!($questions ? pg_comments_widget_claim($page_id, 'questions') : pg_comments_widget_claim($page_id))) {
        return '';
    }

    $settings = pg_comments_settings($page);

    if (!$settings['enabled']) {
        return '';
    }

    // A designed page showing one product reads as a catalog detail page.
    $thread_type = ($record === null) ? pg_comment_thread_page_type($page_id, $page['page_type']) : (string) $page['page_type'];

    if ($record !== null) {
        if (empty($record['visible']) || !is_array($record['form'])) {
            return '';
        }

        $post_type = 'submitted_form';
        $post_id = (int) $record['form']['id'];
        $read_thread = array('item_type' => 'submitted_form', 'item_id' => $post_id);
    } elseif (pg_comment_classic_item_types($thread_type) !== array()) {
        // A catalog, catalog detail or calendar event view page shows the
        // thread of the item in its address, picked as the classic block
        // picks it, and only one add_comment.php would take for this page.
        // A designed page showing one product reads as catalog detail.
        $item = pg_comment_address_item($thread_type, pg_comment_address_item_facts($page_id, $thread_type, $ctx, $thread_type !== $page['page_type']));

        if ($item === null) {
            return '';
        }

        if ($item['item_type'] !== '') {
            $verified = pg_comment_thread_verify($page_id, $page['page_type'], $item['item_type'], $item['item_id']);

            if (!$verified['accept']) {
                return '';
            }
        }

        $post_type = $item['item_type'];
        $post_id = $item['item_id'];
        $read_thread = $item;
    } else {
        if (pg_comments_page_nested_record($page_id)) {
            return '';
        }

        $post_type = '';
        $post_id = 0;
        $read_thread = null;
    }

    // Questions are asked about a product only, once 11.0.148 has run; they
    // take no file and no stars, and are counted as questions.
    if ($questions) {
        if (!pg_product_questions_ready() || !pg_review_gate_applies($post_type, $post_id)) {
            return '';
        }

        $settings['rating'] = false;
        $settings['label'] = lang('Question');
    }

    // A product's reviews take a file by the photo review setting alone, as
    // add_comment.php does (includes/fn/reviews.php).
    $settings['attachments'] = pg_comment_attachments_allowed($settings['attachments'], pg_review_gate_applies($post_type, $post_id), pg_review_photos_on());

    if ($questions) {
        $settings['attachments'] = false;
    }

    // Who reads it. The search index stores what a visitor who is not signed
    // in reads; a background render (the editor's Preview, the SEO pass)
    // draws the same and leaves the session of the user whose request runs
    // it alone: no form state read or used up, no CAPTCHA issued, no token.
    $search = defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true);
    $background = pg_seo_rendering();
    $as = pg_preview_as_viewer();
    $audience = pg_comments_widget_audience($search, $background, pg_page_edit_access($page_id, $page['page_folder']) == true, _pg_acct_signed_in());
    // A Preview widget draws for the visitor the operator chose, still as a
    // background render with no session of its own.
    if ($as['preview'] && !$search) $audience['signed_in'] = $as['signed_in'];
    $record_form = ($record !== null)
        ? array('form_editor_user_id' => $record['form']['form_editor_user_id'], 'form_editor_username' => $record['form']['form_editor_username'])
        : null;
    $viewer = pg_comments_viewer($audience['staff'], $audience['session'] ? $record_form : null, !$audience['session']);
    // A record that left other pages is shown with their threads.
    $viewer = pg_comments_viewer_left($viewer, $page_id, $record, $audience['session']);
    $staff = $is_staff = $audience['staff'];
    $signed_in = $audience['signed_in'];
    $user_id = $audience['session'] ? $as['id'] : 0;
    $role = ($audience['session'] && $as['role'] !== null) ? $as['role'] : '';
    $email = $audience['session'] ? $as['email'] : '';
    $form_editor = !empty($viewer['form_editor']) && $audience['session'];

    // Which comments, and which page of them. A page asked for by number
    // (?comments_page=) wins; else the page that holds the comment the
    // address names (?comment=, as the e-mails and the permalinks write it),
    // which also leaves the featured filter; else the featured view the
    // classic block reads from ?comments. The search index is never paged.
    $target = max(0, pg_comment_parent_posted_id(isset($_GET['comment']) ? $_GET['comment'] : null));
    $list_names = pg_product_question_list_names($questions);
    $wanted = pg_comments_widget_page_param(isset($_GET[$list_names['page']]) ? $_GET[$list_names['page']] : null);
    $options = pg_comments_widget_options($cfg);

    if ($target > 0) {
        $view = 'all';
    } else {
        $view = (isset($_GET['comments']) && is_string($_GET['comments'])) ? $_GET['comments'] : null;
    }

    // Questions are drawn with their answers under them, never filtered or
    // pinned by featured.
    if ($questions) {
        $options['layout'] = 'threaded';
        $options['featured'] = 'none';
    }

    $read_options = array('featured' => $options['featured'], 'view' => $view, 'parent_id' => true, 'thread_key' => true);

    if ($questions) {
        $read_options['kind'] = 'questions';
    }

    // Members' likes (includes/fn/comment_likes.php): the widget's switch,
    // and the rule the like door asks of the page. Never for questions, nor
    // in the search index.
    $likes_on = $options['likes'] && !$questions && !$search && pg_comment_likes_ready()
        && pg_comment_likes_page_decision(pg_comment_likes_page_widgets($page_id), pg_comments_page_facts($page_id)['blocks'], $page['page_type']);

    if ($likes_on) {
        $read_options['likes'] = true;
    }

    // The writer's own Edit and Delete (includes/fn/comment_own.php): the
    // widget's switch and the rule the door asks of the page; the "Edited"
    // mark reads who changed a comment last.
    $own_on = $options['own_edit'] && !$questions && !$search
        && pg_comment_likes_page_decision(pg_comment_likes_page_widgets($page_id), pg_comments_page_facts($page_id)['blocks'], $page['page_type'], 'pg_comment_own_switch');
    $read_options['edited'] = true;
    // The comment whose edit form (?comment_edit=) or delete question
    // (?comment_delete=) the visitor opened: its page is drawn.
    $own_edit_id = $own_on ? max(0, pg_comment_parent_posted_id(isset($_GET['comment_edit']) ? $_GET['comment_edit'] : null)) : 0;
    $own_delete_id = ($own_on && ($own_edit_id === 0)) ? max(0, pg_comment_parent_posted_id(isset($_GET['comment_delete']) ? $_GET['comment_delete'] : null)) : 0;
    $own_target = max($own_edit_id, $own_delete_id);

    $read = pg_comments_rows($page_id, $read_thread, $viewer, $read_options);
    // The Preview's case "Empty": a thread nobody has written in yet.
    if (pg_preview_as_flag('empty')) $read = array('rows' => array(), 'count' => 0) + $read;

    // An answer is drawn only under its question: one whose question the
    // reader may not see would stand alone at the top of the list. The count
    // is the questions', since the widget's label names questions.
    if ($questions) {
        $kept = pg_product_question_rows_with_question($read['rows']);
        $read['count'] = pg_product_question_count($kept);
        $read['rows'] = $kept;
    }

    // A product's reviews come newest first and are never pinned or filtered
    // by featured, whatever the widget's order and featured settings say:
    // the order read is kept as it is.
    if (!empty($read['review'])) {
        $options['order'] = 'oldest';
        $options['featured'] = 'none';
    }

    $entries = pg_comments_widget_order($read['rows'], $options);
    // The comment whose replies the visitor opened without script
    // (?comment_replies=, the closed replies' link): its page is drawn, with
    // all of them open.
    $open_id = max(0, pg_comment_parent_posted_id(isset($_GET['comment_replies']) ? $_GET['comment_replies'] : null));
    $paged = pg_comments_widget_paginate($entries, $search ? 0 : $options['per_page'], $wanted, ($target > 0) ? $target : (($own_target > 0) ? $own_target : $open_id));
    // A long thread grows by "Show more comments" in place of page links.
    $more = ($options['long_thread'] === 'more') && ($options['per_page'] > 0) && !$search;
    // Replies closed behind their comment's control: threaded only, and
    // never in the search index.
    $drawn = pg_comments_widget_close_replies($paged['entries'],
        ($options['layout'] === 'threaded') && !$search ? $options['replies_shown'] : 0, $open_id, ($target > 0) ? $target : $own_target);
    $by_id = array();

    foreach ($read['rows'] as $read_row) {
        $read_id = _pg_comments_row_int($read_row, 'id');

        if (($read_id > 0) && !isset($by_id[$read_id])) {
            $by_id[$read_id] = $read_row;
        }
    }

    $allow_new = pg_comments_allow_new($page_id, $post_type, $post_id, $settings['allow_new'], 'db_page_items');

    // The page of a switched-off product or product group (410) keeps the
    // comments, as the classic block does: no form, no invitation to sign
    // in, nothing to watch. $allow_new stays the thread's own setting, which
    // the staff's open-or-close button shows and changes.
    $item_off = (pg_comment_catalog_item_state($post_type, $post_id, 'db_page_items') !== '');
    $takes_new = $allow_new && !$item_off;

    // A review of a product comes only from somebody who bought it, as on
    // the classic block (includes/fn/reviews.php): a visitor is asked to
    // sign in, a customer with no purchase left to review is told why.
    // Staff who may edit the page are not asked; a render that is not the
    // visitor's own draws no form anyway.
    $review_refusal = '';

    if (!$questions && $takes_new && $audience['session'] && !$is_staff && pg_review_gate_applies($post_type, $post_id)) {
        $review_refusal = (string) pg_review_eligibility($signed_in ? $user_id : 0, $post_type, $post_id)['refusal'];
    }

    $folder_access = false;

    if ($signed_in && ((string) $role === '3')) {
        $folder_access = (check_folder_access_in_array(pg_page_judged_folder($page_id, $page['page_folder']), get_folders_that_user_has_access_to($user_id)) == true);
    }

    $record_editor = ($record !== null) && ($user_id > 0) && ((int) $record['form']['form_editor_user_id'] === $user_id);
    $name_mode = pg_comments_widget_name_mode($signed_in, $role, $folder_access, $record_editor, $settings['select_name']);
    $watching_on = ($settings['watcher_email_page_id'] > 0) && !$item_off;

    // The form state is read before the draw: the Messages node uses the
    // whole comment form entry up when it prints an error, and the comment a
    // refused post answered decides what the form answers now.
    if (!class_exists('liveform')) {
        include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    }

    // The questions form keeps its own state, apart from the reviews form
    // beside it on the product page.
    $form_names = pg_product_question_form_names($questions ? 'question' : '');
    $lf = $audience['session'] ? new liveform($form_names['state'], $page_id) : null;
    $field = function ($name) use ($lf) {
        $value = $lf ? $lf->get_field_value($name) : null;
        return is_scalar($value) ? (string) $value : '';
    };
    $in_session = $lf && isset($_SESSION['software']['liveforms'][$form_names['state']][$page_id]);
    // The CSRF token of the forms; none in a render that is not the
    // visitor's own.
    $token = $audience['session'] ? get_token_field() : '';

    $facts = array(
        'allow_new' => $takes_new,
        'signed_in' => $signed_in,
        'require_login' => $settings['require_login'],
        'search_index' => $search,
        'count' => $read['count'],
        'featured_view' => $read['featured_view'],
        'has_featured' => $read['has_featured'],
        'featured_mode' => $options['featured'],
        'staff' => $is_staff,
        'name_mode' => $name_mode,
        'rating_on' => $settings['rating'],
        'files_on' => $settings['attachments'],
        'watching_on' => $watching_on,
        'review_refusal' => $review_refusal,
        'item' => ($post_type !== '') && ($post_type !== 'submitted_form'),
        'review' => !empty($read['review']),
    );
    $can_comment = pg_comments_widget_thread_flags($facts)['can_comment'];

    // The comment the form answers: the parent_id a refused post kept, else
    // the one ?reply_to= names; only when the visitor may answer it in the
    // thread the form posts to (pg_comment_reply_to()), so the name of a
    // comment the visitor cannot see never reaches the form. Before 11.0.31
    // nobody answers a comment.
    $can_reply = $can_comment && pg_comment_replies_ready();

    // Under questions only staff answer, and only a question.
    if ($questions) {
        $can_reply = $can_reply && $is_staff;
    }

    if ($in_session) {
        $reply_value = $field('parent_id');
    } else {
        $reply_value = (isset($_GET['reply_to']) && is_scalar($_GET['reply_to'])) ? (string) $_GET['reply_to'] : '';
    }

    $reply_parent = $can_reply ? pg_comment_reply_to($reply_value, $page_id, $post_type, $post_id, $viewer) : null;

    // Questions and reviews share the product's thread: each form answers
    // only the comments its own list shows.
    if (($reply_parent !== null) && !pg_product_question_reply_fits($questions, pg_product_question_state($reply_parent['id'])['kind'])) {
        $reply_parent = null;
    }

    // Staff's answer to a question: the form is an answer form, and the
    // answer carries the site's name, so none is asked.
    if ($questions && ($reply_parent !== null)) {
        pg_product_question_answer_form($tree);
        $name_mode = '';
        $facts['name_mode'] = '';
    }

    // Watching. The watch box, the count and the watcher list read the
    // thread the forms post to, as add_or_remove_watcher.php does.
    $post_thread = array('item_type' => $post_type, 'item_id' => $post_id);
    $is_watcher = false;
    $submitter_email = '';
    $submitter_notified = false;
    $manage_watchers = false;
    $editor_counted = false;
    $submitter_counted = false;
    $watcher_count = 0;

    // The record's submitter gets an e-mail of their own about each comment,
    // unless they are the author of a public thread, who follows it like
    // anybody else and can stop (pg_comment_author_follows()).
    $submitter_mailed = $watching_on && !$search && ($record !== null) && ($settings['submitter_email_page_id'] > 0)
        && !pg_comment_author_follows($page_id, $post_id, $signed_in && $audience['session'] && !$as['sample']);

    if ($watching_on && !$search) {
        $submitter_email = ($record !== null) ? (string) get_submitter_email_address($post_id) : '';
        $same_as_submitter = ($email !== '') && ($submitter_email !== '') && (mb_strtolower($email) === mb_strtolower($submitter_email));
        // An address gives rights to the record only when it is proven;
        // being told of a new comment does not ask that.
        $proven_email = pg_proven_email_address($user_id, $email);

        // The sample account of a Preview watches nothing.
        if ($record !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
        }

        if ($signed_in && !$as['sample']) {
            $who = "(user_id = '" . $user_id . "')" . (($proven_email !== '') ? " || " . pg_email_address_sql('email_address', $proven_email) : '');
            $is_watcher = ($record !== null) ? pg_comment_record_watches($page_id, $record['form'], $who) : ((int) db_value("SELECT COUNT(*) FROM watchers WHERE (" . $who . ") AND (page_id = '" . $page_id . "')" . pg_comments_thread_sql($post_thread)) > 0);

            // A submitter who is mailed anyway is not asked to watch, as on
            // the classic block.
            $submitter_notified = $submitter_mailed && $same_as_submitter;

            // Who may manage the watchers: add_or_remove_watcher.php's rule.
            $manage_watchers = $staff || (($record !== null) && ($record_editor
                || ($settings['watchers_by_submitter']
                    && ((($user_id > 0) && ((int) $record['form']['user_id'] === $user_id)) || pg_email_address_matches($proven_email, $submitter_email)))));
        }

        // The form editor (shown to staff and to the editor) and the record's
        // submitter (when the page mails them) are counted as the classic
        // block counts them.
        $editor_counted = ($record !== null) && ((string) $record['form']['form_editor_username'] !== '') && ($staff || $record_editor);
        $submitter_counted = $submitter_mailed && ($submitter_email !== '');
        $watcher_count = (($record !== null)
                ? pg_comment_record_watcher_count($page_id, $record['form'], $audience['session'])
                : (int) db_value("SELECT COUNT(*) FROM watchers WHERE (page_id = '" . $page_id . "')" . pg_comments_thread_sql($post_thread)))
            + ($editor_counted ? 1 : 0) + ($submitter_counted ? 1 : 0);
    }

    $thread_flags = pg_comments_widget_thread_flags($facts + array(
        'pages' => $paged['pages'],
        'replying' => ($reply_parent !== null),
        'is_watcher' => $is_watcher,
        'submitter_notified' => $submitter_notified,
        'manage_watchers' => $manage_watchers,
    ));
    $can_publish = ($is_staff || $form_editor) && $can_comment;
    $captcha_on = $can_comment && defined('CAPTCHA') && CAPTCHA;

    // The thread's words and links, raw.
    $label = get_comment_label(array('label' => $settings['label']));
    $label_lower = pg_comment_label_in_sentence($label);
    $count = (int) $read['count'];
    $path = _pg_sw_current_path();
    // An open edit form or delete question is no part of any link the
    // thread draws: a comment's permalink, its reply or the page links.
    $params = array_diff_key(_pg_sw_query_params(), array('comment_edit' => true, 'comment_delete' => true));
    $urls = pg_comments_widget_view_urls($path, $params);
    $author = '';

    if (($name_mode === 'fixed') && $can_comment) {
        $author = pg_comment_member_name($as['username'], pg_comment_member_contact($user_id), pg_sw_page_is_visual($page_id), false);
    }

    $reply_name = '';

    if ($thread_flags['is_replying'] && ($reply_parent !== null)) {
        $reply_name = pg_comment_display_name(_pg_comments_row_text($reply_parent, 'name'));
    }

    $thread_values = array(
        '__comments_title' => $read['featured_view']
            ? lang('Featured ') . get_comment_label(array('label' => $settings['label'], 'number' => count($entries)))
            : pg_format_number($count, 0) . ' ' . get_comment_label(array('label' => $settings['label'], 'number' => $count)),
        '__comments_count' => pg_format_number($count, 0),
        '__comments_label' => $label,
        '__comments_label_plural' => get_comment_label(array('label' => $settings['label'], 'number' => 2)),
        '__comments_intro' => $settings['message'],
        '__comments_closed_message' => in_array($review_refusal, array('not_bought', 'reviewed'), true)
            ? pg_review_refusal_message($review_refusal)
            : (($settings['closed_message'] !== '') ? $settings['closed_message'] : lang("We're sorry. New comments are no longer being accepted.")),
        '__comments_show_all_url' => $read['featured_view'] ? $urls['all'] : '',
        '__comments_show_featured_url' => (($options['featured'] === 'filter') && $read['has_featured'] && !$read['featured_view']) ? $urls['featured'] : '',
        '__login_url' => $thread_flags['must_sign_in'] ? pg_comments_widget_login_url($page_id) : '',
        '__comment_author_name' => $author,
        '__reply_to_name' => $reply_name,
        '__watcher_count_text' => ($watching_on && !$search) ? pg_comments_watcher_count_text($watcher_count, $is_watcher, $label_lower) : '',
        '__comments_item_name' => pg_comment_item_name($post_type, $post_id),
    ) + pg_comments_reaction_values(pg_comments_widget_reactions($page_id, $post_type, $post_id));

    // The comments of this page.
    $badge_label = defined('BADGE_LABEL') ? (string) BADGE_LABEL : '';
    $sees_pending = $is_staff || $form_editor;
    $row_state = array('is_staff' => $is_staff, 'sees_pending' => $sees_pending, 'own_ids' => $viewer['own_ids'], 'rating_on' => $settings['rating'], 'badge_label' => $badge_label);
    $env = array('is_staff' => $is_staff, 'sees_pending' => $sees_pending, 'show_date' => $settings['show_date'], 'label_lower' => $label_lower, 'badge_label' => $badge_label);
    $rows = array();

    // A question takes one answer: an answered one offers no reply.
    $answered_ids = $questions ? pg_product_question_answered_ids($read['rows']) : array();

    // The comment's time (^^__comment_time^^): the date in the site's
    // format, or how long ago in the visitor's words.
    $time_words = pg_comments_widget_time_words();
    $time_date = function ($timestamp) {
        return get_absolute_time(array('timestamp' => $timestamp, 'type' => 'date', 'format' => 'plain_text'));
    };

    // The member's own likes of the comments drawn. A member likes; a
    // visitor signed out is led to sign in; a render for nobody (the
    // Preview as a member) draws the control unpressed.
    $like_user = ($audience['session'] && $signed_in) ? $user_id : 0;
    $like_mode = $likes_on ? ($signed_in ? 'press' : 'sign_in') : '';
    $liked_ids = array();

    if ($likes_on && ($like_user > 0) && $drawn) {
        $drawn_ids = array();

        foreach ($drawn as $entry) {
            $drawn_ids[] = (string) (int) $entry['id'];
        }

        $result = db_q("SELECT comment_id FROM comment_likes WHERE user_id = ? AND comment_id IN (" . implode(',', array_fill(0, count($drawn_ids), '?')) . ")",
            array_merge(array((string) $like_user), $drawn_ids));

        while ($result && ($liked_row = mysqli_fetch_assoc($result))) {
            $liked_ids[(int) $liked_row['comment_id']] = true;
        }
    }

    // The writers' photos, read once for a design that shows the picture.
    $photos = array();

    if ($drawn && (strpos((string) $tree_json, '__comment_avatar_url') !== false)) {
        $writer_ids = array();

        foreach ($drawn as $entry) {
            $writer_ids[] = _pg_comments_row_int($entry['row'], 'user_id');
        }

        $photos = pg_comments_widget_photos($writer_ids);
    }

    // Who may change their own comments: a member signed in, in this
    // visitor's own render (never the sample account of a Preview).
    $own_user = ($own_on && $audience['session'] && $signed_in && !$as['sample']) ? $user_id : 0;
    $own_review = !empty($read['review']) || pg_review_gate_applies($post_type, $post_id);
    $own_held = !$settings['auto_publish'] && !$is_staff;
    $own_send_to = pg_comments_widget_page_url($path, $params, array(), array(), '');

    foreach ($drawn as $entry) {
        // A comment written on a page the record left: who edits it and sees
        // it waiting is asked of that page.
        $row_page = _pg_comments_row_int($entry['row'], 'page_id') ?: $page_id;
        $row_staff = !empty(pg_comments_viewer_on($viewer, $row_page)['staff']);
        $row_state['is_staff'] = $env['is_staff'] = $row_staff;
        $row_state['sees_pending'] = $env['sees_pending'] = $row_staff || $form_editor;
        $like = pg_comments_widget_like_row($entry['row'], $likes_on, $like_user, $liked_ids);
        $own_ok = ($own_user > 0) && (pg_comment_own_refusal(array(
            'user_id' => $own_user,
            'comment' => array('id' => $entry['id'], 'page_id' => $page_id, 'created_user_id' => _pg_comments_row_int($entry['row'], 'user_id'),
                'kind' => _pg_comments_row_text($entry['row'], 'kind')),
            'may_read' => true,
            'own_on' => true,
            'review' => $own_review,
            'allow_new' => $allow_new,
        )) === '');
        $row_flags = pg_comments_widget_row_flags($entry['row'], $entry['featured'], $row_state,
            array('depth' => $entry['depth'], 'quoted' => $entry['quoted'], 'replies' => $entry['replies'], 'closed_replies' => $entry['closed_replies'],
                'likes' => $like['count'], 'liked' => $like['liked'], 'edited' => pg_comment_own_edited($entry['row']), 'own' => $own_ok));
        $created = (int) _pg_comments_row_text($entry['row'], 'created_timestamp');
        $reply_ok = false;

        // A comment may be answered when the post would take it: in the
        // thread the form posts to (a page's read holds every comment on the
        // page, whatever its item) and visible to the visitor.
        if ($can_reply && (!$questions || ((_pg_comments_row_text($entry['row'], 'kind') === 'question') && !isset($answered_ids[$entry['id']])))) {
            $check = pg_comment_parent_ok($entry['id'], array(
                'id' => $entry['id'],
                'page_id' => $row_page,
                'item_type' => _pg_comments_row_text($entry['row'], 'item_type'),
                'item_id' => _pg_comments_row_int($entry['row'], 'item_id'),
                'published' => _pg_comments_row_text($entry['row'], 'published'),
            ), $page_id, $post_type, $post_id, $viewer);
            $reply_ok = $check['accept'];
        }

        $parent_row = (($entry['parent_id'] > 0) && isset($by_id[$entry['parent_id']])) ? $by_id[$entry['parent_id']] : null;
        $values = pg_comments_widget_row_values($entry['row'], $row_flags, $env)
            + pg_comments_widget_link_values($entry, $parent_row, isset($paged['ids'][$entry['parent_id']]), $path, $params, $reply_ok, $form_names['anchor']);
        $writer = _pg_comments_row_int($entry['row'], 'user_id');

        // The shop's answer shows no photo of the person who wrote it.
        if (isset($photos[$writer]) && (_pg_comments_row_text($entry['row'], 'kind') !== 'answer')) {
            $values['__comment_avatar_url'] = $photos[$writer];
        }

        $own_link = function ($name) use ($path, $params, $entry) {
            return pg_comments_widget_page_url($path, $params, array('comment', 'reply_to'),
                array($name => $entry['id']), 'c-' . $entry['id']);
        };

        // The edit form, or the delete question under the words, in place
        // of the comment's words while the visitor has it open.
        if ($own_ok && ($own_target === $entry['id'])) {
            $values['__comment_message_html'] = pg_comments_own_form_html(($own_edit_id > 0) ? 'edit' : 'delete', array(
                'action_url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/comment_own.php',
                'hidden_html' => $token . '<input type="hidden" name="send_to" value="' . pg_sw_filter_value_html($own_send_to) . '">',
                'comment_id' => $entry['id'],
                'message' => _pg_comments_row_text($entry['row'], 'message'),
                'message_html' => $values['__comment_message_html'],
                'cancel_url' => $own_send_to . '#c-' . $entry['id'],
                'comment_url' => isset($values['__comment_url']) ? (string) $values['__comment_url'] : '',
                'held' => $own_held,
            ));
        }

        $rows[] = array(
            'id' => $entry['id'],
            'flags' => $row_flags,
            'values' => $values
                + array(
                    '__comment_closed_replies' => ($entry['closed_replies'] > 0) ? pg_format_number($entry['closed_replies'], 0) : '',
                    '__comment_replies_url' => ($entry['closed_replies'] > 0)
                        ? pg_comments_widget_page_url($path, $params, array('comment', 'comment_replies', 'reply_to', $list_names['page']),
                            array('comment_replies' => $entry['id']), 'c-' . $entry['id'])
                        : '',
                    '__comment_like_count' => ($like['count'] > 0) ? pg_format_number($like['count'], 0) : '',
                    // The time (the Time option), and what its element
                    // carries: the moment, the date and the full date.
                    '__comment_time' => ($settings['show_date'] && ($created > 0)) ? (($options['time'] === 'ago')
                        ? pg_comments_widget_short_time(time() - $created, $time_date($created), $time_words)
                        : $time_date($created)) : '',
                    'pg_comment_time_iso' => ($created > 0) ? date('c', $created) : '',
                    'pg_comment_time_title' => ($settings['show_date'] && ($created > 0)) ? get_absolute_time(array('timestamp' => $created, 'size' => 'long', 'format' => 'plain_text')) : '',
                    'pg_comment_time_stamp' => ($created > 0) ? (string) $created : '',
                    'pg_comment_time_date' => ($settings['show_date'] && ($created > 0)) ? $time_date($created) : '',
                    // Internal: what the like control's form sends, and
                    // whether it shows as pressed.
                    'pg_comment_like_action' => $like['liked'] ? 'unlike' : 'like',
                    'pg_comment_like_pressed' => $like['liked'] ? 'true' : 'false',
                    'pg_comment_own_edit_url' => $own_ok ? $own_link('comment_edit') : '',
                    'pg_comment_own_delete_url' => $own_ok ? $own_link('comment_delete') : '',
                ),
            'datetime' => ($settings['show_date'] && ($created > 0)) ? date('Y-m-d H:i:s', $created) : '',
            'depth' => $entry['depth'],
            'reply_ok' => $reply_ok,
            'like_ok' => $like['control'] && ($like_mode !== ''),
            'own_ok' => $own_ok,
            'closed' => $entry['closed'],
        );
    }

    $name_value = $field('name');

    // A signed-in visitor who types a name starts with their own.
    if (!$in_session && $signed_in && ($name_mode === 'typed')) {
        $contact = pg_comment_member_contact($user_id);
        $name_value = pg_contact_display_name($contact['first_name'], $contact['last_name'], $contact['nickname']);
    }

    // Staff's answer in a customer's conversation is signed with the site's
    // name when the name is left empty (add_comment.php); the box says so.
    $name_hint = !$questions && pg_comment_signed_by_site(
        pg_comment_is_conversation($post_type, $record, 0),
        $name_mode, $user_id,
        ($record !== null) ? pg_comment_conversation_sender($record['form']['id'], $record['form']['user_id'], $user_id) : 0);

    $options_html = '';

    if (($name_mode === 'chosen') && $can_comment) {
        $options_html = pg_comments_name_options_html(
            pg_comment_name_choices($as['username'], pg_comment_member_contact($user_id), pg_sw_page_is_visual($page_id)),
            $field('name_type'),
            lang('Anonymous'));
    }

    $slots = array(
        'pg_comment_form_message' => pg_sw_filter_value_html($field('message')),
        'pg_comment_form_name' => pg_sw_filter_value_html($name_value),
        'pg_comment_form_name_hint' => $name_hint ? pg_sw_filter_value_html(pg_comment_name_hint()) : '',
        'pg_comment_form_name_options' => $options_html,
        'pg_comment_form_label' => pg_sw_filter_value_html($label_lower),
    );

    // The watch box of the form: offered to a signed-in visitor who is not
    // told of new comments yet.
    $watcher_box = false;

    if ($can_comment && $watching_on && $signed_in) {
        $notified = (($email !== '') && (mb_strpos(mb_strtolower($settings['admin_email']), mb_strtolower($email)) !== false)) || $form_editor;

        if (!$notified && ($record !== null) && ($email !== '')) {
            if ($settings['conditional_admins']) {
                $notified = ((int) db_value(
                    "SELECT COUNT(*)
                    FROM form_field_options
                    LEFT JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id
                    WHERE
                        (form_field_options.page_id = '" . (int) $record['custom_form_page_id'] . "')
                        AND (form_data.form_id = '" . $post_id . "')
                        AND (form_field_options.email_address LIKE '%" . e(escape_like($email)) . "%')
                        AND " . pg_cf_option_answer_sql($record['custom_form_page_id'])) > 0);
            }

            if (!$notified && $submitter_mailed) {
                $notified = (mb_strtolower($email) === mb_strtolower($submitter_email));
            }
        }

        $watcher_box = pg_comments_watcher_box($watching_on, $signed_in, $is_watcher, $notified);
    }

    $rating_error = $lf ? (string) ($lf->field_error_texts()['rating'] ?? '') : '';
    $sections = array(
        'comment_captcha' => ($captcha_on && $lf) ? (string) get_captcha_fields($lf) : '',
        'comment_rating_input' => ($settings['rating'] && $can_comment) ? pg_comments_rating_input_html($field('rating'), !$questions && ($reply_parent === null), $rating_error) : '',
        'comment_publish' => '',
        'comment_watchers' => '',
        'comment_pagination' => $more
            ? pg_comments_widget_more_html(($paged['page'] < $paged['pages'])
                ? pg_comments_widget_page_url($path, $params, array($list_names['page'], 'reply_to'), array($list_names['page'] => $paged['page'] + 1), $list_names['anchor'])
                : '', $list_names['anchor'])
            : pg_sw_pagination_html($list_names['page'], $paged['page'], $paged['pages'], $list_names['anchor']),
    );
    $paging = pg_comments_widget_paging($paged['page'], $paged['pages'], $list_names['page'], $list_names['anchor']);

    if ($can_publish) {
        if ($field('publish') !== '') {
            $publish = $field('publish');
            $when = $field('publish_date_and_time');
            $cancel = ($field('publish_cancel') === '1');
        } else {
            $publish = $settings['auto_publish'] ? 'now' : 'manual';
            $when = date(((defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'n/j' : 'j/n') . '/Y ' . pg_time_format_code(), time() + 3600);
            $cancel = true;
        }

        $sections['comment_publish'] = pg_comments_publish_html($publish, $when, $cancel, $label_lower);
    }

    // The watcher manager: the people told of a new comment, for who may
    // manage them. Addresses show only to staff (a role below 3) and to
    // their owner; a member who manages watchers sees the others masked.
    if ($thread_flags['can_manage_watchers']) {
        $show_all = ((string) $role !== '') && ((int) $role < 3);
        $shown = function ($address) use ($show_all, $email) {
            return $show_all || (($email !== '') && (mb_strtolower((string) $address) === mb_strtolower($email)));
        };
        $fixed = array();

        if ($editor_counted) {
            $editor_email = (string) $record['form']['form_editor_email_address'];
            $fixed[] = pg_comments_watcher_label($record['form']['form_editor_username'], $editor_email, $shown($editor_email));
        }

        if ($submitter_counted) {
            $fixed[] = pg_comments_watcher_label('', $submitter_email, $shown($submitter_email));
        }

        if ($record !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
        }

        $listed = ($record !== null) ? pg_comment_record_watchers_listed($page_id, $record['form']) : db_items(
            "SELECT
                watchers.id,
                watchers.email_address,
                user.user_username AS username,
                user.user_email AS user_email_address
            FROM watchers
            LEFT JOIN user ON watchers.user_id = user.user_id
            WHERE
                (watchers.page_id = '" . $page_id . "')
                AND (watchers.item_id = '" . $post_id . "')
                AND (watchers.item_type = '" . e($post_type) . "')
            ORDER BY watchers.id ASC");
        $watchers = array();

        foreach ((is_array($listed) ? $listed : array()) as $watcher) {
            $username = isset($watcher['username']) ? (string) $watcher['username'] : '';
            $address = ($username !== '') ? (string) $watcher['user_email_address'] : (string) $watcher['email_address'];
            $watchers[] = array('id' => (int) $watcher['id'], 'label' => pg_comments_watcher_label($username, $address, $shown($address)));
        }

        // The address a refused add left in the box.
        $typed = (new liveform('add_or_remove_watcher', $page_id))->get_field_value('username_or_email_address');
        $sections['comment_watchers'] = pg_comments_watchers_html(array(
            'action_url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_or_remove_watcher.php',
            'token_field' => $token,
            'send_to' => get_request_uri(),
            'page_id' => $page_id,
            'item_type' => $post_type,
            'item_id' => $post_id,
            'fixed' => $fixed,
            'watchers' => $watchers,
            'typed' => is_scalar($typed) ? (string) $typed : '',
        ));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_stars.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
    $form = array(
        'can_comment' => $can_comment,
        'action_url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_comment.php',
        'anchor' => $form_names['anchor'],
        'values_mark' => ($can_comment && $audience['session'] && (pg_form_values_mark('comment') !== '')) ? 'comment:' . $page_id : '',
        'hidden_html' => $can_comment
            ? pg_comments_form_hidden_html($token, get_request_uri(), $page_id, $post_type, $post_id, ($reply_parent !== null) ? (int) $reply_parent['id'] : 0, $questions ? 'question' : '')
            : '',
        'multipart' => $settings['attachments'],
        'file_takes' => $settings['attachments'] ? pg_file_box_for_comment(!empty($read['review'])) : null,
        'label_slot' => 'pg_comment_form_label',
        'name_hint' => $name_hint,
        'watcher_checked' => !$lf || !$lf->field_in_session('page_id') || ($field('watcher') === '1'),
        // A staff comment from a form without the publish options follows
        // the page's setting, as the classic form's default does.
        'publish_default' => $can_publish ? ($settings['auto_publish'] ? 'now' : 'manual') : '',
        'no_stars' => ($settings['rating'] && $can_comment && !$questions)
            ? '<input type="hidden" name="no_stars" value="' . pg_comment_no_stars_mark($page_id) . '">'
            : '',
        'reply_box' => $options['reply_box'],
        'mail_note' => ($can_comment && ($record !== null) && !$as['sample'])
            ? pg_comment_box_mail_note(array('page_id' => $page_id, 'page_folder' => $page['page_folder'],
                'comments_submitter_email_page_id' => $settings['submitter_email_page_id']), $post_type, $post_id, $signed_in ? $user_id : 0, $signed_in ? $email : '')
            : '',
        'state' => array(
            'files_on' => $settings['attachments'],
            'watcher_box' => $watcher_box,
            'name_mode' => $name_mode,
            'rating_on' => $settings['rating'],
            'captcha_on' => $captcha_on,
            'can_publish' => $can_publish,
        ),
    );

    // The reply, cancel and share controls, the watch form and the staff's
    // open-or-close form.
    $can_watch = $thread_flags['is_watching'] || $thread_flags['not_watching'];
    $controls = array(
        'can_reply' => $can_reply,
        'reply_loads' => $questions,
        'reply_box' => $options['reply_box'],
        'replying' => $thread_flags['is_replying'],
        'cancel_url' => pg_comments_widget_page_url($path, $params, array('reply_to'), array(), $form_names['anchor']),
        'share_copied' => lang('Link copied.'),
        'share_prompt' => lang('Copy the link to this comment:'),
        'can_watch' => $can_watch,
        'is_watcher' => $is_watcher,
        'watch_action_url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_or_remove_watcher.php',
        'watch_hidden_html' => $can_watch
            ? pg_comments_small_form_hidden_html($token, get_request_uri(), $page_id, $post_type, $post_id, $is_watcher ? 'remove' : 'add')
            : '',
        'is_staff' => $is_staff,
        'allow_new' => $allow_new,
        'allow_action_url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/allow_or_disallow_new_comments.php',
        'allow_hidden_html' => $is_staff
            ? pg_comments_small_form_hidden_html($token, get_request_uri(), $page_id, $post_type, $post_id, $allow_new ? 'disallow' : 'allow')
            : '',
        'time' => $options['time'],
        'time_words' => $time_words,
        'like_mode' => $like_mode,
        'own_on' => $own_on,
        'like_action' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/comment_like.php',
        'like_hidden' => ($like_mode === 'press')
            ? $token . '<input type="hidden" name="send_to" value="' . pg_sw_filter_value_html(explode('#', (string) get_request_uri())[0]) . '">'
            : '',
        'like_sign_in' => ($like_mode === 'sign_in')
            ? pg_comments_widget_like_sign_in(pg_comments_widget_login_url($page_id, pg_url_without_send_to(explode('#', (string) get_request_uri())[0]) . '#c-PGLIKECID'))
            : array(),
    );

    // A node bound to a token only a list of recent comments fills prints
    // nothing in a thread. The widget's Messages node prints only the
    // comment form's errors; the ones in the small forms print their own
    // handler's.
    pg_comments_drop_mode_bindings($tree, 'thread');
    _pg_inject_messages_node($tree, $form_names['state']);
    pg_comments_stamp_form_messages($tree, $form_names['state']);

    $html = pg_comments_widget_draw($tree, array(
        'widget_id' => (int) $widget_id,
        'thread_flags' => $thread_flags,
        'thread_values' => $thread_values,
        'rows' => $rows,
        'form' => $form,
        'controls' => $controls,
        'sections' => $sections,
        'paging' => $paging,
        'list_anchor' => $list_names['anchor'],
        'list_rows' => $more ? $list_names['anchor'] : '',
        'slots' => $slots,
        'edit_chips' => $is_staff && pg_sw_edit_chips_on(),
    ));

    if ($lf) {
        $lf->remove_form();
    }

    if ($watching_on && $audience['session']) {
        (new liveform('add_or_remove_watcher', $page_id))->remove_form();
    }

    $form_pages = pg_comments_widget_pages();
    $html = pg_comments_page_own_ids($html, $form_pages);
    pg_comments_widget_pages($form_pages);

    return pg_sw_parts_css($html) . $html;
}
