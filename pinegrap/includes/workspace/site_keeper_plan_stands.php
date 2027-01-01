<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what stands of a duty of the Site keeper that is asked about
 * again. An assistant reads the plan out of the duty's words, and two readings
 * of the same words differ. So where the words are those last allowed, a
 * reading takes no right away and turns none on: what a person allowed stays
 * as it stood, and an act that was not allowed is offered with its switch off.
 * Where the words did change, what goes is told as such.
 *
 * site_keeper_plan.php loads it. Nothing here allows anything.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

/**
 * The allowed duty an entry repeats: the same one, which it could do, with the
 * same words to the letter but for the spaces around them. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $duty    ws_keeper_duty()
 * @return array|null ws_keeper_duty()
 */
function ws_keeper_duty_stood($allowed, $duty)
{
    $was = ws_keeper_plan_duty($allowed, $duty['key']);

    return ($was && $was['can'] && (trim($was['text']) === trim($duty['text'])) && ($was['ready'] === $duty['ready'])) ? $was : null;
}

/**
 * The assistant's plan with what stood of each duty whose words did not
 * change. A right comes back only as far as the site's lists still have it;
 * one they refuse goes with its note.
 * Asked once, of a new reading: a person's own changes are never laid under it
 * again. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $plan    ws_keeper_plan_check()
 * @param array      $lists   ws_keeper_lists()
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_stands($allowed, $plan, $lists)
{
    foreach ($plan['duties'] as $at => $duty) {
        $was = ws_keeper_duty_stood($allowed, $duty);

        if ($was) {
            // A summary goes with the rights it was written for.
            if (!ws_keeper_plan_lost(array('duties' => array($was)) + $allowed, array('duties' => array($duty)) + $plan)) {
                $was['does'] = $duty['does'];
            }

            $plan['duties'][$at] = ws_keeper_duty_settle(ws_keeper_duty(ws_keeper_duty_stands($was, $duty, $lists)), $lists['tier3']);
        }
    }

    return ws_keeper_plan($plan);
}

/**
 * One entry of ws_keeper_plan_stands(). Pure.
 *
 * @param array $was   the allowed duty
 * @param array $duty  the new reading of the same words
 * @param array $lists ws_keeper_lists()
 * @return array what ws_keeper_duty() takes
 */
