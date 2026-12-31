<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper leaves alone whatever its permission
 * says: the site's "Do not touch" lines (legal pages, checkout pages, prices
 * and tax, the home page's design), what a person holds back (a page waiting
 * for an approval, a locked layer), and every record while the software is
 * being updated. The lines are worked out from the site as it is now, not
 * from a list, so a legal page made tomorrow is behind them too. A person
 * takes one off for a duty (ws_keeper_plan_switched()); the keeper never.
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

/** The row of config_text with what each duty rested on at the last check, and the software it was checked on. */
define('WS_KEEPER_TOOLS_ROW', 'ws_site_keeper_tools');

/** How long an act of a duty is known, so that it is not done a second time, in seconds. */
define('WS_KEEPER_ACT_KEEP', 90 * 86400);

/**
 * The lines, by the key a duty keeps the ones a person took off under.
 *
 * @return array key => label
 */
function ws_keeper_touch_topics()
{
    return array(
        'legal'    => lang('Legal pages'),
        'checkout' => lang('Cart and checkout pages'),
        'prices'   => lang('Prices, discounts and tax'),
        'home'     => lang('The home page\'s design'),
    );
}

/**
 * The fields of tax, whatever record holds them; what is money is asked of
 * the field itself. Pure.
 *
 * @return string[]
 */
function ws_keeper_tax_fields()
{
    return array('taxable', 'tax_rate', 'tax_class', 'vat_exemption_code');
}

/**
 * Does a change write a price, a discount or a tax? An offer is a discount
 * as a whole. Pure.
 *
 * @param string   $type
 * @param string[] $fields
 * @param array    $types ws_change_types()
 * @return bool
 */
function ws_keeper_touch_prices($type, $fields, $types)
{
    if ((string) $type === 'offer') {
        return true;
    }

    $kind = $types[(string) $type] ?? array();

    foreach ((array) $fields as $field) {
        $spec = $kind['fields'][(string) $field] ?? ($kind['create'][(string) $field] ?? null);

        if (in_array((string) $field, ws_keeper_tax_fields(), true) || (is_array($spec) && in_array((string) ($spec[0] ?? ''), array_merge(ws_change_money_kinds(), array('price_rules')), true))) {
            return true;
        }
    }

    return false;
}

/**
 * Which line a change is behind, '' for none. Pure but for the catalogue.
 *
 * @param string   $type
 * @param string   $action
 * @param string[] $fields
 * @param string   $area   page_design for a page's design, '' for a change of the catalogue
 * @param array    $page   ws_keeper_page_facts() of the page it changes, empty for no page
 * @param string[] $off    the lines a person took off for the duty
 * @param array    $types  ws_change_types()
 * @return string a key of ws_keeper_touch_topics()
 */
function ws_keeper_touch_of($type, $action, $fields, $area, $page, $off, $types)
{
    $behind = array(
        'legal'    => !empty($page['legal']),
        'checkout' => !empty($page['checkout']),
        'prices'   => ws_keeper_touch_prices($type, $fields, $types),
        'home'     => !empty($page['home']) && ((string) $area === 'page_design'),
    );

    foreach ($behind as $topic => $is) {
        if ($is && !in_array($topic, (array) $off, true)) {
            return $topic;
        }
    }

    return '';
}

/**
 * What a page is to the site, read now: a legal page (chosen in the
 * settings or a checkout as the terms, the cookie banner's policy, or one
 * whose address says so), a page of the cart and the checkout, the home page.
 *
 * @param int $page_id
 * @return array legal, checkout, home (bool)
 */
