<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the upkeep of the Site keeper's notebook
 * (site_keeper_notebook.php), which every keeper has and no permission
 * names: once a week from the hourly job, and of one page as soon as it is
 * nearly full. The site does it from what it knows of the lines, not an
 * assistant: a line with an order in it takes nothing out here, and no words
 * of one duty's page come into another's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

/** The row of config_text that keeps when the pages were last cleaned. */
define('WS_KEEPER_UPKEEP_ROW', 'ws_site_keeper_upkeep');

/** The seconds between two cleanings of every page. */
define('WS_KEEPER_UPKEEP_EVERY', 7 * 86400);

/**
 * Which lines of one page go, and why. A lesson and a line a person put back
 * or corrected stay; how far a run looked and a decision stay when their record closes. Pure.
 *
 * @param array[] $lines  the oldest first
 * @param array   $states record (kind:id) => open | closed | gone
 * @return array why (repeat | replaced | closed | gone) => ids
 */
function ws_keeper_upkeep_of($lines, $states)
{
    $out = array('repeat' => array(), 'replaced' => array(), 'closed' => array(), 'gone' => array());
    $texts = array();
    $matters = array();
    $way = false;

    // The mark of words from outside outlives a repeat without it.
    $order = array_reverse(array_values((array) $lines));
    usort($order, function ($a, $b) {
        return ((int) $b['outside'] - (int) $a['outside']) ?: ($b['id'] - $a['id']);
    });

    foreach ($order as $line) {
        $text = $line['about'] . '|' . $line['record'] . '|' . ws_memory_record_fold($line['text']);

        if (($line['kind'] === 'lesson') || (isset($texts[$text]) && ($line['back'] || $line['person']))) {
            continue;
        }

        if (isset($texts[$text])) {
            $out['repeat'][$line['id']] = $line['id'];
        }

        $texts[$text] = true;
    }

    foreach (array_reverse(array_values((array) $lines)) as $line) {
        $matter = $line['kind'] . '|' . $line['about'];
        $state = ($line['record'] !== '') ? ($states[$line['record']] ?? 'open') : 'open';

        if (($line['kind'] === 'lesson') || isset($out['repeat'][$line['id']])) {
            continue;
        }

        if ($line['back'] || $line['person']) {
            // Stays, and an older one on its matter goes.
        } elseif ((($line['kind'] === 'way') && $way) || (($line['about'] !== '') && isset($matters[$matter]))) {
            $out['replaced'][] = $line['id'];
        } elseif (($state === 'closed') && ($line['kind'] === 'waits')) {
            $out['closed'][] = $line['id'];
        } elseif (($state === 'gone') && ($line['kind'] !== 'seen')) {
            $out['gone'][] = $line['id'];
        }

        $matters[$matter] = true;
        $way = $way || ($line['kind'] === 'way');
    }

    $out['repeat'] = array_values($out['repeat']);

    return $out;
}

/**
 * How the records lines name stand now, as the keeper reads them.
 *
 * @param array   $actor ws_site_keeper_viewer()
 * @param array[] $lines
 * @return array record (kind:id) => open | closed | gone
 */
function ws_keeper_upkeep_states($actor, $lines)
{
    $out = array();
    $ids = array('order' => array(), 'task' => array());

    foreach (array_unique(array_filter(array_column($lines, 'record'), 'strlen')) as $record) {
        $part = explode(':', $record);
        $out[$record] = (ws_assist_record_ref($actor, $part[0], (int) ($part[1] ?? 0)) !== null) ? 'open' : 'gone';

        if (isset($ids[$part[0]]) && ($out[$record] === 'open')) {
            $ids[$part[0]][] = (int) $part[1];
        }
    }

    foreach (array('order' => array('orders', "'cancelled'"), 'task' => array('ws_tasks', "'done', 'cancelled'")) as $type => $of) {
        foreach ($ids[$type] ? (array) db_values("SELECT id FROM " . $of[0] . " WHERE id IN (" . implode(',', $ids[$type]) . ") AND status IN (" . $of[1] . ")") : array() as $id) {
            $out[$type . ':' . (int) $id] = 'closed';
        }
    }

    return $out;
}

/**
 * Which lines of a page go now, and why. While the keeper may not act its
 * records cannot be read, so nothing goes for what they say.
 *
 * @param array[] $lines
 * @return array ws_keeper_upkeep_of()
 */
