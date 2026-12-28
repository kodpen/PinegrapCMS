<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The look an assistant takes at the pages it changes: the page as its
 * proposals leave it is checked for classes and CSS that draw nothing or
 * lose to Bootstrap's own (ws_design_look_css()) and for links, files and
 * components left unfinished (pg_design_ai_check()), and mended in the
 * rounds a request has (ai_look_rounds.php). Pinegrap AI and a model
 * assistant are looked after at their answer, and sooner with check_design;
 * Claude with each proposal it sends for a request.
 *
 * A fault as the rounds keep it: kind (the check's code; bare, orphan or
 * clash for the CSS; browser for what the Studio's check found,
 * design_look_browser.php), scene (the page's id), layer (the element's id) and
 * words (the address, the file, the class). Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');

/** What an answer has to say of faults that stay. */
if (!defined('WS_DESIGN_LOOK_SAY')) {
    define('WS_DESIGN_LOOK_SAY', ' Say in the answer, in the person\'s words, what of it is left; never that all is well while something is.');
}

/** What the pages of one request are, looked at together. */
if (!defined('WS_DESIGN_LOOK_THING')) {
    define('WS_DESIGN_LOOK_THING', 'pages:0');
}

/* ---------------------------------------------------------------------------
   The checks
   ------------------------------------------------------------------------ */

/**
 * What a page's change leaves looking other than meant: made-up classes no
 * CSS defines, CSS for classes nothing has, Bootstrap utility classes that
 * win over the page CSS. What the page had before the change is not told.
 *
 * @param int    $page_id
 * @param array  $before    the page's tree
 * @param array  $after     the tree with the change made
 * @param array  $ops
 * @param string $framework
 * @return array texts (for the model, in English), faults
 */
function ws_design_look_css($page_id, $before, $after, $ops, $framework)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $bare = pg_design_ai_bare_classes($ops, $after, $framework);
    $orphans = array_values(array_diff(pg_design_ai_orphan_classes($after, $framework), pg_design_ai_orphan_classes($before, $framework)));
    $clashes = array_values(array_diff(pg_design_ai_clashes($after), pg_design_ai_clashes($before)));
    $out = array('texts' => array(), 'faults' => array());

    if ($bare) {
        $out['texts'][] = 'page ' . (int) $page_id . ': these classes are neither Bootstrap classes nor defined in the page CSS, so they draw nothing: ' . implode(', ', array_slice($bare, 0, 12)) . '. Define them with page_css.';
    }

    if ($orphans) {
        $out['texts'][] = 'page ' . (int) $page_id . ': the page CSS styles classes no element has, so those rules draw nothing: ' . implode(', ', array_slice($orphans, 0, 12)) . '. Put them on elements with page_set add_classes, or style classes the page has.';
    }

    if ($clashes) {
        $out['texts'][] = 'page ' . (int) $page_id . ': Bootstrap utility classes are declared with !important and win over the page CSS (' . implode('; ', $clashes) . '). Take them off with page_set remove_classes, or add !important to those page_css rules.';
    }

    foreach (array('bare' => $bare, 'orphan' => $orphans, 'clash' => $clashes) as $kind => $names) {
        foreach ($names as $name) {
            $out['faults'][] = array('kind' => $kind, 'scene' => (int) $page_id, 'layer' => '', 'words' => (string) $name);
        }
    }

    return $out;
}

/**
 * The checks of the pages a request changes, each as its operations leave
 * it. A shared component is checked on the pages that place it.
 *
 * @param array   $row   the request
 * @param array[] $items page_id, component_id, ops
 * @return array css (texts), check (texts), faults, pages (how many were checked)
 */
function ws_design_look_check($row, $items)
{
    $out = array('css' => array(), 'check' => array(), 'faults' => array(), 'pages' => 0);

    foreach ((array) $items as $item) {
        if ((int) ($item['component_id'] ?? 0) > 0) {
            continue;
        }

        $page = pg_design_ai_page((int) ($item['page_id'] ?? 0));
        $tree = $page ? pg_design_ai_base_tree($row, $page) : null;
        $result = $tree ? pg_design_ai_apply_ops($tree, (array) $item['ops']) : null;

        if (!$result || !$result['ok']) {
            continue;
        }

        $id = (int) $page['page_id'];
        $css = ws_design_look_css($id, $tree, $result['tree'], (array) $item['ops'], $page['framework']);
        $check = pg_design_ai_check($tree, pg_design_ai_photo_filled_tree($result['tree'], $result['place']), $id);
        $brief = pg_design_ai_check_brief($check);
        $out['pages']++;
        $out['css'] = array_merge($out['css'], $css['texts']);
        $out['faults'] = array_merge($out['faults'], $css['faults'], ws_design_look_problems($id, $check));

        if ($brief !== '') {
            $out['check'][] = 'page ' . $id . ': ' . $brief . '.';
        }
    }

    return $out;
}

