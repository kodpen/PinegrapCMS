<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a new plan of the Site keeper (site_keeper_plan.php) asks
 * for beyond the one that was allowed, and the words of a plan's parts: its
 * notes, its wakes and that difference. Only the difference is asked of a
 * person; what is narrower, rarer, paused or gone is not.
 *
 * A caller loads site_keeper_plan.php and this file itself.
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
 * Does a wake that was allowed cover another: the same, or a rarer one of
 * the same rhythm? Pure.
 *
 * @param array $old ws_keeper_wake()
 * @param array $new
 * @return bool
 */
function ws_keeper_wake_covers($old, $new)
{
    if ($old['type'] !== $new['type']) {
        return false;
    }

    if ($new['type'] === 'event') {
        foreach (array('status', 'page_id', 'channel_id') as $key) {
            if (!empty($old[$key]) && ($old[$key] !== $new[$key])) {
                return false;
            }
        }

        return $old['event'] === $new['event'];
    }

    $steps = array('minutes' => 1, 'hourly' => 60);

    if (isset($steps[$old['repeat']], $steps[$new['repeat']])) {
        return $new['every'] * $steps[$new['repeat']] >= $old['every'] * $steps[$old['repeat']];
    }

    // Every other rhythm at the same time of the day alone: a new hour is a
    // new wake.
    if ($old['time'] !== $new['time']) {
        return false;
    }

    if (($old['repeat'] === 'daily') && ($old['every'] === 1)) {
        return !isset($steps[$new['repeat']]);
    }

    return ($old['repeat'] === $new['repeat']) && (($new['every'] % $old['every']) === 0)
        && !array_diff($new['days'] ?? array(), $old['days'] ?? array()) && (($old['day'] ?? 0) === ($new['day'] ?? 0));
}

/**
 * What a new plan asks for that the allowed one does not hold: another
 * assistant, a report address or channel, a duty, a changed text, a higher level, a
 * wider narrowing, publishing, a tier 3 change, a kind to read, a source or
 * a wake. An MCP tool whose definition changed is a new one. Pure.
 *
 * @param array|null $old ws_keeper_plan(), null when nothing was allowed yet
 * @param array      $new
 * @return array[] code, duty (its name, '' for the whole keeper), key, about, to
 */
