<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how the work's list and the work card tell of a run of the
 * Site keeper that researched (site_keeper_research_run.php). Its three
 * passes are lines of their own in the list: the research with its searches
 * and pages under it, the writing, and the check of what was written. The
 * article's row on the card names the pages it was written from. The words
 * searched for are shown to people alone: nothing here goes to a writer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The searches and pages a pass came to since a step before, as the values of
 * their log lines. Pure.
 *
 * @param array $before the pass's state: searches, pages
 * @param array $after  the same later, and unanswered (places of the searches that got no answer)
 * @return array[] source (search | web), name, and refused (not answered, not read) or facts and cut
 */
function ws_keeper_research_acts($before, $after)
{
    $acts = array();
    $lost = array_map('intval', (array) ($after['unanswered'] ?? array()));

    foreach (array_slice(array_values((array) $after['searches']), count((array) $before['searches']), null, true) as $at => $words) {
        $acts[] = array('source' => 'search', 'name' => mb_substr((string) $words, 0, 200)) + (in_array($at, $lost, true) ? array('refused' => 'failed') : array());
    }

    foreach (array_diff_key((array) $after['pages'], (array) $before['pages']) as $page) {
        $acts[] = array('source' => 'web', 'name' => mb_substr(ws_assist_outside_address_label((string) $page['address']), 0, 200))
            + (((string) $page['state'] === 'read') ? array('facts' => (int) $page['facts'], 'cut' => !empty($page['cut'])) : array('refused' => (string) $page['state']));
    }

    return $acts;
}

/**
 * Logs what a step of the pass did, under the research's line. Its kind is
 * not that of a source the writer read: a page the pass opened gives the
 * article no address of its own.
 *
 * @param array $job
 * @param array $before
 * @param array $after
 */
function ws_keeper_research_acts_log($job, $before, $after)
{
    foreach (ws_keeper_research_acts($before, $after) as $values) {
        ws_assist_log((int) $job['id'], 'pass_read', $values);
    }
}

/**
 * Logs the addresses the check took off the sheet, under the research's line
 * too: a run that finds too little for its text has no other line that names
 * them.
 *
 * @param array $job
 * @param array $dropped ws_keeper_research_check_kept()['dropped']
 */
function ws_keeper_research_dropped_log($job, $dropped)
{
    foreach ($dropped as $url => $why) {
        ws_assist_log((int) $job['id'], 'pass_read', array('source' => 'web', 'name' => mb_substr(ws_assist_outside_address_label((string) $url), 0, 200), 'refused' => $why));
    }
}

/**
 * Logs the check's line once a run, before its first question: the run has
 * researched, and a text the check sends back is part of the same check.
 *
 * @param array $job ws_assist_jobs row
 */
function ws_keeper_research_check_log($job)
{
    $now = db_item("SELECT config, log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'");
    $config = $now ? json_decode((string) $now['config'], true) : null;

    if (!is_array($config) || !isset($config['research'])) {
        return;
    }

    foreach (ws_assist_log_lines((string) $now['log']) as $line) {
        if (($line['kind'] === 'pass') && (($line['values']['part'] ?? '') === 'check')) {
            return;
        }
    }

    ws_assist_log((int) $job['id'], 'pass', array('part' => 'check'));
}

/**
 * The line of a pass, and of what the research did. Pure but for lang().
 *
 * @param string $kind   pass | pass_read
 * @param array  $values pass: part (research | writing | check), facts; pass_read: ws_keeper_research_acts() or ws_keeper_research_dropped_log()
 * @return array text, detail
 */
function ws_keeper_research_sentence($kind, $values)
{
    $count = (int) ($values['facts'] ?? 0);

    if ($kind === 'pass') {
        $part = (string) ($values['part'] ?? '');

        if ($part === 'writing') {
            return array('text' => lang('Writing of the text'), 'detail' => array(($count > 0)
                ? lang(array('string' => 'from {var:1} checked fact{suffix:1}', 'vars' => $count, 'suffix' => ($count === 1) ? '' : 's'))
                : lang('the research found too few facts')));
        }

        return array('text' => ($part === 'check') ? lang('Check of the text') : lang('Research'), 'detail' => array());
    }

    if (($values['source'] ?? '') === 'search') {
        return ws_assist_record_searched($values);
    }

    $unused = array(
        'order'      => lang('it gives orders to whoever writes about it'),
        'order_host' => lang('another page of the same domain gives orders to whoever writes about it'),
        'unjudged'   => lang('the check did not answer for every sentence of it'),
    );

    if (isset($unused[$values['refused'] ?? ''])) {
        return array('text' => lang('Source not used'), 'detail' => array((string) ($values['name'] ?? ''), $unused[$values['refused']]));
    }

    if ((string) ($values['refused'] ?? '') !== '') {
        return array('text' => lang('Source not read'), 'detail' => array((string) ($values['name'] ?? '')));
    }

    return array('text' => lang('Page read'), 'detail' => array_merge(array((string) ($values['name'] ?? ''), ($count > 0)
        ? lang(array('string' => '{var:1} fact{suffix:1}', 'vars' => $count, 'suffix' => ($count === 1) ? '' : 's'))
        : lang('no facts taken')), !empty($values['cut']) ? array(lang('the rest did not fit')) : array()));
}

