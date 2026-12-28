<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Removed keeper" on the Site keeper's screen: what a removed
 * keeper leaves for 30 days (its duties, its permission's history, its
 * notebook and its runs), the file of it, and its notebook for the keeper
 * after it. What it draws is read by site_keeper_removed.php, for
 * administrators alone, as a card's fold opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_removed.php');

/** The runs a card draws at once. */
define('WS_KEEPER_LEFT_RUNS', 20);

/**
 * The card under the screen: a fold for each keeper removed in the last 30
 * days. Pure but for lang().
 *
 * @param array[] $heads ws_keeper_removed_list()
 * @return string HTML, '' for none
 */
function ws_keeper_left_html($heads)
{
    $folds = '';

    foreach ($heads as $head) {
        $folds .= '<details class="pg-sub-fold" data-ws-keeper-left-one="' . (int) $head['id'] . '"><summary class="pg-sub-fold-head"><span class="pg-sub-fold-name">' . h(lang(array('string' => 'Removed on {var:1}', 'vars' => pg_short_time_text($head['removed_at'])))) . '</span>'
            . '<span class="pg-sub-fold-state">' . h($head['removed_by']) . '</span><i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>'
            . '<div class="pg-sub-fold-body" data-ws-keeper-left-body aria-live="polite"><p class="pg-text-2 mb-0">' . h(lang('Loading…')) . '</p></div></details>';
    }

    return ($folds === '') ? '' : '<div class="ws-keeper-left" data-ws-keeper-left data-lost="' . h(lang('The connection was lost. Try again.')) . '"><section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-left"><div><h2 class="pg-title-section mb-0" id="ws-keeper-left">' . h(lang('Removed keeper')) . '</h2>'
        . '<p class="pg-text-2 mb-0 mt-1">' . h(lang('What it left can be read for 30 days after it was removed. Then it is deleted; the changes it made stay.')) . '</p></div>'
        . '<div role="status" data-ws-keeper-left-says></div><div class="ws-keeper-allow ws-keeper-kept">' . $folds . '</div></section></div>';
}

/**
 * The runs of a removed keeper, and "Older runs" while there may be more.
 * Pure but for lang().
 *
 * @param array[] $runs ws_keeper_removed_runs()
 * @return string HTML
 */
function ws_keeper_left_runs_html($runs)
{
    $html = '';

    foreach ($runs as $run) {
        $body = '<p class="pg-text-2 mb-0">' . h(implode(' · ', array_map(function ($figure) {
            return $figure['value'] . ' ' . $figure['label'];
        }, $run['figures']))) . '</p>';

        if ($run['lines']) {
            $body .= '<ul class="ws-keeper-note-list">' . implode('', array_map(function ($line) {
                return '<li class="ws-keeper-note-row"><div class="ws-keeper-note-text">' . h($line['text']) . '<div class="pg-text-meta">' . h(pg_short_time_text($line['at'], 'date_and_seconds')) . '</div></div></li>';
            }, $run['lines'])) . '</ul>';
        }

        $html .= pg_sub_fold($run['duty'], implode(' · ', array_filter(array(pg_short_time_text($run['at']), $run['outcome'], $run['trial'] ? lang('Trial run') : ''), 'strlen')), $body);
    }

    return $html . ((count($runs) >= WS_KEEPER_LEFT_RUNS) ? '<div data-ws-keeper-left-older><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-left-runs="' . (int) $runs[count($runs) - 1]['id'] . '">' . h(lang('Older runs')) . '</button></div>' : '');
}

/**
 * What one removed keeper left. Pure but for lang().
 *
 * @param array   $left  ws_keeper_removed()
 * @param array[] $runs  ws_keeper_removed_runs(), the newest
 * @param bool    $offer the keeper after it can take its notebook
 * @return string HTML
 */
