<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's plan: one entry a duty, saying what the duty
 * reads, changes, wakes on and reports. It is made of the parts of the
 * "Complete with an assistant" flow box (assist_areas.php, assist_outside.php),
 * the change catalogue (ws_change_types()) and the scheduler's rules, and
 * holds no list of its own of any of them. This file is the plan's shape, the
 * check of an assistant's answer against the site's lists, the cut to what
 * the person who allows it holds, the estimate, and the difference of two
 * plans. What a plan does not name is not allowed: a missing area is off, a
 * kind of record outside the areas is not read.
 *
 * Nothing here reads the database or the clock; site_keeper_plan_ask.php
 * asks the assistant and reads the site's lists. A caller loads this file
 * itself.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_alone_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_stands.php');

/** The shape of a plan; one of another version is no plan. */
define('WS_KEEPER_PLAN_VERSION', 1);

/** The ready duty that follows the addresses a person lists (site_keeper_news.php). */
define('WS_KEEPER_NEWS', 'news');

/** What a plan and an entry hold at most. */
define('WS_KEEPER_DUTIES_MAX', 20);
define('WS_KEEPER_DUTY_TEXT_MAX', 4000);
define('WS_KEEPER_WAKES_MAX', 3);

/** A duty's key at most: its flow's box is named "d_" and the key, in 32 characters. */
define('WS_KEEPER_KEY_MAX', 30);

/** What the assistant says it cannot do, and the site's notes, of one entry. */
define('WS_KEEPER_CANNOT_MAX', 5);
define('WS_KEEPER_NOTES_MAX', 60);

/** Tokens a run: the least a plan may hold (the most is the box's); where the assistant gives none, WS_KEEPER_DUTY_TOKENS. */
define('WS_KEEPER_RUN_TOKENS_MIN', 1000);

/** Tokens a record opened in a run, for a duty over a list: how it was measured stands in site-keeper-ceilings.md. */
define('WS_KEEPER_RECORD_TOKENS', 2500);

/** Runs a day an event is counted for when the assistant gives none, and the most. */
define('WS_KEEPER_EVENTS_DAY_GUESS', 10);
define('WS_KEEPER_EVENTS_DAY_MAX', 1000);

/**
 * May a keeper delete records of a kind, once the permission names it? Only
 * the site's own keeper (Pinegrap AI, a model assistant), never an outside
 * agent, and only what goes to the Recycle Bin: a deletion for good is
 * refused for everybody. Asked again at a run, as a site may lose its bin.
 *
 * @param string        $assistant ai, model:<id>, or an outside one
 * @param string        $type
 * @param callable|null $bin_of    ws_change_bin_of() by default
 * @return bool
 */
