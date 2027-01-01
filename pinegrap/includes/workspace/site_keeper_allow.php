<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the step "Permission" of the Site keeper's set-up: the plan
 * the site keeps, one card a duty in plain words, and "Allow and start". What
 * a duty would do by itself is a switch each, with the person's own words
 * that asked for it; a switch only takes, but for the ones a person alone
 * turns on (ws_keeper_person_switch(), the emergency steps). The browser
 * sends the proposal's mark and the switches, never the plan.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal_screen.php');

/**
 * The step's body.
 *
 * @param array $viewer
 * @param array $keeper ws_site_keeper(), with a proposal
 * @return string HTML
 */
function ws_keeper_allow_html($viewer, $keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
    $permission = ws_keeper_permission($keeper);
    $plan = $permission['proposed']['plan'];
    $name = ws_assistant_name($plan['assistant']);
    $can = array_values(array_filter($plan['duties'], function ($duty) {
        return $duty['can'];
    }));
    $cards = '';
    $not = '';
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $allowance = ws_keeper_allowance(array('assistant' => $plan['assistant']) + $keeper, time());
    $rehearsed = ws_keeper_rehearsal_last($viewer, $plan);
    // Without the switches nothing could be turned on, and nothing is done alone.
    $unticked = WS_SITE_KEEPER_ALONE ? ws_keeper_plan_unticked($permission['allowed'], $plan) : array('duties' => array());

    foreach ($plan['duties'] as $duty) {
        if ($duty['can']) {
            $cards .= ws_keeper_allow_duty_html($viewer, $duty, $name, $rehearsed[$duty['key']] ?? null, !WS_SITE_KEEPER_ALONE, $unticked['duties'][$duty['key']] ?? array(), $allowance);
        } else {
            $not .= ws_keeper_allow_not_html($duty);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lacking.php');
    $body = ($permission['allowed'] ? ws_keeper_allow_new_html($viewer, ws_keeper_asks_shown(ws_keeper_plan_difference($permission['allowed'], ws_keeper_plan_narrow($plan, $unticked)), !WS_SITE_KEEPER_ALONE), $name)
            . ws_keeper_allow_lost_html($viewer, $permission['allowed'], $plan, !WS_SITE_KEEPER_ALONE) : '')
        . ($can ? ws_keeper_lacking_plan_html($viewer, $plan) : '')
        . ($can ? ws_keeper_allow_waits_html(WS_SITE_KEEPER_ALONE) : '')
        . ws_keeper_allow_agent_html($plan['assistant'], $can)
        . $cards
        . (($not !== '') ? '<div><div class="pg-group-label mb-3">' . h(lang('Left out: it cannot do these')) . '</div><div class="pg-card-inner">' . $not . '</div></div>' : '')
        . ($can ? ws_keeper_page_html($viewer, $plan) . ws_keeper_allow_never_html() . ws_keeper_emergency_allow_html($plan, $keeper) . ws_keeper_allow_reports_html($viewer, $plan, ($keeper['allowed_at'] === 0)) : '');

    return ws_keeper_setup_card_html($can ? lang('What may it do?') : lang('It cannot do any of these duties'),
        $can ? lang('Read what each duty does and turn off what you do not want. Only what is on here is allowed.') : lang('Go back, change the words of the duties and try again.'),
        '<div class="ws-keeper-allow" data-ws-keeper-allow data-mark="' . h($permission['proposed']['mark']) . '"' . (WS_SITE_KEEPER_ALONE ? ' data-alone' : '') . '>' . $body . '</div>',
        '<a class="pg-button pg-button-ghost" href="site_keeper.php?step=2"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back')) . '</a>'
            . ($can ? '<button type="button" class="pg-button pg-button-fill" data-ws-keeper-start data-none="' . h(lang('Leave at least one duty on.')) . '" data-lost="' . h(lang('The connection was lost. Try again.')) . '">' . h(lang('Allow and start')) . '</button>' : ''));
}

/**
 * A duty as it stands while the keeper does nothing by itself: what it may
 * do at once is what it proposes, each named (`asks`: what is no area). Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return array
 */
function ws_keeper_duty_proposing($duty)
{
    $asks = array_merge(($duty['publish'] || $duty['after_web']) ? array('publish') : array(), $duty['tier3']);
    $areas = array_map(function ($level) {
        return ($level === 'apply') ? 'propose' : $level;
    }, $duty['areas']);

    return array('areas' => $areas, 'publish' => false, 'after_web' => false, 'at_night' => false, 'outside_texts' => false, 'tier3' => array(), 'alone' => array(), 'asks' => $asks) + $duty;
}

/**
 * What a changed plan asks, as the step "Permission" tells it: while the
 * keeper does nothing by itself a change is one it proposes, and what only
 * matters for its own acts is not told. Pure.
 *
 * @param array[] $asks     ws_keeper_plan_difference()
 * @param bool    $proposes the keeper does nothing by itself
 * @return array[]
 */