function ws_keeper_duty_stands($was, $duty, $lists)
{
    $note = function ($code, $about = '') use (&$duty) {
        $line = array('code' => $code, 'about' => (string) $about);

        if (!in_array($line, $duty['notes'], true)) {
            $duty['notes'][] = $line;
        }
    };

    foreach ($was['areas'] as $area => $level) {
        $level = ws_assist_area_level_kept($area, ws_assist_level_min($level, $lists['areas'][$area] ?? 'off'));
        $kept = ws_keeper_scope_stands($was['scope'][$area] ?? array(), $lists);

        // What it was narrowed to is gone from the site: without it the area
        // would be wider than it was.
        if (($level === 'off') || ($kept === null)) {
            $note(isset($lists['areas'][$area]) ? (($level === 'off') ? 'site' : 'scope') : 'unknown', $area);
            continue;
        }

        if ($level !== $was['areas'][$area]) {
            $note('site', $area);
        }

        $given = $duty['areas'][$area] ?? 'off';
        $duty['areas'][$area] = (ws_assist_level_min($given, $level) === $level) ? $given : $level;

        if (in_array($was['areas'][$area], array('propose', 'apply'), true)) {
            unset($duty['scope'][$area]);
            $duty['scope'] += $kept ? array($area => $kept) : array();
        }
    }

    $duty['publish'] = $duty['publish'] || $was['publish'];
    $duty['at_night'] = $duty['at_night'] || $was['at_night'];
    $duty['after_web'] = $duty['after_web'] || ($was['after_web'] && !empty($lists['after_web']) && call_user_func($lists['after_web'], array('ready' => $duty['ready'])));
    $duty['web_search'] = $duty['web_search'] || ($was['web_search'] && !empty($lists['search']));

    foreach (array('after_web' => 'later', 'web_search' => 'search') as $key => $code) {
        if ($was[$key] && !$duty[$key]) {
            $note($code, ($code === 'later') ? $key : '');
        }
    }

    $tier3 = array();

    foreach ($was['tier3'] as $name) {
        $refused = ws_keeper_tier3_refused($name, $duty['scope'], $lists);

        if ($refused === '') {
            $tier3[] = $name;
        } else {
            $note($refused, $name);
        }
    }

    $duty['tier3'] = array_values(array_unique(array_merge($tier3, $duty['tier3'])));
    $reads = array_intersect($was['reads'], array_map('strval', array_keys($lists['reads'])));

    foreach (array_diff($was['reads'], $reads) as $gone) {
        $note('unknown', $gone);
    }

    $duty['reads'] = array_values(array_unique(array_merge($reads, $duty['reads'])));
    $alone = array_filter($was['alone'], function ($entry) use ($lists, $note) {
        if (!isset($lists['alone'][$entry['name']])) {
            $note('alone', $entry['name']);
        }

        return isset($lists['alone'][$entry['name']]);
    });
    $names = array_column($alone, 'name');
    $duty['alone'] = array_merge($alone, array_filter($duty['alone'], function ($entry) use ($names) {
        return !in_array($entry['name'], $names, true);
    }));

    // The addresses the news duty follows are the person's own list.
    if ($duty['ready'] !== WS_KEEPER_NEWS) {
        $duty['web'] = array_values(array_unique(array_merge($was['web'], $duty['web'])));
    }

    $duty['mcp'] = ws_keeper_mcp_stands($was['mcp'], $duty['mcp'], $lists['mcp']);
    $tools = array_column($duty['mcp'], 'tools', 'id');

    foreach ($was['mcp'] as $server) {
        foreach (array_diff_key($server['tools'], $tools[$server['id']] ?? array()) as $name => $hash) {
            $note('unknown', $server['name'] . ': ' . $name);
        }
    }

    // A rhythm may be one a person approved since the words were written. An
    // event the reading adds comes beside it and is told as new.
    $wakes = array_values(array_filter($was['wakes'], function ($wake) use ($lists, $note) {
        $there = ($wake['type'] !== 'event') || isset($lists['events'][$wake['event']]);

        if (!$there) {
            $note('unknown', $wake['event']);
        }

        return $there;
    }));

    foreach ($wakes ? $duty['wakes'] : array() as $wake) {
        $covered = array_filter($wakes, function ($old) use ($wake) {
            return ws_keeper_wake_covers($old, $wake);
        });

        if (($wake['type'] === 'event') && !$covered) {
            $wakes[] = $wake;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');

    // The figure kept from a duty that reads outside pages holds what the site
    // added to it, which goes no higher than what one run may spend now.
    if ((!empty($was['web']) || !empty($was['web_search'])) && ws_keeper_duty_reads_apart($was)) {
        $was['tokens_run'] = min($was['tokens_run'], ws_keeper_lists_most($lists));
    }

    // A reading that did not see the duty through reckoned nothing for it.
    $figures = $duty['can'] ? array() : array_intersect_key($was, array_flip(array('tokens_run', 'guess', 'events_day')));

    return $figures + array_filter(array('name' => $was['name'], 'does' => $was['does']))
        + ($duty['can'] ? array() : array('cannot' => $was['cannot']))
        + array('can' => true, 'report' => $was['report'], 'wakes' => $wakes ?: $duty['wakes'], 'because' => $was['because'] + $duty['because'],
            'tokens_run' => max($was['tokens_run'], $duty['tokens_run'])) + $duty;
}

/**
 * What an area was narrowed to, less what the site no longer has: an empty
 * array where it was not narrowed, null where nothing of it is left. Pure.
 *
 * @param array $scope one area's of ws_assist_scope_normalize()
 * @param array $lists ws_keeper_lists()
 * @return array|null
 */
function ws_keeper_scope_stands($scope, $lists)
{
    foreach ($scope as $kind => $value) {
        $offered = array_map('strval', array_keys((array) ($lists[($kind === 'folder') ? 'folders' : $kind] ?? array())));

        if (!is_array($value)) {
            return in_array((string) $value, $offered, true) ? $scope : null;
        }

        $scope[$kind] = array_values(array_filter($value, function ($one) use ($offered) {
            return in_array((string) $one, $offered, true);
        }));

        if (!$scope[$kind]) {
            return null;
        }
    }

    return $scope;
}

/**
 * The servers of a duty: of one that stood, the tools that stood and are still
 * the same, with a changed one of them as the reading has it. A tool more
 * would take the person's tick of that service away. Pure.
 *
 * @param array[] $was     the allowed duty's
 * @param array[] $mcp     the reading's
 * @param array   $offered id => name, tools
 * @return array[]
 */
function ws_keeper_mcp_stands($was, $mcp, $offered)
{
    $read = array_column($mcp, null, 'id');
    $out = array();

    foreach ($was as $server) {
        $tools = array_intersect_assoc($server['tools'], $offered[$server['id']]['tools'] ?? array());
        $tools += array_intersect_key($read[$server['id']]['tools'] ?? array(), $server['tools']);

        if ($tools) {
            $out[$server['id']] = array('tools' => $tools) + $server;
        }
    }

    return array_values($out + $read);
}

/**
 * What the step "Permission" draws with its switch off, as
 * ws_keeper_plan_narrow() takes it: an act of its own that a reading asks for
 * on words the duty had already as it was last allowed, and that was not
 * allowed then, be it that a person turned it off or that no reading asked
 * before. One asked for on new words is drawn on and told as new. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $plan    the proposal
 * @return array duties => key => areas, tier3, alone, publish, after_web, at_night
 */
function ws_keeper_plan_unticked($allowed, $plan)
{
    $out = array();

    foreach ($plan['duties'] as $duty) {
        $was = $duty['can'] ? ws_keeper_plan_duty($allowed, $duty['key']) : null;

        if (!$was || !$was['can'] || ($was['ready'] !== $duty['ready'])) {
            continue;
        }

        $old = function ($words) use ($was, $duty) {
            $read = true;

            // Offered as new only where they are known not to have stood there.
            return (trim($was['text']) === trim($duty['text'])) || ws_keeper_words_stand($words, $was['text'], $read) || !$read;
        };
        $asked = function ($about) use ($duty, $old) {
            return $old($duty['because'][$about] ?? '');
        };
        $alone = array_column($duty['alone'], 'words', 'name');
        $off = array(
            'areas' => array_fill_keys(array_filter(array_diff(array_keys($duty['areas'], 'apply', true), array_keys($was['areas'], 'apply', true)), $asked), 'propose'),
            'tier3' => array_values(array_filter(array_diff($duty['tier3'], $was['tier3']), $asked)),
            'alone' => array_values(array_filter(array_diff(array_keys($alone), array_column($was['alone'], 'name')), function ($name) use ($alone, $old) {
                return $old($alone[$name]);
            })),
        );

        foreach (array('publish', 'after_web', 'at_night') as $key) {
            $off[$key] = $duty[$key] && !$was[$key] && $asked($key);
        }

        if (array_filter($off)) {
            $out[$duty['key']] = array_filter($off);
        }
    }

    return array('duties' => $out);
}

/**
 * What is allowed now and would not be once this plan is: the difference read
 * the other way, without what the person sets on the step itself. A duty that
 * cannot be done any more is one line. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $plan    the proposal
 * @return array[] as ws_keeper_plan_difference(), a level with `now`, the one it goes down to
 */
function ws_keeper_plan_lost($allowed, $plan)
{
    $out = array();
    // ws_keeper_plan_duty() finds only a duty that can be done.
    $duties = array_column($plan['duties'], null, 'key');

    foreach ($allowed ? ws_keeper_plan_difference($plan, $allowed) : array() as $item) {
        $duty = $duties[$item['key']] ?? null;

        if (!$duty || in_array($item['code'], array('text', 'template', 'pictures'), true)) {
            continue;
        }

        if (!$duty['can']) {
            $out['duty ' . $item['key']] = array('code' => 'duty', 'about' => '', 'to' => '') + $item;
            continue;
        }

        $out[] = $item + array('now' => (string) ($duty['areas'][is_string($item['about']) ? $item['about'] : ''] ?? 'off'));
    }

    return array_values($out);
}

/**
 * One line of ws_keeper_plan_lost() in words.
 *
 * @param array      $viewer
 * @param array      $item
 * @param array|null $duty   ws_keeper_plan_duty() of the proposal
 * @return string
 */
function ws_keeper_lost_text($viewer, $item, $duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    $levels = ws_keeper_level_names();

    if ($item['code'] === 'duty') {
        return lang('It cannot do this duty any more');
    }

    if ($item['code'] === 'wake') {
        return lang(array('string' => 'It no longer wakes: {var:1}', 'vars' => ws_keeper_wake_text($viewer, $item['about'])));
    }

    if (($item['code'] === 'level') && isset($levels[$item['to']], $levels[$item['now']])) {
        return lang(array('string' => '{var:1}: from “{var:2}” to “{var:3}”', 'vars' => array(ws_keeper_named($item['about']), $levels[$item['to']], $levels[$item['now']])));
    }

    if ($item['code'] === 'scope') {
        return lang(array('string' => '{var:1}: in fewer places than before', 'vars' => ws_keeper_named($item['about'])));
    }

    if ((in_array($item['code'], array('publish', 'after_web'), true) || ($item['about'] === WS_KEEPER_PUBLISH_NAME)) && !ws_keeper_duty_publishes($duty)) {
        return lang('Until now it publishes by itself; once you allow this plan, it does not any more.');
    }

    if ($item['code'] === 'alone') {
        $about = lang('What I also do after reading from outside') . ': ' . ws_keeper_alone_text($item['about']);
    } elseif (in_array($item['code'], array('web', 'mcp', 'service'), true)) {
        $about = (string) $item['about'];
    } else {
        $about = ws_keeper_named(($item['about'] !== '') ? $item['about'] : $item['code']);
    }

    return lang(array('string' => '{var:1}: allowed until now, not any more', 'vars' => $about));
}

/**
 * The notes of a duty that do not speak against what it holds: one that calls
 * a right left out goes where the duty has that right. A page's publication
 * and an article's bear the same name on the screen, so either stands for
 * both. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return array[] code, about
 */
function ws_keeper_notes_left($duty)
{
    $held = array_merge($duty['tier3'], $duty['reads'], array_column($duty['alone'], 'name'), array_column($duty['mcp'], 'name'), array_map('ws_assist_outside_address_label', $duty['web']),
        array_column(array_filter($duty['wakes'], function ($wake) {
            return $wake['type'] === 'event';
        }), 'event'));

    foreach (array('publish', 'after_web', 'at_night', 'outside_texts', 'web_search') as $key) {
        $held = array_merge($held, $duty[$key] ? array($key) : array());
    }

    foreach ($duty['mcp'] as $server) {
        foreach (array_keys($server['tools']) as $tool) {
            $held[] = $server['name'] . ': ' . $tool;
        }
    }

    if (array_intersect(array('publish', WS_KEEPER_PUBLISH_NAME), $held)) {
        $held = array_merge($held, array('publish', WS_KEEPER_PUBLISH_NAME));
    }

    return array_values(array_filter($duty['notes'], function ($note) use ($duty, $held) {
        $level = $duty['areas'][$note['about']] ?? 'off';

        switch ($note['code']) {
            case 'unknown':
            case 'duty':
            case 'hand':
            case 'unread':
            case 'place':
            case 'words':
            case 'person':
            case 'later':
            case 'web':
                return ($level === 'off') && !in_array($note['about'], $held, true);

            case 'site':
            case 'right':
                return ($level !== 'apply') && !in_array($note['about'], $held, true);

            case 'words_apply':
                return $level !== 'apply';

            // An area that is only read changes nothing.
            case 'idle':
                return !in_array($level, array('propose', 'apply'), true) && !in_array($note['about'], $held, true);

            case 'scope':
                return !in_array($level, array('propose', 'apply'), true);

            case 'alone':
            case 'alone_range':
            case 'alone_idle':
                return !in_array($note['about'], array_column($duty['alone'], 'name'), true);

            case 'search':
                return !$duty['web_search'];

            case 'silent':
            case 'nothing':
            case 'no_wake':
                return !$duty['can'];
        }

        return true;
    }));
}