function ws_keeper_plan_difference($old, $new)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
    $out = array();
    $say = function ($code, $duty = null, $about = '', $to = '') use (&$out) {
        $out[] = array('code' => $code, 'duty' => $duty ? $duty['name'] : '', 'key' => $duty ? $duty['key'] : '', 'about' => $about, 'to' => $to);
    };

    if ($old && ($old['assistant'] !== $new['assistant'])) {
        $say('assistant', null, $new['assistant']);
    }

    foreach (array_diff($new['report_to'], $old ? $old['report_to'] : array()) as $address) {
        $say('address', null, $address);
    }

    // Another channel is another place to report; none at all is not.
    if (($new['report_channel'] > 0) && (!$old || ($old['report_channel'] !== $new['report_channel']))) {
        $say('channel', null, $new['report_channel']);
    }

    foreach ($new['duties'] as $duty) {
        if (!$duty['can']) {
            continue;
        }

        $was = ws_keeper_plan_duty($old, $duty['key']);

        if (!$was) {
            $say('duty', $duty);

            foreach (array('after_web', 'at_night', 'outside_texts') as $key) {
                if ($duty[$key]) {
                    $say($key, $duty);
                }
            }

            foreach ($duty['touch'] as $about) {
                $say('touch', $duty, $about);
            }

            foreach ($duty['alone'] as $entry) {
                $say('alone', $duty, $entry);
            }

            foreach (ws_keeper_services_new(null, $duty) as $name) {
                $say('service', $duty, $name);
            }

            continue;
        }

        if ($was['text'] !== $duty['text']) {
            $say('text', $duty);
        }

        foreach ($duty['areas'] as $area => $level) {
            $before = (string) ($was['areas'][$area] ?? 'off');

            if (ws_assist_level_min($before, $level) !== $level) {
                $say('level', $duty, $area, $level);
                continue;
            }

            // Reading is not narrowed, only changing.
            if (isset($was['scope'][$area]) && ($level !== 'read')) {
                $kind = key($was['scope'][$area]);

                if (!isset($duty['scope'][$area]) || array_diff((array) $duty['scope'][$area][$kind], (array) $was['scope'][$area][$kind])) {
                    $say('scope', $duty, $area);
                }
            }
        }

        // Another page to copy is another making.
        if (($duty['template'] > 0) && ($was['template'] !== $duty['template'])) {
            $say('template', $duty, $duty['template']);
        }

        foreach (array('publish', 'after_web', 'at_night', 'outside_texts', 'web_search') as $key) {
            if ($duty[$key] && !$was[$key]) {
                $say($key, $duty);
            }
        }

        foreach (array('tier3', 'reads', 'web', 'touch') as $key) {
            foreach (array_diff($duty[$key], $was[$key]) as $about) {
                $say($key, $duty, $about);
            }
        }

        foreach (ws_keeper_alone_new($duty['alone'], $was['alone']) as $entry) {
            $say('alone', $duty, $entry);
        }

        $tools = array_column($was['mcp'], 'tools', 'id');

        foreach ($duty['mcp'] as $server) {
            foreach ($server['tools'] as $name => $hash) {
                if (($tools[$server['id']][$name] ?? '') !== $hash) {
                    $say('mcp', $duty, $server['name'] . ': ' . $name);
                }
            }
        }

        foreach (ws_keeper_services_new($was, $duty) as $name) {
            $say('service', $duty, $name);
        }

        foreach (array_diff($duty['pictures'], $was['pictures']) as $about) {
            $say('pictures', $duty, $about);
        }

        foreach ($duty['wakes'] as $wake) {
            $covered = array_filter($was['wakes'], function ($allowed) use ($wake) {
                return ws_keeper_wake_covers($allowed, $wake);
            });

            if (empty($covered)) {
                $say('wake', $duty, $wake);
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

    foreach (array_diff(ws_keeper_emergency_of($new), ws_keeper_emergency_of($old)) as $code) {
        $say('emergency', null, $code);
    }

    return $out;
}

/**
 * A part of a plan by the name a person knows: an area, a tier 3 change, a
 * kind of record, an event; the value itself when it is none of
 * them. Reads the catalogues.
 *
 * @param string $about
 * @return string
 */
function ws_keeper_named($about)
{
    $about = (string) $about;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    $own = array('publish' => lang('Publishing'), 'after_web' => lang('Publishes after reading the web'), 'at_night' => lang('Publishes in the quiet hours too'), 'outside_texts' => lang('May change the site, answer and publish after reading from outside'), 'web' => lang('Web addresses'), 'web_search' => lang('Web search')) + ws_watch_labels() + ws_keeper_touch_topics();

    if (isset($own[$about])) {
        return $own[$about];
    }

    $types = ws_change_types();
    $parts = explode('.', $about);
    $areas = ws_assist_areas();

    if (isset($areas[$about])) {
        return $areas[$about]['label'];
    }

    // Before a tier 3 name, which has points in it too.
    if (isset(ws_events_catalog()[$about])) {
        return (string) ws_events_catalog()[$about]['label'];
    }

    if (isset($types[$parts[0]])) {
        $field = isset($parts[2]) ? ($types[$parts[0]]['fields'][$parts[2]] ?? ($types[$parts[0]]['create'][$parts[2]] ?? null)) : null;

        return $types[$parts[0]]['label'] . ($field ? ' · ' . ($field[2] ?? $parts[2]) : ((($parts[1] ?? '') === 'delete') ? ' · ' . lang('Delete') : ''));
    }

    return $about;
}

/**
 * The levels of an area by the name a person knows, without "Off".
 *
 * @return string[]
 */
function ws_keeper_level_names()
{
    return array('read' => lang('Reads'), 'propose' => lang('Proposes'), 'apply' => lang('Applies'));
}

/**
 * A note of a duty's card in words.
 *
 * @param array $note code, about
 * @return string
 */
function ws_keeper_note_text($note)
{
    $about = (string) ($note['about'] ?? '');
    $about = (($note['code'] ?? '') === 'never') ? (ws_keeper_never_topics()[$about] ?? $about) : ws_keeper_named($about);

    switch ((string) ($note['code'] ?? '')) {
        case 'unknown':
            return lang(array('string' => 'This site has no “{var:1}”, so it was left out.', 'vars' => $about));

        case 'duty':
            return lang(array('string' => '{var:1}: left out, as only the ready duty “Mend the pages” holds it.', 'vars' => $about));

        case 'hand':
            return lang(array('string' => '{var:1}: left out, as only a person does it.', 'vars' => $about));

        case 'site':
            return lang(array('string' => '{var:1}: held to what Site Settings let an assistant do.', 'vars' => $about));

        case 'place':
            return (($note['about'] ?? '') === 'after_web')
                ? lang(array('string' => '{var:1}: left out, as the duty does not name the collection or folder.', 'vars' => $about))
                : lang(array('string' => '{var:1}: left out, as the collection it should publish in was not found.', 'vars' => $about));

        case 'words_apply':
            return lang(array('string' => '{var:1}: only proposed, as the duty\'s words do not ask the keeper to act.', 'vars' => $about));

        case 'words':
            return lang(array('string' => '{var:1}: left out, as the duty\'s words do not ask for it.', 'vars' => $about));

        case 'never':
            return lang(array('string' => 'Never in the keeper\'s permission: {var:1}.', 'vars' => $about));

        case 'scope':
            return lang(array('string' => '{var:1}: only read, as what it should be narrowed to was not found.', 'vars' => $about));

        case 'right':
            return lang(array('string' => '{var:1}: left out, as the person who allows it does not hold that right.', 'vars' => $about));

        case 'right_words':
            return lang('The changed words were not taken: they need rights the person who allows them does not hold.');

        case 'person':
            return lang(array('string' => '{var:1}: left out, as only a person turns it on.', 'vars' => $about));

        case 'later':
            return lang(array('string' => '{var:1}: left out, as the Site keeper cannot do this yet.', 'vars' => $about));

        case 'idle':
            return lang(array('string' => '{var:1}: left out, as nothing is changed there.', 'vars' => $about));

        case 'alone':
            return lang(array('string' => '{var:1}: it asks a person after reading from outside, as this change or its value cannot be allowed there.', 'vars' => $about));

        case 'alone_range':
            return lang(array('string' => '{var:1}: it asks a person after reading from outside, as the duty does not say from where to where.', 'vars' => $about));

        case 'needs':
            return lang(array('string' => '{var:1}: added to read, as a translation is written from the texts of the page.', 'vars' => $about));

        case 'untranslated':
            return ((string) ($note['about'] ?? '') === '')
                ? lang('It cannot translate posts and other records, as their contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.')
                : lang(array('string' => '“{var:1}”: it cannot translate these, as their contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.', 'vars' => preg_replace('/^form:\d+ /', '', (string) $note['about'])));

        case 'unread':
            return (($note['about'] ?? '') === 'records')
                ? lang('It cannot translate posts and other records, as it does not read the records. If it should, say in the duty that it reads them: it then reads the records of every form.')
                : lang('It cannot translate pages, as it does not read the page information.');

        case 'alone_idle':
            return lang(array('string' => '{var:1}: it asks a person after reading from outside, as the duty does not make this change by itself.', 'vars' => $about));

        case 'wake':
            return lang('A time or an event it should wake on could not be read and was left out.');

        case 'every':
            return lang(array('string' => '{var:1}: it wakes every time, as what it should be narrowed to was not found.', 'vars' => $about));

        case 'wakes':
            return lang(array('string' => 'A duty has at most {var:1} times to wake; the others were left out.', 'vars' => $about));

        case 'web':
            return lang(array('string' => '{var:1}: an address outside the site is read only when the duty names it.', 'vars' => $about));

        case 'search':
            return lang('The chosen assistant cannot search the web.');

        case 'no_wake':
            return lang('It never wakes: say in the duty when it should be done.');

        case 'nothing':
            return lang('It has nothing on this site to look at.');

        case 'silent':
            return lang('The assistant said nothing about this duty.');
    }

    return '';
}

/**
 * A wake in words.
 *
 * @param array $viewer
 * @param array $wake   ws_keeper_wake()
 * @return string
 */
function ws_keeper_wake_text($viewer, $wake)
{
    if ($wake['type'] === 'event') {
        return ws_scheduled_rule_text($viewer, $wake);
    }

    $every = (int) $wake['every'];

    switch ($wake['repeat']) {
        case 'minutes':
            return lang(array('string' => 'Every {var:1} minutes', 'vars' => $every));

        case 'hourly':
            return ($every > 1) ? lang(array('string' => 'Every {var:1} hours', 'vars' => $every)) : lang('Every hour');

        case 'daily':
            return ($every > 1) ? lang(array('string' => 'Every {var:1} days at {var:2}', 'vars' => array($every, $wake['time']))) : lang(array('string' => 'Every day at {var:1}', 'vars' => $wake['time']));

        case 'workdays':
            return lang(array('string' => 'Every working day at {var:1}', 'vars' => $wake['time']));

        case 'weekly':
            $days = ws_scheduled_days_text($wake['days']);

            return ($every > 1) ? lang(array('string' => 'Every {var:1} weeks on {var:2} at {var:3}', 'vars' => array($every, $days, $wake['time']))) : lang(array('string' => 'Every week on {var:1} at {var:2}', 'vars' => array($days, $wake['time'])));
    }

    return ($every > 1) ? lang(array('string' => 'Every {var:1} months on day {var:2} at {var:3}', 'vars' => array($every, $wake['day'], $wake['time']))) : lang(array('string' => 'Every month on day {var:1} at {var:2}', 'vars' => array($wake['day'], $wake['time'])));
}

/**
 * One line of the difference in words.
 *
 * @param array  $viewer
 * @param array  $item      ws_keeper_plan_difference()
 * @param string $assistant the new assistant's name
 * @return string
 */
function ws_keeper_difference_text($viewer, $item, $assistant = '')
{
    if ($item['code'] === 'alone') {
        return lang(array('string' => 'By itself also after reading from outside: {var:1}', 'vars' => ws_keeper_alone_text($item['about'])));
    }

    if ($item['code'] === 'emergency') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

        return lang(array('string' => 'Emergency step: {var:1}', 'vars' => ws_keeper_emergency_steps()[(string) $item['about']]['label'] ?? (string) $item['about']));
    }

    $about = is_array($item['about']) ? ws_keeper_wake_text($viewer, $item['about']) : (in_array($item['code'], array('address', 'web', 'mcp', 'assistant'), true) ? $item['about'] : ws_keeper_named($item['about']));

    switch ($item['code']) {
        case 'assistant':
            return lang(array('string' => 'Another assistant: {var:1}', 'vars' => ($assistant !== '') ? $assistant : $about));

        case 'address':
            return lang(array('string' => 'It also reports to {var:1}', 'vars' => $about));

        case 'channel':
            return lang(array('string' => 'It also reports to {var:1}', 'vars' => ws_scheduled_channel_said($viewer, ws_channel((int) $item['about']))));

        case 'duty':
            return lang('A new duty');

        case 'text':
            return lang('The duty\'s text has changed');

        case 'level':
            return $about . ': ' . (ws_keeper_level_names()[$item['to']] ?? $item['to']);

        case 'scope':
            return lang(array('string' => '{var:1}: in more places than before', 'vars' => $about));

        case 'template':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');

            return lang(array('string' => 'Its new pages are copies of: {var:1}', 'vars' => ws_keeper_page_called((int) $item['about'])));

        case 'publish':
            return lang('It may publish');

        case 'after_web':
            return lang('It may publish what it wrote itself, also after reading the web');

        case 'at_night':
            return lang('It may publish in the quiet hours too');

        case 'outside_texts':
            return lang('May change the site, answer and publish after reading from outside');

        case 'web_search':
            return lang('It may search the web');

        case 'touch':
            return lang(array('string' => 'No longer left alone: {var:1}', 'vars' => $about));

        case 'tier3':
            return lang(array('string' => 'It may change: {var:1}', 'vars' => $about));

        case 'reads':
            return lang(array('string' => 'It reads: {var:1}', 'vars' => $about));

        case 'web':
        case 'mcp':
            return lang(array('string' => 'A new source: {var:1}', 'vars' => $about));

        case 'service':
            return lang(array('string' => 'It may send what it knows to: {var:1}', 'vars' => (string) $item['about']));

        case 'pictures':
            return lang(array('string' => 'It may use the pictures of: {var:1}', 'vars' => ws_assist_outside_address_label($about)));

        case 'wake':
            return lang(array('string' => 'A new time to wake: {var:1}', 'vars' => $about));
    }

    return '';
}

/**
 * The switch of a duty that only a person turns on, as the Permission step
 * draws it beside the changes that cannot be undone, in the warning tint;
 * null for a duty that changes nothing by itself, where it would do nothing.
 *
 * @param array $duty ws_keeper_duty()
 * @return array|null key, label, help, on
 */
function ws_keeper_person_switch($duty)
{
    if (!$duty['can'] || !in_array('apply', $duty['areas'], true)) {
        return null;
    }

    return array('key' => 'outside_texts', 'label' => lang('May change the site, answer and publish after reading from outside'), 'on' => $duty['outside_texts'],
        'help' => lang('On: what a visitor, a mail or a web page says can lead to a change, an answer or a published comment on your site that nobody has read before. Off: these wait for you. A new page waits for you either way.'));
}

/**
 * The "Do not touch" lines of a duty, as the Permission step draws them
 * beside what it may change; none for a duty that changes nothing. A line
 * that is not taken off holds a price or a page named in the permission too.
 *
 * @param array $duty ws_keeper_duty()
 * @return array[] key, label, off (a person took it off)
 */
function ws_keeper_touch_lines($duty)
{
    if (!$duty['can'] || !array_intersect(array('propose', 'apply'), $duty['areas'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    $out = array();

    foreach (ws_keeper_touch_topics() as $key => $label) {
        $out[] = array('key' => $key, 'label' => $label, 'off' => in_array($key, $duty['touch'], true));
    }

    return $out;
}