function ws_keeper_asks_shown($asks, $proposes)
{
    $out = array();

    foreach ($asks as $item) {
        if ($proposes && in_array($item['code'], array('at_night', 'outside_texts', 'alone'), true)) {
            continue;
        }

        if ($proposes && (in_array($item['code'], array('publish', 'after_web', 'tier3'), true) || (($item['code'] === 'level') && ($item['to'] === 'apply')))) {
            $item = array('code' => 'level', 'about' => in_array($item['code'], array('publish', 'after_web'), true) ? 'publish' : $item['about'], 'to' => 'propose') + $item;
        }

        $out[] = $item;
    }

    return array_values(array_unique($out, SORT_REGULAR));
}

/**
 * What a permission says while the keeper changes nothing by itself. Pure
 * but for lang().
 *
 * @param bool $alone WS_SITE_KEEPER_ALONE
 * @return string HTML, '' where it does
 */
function ws_keeper_allow_waits_html($alone)
{
    return $alone ? '' : '<div class="alert theme-primary small py-3 mb-0">' . h(lang('For now it changes nothing by itself: whatever it would change waits for you on a card.') . ' ' . lang('That holds where a duty says “without asking you” too.')) . '</div>';
}

/**
 * Said once above the duties: what an assistant that works outside the site
 * writes does not go on the site by itself.
 *
 * @param string  $assistant the plan's
 * @param array[] $duties    those it can do
 * @return string HTML, '' where no duty publishes or the site runs the assistant
 */
function ws_keeper_allow_agent_html($assistant, $duties)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');
    $publishes = array_filter($duties, function ($duty) {
        return $duty['after_web'] || ws_keeper_duty_publishes($duty) || in_array('page_publish.update', $duty['tier3'], true);
    });

    return ($publishes && ws_keeper_facts_unseen($assistant)) ? '<div class="alert theme-primary small py-3 mb-0">' . h(lang('This assistant works outside the site, which cannot see what it read. The articles and pages it writes wait for you on a card; you put each on the site with one press.')) . '</div>' : '';
}

/**
 * A row with a switch at its end; its name is the switch's label, its line
 * the switch's description. Pure.
 *
 * @param string $id
 * @param string $tone  a pg-tone-* name
 * @param string $icon
 * @param string $name
 * @param string $line
 * @param bool   $on
 * @param string $marks attributes the script reads
 * @param bool   $weighs drawn in the warning tint
 * @return string HTML
 */
function ws_keeper_allow_switch_html($id, $tone, $icon, $name, $line, $on, $marks, $weighs = false, $link = '')
{
    return '<div class="pg-set-switch-row' . ($weighs ? ' ws-keeper-weighs' : '') . '"><span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
        . '<span class="pg-set-fold-text"><label class="pg-set-fold-name" for="' . h($id) . '">' . h($name) . '</label><span class="pg-set-fold-line" id="' . h($id) . '-line">' . h($line) . $link . '</span></span>'
        . '<input type="checkbox" class="pg-switch" id="' . h($id) . '" aria-describedby="' . h($id) . '-line"' . ($on ? ' checked' : '') . $marks . '></div>';
}

/**
 * What a duty would do by itself, a switch each: an area it changes at once,
 * publishing, a change that stands by its name, and last the switch only a
 * person turns on. Reads the catalogues.
 *
 * @param array $duty ws_keeper_duty()
 * @param array $off  the duty's of ws_keeper_plan_unticked()
 * @return string HTML, '' for a duty that does nothing by itself
 */
