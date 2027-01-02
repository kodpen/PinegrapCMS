<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bulk move of classic styles to the visual designer as a resumable
 * pass: the chosen styles, one after another, through the existing
 * converters in the order of the dry run (legacy_to_designer_plan.php).
 *
 *   1. regions       the style's common regions made shared components
 *   2. design        the frame component and the trees of the style's own
 *                    pages, saved as the editor's Save does (a held page is
 *                    skipped and listed), the folder pages, the style made a
 *                    visual design
 *   3. page_regions  the page regions of pages that already had a tree of
 *                    their own moved into it
 *   4. frame         the frame's designer regions made components and its
 *                    menu, menu sequence, ad, tag cloud, login, cart and
 *                    comments block regions widgets
 *   5. page_parts    the same in each moved page's own tree (its common
 *                    regions placed as their components too), then in the
 *                    trees of the components the run made, one level a pass
 *   6. types         each moved page's own System region whose page type a
 *                    widget stands in for, with every setting held and of a
 *                    kind measured to look the same
 *                    (pg_ltd_type_kinds_measured()), made that widget: the
 *                    starter layout the screen built in the browser at
 *                    Convert, the page's settings put in. The other pages
 *                    stay as they are drawn, counted in the report
 *
 * A set of styles (pg_ltd_sets()) moves into one new Legacy design instead,
 * each of its styles in turn:
 *
 *   1. set_design    the design's style row with the set's asset rows, made
 *                    at the set's first style
 *   2. regions       as above
 *   3. set_pages     the frame component, and the style's pages saved to the
 *                    design (page_style), each placing its own style's frame;
 *                    the classic style row stays as it is
 *   4. frame         as above
 *   5. page_parts    as above, on the pages the style moved to the design
 *   6. types         as above
 *
 * A design moved earlier (legacy_earlier_designs.php) gets the frame step
 * on the frame parts its pages place (pg_ltd_placed_frame_rows()), then the
 * page_parts and types steps on its own pages.
 *
 * The cursor is data/temp/legacy_to_designer.json, written after every
 * step; a lost one ends the run (every step skips what an earlier run
 * wrote, so starting again is safe). The starter layouts posted with
 * Convert are kept beside it (pg_ltd_starters_path()) until the run ends. The report screen's short requests and
 * the general job's tick (pg_ltd_job_tick()) work the same pass, one at a
 * time under a named lock of this database (pg_ltd_<md5 of DATABASE()>).
 * A finished run is kept as one JSON file in data/legacy_to_designer/.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');

// Report lines kept per run; the rest are counted.
define('PG_LTD_REPORT_LINES', 2000);
// Levels of components the page_parts step enters below the pages.
define('PG_LTD_PART_LEVELS', 6);
// Bytes of starter layouts Convert may post, all kinds together.
define('PG_LTD_STARTERS_BYTES', 8388608);
// Starts of one step that may end inside it (a fatal error, a timeout)
// before the step is given up.
define('PG_LTD_STEP_TRIES', 3);

/**
 * The steps of one style, in order: a style moving alone, one of a set, or
 * a design moved earlier (the region nodes of the frame parts its pages
 * place, of its pages, and its page types).
 *
 * @param bool $set
 * @param bool $earlier
 * @return array
 */
function pg_ltd_steps($set = false, $earlier = false)
{
    if ($earlier) return array('frame', 'page_parts', 'types');
    return $set ? array('set_design', 'regions', 'set_pages', 'frame', 'page_parts', 'types') : array('regions', 'design', 'page_regions', 'frame', 'page_parts', 'types');
}

/**
 * A new run's cursor. The sets' styles come first, set by set, then the
 * styles chosen alone; a style is worked once.
 *
 * Pure: no query.
 *
 * @param array $style_ids  styles chosen alone, in the order to work them
 * @param array $user       the designer starting it (id, username)
 * @param int   $now
 * @param array $sets       pg_ltd_sets() sets, 'name' the design's (unique)
 * @return array  'sets' lists each set's key, name, theme_id, collection,
 *                settings, styles and 'design' (its style id, 0 until made)
 */
function pg_ltd_state_new($style_ids, $user, $now, $sets = array())
{
    $ids = array();
    $set_rows = array();
    foreach ((array)$sets as $set) {
        $members = array();
        foreach ((array)($set['styles'] ?? array()) as $id) {
            if ((int)$id > 0 && !in_array((int)$id, $ids, true)) {
                $ids[] = (int)$id;
                $members[] = (int)$id;
            }
        }
        if (!$members) continue;
        $set_rows[] = array('key' => (string)($set['key'] ?? ''), 'name' => (string)($set['name'] ?? ''),
                            'theme_id' => (int)($set['theme_id'] ?? 0), 'collection' => (string)($set['collection'] ?? ''),
                            'settings' => (array)($set['settings'] ?? array()), 'styles' => $members, 'design' => 0);
    }
    foreach ((array)$style_ids as $id) {
        if ((int)$id > 0 && !in_array((int)$id, $ids, true)) $ids[] = (int)$id;
    }
    $state = array(
        'id'       => gmdate('Ymd-His', (int)$now) . '-' . substr(md5(implode(',', $ids) . '|' . (int)$now), 0, 6),
        'started'  => (int)$now,
        'user_id'  => (int)($user['id'] ?? 0),
        'username' => (string)($user['username'] ?? ''),
        'styles'   => $ids,
        'sets'     => $set_rows,
        'index'    => 0,
        'step'     => '',
        'names'    => array(),
        'counts'   => array('styles' => 0, 'pages' => 0, 'components' => 0, 'widgets' => 0, 'skipped' => 0, 'failed' => 0),
        'lines'    => array(),
        'more'     => 0,
    );
    $state['step'] = pg_ltd_state_steps($state)[0];
    return $state;
}

/**
 * The steps of the style under the cursor (pg_ltd_steps()): a design the
 * run lists in 'earlier' gets an earlier design's steps.
 *
 * Pure: no query.
 */
function pg_ltd_state_steps($state)
{
    $id = pg_ltd_state_progress($state)['style'];
    $earlier = $id > 0 && in_array($id, array_map('intval', (array)($state['earlier'] ?? array())), true);
    return pg_ltd_steps(pg_ltd_state_set($state) >= 0, $earlier);
}

/**
 * Whether the cursor works this style as a design moved earlier.
 *
 * Pure: no query.
 *
 * @param array $state
 * @param int   $style_id
 * @return bool
 */
function pg_ltd_state_is_earlier($state, $style_id)
{
    return in_array((int)$style_id, array_map('intval', (array)($state['earlier'] ?? array())), true);
}

/**
 * The set the style under the cursor moves with: its place in 'sets', -1
 * for a style moving alone (and in a cursor written before sets).
 *
 * Pure: no query.
 */
function pg_ltd_state_set($state)
{
    $styles = (array)($state['styles'] ?? array());
    $index = (int)($state['index'] ?? 0);
    if (!isset($styles[$index])) return -1;
    foreach ((array)($state['sets'] ?? array()) as $at => $set) {
        if (in_array((int)$styles[$index], array_map('intval', (array)($set['styles'] ?? array())), true)) return (int)$at;
    }
    return -1;
}

/**
 * The cursor moved past the step just done: the next step of the style,
 * else the first step of the next style. 'index' equal to the number of
 * styles means the run is over.
 *
 * Pure: no query.
 */
function pg_ltd_state_advance($state, $skip_style = false)
{
    $steps = pg_ltd_state_steps($state);
    $at = array_search((string)$state['step'], $steps, true);
    if ($skip_style || $at === false || $at + 1 >= count($steps)) {
        $state['index'] = (int)$state['index'] + 1;
        $state['step'] = pg_ltd_state_steps($state)[0];
    } else {
        $state['step'] = $steps[$at + 1];
    }
    return $state;
}

/**
 * The cursor after a step, as the step marked it in 'skip': '' the next
 * step, 'style' the next style, 'set' the first style after the set the
 * style moves with (a style alone: the next one).
 *
 * Pure: no query.
 */
function pg_ltd_state_next($state)
{
    $skip = (string)($state['skip'] ?? '');
    unset($state['skip']);
    $at = ($skip === 'set') ? pg_ltd_state_set($state) : -1;
    if ($at >= 0) {
        foreach ((array)$state['styles'] as $i => $id) {
            if (in_array((int)$id, (array)$state['sets'][$at]['styles'], true)) $state['index'] = max((int)$state['index'], (int)$i);
        }
    }
    return pg_ltd_state_advance($state, $skip !== '');
}

/**
 * The cursor marked as starting the step under it: 'attempt' counts the
 * starts of that one step. pg_ltd_run() clears it when the step finishes,
 * so a count left in the cursor means requests ended inside the step.
 *
 * Pure: no query.
 */
function pg_ltd_state_attempt($state)
{
    $at = (int)$state['index'] . ':' . (string)$state['step'];
    $n = (isset($state['attempt']['at']) && $state['attempt']['at'] === $at) ? (int)($state['attempt']['n'] ?? 0) : 0;
    $state['attempt'] = array('at' => $at, 'n' => $n + 1);
    return $state;
}

/**
 * The cursor moved past a step started PG_LTD_STEP_TRIES times that never
 * finished, with a failed line: the style is skipped (the set, for its
 * design), so one fault in a step cannot hold the run, and every later
 * move, for ever. Null while the step may run again.
 *
 * Pure: no query.
 *
 * @return array|null
 */
function pg_ltd_state_give_up($state)
{
    $at = (int)$state['index'] . ':' . (string)$state['step'];
    if (!isset($state['attempt']['at']) || $state['attempt']['at'] !== $at || (int)($state['attempt']['n'] ?? 0) < PG_LTD_STEP_TRIES) return null;
    $n = (int)$state['attempt']['n'];
    unset($state['attempt']);
    $set = ((string)$state['step'] === 'set_design');
    $state = pg_ltd_state_line($state, 'failed', $set
        ? lang(array('string' => 'The set\'s design stopped its request {var:1} times before it was made, so the set was skipped. The server\'s error log names the cause.', 'vars' => array($n)))
        : lang(array('string' => 'A step of this style stopped its request {var:1} times before it finished, so the style was skipped. The server\'s error log names the cause.', 'vars' => array($n))));
    $state['skip'] = $set ? 'set' : 'style';
    return pg_ltd_state_next($state);
}