function ws_keeper_may_delete($assistant, $type, $bin_of = null)
{
    if (!ws_keeper_reading('match', '/^(ai|model:[1-9][0-9]*)$/', $assistant, $read)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

    return call_user_func($bin_of ?? 'ws_change_bin_of', (string) $type) === 'site';
}

/**
 * What no permission ever holds, by topic, with its words. Pure but for
 * lang().
 *
 * @return array topic => label
 */
function ws_keeper_never_topics()
{
    return array(
        'keeper'   => lang('The keeper\'s own permission, share, report addresses and security test'),
        'people'   => lang('People\'s accounts, roles and rights'),
        'secrets'  => lang('Keys, secrets and passwords'),
        'licence'  => lang('The licence'),
        'settings' => lang('Site settings, the firewall and security'),
        'updates'  => lang('Software updates'),
        'backups'  => lang('Backups'),
        'sites'    => lang('Another site'),
        'deletion' => lang('A deletion for good, and any deletion by an outside agent'),
        'payments' => lang('Buying or paying outside the site'),
        'mails'    => lang('Whom a product\'s mails are copied to, and the page such a mail carries'),
    );
}

/**
 * The topic of ws_keeper_never_topics() a kind of record falls under, '' for
 * none. Pure.
 *
 * @param string $type
 * @return string
 */
function ws_keeper_never_of($type)
{
    $kinds = array('user' => 'people', 'user_account' => 'people', 'setting' => 'settings');

    return $kinds[(string) $type] ?? '';
}

/** The name a permission holds the publication of a record under. */
if (!defined('WS_KEEPER_PUBLISH_NAME')) {
    define('WS_KEEPER_PUBLISH_NAME', 'form.update.complete');
}

/**
 * Does an entry name the publication of records together with the collections
 * it is for? What the duty made itself is published there whatever the site's
 * "Jobs that cannot be undone" says (ws_keeper_publishes_own()). Pure.
 *
 * @param array|null $duty ws_keeper_duty()
 * @return bool
 */
function ws_keeper_publish_placed($duty)
{
    return is_array($duty) && !empty($duty['can']) && in_array(WS_KEEPER_PUBLISH_NAME, (array) ($duty['tier3'] ?? array()), true)
        && !empty($duty['scope'][ws_assist_area_of('form', 'update')]['forms']);
}

/**
 * Does a change stand in a permission by its name alone, never by its area's
 * level? A tier 3 change (ws_assist_change_tier(), as the job's gate asks)
 * and what is asked of a person every time: a product put on sale, an offer
 * switched (ws_change_asks_always()), a submission completed. Pure but for
 * the catalogue.
 *
 * @param string     $type
 * @param string     $action
 * @param string[]   $fields
 * @param array|null $types  ws_change_types()
 * @return bool
 */
function ws_keeper_by_name($type, $action, $fields, $types = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

    return (ws_assist_change_tier($type, $action, $fields, $types) >= WS_TIER_IRREVERSIBLE) || ws_change_asks_always($type, $action, $fields, $types)
        || ws_change_form_waits($type, $action, $fields);
}

/**
 * The changes a permission holds by name (ws_keeper_by_name()), read from the areas' kinds and
 * the catalogue: "product.update.price", or "<kind>.<action>" where the whole
 * action is one. Left out: a field that holds an e-mail address, since a
 * keeper adds no recipient, what no permission holds, and a deletion that
 * ws_keeper_may_delete() refuses. Pure but for the catalogue and the bin.
 *
 * @param string        $assistant
 * @param array|null    $types  ws_change_types()
 * @param callable|null $bin_of ws_change_bin_of() by default
 * @return array name => type, action, field, area, label, tier
 */
function ws_keeper_tier3_names($assistant, $types = null, $bin_of = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $out = array();

    foreach (ws_assist_area_rows() as $area => $row) {
        foreach ($row['ready'] ? $row['kinds'] : array() as $type => $actions) {
            if (!isset($types[$type]) || (ws_keeper_never_of($type) !== '')) {
                continue;
            }

            $kind = $types[$type];

            if (in_array('delete', (array) $kind['actions'], true) && ws_keeper_may_delete($assistant, $type, $bin_of)) {
                $actions[] = 'delete';
            }

            foreach ($actions as $action) {
                if (ws_keeper_by_name($type, $action, array(), $types)) {
                    $out[$type . '.' . $action] = array('tier' => WS_TIER_IRREVERSIBLE, 'type' => $type, 'action' => $action, 'field' => '', 'area' => $area, 'label' => (string) $kind['label'] . (($action === 'delete') ? ' · ' . lang('Delete') : ''));
                    continue;
                }

                $fields = (array) ($kind['fields'] ?? array()) + (($action === 'create') ? (array) ($kind['create'] ?? array()) : array());

                foreach ($fields as $field => $spec) {
                    if (!ws_keeper_by_name($type, $action, array($field), $types) || (strpos((string) $field, 'email') !== false)) {
                        continue;
                    }

                    $out[$type . '.' . $action . '.' . $field] = array('tier' => ws_assist_change_tier($type, $action, array($field), $types), 'type' => $type, 'action' => $action, 'field' => (string) $field, 'area' => $area,
                        'label' => $kind['label'] . ' · ' . ($spec[2] ?? $field));
                }
            }
        }
    }

    return $out;
}

/**
 * How often a duty may wake: the scheduler's rhythms less the single one,
 * which the keeper sets by itself, and the yearly one. Pure but for the
 * labels.
 *
 * @return string[]
 */
function ws_keeper_repeats()
{
    return array_values(array_diff(array_keys(ws_scheduled_repeats()), array('none', 'yearly')));
}

/**
 * A wake as the plan keeps it, null when it is none: a repeating time (the
 * scheduler's rule without its first day, which is set as the permission is
 * given) or something that happens on the site. Pure.
 *
 * @param mixed $wake
 * @return array|null
 */
function ws_keeper_wake($wake)
{
    $wake = is_array($wake) ? $wake : array();
    $type = is_string($wake['type'] ?? null) ? $wake['type'] : '';
    $number = function ($key) use ($wake) {
        return max(0, ws_scheduled_draft_int($wake[$key] ?? 0));
    };

    if ($type === 'event') {
        $event = is_string($wake['event'] ?? null) ? $wake['event'] : '';

        return ws_keeper_reading('match', '/^[a-z][a-z0-9_.]{0,63}$/', $event, $read) ? array('type' => 'event', 'event' => $event, 'status' => ws_scheduled_draft_line($wake['status'] ?? '', 32),
            'page_id' => $number('page_id'), 'channel_id' => $number('channel_id')) : null;
    }

    $repeat = is_string($wake['repeat'] ?? null) ? $wake['repeat'] : '';

    if (($type !== 'at') || !in_array($repeat, ws_keeper_repeats(), true)) {
        return null;
    }

    $bounds = array('minutes' => array(WS_SCHEDULED_MIN_MINUTES, 720), 'hourly' => array(1, 24), 'weekly' => array(1, 52), 'workdays' => array(1, 1));
    $bounds = $bounds[$repeat] ?? array(1, 365);
    $out = array('type' => 'at', 'repeat' => $repeat, 'every' => max($bounds[0], min($bounds[1], $number('every'))));
    $steps = in_array($repeat, array('minutes', 'hourly'), true);
    $out['time'] = ws_scheduled_draft_clock($wake['time'] ?? '', $steps ? '00:00' : '09:00');

    if ($repeat === 'weekly') {
        $out['days'] = ws_scheduled_draft_days($wake['days'] ?? array()) ?: array(1);
    } elseif ($repeat === 'monthly') {
        $out['day'] = max(1, min(31, $number('day')));
    }

    return $out;
}

/**
 * A duty's key, '' when it is none: a longer one is refused and not cut, as
 * two cut ones could be the same. Pure.
 *
 * @param mixed $key
 * @return string
 */
function ws_keeper_key($key)
{
    $key = is_scalar($key) ? (string) $key : '';

    return ((strlen($key) <= WS_KEEPER_KEY_MAX) && ws_keeper_reading('match', '/^[a-z0-9]+$/D', $key, $read)) ? $key : '';
}

/**
 * Whether a duty may hold an area at all. A page's design is held by the
 * ready duty "Mend the pages" alone, whatever another duty's words ask, and a
 * new form by none, as only a person with the right to design pages makes one
 * and nothing lets the keeper through. Every plan, a stored one too, is read
 * through ws_keeper_duty(), which asks here. Pure.
 *
 * @param string $area
 * @param string $ready the ready duty it was made from, '' for a written one
 * @return bool
 */
function ws_keeper_area_open($area, $ready)
{
    return ((string) $area !== 'form_new') && (((string) $area !== 'page_design') || ((string) $ready === 'mend_pages'));
}

/**
 * How many a duty publishes by itself in a day, as it was written or stored:
 * no ceiling, and 1 for whatever is no whole number of 1 or more. Pure.
 *
 * @param mixed $value
 * @return int
 */
function ws_keeper_publish_day($value)
{
    $value = is_string($value) ? trim($value) : $value;

    if (!is_numeric($value) || ((float) $value < 1) || ws_keeper_publish_day_large($value) || ((float) $value != floor((float) $value))) {
        return 1;
    }

    return (int) $value;
}

/**
 * Is it a number larger than a whole number of PHP holds? An (int) of it
 * would be another number, so it is refused where a person writes it. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function ws_keeper_publish_day_large($value)
{
    $value = is_string($value) ? trim($value) : $value;
    $read = true;

    // Digits alone are compared as a whole number, the rest as the float PHP reads.
    if (is_string($value) && ws_keeper_reading('match', '/^\+?\d+$/', $value, $read)) {
        return filter_var(ltrim($value, '+0') ?: '0', FILTER_VALIDATE_INT) === false;
    }

    return !$read || (is_numeric($value) && !is_int($value) && ((float) $value >= (float) PHP_INT_MAX));
}

/**
 * One entry as the plan keeps it: every key there, each value of its kind, a
 * missing or unknown one the least it can be. Pure.
 *
 * @param mixed $duty
 * @return array
 */
function ws_keeper_duty($duty)
{
    $duty = is_array($duty) ? $duty : array();
    $list = function ($key, $max, $length) use ($duty) {
        $out = array();

        foreach (is_array($duty[$key] ?? null) ? $duty[$key] : array() as $value) {
            $value = ws_scheduled_draft_line($value, $length);

            if (($value !== '') && !in_array($value, $out, true)) {
                $out[] = $value;
            }
        }

        return array_slice($out, 0, $max);
    };
    // How a run reads the web rests on it, so one not read is no duty of words.
    ws_keeper_reading('match', '/\s+/u', is_scalar($duty['ready'] ?? '') ? ($duty['ready'] ?? '') : '', $read);
    $ready = ws_keeper_reading('replace', '/[^a-z0-9_]/', ws_scheduled_draft_line($duty['ready'] ?? '', 32), $read, '');
    $out = array(
        'key'     => ws_keeper_key($duty['key'] ?? ''),
        'ready'   => $ready,
        'text'    => ws_scheduled_draft_text($duty['text'] ?? '', WS_KEEPER_DUTY_TEXT_MAX),
        'name'    => ws_scheduled_draft_line($duty['name'] ?? '', 80),
        'does'    => ws_scheduled_draft_line($duty['does'] ?? '', 500),
        'can'     => $read && (($duty['can'] ?? null) === true),
        'cannot'  => $list('cannot', WS_KEEPER_CANNOT_MAX, 200),
        'notes'   => array(),
        'wakes'   => array(),
        'areas'   => array(),
        'scope'   => ws_assist_scope_normalize($duty['scope'] ?? null),
        'publish' => (($duty['publish'] ?? null) === true),
        // Its own articles and pages, also after the web (site_keeper_after_web.php).
        'after_web' => (($duty['after_web'] ?? null) === true),
        // Publishes in the quiet hours too.
        'at_night' => (($duty['at_night'] ?? null) === true),
        // How many it publishes by itself in a day.
        'publish_day' => ws_keeper_publish_day($duty['publish_day'] ?? 1),
        // Turned on by a person alone (ws_keeper_plan_switched()).
        'outside_texts' => (($duty['outside_texts'] ?? null) === true),
        'tier3'   => $list('tier3', 100, 120),
        'reads'   => $list('reads', 50, 32),
        // Done alone after words from outside too (site_keeper_alone_list.php).
        'alone'   => ws_keeper_alone($duty['alone'] ?? null),
        'because' => array(),
        'web'     => ws_assist_outside_web_normalize($duty['web'] ?? null),
        // Of those, the ones a person ticked "its pictures may be used".
        'pictures' => array(),
        // The "Do not touch" lines a person took off for it (site_keeper_guards.php).
        'touch'   => array_values(array_intersect(array('legal', 'checkout', 'prices', 'home'), is_array($duty['touch'] ?? null) ? array_filter($duty['touch'], 'is_string') : array())),
        'web_search' => (($duty['web_search'] ?? null) === true),
        'mcp'     => array(),
        'report'  => (($duty['report'] ?? '') === 'at_once') ? 'at_once' : 'summary',
        'tokens_run' => max(WS_KEEPER_RUN_TOKENS_MIN, min(WS_ASSIST_TOKENS_MAX, ws_scheduled_draft_int($duty['tokens_run'] ?? 0) ?: WS_KEEPER_DUTY_TOKENS)),
        'guess'      => (($duty['guess'] ?? true) !== false),
        'events_day' => max(1, min(WS_KEEPER_EVENTS_DAY_MAX, ws_scheduled_draft_int($duty['events_day'] ?? 0) ?: WS_KEEPER_EVENTS_DAY_GUESS)),
        'runs_day'   => max(0, ws_scheduled_draft_int($duty['runs_day'] ?? 0)),
        'tokens_day' => max(0, ws_scheduled_draft_int($duty['tokens_day'] ?? 0)),
        'fits'       => (($duty['fits'] ?? true) !== false),
    );

    if ($out['ready'] === WS_KEEPER_NEWS) {
        $out['pictures'] = array_values(array_intersect($out['web'], ws_assist_outside_web_normalize($duty['pictures'] ?? null)));
    }

    foreach (is_array($duty['wakes'] ?? null) ? $duty['wakes'] : array() as $wake) {
        $wake = ws_keeper_wake($wake);

        if (($wake !== null) && !in_array($wake, $out['wakes'], true) && (count($out['wakes']) < WS_KEEPER_WAKES_MAX)) {
            $out['wakes'][] = $wake;
        }
    }

    foreach (ws_assist_area_rows() as $area => $row) {
        $level = is_string($duty['areas'][$area] ?? null) ? $duty['areas'][$area] : 'off';

        if ($row['ready'] && ($level !== 'off') && in_array($level, ws_assist_area_levels($area), true) && ws_keeper_area_open($area, $out['ready'])) {
            $out['areas'][$area] = $level;
        }
    }

    // The page a new page is a copy of, named by a person alone: an assistant's
    // answer has none (ws_keeper_duty_check()).
    $out['template'] = in_array($out['areas']['page_new'] ?? 'off', array('propose', 'apply'), true) ? max(0, ws_scheduled_draft_int($duty['template'] ?? 0)) : 0;

    foreach (is_array($duty['because'] ?? null) ? $duty['because'] : array() as $about => $words) {
        $words = ws_scheduled_draft_line($words, 200);

        if ($words !== '') {
            $out['because'][(string) $about] = $words;
        }
    }

    foreach (is_array($duty['notes'] ?? null) ? $duty['notes'] : array() as $note) {
        if (is_array($note) && is_string($note['code'] ?? null) && (count($out['notes']) < WS_KEEPER_NOTES_MAX)) {
            $out['notes'][] = array('code' => substr($note['code'], 0, 20), 'about' => ws_scheduled_draft_line($note['about'] ?? '', 120));
        }
    }

    // A plan allowed while a new form was still offered says that it went.
    $gone = array('code' => 'hand', 'about' => 'form_new');

    if (in_array($duty['areas']['form_new'] ?? 'off', array('read', 'propose', 'apply'), true) && !in_array($gone, $out['notes'], true) && (count($out['notes']) < WS_KEEPER_NOTES_MAX)) {
        $out['notes'][] = $gone;
    }

    foreach (is_array($duty['mcp'] ?? null) ? $duty['mcp'] : array() as $server) {
        $id = is_array($server) ? ws_scheduled_draft_int($server['id'] ?? 0) : 0;
        $tools = array();

        foreach ((($id > 0) && is_array($server['tools'] ?? null)) ? $server['tools'] : array() as $name => $hash) {
            if (is_string($hash) && ($hash !== '')) {
                $tools[(string) $name] = $hash;
            }
        }

        if (!empty($tools) && (count($out['mcp']) < WS_ASSIST_OUTSIDE_MCP_MAX)) {
            $out['mcp'][] = array('id' => $id, 'name' => ws_scheduled_draft_line($server['name'] ?? '', 120), 'tools' => $tools);
        }
    }

    // The services a person ticked (site_keeper_services.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
    $out['services'] = ws_keeper_services($duty['services'] ?? null, $out['mcp']);

    return $out;
}

/**
 * A plan as it was stored, or null when it is none: a text that cannot be
 * read or a shape of another version allows nothing. Pure.
 *
 * @param mixed $plan the array, or its JSON
 * @return array|null v, assistant, report_to, report_channel, duties, tokens_day;
 *                    emergency (codes) where a person allowed one
 */
function ws_keeper_plan($plan)
{
    $plan = is_string($plan) ? json_decode($plan, true) : $plan;

    if (!is_array($plan) || (ws_scheduled_draft_int($plan['v'] ?? 0) !== WS_KEEPER_PLAN_VERSION) || !is_array($plan['duties'] ?? null)) {
        return null;
    }

    $out = array(
        'v'          => WS_KEEPER_PLAN_VERSION,
        'assistant'  => ws_scheduled_draft_line($plan['assistant'] ?? '', 32),
        'report_to'  => ws_scheduled_draft_addresses(is_array($plan['report_to'] ?? null) ? $plan['report_to'] : array()),
        // The channel the keeper reports in, 0 for none.
        'report_channel' => max(0, ws_scheduled_draft_int($plan['report_channel'] ?? 0)),
        'duties'     => array(),
        'tokens_day' => max(0, ws_scheduled_draft_int($plan['tokens_day'] ?? 0)),
    );
    $keys = array();

    foreach (array_slice($plan['duties'], 0, WS_KEEPER_DUTIES_MAX) as $duty) {
        $duty = ws_keeper_duty($duty);

        // An entry is found by its key: one without, or a second of the
        // same, is no entry.
        if (($duty['key'] !== '') && !isset($keys[$duty['key']])) {
            $keys[$duty['key']] = true;
            $out['duties'][] = $duty;
        }
    }

    // The emergency steps a person allowed: an entry only where there is one.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

    return ws_keeper_emergency_put($out, ws_keeper_emergency_of($plan));
}

/**
 * The entry of a duty with the plan's assistant, null when the plan has none
 * or leaves it out. Pure.
 *
 * @param array|null $plan ws_keeper_plan()
 * @param string     $key
 * @return array|null
 */
function ws_keeper_plan_duty($plan, $key)
{
    foreach ((array) ($plan['duties'] ?? array()) as $duty) {
        if (($duty['key'] === (string) $key) && $duty['can']) {
            // No duty changes a page that any duty of the plan copies.
            return $duty + array('assistant' => $plan['assistant'], 'templates' => array_values(array_unique(array_filter(array_column((array) $plan['duties'], 'template')))));
        }
    }

    return null;
}

/**
 * What an entry allows of a record's kind or a change: the area's level; a
 * kind in no area only when it is named under reads; a change that stands by
 * its name (ws_keeper_by_name()) only when it is named, else the change is not allowed. Publishing, "Do not touch" and
 * narrowing are the gate's own lines (ws_assist_gate_answer()). Pure but for
 * the catalogue and the bin.
 *
 * @param array|null $duty   ws_keeper_plan_duty()
 * @param string     $type
 * @param string     $action read, or the change's action
 * @param string[]   $fields the names of the fields a change writes
 * @param array|null $types  ws_change_types()
 * @param callable|null $bin_of ws_change_bin_of() by default
 * @return string off | read | propose | apply
 */
function ws_keeper_allows($duty, $type, $action, $fields = array(), $types = null, $bin_of = null)
{
    if (!is_array($duty) || empty($duty['can']) || (ws_keeper_never_of($type) !== '')) {
        return 'off';
    }

    $area = ws_assist_area_of($type, 'read');
    $read = ($area === '') ? (in_array((string) $type, $duty['reads'], true) ? 'read' : 'off') : (isset($duty['areas'][$area]) ? 'read' : 'off');
    $changes = ws_assist_area_of($type, $action);

    if (((string) $action === 'read') || ($read === 'off') || ($changes === '')
        || (((string) $action === 'delete') && !ws_keeper_may_delete($duty['assistant'] ?? '', $type, $bin_of))) {
        return $read;
    }

    $types = ($types === null) ? ws_change_types() : $types;

    if (ws_keeper_by_name($type, $action, $fields, $types)) {
        $named = in_array($type . '.' . $action, $duty['tier3'], true);

        if (!$named && ws_keeper_by_name($type, $action, array(), $types)) {
            return 'read';
        }

        foreach ($named ? array() : (array) $fields as $field) {
            if (ws_keeper_by_name($type, $action, array($field), $types) && !in_array($type . '.' . $action . '.' . $field, $duty['tier3'], true)) {
                return 'read';
            }
        }
    }

    return (string) ($duty['areas'][$changes] ?? 'off');
}

/**
 * Does an entry allow a tool of an MCP server as the server describes it now?
 * Only a server a person ticked for the duty (site_keeper_services.php).
 * A tool that came later, or whose definition changed since a person allowed
 * it, is outside the permission. Pure.
 *
 * @param array|null $duty      ws_keeper_plan_duty()
 * @param int        $server_id
 * @param array      $tool      its definition (ws_mcp_tools())
 * @return bool
 */
function ws_keeper_allows_tool($duty, $server_id, $tool)
{
    foreach ((array) ($duty['mcp'] ?? array()) as $server) {
        if (($server['id'] === (int) $server_id) && in_array($server['id'], (array) ($duty['services'] ?? array()), true)) {
            return hash_equals((string) ($server['tools'][(string) ($tool['name'] ?? '')] ?? ''), ws_keeper_tool_hash($tool));
        }
    }

    return false;
}

/**
 * The mark of an MCP tool's definition, whatever the order of its keys. Pure.
 *
 * @param array $tool ws_mcp_tools()
 * @return string
 */
function ws_keeper_tool_hash($tool)
{
    $sort = function ($value) use (&$sort) {
        if (is_array($value)) {
            $value = array_map($sort, $value);

            if (array_keys($value) !== range(0, count($value) - 1)) {
                ksort($value);
            }
        }

        return $value;
    };

    return hash('sha256', (string) json_encode($sort((array) $tool), JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * An entry's part of the settings of the assistant box
 * (ws_step_assist_normalize()): every area by name, as the box gives a
 * missing one its own default. Its switch for tier 3 is on only for a named
 * change that is one. Pure but for the catalogue.
 *
 * @param array      $duty  ws_keeper_duty()
 * @param array|null $types ws_change_types()
 * @return array areas, scope, tier3, publish, template, outside_texts, web,
 *               web_search, mcp
 */
function ws_keeper_duty_box($duty, $types = null)
{
    $weighs = array_filter($duty['tier3'], function ($name) use ($types) {
        $parts = explode('.', $name);

        return ws_assist_change_tier($parts[0], $parts[1] ?? '', isset($parts[2]) ? array($parts[2]) : array(), $types) >= WS_TIER_IRREVERSIBLE;
    });
    $areas = array();

    foreach (array_keys(ws_assist_area_rows()) as $area) {
        $areas[$area] = $duty['can'] ? (string) ($duty['areas'][$area] ?? 'off') : 'off';
    }

    return array(
        'areas'      => $areas,
        'scope'      => $duty['scope'],
        'tier3'      => $duty['can'] && !empty($weighs),
        'publish'    => $duty['can'] && ($duty['publish'] || $duty['after_web']),
        'template'   => $duty['can'] ? (int) ($duty['template'] ?? 0) : 0,
        'outside_texts' => $duty['can'] && $duty['outside_texts'],
        'web'        => $duty['can'] ? $duty['web'] : array(),
        'web_search' => $duty['can'] && $duty['web_search'],
        'mcp'        => $duty['can'] ? $duty['services'] : array(),
        // Of the kinds in no area the site's watchers are read by a key of
        // the box (watch_reads.php), which drops any other name.
        'reads'      => $duty['can'] ? $duty['reads'] : array(),
    );
}

/**
 * Do these words stand in the duty's text, whole words, whatever their case
 * and spacing? Pure.
 *
 * @param mixed     $words
 * @param string    $text
 * @param bool|null $read ws_keeper_reading(): false where they may stand there all the same
 * @return bool
 */
function ws_keeper_words_stand($words, $text, &$read = null)
{
    $fold = function ($value) use (&$read) {
        return trim(mb_strtolower(ws_keeper_reading('replace', '/\s+/u', $value, $read, ' ')));
    };
    $words = is_string($words) ? $fold($words) : '';

    return (mb_strlen($words) >= 3) && ws_keeper_reading('match', '/(?<![\p{L}\p{N}])' . preg_quote($words, '/') . '(?![\p{L}\p{N}])/u', $fold($text), $read) && $read;
}

/**
 * An entry once its levels are final: a tier 3 name, a publication, a
 * narrowing or quoted words whose area no longer changes anything go, and a
 * duty that never wakes or has nothing to look at cannot be done. Pure.
 *
 * @param array $duty  ws_keeper_duty()
 * @param array $names ws_keeper_tier3_names()
 * @return array
 */
function ws_keeper_duty_settle($duty, $names)
{
    $changes = array_keys(array_filter($duty['areas'], function ($level) {
        return in_array($level, array('propose', 'apply'), true);
    }));

    foreach ($duty['tier3'] as $at => $name) {
        if (!isset($names[$name]) || !in_array($names[$name]['area'], $changes, true)) {
            $duty['notes'][] = array('code' => 'idle', 'about' => $name);
            unset($duty['tier3'][$at]);
        }
    }

    $duty['tier3'] = array_values($duty['tier3']);
    list($duty['alone'], $gone) = ws_keeper_alone_settled($duty, $names);

    foreach ($gone as $name) {
        $duty['notes'][] = array('code' => 'alone_idle', 'about' => $name);
    }

    if ($duty['publish'] && (($duty['areas']['page_new'] ?? '') !== 'apply')) {
        $duty['publish'] = false;
        $duty['notes'][] = array('code' => 'idle', 'about' => 'publish');
    }

    // It stands for a named collection or folder alone.
    if ($duty['after_web'] && !ws_keeper_after_web_areas($duty)) {
        $duty['after_web'] = false;
        $duty['notes'][] = array('code' => array_intersect(array('records', 'page_new'), array_keys($duty['areas'], 'apply', true)) ? 'place' : 'idle', 'about' => 'after_web');
    }

    if ($duty['at_night'] && !$duty['publish'] && !$duty['after_web'] && !in_array('form.update.complete', $duty['tier3'], true)) {
        $duty['at_night'] = false;
        $duty['notes'][] = array('code' => 'idle', 'about' => 'at_night');
    }

    if ($duty['outside_texts'] && !in_array('apply', $duty['areas'], true)) {
        $duty['outside_texts'] = false;
        $duty['notes'][] = array('code' => 'idle', 'about' => 'outside_texts');
    }

    // A page's or a record's translation is written once the run has opened it.
    foreach (in_array('translations', $changes, true) ? array('page_info', 'records') : array() as $area) {
        $line = array('code' => 'unread', 'about' => $area);

        if ((($duty['areas'][$area] ?? 'off') === 'off') && !in_array($line, $duty['notes'], true)) {
            $duty['notes'][] = $line;
        }
    }

    $duty['scope'] = array_intersect_key($duty['scope'], array_flip($changes));
    $duty['because'] = array_intersect_key($duty['because'], array_flip(array_merge(array_keys($duty['areas'], 'apply', true), $duty['tier3'], array_filter(array('publish', 'after_web', 'at_night'), function ($key) use ($duty) {
        return $duty[$key];
    }))));

    if ($duty['can'] && empty($duty['wakes'])) {
        $duty['can'] = false;
        $duty['notes'][] = array('code' => 'no_wake', 'about' => '');
    }

    if ($duty['can'] && empty($duty['areas']) && empty($duty['reads']) && empty($duty['web']) && empty($duty['mcp']) && !$duty['web_search']) {
        $duty['can'] = false;
        $duty['notes'][] = array('code' => 'nothing', 'about' => '');
    }

    return $duty;
}

/**
 * The assistant's answer as a plan: each value looked up in the site's lists,
 * what is not there left out and noted on the duty's card. "Applies", a
 * publication and a tier 3 change stand only where the answer quotes the
 * duty's own words for them. The duties' texts are the administrator's,
 * never the answer's. Pure.
 *
 * @param mixed   $answer    ws_keeper_ask_parse()
 * @param array[] $duties    key, text, ready, sources, pictures
 * @param array   $lists     ws_keeper_lists()
 * @param string  $assistant ai or model:<id>
 * @param mixed   $report_to the addresses the administrator gave
 * @param int     $channel   the channel they chose for its reports, 0 for none
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_check($answer, $duties, $lists, $assistant, $report_to = array(), $channel = 0)
{
    $found = array();

    foreach (is_array($answer['duties'] ?? null) ? $answer['duties'] : array() as $entry) {
        $number = is_array($entry) ? ws_scheduled_draft_int($entry['duty'] ?? 0) : 0;

        if (($number > 0) && !isset($found[$number])) {
            $found[$number] = $entry;
        }
    }

    $out = array();

    foreach (array_values((array) $duties) as $at => $duty) {
        $entry = $found[$at + 1] ?? null;
        $follows = (string) ($duty['ready'] ?? '') === WS_KEEPER_NEWS;
        $entry = ($follows && ($entry !== null)) ? array('web' => array()) + $entry : $entry;
        $checked = ($entry === null) ? array('notes' => array(array('code' => 'silent', 'about' => ''))) : ws_keeper_duty_check($entry, (string) ($duty['text'] ?? ''), $lists, (string) ($duty['ready'] ?? ''));
        $checked = array('key' => $duty['key'] ?? '', 'text' => $duty['text'] ?? '', 'ready' => $duty['ready'] ?? '') + $checked;
        $checked = $follows ? ws_keeper_news_duty($checked, $duty['sources'] ?? array(), $duty['pictures'] ?? array()) : $checked;
        // Each address read costs a call more than the assistant reckoned with
        // and the questions of its check (site_keeper_news_check.php); the site's
        // articles of another hand cost a call too (site_keeper_articles_read.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_check.php');

        $added = 0;

        if (!empty($checked['web']) && ws_keeper_duty_reads_apart($checked)) {
            $added += (count($checked['web']) + (empty($checked['after_web']) ? 0 : 1)) * WS_KEEPER_SOURCE_TOKENS
                + count($checked['web']) * ws_keeper_news_check_questions() * WS_KEEPER_NEWS_CHECK_COST;
        }

        // So does each page its research may read (site_keeper_research_run.php), and the check of its sentences.
        if (($assistant === 'ai') && !empty($checked['web_search']) && ws_keeper_duty_reads_apart($checked)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research.php');
            $added += WS_KEEPER_RESEARCH_PAGES * (WS_KEEPER_SOURCE_TOKENS + WS_KEEPER_RESEARCH_CHECK_COST);
        }

        if ($added > 0) {
            $checked['tokens_run'] = ws_keeper_tokens_with((int) $checked['tokens_run'], $added, ws_keeper_lists_most($lists));
        }

        $out[] = ($entry === null) ? $checked : ws_keeper_duty_settle(ws_keeper_duty($checked), $lists['tier3']);
    }

    return ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => $assistant, 'report_to' => $report_to, 'report_channel' => $channel, 'duties' => $out));
}

/**
 * The duty's entry with the addresses the person listed as the only ones it
 * reads; with none it cannot be done. Pure but for lang().
 *
 * @param array $checked  what ws_keeper_duty() takes
 * @param mixed $sources  addresses
 * @param mixed $pictures those of them whose pictures may be used
 * @return array
 */
function ws_keeper_news_duty($checked, $sources, $pictures = array())
{
    $checked['web'] = ws_assist_outside_web_normalize($sources);
    $checked['pictures'] = $pictures;

    if (empty($checked['web'])) {
        $checked['can'] = false;
        $checked['cannot'] = array(lang('It has no address to follow.'));
    }

    return $checked;
}

/**
 * The site's own guess of a run's tokens, where the assistant gives none: a
 * duty that wakes at a time goes through the records of what it reads, as
 * many as a run may open. It takes the place of a lower figure too. Pure.
 *
 * @param array    $wakes  ws_keeper_wake()s
 * @param string[] $kinds  ws_keeper_news_of()
 * @param array    $counts kind => records on the site
 * @param array    $most   records and tokens a run may take
 * @param int      $least  the figure of its row in ws_keeper_ready_tokens()
 * @return int
 */
function ws_keeper_tokens_guess($wakes, $kinds, $counts, $most, $least = WS_KEEPER_DUTY_TOKENS)
{
    $timed = in_array('at', array_column($wakes, 'type'), true);
    $records = $timed ? min((int) ($most['records'] ?? 0), (int) max(array_merge(array(0), array_values(array_intersect_key($counts, array_flip($kinds)))))) : 0;

    return max((int) $least, min((int) ($most['tokens'] ?? 0), $records * WS_KEEPER_RECORD_TOKENS));
}

/**
 * A run's tokens with what the site's own reading and checks add to them: at
 * most what one run may spend, as a duty of a higher figure would wait for a
 * day that never comes. Where the run ends there, what it did not come to
 * stays unjudged. A figure that is higher by itself stays. Pure.
 *
 * @param int $tokens the run's own
 * @param int $added  the site's
 * @param int $most   run_tokens
 * @return int
 */
function ws_keeper_tokens_with($tokens, $added, $most)
{
    return (int) max($tokens, min($tokens + $added, $most));
}

/**
 * The tokens one run may take, by the site's lists. Pure.
 *
 * @param array $lists ws_keeper_lists()
 * @return int
 */
function ws_keeper_lists_most($lists)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    return (int) ($lists['run']['tokens'] ?? WS_KEEPER_RUN_TOKENS);
}

/**
 * Why the site's lists refuse a tier 3 name for a duty: the code of its note,
 * '' where they have it. Pure.
 *
 * @param string $name
 * @param array  $scope the duty's
 * @param array  $lists ws_keeper_lists()
 * @return string
 */
function ws_keeper_tier3_refused($name, $scope, $lists)
{
    if (!isset($lists['tier3'][$name])) {
        return 'unknown';
    }

    if (!empty($lists['tier3_site'])) {
        return '';
    }

    if ($name === WS_KEEPER_PUBLISH_NAME) {
        return empty($scope[$lists['tier3'][$name]['area']]['forms']) ? 'place' : '';
    }

    return ($lists['tier3'][$name]['tier'] >= WS_TIER_IRREVERSIBLE) ? 'site' : '';
}

/**
 * One duty of the answer against the site's lists. Pure.
 *
 * @param array  $entry
 * @param string $text  the duty's words
 * @param array  $lists ws_keeper_lists()
 * @return array what ws_keeper_duty() takes, without key, text and ready
 */
function ws_keeper_duty_check($entry, $text, $lists, $ready = '')
{
    $notes = array();
    $note = function ($code, $about = '') use (&$notes) {
        $line = array('code' => $code, 'about' => ws_scheduled_draft_line($about, 120));

        if (!in_array($line, $notes, true)) {
            $notes[] = $line;
        }
    };
    $many = function ($key) use ($entry) {
        return is_array($entry[$key] ?? null) ? array_slice($entry[$key], 0, 200, true) : array();
    };
    $because = array();
    $areas = array();

    // The areas: no higher than the site lets an assistant go, "Applies"
    // only where the duty's words ask it to act.
    foreach ($many('areas') as $area => $given) {
        $level = is_array($given) ? ($given['level'] ?? '') : $given;
        $words = is_array($given) ? ($given['words'] ?? '') : '';
        $most = $lists['areas'][$area] ?? null;

        if (($most === null) || !in_array($level, ws_assist_levels(), true)) {
            $note('unknown', $area);
            continue;
        }

        if (!ws_keeper_area_open($area, $ready)) {
            $note(($area === 'form_new') ? 'hand' : 'duty', $area);
            continue;
        }

        $level = ws_assist_area_level_kept($area, $level);
        $lowered = ws_assist_area_level_kept($area, ws_assist_level_min($level, $most));

        if ($lowered !== $level) {
            $note('site', $area);
        }

        if (($lowered === 'apply') && !ws_keeper_words_stand($words, $text)) {
            $lowered = 'propose';
            $note('words_apply', $area);
        } elseif ($lowered === 'apply') {
            $because[$area] = $words;
        }

        $areas[$area] = $lowered;
    }

    // What an area is narrowed to. A narrowing that is not kept whole would
    // widen the area, so the area is only read then.
    $scope = array();

    foreach ($many('scope') as $area => $given) {
        $kind = isset($areas[$area]) ? ws_assist_area_rows()[$area]['narrow'] : '';
        $value = is_array($given) ? ($given[$kind] ?? null) : null;

        if (($kind === '') || !in_array($areas[$area], array('propose', 'apply'), true)) {
            continue;
        }

        $kept = ws_assist_scope_normalize(array($area => array($kind => $value)))[$area] ?? array();
        $offered = array_map('strval', array_keys((array) ($lists[($kind === 'folder') ? 'folders' : $kind] ?? array())));
        $asked = is_array($value) ? count($value) : 1;

        if (empty($kept) || (count((array) $kept[$kind]) < $asked) || array_diff(array_map('strval', (array) $kept[$kind]), $offered)) {
            $areas[$area] = 'read';
            unset($because[$area]);
            $note('scope', $area);
            continue;
        }

        $scope += array($area => $kept);
    }

    $puts = array('publish' => false, 'after_web' => false, 'at_night' => false);

    foreach (array_keys($puts) as $key) {
        if (!empty($entry[$key])) {
            $puts[$key] = ws_keeper_words_stand(is_array($entry[$key]) ? ($entry[$key]['words'] ?? '') : '', $text);

            if ($puts[$key]) {
                $because[$key] = $entry[$key]['words'];
            } else {
                $note('words', $key);
            }
        }
    }

    // The person's tick with its named place is the permission, as for the
    // plain right to publish: "Jobs that cannot be undone" is not asked.
    $apart = !empty($lists['after_web']) && call_user_func($lists['after_web'], array('ready' => (string) $ready));

    if ($puts['after_web'] && !$apart) {
        $puts['after_web'] = false;
        unset($because['after_web']);
        $note('later', 'after_web');
    }

    if (!empty($entry['outside_texts'])) {
        $note('person', 'outside_texts');
    }

    $tier3 = array();

    foreach ($many('tier3') as $given) {
        $name = ws_scheduled_draft_line(is_array($given) ? ($given['name'] ?? '') : $given, 120);
        $words = is_array($given) ? ($given['words'] ?? '') : '';
        $parts = explode('.', $name);
        $never = ws_keeper_never_of($parts[0]);

        if (($never === '') && (($parts[1] ?? '') === 'delete') && !isset($lists['tier3'][$name])) {
            $never = 'deletion';
        }

        if ($never !== '') {
            $note('never', $never);
        } elseif (ws_keeper_tier3_refused($name, $scope, $lists) !== '') {
            $note(ws_keeper_tier3_refused($name, $scope, $lists), $name);
        } elseif (!ws_keeper_words_stand($words, $text)) {
            $note('words', $name);
        } else {
            $tier3[] = $name;
            $because[$name] = $words;
        }
    }

    $alone = ws_keeper_alone_check($entry['alone'] ?? null, $text, $lists['alone'] ?? array(), $note);
    $reads = array();

    foreach ($many('reads') as $type) {
        $type = ws_scheduled_draft_line($type, 32);
        $never = ws_keeper_never_of($type);

        if ($never !== '') {
            $note('never', $never);
        } elseif (isset($lists['reads'][$type])) {
            $reads[] = $type;
        } elseif (ws_assist_area_of($type, 'read') === '') {
            $note('unknown', $type);
        }
    }

    // A translation is written from the texts of the page it opens, so without
    // that reading each would be refused.
    if (in_array($areas['translations'] ?? 'off', array('propose', 'apply'), true) && (($areas['page_info'] ?? 'off') === 'off') && (($lists['areas']['page_info'] ?? 'off') !== 'off')) {
        $areas['page_info'] = 'read';
        $note('needs', 'page_info');
    }

    // Records no widget includes in the translation have no texts to write: said
    // of each collection the duty is narrowed to, else where none is included.
    if (in_array($areas['translations'] ?? 'off', array('propose', 'apply'), true) && (($areas['records'] ?? 'off') !== 'off') && isset($lists['translated'])) {
        $narrowed = (array) ($scope['records']['forms'] ?? array());

        foreach (array_diff($narrowed, $lists['translated']) as $form) {
            // Its number too, for the link of the card.
            $note('untranslated', 'form:' . (int) $form . ' ' . ($lists['forms'][$form] ?? ''));
        }

        if (!$narrowed && !array_intersect(array_keys($lists['forms']), $lists['translated'])) {
            $note('untranslated');
        }
    }

    foreach ($many('wants') as $topic) {
        if (is_string($topic) && isset(ws_keeper_never_topics()[$topic])) {
            $note('never', $topic);
        }
    }

    $wakes = array();

    foreach ($many('wakes') as $given) {
        $wake = ws_keeper_wake($given);
        $event = ($wake && ($wake['type'] === 'event')) ? ($lists['events'][$wake['event']] ?? null) : null;

        if (!$wake || (($wake['type'] === 'event') && ($event === null))) {
            $note('wake', is_array($given) ? ($given['event'] ?? ($given['repeat'] ?? '')) : '');
            continue;
        }

        // What an event is narrowed to: left out where the site has no such
        // value, so it wakes on every one of them.
        if ($event !== null) {
            $fits = array(
                'status'     => in_array($wake['status'], $event['values'], true),
                'page_id'    => ($event['filter'] === 'page') && isset($lists['forms'][$wake['page_id']]),
                'channel_id' => $event['channel'] && isset($lists['channels'][$wake['channel_id']]),
            );

            foreach ($fits as $key => $fit) {
                if (!empty($wake[$key]) && !$fit) {
                    $wake[$key] = ($key === 'status') ? '' : 0;
                    $note('every', $wake['event']);
                }
            }
        }

        $wakes[] = $wake;
    }

    if (count($wakes) > WS_KEEPER_WAKES_MAX) {
        $note('wakes', (string) WS_KEEPER_WAKES_MAX);
    }

    // An outside address only where its host stands in the duty's words.
    $web = array();

    foreach ($many('web') as $address) {
        $address = ws_assist_outside_address($address);
        $host = ($address !== '') ? (string) parse_url($address, PHP_URL_HOST) : '';

        if (($host !== '') && ws_keeper_words_stand($host, $text)) {
            $web[] = $address;
        } else {
            $note('web', ($address !== '') ? ws_assist_outside_address_label($address) : '');
        }
    }

    $mcp = array();

    foreach ($many('mcp') as $given) {
        $id = is_array($given) ? ws_scheduled_draft_int($given['id'] ?? 0) : 0;
        $server = $lists['mcp'][$id] ?? null;
        $tools = array();

        foreach (($server && is_array($given['tools'] ?? null)) ? $given['tools'] : array() as $name) {
            if (is_string($name) && isset($server['tools'][$name])) {
                $tools[$name] = $server['tools'][$name];
            } else {
                $note('unknown', $server['name'] . ': ' . (is_string($name) ? $name : ''));
            }
        }

        if (!empty($tools)) {
            $mcp[] = array('id' => $id, 'name' => $server['name'], 'tools' => $tools);
        } elseif (!$server) {
            $note('unknown', 'MCP ' . $id);
        }
    }

    $search = !empty($entry['web_search']);

    if ($search && empty($lists['search'])) {
        $search = false;
        $note('search');
    }

    $tokens = ws_scheduled_draft_int($entry['tokens'] ?? 0);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    $guess = ws_keeper_tokens_guess($wakes, ws_keeper_news_of($areas, $reads), $lists['counts'] ?? array(), $lists['run'] ?? array(), ws_keeper_ready_tokens()[$ready] ?? WS_KEEPER_DUTY_TOKENS);
    // The assistant cannot know what the site sends with every turn (its
    // instructions, the tools, the notebook): a figure under the guess is none.
    $tokens = ($tokens < $guess) ? 0 : $tokens;

    return array(
        'can'     => (($entry['can'] ?? true) !== false),
        'web_search' => $search, 'guess' => ($tokens <= 0), 'tokens_run' => ($tokens > 0) ? $tokens : $guess,
        'notes'   => $notes, 'because' => $because, 'areas' => $areas, 'scope' => $scope, 'tier3' => $tier3, 'reads' => $reads, 'alone' => $alone,
        'wakes'   => $wakes, 'web' => $web, 'mcp' => $mcp,
    ) + $puts + array_intersect_key($entry, array_flip(array('name', 'does', 'cannot', 'report', 'events_day')));
}

/**
 * A plan cut to what the person who allows it holds: nobody gives the keeper
 * more than they hold. What goes is noted. Pure.
 *
 * @param array $plan   ws_keeper_plan()
 * @param array $holder ws_keeper_holder(); an empty array holds nothing:
 *                      areas (key => level), tier3 (names), reads, events,
 *                      scope (forms, folder, languages: the values the
 *                      person reaches, null for all of them), publish, web,
 *                      search, mcp (ids)
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_cut($plan, $holder)
{
    $names = array();

    foreach ($plan['duties'] as $at => $duty) {
        $note = function ($about) use (&$duty) {
            $duty['notes'][] = array('code' => 'right', 'about' => (string) $about);
        };
        $asked = $duty['tier3'];
        $whole = true;

        foreach ($duty['areas'] as $area => $level) {
            $lowered = ws_assist_area_level_kept($area, ws_assist_level_min($level, $holder['areas'][$area] ?? 'off'));
            $kind = ws_assist_area_rows()[$area]['narrow'];
            $reach = ($kind === '') ? null : (array_key_exists($kind, $holder['scope'] ?? array()) ? $holder['scope'][$kind] : array());

            // A person who reaches some forms or folders alone gives those
            // alone, and never an area narrowed to nothing.
            if (($reach !== null) && in_array($lowered, array('propose', 'apply'), true)
                && (!isset($duty['scope'][$area]) || array_diff(array_map('strval', (array) $duty['scope'][$area][$kind]), array_map('strval', (array) $reach)))) {
                $lowered = 'read';
            }

            if ($lowered !== $level) {
                $note($area);
                $whole = $whole && ($level !== 'apply');
            }

            $duty['areas'][$area] = $lowered;

            if ($lowered === 'off') {
                unset($duty['areas'][$area]);
            }
        }

        foreach (array('tier3', 'reads') as $key) {
            foreach (array_diff($duty[$key], (array) ($holder[$key] ?? array())) as $gone) {
                $note($gone);
            }

            $duty[$key] = array_values(array_intersect($duty[$key], (array) ($holder[$key] ?? array())));
        }

        foreach ($duty['wakes'] as $n => $wake) {
            if (($wake['type'] === 'event') && !in_array($wake['event'], (array) ($holder['events'] ?? array()), true)) {
                $note($wake['event']);
                unset($duty['wakes'][$n]);
            }
        }

        $duty['wakes'] = array_values($duty['wakes']);

        foreach (array('publish' => array('publish', false), 'after_web' => array('after_web', false), 'at_night' => array(isset($holder['at_night']) ? 'at_night' : 'publish', false), 'web' => array('web', array()), 'web_search' => array('search', false)) as $key => $right) {
            // The right after the web is given only by who holds all that the duty applies.
            if (!empty($duty[$key]) && (empty($holder[$right[0]]) || (($key === 'after_web') && !$whole))) {
                $duty[$key] = $right[1];
                $note($key);
            }
        }

        foreach ($duty['mcp'] as $n => $server) {
            if (!in_array($server['id'], (array) ($holder['mcp'] ?? array()), true)) {
                $note($server['name']);
                unset($duty['mcp'][$n]);
            }
        }

        // Those of the duty that the person does not hold too: what stands on
        // one of them in its list goes with it.
        foreach (array_merge((array) ($holder['tier3'] ?? array()), $asked) as $name) {
            $parts = explode('.', $name);
            $names[$name] = array('area' => ws_assist_area_of($parts[0], $parts[1] ?? ''));
        }

        $plan['duties'][$at] = ws_keeper_duty_settle($duty, $names);
    }

    return ws_keeper_plan($plan);
}

/**
 * A plan with what it costs: each duty's runs and tokens on the heaviest day
 * it wakes, and whether it still fits the keeper's share of the day beside
 * the duties before it. The runs are counted from the wakes, the tokens of a
 * run are the assistant's guess or the site's, whichever is higher. Pure.
 *
 * @param array $plan  ws_keeper_plan()
 * @param int   $share the keeper's tokens a day, 0 when not known
 * @return array the plan; tokens_day is the heaviest day of what fits
 */
function ws_keeper_plan_estimate($plan, $share)
{
    $week = array_fill(1, 7, 0);

    foreach ($plan['duties'] as $at => $duty) {
        $runs = array_fill(1, 7, 0);

        foreach ($duty['can'] ? $duty['wakes'] : array() as $wake) {
            foreach ($runs as $day => $count) {
                $repeat = ($wake['type'] === 'event') ? 'event' : $wake['repeat'];

                switch ($repeat) {
                    case 'event':
                        $count += $duty['events_day'];
                        break;

                    case 'minutes':
                    case 'hourly':
                        $count += (int) ceil((($repeat === 'minutes') ? 1440 : 24) / $wake['every']);
                        break;

                    case 'workdays':
                        $count += ($day <= 5) ? 1 : 0;
                        break;

                    case 'weekly':
                        $count += in_array($day, $wake['days'], true) ? 1 : 0;
                        break;

                    default:
                        $count++;
                }

                $runs[$day] = $count;
            }
        }

        $with = array();

        foreach ($runs as $day => $count) {
            $with[$day] = $week[$day] + $count * $duty['tokens_run'];
        }

        $fits = ((int) $share <= 0) || (max($with) <= (int) $share) || (max($runs) === 0);
        $week = $fits ? $with : $week;
        $plan['duties'][$at] = array('runs_day' => max($runs), 'tokens_day' => max($runs) * $duty['tokens_run'], 'fits' => $fits) + $duty;
    }

    $plan['tokens_day'] = max($week);

    return ws_keeper_plan($plan);
}