function ws_keeper_allow_changes_html($duty, $off = array())
{
    $id = 'ws-keeper-may-' . $duty['key'] . '-';
    $off = array_fill_keys(array_merge(array_keys($off['areas'] ?? array()), $off['tier3'] ?? array(), array_keys(array_intersect_key($off, array('publish' => 1, 'after_web' => 1, 'at_night' => 1)))), true);
    $quoted = function ($about, $line) use ($duty, $off) {
        $words = (string) ($duty['because'][$about] ?? '');

        return (isset($off[$about]) ? lang('Not allowed until now, so it is off.') . ' ' : '') . (($words !== '') ? lang(array('string' => 'You wrote: “{var:1}”.', 'vars' => $words)) . ' ' : '') . $line;
    };
    $rows = '';

    foreach (array_keys($duty['areas'], 'apply', true) as $area) {
        $rows .= ws_keeper_allow_switch_html($id . $area, 'blue', 'bi-pencil', ws_keeper_named($area),
            $quoted($area, lang('I change them at once, without asking you. Off: I propose and you decide.')), !isset($off[$area]), ' data-off="areas" data-name="' . h($area) . '"');
    }

    if ($duty['publish']) {
        $rows .= ws_keeper_allow_switch_html($id . 'publish', 'amber', 'bi-globe', ws_keeper_named('publish'),
            $quoted('publish', lang('I publish the page I made without asking you, and visitors see it at once, whatever “Jobs that cannot be undone” says in Site Settings. Off: it stays a draft.')), !isset($off['publish']), ' data-off="publish"', true);
    }

    foreach ($duty['tier3'] as $at => $name) {
        $delete = (explode('.', $name)[1] ?? '') === 'delete';

        // The person's own yes to a publication, which that switch does not hold.
        if (($name === WS_KEEPER_PUBLISH_NAME) && ws_keeper_publish_placed($duty)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
            $places = array_map(function ($form) {
                return ws_assist_pn_form_name($form);
            }, $duty['scope'][ws_assist_area_of('form', 'update')]['forms']);
            $rows .= ws_keeper_allow_switch_html($id . 't' . $at, 'amber', 'bi-globe', ws_keeper_named('publish') . ': ' . implode(', ', array_filter($places, 'strlen')),
                $quoted($name, lang('I publish what I wrote myself without asking you, and visitors see it at once, whatever “Jobs that cannot be undone” says in Site Settings. While that is on, I may do it with other records there too. Off: it stays a draft.')), !isset($off[$name]), ' data-off="tier3" data-name="' . h($name) . '"', true);
            continue;
        }

        $rows .= ws_keeper_allow_switch_html($id . 't' . $at, 'amber', $delete ? 'bi-trash' : 'bi-exclamation-triangle', ws_keeper_named($name),
            $quoted($name, $delete ? lang('I delete without asking you; what I delete goes to the Recycle Bin.') : lang('I make this change without asking you. It weighs more than others.')), !isset($off[$name]), ' data-off="tier3" data-name="' . h($name) . '"', true);
    }

    if ($duty['after_web']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_web_search.php');
        $searches = $duty['web_search'] && ws_ai_web_offered();
        $rows .= ws_keeper_allow_switch_html($id . 'after-web', 'amber', 'bi-newspaper', ws_keeper_named('after_web'),
            $quoted('after_web', $searches
                ? lang('After reading the web addresses above, or pages I found by searching the web, I put one new article or page a run on the site, with nobody reading it before, whatever “Jobs that cannot be undone” says in Site Settings. I change nothing else then. Off: it waits for you.')
                : lang('After reading the web addresses above I put one new article or page a run on the site, with nobody reading it before, whatever “Jobs that cannot be undone” says in Site Settings. I change nothing else then. Off: it waits for you.')) . ' ' . lang('A statement that stands in one source alone can go on the site even where it is wrong or steered: I stop the steering I recognise, and I do not recognise all of it.'), !isset($off['after_web']), ' data-off="after_web"', true);
    }

    if ($duty['at_night']) {
        $rows .= ws_keeper_allow_switch_html($id . 'at-night', 'blue', 'bi-moon', ws_keeper_named('at_night'),
            $quoted('at_night', lang('Off: what would go on the site in the quiet hours waits for you.')), !isset($off['at_night']), ' data-off="at_night"');
    }

    $person = ws_keeper_person_switch($duty);

    return $rows . ($person ? ws_keeper_allow_switch_html($id . 'outside', 'amber', 'bi-chat-left-quote', $person['label'], $person['help'], $person['on'], ' data-on="' . h($person['key']) . '"', true) : '');
}

/**
 * What stands under the switches of a duty that writes: how many it publishes
 * by itself in a day, and after which posts what it publishes waits for a
 * person.
 *
 * @param array $duty ws_keeper_duty()
 * @return string HTML
 */
function ws_keeper_allow_publishing_html($duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    $id = 'ws-keeper-day-' . $duty['key'];
    $html = '';

    if (ws_keeper_duty_publishes($duty)) {
        $html .= '<div class="ws-keeper-share"><label class="pg-field-label" for="' . h($id) . '">' . h(lang('How many I publish by myself in a day')) . '</label>'
            . '<div class="ws-keeper-share-row"><input type="number" class="pg-input" id="' . h($id) . '" min="1" step="1" inputmode="numeric" value="' . (int) $duty['publish_day'] . '" aria-describedby="' . h($id) . '-line" data-ws-keeper-day></div>'
            . '<p class="pg-field-help mb-0" id="' . h($id) . '-line">' . h(lang('Whatever the duty\'s words say, this number holds.')) . '<br>' . h(lang('An article over this number waits as a draft until the next day.')) . '</p></div>';
    }

    if (in_array('apply', $duty['areas'], true)) {
        $html .= '<p class="pg-text-meta mb-0">' . h(lang('I take texts of pages, products, files and offers from before this version as the site\'s own. What an import or a feed brings from now on is read as another hand\'s until your team writes it anew.')) . '</p>';
    }

    if (in_array($duty['areas']['records'] ?? 'off', array('propose', 'apply'), true)) {
        $html .= '<p class="pg-text-meta mb-0">' . h(lang('If I read a post by a visitor, an application, an import or a design template, or one whose author is not known, what I publish waits for you, unless I may publish after reading the web. Have your team write such a post anew, and it counts as the site\'s own.')) . '</p>';
    }

    return $html;
}

/**
 * The single changes a duty makes after words from outside too, a switch
 * each, under a line that says what they are. Reads the catalogues.
 *
 * @param array $duty ws_keeper_duty()
 * @param array $off  the duty's of ws_keeper_plan_unticked()
 * @return string HTML, '' for a duty without any
 */