/**
 * Whether every chosen style has been worked.
 *
 * Pure: no query.
 */
function pg_ltd_state_done($state)
{
    return (int)$state['index'] >= count((array)$state['styles']);
}

/**
 * How far a run is: styles finished, styles chosen, the step under way.
 *
 * Pure: no query.
 *
 * @return array  'done', 'total', 'step', 'style' (the id being worked, 0 at the end)
 */
function pg_ltd_state_progress($state)
{
    $total = count((array)$state['styles']);
    $done = min($total, (int)$state['index']);
    return array('done' => $done, 'total' => $total, 'step' => (string)$state['step'],
                 'style' => ($done < $total) ? (int)$state['styles'][$done] : 0);
}

/**
 * A line of the run's report, with the count it adds to. Lines past
 * PG_LTD_REPORT_LINES are counted only.
 *
 * Pure: no query.
 *
 * @param array  $state
 * @param string $kind   made, skipped or failed
 * @param string $text
 * @param string $count  a counts key to add one to, '' for none
 */
function pg_ltd_state_line($state, $kind, $text, $count = '')
{
    if ($count !== '') $state['counts'][$count] = (int)($state['counts'][$count] ?? 0) + 1;
    if ($kind === 'skipped' || $kind === 'failed') $state['counts'][$kind] = (int)($state['counts'][$kind] ?? 0) + 1;
    $style = pg_ltd_state_progress($state)['style'];
    if (count($state['lines']) < PG_LTD_REPORT_LINES) {
        $state['lines'][] = array('style' => $style, 'kind' => (string)$kind, 'text' => (string)$text);
    } else {
        $state['more'] = (int)$state['more'] + 1;
    }
    return $state;
}

/**
 * A page a set's run moved, kept in the run's `origins`: page id => the
 * classic style it came from and 1 when it took that style from its folder.
 * Back to classic reads it (legacy_to_classic.php); a page whose tree places
 * no frame component cannot be told otherwise.
 *
 * Pure: no query.
 *
 * @param array $state
 * @param int   $page_id
 * @param int   $style_id
 * @param bool  $from_folder
 * @return array
 */
function pg_ltd_state_origin($state, $page_id, $style_id, $from_folder)
{
    if ((int)$page_id > 0 && (int)$style_id > 0) {
        $state['origins'][(string)(int)$page_id] = array((int)$style_id, $from_folder ? 1 : 0);
    }
    return $state;
}

/**
 * The design-wide body classes folded onto a page tree's root classes, as
 * the editor's Save folds them.
 *
 * Pure: no query.
 *
 * @param array  $tree
 * @param string $classes  space-separated, '' for none
 */
function pg_ltd_fold_body_classes($tree, $classes)
{
    if (!is_array($tree) || trim((string)$classes) === '') return $tree;
    if (!isset($tree['props']) || !is_array($tree['props'])) $tree['props'] = array();
    $merged = array();
    foreach (preg_split('/\s+/', (string)$classes . ' ' . (string)($tree['props']['cssClass'] ?? '')) as $cls) {
        if ($cls !== '' && !in_array($cls, $merged, true)) $merged[] = $cls;
    }
    $tree['props']['cssClass'] = implode(' ', $merged);
    return $tree;
}

/**
 * Whether a page tree's root lacks one of the design-wide body classes
 * (pg_ltd_fold_body_classes() would add it); order and spacing do not count.
 *
 * Pure: no query.
 *
 * @param mixed  $tree
 * @param string $classes  space-separated, '' for none
 * @return bool
 */
function pg_ltd_body_classes_missing($tree, $classes)
{
    if (!is_array($tree)) return false;
    $props = (isset($tree['props']) && is_array($tree['props'])) ? $tree['props'] : array();
    $have = preg_split('/\s+/', trim((string)($props['cssClass'] ?? '')));
    foreach (preg_split('/\s+/', trim((string)$classes)) as $cls) {
        if ($cls !== '' && !in_array($cls, $have, true)) return true;
    }
    return false;
}

// ── Cursor and kept reports ─────────────────────────────────────────────

function pg_ltd_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/legacy_to_designer.json';
}

/**
 * The running pass, null when there is none.
 */
function pg_ltd_state_read()
{
    $path = pg_ltd_state_path();
    if (!is_file($path)) return null;
    $state = json_decode((string)@file_get_contents($path), true);
    return (is_array($state) && isset($state['styles'], $state['index'], $state['step'])) ? $state : null;
}

function pg_ltd_state_write($state)
{
    $path = pg_ltd_state_path();
    // Written beside it and renamed: a killed request never leaves half a file.
    if (@file_put_contents($path . '.tmp', json_encode($state)) !== false) {
        @rename($path . '.tmp', $path);
    }
}

function pg_ltd_reports_dir()
{
    return PG_FUNCTIONS_DIR . '/data/legacy_to_designer';
}

/**
 * A finished run kept as data/legacy_to_designer/<run id>.json (outside
 * data/temp, which the clean up tool empties).
 */
function pg_ltd_report_keep($state)
{
    $dir = pg_ltd_reports_dir();
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $id = preg_replace('/[^0-9a-z-]/', '', (string)$state['id']);
    if ($id === '') return false;
    $state['finished'] = time();
    return @file_put_contents($dir . '/' . $id . '.json', json_encode($state)) !== false;
}

/**
 * The kept runs, newest first.
 *
 * @param int $limit
 * @return array  run states with 'finished'
 */
function pg_ltd_reports($limit = 10)
{
    $files = glob(pg_ltd_reports_dir() . '/*.json');
    if (!$files) return array();
    rsort($files);
    $out = array();
    foreach (array_slice($files, 0, max(1, (int)$limit)) as $file) {
        $run = json_decode((string)@file_get_contents($file), true);
        if (is_array($run) && isset($run['id'])) $out[] = $run;
    }
    return $out;
}

/**
 * The starter layouts posted with Convert, kept for the kinds the dry run
 * listed: a tree rooted at `root` that places no shared component, at most
 * PG_LTD_STARTERS_BYTES in all. Anything else, and a kind not listed, is
 * dropped. The run still passes each kept tree through the editor's own
 * tree check (pg_ltd_run_start()).
 *
 * Pure: no query.
 *
 * @param mixed $posted  the posted JSON text (kind => tree)
 * @param array $kinds   pg_ltd_plan_type_kinds()
 * @return array  kind => tree
 */
function pg_ltd_starters_clean($posted, $kinds)
{
    if (!is_string($posted) || $posted === '' || strlen($posted) > PG_LTD_STARTERS_BYTES) return array();
    $received = json_decode($posted, true);
    if (!is_array($received)) return array();
    $out = array();
    foreach ((array)$kinds as $kind) {
        $kind = (string)$kind;
        $tree = $received[$kind] ?? null;
        if (!is_array($tree) || (string)($tree['type'] ?? '') !== 'root') continue;
        if (pg_ltd_shared_ids($tree)) continue;
        $out[$kind] = $tree;
    }
    return $out;
}

/**
 * The starter layouts of a run, kind => tree, kept beside the cursor so a
 * later tick, a run taken up again or another browser needs no second post.
 */
function pg_ltd_starters_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/legacy_to_designer_starters.json';
}

/**
 * The running pass's starter layouts, read once a request.
 *
 * @return array  kind => tree
 */
function pg_ltd_starters_read()
{
    static $read = null;
    if ($read === null) {
        $read = json_decode((string)@file_get_contents(pg_ltd_starters_path()), true);
        if (!is_array($read)) $read = array();
    }
    return $read;
}

/**
 * The move screen's Convert, when the dry run converts page types: the
 * editor script is loaded then (not with the screen), its texts asked for
 * (step=i18n), StyleDesigner.starterTree() builds each kind's starter and
 * the trees go with the form. A kind it cannot build is left out, so its
 * pages keep their System region; when the editor cannot be loaded the
 * screen says so and the next press converts without the page types.
 *
 * @param string $form_id  the Convert form's id; its note is "<id>_note"
 * @return string  a <script> block for that form
 */