/**
 * The problems of pg_design_ai_check() as faults. Pure.
 *
 * @param int   $page_id
 * @param array $check
 * @return array[]
 */
function ws_design_look_problems($page_id, $check)
{
    return array_map(function ($one) use ($page_id) {
        return array('kind' => (string) $one['code'], 'scene' => (int) $page_id, 'layer' => (string) $one['node'], 'words' => (string) $one['value']);
    }, array_values((array) ($check['problems'] ?? array())));
}

/* ---------------------------------------------------------------------------
   The look
   ------------------------------------------------------------------------ */

/**
 * A look at the pages a conversation changes: the checks of now, and a take
 * of the rounds when the pages changed since the last look. Null when it
 * changed no page that can be checked.
 *
 * @param array $row   ws_ai_requests
 * @param array $state by reference: proposals.pages; look_turns, looked
 * @param bool  $again looked at though nothing changed since the last look
 * @return array|null css, check, new (this is a new look), look (its last)
 */
function ws_design_look($row, &$state, $again)
{
    $items = (array) ($state['proposals']['pages'] ?? array());
    $version = array_sum(array_map(function ($item) {
        return count((array) ($item['ops'] ?? array()));
    }, $items));
    $looks = ws_talk_work_file((int) $row['id'])['looks'] ?? null;
    $known = $looks['things'][WS_DESIGN_LOOK_THING] ?? null;
    $new = !is_array($known) || ((int) $known['version'] !== $version);
    $found = ($new || $again) ? ws_design_look_check($row, $items) : null;

    if (!$found || ($found['pages'] === 0)) {
        return null;
    }

    return array(
        'css'   => $found['css'],
        'check' => $found['check'],
        'new'   => $new,
        'look'  => $new ? ws_look_take($row, $state, WS_DESIGN_LOOK_THING, 'page', $version, $found['faults'], false)
            : array('mend' => false, 'over' => ((int) ($looks['rounds'] ?? 0) >= WS_LOOK_ROUNDS), 'found' => (array) $known['found']),
    );
}

/**
 * The tool check_design: the pages as the request's changes leave them, or
 * the request's own page as it is when it changed none
 * (design_look_unchanged.php).
 *
 * @param array $row
 * @param array $state by reference
 * @return array look, faults, mend, looked (2: asked for, so a clean one is
 *               told on the work list too); error
 */