function ws_keeper_allow_alone_html($duty, $off = array())
{
    $rows = '';

    foreach ($duty['alone'] as $at => $entry) {
        $new = in_array($entry['name'], $off['alone'] ?? array(), true);
        $words = ($new ? lang('Not allowed until now, so it is off.') . ' ' : '') . (($entry['words'] !== '') ? lang(array('string' => 'You wrote: “{var:1}”.', 'vars' => $entry['words'])) . ' ' : '');
        $rows .= ws_keeper_allow_switch_html('ws-keeper-may-' . $duty['key'] . '-a' . $at, 'amber', 'bi-chat-left-quote', ws_keeper_alone_text($entry),
            $words . lang('Off: this change waits for you as well.'), !$new, ' data-off="alone" data-name="' . h($entry['name']) . '"', true);
    }

    return ($rows === '') ? '' : '<div class="pg-group-label ws-keeper-may-label">' . h(lang('What I also do after reading from outside')) . '</div>'
        . '<p class="pg-text-2 mb-0">' . h(ws_keeper_alone_head($duty)) . '</p><div class="pg-set-fold">' . $rows . '</div>';
}

/**
 * The changes a duty names that a "Do not touch" line still holds back, by
 * the line. Reads the catalogues.
 *
 * @param array $duty ws_keeper_duty()
 * @return array key of ws_keeper_touch_topics() => names, as a person reads them
 */
function ws_keeper_allow_touch_held($duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    $out = array();

    foreach ($duty['tier3'] as $name) {
        $part = explode('.', $name, 3) + array('', '', '');
        $line = ws_keeper_touch_of($part[0], $part[1], ($part[2] !== '') ? array($part[2]) : array(), '', array(), $duty['touch'], ws_change_types());

        if ($line !== '') {
            $out[$line][] = ws_keeper_named($name);
        }
    }

    return $out;
}

/**
 * "Do not touch": what the duty leaves alone, a switch each, on unless a
 * person turned it off for this duty. Open where a line holds back what the
 * duty may change by its name. The site's own list stands above them and is
 * only shown: it holds for every duty.
 *
 * @param array   $duty ws_keeper_duty()
 * @param array[] $site ws_assist_site_never_named()
 * @return string HTML, '' for a duty that changes nothing
 */
function ws_keeper_allow_touch_html($duty, $site = array())
{
    $lines = ws_keeper_touch_lines($duty);
    $held = $lines ? ws_keeper_allow_touch_held($duty) : array();
    $rows = '';
    $on = 0;

    foreach ($lines as $line) {
        $on += $line['off'] ? 0 : 1;
        $rows .= ws_keeper_allow_switch_html('ws-keeper-may-' . $duty['key'] . '-no-' . $line['key'], 'gray', 'bi-slash-circle', $line['label'],
            isset($held[$line['key']]) ? lang(array('string' => 'It holds back what stands above: {var:1}. Off: this duty may change it.', 'vars' => implode(', ', $held[$line['key']]))) : lang('I leave these as they are. Off: this duty may change them.'),
            !$line['off'], ' data-touch="' . h($line['key']) . '"', isset($held[$line['key']]));
    }

    $listed = '';

    foreach ($site as $entry) {
        $listed .= '<span class="pg-pill pg-tone-gray max-w-100"><span class="text-truncate">' . h($entry['label']) . '</span></span>';
    }

    if ($listed !== '') {
        $listed = '<div class="mb-5" data-ws-keeper-site-never><div class="pg-group-label mb-2">' . h(lang('The site\'s list')) . '</div><div class="d-flex flex-wrap gap-2">' . $listed . '</div></div>'
            . '<div class="pg-group-label mb-2">' . h(lang('Added for this duty')) . '</div>';
    }

    return ($rows === '') ? '' : pg_sub_fold(lang('Do not touch'), lang(array('string' => '{var:1} of {var:2} on', 'vars' => array($on, count($lines)))),
        $listed . '<p class="pg-text-2">' . h(lang('These hold whatever else is allowed. Turn one off only where this duty has to change it.')) . '</p><div class="pg-set-fold">' . $rows . '</div>', '', (bool) $held);
}

/**
 * What a duty is, as facts under their names: what it does, when it wakes,
 * what it reads and proposes, how it tells. Reads the catalogues.
 *
 * @param array         $viewer
 * @param array         $duty ws_keeper_duty(), one it can do
 * @param string[]|null $acts what it does by itself, by the plan's names;
 *                            null where its switches say it
 * @return string HTML
 */