function pg_ltd_convert_script($form_id = 'ltd_convert')
{
    $data = json_encode(array(
        'scripts' => array_values(pg_js_bundle_urls('assets/js/style_designer.min.js')),
        'preparing' => lang('Preparing the page types\' layouts…'),
        'failed' => lang('The page types\' layouts could not be built in this browser. Press Convert again to move without them: those pages keep their System region.'),
        'form' => (string)$form_id,
    ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return '
<script>
(function () {
    var o = ' . $data . ';
    var form = document.getElementById(o.form);
    if (!form) return;
    var kinds = [];
    try { kinds = JSON.parse(form.getAttribute("data-kinds") || "[]"); } catch (error) { kinds = []; }
    var note = document.getElementById(o.form + "_note");
    var button = form.querySelector("button[type=submit]");
    var plain = false;
    var send = function (starters) {
        // Pressed once: a second post would find the run started and answer
        // that a move is already under way.
        button.disabled = true;
        form.elements.starters.value = starters ? JSON.stringify(starters) : "";
        form.submit();
    };
    var failed = function () {
        plain = true;
        button.disabled = false;
        note.textContent = o.failed;
    };
    var build = function () {
        var starters = {};
        try {
            for (var i = 0; i < kinds.length; i++) {
                var tree = StyleDesigner.starterTree(kinds[i]);
                if (tree) starters[kinds[i]] = tree;
            }
        } catch (error) { failed(); return; }
        send(starters);
    };
    var ready = function () { return (typeof StyleDesigner !== "undefined") && !!StyleDesigner.starterTree; };
    var load = function (index) {
        if (ready()) { build(); return; }
        if (index >= o.scripts.length) { failed(); return; }
        var script = document.createElement("script");
        script.src = o.scripts[index];
        script.onload = function () { load(index + 1); };
        script.onerror = failed;
        document.head.appendChild(script);
    };
    form.addEventListener("submit", function (event) {
        event.preventDefault();
        if (plain || !kinds.length) { send(null); return; }
        button.disabled = true;
        note.textContent = o.preparing;
        var body = new URLSearchParams();
        body.set("ajax", "1");
        body.set("step", "i18n");
        body.set("token", form.elements.token.value);
        fetch("legacy_to_designer.php", {method: "POST", body: body, credentials: "same-origin"}).then(function (r) { return r.json(); }).then(function (a) {
            if (!a || !a.ok) { failed(); return; }
            if (typeof window.sdDesign === "undefined") window.sdDesign = { i18n: (a.i18n && typeof a.i18n === "object") ? a.i18n : {} };
            load(0);
        }, failed);
    });
})();
</script>';
}

// ── The run ─────────────────────────────────────────────────────────────

/**
 * Starts a run of the chosen sets and styles; refused while one is under
 * way. A set is read from the report as the dry run read it; one with no
 * page left has nothing to move. Its design takes the set's name, made
 * unique among the styles now.
 *
 * @param array $style_ids  styles chosen alone
 * @param array $user
 * @param array $set_keys   pg_ltd_sets() keys
 * @param array $starters   pg_ltd_starters_clean(): the starter layouts of
 *                          the page types the types step converts
 * @return string  '' when started, else the reason
 */
function pg_ltd_run_start($style_ids, $user, $set_keys = array(), $starters = array())
{
    if ((int)$user['role'] > 1) return lang('Only a designer can open a classic style in the Page Design Studio.');
    // Pages moving to or from a trial design (legacy_bootstrap_move.php) hold
    // it too: only one move runs at a time.
    if (pg_ltd_state_read() !== null || is_file(PG_FUNCTIONS_DIR . '/data/temp/legacy_to_bootstrap.json')) return lang('A move is already under way.');
    $want = array();
    foreach ((array)$set_keys as $key) {
        if (is_string($key) && preg_match('/^[0-9a-f]{16}$/', $key)) $want[$key] = true;
    }
    $sets = array();
    foreach (($want ? pg_ltd_sets(pg_ltd_report())['sets'] : array()) as $set) {
        if (!isset($want[$set['key']]) || (int)$set['pages'] === 0) continue;
        $set['name'] = get_unique_name(array('name' => $set['name'], 'type' => 'style'));
        $sets[] = $set;
    }
    $state = pg_ltd_state_new($style_ids, $user, time(), $sets);
    if (!$state['styles']) return $want ? lang('The chosen set has no page left to move.') : lang('Choose the styles to move first.');
    foreach (db_items("SELECT style_id, style_name FROM style WHERE style_id IN (" . implode(',', $state['styles']) . ")") as $r) {
        $state['names'][(string)(int)$r['style_id']] = (string)$r['style_name'];
    }
    $state = pg_ltd_starters_refused_lines($state, pg_ltd_starters_keep($starters));
    pg_ltd_state_write($state);
    return is_file(pg_ltd_state_path()) ? '' : lang('The move could not be started: data/temp is not writable.');
}

/**
 * A new run's starter layouts kept beside its cursor (pg_ltd_starters_path()),
 * the last run's removed. Each passes the check a page saved from the editor
 * passes, as a widget's layout: its record lists are the widget's own. One
 * that fails is dropped and its pages keep their System region.
 *
 * @param array $starters  kind => tree
 * @return array  the kinds whose starter was refused => the check's reason
 */
function pg_ltd_starters_keep($starters)
{
    $kept = array();
    $refused = array();
    foreach ((array)$starters as $kind => $tree) {
        $check = _validate_and_clean_tree_json(json_encode($tree), true);
        $clean = $check['ok'] ? json_decode((string)$check['cleaned_json'], true) : null;
        if (is_array($clean)) {
            $kept[(string)$kind] = $clean;
        } else {
            $refused[(string)$kind] = (string)($check['error'] ?? '');
        }
    }
    @unlink(pg_ltd_starters_path());
    if ($kept) @file_put_contents(pg_ltd_starters_path(), pg_designer_tree_encode($kept));
    return $refused;
}

/**
 * A report line for each starter layout the check refused: its kind and the
 * check's reason. Pure.
 *
 * @param array $state    the run's cursor
 * @param array $refused  pg_ltd_starters_keep()
 * @return array  the cursor
 */
function pg_ltd_starters_refused_lines($state, $refused)
{
    foreach ((array)$refused as $kind => $reason) {
        $state = pg_ltd_state_line($state, 'skipped', trim(lang(array('string' => 'The starter layout of the widget "{var:1}" was refused: its pages keep their System region.', 'vars' => array((string)$kind))) . ' ' . $reason));
        // Said of the whole run, not of its first style.
        if ($state['lines']) $state['lines'][count($state['lines']) - 1]['style'] = 0;
    }
    return $state;
}

/**
 * The pages the types step left because their widget would change how they
 * look, one line for the whole run: counted by pg_ltd_type_names(), as the
 * dry run's "Page types" row is. No line with none. Pure.
 *
 * @param array $state  the run's cursor, 'type_targets' kept by
 *                      pg_ltd_run_types()
 * @return array  the cursor
 */
function pg_ltd_types_left_line($state)
{
    $n = count(pg_ltd_type_names((array)($state['type_targets'] ?? array()))['look']);
    unset($state['type_targets']);
    if ($n === 0) return $state;
    return pg_ltd_state_line($state, 'note', ($n === 1)
        ? lang('1 page keeps its System region: its widget would change how it looks.')
        : lang(array('string' => '{var:1} pages keep their System region: their widget would change how they look.', 'vars' => array(pg_format_number($n, 0)))));
}

/**
 * Works the running pass for about $budget seconds, one step at a time.
 *
 * @return array  'status' ('none', 'busy', 'running', 'done', 'failed'),
 *                'progress' (pg_ltd_state_progress()), 'counts'
 */
function pg_ltd_run($budget)
{
    $answer = array('status' => 'none', 'progress' => null, 'counts' => array());
    if ((int)db_value("SELECT GET_LOCK(CONCAT('pg_ltd_', MD5(DATABASE())), 0)") !== 1) {
        $answer['status'] = 'busy';
        return $answer;
    }
    $state = pg_ltd_state_read();
    if ($state === null) {
        db("SELECT RELEASE_LOCK(CONCAT('pg_ltd_', MD5(DATABASE())))");
        return $answer;
    }

    // The run works as the designer who started it, whose role is read
    // again: one demoted meanwhile ends it.
    $user = db_item("SELECT user_id AS id, user_username AS username, user_role AS role FROM user WHERE user_id = '" . (int)$state['user_id'] . "' LIMIT 1");
    if (!is_array($user) || (int)$user['role'] > 1) {
        $state = pg_ltd_state_line($state, 'failed', lang('The move stopped: the designer who started it can no longer convert styles.'));
        $state['index'] = count($state['styles']);
    } elseif (!isset($_SESSION['sessionusername'])) {
        // The converters log under the session's user name; the job has none.
        $_SESSION['sessionusername'] = (string)$user['username'];
    }

    $stop = microtime(true) + max(1, (int)$budget);
    $stepped = false;
    try {
        while (!pg_ltd_state_done($state) && microtime(true) < $stop) {
            $given_up = pg_ltd_state_give_up($state);
            if ($given_up !== null) {
                $state = $given_up;
                pg_ltd_state_write($state);
                continue;
            }
            // The start is in the cursor before the step: a request that
            // ends inside it (a fatal error, a timeout) leaves it counted.
            $state = pg_ltd_state_attempt($state);
            pg_ltd_state_write($state);
            $state = pg_ltd_run_step($state, $user);
            unset($state['attempt']);
            pg_ltd_state_write($state);
            $stepped = true;
        }
    } catch (Throwable $thrown) {
        // The step is started again by the next request, counted, and the
        // lock is released below instead of being held to the request's end.
        error_log('Pinegrap move to the Page Design Studio: ' . $thrown->getMessage() . ' in ' . $thrown->getFile() . ':' . $thrown->getLine());
        $stepped = true;
    }

    // A moved style draws its pages anew; the general job works the pass
    // outside a signed-in request, so the file cache is told here.
    if ($stepped && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    if (pg_ltd_state_done($state)) {
        $state = pg_ltd_types_left_line($state);
        pg_ltd_report_keep($state);
        @unlink(pg_ltd_state_path());
        @unlink(pg_ltd_starters_path());
        $c = $state['counts'];
        log_activity(lang(array('string' => 'the move to the Page Design Studio ended: {var:1} styles, {var:2} pages, {var:3} components, {var:4} widgets, {var:5} skipped, {var:6} failed',
            'vars' => array($c['styles'], $c['pages'], $c['components'], $c['widgets'], $c['skipped'], $c['failed']))), (string)$state['username']);
        $answer['status'] = $c['failed'] > 0 ? 'failed' : 'done';
    } else {
        $answer['status'] = 'running';
    }
    db("SELECT RELEASE_LOCK(CONCAT('pg_ltd_', MD5(DATABASE())))");
    $answer['progress'] = pg_ltd_state_progress($state);
    $answer['counts'] = $state['counts'];
    return $answer;
}

/**
 * The general job's share: a running pass is worked for the tick's budget,
 * so it carries on with the screen closed. With none it reads one missing
 * file.
 */
function pg_ltd_job_tick($budget)
{
    if (!is_file(pg_ltd_state_path())) return null;
    return pg_ltd_run($budget);
}

/**
 * One step of the style under the cursor, then the cursor moved on.
 */
function pg_ltd_run_step($state, $user)
{
    $style_id = pg_ltd_state_progress($state)['style'];
    $set_at = pg_ltd_state_set($state);
    $row = db_item("SELECT style_id, style_name, style_type, style_layout, style_framework, style_code, additional_body_classes FROM style WHERE style_id = '$style_id' LIMIT 1");
    if (!is_array($row)) {
        $state = pg_ltd_state_line($state, 'skipped', lang('The style no longer exists.'));
        return pg_ltd_state_advance($state, true);
    }
    $designed = (string)$row['style_layout'] === 'visual_designer';
    // A design moved earlier is worked only while it is still a design.
    if (!$designed && pg_ltd_state_is_earlier($state, $style_id)) {
        $state = pg_ltd_state_line($state, 'skipped', lang('The design is not a Legacy design with pages any more.'));
        return pg_ltd_state_advance($state, true);
    }

    switch ($state['step']) {
        case 'set_design':
            if ((int)$state['sets'][$set_at]['design'] <= 0) $state = pg_ltd_run_set_design($state, $set_at, $user);
            break;

        case 'regions':
            // A style already a design (made before, or by an earlier run)
            // keeps its regions as they are; its later steps still run. In
            // a set it is refused below: its pages are a design's already.
            if ($designed && $set_at < 0) break;
            $refusal = pg_classic_style_refusal($row);
            if ($refusal !== '') {
                $state = pg_ltd_state_line($state, 'skipped', $refusal);
                return pg_ltd_state_advance($state, true);
            }
            $state = pg_ltd_run_regions($state, $row, $user);
            break;

        case 'design':
            if ($designed) break;
            $state = pg_ltd_run_design($state, $row, $user);
            break;

        case 'page_regions':
            $state = pg_ltd_run_page_regions($state, $style_id, $user);
            break;

        case 'set_pages':
            $state = pg_ltd_run_set_pages($state, $row, $user, $state['sets'][$set_at]);
            break;

        case 'frame':
            $state = pg_ltd_state_is_earlier($state, $style_id)
                ? pg_ltd_run_frame($state, $row, $user, pg_ltd_placed_frame_rows($style_id))
                : pg_ltd_run_frame($state, $row, $user);
            break;

        case 'page_parts':
            $state = pg_ltd_run_page_parts($state, $row, $user, $set_at);
            break;

        case 'types':
            $state = pg_ltd_run_types($state, $row, $user, $set_at, pg_ltd_starters_read());
            break;
    }
    return pg_ltd_state_next($state);
}

/**
 * The regions step: the common regions the style's code places, each made a
 * shared component. The converter lives in designer_region_import.php, which
 * no module under includes/fn/ loads; it is loaded here, as the run's other
 * steps load it, since a request can start the run at this step.
 */
function pg_ltd_run_regions($state, $row, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    foreach (pg_ltd_style_tags((string)$row['style_code'])['regions'] as $r) {
        if ($r['type'] !== 'common') continue;
        $rid = (int)db_value("SELECT cregion_id FROM cregion WHERE cregion_name = '" . e($r['name']) . "' AND cregion_designer_type = 'no' LIMIT 1");
        if ($rid <= 0) continue;
        $warnings = array();
        $made = pg_common_region_component($rid, $user, $warnings);
        if (is_array($made) && $made['created']) {
            $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The common region "{var:1}" is now a shared component.', 'vars' => array($r['name']))), 'components');
        }
        foreach ($warnings as $w) $state = pg_ltd_state_line($state, 'skipped', $w);
    }
    return $state;
}

/**
 * The style to a design: the frame's shared components and the trees of its
 * own pages, their page regions taken in (pg_ltd_page_regions_into_tree()),
 * each saved through pg_designer_save_page() (validated first, a page
 * somebody holds skipped), the folder pages, then the style flipped. The
 * design-wide body classes go onto the pages, as the editor's Save puts them.
 */
function pg_ltd_run_design($state, $row, $user)
{
    $style_id = (int)$row['style_id'];
    $open = pg_classic_style_design_open($style_id, $user);
    if ($open['error'] !== '') {
        $state = pg_ltd_state_line($state, 'failed', $open['error']);
        $state['skip'] = 'style';
        return $state;
    }
    foreach ($open['warnings'] as $w) $state = pg_ltd_state_line($state, 'skipped', (string)$w);

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $classes = trim((string)$row['additional_body_classes']);
    // A page that could not take the design-wide body classes: the column
    // keeps them, and the editor's next Save folds them as it does.
    $classes_left = false;
    foreach ($open['pages'] as $page) {
        if (empty($page['converted'])) {
            // A page with a tree of its own takes them too, as the editor's
            // Save puts them on every page: its code is written from the
            // column, which is cleared below.
            $own = json_decode((string)$page['tree_json'], true);
            if (!pg_ltd_body_classes_missing($own, $classes)) continue;
            if (!pg_collab_may_edit_page('', (int)$page['page_id'])) {
                $classes_left = true;
                $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
                continue;
            }
            $page['tree_json'] = pg_designer_tree_encode(pg_ltd_fold_body_classes($own, $classes));
            $saved = pg_ltd_save_page($style_id, $page, $user);
            if ($saved['ok']) {
                $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The page "{var:1}" now carries the design\'s body classes.', 'vars' => array($page['page_name']))));
            } else {
                $classes_left = true;
                $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
            }
            continue;
        }
        if (!pg_collab_may_edit_page('', (int)$page['page_id'])) {
            $classes_left = true;
            $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
            continue;
        }
        $tree = json_decode((string)$page['tree_json'], true);
        $into = is_array($tree) ? pg_ltd_page_regions_into_tree($page, $tree) : array('tree' => null, 'skipped' => '', 'warnings' => array());
        if ($into['skipped'] !== '') $state = pg_ltd_state_line($state, 'skipped', $into['skipped']);
        if ($into['tree'] !== null) $tree = $into['tree'];
        if (is_array($tree)) $page['tree_json'] = pg_designer_tree_encode(pg_ltd_fold_body_classes($tree, $classes));
        $saved = pg_ltd_save_page($style_id, $page, $user);
        if ($saved['ok']) {
            $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The page "{var:1}" now has a tree.', 'vars' => array($page['page_name']))), 'pages');
            foreach ($into['warnings'] as $w) $state = pg_ltd_state_line($state, 'skipped', $page['page_name'] . ': ' . $w);
        } else {
            $classes_left = true;
            $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
        }
    }

    $folder = pg_classic_style_convert_folder_pages($style_id, $user, $classes);
    foreach ($folder as $page_id) {
        $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The page "{var:1}" now has a tree.', 'vars' => array((string)db_value("SELECT page_name FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1")))), 'pages');
    }
    if ($classes !== '' && !$classes_left) db("UPDATE style SET additional_body_classes = '' WHERE style_id = '$style_id' LIMIT 1");

    // The files its code loads, as the editor's Save writes them.
    db("UPDATE style SET style_custom_css = '" . e($open['css']) . "', style_custom_js = '" . e($open['js']) . "', style_custom_fonts = '" . e($open['fonts']) . "' WHERE style_id = '$style_id' LIMIT 1");
    pg_classic_style_mark_design($style_id, 'legacy', (string)$user['username']);
    return pg_ltd_state_line($state, 'made', lang('The style is now a design.'), 'styles');
}