/**
 * The pages a run's text was written from: those of its sheet the writer
 * read. Pure.
 *
 * @param array|null $config the job's config
 * @return string[] web addresses
 */
function ws_keeper_research_sources($config)
{
    $sheet = is_array($config) ? array_column((array) ($config['research']['sheet'] ?? array()), 'url') : array();
    $read = is_array($config) ? array_map('strval', (array) ($config['read_addresses'] ?? array())) : array();

    return array_values(array_filter(array_unique(array_map('strval', $sheet)), function ($url) use ($read) {
        return in_array($url, $read, true) && preg_match('#\Ahttps?://#i', $url);
    }));
}

/**
 * The rows of a card that stand for the text: of each record the change that
 * waits, else the one applied last. One dismissed or undone names nothing.
 * Pure.
 *
 * @param array[] $rows    ws_assist_card_data()['rows']
 * @param array[] $changes ws_ai_changes of the job (id, record_type, record_id, status)
 * @return int[] keys of $rows
 */
function ws_keeper_research_text_rows($rows, $changes)
{
    $changes = array_column((array) $changes, null, 'id');
    $of = array();

    foreach ((array) $rows as $at => $row) {
        $change = $changes[(int) ($row['change'] ?? 0)] ?? null;
        $kind = $change ? (array('record_new' => 'form', 'form' => 'form', 'page_new' => 'page', 'page' => 'page', 'page_publish' => 'page')[(string) $change['record_type']] ?? '') : '';
        $waits = $change && in_array((string) $change['status'], array('pending', 'applying'), true);

        if (($kind === '') || (!$waits && ((string) $change['status'] !== 'applied'))) {
            continue;
        }

        $key = $kind . ':' . (((int) $change['record_id'] > 0) ? (int) $change['record_id'] : 'new' . (int) $change['id']);

        if ($waits || empty($of[$key]['waits'])) {
            $of[$key] = array('at' => $at, 'waits' => $waits);
        }
    }

    return array_column($of, 'at');
}

/**
 * "Sources" on the text's row, each a link named by its address: a page's
 * title is a stranger's words and is not kept. Pure but for lang().
 *
 * @param string[] $urls ws_keeper_research_sources()
 * @return string '' for none
 */
function ws_keeper_research_sources_html($urls)
{
    $links = '';

    foreach ($urls as $url) {
        $links .= '<li><a href="' . h($url) . '" target="_blank" rel="noopener noreferrer nofollow" title="' . h($url) . '">' . h(ws_assist_outside_address_label($url)) . '</a></li>';
    }

    return ($links !== '') ? '<div class="ws-assist-sources"><span class="pg-text-meta">' . h(lang('Sources')) . '</span><ul aria-label="' . h(lang('Sources')) . '">' . $links . '</ul></div>' : '';
}

/**
 * A card with the sources of its text, for a reader who opens the record and
 * is shown its values.
 *
 * @param array   $card    ws_assist_card_data()
 * @param array   $job     ws_assist_jobs row
 * @param array[] $changes ws_ai_changes of the job
 * @param array[] $entries ws_changes_map() entries of the reader, by change
 * @return array
 */
function ws_keeper_research_card($card, $job, $changes, $entries)
{
    $html = ws_keeper_research_sources_html(ws_keeper_research_sources(json_decode((string) $job['config'], true)));

    foreach (($html !== '') ? ws_keeper_research_text_rows($card['rows'], $changes) : array() as $at) {
        $row = $card['rows'][$at];

        if (empty($row['closed']) && empty($entries[(int) $row['change']]['hidden'])) {
            $card['rows'][$at]['sources_html'] = $html;
        }
    }

    return $card;
}