function ws_keeper_allow_facts_html($viewer, $duty, $acts)
{
    $row = function ($label, $html) {
        return ($html !== '') ? '<div class="ws-keeper-fact"><dt>' . h($label) . '</dt><dd>' . $html . '</dd></div>' : '';
    };
    $named = function ($list) {
        return h(implode(', ', array_map('ws_keeper_named', $list)));
    };
    $outside = $duty['web_search'] ? array(lang('Web search')) : array();

    foreach ($duty['mcp'] as $server) {
        $outside[] = $server['name'] . ' (' . implode(', ', array_keys($server['tools'])) . ')'
            . (($acts === null) ? '' : ' · ' . (in_array($server['id'], $duty['services'], true) ? lang('receives what the run knows') : lang('not used: it waits for your tick')));
    }

    $proposes = array_merge(array_keys($duty['areas'], 'propose', true), $duty['asks'] ?? array());
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_room.php');

    return '<dl class="ws-keeper-facts">'
        . $row(lang('What I do'), h($duty['does']))
        . $row(lang('When I wake'), implode('<br>', array_map(function ($wake) use ($viewer) {
            return h(ws_keeper_wake_text($viewer, $wake));
        }, $duty['wakes'])))
        . $row(lang('What I read'), $named(array_merge(array_keys($duty['areas']), $duty['reads'])))
        . $row(lang('Read outside the site'), h(implode(', ', array_merge($outside, $duty['web'])) . (($duty['web'] && ws_keeper_duty_reads_apart($duty)) ? ' · ' . lang('each reading costs one more call to the assistant') : '')))
        . ($duty['pictures'] ? $row(lang('Whose pictures I may use'), h(implode(', ', array_map('ws_assist_outside_address_label', $duty['pictures'])))) : '')
        . $row(lang('What I propose, and you decide'), $named($proposes))
        . $row(lang('In the Workspace'), implode('<br>', array_map('h', ws_keeper_room_said($duty))))
        . (($acts !== null) ? $row($acts ? lang('What I do by myself') : lang('What I change'), $acts ? $named($acts) : h($proposes ? lang('Nothing by myself.') : lang('Nothing. I only look and tell you.'))) : '')
        . (($acts !== null) ? $row(lang('What I also do after reading from outside'), implode('<br>', array_map(function ($entry) {
            return h(ws_keeper_alone_text($entry));
        }, $duty['alone']))) : '')
        . $row(lang('What I do not touch'), h(implode(', ', array_column(array_filter(($acts === null) ? array() : ws_keeper_touch_lines($duty), function ($line) {
            return !$line['off'];
        }), 'label'))))
        . $row(lang('How I tell you'), h(ws_keeper_report_said($duty)))
        . $row(lang('What it takes'), h(ws_keeper_cost_said(ws_keeper_cost_expected($duty))))
        . '</dl>';
}

/**
 * How a duty tells, in words: where the summary does and the duty changes
 * pages by itself, that those come with it. Pure but for lang().
 *
 * @param array $duty ws_keeper_duty()
 * @return string
 */
function ws_keeper_report_said($duty)
{
    if ($duty['report'] === 'at_once') {
        return lang('By e-mail at once');
    }

    return lang('In the summary by e-mail') . (in_array('apply', $duty['areas'], true)
        ? ' · ' . lang('what I change by myself is told there too, and at once only after I read words from outside the site') : '');
}

/**
 * The notes that say why a right to publish was not given, or what cannot be
 * translated: the duty then does not do what its words ask, so they stand
 * open on its card. Pure.
 *
 * @param array[] $notes code, about
 * @return array[]
 */
function ws_keeper_allow_held($notes)
{
    return array_values(array_filter($notes, function ($note) {
        return in_array($note['code'] ?? '', array('unread', 'untranslated'), true) || (in_array($note['about'] ?? '', array('publish', 'after_web'), true) && (($note['code'] ?? '') !== 'words'));
    }));
}

/**
 * What the duty that follows sources spends: the site looks at the addresses
 * itself, so only a wake that finds something new costs. Pure but for lang().
 *
 * @param array $duty ws_keeper_duty()
 * @return string HTML, '' for every other duty
 */
function ws_keeper_allow_news_html($duty)
{
    return ($duty['ready'] !== WS_KEEPER_NEWS) ? '' : '<p class="pg-text-meta mb-0">' . h(lang(array(
        'string' => 'A wake that finds nothing new costs nothing. One that does costs about {var:1} tokens, so a day costs up to {var:2} if every wake finds something.',
        'vars'   => array(pg_format_number($duty['tokens_run'], 0), pg_format_number($duty['tokens_day'], 0)),
    ))) . '</p>';
}

/**
 * What a duty asks of the keeper's day where that is much: more than the
 * whole share, so that it never begins by itself; all of it; more than the
 * duties before it leave. One that reads addresses and whose run may come to
 * its most is told what becomes of those it does not reach. Pure but for lang().
 *
 * @param array $duty      ws_keeper_duty()
 * @param array $allowance ws_keeper_allowance(): day, run_tokens; empty where they are not known
 * @return string '' for nothing to say
 */
function ws_keeper_allow_tokens_said($duty, $allowance)
{
    $day = (int) ($allowance['day'] ?? 0);
    $tokens = (int) $duty['tokens_run'];
    $said = $duty['fits'] ? '' : lang('It needs more tokens than are left of the keeper\'s share of the day, so it will not run every time. “Its share of the day, in percent” on the Site keeper\'s page raises that.');

    if (($day > 0) && ($tokens > $day)) {
        return lang('One run of this duty needs more tokens than the keeper\'s whole share of the day, so it does not begin by itself. “Its share of the day, in percent” on the Site keeper\'s page raises that.');
    }

    if (($day > 0) && ($tokens === $day)) {
        $said = lang('This duty asks for the whole of the keeper\'s share of the day, so it begins only on a day when nothing of it is used yet.');
    }

    $reads = !empty($duty['web']) || !empty($duty['after_web']) || ($duty['ready'] === 'blog');
    $most = ($day > 0) ? min($day, (int) ($allowance['run_tokens'] ?? $day)) : 0;

    return trim($said . (($reads && ($most > 0) && ($tokens >= $most))
        ? ' ' . lang('Where the tokens do not reach, the last addresses are not checked that day, and nothing of them is published.') : ''));
}