/**
 * The page regions still in the trees of the style's pages moved into them
 * (pg_page_region_blocks(), pg_ltd_page_region_splice()): pages that had a
 * tree of their own, and folder pages given the split frame's tree. A page
 * whose page regions sit in a shared component, or that somebody holds,
 * keeps them.
 *
 * @param array|null $page_ids  only these pages of the style, null for all
 */
function pg_ltd_run_page_regions($state, $style_id, $user, $page_ids = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $only = ($page_ids === null) ? null : array_flip(array_map('intval', (array)$page_ids));
    if ($only === array()) return $state;
    foreach (pg_designer_load_pages($style_id, '', true) as $page) {
        if ($only !== null && !isset($only[(int)$page['page_id']])) continue;
        $tree = json_decode((string)$page['tree_json'], true);
        if (!is_array($tree)) continue;
        if (pg_ltd_page_regions($tree, array())['own'] === 0) continue;
        if (!pg_collab_may_edit_page('', (int)$page['page_id'])) {
            $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
            continue;
        }
        $into = pg_ltd_page_regions_into_tree($page, $tree);
        if ($into['skipped'] !== '') $state = pg_ltd_state_line($state, 'skipped', $into['skipped']);
        if ($into['tree'] === null) continue;
        $page['tree_json'] = pg_designer_tree_encode($into['tree']);
        $saved = pg_ltd_save_page($style_id, $page, $user);
        if ($saved['ok']) {
            $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The page regions of "{var:1}" are now part of its tree.', 'vars' => array($page['page_name']))), 'pages');
            foreach ($into['warnings'] as $w) $state = pg_ltd_state_line($state, 'skipped', $page['page_name'] . ': ' . $w);
        } else {
            $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
        }
    }
    return $state;
}

/**
 * A page's own page regions moved into its tree (pg_page_region_blocks(),
 * pg_ltd_page_region_splice()). A tree with none is left as it is, and so
 * is one whose page regions sit partly in a shared component.
 *
 * @param array $page  page_id, page_name
 * @param array $tree  the page's tree
 * @return array  'tree' (the new tree, null when nothing moved), 'skipped'
 *                (a report line, '' for none), 'warnings'
 */
function pg_ltd_page_regions_into_tree($page, $tree)
{
    $out = array('tree' => null, 'skipped' => '', 'warnings' => array());
    $found = pg_ltd_page_regions($tree, array());
    if ($found['own'] === 0) return $out;
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    $shared = array();
    foreach (pg_ltd_shared_ids($tree) as $sid) {
        $t = json_decode((string)db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int)$sid . "' LIMIT 1"), true);
        if (is_array($t)) $shared[$sid] = $t;
    }
    if (pg_ltd_page_regions($tree, $shared)['shared'] > 0) {
        $out['skipped'] = lang(array('string' => '"{var:1}" keeps its page regions: some of them sit in a shared component.', 'vars' => array($page['page_name'])));
        return $out;
    }
    $blocks = pg_page_region_blocks((int)$page['page_id'], $found['own']);
    $out['tree'] = pg_ltd_page_region_splice($tree, $blocks['blocks']);
    $out['warnings'] = $blocks['warnings'];
    return $out;
}

