<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the browser check of an Assistant proposal, on the
 * server's side: the tree the Studio draws in its Preview frame, the result
 * its runner (assets/js/designer_ai_check.js) sends back, kept on the
 * proposal beside the server's own check (steps.browser), the card's line,
 * and the one tool result an assistant reads.
 *
 * The check itself runs in the person's own window; no browser runs on the
 * server. A proposal nobody checked yet (made with no Studio open, over the
 * API) reads "Not tried in a browser" and offers "Check it now".
 *
 * The cleaning of a result and the words of its lines are pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most of each list a kept result holds (the runner's own limits). */
define('PG_DESIGN_AI_BROWSER_KEPT', 40);

/**
 * A result as the runner sent it, cut to what is kept: known kinds only,
 * texts and lists bounded. Null for anything that is not a result. Pure.
 *
 * @param mixed $raw the decoded result
 * @return array|null
 */
function pg_design_ai_browser_clean($raw)
{
    if (!is_array($raw) || ((int) ($raw['v'] ?? 0) !== 1)) {
        return null;
    }

    $text = function ($s, $n) {
        $s = trim(preg_replace('/\s+/u', ' ', is_scalar($s) ? (string) $s : ''));

        return mb_substr($s, 0, $n);
    };
    $list = function ($key, $each, $most = PG_DESIGN_AI_BROWSER_KEPT) use ($raw) {
        $out = array();

        foreach (array_slice(is_array($raw[$key] ?? null) ? array_values($raw[$key]) : array(), 0, $most) as $one) {
            $one = is_array($one) ? $each($one) : null;

            if ($one !== null) {
                $out[] = $one;
            }
        }

        return $out;
    };

    return array(
        'v'       => 1,
        'drawn'   => !empty($raw['drawn']),
        'given'   => !empty($raw['given']),
        'clicks'  => max(0, min(999, (int) ($raw['clicks'] ?? 0))),
        'stopped' => !empty($raw['stopped']),
        'ms'      => max(0, min(600000, (int) ($raw['ms'] ?? 0))),
        'links'   => max(0, min(999, (int) ($raw['links'] ?? 0))),
        'at'      => time(),
        'tries'   => $list('tries', function ($t) use ($text) {
            $kind = (string) ($t['kind'] ?? '');

            return in_array($kind, array('menu', 'tab', 'accordion', 'dialog', 'slider', 'form'), true)
                ? array('kind' => $kind, 'label' => $text($t['label'] ?? '', 60), 'ok' => !empty($t['ok']), 'refused' => !empty($t['refused'])) : null;
        }),
        'steps'   => $list('steps', function ($s) use ($text) {
            $kind = (string) ($s['do'] ?? '');

            return in_array($kind, array('press', 'type', 'wait', 'read', 'seen', 'console'), true)
                ? array('do' => $kind, 'selector' => $text($s['selector'] ?? '', 200), 'ok' => !empty($s['ok']), 'said' => $text($s['said'] ?? '', 200),
                    'ms' => max(0, min(60000, (int) ($s['ms'] ?? 0)))) : null;
        }),
        'rows'    => $list('rows', function ($r) use ($text) {
            $level = (string) ($r['level'] ?? '');

            return in_array($level, array('log', 'info', 'warn', 'error'), true)
                ? array('level' => $level, 'text' => $text($r['text'] ?? '', 300), 'where' => $text($r['where'] ?? '', 120)) : null;
        }, 30),
        'loads'   => $list('loads', function ($l) use ($text) {
            $url = $text($l['url'] ?? '', 300);

            return ($url !== '') ? array('url' => $url, 'status' => max(0, min(999, (int) ($l['status'] ?? 0)))) : null;
        }, 20),
        'wide'    => $list('wide', function ($w) use ($text) {
            $sel = $text($w['sel'] ?? '', 80);

            return ($sel !== '') ? array('sel' => $sel, 'w' => max(0, min(99999, (int) ($w['w'] ?? 0)))) : null;
        }, 6),
    );
}

/**
 * One try or one step of a result in words, and whether it is a thing to
 * look at. Pure but for lang().
 *
 * @param array $one a try (kind) or a step (do)
 * @return array text, ok
 */
function pg_design_ai_browser_line($one)
{
    $label = (string) ($one['label'] ?? '');
    $ok = !empty($one['ok']);
    $l = function ($string, $vars) {
        return lang(array('string' => $string, 'vars' => $vars));
    };

    if (isset($one['kind'])) {
        switch ($one['kind']) {
            case 'menu':
                return array('ok' => $ok, 'text' => $ok ? $l('The menu “{var:1}” opens and closes', array($label)) : $l('The menu “{var:1}” does not open', array($label)));
            case 'tab':
                return array('ok' => $ok, 'text' => $ok ? $l('The tab “{var:1}” shows its pane', array($label)) : $l('The tab “{var:1}” shows nothing', array($label)));
            case 'accordion':
                return array('ok' => $ok, 'text' => $ok ? $l('The section “{var:1}” opens and closes', array($label)) : $l('The section “{var:1}” does not open', array($label)));
            case 'dialog':
                return array('ok' => $ok, 'text' => $ok ? $l('The dialog of “{var:1}” opens and closes', array($label)) : $l('“{var:1}” opens no dialog', array($label)));
            case 'slider':
                return array('ok' => $ok, 'text' => $ok ? $l('The slider’s “{var:1}” moves it', array($label)) : $l('The slider’s “{var:1}” does nothing', array($label)));
            case 'form':
                return array('ok' => true, 'text' => !empty($one['refused']) ? $l('The form refuses an empty “{var:1}”', array($label))
                    : $l('The form “{var:1}” can be sent empty; it was not sent', array($label)));
        }

        return array('ok' => $ok, 'text' => $label);
    }

    $sel = (string) ($one['selector'] ?? '');
    $said = (string) ($one['said'] ?? '');

    if (!$ok) {
        $secs = max(1, (int) round(((int) ($one['ms'] ?? 0)) / 1000));

        return array('ok' => false, 'text' => ($said === 'not seen') ? $l('“{var:1}” is not seen within {var:2} s', array($sel, $secs))
            : $l('No element “{var:1}” within {var:2} s', array($sel, $secs)));
    }

    switch ($one['do'] ?? '') {
        case 'press':
            return array('ok' => true, 'text' => $l('Pressed “{var:1}”', array($sel)));
        case 'type':
            return array('ok' => true, 'text' => $l('Typed into “{var:1}”', array($sel)));
        case 'wait':
            return array('ok' => true, 'text' => ($sel === '') ? lang('Waited') : $l('“{var:1}” appeared', array($sel)));
        case 'read':
            return array('ok' => true, 'text' => $l('Read “{var:1}”: {var:2}', array($sel, $said)));
        case 'seen':
            return array('ok' => true, 'text' => $l('“{var:1}” is seen', array($sel)));
        case 'console':
            return array('ok' => true, 'text' => $l('{var:1} rows in the Console', array((int) $said)));
    }

    return array('ok' => $ok, 'text' => $sel);
}

/**
 * What a result found to look at, in words: the failed tries and steps,
 * then the Console's errors, the files that did not load, what is wider
 * than a phone and a run cut off by its time. Pure but for lang().
 *
 * @param array $b pg_design_ai_browser_clean()
 * @return string[]
 */
function pg_design_ai_browser_problems($b)
{
    if (empty($b['drawn'])) {
        return array(lang('The page could not be drawn in the browser.'));
    }

    $out = array();

    foreach (array_merge((array) ($b['tries'] ?? array()), (array) ($b['steps'] ?? array())) as $one) {
        $line = pg_design_ai_browser_line($one);

        if (!$line['ok']) {
            $out[] = $line['text'];
        }
    }

    $errors = array_values(array_filter((array) ($b['rows'] ?? array()), function ($r) {
        return ($r['level'] ?? '') === 'error';
    }));

    if ($errors) {
        $first = $errors[0]['text'] . (($errors[0]['where'] ?? '') !== '' ? ' (' . $errors[0]['where'] . ')' : '');
        $out[] = (count($errors) === 1) ? lang(array('string' => 'An error in the Console: {var:1}', 'vars' => array($first)))
            : lang(array('string' => '{var:1} errors in the Console, the first: {var:2}', 'vars' => array(count($errors), $first)));
    }

    if (!empty($b['loads'])) {
        $out[] = lang(array('string' => 'A file did not load: {var:1}', 'vars' => array(basename(parse_url($b['loads'][0]['url'], PHP_URL_PATH) ?: $b['loads'][0]['url']))))
            . ((count($b['loads']) > 1) ? ' · ' . lang(array('string' => '{var:1} more', 'vars' => array(count($b['loads']) - 1))) : '');
    }

    if (!empty($b['wide'])) {
        $out[] = lang(array('string' => 'Wider than the phone screen: {var:1}', 'vars' => array(implode(', ', array_map(function ($w) {
            return $w['sel'];
        }, $b['wide'])))));
    }

    if (!empty($b['stopped'])) {
        $out[] = lang('The check stopped at its time limit of 60 seconds.');
    }

    return $out;
}

/**
 * The card's line (boards B3, C4): green with the clicks and no problem,
 * amber with what to look at, amber "Not tried in a browser" on an open
 * proposal for a page nobody checked yet. Null where nothing is said: a
 * shared component's proposal, a closed one never checked. Pure but for
 * lang().
 *
 * @param array|null $b      pg_design_ai_browser_clean(), null when none
 * @param string     $status the proposal's status
 * @param bool       $page   the proposal is for a page (not a component)
 * @return array|null tone (ok | warn), line, problems, tried
 */
function pg_design_ai_browser_present($b, $status, $page)
{
    if (!is_array($b)) {
        return ($page && ($status === 'pending')) ? array('tone' => 'warn', 'line' => lang('Not tried in a browser'), 'problems' => array(), 'tried' => false) : null;
    }

    $problems = pg_design_ai_browser_problems($b);
    $clicks = (int) ($b['clicks'] ?? 0);

    if (!$problems) {
        return array('tone' => 'ok', 'tried' => true, 'problems' => array(),
            'line' => ($clicks > 0) ? lang(array('string' => 'Checked in the browser · {var:1} clicks, no errors', 'vars' => array($clicks))) : lang('Checked in the browser · no errors'));
    }

    return array('tone' => 'warn', 'tried' => true, 'problems' => array_slice($problems, 0, 6),
        'line' => (count($problems) === 1) ? lang('Checked in the browser · 1 thing to look at')
            : lang(array('string' => 'Checked in the browser · {var:1} things to look at', 'vars' => array(count($problems)))));
}

/**
 * The result as one tool result an assistant reads (the API's proposal
 * answers it as browser): what was tried, in words, and the Console's rows
 * as the page wrote them. Null when the proposal was never checked. Pure
 * but for lang().
 *
 * @param array|null $b
 * @return array|null
 */
function pg_design_ai_browser_tool($b)
{
    if (!is_array($b)) {
        return null;
    }

    $tried = array();

    foreach (array_merge((array) ($b['tries'] ?? array()), (array) ($b['steps'] ?? array())) as $one) {
        $line = pg_design_ai_browser_line($one);
        $tried[] = ($line['ok'] ? 'ok: ' : 'FAILED: ') . $line['text'];
    }

    return array(
        'drawn'    => !empty($b['drawn']),
        'clicks'   => (int) ($b['clicks'] ?? 0),
        'problems' => pg_design_ai_browser_problems($b),
        'tried'    => $tried,
        'console'  => array_values((array) ($b['rows'] ?? array())),
        'failed_loads' => array_values((array) ($b['loads'] ?? array())),
        'wider_than_phone' => array_values((array) ($b['wide'] ?? array())),
        'checked_at' => (int) ($b['at'] ?? 0),
    );
}

/**
 * An open proposal for a page that the Studio is to draw: the tree its
 * operations leave, built on the tab's tree, nothing written.
 *
 * @param array  $user
 * @param int    $id
 * @param string $tree_json the tab's tree
 * @return array ok, error, tree
 */
function pg_design_ai_browser_tree($user, $id, $tree_json)
{
    $row = pg_design_ai_user_may($user) ? pg_design_ai_proposal($id) : null;

    if (!$row || ($row['status'] !== 'pending') || (pg_design_ai_proposal_component_id($row) > 0)) {
        return array('ok' => false, 'error' => lang('This proposal cannot be checked in the browser.'), 'tree' => null);
    }

    $tree = pg_design_ai_tree((string) $tree_json);
    $result = $tree ? pg_design_ai_apply_ops($tree, pg_design_ai_ops_kept($row, pg_design_ai_ops_in($row['ops']), $tree)) : array('ok' => false);

    if (empty($result['ok'])) {
        return array('ok' => false, 'error' => lang('The proposal no longer fits the page as it is now; ask again.'), 'tree' => null);
    }

    return array('ok' => true, 'error' => '', 'tree' => $result['tree']);
}

/**
 * Keeps a runner's result on an open proposal (steps.browser): a later
 * check replaces an earlier one.
 *
 * @param array  $user
 * @param int    $id
 * @param string $result_json
 * @return array ok, error, proposal (pg_design_ai_proposal_present())
 */
function pg_design_ai_browser_save($user, $id, $result_json)
{
    $row = pg_design_ai_user_may($user) ? pg_design_ai_proposal($id) : null;
    $b = pg_design_ai_browser_clean(json_decode((string) $result_json, true));

    if (!$row || ($row['status'] !== 'pending') || !$b) {
        return array('ok' => false, 'error' => lang('This proposal cannot be checked in the browser.'), 'proposal' => null);
    }

    pg_design_ai_browser_write($row, $b);

    return array('ok' => true, 'error' => '', 'proposal' => pg_design_ai_proposal_present(pg_design_ai_proposal($id)));
}

/**
 * Writes a result on an open proposal's row (steps.browser).
 *
 * @param array $row design_proposals
 * @param array $b   pg_design_ai_browser_clean()
 */
function pg_design_ai_browser_write($row, $b)
{
    $steps = json_decode((string) $row['steps'], true);
    $steps = is_array($steps) ? $steps : array();
    $steps['browser'] = $b;

    db("UPDATE design_proposals SET steps = '" . e(json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE id = '" . (int) $row['id'] . "' AND status = 'pending'");
}