/**
 * The card of one duty.
 *
 * @param array  $viewer
 * @param array  $duty      ws_keeper_duty(), one it can do
 * @param string $assistant its name
 * @param array|null $job   the person's last rehearsal of it
 * @param bool   $proposes  the keeper does nothing by itself: no switch asks about that
 * @param array  $off       the duty's of ws_keeper_plan_unticked()
 * @param array  $allowance ws_keeper_allow_tokens_said()
 * @return string HTML
 */
function ws_keeper_allow_duty_html($viewer, $duty, $assistant, $job = null, $proposes = false, $off = array(), $allowance = array())
{
    $tokens = ws_keeper_allow_tokens_said($duty, $allowance);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
    $id = 'ws-keeper-allow-' . $duty['key'];
    $duty['notes'] = ws_keeper_notes_left($duty);
    $name = ($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80);
    $shown = $proposes ? ws_keeper_duty_proposing($duty) : $duty;
    $changes = $proposes ? '' : ws_keeper_allow_changes_html($duty, $off);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_languages.php');
    $held = ws_keeper_allow_held($duty['notes']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
    $unfilled = ws_keeper_article_unfilled_lines($duty);
    $notes = array_filter(array_merge($duty['cannot'], array_map('ws_keeper_note_text', array_udiff($duty['notes'], $held, function ($a, $b) {
        return strcmp(serialize($a), serialize($b));
    }))), 'strlen');

    return '<section class="pg-card-inner ws-keeper-may" data-ws-keeper-may="' . h($duty['key']) . '" aria-labelledby="' . h($id) . '-name">'
        . '<div class="ws-keeper-may-head"><h3 class="pg-title-status mb-0" id="' . h($id) . '-name">' . h($name) . '</h3>'
        . '<label class="pg-text-2" for="' . h($id) . '">' . h(lang('Allow')) . '</label><input type="checkbox" class="pg-switch" id="' . h($id) . '" aria-describedby="' . h($id) . '-name" data-ws-keeper-duty-on checked></div>'
        . '<div data-ws-keeper-may-body>'
        . ws_keeper_allow_facts_html($viewer, $shown, ($changes === '') ? array() : null)
        . (($changes !== '') ? '<div class="pg-group-label ws-keeper-may-label">' . h(lang('What I do by myself')) . '</div><div class="pg-set-fold">' . $changes . '</div>' : '')
        . ws_keeper_services_html($duty)
        . ws_keeper_allow_alone_html($shown, $off)
        . ws_keeper_allow_touch_html($duty, function_exists('ws_assist_site_never_named') ? ws_assist_site_never_named($viewer) : array())
        . ($proposes ? '' : ws_keeper_allow_publishing_html($duty))
        . ($held ? '<div class="alert theme-warning small py-3 mb-0" data-ws-keeper-held>' . implode('<br>', array_map(function ($note) use ($viewer) {
            return h(ws_keeper_note_text($note)) . (($note['code'] === 'untranslated') ? ws_keeper_translated_link($viewer, preg_match('/^form:(\d+) /', (string) $note['about'], $form) ? (int) $form[1] : 0) : '');
        }, $held)) . '</div>' : '')
        . ($unfilled ? '<div class="alert theme-warning small py-3 mb-0">' . implode('<br>', array_map('h', $unfilled)) . '</div>' : '')
        . (($notes) ? pg_sub_fold(lang('What was left out, and why'), (string) count($notes), '<ul class="mb-0 ps-5">' . implode('', array_map(function ($note) {
            return '<li>' . h($note) . '</li>';
        }, $notes)) . '</ul>') : '')
        . (($tokens === '') ? '' : '<div class="alert theme-warning small py-3 mb-0">' . h($tokens) . '</div>')
        . ws_keeper_allow_news_html($duty)
        . '<p class="pg-text-meta mb-0">' . h(lang(array('string' => 'This duty\'s words and what I read go to {var:1}. I wake at most about {var:2} time{suffix:1} in a day.', 'vars' => array($assistant, $duty['runs_day']), 'suffix' => ($duty['runs_day'] === 1) ? '' : 's'))) . '</p>'
        . ws_keeper_rehearsal_place_html($viewer, $duty, $job) . '</div></section>';
}

/**
 * A duty that cannot be done, with its reasons.
 *
 * @param array $duty
 * @return string HTML
 */
function ws_keeper_allow_not_html($duty)
{
    $lines = '';

    foreach (array_filter(array_merge($duty['cannot'], array_map('ws_keeper_note_text', $duty['notes'])), 'strlen') as $line) {
        $lines .= '<span class="pg-value-row-line">' . h($line) . '</span>';
    }

    return '<div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . h(($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80)) . '</span>' . $lines . '</span></div>';
}

/**
 * What a changed plan asks beyond what is allowed now.
 *
 * @param array   $viewer
 * @param array[] $asks      ws_keeper_plan_difference()
 * @param string  $assistant
 * @return string HTML
 */
function ws_keeper_allow_new_html($viewer, $asks, $assistant)
{
    $lines = '';

    foreach ($asks as $item) {
        $lines .= '<li class="pg-effect pg-effect-info"><i class="bi bi-plus-circle-fill" aria-hidden="true"></i><div>' . h(ws_keeper_difference_text($viewer, $item, $assistant))
            . (($item['duty'] !== '') ? '<span class="pg-effect-line">' . h($item['duty']) . '</span>' : '') . '</div></li>';
    }

    return ($lines !== '') ? '<div><div class="pg-group-label mb-3">' . h(lang('New since you last allowed it')) . '</div><ul class="pg-card-inner pg-effects">' . $lines . '</ul></div>' : '';
}

/**
 * What is allowed now and goes once the plan is allowed, said before the
 * duties: a note among the others would be missed.
 *
 * @param array $viewer
 * @param array $allowed  ws_keeper_plan()
 * @param array $plan     the proposal
 * @param bool  $proposes the keeper does nothing by itself
 * @return string HTML
 */
function ws_keeper_allow_lost_html($viewer, $allowed, $plan, $proposes)
{
    foreach ($proposes ? array_keys($plan['duties']) : array() as $at) {
        $plan['duties'][$at] = ws_keeper_duty_proposing($plan['duties'][$at]);
    }

    foreach ($proposes ? array_keys($allowed['duties']) : array() as $at) {
        $allowed['duties'][$at] = ws_keeper_duty_proposing($allowed['duties'][$at]);
    }

    $lines = array();

    foreach (ws_keeper_plan_lost($allowed, $plan) as $item) {
        $lines[] = '<li class="pg-effect pg-effect-go"><i class="bi bi-dash-circle-fill" aria-hidden="true"></i><div>' . h(ws_keeper_lost_text($viewer, $item, ws_keeper_plan_duty($plan, $item['key'])))
            . '<span class="pg-effect-line">' . h($item['duty']) . '</span></div></li>';
    }

    return $lines ? '<div data-ws-keeper-lost><div class="pg-group-label mb-3">' . h(lang('Allowed now, and gone with this plan')) . '</div><ul class="pg-card-inner pg-effects">' . implode('', array_unique($lines)) . '</ul></div>' : '';
}

/**
 * What no permission ever holds, in the open. Pure but for lang().
 *
 * @return string HTML
 */
function ws_keeper_allow_never_html()
{
    $lines = '';

    foreach (ws_keeper_never_topics() as $label) {
        $lines .= '<li class="pg-effect pg-effect-go"><i class="bi bi-x-circle-fill" aria-hidden="true"></i><div>' . h($label) . '</div></li>';
    }

    return '<div><div class="pg-group-label mb-3">' . h(lang('It never touches these, whatever is allowed')) . '</div><ul class="pg-card-inner pg-effects ws-keeper-never">' . $lines . '</ul></div>';
}

/**
 * Where it reports, and the trial week before the first permission.
 *
 * @param array $viewer
 * @param array $plan
 * @param bool  $first nothing was allowed yet
 * @return string HTML
 */
function ws_keeper_allow_reports_html($viewer, $plan, $first)
{
    $options = '<option value="0">' . h(lang('Choose a channel')) . '</option>';
    $public = '';

    // Whether one may be is asked as it is allowed (ws_site_keeper_channel_refusal()):
    // it reads each channel's guests.
    foreach (ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP) as $channel) {
        if (!in_array((string) $channel['kind'], array('public', 'private'), true)) {
            continue;
        }

        $note = ws_site_keeper_channel_note($channel);
        $public = ($note !== '') ? $note : $public;
        $options .= '<option value="' . (int) $channel['id'] . '"' . (($note !== '') ? ' data-public' : '') . (((int) $channel['id'] === $plan['report_channel']) ? ' selected' : '') . '>#' . h($channel['name']) . '</option>';
    }

    return '<div><div class="pg-group-label mb-3">' . h(lang('Where it tells you')) . '</div><div class="ws-keeper-reports">'
        . '<div><label class="pg-field-label" for="ws-keeper-report-to">' . h(lang('E-mail addresses')) . '</label><input type="text" class="pg-input" id="ws-keeper-report-to" value="' . h(implode(', ', $plan['report_to'])) . '" autocomplete="off" aria-describedby="ws-keeper-report-to-help">'
        . '<p class="pg-field-help mb-0" id="ws-keeper-report-to-help">' . h(lang('It writes to these addresses and adds none by itself. Put a comma between two.')) . '</p></div>'
        . '<div><label class="pg-field-label" for="ws-keeper-report-channel">' . h(lang('Workspace channel')) . '</label><select class="pg-input" id="ws-keeper-report-channel" aria-describedby="ws-keeper-report-channel-help">' . $options . '</select>'
        . '<p class="pg-field-help mb-0" id="ws-keeper-report-channel-help">' . h(lang('Its work and what waits for you stand here as cards.')) . ' <span data-ws-keeper-public hidden>' . h($public) . '</span></p></div>'
        . '</div></div>'
        . ($first ? '<div class="pg-set-fold">' . ws_keeper_allow_switch_html('ws-keeper-trial', 'teal', 'bi-hourglass-split', lang('Try for a week first'), lang('For seven days it changes nothing; you see what it would do.'), true, ' data-ws-keeper-trial') . '</div>' : '');
}