function ws_keeper_upkeep_goes($lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
    $actor = ws_site_keeper_viewer();

    return ws_keeper_upkeep_of($lines, $actor ? ws_keeper_upkeep_states($actor, $lines) : array());
}

/**
 * Cleans one page.
 *
 * @param array  $keeper ws_site_keeper()
 * @param string $page
 * @param int    $now
 * @return int how many lines went
 */
function ws_keeper_upkeep_page($keeper, $page, $now)
{
    $count = 0;

    foreach (ws_keeper_upkeep_goes(ws_keeper_lines($keeper, $page)) as $why => $ids) {
        ws_keeper_lines_remove($ids, $why, $now);
        $count += count($ids);
    }

    return $count;
}

/**
 * The upkeep of every page (from workspace_recurring_job.php): what an
 * earlier keeper left goes at once, the rest once a week.
 *
 * @param int $now
 * @return int how many lines went
 */
function ws_keeper_upkeep($now)
{
    if (!ws_site_keeper_ready() || !ws_memory_person_ready()) {
        return 0;
    }

    $keeper = ws_site_keeper();
    $living = !empty($keeper['living']);
    $old = array_map('intval', (array) db_values("SELECT id FROM ws_channel_memory WHERE user_id = '" . PG_SITE_KEEPER_ID . "' AND expires_at = 0"
        . ($living ? " AND created_at < '" . ws_keeper_lines_from($keeper) . "'" : '')));
    ws_keeper_lines_remove($old, 'keeper', $now);
    $was = pg_config_text(WS_KEEPER_UPKEEP_ROW);

    if (!$living || ((int) $was > (int) $now - WS_KEEPER_UPKEEP_EVERY) || !pg_config_text_claim(WS_KEEPER_UPKEEP_ROW, $was, (string) (int) $now)) {
        return count($old);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $plan = ws_keeper_permission($keeper)['allowed'];
    $by_page = array();
    $count = count($old);

    foreach (ws_keeper_lines($keeper) as $line) {
        // Only a person takes a lesson out.
        $by_page[$line['page']] = array_merge($by_page[$line['page']] ?? array(), (($line['kind'] !== 'lesson') && !$line['back'] && !$line['person']) ? array($line['id']) : array());
    }

    foreach ($by_page as $page => $ids) {
        // A plan that cannot be read says nothing of its duties.
        if (((string) $page !== '') && ($plan !== null) && !in_array((string) $page, array_map('strval', array_column($plan['duties'], 'key')), true)) {
            ws_keeper_lines_remove($ids, 'duty', $now);
            $count += count($ids);
        } else {
            $count += ws_keeper_upkeep_page($keeper, (string) $page, $now);
        }
    }

    return $count;
}

/**
 * What the summary says of the notebook, counted from its rows.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $from   first second counted
 * @param int   $to     first second not counted
 * @return array cleaned (lines taken out), percent (of the fullest page),
 *               ways (duty key => true where its way of working was written
 *               anew), paused (duty key => the kinds of change paused in it),
 *               full (duty key, '' for the common page => true where a run
 *               found no room)
 */
function ws_keeper_notebook_figures($keeper, $from, $to)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
    $max = ws_keeper_page_max();
    $out = array('cleaned' => 0, 'percent' => 0, 'ways' => array(), 'paused' => array(), 'full' => array());
    $pages = array();

    foreach (ws_keeper_lines($keeper, null, true) as $line) {
        if (($line['removed'] >= (int) $from) && ($line['removed'] < (int) $to)) {
            $out['cleaned']++;
            $out['ways'] += ($line['kind'] === 'way') ? array($line['page'] => true) : array();
        }
    }

    foreach (ws_keeper_lines($keeper) as $line) {
        $pages[$line['page']][] = $line;
    }

    foreach ($pages as $page => $lines) {
        $out['percent'] = max($out['percent'], ws_keeper_page_percent($lines, $max));
        $out['paused'][$page] = array_map('ws_keeper_lesson_label', ws_keeper_paused_of($lines));
    }

    foreach ((array) db_values("SELECT config FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND finished_at >= '" . (int) $from . "' AND finished_at < '" . (int) $to . "'
        AND config LIKE '%\"notebook_full\":%'") as $config) {
        $out['full'] += array_fill_keys((array) (json_decode((string) $config, true)['notebook_full'] ?? array()), true);
    }

    return $out;
}