function ws_design_look_asked($row, &$state)
{
    if (empty($state['proposals']['pages'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look_unchanged.php');

        return ws_design_unchanged_asked($row, $state);
    }

    $look = ws_design_look($row, $state, true);

    if (!$look) {
        return array('look' => 'A shared component is checked on the pages that place it, not on its own: there is nothing to check here.');
    }

    if ($look['new']) {
        $state['looked'] = 1;
    }

    // The browser's own check with it, where the Studio is open on the page.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look_browser.php');

    return ws_design_browser_asked($row, $state, ws_design_look_told($look));
}

/**
 * What the assistant is told of a look it asked for. Pure.
 *
 * @param array $look ws_design_look()
 * @return array look, faults, mend, looked
 */
function ws_design_look_told($look)
{
    $faults = array_merge($look['css'], $look['check']);
    $told = 'The check found nothing to mend.';

    if ($faults && $look['look']['mend']) {
        $told = 'The check found what "faults" lists. Mend it now with the page tools; what is meant to stay (an address the site gets later) stays, and is shown on the proposal for the person to see.';
    } elseif ($faults && $look['look']['over']) {
        $told = 'Both rounds of looking and mending are used up: change the pages no further on your own, and answer. The proposal shows the person what "faults" says is left.';
    } elseif ($faults) {
        $told = 'Nothing changed since the last look; "faults" is what it found. What is meant to stay stays, and is shown on the proposal for the person to see.';
    }

    return array('look' => $told . ($faults ? WS_DESIGN_LOOK_SAY : ''))
        + ($faults ? array('faults' => $faults) : array())
        + ((!empty($look['look']['mend'])) ? array('mend' => true) : array())
        + ($look['new'] ? array('looked' => 2) : array());
}

/**
 * The look an answer waits for: the pages it proposes are checked once more
 * when they changed since the last look, and the answer goes back while
 * there is a round left to mend what is found. With none left it goes back
 * once for its words, which may say that all is well.
 *
 * @param array $row
 * @param array $state by reference: left_told
 * @param bool  $room  a turn is left for new words
 * @return string what the answer is sent back with, '' to let it go
 */
function ws_design_look_answer($row, &$state, $room = true)
{
    $look = ws_design_look($row, $state, false);

    if (!$look) {
        return '';
    }

    // The list draws what was mended and what is left (ai_look_rounds.php).
    pg_design_ai_work_tool($row, 'check_design', array(), array('looked' => 1));
    ws_talk_work_tool($row, 'check_design', array(), array('looked' => 1));

    if ($look['look']['mend']) {
        return ws_design_look_back($look);
    }

    if (!$room || !empty($state['left_told'])) {
        return '';
    }

    $left = ws_design_look_left_back($look);
    $state += ($left !== '') ? array('left_told' => 1) : array();

    return $left;
}

/**
 * What an answer is sent back with. Pure.
 *
 * @param array $look css, check
 * @return string
 */
function ws_design_look_back($look)
{
    $out = array();

    if ($look['css']) {
        $out[] = 'The page would not look as you mean yet. ' . implode(' ', $look['css']) . ' Fix it with the page tools.';
    }

    if ($look['check']) {
        $out[] = 'The server checked the page as the proposal leaves it and found: ' . implode(' ', $look['check']) . ' Fix what should be fixed with the page tools; what is meant to stay (an address the site gets later) stays, and is shown on the proposal for the person to see.';
    }

    return $out ? implode(' ', $out) . ' Then call answer again with new words on what the proposal now does.' . WS_DESIGN_LOOK_SAY : '';
}

/**
 * What an answer is sent back with for its words alone: no round is left and
 * the page keeps faults. Pure.
 *
 * @param array $look css, check
 * @return string '' when nothing is left
 */
function ws_design_look_left_back($look)
{
    $faults = array_merge($look['css'], $look['check']);

    return $faults ? 'Both rounds of looking and mending are used up, and this is left on the page: ' . implode(' ', $faults) . ' Change the pages no further; call answer again.' . WS_DESIGN_LOOK_SAY : '';
}

/* ---------------------------------------------------------------------------
   Claude
   ------------------------------------------------------------------------ */

/**
 * The look at a proposal Claude sent for a request. A page is a thing of its
 * own here: Claude sends one proposal a page, and the next page's is no mend
 * of this one.
 *
 * @param array   $row     the request
 * @param int     $id      the proposal, its version
 * @param int     $page_id
 * @param array[] $ops
 * @return array look (text), warnings (texts), mend
 */
function ws_design_look_claude($row, $id, $page_id, $ops)
{
    $found = ws_design_look_check($row, array(array('page_id' => (int) $page_id, 'ops' => $ops)));
    $state = array();
    $look = ws_look_take($row, $state, 'pages:' . (int) $page_id, 'page', (int) $id, $found['faults'], false);
    pg_design_ai_work_tool($row, 'check_design', array('page_id' => (int) $page_id), array('looked' => 1));
    ws_talk_work_tool($row, 'check_design', array(), array('looked' => 1));

    return ws_design_look_claude_told($found, $look, (int) $id);
}

/**
 * What Claude is told of it: this route's names for the page tools. Pure.
 *
 * @param array $found css, check
 * @param array $look  ws_look_take()
 * @param int   $id    the proposal
 * @return array look, warnings, mend
 */
function ws_design_look_claude_told($found, $look, $id)
{
    $faults = array_map(function ($text) {
        return strtr($text, array('with page_set add_classes' => 'with update add_classes', 'with page_set remove_classes' => 'with update remove_classes', 'with page_css' => 'with the css_add operation', 'page_css rules' => 'css rules'));
    }, array_merge($found['css'], $found['check']));
    $told = 'The check found nothing to mend.';

    if ($faults && $look['mend']) {
        $told = 'The check found what "warnings" lists. Mend it now: send the page\'s whole list of operations again with "replaces": ' . (int) $id . ', which takes this proposal\'s place. What is meant to stay (an address the site gets later) stays, and is shown on the proposal for the person to see.';
    } elseif ($faults) {
        $told = 'Both rounds of looking and mending are used up: send no other proposal on your own, and say in your answer, in the person\'s words, what "warnings" says is left.';
    }

    return array('look' => $told, 'warnings' => $faults, 'mend' => $faults && $look['mend']);
}

/* ---------------------------------------------------------------------------
   For a person
   ------------------------------------------------------------------------ */

/**
 * Faults in a person's words, a sentence each. Pure but for lang().
 *
 * @param array[] $faults
 * @return string[]
 */
function ws_design_look_lines($faults)
{
    return array_map(function ($fault) {
        $words = (string) ($fault['words'] ?? '');

        switch ($fault['kind'] ?? '') {
            case 'bare':
                return lang(array('string' => 'The class “{var:1}” has no style.', 'vars' => array($words)));
            case 'orphan':
                return lang(array('string' => 'The CSS of “{var:1}” styles nothing on the page.', 'vars' => array($words)));
            case 'clash':
                return lang(array('string' => 'A Bootstrap class wins over the page\'s CSS: {var:1}.', 'vars' => array($words)));
            case 'browser':
                return rtrim($words, '.') . '.';
        }

        return pg_design_ai_check_problem_text(array('code' => (string) ($fault['kind'] ?? ''), 'value' => $words)) . '.';
    }, array_values((array) $faults));
}