function ws_keeper_page_facts($page_id)
{
    $id = (int) $page_id;
    $page = ($id > 0) ? db_item("SELECT page_name, page_type, page_home FROM page WHERE page_id = '" . $id . "'") : null;

    if (!is_array($page) || !$page) {
        return array('legal' => false, 'checkout' => false, 'home' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
    $name = (string) $page['page_name'];
    $policy = defined('COOKIE_CONSENT_POLICY_URL') ? basename((string) parse_url(trim((string) COOKIE_CONSENT_POLICY_URL), PHP_URL_PATH)) : '';
    $legal = (defined('ECOMMERCE_KVKK_PAGE_ID') && ((int) ECOMMERCE_KVKK_PAGE_ID === $id))
        || (($policy !== '') && (strcasecmp(rawurldecode($policy), $name) === 0));

    foreach (pg_site_legal_items() as $key => $item) {
        $legal = $legal || ($item['page'] && (pg_site_legal_match($item['is'], pg_site_plan_address(pg_site_legal_names()[$key]), array($id => $name)) || (($item['maybe'] !== '') && pg_site_legal_match($item['maybe'], '', array($id => $name)))));
    }

    foreach (array('express_order_pages', 'order_preview_pages', 'affiliate_sign_up_form_pages') as $table) {
        $legal = $legal || (bool) db_value("SELECT page_id FROM " . $table . " WHERE terms_page_id = '" . $id . "' LIMIT 1");
    }

    $checkout = in_array((string) $page['page_type'], ws_keeper_checkout_types(), true);

    // A designed page is a step of the checkout by the widget on it, which
    // keeps a row of the same table.
    foreach ($checkout ? array() : ws_keeper_checkout_types() as $type) {
        $checkout = $checkout || (bool) db_value("SELECT page_id FROM " . str_replace(' ', '_', $type) . "_pages WHERE page_id = '" . $id . "' LIMIT 1");
    }

    return array('legal' => $legal, 'checkout' => $checkout, 'home' => ((string) $page['page_home'] === 'yes'));
}

/**
 * The page types of the way from the cart to the order. Pure.
 *
 * @return string[]
 */
function ws_keeper_checkout_types()
{
    return array('shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'express order', 'order preview');
}

/**
 * Does a person hold this record back: an approval of it is asked and not
 * given yet?
 *
 * @param string $type the record's own kind (ws_assist_never_type())
 * @param int    $id
 * @return bool
 */
function ws_keeper_held_for_approval($type, $id)
{
    return ((int) $id > 0) && pg_schema_has('ws_approvals')
        && (bool) db_value("SELECT id FROM ws_approvals WHERE closed_at = 0 AND record_type = '" . e((string) $type) . "' AND record_id = '" . (int) $id . "' LIMIT 1");
}

/**
 * Why the keeper leaves a record alone, '' when it may go on. Asked at the
 * gate for each change, and again as the reason is written down.
 *
 * @param array|null  $duty
 * @param string      $type
 * @param string      $action
 * @param int         $id
 * @param string[]    $fields
 * @param string|null $area
 * @return string a key of ws_keeper_touch_topics(), approval, or ''
 */
function ws_keeper_leaves_alone($duty, $type, $action, $id, $fields, $area = null)
{
    if (((string) $action === 'read') || ((string) $type === '')) {
        return '';
    }

    $of = ws_assist_never_type($type);

    if (ws_keeper_held_for_approval($of, $id)) {
        return 'approval';
    }

    return ws_keeper_touch_of($type, $action, $fields, (string) $area, ($of === 'page') ? ws_keeper_page_facts($id) : array(), (array) ($duty['touch'] ?? array()), ws_change_types());
}

/**
 * Would these operations open a layer a person locked? In a person's own
 * talk an assistant may, as they asked; a keeper's run may not. Pure.
 *
 * @param mixed $operations as the tool edit_canvas takes them
 * @return bool
 */
function ws_keeper_unlocks($operations)
{
    $operations = is_string($operations) ? json_decode(trim($operations), true) : $operations;
    $operations = isset($operations['op']) ? array($operations) : (array) $operations;

    foreach ($operations as $op) {
        if (is_array($op) && (($op['op'] ?? '') === 'lock') && empty($op['locked'])) {
            return true;
        }
    }

    return false;
}

/**
 * What an act that cannot be told from its record is known by: a new record
 * by its kind and its name with the spaces folded, in lower case; a message,
 * a parcel or money by its record and all it says. '' for a change of a
 * record's values, which refuses itself when the value is there already, and
 * for a task, a note, an appointment or a message in a channel: a daily duty
 * makes "Check the stock" every morning. A contact's title is a
 * salutation, so it is known by all it says. Pure.
 *
 * @param string $type
 * @param string $action
 * @param int    $record_id
 * @param array  $fields the values it writes
 * @param bool   $read   set to false where the name could not be read: the key tells nothing then
 * @return string
 */
function ws_keeper_act_key($type, $action, $record_id, $fields, &$read = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
    $kinds = ws_outside_texts_kinds();

    if (in_array((string) $action, array('update', 'delete', 'add', 'remove'), true) || in_array((string) $type, array_merge($kinds['team'], $kinds['room'], array('calendar_event', 'channel_message')), true)) {
        return '';
    }

    $says = null;

    foreach ((((string) $action === 'create') && ((string) $type !== 'contact')) ? array('title', 'name', 'heading', 'subject') : array() as $field) {
        if (is_string($fields[$field] ?? null) && (trim($fields[$field]) !== '')) {
            $says = mb_strtolower(trim(ws_keeper_reading('replace', '/\s+/u', $fields[$field], $read, ' ')));
            break;
        }
    }

    if ($says === null) {
        ksort($fields);
        $says = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    return md5($type . "\n" . $action . "\n" . (int) $record_id . "\n" . $says);
}

/**
 * The values a stored change writes, by their names. Pure.
 *
 * @param string $fields ws_ai_changes.fields: a list of name, from, to
 * @return array name => value
 */
function ws_keeper_act_says($fields)
{
    return array_column((array) json_decode((string) $fields, true), 'to', 'name');
}

/**
 * Did this duty do the same act already? The journal's own rows are asked,
 * where each act stands before the run's next step, so a run that was cut and
 * goes on repeats nothing. One that was undone may be done again. A name that
 * could not be read, its own or that of an act before it, may be the same.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @param int   $now
 * @return bool
 */
function ws_keeper_did_before($job, $change, $now)
{
    $read = true;
    $key = ws_keeper_act_key($change['record_type'], $change['action'], $change['record_id'], ws_keeper_act_says($change['fields']), $read);

    if (($key === '') || !$read) {
        return !$read;
    }

    foreach ((array) db_items("SELECT c.record_id, c.fields FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.flow_id = '" . (int) $job['flow_id'] . "' AND j.node_id = '" . e((string) $job['node_id']) . "' AND c.id <> '" . (int) $change['id'] . "'
        AND c.status IN ('applying', 'applied') AND c.record_type = '" . e((string) $change['record_type']) . "' AND c.action = '" . e((string) $change['action']) . "'
        AND c.created_at > '" . ((int) $now - WS_KEEPER_ACT_KEEP) . "' ORDER BY c.id DESC LIMIT 1000") as $row) {
        // A new record's row may hold the number it was given since.
        $id = ((string) $change['action'] === 'create') ? $change['record_id'] : $row['record_id'];

        if ((ws_keeper_act_key($change['record_type'], $change['action'], $id, ws_keeper_act_says($row['fields']), $read) === $key) || !$read) {
            return true;
        }
    }

    return false;
}

/**
 * Is the software being changed under the keeper: files are being replaced,
 * or the database waits for its upgrade?
 *
 * @param int $now
 * @return bool
 */
function ws_keeper_updating($now)
{
    return ws_keeper_upgrade_waits(defined('VERSION') ? VERSION : '', pg_code_version())
        || pg_extract_archive_claimed(pg_extract_archive_claim(PG_FUNCTIONS_DIR . '/data/temp'), '', $now);
}

/**
 * Is the database behind the files? Pure.
 *
 * @param string $database config.version
 * @param string $code     pg_code_version()
 * @return bool
 */
function ws_keeper_upgrade_waits($database, $code)
{
    return ((string) $database !== '') && ((string) $code !== '') && version_compare((string) $database, (string) $code, '<');
}

/**
 * What a duty rests on in the software: for each area it has, the kinds of
 * record and what may be done to them, and the names that stand by
 * themselves, each with whether it is still there. Not the fields: a new one
 * of a kind it already changes is no other tool. Pure.
 *
 * @param array    $duty   ws_keeper_duty()
 * @param array    $rows   ws_assist_area_rows()
 * @param string[] $tier3  the names there are now (ws_keeper_tier3_names())
 * @param array    $types  ws_change_types()
 * @return string
 */
function ws_keeper_duty_tools($duty, $rows, $tier3, $types)
{
    $rests = array('areas' => array(), 'tier3' => array(), 'reads' => array());

    foreach ($duty['areas'] as $area => $level) {
        $kinds = !empty($rows[$area]['ready']) ? (array) $rows[$area]['kinds'] : null;

        if ($kinds !== null) {
            ksort($kinds);
        }

        $rests['areas'][$area] = $kinds;
    }

    foreach ($duty['tier3'] as $name) {
        $rests['tier3'][$name] = in_array($name, $tier3, true);
    }

    foreach ($duty['reads'] as $kind) {
        $rests['reads'][$kind] = isset($types[$kind]);
    }

    foreach ($rests as $part => $list) {
        ksort($rests[$part]);
    }

    return md5((string) json_encode($rests));
}

/**
 * The duties whose tools are not what they were. A duty that was not looked
 * at before, or whose own rights changed since, has nothing to be laid
 * against. Pure.
 *
 * @param array $was duty key => array(rights, tools)
 * @param array $now the same
 * @return string[] keys
 */
function ws_keeper_tools_changed($was, $now)
{
    $out = array();

    foreach ($now as $key => $duty) {
        if (isset($was[$key]) && ($was[$key][0] === $duty[0]) && ($was[$key][1] !== $duty[1])) {
            $out[] = (string) $key;
        }
    }

    return $out;
}

/**
 * The look after an update: a duty whose tool changed is paused and named in
 * a mail, the others go on. While the software is the same it only keeps
 * what the duties rest on.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return string[] the names of the duties it paused
 */
function ws_keeper_tools_look($keeper, $now)
{
    $plan = ws_keeper_permission($keeper)['allowed'];

    if (!$plan || ws_keeper_updating($now)) {
        return array();
    }

    $text = pg_config_text(WS_KEEPER_TOOLS_ROW);
    $kept = json_decode($text, true);
    $types = ws_change_types();
    $names = array_map('strval', array_keys(ws_keeper_tier3_names($plan['assistant'], $types)));
    $next = array('keeper' => (int) $keeper['id'], 'duties' => array());

    foreach ($plan['duties'] as $duty) {
        if ($duty['can']) {
            $next['duties'][$duty['key']] = array(md5((string) json_encode(array($duty['areas'], $duty['tier3'], $duty['reads']))), ws_keeper_duty_tools($duty, ws_assist_area_rows(), $names, $types));
        }
    }

    $changed = (is_array($kept) && ((int) ($kept['keeper'] ?? 0) === $next['keeper'])) ? ws_keeper_tools_changed((array) ($kept['duties'] ?? array()), $next['duties']) : array();
    $written = (string) json_encode($next);

    // Of two looks at once one writes, and pauses.
    if (($written === $text) || !pg_config_text_claim(WS_KEEPER_TOOLS_ROW, $text, $written) || !$changed) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    ws_keeper_stops_change($keeper['id'], function ($stops) use ($changed, $now) {
        $stops['paused'] = array_fill_keys($changed, (int) $now) + $stops['paused'];

        return $stops;
    });
    ws_site_keeper_duties_sync($now);
    $told = array();

    foreach ($plan['duties'] as $duty) {
        if (in_array((string) $duty['key'], $changed, true)) {
            $told[] = ws_site_keeper_duty_name($duty);
            ws_keeper_stop_tell($keeper, 'tool_changed', $duty['key'], $duty['key'], $now);
        }
    }

    return $told;
}