/**
 * A page saved as the editor's Save writes it, through
 * pg_designer_save_page(): checked first, written only when the check
 * passed. Saved to another design, the page moves there (page_style).
 *
 * @return array  pg_designer_save_page()'s answer
 */
function pg_ltd_save_page($style_id, $page, $user)
{
    $page = pg_ltd_page_keep_comments($page);
    $check = pg_designer_save_page($style_id, $page, $user, true);
    return $check['ok'] ? pg_designer_save_page($style_id, $page, $user, false) : $check;
}

/**
 * The page as the run saves it: without the comment settings the save leaves
 * as stored when they are not sent. The editor has one field for the e-mail
 * to the record's sender and the one to the followers; a classic page sets
 * them apart, so sending that field would start e-mails nobody asked for.
 *
 * Pure: no query.
 *
 * @param array $page  a pg_designer_load_pages() row
 * @return array
 */
function pg_ltd_page_keep_comments($page)
{
    $written = array('pg_comments' => 1, 'pg_comments_label' => 1, 'pg_comments_allow_new' => 1, 'pg_comments_rating' => 1);
    return array_diff_key($page, array_diff_key(pg_comment_editor_keys(), $written));
}

/**
 * The shared component ids a tree places directly.
 *
 * Pure: no query.
 */
function pg_ltd_shared_ids($tree)
{
    $ids = array();
    $walk = function ($node) use (&$walk, &$ids) {
        if (!is_array($node)) return;
        if (($node['type'] ?? '') === 'shared_ref') {
            $sid = (int)($node['props']['sharedId'] ?? 0);
            if ($sid > 0 && !in_array($sid, $ids, true)) $ids[] = $sid;
            return;
        }
        foreach ((array)($node['children'] ?? array()) as $c) $walk($c);
    };
    $walk($tree);
    return $ids;
}

/**
 * The frame components' designer regions made shared components and their
 * named menu, menu sequence, ad and tag cloud regions and their login, cart
 * and comments block regions made widgets (one per region), each put in the
 * region node's place; each frame row written once.
 * The frame components are the parts of a split frame (pg_ltd_frame_rows()),
 * else the whole frame. A frame already done has no such nodes left, so
 * nothing is made twice.
 *
 * A design moved earlier passes the frame parts its pages place
 * (pg_ltd_placed_frame_rows()): the operator may have edited them since, so
 * each stored tree is read as it is and only its region nodes are replaced
 * (pg_ltd_frame_splice()); no tree comes from the classic style and the
 * design row is not touched. No regions step ran before it, so its common
 * regions are placed as their components here too (pg_ltd_run_part_rows()).
 *
 * @param array|null $rows  the frame rows of a design moved earlier, null
 *                          for the style's own (pg_ltd_frame_rows())
 */
function pg_ltd_run_frame($state, $row, $user, $rows = null)
{
    $frames = array();
    foreach (($rows !== null ? $rows : pg_ltd_frame_rows((int)$row['style_id'])) as $frame_row) {
        $tree = json_decode((string)$frame_row['tree_json'], true);
        if (is_array($tree)) $frames[(int)$frame_row['id']] = $tree;
    }
    if (!$frames) return $state;

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    $made = array();
    if ($rows !== null) {
        $state = pg_ltd_run_part_rows($state, pg_ltd_part_targets(pg_di_root(array_values($frames))), $row, $user, $made);
        return pg_ltd_frame_rows_write($state, $frames, $made);
    }
    $targets = pg_ltd_frame_targets(pg_di_root(array_values($frames)));
    foreach ($targets['designer'] as $name) {
        $warnings = array();
        $c = pg_designer_region_component($name, $user, $warnings);
        if (!is_array($c)) continue;
        $made["designer\n" . $name] = $c;
        if ($c['created']) {
            $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The designer region "{var:1}" is now a shared component.', 'vars' => array($name))), 'components');
        }
        foreach ($warnings as $w) $state = pg_ltd_state_line($state, 'skipped', $w);
    }
    $state = pg_ltd_run_widgets($state, $targets['widgets'], $row, $user, $made);
    return pg_ltd_frame_rows_write($state, $frames, $made);
}

/**
 * Each frame row's tree with its region nodes replaced by what was made
 * (pg_ltd_frame_splice()), written back only when a node changed.
 *
 * @param array $frames  row id => its stored tree (decoded)
 * @param array $made    "<regionType>\n<regionName>" => array('id', 'name')
 */
function pg_ltd_frame_rows_write($state, $frames, $made)
{
    if (!$made) return $state;
    foreach ($frames as $id => $frame) {
        $count = 0;
        $frame = pg_ltd_frame_splice($frame, $made, $count);
        $json = pg_designer_tree_encode($frame);
        if ($count > 0 && $json !== '') {
            db("UPDATE shared_components SET tree_json = '" . e($json) . "', updated_at = '" . time() . "' WHERE id = '" . (int)$id . "' LIMIT 1");
        }
    }
    return $state;
}

/**
 * A widget row for each region target, as _sdRegionMakeWidget() makes one:
 * the starter layout of its kind (pg_ltd_widget_tree()), or in a design
 * drawn with its classic theme the region's own markup (pg_lrs_tree()), its settings
 * (pg_ltd_widget_config()) and a name after the style
 * (pg_ltd_widget_name()). The row this run made before for the same region
 * of the same style is taken again (pg_ltd_widget_row()), so a resumed step,
 * the frame and the pages share one widget a region.
 *
 * @param array $targets  pg_ltd_part_targets() widget entries
 * @param array &$made    "<regionType>\n<regionName>" => array('id', 'name'), added to
 */
function pg_ltd_run_widgets($state, $targets, $row, $user, &$made)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_region_starters.php');
    $classic = pg_lrs_keeps_classic_theme($row);
    foreach ((array)$targets as $t) {
        $key = $t['type'] . "\n" . $t['name'];
        if (isset($made[$key])) continue;
        $w = pg_ltd_widget_row($t, (string)$row['style_name'], $user, (int)($state['started'] ?? 0), null, $classic ? pg_lrs_tree($t) : null);
        if (!is_array($w)) {
            $state = pg_ltd_state_line($state, 'failed', lang(array('string' => 'The widget for "{var:1}" could not be saved.', 'vars' => array(pg_ltd_widget_target_label($t)))));
            continue;
        }
        $made[$key] = array('id' => $w['id'], 'name' => $w['name']);
        if ($w['created']) {
            $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The region "{var:1}" is now the widget {var:2}.', 'vars' => array(pg_ltd_widget_target_label($t), $w['name']))), 'widgets');
        }
    }
    return $state;
}

/**
 * The widget row of a region target: the one made since $since with the
 * same settings under the style's widget name (or that name with the
 * server's " [n]"), else a new one.
 *
 * @param array  $target      a pg_ltd_part_targets() widget entry, or for a
 *                            page type array('kind')
 * @param string $style_name  the style's name, or the page's for a page type
 * @param array  $user
 * @param int    $since       the run's start
 * @param array|null $config  the settings, null for pg_ltd_widget_config()
 * @param array|null $tree    the layout, null for pg_ltd_widget_tree()
 * @return array|null  'id', 'name', 'created'; null when it cannot be written
 */
