<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a mail of the Site keeper says of an article or a page it published:
 * where, when, from which sources, its address on the site and the run in
 * the panel, where it is undone. Every word is the site's or a person's: the
 * collection's name, the addresses of the permission's list and the site's
 * own address of the record. What the run wrote is not read here.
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
 * Lines of "What it did" parted: the articles and pages that were published,
 * each once, and the others. Pure.
 *
 * @param array[] $did ws_keeper_report_lines()['did']
 * @return array[] made, rest
 */
function ws_keeper_made_split($did)
{
    $made = array();
    $rest = array();

    foreach ($did as $line) {
        if (($line['code'] === 'published') && in_array($line['type'], array('form', 'page'), true) && ($line['id'] > 0)) {
            $made[$line['type'] . ':' . $line['id']] = $line;
        } else {
            $rest[] = $line;
        }
    }

    return array(array_values($made), $rest);
}

/**
 * The listed sources a run read, as a person listed them. An address the run
 * read under one of them, or anywhere else, is not named. Pure.
 *
 * @param mixed    $read   the job's read_addresses
 * @param string[] $listed the duty's web
 * @return string[]
 */
function ws_keeper_made_sources($read, $listed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
    $out = array();

    foreach (is_array($read) ? $read : array() as $url) {
        $under = is_string($url) ? ws_assist_outside_address_match($url, $listed) : '';

        if ($under !== '') {
            $out[$under] = ws_assist_outside_address_label($under);
        }
    }

    return array_values($out);
}

/**
 * What the mail says of each publication, read from the site's own records.
 *
 * @param array[] $made   ws_keeper_made_split()
 * @param array   $keeper ws_site_keeper()
 * @param string  $key    the duty's
 * @return array[] type, id, where (the collection's name), url ('' where a
 *                 visitor cannot open it now), run (0 for none), at, sources
 */
function ws_keeper_made_read($made, $keeper, $key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $duty = ws_keeper_plan_duty(ws_keeper_permission($keeper)['allowed'], $key);
    $out = array();

    foreach ($made as $line) {
        $post = ($line['type'] === 'form');
        $one = array('type' => $line['type'], 'id' => (int) $line['id'], 'where' => '', 'url' => '', 'run' => 0, 'at' => 0, 'sources' => array());

        if ($post) {
            $one['where'] = (string) db_value("SELECT p.form_name FROM forms f INNER JOIN custom_form_pages p ON p.page_id = f.page_id WHERE f.id = '" . $one['id'] . "' LIMIT 1");
        }

        foreach ((array) db_items("SELECT c.record_type, c.record_id, c.action, c.fields, c.decided_at, j.id AS job_id, j.config FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
            WHERE c.record_type = '" . ($post ? 'form' : 'page_publish') . "' AND c.record_id = '" . $one['id'] . "' AND c.status = 'applied' AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' ORDER BY c.id DESC LIMIT 20") as $change) {
            $kind = ws_keeper_look_kind($change);

            if ($kind !== '') {
                $one['url'] = ws_keeper_look_address($change, $kind)['url'];
                $one['run'] = (int) $change['job_id'];
                $one['at'] = (int) $change['decided_at'];
                $one['sources'] = ws_keeper_made_sources(json_decode((string) $change['config'], true)['read_addresses'] ?? null, $duty['web'] ?? array());
                break;
            }
        }

        $out[] = $one;
    }

    return $out;
}

/** The page of the keeper with one run open, where the run is undone. */
function ws_keeper_made_run_url($job_id)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/site_keeper.php?run=' . (int) $job_id;
}

/**
 * One publication in a sentence. Pure but for lang().
 *
 * @param array $one ws_keeper_made_read()'s
 * @return string
 */
function ws_keeper_made_title($one)
{
    if ($one['type'] === 'page') {
        return lang('A page was published');
    }

    return ($one['where'] !== '') ? lang(array('string' => 'Published in “{var:1}”', 'vars' => $one['where'])) : lang('An article was published');
}

/**
 * The subject's words, '' for none. Pure but for lang().
 *
 * @param array[] $items ws_keeper_made_read()
 * @return string
 */
function ws_keeper_made_subject($items)
{
    if (count($items) > 1) {
        return lang(array('string' => 'New on the site: {var:1}', 'vars' => pg_format_number(count($items), 0)));
    }

    return $items ? ws_keeper_made_title($items[0]) : '';
}

/**
 * The mail's parts, one a publication. The time is the site's, with its
 * zone. Pure but for lang() and the site's date form.
 *
 * @param array[] $items ws_keeper_made_read()
 * @return array[] title, lines, links
 */
function ws_keeper_made_parts($items)
{
    $parts = array();

    foreach ($items as $one) {
        $lines = array();
        $links = array();

        if ($one['at'] > 0) {
            $lines[] = get_absolute_time(array('timestamp' => $one['at'], 'format' => 'plain_text', 'timezone_type' => 'site'));
        }

        if ($one['sources']) {
            $lines[] = lang('Sources') . ': ' . implode(', ', $one['sources']);
        }

        if ($one['url'] !== '') {
            $links[] = array('url' => $one['url'], 'text' => ($one['type'] === 'page') ? lang('Open the page on the site') : lang('Open the article on the site'));
        }

        if ($one['run'] > 0) {
            $links[] = array('url' => ws_keeper_made_run_url($one['run']), 'text' => lang('See this run or undo it in the panel'));
        }

        $parts[] = array('title' => ws_keeper_made_title($one), 'lines' => $lines, 'links' => $links);
    }

    return $parts;
}