/**
 * After "Allow and start", the duties that are allowed and yet do not start,
 * with the reason of each. Pure but for lang().
 *
 * @param array $plan
 * @param array $stopped duty key => why
 * @return string HTML
 */
function ws_keeper_allow_stopped_html($plan, $stopped)
{
    $rows = '';

    foreach ($plan['duties'] as $duty) {
        if (isset($stopped[$duty['key']])) {
            $rows .= '<div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . h(($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80)) . '</span><span class="pg-value-row-line">' . h($stopped[$duty['key']]) . '</span></span></div>';
        }
    }

    return ws_keeper_setup_card_html(lang('It is allowed, but not every duty has started'), lang('Put these right, then allow the duties again.'),
        '<div class="pg-card-inner">' . $rows . '</div>',
        '<a class="pg-button pg-button-ghost" href="site_keeper.php">' . h(lang('Close')) . '</a><a class="pg-button pg-button-fill" href="site_keeper.php?step=2">' . h(lang('Change the duties')) . '</a>');
}

/**
 * "Allow and start": what the person was shown, less what they turned off.
 *
 * @param array $viewer
 * @param array $request mark, off, on, pages (ws_keeper_page_chosen()), trial, report_to (text), channel_id, alone (true from a
 *                       step that showed the work by itself: one opened before says so by leaving it out)
 * @param int   $now
 * @return array ws_action_ok() or ws_action_error(), with the mark that is good now
 */