function pg_ltd_widget_row($target, $style_name, $user, $since, $config = null, $tree = null)
{
    $cfg = json_encode(($config !== null) ? $config : pg_ltd_widget_config($target));
    $base = pg_ltd_widget_name($style_name, $target['kind']);
    $tree_json = pg_designer_tree_encode(($tree !== null) ? $tree : pg_ltd_widget_tree($target['kind']));
    if ($tree_json === '') return null;
    $have = db_item("SELECT id, name FROM shared_components
                     WHERE " . pg_ltd_widget_row_where($cfg, $base, $since, ($tree !== null) ? $tree_json : null) . "
                     ORDER BY id ASC LIMIT 1");
    if (is_array($have)) return array('id' => (int)$have['id'], 'name' => (string)$have['name'], 'created' => false);
    $name = _sc_unique_name($base);
    $now = time();
    db("INSERT INTO shared_components (name, description, tree_json, system_region_config, category, created_by, created_at, updated_at)
        VALUES ('" . e($name) . "', '', '" . e($tree_json) . "', '" . e($cfg) . "', '', '" . (int)$user['id'] . "', '$now', '$now')");
    $sid = (int)mysqli_insert_id(db::$con);
    return $sid > 0 ? array('id' => $sid, 'name' => $name, 'created' => true) : null;
}

/**
 * The WHERE clause finding a widget row this run made before: the same
 * settings under the widget name (or that name with the server's " [n]"),
 * made since the run started. A page type's widget carries the page's own
 * layout: it is compared too, as two pages whose names give the same slug
 * (or none, a name in another script) and whose settings match would
 * otherwise share the first page's widget and its layout.
 *
 * @param string      $cfg_json   the settings, JSON
 * @param string      $base       pg_ltd_widget_name()
 * @param int         $since      the run's start
 * @param string|null $tree_json  the layout of a page type's widget, null for a region's
 * @return string
 */
function pg_ltd_widget_row_where($cfg_json, $base, $since, $tree_json = null)
{
    return "system_region_config = '" . e((string)$cfg_json) . "' AND created_at >= '" . (int)$since . "'
                       AND (name = '" . e((string)$base) . "' OR name LIKE '" . e(addcslashes((string)$base, '\\%_')) . " [%')"
        . ($tree_json !== null ? " AND MD5(tree_json) = '" . md5((string)$tree_json) . "'" : '');
}

/**
 * The region nodes of the pages a style moved, the server twin of pressing
 * "Make designable" and Convert on each: a common region placed as its
 * component (pg_common_region_component()), a designer region as its
 * component (pg_designer_region_component()), a menu, menu sequence, ad,
 * tag cloud, login, cart or comments block region as a widget
 * (pg_ltd_run_widgets()). Then the trees of the common and designer
 * components this run made and placed, one level a pass
 * (pg_ltd_run_component_parts()). A page somebody holds keeps its nodes;
 * Dynamic, System, Mobile Switch and PDF regions stay as they are.
 *
 * @param int $set_at  the set the style moves with, -1 alone
 */
function pg_ltd_run_page_parts($state, $row, $user, $set_at)
{
    $style_id = (int)$row['style_id'];
    $design_id = ($set_at >= 0) ? (int)$state['sets'][$set_at]['design'] : $style_id;
    if ($design_id <= 0) return $state;
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    $made = array();
    $placed = array();
    // A design moved earlier: the frame parts its pages place, which its
    // frame step has just worked.
    $frames = pg_ltd_state_is_earlier($state, $style_id) ? pg_ltd_placed_frame_rows($design_id) : pg_ltd_frame_rows($style_id);
    foreach ($frames as $frame) $placed = array_merge($placed, pg_ltd_shared_ids(json_decode((string)$frame['tree_json'], true)));
    foreach (pg_designer_load_pages($design_id, '', true) as $page) {
        // In a set the design holds every style's pages: this style's only.
        if ($set_at >= 0 && (int)($state['origins'][(string)(int)$page['page_id']][0] ?? 0) !== $style_id) continue;
        $tree = json_decode((string)$page['tree_json'], true);
        if (!is_array($tree)) continue;
        $targets = pg_ltd_part_targets($tree);
        $placed = array_merge($placed, pg_ltd_shared_ids($tree));
        if (!$targets['common'] && !$targets['designer'] && !$targets['widgets']) continue;
        if (!pg_collab_may_edit_page('', (int)$page['page_id'])) {
            $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
            continue;
        }
        $state = pg_ltd_run_part_rows($state, $targets, $row, $user, $made);
        $count = 0;
        $tree = pg_ltd_frame_splice($tree, $made, $count);
        if ($count === 0) continue;
        $page['tree_json'] = pg_designer_tree_encode($tree);
        $saved = pg_ltd_save_page($design_id, $page, $user);
        if (!$saved['ok']) {
            $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
            continue;
        }
        $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The regions inside "{var:1}" are now shared components and widgets.', 'vars' => array($page['page_name']))));
        $placed = array_merge($placed, pg_ltd_shared_ids($tree));
    }
    $start = array();
    foreach (array_unique(array_map('intval', $placed)) as $sid) $start[$sid] = array();
    return pg_ltd_run_component_parts($state, $row, $user, $made, $start);
}

/**
 * The page types' step, the server twin of "Convert to design elements" on
 * each moved page's own System region: a page whose type a widget stands in
 * for, of a kind measured to look the same and with every setting held
 * (pg_ltd_type_target() 'convert'), gets a widget of that kind in the
 * region's place. Its layout is the starter built in the browser at Convert
 * with the page's layout settings put in (pg_layout_widget_tree_apply()),
 * its settings the page type's (pg_layout_widget_seed()). A kind with no
 * kept starter leaves its page as it is, listed; so does a page somebody
 * holds. One widget a page, found again by a resumed step. A page whose
 * comments are on keeps them: the fixed comments block follows the widget
 * (pg_ltd_type_needs_comments()).
 *
 * @param int   $set_at    the set the style moves with, -1 alone
 * @param array $starters  kind => tree (pg_ltd_starters_read())
 */
function pg_ltd_run_types($state, $row, $user, $set_at, $starters)
{
    $style_id = (int)$row['style_id'];
    $design_id = ($set_at >= 0) ? (int)$state['sets'][$set_at]['design'] : $style_id;
    if ($design_id <= 0) return $state;
    $pages = array();
    $trees = array();
    foreach (pg_designer_load_pages($design_id, '', true) as $page) {
        if ($set_at >= 0 && (int)($state['origins'][(string)(int)$page['page_id']][0] ?? 0) !== $style_id) continue;
        $tree = json_decode((string)$page['tree_json'], true);
        if (!is_array($tree) || !pg_ltd_tree_has_own_system($tree)) continue;
        $pages[(int)$page['page_id']] = $page;
        $trees[(int)$page['page_id']] = $tree;
    }
    if (!$pages) return $state;
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    pg_widget_load('comments');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_share_buttons.php');
    // The design's own, which its pages are drawn with from now on.
    $position = (string)db_value("SELECT social_networking_position FROM style WHERE style_id = '" . $design_id . "'");
    // Drawn by the design's layout type override (a set's written first).
    $names = array_map(function ($page) { return (string)$page['page_name']; }, $pages);
    foreach (pg_ltd_type_targets($names, pg_layout_style_override($design_id)) as $page_id => $read) {
        $page = $pages[$page_id];
        $target = $read['target'];
        $facts = $read['facts'];
        // Kept for the run's report (pg_ltd_types_left_line()); a page
        // somebody holds is not in the dry run's count either.
        if ($target['state'] === 'look' && pg_collab_may_edit_page('', (int)$page_id)) $state['type_targets'][] = array('page_name' => $target['page_name'], 'state' => 'look');
        if ($target['state'] !== 'convert') continue;
        if (!empty($target['file'])) {
            // Read again: the file may have changed since the dry run.
            $code = pg_ltd_type_file_code($page_id, $facts);
            $widget = ($code === null) ? null : pg_ltd_type_file_widget($target, $facts, $code, $starters);
        } else {
            $widget = pg_ltd_type_widget($target, $facts, $starters);
        }
        if ($widget === null) {
            $state = pg_ltd_state_line($state, 'skipped', pg_ltd_type_kept_reason($target, $starters, (string)$page['page_name']));
            continue;
        }
        if (!pg_collab_may_edit_page('', (int)$page_id)) {
            $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
            continue;
        }
        $w = pg_ltd_widget_row(array('kind' => $target['kind']), (string)$page['page_name'], $user, (int)($state['started'] ?? 0), $widget['cfg'], $widget['tree']);
        if (!is_array($w)) {
            $state = pg_ltd_state_line($state, 'failed', lang(array('string' => 'The widget for "{var:1}" could not be saved.', 'vars' => array($page['page_name']))));
            continue;
        }
        $census = pg_comments_tree_census($trees[$page_id]);
        $census['refs'][(int)$w['id']] = 1;
        if (pg_ltd_type_needs_comments(
            (string)db_value("SELECT comments FROM page WHERE page_id = '" . (int)$page_id . "'") === '1',
            pg_comments_page_census_facts($census, pg_comments_component_census(array_keys($census['refs']))))) {
            $done = false;
            $trees[$page_id] = pg_ltd_type_comments($trees[$page_id], $done);
        }
        $count = 0;
        $ref = pg_di_mk('shared_ref', array('sharedId' => (int)$w['id'], 'sharedName' => (string)$w['name']));
        // With the share buttons and the RSS icon the classic page prints
        // around its System region.
        $type = (string)($facts['type'] ?? '');
        $around = pg_page_type_around($type, $position);
        $new_tree = pg_ltd_type_splice($trees[$page_id], pg_page_type_box($type, $ref), $count, $around['after'], $around['before']);
        if ($count === 0) continue;
        $page['tree_json'] = pg_designer_tree_encode($new_tree);
        $saved = pg_ltd_save_page($design_id, $page, $user);
        if (!$saved['ok']) {
            $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
            continue;
        }
        $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The page "{var:1}" is now drawn by the widget {var:2}.', 'vars' => array($page['page_name'], $w['name']))), 'widgets');
    }
    return $state;
}

/**
 * The report line of a 'convert' page type target the types step leaves
 * its System region: its kind's starter layout did not come with Convert,
 * else (a page drawn by its own layout file) the file now drops a piece or
 * cannot be read.
 *
 * Pure: no query.
 *
 * @param array  $target    pg_ltd_type_target()
 * @param array  $starters  kind => tree
 * @param string $page_name
 * @return string
 */
function pg_ltd_type_kept_reason($target, $starters, $page_name)
{
    $kind = (string)($target['kind'] ?? '');
    if (!empty($target['file']) && $kind !== '' && isset($starters[$kind]) && is_array($starters[$kind])) {
        return lang(array('string' => '"{var:1}" keeps its System region: its layout has pieces that have no design element.', 'vars' => array((string)$page_name)));
    }
    return lang(array('string' => '"{var:1}" keeps its System region: its widget\'s layout did not come with Convert.', 'vars' => array((string)$page_name)));
}

/**
 * The widget a 'convert' page type target becomes: its settings (the kind
 * and pg_layout_widget_seed()'s) and the kind's posted starter with the
 * page's layout settings put in (pg_layout_widget_tree_apply()). Null when
 * no starter of the kind was kept: the page keeps its System region, never
 * an empty widget.
 *
 * Pure: no query.
 *
 * @param array $target    pg_ltd_type_target()
 * @param array $facts     the page's pg_classic_type_facts() entry
 * @param array $starters  kind => tree
 * @return array|null  'cfg', 'tree'
 */
function pg_ltd_type_widget($target, $facts, $starters)
{
    $kind = (string)($target['kind'] ?? '');
    if ($kind === '' || !isset($starters[$kind]) || !is_array($starters[$kind])) return null;
    // A shop page on the stock layout is built from that layout.
    $code = pg_layout_type_stock_code((string)($facts['type'] ?? ''));
    if ($code !== null) return pg_ltd_type_file_widget($target, $facts, $code, $starters);
    return array('cfg' => array('regionType' => $kind) + (array)($facts['cfg'] ?? array()),
                 'tree' => pg_layout_widget_tree_apply($starters[$kind], (array)($facts['tree'] ?? array())));
}

/**
 * The widget a page type target drawn by its own layout file becomes
 * ('convert' with 'file'): its settings (the kind, what the layout sets,
 * its empty message or its search, then pg_layout_widget_seed()'s) and
 * the layout converted into the widget's design elements
 * (pg_layout_convert()), the records
 * drawn by the kind's posted starter's row. Null when no starter of the
 * kind was kept or the layout drops a piece: the page keeps its System
 * region.
 *
 * Pure: no query.
 *
 * @param array  $target    pg_ltd_type_target()
 * @param array  $facts     the page's pg_classic_type_facts() entry
 * @param string $code      the layout file's text
 * @param array  $starters  kind => tree
 * @return array|null  'cfg', 'tree'
 */
function pg_ltd_type_file_widget($target, $facts, $code, $starters)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
    $kind = (string)($target['kind'] ?? '');
    if ($kind === '' || !isset($starters[$kind]) || !is_array($starters[$kind])) return null;
    $r = pg_layout_type_file_convert($facts, $code, $starters[$kind]);
    if (!$r['ok'] || $r['dropped']) return null;
    // What the layout sets wins, as in the editor's Convert: a classic
    // layout's own search form searches whatever the page's search setting.
    return array('cfg' => array('regionType' => $kind) + $r['cfg'] + (array)($facts['cfg'] ?? array()), 'tree' => $r['tree']);
}

/**
 * The rows a tree's targets become, added to $made: common and designer
 * components (marked 'component') and widgets.
 *
 * @param array $targets  pg_ltd_part_targets()
 * @param array &$made    "<regionType>\n<regionName>" => array('id', 'name'[, 'component'])
 */
function pg_ltd_run_part_rows($state, $targets, $row, $user, &$made)
{
    foreach (array('common', 'designer') as $kind) {
        foreach ($targets[$kind] as $name) {
            $key = $kind . "\n" . $name;
            if (isset($made[$key])) continue;
            $warnings = array();
            if ($kind === 'common') {
                $rid = (int)db_value("SELECT cregion_id FROM cregion WHERE cregion_name = '" . e($name) . "' AND cregion_designer_type = 'no' LIMIT 1");
                $c = $rid > 0 ? pg_common_region_component($rid, $user, $warnings) : null;
            } else {
                $c = pg_designer_region_component($name, $user, $warnings);
            }
            foreach ($warnings as $w) $state = pg_ltd_state_line($state, 'skipped', $w);
            if (!is_array($c)) continue;
            $made[$key] = array('id' => (int)$c['id'], 'name' => (string)$c['name'], 'component' => true);
            if ($c['created']) {
                $state = pg_ltd_state_line($state, 'made', lang(array('string' => $kind === 'common'
                    ? 'The common region "{var:1}" is now a shared component.' : 'The designer region "{var:1}" is now a shared component.', 'vars' => array($name))), 'components');
            }
        }
    }
    return pg_ltd_run_widgets($state, $targets['widgets'], $row, $user, $made);
}

/**
 * The region nodes inside the components the run made (a common or designer
 * region's placeholders stay region nodes there), one level a pass: the
 * common and designer components the frame and the pages place, then the
 * ones those place, at most PG_LTD_PART_LEVELS levels. A component made
 * before the run, a widget and the frame itself are not entered. A node
 * naming the component or one above it on the way is left
 * (pg_ltd_part_targets()'s $skip), and so is one whose component would come
 * back to the component being written: no loop is ever stored.
 *
 * @param array $placed  component id => the region keys above it
 */
function pg_ltd_run_component_parts($state, $row, $user, &$made, $placed)
{
    $since = (int)($state['started'] ?? 0);
    $done = array();
    for ($level = 0; $placed && $level < PG_LTD_PART_LEVELS; $level++) {
        $next = array();
        foreach ($placed as $sid => $path) {
            if (isset($done[$sid])) continue;
            $done[$sid] = true;
            $c = db_item("SELECT id, name, tree_json, category FROM shared_components WHERE id = '" . (int)$sid . "' AND created_at >= '$since'
                          AND (system_region_config IS NULL OR system_region_config = '') LIMIT 1");
            $from = is_array($c) ? pg_ltd_component_region((string)$c['category']) : null;
            $tree = $from ? json_decode((string)$c['tree_json'], true) : null;
            if (!is_array($tree)) continue;
            $path[] = $from['type'] . "\n" . (string)db_value("SELECT cregion_name FROM cregion WHERE cregion_id = '" . (int)$from['id'] . "' LIMIT 1");
            $targets = pg_ltd_part_targets($tree, $path);
            $state = pg_ltd_run_part_rows($state, $targets, $row, $user, $made);
            $here = array();
            foreach (pg_ltd_part_keys($targets) as $key) {
                if (!isset($made[$key])) continue;
                if (empty($made[$key]['component']) || !pg_ltd_component_reaches((int)$made[$key]['id'], (int)$sid)) $here[$key] = $made[$key];
            }
            $count = 0;
            $tree = pg_ltd_frame_splice($tree, $here, $count);
            $json = pg_designer_tree_encode($tree);
            if ($count > 0 && $json !== '') {
                db("UPDATE shared_components SET tree_json = '" . e($json) . "', updated_at = '" . time() . "' WHERE id = '" . (int)$sid . "' LIMIT 1");
                $state = pg_ltd_state_line($state, 'made', lang(array('string' => 'The regions inside the shared component "{var:1}" are now shared components and widgets.', 'vars' => array($c['name']))));
            }
            foreach (pg_ltd_shared_ids($tree) as $inner) {
                if (!isset($done[$inner])) $next[$inner] = $path;
            }
        }
        $placed = $next;
    }
    return $state;
}

/**
 * The region a shared component was made from, by its category: a common
 * region ("common_region:<id>", pg_common_region_component()) or a designer
 * region ("cregion:<id>", pg_designer_region_component()).
 *
 * Pure: no query.
 *
 * @param string $category
 * @return array|null  'type' ('common' or 'designer'), 'id' (cregion id); null for any other component
 */
function pg_ltd_component_region($category)
{
    if (!preg_match('/^(common_region|cregion):([1-9][0-9]*)$/', (string)$category, $m)) return null;
    return array('type' => $m[1] === 'common_region' ? 'common' : 'designer', 'id' => (int)$m[2]);
}

/**
 * Whether component $from is $to or places it at any depth, read from the
 * stored rows.
 */
function pg_ltd_component_reaches($from, $to)
{
    $seen = array();
    $stack = array((int)$from);
    while ($stack) {
        $id = array_pop($stack);
        if ($id === (int)$to) return true;
        if ($id <= 0 || isset($seen[$id])) continue;
        $seen[$id] = true;
        $tree = json_decode((string)db_value("SELECT tree_json FROM shared_components WHERE id = '$id' LIMIT 1"), true);
        foreach (pg_ltd_shared_ids($tree) as $inner) $stack[] = (int)$inner;
    }
    return false;
}

/**
 * The frame components of a classic style: the parts of its split frame
 * (category "classic_style:<id>:<part>"), else the whole frame's row.
 *
 * @return array  rows: id, tree_json
 */
function pg_ltd_frame_rows($style_id)
{
    $no_widget = "(system_region_config IS NULL OR system_region_config = '')";
    $parts = db_items("SELECT id, tree_json FROM shared_components
                       WHERE category LIKE '" . e(pg_classic_style_part_category_like((int)$style_id)) . "' AND $no_widget ORDER BY id ASC");
    if (is_array($parts) && $parts) return $parts;
    $whole = db_item("SELECT id, tree_json FROM shared_components
                      WHERE category = '" . e(pg_classic_style_component_category((int)$style_id)) . "' AND $no_widget ORDER BY id ASC LIMIT 1");
    return is_array($whole) ? array($whole) : array();
}

/**
 * Whether a shared component's category marks a classic style's frame: a
 * part of a split frame ("classic_style:<id>:<part>") or the whole frame
 * ("classic_style:<id>").
 *
 * Pure: no query.
 *
 * @param string $category
 * @return bool
 */
function pg_ltd_frame_category($category)
{
    return (bool)preg_match('/^classic_style:[1-9][0-9]*(:.+)?$/', (string)$category);
}

/**
 * The frame rows the pages of a design place directly, the way the dry run
 * of a design moved earlier reads them (pg_lte_plan_entry()): in a set's
 * design each page places its own classic style's parts, so they are read
 * from the pages, not by the design's id. A held page's parts are included:
 * a part is shared, not the page's.
 *
 * @param int $design_id
 * @return array  rows: id, tree_json, category
 */
function pg_ltd_placed_frame_rows($design_id)
{
    $ids = array();
    foreach (pg_designer_load_pages((int)$design_id, '', true) as $page) {
        foreach (pg_ltd_shared_ids(json_decode((string)$page['tree_json'], true)) as $sid) $ids[(int)$sid] = (int)$sid;
    }
    if (!$ids) return array();
    $out = array();
    foreach (db_items("SELECT id, tree_json, category FROM shared_components WHERE id IN (" . implode(',', $ids) . ")
                       AND category LIKE 'classic\\_style:%' AND (system_region_config IS NULL OR system_region_config = '') ORDER BY id ASC") as $r) {
        if (pg_ltd_frame_category((string)$r['category'])) $out[] = $r;
    }
    return $out;
}

// ── A set ───────────────────────────────────────────────────────────────

/**
 * The style row of a set's design as save_system_style() takes it: a new
 * Legacy design under the set's name, its theme file and collection, the
 * sharing position most of its styles had, the set's asset rows
 * (pg_ltd_set_assets()) without the style names the dry run shows, and the
 * fonts. No tree: every page carries its own.
 *
 * Pure: no query.
 *
 * @param array $set     a cursor set: name, theme_id, collection, settings
 * @param array $assets  pg_ltd_set_assets()
 * @param array $fonts   the importer's font entries
 * @param int   $user_id
 * @return array
 */
function pg_ltd_set_design_row($set, $assets, $fonts, $user_id)
{
    $rows = array('css' => array(), 'js' => array());
    foreach ($rows as $kind => $list) {
        foreach ((array)($assets[$kind] ?? array()) as $a) {
            if (!is_array($a)) continue;
            unset($a['styles']);
            $rows[$kind][] = $a;
        }
    }
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $collection = (string)($set['collection'] ?? '');
    return array(
        'style_id'                   => 0,
        'user_id'                    => (int)$user_id,
        'name'                       => (string)($set['name'] ?? ''),
        'framework'                  => 'legacy',
        'theme_id'                   => (int)($set['theme_id'] ?? 0),
        'collection'                 => $collection !== '' ? $collection : 'a',
        'social_networking_position' => (string)($set['settings']['social_networking_position'] ?? ''),
        'style_custom_css'           => json_encode($rows['css'], $flags),
        'style_custom_js'            => json_encode($rows['js'], $flags),
        'style_custom_fonts'         => json_encode(array_values((array)$fonts), $flags),
    );
}

/**
 * What a set's design is written with, read from its styles' code as the
 * dry run reads it: the asset rows, a row only some styles have kept to
 * their pages (own and folder), and the fonts. A style the designer refuses
 * adds nothing.
 *
 * @param array $style_ids  the set's styles, in order
 * @return array  'assets' (pg_ltd_set_assets()), 'fonts'
 */
function pg_ltd_set_design_assets($style_ids)
{
    $styles = array();
    $fonts = array();
    foreach ((array)$style_ids as $id) {
        $id = (int)$id;
        $row = db_item("SELECT style_id, style_name, style_type, style_layout, style_code FROM style WHERE style_id = '$id' LIMIT 1");
        if (pg_classic_style_refusal($row) !== '') continue;
        $frame = pg_classic_style_frame((string)$row['style_code'], pg_classic_style_region_lookup(), pg_classic_style_search_page());
        $files = pg_classic_style_frame_assets($frame);
        $pages = array_map('intval', db_values("SELECT page_id FROM page WHERE page_style = '$id'" . pg_designer_not_binned_sql('page_folder')));
        foreach (pg_classic_style_folder_pages($id) as $p) $pages[] = (int)$p['page_id'];
        $styles[] = array('id' => $id, 'name' => (string)$row['style_name'], 'pages' => $pages, 'css' => $files['css'], 'js' => $files['js']);
        foreach ((array)$frame['fonts'] as $f) $fonts[] = $f;
    }
    return array('assets' => pg_ltd_set_assets($styles, PATH, SOFTWARE_DIRECTORY), 'fonts' => pg_di_dedupe_fonts($fonts));
}

/**
 * The set's design made, at its first style: the style row with the asset
 * rows and the layout override most of its styles had. A request that ended
 * between the row's insert and the cursor's write left the row behind: the
 * name was free when the run started, so a visual design of that name made
 * since, with no page yet, is taken. A design that cannot be written skips
 * the set.
 */
function pg_ltd_run_set_design($state, $at, $user)
{
    $set = $state['sets'][$at];
    $id = (int)db_value("SELECT style_id FROM style
                         WHERE style_name = '" . e($set['name']) . "' AND style_layout = 'visual_designer'
                           AND style_timestamp >= '" . (int)$state['started'] . "'
                           AND NOT EXISTS (SELECT 1 FROM page WHERE page.page_style = style.style_id)
                         ORDER BY style_id DESC LIMIT 1");
    if ($id <= 0) {
        $read = pg_ltd_set_design_assets($set['styles']);
        $id = (int)save_system_style(pg_ltd_set_design_row($set, $read['assets'], $read['fonts'], $user['id']));
    }
    if ($id <= 0) {
        $state = pg_ltd_state_line($state, 'failed', lang(array('string' => 'The design "{var:1}" could not be saved.', 'vars' => array($set['name']))));
        $state['skip'] = 'set';
        return $state;
    }
    $layout = (string)($set['settings']['layout_type'] ?? '');
    if ($layout !== '') db("UPDATE style SET layout_type = '" . e($layout) . "' WHERE style_id = '$id' LIMIT 1");
    $state['sets'][$at]['design'] = $id;
    return pg_ltd_state_line($state, 'made', lang(array('string' => 'The design "{var:1}" was made for the set.', 'vars' => array($set['name']))));
}

/**
 * A style of a set moved to the set's design: its frame components made (or
 * the ones made before), then each of its own pages saved to the design
 * through pg_ltd_save_page(), which moves its page_style: a page with no
 * tree gets the tree of the split frame, a page that had one keeps it; the
 * page regions are taken in, a page somebody holds is skipped. Its folder
 * pages follow (pg_classic_style_convert_folder_pages()), then their page
 * regions (pg_ltd_run_page_regions()). The style's body classes go on its
 * pages; the classic style row stays as it is. Each moved page's style is
 * kept in the run's `origins` (pg_ltd_state_origin()) for Back to classic.
 */
function pg_ltd_run_set_pages($state, $row, $user, $set)
{
    $style_id = (int)$row['style_id'];
    $design_id = (int)$set['design'];
    if ($design_id <= 0 || (int)db_value("SELECT style_id FROM style WHERE style_id = '$design_id' AND style_layout = 'visual_designer' LIMIT 1") !== $design_id) {
        $state = pg_ltd_state_line($state, 'failed', lang(array('string' => 'The design "{var:1}" no longer exists.', 'vars' => array($set['name']))));
        $state['skip'] = 'set';
        return $state;
    }
    $open = pg_classic_style_design_open($style_id, $user);
    if ($open['error'] !== '') {
        $state = pg_ltd_state_line($state, 'failed', $open['error']);
        $state['skip'] = 'style';
        return $state;
    }
    foreach ($open['warnings'] as $w) $state = pg_ltd_state_line($state, 'skipped', (string)$w);

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $classes = trim((string)$row['additional_body_classes']);
    $moved = function ($state, $page_id, $name, $from_folder) use ($set, $style_id) {
        $state = pg_ltd_state_origin($state, $page_id, $style_id, $from_folder);
        return pg_ltd_state_line($state, 'made', lang(array('string' => 'The page "{var:1}" moved to the design "{var:2}".', 'vars' => array($name, $set['name']))), 'pages');
    };
    // A page's origin is in the cursor before the page moves: a request that
    // ends after the save leaves the page out of the style's pages, and the
    // step run again would never record it (the page_parts and types steps
    // and Back to classic read it). One recorded for a page that did not
    // move is taken out.
    $unmoved = function ($state, $page_id) {
        unset($state['origins'][(string)(int)$page_id]);
        return $state;
    };
    foreach ($open['pages'] as $page) {
        if (!pg_collab_may_edit_page('', (int)$page['page_id'])) {
            $state = $unmoved($state, (int)$page['page_id']);
            $state = pg_ltd_state_line($state, 'skipped', lang(array('string' => 'Skipped: "{var:1}" is being edited in the Page Design Studio.', 'vars' => array($page['page_name']))));
            continue;
        }
        $state = pg_ltd_state_origin($state, (int)$page['page_id'], $style_id, false);
        pg_ltd_state_write($state);
        $tree = json_decode((string)$page['tree_json'], true);
        $warnings = array();
        if (is_array($tree)) {
            $into = pg_ltd_page_regions_into_tree($page, $tree);
            if ($into['skipped'] !== '') $state = pg_ltd_state_line($state, 'skipped', $into['skipped']);
            if ($into['tree'] !== null) $tree = $into['tree'];
            $warnings = $into['warnings'];
        }
        if (is_array($tree)) $page['tree_json'] = pg_designer_tree_encode(pg_ltd_fold_body_classes($tree, $classes));
        $saved = pg_ltd_save_page($design_id, $page, $user);
        if (!$saved['ok']) {
            $state = $unmoved($state, (int)$page['page_id']);
            $state = pg_ltd_state_line($state, 'failed', $page['page_name'] . ': ' . implode(' ', (array)$saved['errors']));
            continue;
        }
        $state = $moved($state, (int)$page['page_id'], (string)$page['page_name'], false);
        foreach ($warnings as $w) $state = pg_ltd_state_line($state, 'skipped', $page['page_name'] . ': ' . $w);
    }
    $waiting = array();
    foreach (pg_classic_style_folder_pages($style_id) as $p) {
        $waiting[] = (int)$p['page_id'];
        $state = pg_ltd_state_origin($state, (int)$p['page_id'], $style_id, true);
    }
    if ($waiting) pg_ltd_state_write($state);
    $folder = pg_classic_style_convert_folder_pages($style_id, $user, $classes, $design_id);
    foreach (array_diff($waiting, array_map('intval', $folder)) as $page_id) $state = $unmoved($state, $page_id);
    foreach ($folder as $page_id) {
        $state = $moved($state, (int)$page_id, (string)db_value("SELECT page_name FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1"), true);
    }
    $state = pg_ltd_run_page_regions($state, $design_id, $user, $folder);
    return pg_ltd_state_line($state, 'made', lang(array('string' => 'The style\'s pages now use the design "{var:1}"; the style itself stays as it was.', 'vars' => array($set['name']))), 'styles');
}

/**
 * The designs a kept run made: each set's design, then each style that
 * moved alone (it becomes the design itself). Whether each is a design now
 * is the caller's to read.
 *
 * Pure: no query.
 *
 * @param array $run  a pg_ltd_reports() entry
 * @return array  style ids, each once
 */
function pg_ltd_run_designs($run)
{
    $out = array();
    $in_set = array();
    foreach ((array)($run['sets'] ?? array()) as $set) {
        if ((int)($set['design'] ?? 0) > 0) $out[] = (int)$set['design'];
        foreach ((array)($set['styles'] ?? array()) as $id) $in_set[(int)$id] = true;
    }
    foreach ((array)($run['styles'] ?? array()) as $id) {
        if ((int)$id > 0 && !isset($in_set[(int)$id])) $out[] = (int)$id;
    }
    return array_values(array_unique($out));
}
