<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a mail of the Site keeper says of an article or a page it published:
 * where, when, from which sources, its address on the site and the run in
 * the panel, where it is undone. The words are the site's or a person's, but
 * for one: the title the public page shows, read from the record at that
 * moment, quoted and cleaned (ws_keeper_made_title_clean()). The run's own
 * answer is not read here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** Letters of a title in a mail or on a card, at most. */
define('WS_KEEPER_MADE_TITLE', 120);

/** Publications named one by one in a summary or on a card. */
define('WS_KEEPER_MADE_NAMED', 5);

/**
 * A mail's lines parted: the articles and pages that were published, each
 * once whichever part names it, and the others. The writing of what was
 * published is a part of its publication. Pure.
 *
 * @param array[] $did ws_keeper_report_lines()['did']
 * @param array[] $saw its 'saw', with what the look after a publication found
 * @return array[] made (with state: live | unseen | back | left, '' for a line
 *                 of the run's own), the rest of $did, the rest of $saw
 */
function ws_keeper_made_split($did, $saw = array())
{
    $made = array();
    $rest = array();
    $others = array();

    foreach ($did as $line) {
        if (($line['code'] === 'published') && in_array($line['type'], array('form', 'page'), true) && ($line['id'] > 0)) {
            $made[$line['type'] . ':' . $line['id']] = $line + array('state' => '');
        } else {
            $rest[] = $line;
        }
    }

    foreach ($saw as $line) {
        if ((strncmp($line['code'], 'article_', 8) === 0) && in_array($line['type'], array('post', 'page'), true) && ($line['id'] > 0)) {
            $type = ($line['type'] === 'post') ? 'form' : 'page';
            $made[$type . ':' . $line['id']] = array('type' => $type, 'state' => substr($line['code'], 8)) + $line;
        } else {
            $others[] = $line;
        }
    }

    $rest = array_values(array_filter($rest, function ($line) use ($made) {
        return ($line['code'] !== 'changed') || !isset($made[$line['type'] . ':' . $line['id']]);
    }));

    return array(array_values($made), $rest, $others);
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
 * A pattern of what a mail program turns into a link by itself: an address
 * with its scheme, a mail address, a host by its name. "Node.js" and a
 * file's name are none. Pure.
 *
 * @return string without its delimiters (~), for the modifiers iu
 */
function ws_keeper_made_link_pattern()
{
    return '(?:(?:[a-z][a-z0-9+.-]*://|(?:mailto|tel|javascript|data):)[^\s()\[\]]*|[^\s()\[\]]+@[^\s()\[\]]+|(?<![\p{L}\p{N}.-])(?:[\p{L}\p{N}_-]+[.。．｡])+'
        . '(?!(?:js|jsx|ts|tsx|cs|css|php|html?|xml|json|csv|txt|pdf|docx?|xlsx?|pptx?|jpe?g|png|gif|exe|dll)(?![\p{L}\p{N}-]))\p{L}[\p{L}\p{N}-]+(?:[:/?#][^\s()\[\]]*)?)';
}

/**
 * A public title as it may stand in a mail: one line of plain text without
 * a web or mail address, a quotation mark that closes its own or an unseen
 * character. An address beside the title goes alone; one inside it would
 * leave a torn sentence, so there is no title then, nor where no letter or
 * figure is left or the title was not read to its end. Pure.
 *
 * @param mixed $title
 * @return string
 */
function ws_keeper_made_title_clean($title)
{
    $text = html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8');
    $text = trim(ws_keeper_reading('replace', '/\p{C}+/u', ws_keeper_reading('replace', '/[\s\p{Z}]+/u', $text, $read, ' '), $read, ''));
    $link = ws_keeper_made_link_pattern();

    foreach (array('~\s*[(\[]\s*' . $link . '\s*[)\]]~iu', '~\s+[-–—|·]\s+' . $link . '$~iu', '~^' . $link . '\s*[-–—|·]\s+~iu', '~^(?:[\p{L}\p{N}-]+\.)+\p{L}{2,}:\s+~u') as $beside) {
        $text = ws_keeper_reading('replace', $beside, $text, $read, '');
    }

    $text = trim($text);

    if (!ws_keeper_reading('match', '/[\p{L}\p{N}]/u', $text, $read) || ws_keeper_reading('match', '~' . $link . '~iu', $text, $read) || !$read) {
        return '';
    }

    return mb_substr(strtr($text, array('“' => "'", '”' => "'", '„' => "'", '"' => "'", '«' => "'", '»' => "'")), 0, WS_KEEPER_MADE_TITLE);
}

/**
 * The title the public page of a record shows, cleaned.
 *
 * @param string $type form | page
 * @param int    $id
 * @return string
 */
function ws_keeper_made_title_read($type, $id)
{
    if ($type === 'page') {
        return ws_keeper_made_title_clean(db_value("SELECT page_title FROM page WHERE page_id = '" . (int) $id . "'"));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

    return ws_keeper_made_title_clean(pg_visitor_record_title((array) db_items("SELECT form_data.data, form_data.type FROM form_data INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . (int) $id . "' AND form_fields.rss_field = 'title' AND form_fields.office_use_only = 0 ORDER BY form_fields.sort_order, form_fields.id, form_data.id")));
}

/**
 * What is said of one publication, read from the site's own records now.
 *
 * @param array    $change ws_ai_changes row with its job's job_id and config
 * @param string[] $listed the sources the duty's permission names
 * @return array type, id, where (the collection's name), title ('' unless the
 *               keeper published it by itself and a visitor can open it now),
 *               url ('' where a visitor cannot), run (0 for none), at,
 *               sources, unseen (why it could not be looked at, '' else),
 *               alone (no person approved it), photos (free ones on it that
 *               nobody looked at, ws_keeper_photos_of())
 */
function ws_keeper_made_item($change, $listed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
    $kind = ws_keeper_look_kind($change);
    $type = ($kind === 'post') ? 'form' : 'page';
    $id = (int) $change['record_id'];
    $config = json_decode((string) $change['config'], true);
    $look = $config['keeper_looks'][(int) $change['id']] ?? array();
    $url = (string) ws_keeper_look_address($change, $kind)['url'];

    return array(
        'type'    => $type,
        'id'      => $id,
        'where'   => ($type === 'form') ? (string) db_value("SELECT p.form_name FROM forms f INNER JOIN custom_form_pages p ON p.page_id = f.page_id WHERE f.id = '" . $id . "' LIMIT 1") : '',
        'title'   => (($url !== '') && ((string) $change['applied_by_kind'] === 'assist')) ? ws_keeper_made_title_read($type, $id) : '',
        'url'     => $url,
        'run'     => (int) $change['job_id'],
        'at'      => (int) $change['decided_at'],
        'sources' => ws_keeper_made_sources($config['read_addresses'] ?? null, $listed),
        'unseen'  => (($look['state'] ?? '') === 'unseen') ? (string) ($look['why'] ?? '') : '',
        'alone'   => ((string) $change['applied_by_kind'] === 'assist'),
        'photos'  => (($url !== '') && ((string) $change['applied_by_kind'] === 'assist')) ? ws_keeper_photos_of($type, $id) : array(),
    );
}

/**
 * The keeper's changes that put an article or a page on the site and still
 * stand, the newest of a record alone, in the order they were made.
 *
 * @param string $where a condition on c (the change) and j (its job)
 * @param int    $most  rows read
 * @param bool   $undone with those that were taken back
 * @return array[] ws_ai_changes rows with job_id, node_id and config
 */
function ws_keeper_made_changes($where, $most = 500, $undone = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    $out = array();

    foreach ((array) db_items("SELECT c.id, c.record_type, c.record_id, c.action, c.fields, c.applied_by_kind, c.decided_at, j.id AS job_id, j.node_id, j.flow_id, j.config
        FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 AND c.status IN ('applied'" . ($undone ? ", 'undone'" : '') . ") AND c.record_type IN ('form', 'page_publish') AND " . $where . "
        ORDER BY c.id DESC LIMIT " . (int) $most) as $change) {
        $key = $change['record_type'] . ':' . $change['record_id'];

        if (!isset($out[$key]) && (ws_keeper_look_kind($change) !== '')) {
            $out[$key] = $change;
        }
    }

    return array_reverse(array_values($out));
}

/**
 * What the keeper did not manage of an article's cover: why it has none, or
 * that the logo is not on it. Read from the run that wrote the article, which
 * may be an earlier one than the run that published it. A page has no cover.
 *
 * @param string $type form | page
 * @param int    $id
 * @return string[] sentences of the site's own
 */
function ws_keeper_made_left($type, $id)
{
    $wrote = ($type === 'form') ? db_item("SELECT c.fields, j.config FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND c.record_type = 'record_new' AND c.record_id = '" . (int) $id . "' AND c.status = 'applied' ORDER BY c.id DESC LIMIT 1") : null;

    if (!is_array($wrote)) {
        return array();
    }

    // Somebody may have given it one since.
    $covered = ((int) db_value("SELECT file_id FROM form_data WHERE form_id = '" . (int) $id . "' AND file_id > 0 LIMIT 1") > 0);

    return ws_keeper_made_left_said((array) json_decode((string) $wrote['config'], true), (array) json_decode((string) $wrote['fields'], true), $covered);
}

/**
 * Pure but for lang().
 *
 * @param array   $config  the config of the job that wrote the article
 * @param array[] $fields  the fields of the change that made it
 * @param bool    $covered whether the article has a file now
 * @return string[]
 */
function ws_keeper_made_left_said($config, $fields, $covered)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
    $said = (array) ($config['said'] ?? array());

    if ($covered) {
        return array_filter(array(ws_assist_making_logo_said($said['no_logo'] ?? false)), 'strlen');
    }

    // Its own note, where the run wrote more than one.
    $left = (array) ($config['pictures_left'] ?? array());
    $answers = array_column($fields, 'to', 'name')['answers'] ?? array();
    $key = ws_assist_rn_left_key(is_array($answers) ? $answers : array());
    $one = isset($left[$key]) ? array($left[$key]) : ((count($left) === 1) ? array_values($left) : array());

    return array_values(array_filter(array(ws_assist_rn_left_said($one), ws_assist_making_missing_said($said['undrawn'] ?? '')), 'strlen'));
}

/**
 * What the mail says of each publication.
 *
 * @param array[] $made   ws_keeper_made_split()
 * @param array   $keeper ws_site_keeper()
 * @param string  $key    the duty's
 * @return array[] ws_keeper_made_item() with state and left; one whose change is not found has
 *                 its kind and number alone
 */
function ws_keeper_made_read($made, $keeper, $key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $duty = ws_keeper_plan_duty(ws_keeper_permission($keeper)['allowed'], $key);
    $out = array();

    foreach ($made as $line) {
        $change = ws_keeper_made_changes("c.record_type = '" . (($line['type'] === 'form') ? 'form' : 'page_publish') . "' AND c.record_id = '" . (int) $line['id'] . "'", 20, $line['state'] === 'back')[0] ?? null;
        $out[] = array('state' => $line['state'], 'left' => ws_keeper_made_left($line['type'], $line['id'])) + ($change ? ws_keeper_made_item($change, $duty['web'] ?? array())
            : array('type' => $line['type'], 'id' => (int) $line['id'], 'where' => '', 'title' => '', 'url' => '', 'run' => 0, 'at' => 0, 'sources' => array(), 'unseen' => '', 'alone' => true));
    }

    return $out;
}

/**
 * Publications as sentences, a few by name and the others by their number.
 * Pure but for lang() and the records.
 *
 * @param array[] $changes ws_keeper_made_changes()
 * @return string[]
 */
function ws_keeper_made_said($changes)
{
    $said = array();

    foreach (array_slice($changes, 0, WS_KEEPER_MADE_NAMED) as $change) {
        $said[] = ws_keeper_made_title(ws_keeper_made_item($change, array()));
    }

    $left = count($changes) - count($said);

    return ($left > 0) ? array_merge($said, array(lang(array('string' => 'Published besides: {var:1}', 'vars' => pg_format_number($left, 0))))) : $said;
}

/**
 * What went live in a period, for the summary: by the moment it did, so an
 * article of a run that still waits for a person is named as well, and one
 * whose look never came.
 *
 * @param array $figures ws_keeper_figures()
 * @param int   $from
 * @param int   $to
 * @return array the figures with "published", the changes, where there are any
 */
function ws_keeper_made_into($figures, $from, $to)
{
    foreach (ws_keeper_made_changes("c.decided_at >= '" . (int) $from . "' AND c.decided_at < '" . (int) $to . "'") as $change) {
        $key = (string) preg_replace('/^d_/', '', (string) $change['node_id']);

        // A duty none of whose runs has ended yet.
        $figures += array($key => array('runs' => 0, 'ended' => 0, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 0, 'reasons' => array(), 'flow_id' => (int) $change['flow_id']));
        $figures[$key]['published'][] = $change;
    }

    return $figures;
}

/**
 * What a run published, for its card in the channel: read anew each time the
 * card is drawn, so what was taken off since loses its title.
 *
 * @param array $job ws_assist_jobs row
 * @return string
 */
function ws_keeper_made_card($job)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0) || ((int) ($job['applied'] ?? 0) < 1)) {
        return '';
    }

    return implode(' ', array_map(function ($line) {
        return $line . '.';
    }, ws_keeper_made_said(ws_keeper_made_changes("j.id = '" . (int) $job['id'] . "'"))));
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
    // Nobody can open it now: no title, and nothing that sounds public.
    if ($one['url'] === '') {
        return lang('Published') . ': ' . (($one['type'] === 'page') ? lang('Page') : lang('Form submission')) . ' ' . (int) $one['id'];
    }

    if ((string) $one['title'] !== '') {
        return lang(array('string' => 'Published: “{var:1}”', 'vars' => $one['title']));
    }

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

    // What is wrong with it goes before its name.
    return $items ? ((in_array($items[0]['state'], array('back', 'left'), true)) ? ws_keeper_report_codes()['saw']['article_' . $items[0]['state']] : ws_keeper_made_title($items[0])) : '';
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

        if (in_array($one['state'], array('live', 'back', 'left'), true)) {
            $lines[] = ws_keeper_report_codes()['saw']['article_' . $one['state']] . '.';
        }

        if ($one['at'] > 0) {
            $lines[] = get_absolute_time(array('timestamp' => $one['at'], 'format' => 'plain_text', 'timezone_type' => 'site'));
        }

        if ($one['unseen'] !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
            $lines[] = lang(array('string' => 'It could not be checked as a visitor sees it: {var:1}.', 'vars' => ws_keeper_look_why_said($one['unseen'])));
        }

        foreach ($one['left'] ?? array() as $left) {
            $lines[] = $left;
        }

        if ($one['sources']) {
            $lines[] = lang('Sources') . ': ' . implode(', ', $one['sources']);
        }

        $photos = array_slice($one['photos'] ?? array(), 0, 3);

        if ($photos) {
            $lines[] = (count($photos) === 1) ? lang('Its picture is a free photo no person has looked at yet. See whether it suits the site:') : lang('Its pictures are free photos no person has looked at yet. See whether they suit the site:');
        }

        if ($one['url'] !== '') {
            $links[] = array('url' => $one['url'], 'text' => ($one['type'] === 'page') ? lang('Open the page on the site') : lang('Open the article on the site'));
        }

        if ($one['run'] > 0) {
            // The run's Undo takes back what the keeper did by itself; what a person applied is not in it.
            $links[] = array('url' => ws_keeper_made_run_url($one['run']), 'text' => (($one['state'] === 'back') || empty($one['alone'])) ? lang('See this run in the panel') : lang('See this run or undo it in the panel'));
        }

        $parts[] = array('title' => ws_keeper_made_title($one), 'lines' => $lines, 'links' => $links) + ($photos ? array('pictures' => $photos) : array());
    }

    return $parts;
}