function ws_keeper_allow_action($viewer, $request, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');

    $keeper = ws_site_keeper();
    $mark = is_string($request['mark'] ?? null) ? $request['mark'] : '';
    $proposed = ($keeper && $keeper['living']) ? ws_keeper_proposal($keeper, $mark, $now) : null;

    if (!$proposed) {
        return ws_action_error(lang('What you were shown has changed since, or is more than a day old. Look at the plan again.'));
    }

    $plan = $proposed['plan'];
    $off = is_array($request['off'] ?? null) ? $request['off'] : array();
    $left = array_filter(ws_keeper_plan_narrow($plan, $off)['duties'], function ($duty) {
        return $duty['can'];
    });

    if (!$left) {
        return ws_action_error(lang('Leave at least one duty on.'));
    }

    foreach ($left as $duty) {
        $given = $off['duties'][$duty['key']] ?? null;

        if (is_array($given) && ws_keeper_publish_day_large($given['publish_day'] ?? null)) {
            return ws_action_error(lang(array('string' => '{var:1} is too large.', 'vars' => '“' . lang('How many I publish by myself in a day') . '”')));
        }
    }

    $typed = preg_split('/[\s,;]+/', is_string($request['report_to'] ?? null) ? $request['report_to'] : '', -1, PREG_SPLIT_NO_EMPTY);
    $to = ws_scheduled_draft_addresses($typed);

    foreach ($typed as $address) {
        if (!ws_scheduled_draft_addresses(array($address))) {
            return ws_action_error(lang(array('string' => '“{var:1}” is not an e-mail address.', 'vars' => $address)));
        }
    }

    if (!$to) {
        return ws_action_error(lang('Write the e-mail address it reports to.'));
    }

    $channel = ws_scheduled_draft_int($request['channel_id'] ?? 0);
    $refused = ws_site_keeper_channel_refusal($viewer, $channel);
    $refused = ($refused !== '') ? $refused : ws_site_keeper_channel_assistant_refusal($plan['assistant'], $channel);

    if ($refused !== '') {
        return ws_action_error($refused);
    }

    $chosen = ws_keeper_page_chosen($viewer, $plan, $request['pages'] ?? null, $off);

    if ($chosen['error'] !== '') {
        return ws_action_error($chosen['error']);
    }

    $plan = $chosen['plan'];
    $off = $chosen['off'];

    // The addresses, the channel and the page new pages are copies of are the
    // person's own, given beside the plan: they are kept in it first, so that
    // the mark covers them too.
    if (($plan !== $proposed['plan']) || ($to !== $plan['report_to']) || ($channel !== $plan['report_channel'])) {
        $kept = ws_keeper_propose($viewer, array('report_to' => $to, 'report_channel' => $channel) + $plan, $now);

        if (!$kept['ok']) {
            return ws_action_error($kept['error']);
        }

        $mark = $kept['mark'];
    }

    $id = ws_model_agent_id_of($plan['assistant']);
    $lists = ws_keeper_lists($viewer, $plan['assistant'], ($id > 0) ? ws_model_agent_row($id) : null);
    $done = ws_keeper_allow($viewer, $mark, $off, $lists, $now, !empty($request['trial']), $request['on'] ?? array(), ($request['alone'] ?? null) === true);

    if (!$done['ok']) {
        return array('mark' => $mark) + ws_action_error($done['error']);
    }

    return ws_action_ok($done['stopped'] ? array('html' => ws_keeper_allow_stopped_html($plan, $done['stopped'])) : array('url' => 'site_keeper.php'));
}