function ws_keeper_left_one_html($left, $runs, $offer)
{
    $fact = function ($name, $at, $who) {
        return ($at > 0) ? '<div class="ws-keeper-fact"><dt>' . h($name) . '</dt><dd>' . h(pg_short_time_text($at) . (($who !== '') ? ' · ' . $who : '')) . '</dd></div>' : '';
    };
    $none = '<p class="pg-text-2 mb-0">' . h(lang('None')) . '</p>';
    $duties = '';
    $history = '';
    $pages = '';
    $lines = 0;

    foreach ($left['duties'] as $duty) {
        $duties .= '<li><strong class="pg-list-row-title">' . h($duty['name']) . '</strong><div class="pg-text-2">' . nl2br(h($duty['text'])) . '</div>'
            . ($duty['rights'] ? '<ul class="mb-0 ps-5 pg-text-2"><li>' . implode('</li><li>', array_map('h', $duty['rights'])) . '</li></ul>' : '') . '</li>';
    }

    foreach ($left['history'] as $entry) {
        $items = '';

        foreach ($entry['lines'] as $line) {
            $went = $line['side'] === 'went';
            // Its sentence tells what came; what went is said as gone.
            $text = !$went ? $line['text'] : (($line['code'] === 'duty') ? lang('A duty was taken away') : lang(array('string' => 'Taken away: {var:1}', 'vars' => $line['text'])));
            $items .= '<li class="pg-effect ' . ($went ? 'pg-effect-go' : 'pg-effect-info') . '"><i class="bi ' . ($went ? 'bi-dash-circle-fill' : 'bi-plus-circle-fill') . '" aria-hidden="true"></i><div>' . h($text) . (($line['duty'] !== '') ? '<span class="pg-effect-line">' . h($line['duty']) . '</span>' : '') . '</div></li>';
        }

        $history .= '<li><div class="pg-text-meta">' . h(implode(' · ', array_filter(array(pg_short_time_text($entry['at']), $entry['by'], ($entry['code'] === 'allowed') ? lang('Permission given') : lang('Rights taken away')), 'strlen'))) . '</div>'
            . (($items !== '') ? '<ul class="pg-card-inner pg-effects">' . $items . '</ul>' : '') . '</li>';
    }

    foreach ($left['pages'] as $page) {
        $lines += count($page['lines']);
        $pages .= '<div><div class="pg-group-label mb-3">' . h($page['name']) . '</div><ul class="ws-keeper-note-list">' . implode('', array_map(function ($line) {
            return '<li class="ws-keeper-note-row"><div class="ws-keeper-note-text">' . h($line['text']) . '<div class="pg-text-meta">' . h(pg_short_time_text($line['at'], 'date')) . '</div>'
                . ($line['outside'] ? '<div class="pg-text-meta"><i class="bi bi-chat-left-quote" aria-hidden="true"></i> ' . h(lang('Written after reading words from outside your team')) . '</div>' : '') . '</div></li>';
        }, $page['lines'])) . '</ul></div>';
    }

    $pages = $left['notebook_taken'] ? '<p class="pg-text-2 mb-0">' . h(lang('The notebook was kept for the new Site keeper.')) . '</p>' : $pages;

    return '<dl class="ws-keeper-facts"><div class="ws-keeper-fact"><dt>' . h(lang('Assistant')) . '</dt><dd>' . h($left['assistant']) . '</dd></div>'
        . $fact(lang('Set up on'), $left['created_at'], $left['created_by']) . $fact(lang('Allowed on'), $left['allowed_at'], $left['allowed_by']) . $fact(lang('Removed on'), $left['removed_at'], $left['removed_by']) . $fact(lang('Kept until'), $left['until'], '') . '</dl>'
        . '<div class="ws-keeper-allow ws-keeper-kept">'
        . pg_sub_fold(lang('Duties'), (string) count($left['duties']), ($duties !== '') ? '<ul class="ws-keeper-history">' . $duties . '</ul>' : $none)
        . pg_sub_fold(lang('History'), (string) count($left['history']), ($history !== '') ? '<ol class="ws-keeper-history">' . $history . '</ol>' : $none)
        . pg_sub_fold(lang('Notebook'), $left['notebook_taken'] ? '' : (string) $lines, ($pages !== '') ? '<div class="ws-keeper-allow">' . $pages . '</div>' : $none)
        . pg_sub_fold(lang('Run log'), (string) $left['runs'], '<div class="ws-keeper-allow ws-keeper-kept" data-ws-keeper-left-list>' . ($runs ? ws_keeper_left_runs_html($runs) : $none) . '</div>') . '</div>'
        . ($offer ? '<div><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-left-do="ws_site_keeper_left_keep" aria-describedby="ws-keeper-left-keep"><i class="bi bi-journal-arrow-up" aria-hidden="true"></i>' . h(lang('Keep the notebook')) . '</button>'
            . '<p class="pg-field-help mb-0 mt-1" id="ws-keeper-left-keep">' . h(lang('These lines become the new keeper\'s: each duty you took over reads its page from its next run on. The page of a duty you did not take over is cleaned away within a week.')) . '</p></div>' : '')
        . '<div><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-left-do="ws_site_keeper_left_file" aria-describedby="ws-keeper-left-file-' . (int) $left['id'] . '"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Download')) . '</button>'
        . '<p class="pg-field-help mb-0 mt-1" id="ws-keeper-left-file-' . (int) $left['id'] . '">' . h(lang('A text file. It leaves out the report addresses, the notebook\'s lines written after reading words from outside, and what was written of single records.')) . '</p></div>';
}

/**
 * The acts of the card: one keeper as its fold opens, more of its runs, the
 * file, its notebook for the keeper after it.
 *
 * @param string $action
 * @param array  $viewer
 * @param array  $request key (the removed keeper), before (a run)
 * @param int    $now
 * @return array ws_action_ok() with html, with name and text of the file, or with url; or ws_action_error()
 */
function ws_keeper_left_action($action, $viewer, $request, $now)
{
    $number = function ($name) use ($request) {
        return is_scalar($request[$name] ?? null) ? (int) $request[$name] : 0;
    };
    $gone = lang('What this keeper left is no longer there.');

    switch ($action) {
        case 'ws_site_keeper_left_runs':
            $runs = ws_keeper_removed_runs($viewer, $number('key'), $now, $number('before'), WS_KEEPER_LEFT_RUNS);

            return ($runs === null) ? ws_action_error($gone) : ws_action_ok(array('html' => ws_keeper_left_runs_html($runs)));

        case 'ws_site_keeper_left_file':
            $file = ws_keeper_removed_file($viewer, $number('key'), $now);

            return $file ? ws_action_ok($file) : ws_action_error($gone);

        case 'ws_site_keeper_left_keep':
            // It takes the notebook of the one removed last.
            $done = ((ws_keeper_removed_list($viewer, $now)[0]['id'] ?? 0) === $number('key')) ? ws_keeper_notebook_keep($viewer, $now) : array('ok' => false, 'error' => $gone);

            return $done['ok'] ? ws_action_ok(array('url' => 'site_keeper.php')) : ws_action_error($done['error']);
    }

    $left = ws_keeper_removed($viewer, $number('key'), $now);

    if (!$left) {
        return ws_action_error($gone);
    }

    $offer = $left['pages'] && !$left['notebook_taken'] && !empty(ws_site_keeper()['living']) && ((ws_keeper_removed_list($viewer, $now)[0]['id'] ?? 0) === $left['id']);

    return ws_action_ok(array('html' => ws_keeper_left_one_html($left, (array) ws_keeper_removed_runs($viewer, $left['id'], $now, 0, WS_KEEPER_LEFT_RUNS), $offer)));
}
