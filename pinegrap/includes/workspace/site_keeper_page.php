<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the new page the Site keeper makes. A person who may design
 * pages names one template page and one folder in the permission of a duty
 * (its "template" and its narrowing of the area New page); the keeper makes a
 * copy of that page there with its text and picture places filled, and nothing
 * else: ws_keeper_page_why() is asked by the maker itself, whoever pressed.
 * Naming a page here gives the keeper no role: the design save lets that one
 * page through (pg_designer_new_page_let()).
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * The system widgets a template may show: those that only show something. A
 * kind that is not here - a form, a step of an order, an account's part, one
 * that comes later - makes a page no template. Pure.
 *
 * @return string[]
 */
function ws_keeper_page_widgets()
{
    return array('menu_region', 'menu_sequence_region', 'language_switcher', 'login_region', 'cart_link', 'ad_region', 'tag_cloud_region', 'google_reviews', 'photo_gallery',
        'folder_view', 'form_list_view', 'catalog_listing', 'calendar_view', 'comments_recent');
}

/**
 * What a text of the design holds that no template may: a form other than a
 * search by address, or code a browser or the server runs. One that could not
 * be read to its end may hold it. Pure.
 *
 * @param string $text
 * @return string '' | form | code
 */
function ws_keeper_page_markup_why($text)
{
    $text = (string) $text;

    if (strpos($text, '<') === false) {
        return '';
    }

    // Its data for search engines runs nothing.
    $read = true;
    $text = ws_keeper_reading('replace', '~<script\b[^>]*\btype\s*=\s*["\']?application/ld\+json\b[^>]*>.*?</script\s*>~is', $text, $read, '');

    if (ws_keeper_reading('match', '~<(script|iframe|object|embed)\b|pg-custom-php|<\?(php|=)~i', $text, $read) || !$read) {
        return 'code';
    }

    // A search sends what is typed in the address and has no other field.
    $text = ws_keeper_reading('replace', '~<form\b([^>]*)>(.*?)</form\s*>~is', $text, $read, function ($match) use (&$read) {
        $posts = ws_keeper_reading('match', '~\bmethod\s*=\s*["\']?\s*post~i', $match[1], $read);
        $search = ws_keeper_reading('match', '~<input\b[^>]*\btype\s*=\s*["\']?search\b~i', $match[2], $read) || ws_keeper_reading('match', '~\brole\s*=\s*["\']?search\b~i', $match[1], $read);
        $other = ws_keeper_reading('match', '~<(textarea|select)\b|<input\b[^>]*\btype\s*=\s*["\']?(password|email|tel|file|number|date|checkbox|radio)\b~i', $match[2], $read);

        return (!$posts && $search && !$other) ? '' : $match[0];
    });
    $form = ws_keeper_reading('match', '~<(form|input|textarea|select)\b~i', $text, $read);

    return !$read ? 'code' : ($form ? 'form' : '');
}

/**
 * What a design holds that no template may. Pure.
 *
 * @param mixed $node a tree, or any part of one
 * @return string '' | form | code
 */
function ws_keeper_page_tree_why($node)
{
    if (is_string($node)) {
        return ws_keeper_page_markup_why($node);
    }

    if (!is_array($node)) {
        return '';
    }

    if ((($node['type'] ?? '') === 'content') && (($node['props']['contentType'] ?? '') === 'custom_php')) {
        return 'code';
    }

    foreach (array($node['type'] ?? '', $node['props']['tag'] ?? '', $node['props']['htmlTag'] ?? '') as $tag) {
        if (is_string($tag) && in_array(strtolower($tag), array('form', 'input', 'textarea', 'select'), true)) {
            return 'form';
        }
    }

    foreach ($node as $part) {
        $why = ws_keeper_page_tree_why($part);

        if ($why !== '') {
            return $why;
        }
    }

    return '';
}

/**
 * Whether a page's name says it is a legal page or a step of an order. One
 * that could not be read may be a legal page's. Pure but for the words of the
 * legal items in the panel's language.
 *
 * @param string $name a page's name, or a title
 * @return string '' | legal | checkout
 */
function ws_keeper_page_name_why($name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');

    $folded = pg_site_plan_address((string) $name);
    // Folded by a pattern too, which gives an empty name where it gave up.
    $read = (preg_last_error() === PREG_NO_ERROR) && mb_check_encoding((string) $name, 'UTF-8');
    $folded = ws_keeper_reading('replace', '/-\d+$/', $folded, $read, '');
    $own = pg_site_legal_names();

    foreach (pg_site_legal_items() as $key => $item) {
        foreach (array($item['is'], $item['maybe']) as $pattern) {
            if (($pattern !== '') && ws_keeper_reading('match', $pattern, $folded, $read)) {
                return 'legal';
            }
        }

        $said = pg_site_plan_address($own[$key] ?? '');
        $read = $read && (preg_last_error() === PREG_NO_ERROR);

        if ($folded === $said) {
            return 'legal';
        }
    }

    $step = ws_keeper_reading('match', '/^(shopping-)?(cart|basket)$|^(express-)?(checkout|order|payment|pay)(-(page|form|preview|receipt|step|details|information))?$|^(alisveris-)?sepet(im|iniz)?$|^(guvenli-)?(odeme|siparis)(-(sayfasi|formu|onayi|ozeti|adimi|bilgileri))?$|^kasa$/', $folded, $read);

    return !$read ? 'legal' : ($step ? 'checkout' : '');
}

/**
 * The parts a template's design is drawn from: its tree, and each shared
 * component in it, nested ones too, with what kind of widget it is. A
 * component that is gone is named, as nobody knows what it held, and so is a
 * part that is no whole JSON.
 *
 * @param string $tree_json
 * @return array trees (array[]), kinds (string[]), lost (bool)
 */
function ws_keeper_page_parts($tree_json)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php');

    $lost = false;
    $part = function ($json) use (&$lost) {
        $value = json_decode((string) $json, true);
        $lost = $lost || (($value === null) && !in_array(trim((string) $json), array('', 'null'), true));

        return $value;
    };
    $shared = function ($json) use (&$lost) {
        // Read here first, so that an error found after is of the list alone.
        ws_keeper_reading('match', '/"sharedId"/i', $json, $read);
        $ids = pg_sw_tree_shared_ids($json);
        $lost = $lost || !$read || (preg_last_error() !== PREG_NO_ERROR);

        return $ids;
    };
    $out = array('trees' => array($part($tree_json)), 'kinds' => array(), 'lost' => false);
    $ask = $shared($tree_json);
    $seen = array();

    while ($ask) {
        $rows = (array) db_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(', ', array_map('intval', $ask)) . ")");
        $lost = $lost || (count($rows) < count($ask));
        $seen = array_merge($seen, $ask);
        $inside = array();

        foreach ($rows as $row) {
            $config = $part($row['system_region_config']);
            $out['trees'][] = $part($row['tree_json']);

            if (is_array($config) && $config) {
                $out['trees'][] = $config;
                $out['kinds'][] = is_string($config['regionType'] ?? null) ? $config['regionType'] : '?';
            }

            $inside = array_merge($inside, $shared($row['tree_json']));
        }

        $ask = array_values(array_diff(array_unique($inside), $seen));
    }

    $out['lost'] = $lost;

    return $out;
}

/**
 * Whether the site's settings name a page as one of its legal pages.
 *
 * @param int    $page_id
 * @param string $name
 * @return bool
 */
function ws_keeper_page_legal_set($page_id, $name)
{
    $policy = defined('COOKIE_CONSENT_POLICY_URL') ? trim((string) parse_url(trim((string) COOKIE_CONSENT_POLICY_URL), PHP_URL_PATH), '/') : '';

    if (($policy !== '') && (basename($policy) === (string) $name)) {
        return true;
    }

    if (pg_schema_has('config', 'ecommerce_kvkk_page_id') && ((int) db_value('SELECT ecommerce_kvkk_page_id FROM config') === (int) $page_id)) {
        return true;
    }

    foreach (array('express_order_pages', 'order_preview_pages', 'affiliate_sign_up_form_pages') as $table) {
        if ((int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE terms_page_id = '" . (int) $page_id . "'") > 0) {
            return true;
        }
    }

    return false;
}

/**
 * Why a page may not be the keeper's template, '' where it may: a page on the
 * site, of a visual design, that is no step of an order, no legal page, shows
 * no form and runs no code. Read anew each time, as the page may have changed.
 *
 * @param int $page_id
 * @return string '' | gone | off_site | kind | legal | checkout | form | code
 */
function ws_keeper_page_template_why($page_id)
{
    ws_assist_pn_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php');

    $page = ws_assist_pn_template((int) $page_id);

    if (!is_array($page)) {
        return 'gone';
    }

    if (pg_checkout_page_off_site((int) $page_id)) {
        return 'off_site';
    }

    if ((string) db_value("SELECT page_type FROM page WHERE page_id = '" . (int) $page_id . "'") !== 'standard') {
        return 'kind';
    }

    foreach (array($page['page_name'], $page['page_title']) as $name) {
        $why = ws_keeper_page_name_why($name);

        if ($why !== '') {
            return $why;
        }
    }

    if (ws_keeper_page_legal_set((int) $page_id, $page['page_name'])) {
        return 'legal';
    }

    $parts = ws_keeper_page_parts($page['tree_json']);
    $steps = array('shopping_cart', 'express_order', 'shipping_address_and_arrival', 'shipping_method', 'billing_information', 'order_preview', 'order_view', 'order_form');

    if (array_intersect($steps, $parts['kinds'])) {
        return 'checkout';
    }

    if ($parts['lost'] || array_diff($parts['kinds'], ws_keeper_page_widgets()) || !empty(_pg_cf_page_form_widgets((int) $page_id))) {
        return 'form';
    }

    foreach ($parts['trees'] as $tree) {
        $why = ws_keeper_page_tree_why($tree);

        if ($why !== '') {
            return $why;
        }
    }

    return '';
}

/**
 * Whether a folder may hold the keeper's new pages: one that is there and
 * neither the Recycle Bin nor the drafts' own.
 *
 * @param int $folder_id
 * @return bool
 */
function ws_keeper_page_folder_open($folder_id)
{
    return ((int) $folder_id > 0) && ((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . (int) $folder_id . "'") > 0)
        && !in_array((int) $folder_id, array_map('intval', pg_page_off_site_folder_ids()), true);
}

/**
 * Whether a person may give the keeper this making now: they are still on the
 * site, may design pages, and edit both the template's folder and the page's.
 *
 * @param array|null $viewer
 * @param int        $template
 * @param int        $folder
 * @return bool
 */
function ws_keeper_page_person_may($viewer, $template, $folder)
{
    if (!function_exists('pg_designer_is_full')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    }

    if (!is_array($viewer) || pg_user_id_is_keeper($viewer['id'] ?? 0) || !pg_designer_is_full($viewer)) {
        return false;
    }

    $of = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $template . "'");

    return ($of !== null) && ($of !== false) && ws_viewer_folder_open($viewer, (int) $of) && ws_viewer_folder_open($viewer, (int) $folder);
}

/**
 * Whether a duty names all a new page takes: the area, a template and its
 * folder. Pure.
 *
 * @param array|null $duty ws_keeper_duty()
 * @return bool
 */
function ws_keeper_page_named($duty)
{
    return is_array($duty) && !empty($duty['can']) && in_array($duty['areas']['page_new'] ?? 'off', array('propose', 'apply'), true)
        && ((int) ($duty['template'] ?? 0) > 0) && ((int) ($duty['scope']['page_new']['folder'] ?? 0) > 0);
}

/**
 * May the keeper make or publish pages at all: ws_assist_pn_allowed() for the
 * keeper's own viewer, which has no designer's right. A new page where a duty
 * names a template; a publication for a page the keeper made. What one job may
 * is ws_keeper_page_why()'s and the gate's.
 *
 * @param string $type page_new | page_publish
 * @param int    $record_id
 * @return bool
 */
function ws_keeper_page_allowed($type, $record_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');

    if ((string) $type === 'page_publish') {
        return ((int) $record_id > 0) && (((int) $record_id === ws_assist_pn_making()['page']) || ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE requested_by = '" . PG_SITE_KEEPER_ID . "'
            AND record_type = 'page_new' AND action = 'create' AND status = 'applied' AND record_id = '" . (int) $record_id . "'") > 0));
    }

    $keeper = ws_site_keeper();

    if (((string) $type !== 'page_new') || ((int) $record_id > 0) || !ws_site_keeper_acts($keeper)) {
        return false;
    }

    foreach (ws_keeper_permission($keeper)['allowed']['duties'] ?? array() as $duty) {
        if (ws_keeper_page_named($duty)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the run of a job made its page already. One taken back by Undo was
 * made too.
 *
 * @param array $job
 * @param int   $change_id the change in hand, 0 for none
 * @return bool
 */
function ws_keeper_page_made($job, $change_id)
{
    $run = (int) ($job['run_id'] ?? 0);

    return (int) db_value("SELECT COUNT(*) FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE (j.id = '" . (int) $job['id'] . "'" . (($run > 0) ? " OR j.run_id = '" . $run . "'" : '') . ") AND c.id <> '" . (int) $change_id . "'
            AND c.record_type = 'page_new' AND c.action = 'create' AND c.status IN ('applying', 'applied', 'undone')") > 0;
}

/**
 * Why a new page of a keeper's job is not made, '' where it may be. The
 * permission, the template, the folder and the persons who gave them are read
 * now, at the making itself.
 *
 * @param array|null $job       ws_assist_jobs row
 * @param array      $values    template, folder, form, title
 * @param int        $change_id
 * @return string '' | permission | template | folder | address | one | what ws_keeper_page_template_why() says
 */
function ws_keeper_page_why($job, $values, $change_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    $keeper = ws_site_keeper();
    $duty = is_array($job) ? ws_keeper_duty_of($keeper, $job) : null;

    if (!ws_keeper_page_named($duty)) {
        return 'permission';
    }

    if ((int) ($values['template'] ?? 0) !== $duty['template']) {
        return 'template';
    }

    $why = ws_keeper_page_template_why($duty['template']);

    if ($why !== '') {
        return $why;
    }

    if ((int) ($values['form'] ?? 0) > 0) {
        return 'form';
    }

    $folder = (int) ($values['folder'] ?? 0);

    if (!in_array($folder, ws_assist_folder_tree((int) $duty['scope']['page_new']['folder']), true) || !ws_keeper_page_folder_open($folder)) {
        return 'folder';
    }

    if (ws_keeper_page_name_why((string) ($values['title'] ?? '')) !== '') {
        return 'address';
    }

    return ws_keeper_page_made($job, $change_id) ? 'one' : '';
}

/**
 * A reason in words, for a card, the run's log and the Permission step. Pure
 * but for lang().
 *
 * @param string $why
 * @return string '' for none
 */
function ws_keeper_page_said($why)
{
    $said = array(
        'permission' => lang('No duty of the Site keeper names a template page and a folder for new pages.'),
        'template'   => lang('The template page is not the one the Site keeper\'s permission names.'),
        'gone'       => lang('The template page is no page of a visual design any more: choose another in the Site keeper\'s permission.'),
        'off_site'   => lang('The template page is a draft or in the Recycle Bin: choose a page that is on the site.'),
        'kind'       => lang('The template page has a job of its own on the site: choose an ordinary page.'),
        'legal'      => lang('A legal page is never a template of the Site keeper.'),
        'checkout'   => lang('A page of the cart, the checkout or the payment is never a template of the Site keeper.'),
        'form'       => lang('A page that shows a form or a part for members is never a template of the Site keeper.'),
        'code'       => lang('A page with a script or code of its own is never a template of the Site keeper.'),
        'folder'     => lang('The Site keeper makes pages only in the folder its permission names.'),
        'address'    => lang('The title names a legal page or a step of an order, and the Site keeper makes none.'),
        'one'        => lang('The Site keeper makes one page in a run, and this run has made its own.'),
    );

    return (string) ($said[(string) $why] ?? '');
}

/**
 * Whether a change is one of the keeper's: its job is, or it asked for it.
 * Pure.
 *
 * @param array      $change ws_ai_changes row
 * @param array|null $job
 * @return bool
 */
function ws_keeper_page_is($change, $job)
{
    return pg_user_id_is_keeper($change['requested_by'] ?? 0) || (is_array($job) && pg_user_id_is_keeper($job['actor_id'] ?? 0));
}

/**
 * Whether a person changed a page the keeper made: a save of the design by
 * somebody else, or the page's last hand. Taking the keeper's own publication
 * back is no such change (ws_change_write_page_publish()).
 *
 * @param int $page_id
 * @return bool
 */
function ws_keeper_page_touched($page_id)
{
    $by = db_value("SELECT page_user FROM page WHERE page_id = '" . (int) $page_id . "'");

    return (($by !== null) && ($by !== false) && !pg_user_id_is_keeper($by))
        || (pg_page_revisions_ready() && ((int) db_value("SELECT COUNT(*) FROM page_revisions WHERE page_id = '" . (int) $page_id . "' AND user_id <> '" . PG_SITE_KEEPER_ID . "'") > 0));
}

/**
 * A plan of asked duties with the template and the folder that stand. An
 * assistant's answer names no template, so a duty asked about again keeps the
 * one a person gave it, with its folder. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $plan    ws_keeper_plan()
 * @return array ws_keeper_plan()
 */
function ws_keeper_page_carried($allowed, $plan)
{
    foreach ($plan['duties'] as $at => $duty) {
        $was = ws_keeper_plan_duty($allowed, $duty['key']);

        if ($was && ws_keeper_page_named($was) && ($duty['template'] === 0)) {
            $plan['duties'][$at] = ws_keeper_page_put($duty, $was['template'], $was['scope']['page_new']['folder']);
        }
    }

    return $plan;
}

/**
 * A duty with this template and this folder, as far as it makes new pages.
 * Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @param int   $template
 * @param int   $folder
 * @return array
 */
function ws_keeper_page_put($duty, $template, $folder)
{
    if (in_array($duty['areas']['page_new'] ?? 'off', array('propose', 'apply'), true)) {
        $duty['template'] = (int) $template;
        $duty['scope']['page_new'] = array('folder' => (int) $folder);
    }

    return $duty;
}

/**
 * The plan with the template and the folder a person chose on the step
 * "Permission", and what to take out of it: a duty for which none is chosen
 * makes no page.
 *
 * @param array $viewer
 * @param array $plan ws_keeper_plan()
 * @param mixed $sent duty key => template, folder (0 for the template's own)
 * @param array $off  ws_keeper_plan_narrow()
 * @return array plan, off, error
 */
function ws_keeper_page_chosen($viewer, $plan, $sent, $off)
{
    foreach ($plan['duties'] as $at => $duty) {
        if (!$duty['can'] || !in_array($duty['areas']['page_new'] ?? 'off', array('propose', 'apply'), true) || (($off['duties'][$duty['key']] ?? null) === true)) {
            continue;
        }

        $one = is_array($sent) ? ($sent[$duty['key']] ?? null) : null;
        // One that was not sent is not chosen.
        $template = ws_scheduled_draft_int($one['template'] ?? 0);

        if ($template <= 0) {
            $off = is_array($off) ? $off : array();
            $off['duties'] = is_array($off['duties'] ?? null) ? $off['duties'] : array();
            $off['duties'][$duty['key']] = is_array($off['duties'][$duty['key']] ?? null) ? $off['duties'][$duty['key']] : array();
            $off['duties'][$duty['key']]['areas'] = array('page_new' => 'read') + (is_array($off['duties'][$duty['key']]['areas'] ?? null) ? $off['duties'][$duty['key']]['areas'] : array());
            continue;
        }

        $why = ws_keeper_page_template_why($template);
        $folder = ws_scheduled_draft_int($one['folder'] ?? 0);
        $folder = ($folder > 0) ? $folder : (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . $template . "'");

        if ($why !== '') {
            return array('plan' => $plan, 'off' => $off, 'error' => ws_keeper_page_said($why));
        }

        if (!ws_keeper_page_folder_open($folder) || !ws_keeper_page_person_may($viewer, $template, $folder)) {
            return array('plan' => $plan, 'off' => $off, 'error' => lang('Choose a template page and a folder that you may edit yourself.'));
        }

        $plan['duties'][$at] = ws_keeper_page_put($duty, $template, $folder);
    }

    return array('plan' => ws_keeper_plan($plan), 'off' => $off, 'error' => '');
}

/**
 * The pages a person may choose from: the box's own list, less those that are
 * no template by their kind or their name. The whole check comes with the
 * press, as it reads each page's design.
 *
 * @param array $viewer
 * @return array page id => title
 */
function ws_keeper_page_offered($viewer)
{
    ws_assist_pn_load();
    $offered = array_column(ws_assist_pn_templates_offered($viewer), 'label', 'id');
    $out = array();

    foreach ($offered ? (array) db_items("SELECT page_id, page_name, page_title FROM page WHERE page_type = 'standard' AND page_id IN (" . implode(', ', array_map('intval', array_keys($offered))) . ")") : array() as $row) {
        if ((ws_keeper_page_name_why($row['page_name']) === '') && (ws_keeper_page_name_why($row['page_title']) === '')) {
            $out[(int) $row['page_id']] = $offered[(int) $row['page_id']];
        }
    }

    return array_intersect_key($offered, $out);
}

/**
 * The name of a page as the permission says it.
 *
 * @param int $page_id
 * @return string
 */
function ws_keeper_page_called($page_id)
{
    $row = db_item("SELECT page_name, page_title FROM page WHERE page_id = '" . (int) $page_id . "'");
    $name = is_array($row) ? ((trim((string) $row['page_title']) !== '') ? (string) $row['page_title'] : (string) $row['page_name']) : '';

    return ($name !== '') ? $name : lang('a page that is gone');
}

/**
 * The page a duty's new pages are copies of and their folder, under the facts
 * of a permission that stands.
 *
 * @param array $duty ws_keeper_duty()
 * @return string HTML, '' for a duty without a template
 */
function ws_keeper_page_fact($duty)
{
    if (empty($duty['template'])) {
        return '';
    }

    $folder = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) ($duty['scope']['page_new']['folder'] ?? 0) . "'");

    return '<dl class="ws-keeper-facts mt-2"><div class="ws-keeper-fact"><dt>' . h(lang('Template page')) . '</dt><dd>' . h(ws_keeper_page_called($duty['template'])) . '</dd></div>'
        . '<div class="ws-keeper-fact"><dt>' . h(lang('Folder of new pages')) . '</dt><dd>' . h((string) $folder) . '</dd></div></dl>';
}

/**
 * "New pages" on the step "Permission": for each duty that makes new pages the
 * page they are copies of and the folder they go to. Nothing where no duty
 * makes one.
 *
 * @param array $viewer
 * @param array $plan ws_keeper_plan()
 * @return string HTML
 */
function ws_keeper_page_html($viewer, $plan)
{
    $duties = array_filter($plan['duties'], function ($duty) {
        return $duty['can'] && in_array($duty['areas']['page_new'] ?? 'off', array('propose', 'apply'), true);
    });

    if (!$duties) {
        return '';
    }

    $templates = ws_keeper_page_offered($viewer);
    $folders = array_column(ws_assist_folders_offered($viewer), 'label', 'id');
    $options = function ($list, $chosen, $none) {
        $html = '<option value="0">' . h($none) . '</option>';

        foreach ($list as $id => $label) {
            $html .= '<option value="' . (int) $id . '"' . (((int) $id === (int) $chosen) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        return $html;
    };
    $html = '';

    foreach ($duties as $duty) {
        $id = 'ws-keeper-page-' . $duty['key'] . '-';
        $html .= '<div data-ws-keeper-page="' . h($duty['key']) . '">'
            . ((count($duties) > 1) ? '<p class="pg-text-2 mb-3">' . h(($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80)) . '</p>' : '')
            . '<div class="ws-keeper-reports"><div><label class="pg-field-label" for="' . h($id) . 'template">' . h(lang('Template page')) . '</label><select class="pg-input" id="' . h($id) . 'template" data-page-part="template" aria-describedby="' . h($id) . 'template-help">'
            . $options($templates, $duty['template'], lang('None: it makes no new pages')) . '</select>'
            . '<p class="pg-field-help mb-0" id="' . h($id) . 'template-help">' . h(lang('A new page is a copy of this one. I fill its texts and pictures and change nothing of its design; this page itself stays as it is.')) . '</p></div>'
            . '<div><label class="pg-field-label" for="' . h($id) . 'folder">' . h(lang('Folder')) . '</label><select class="pg-input" id="' . h($id) . 'folder" data-page-part="folder" aria-describedby="' . h($id) . 'folder-help">'
            . $options($folders, (int) ($duty['scope']['page_new']['folder'] ?? 0), lang('The template page\'s folder')) . '</select>'
            . '<p class="pg-field-help mb-0" id="' . h($id) . 'folder-help">' . h(lang('I make new pages here and in the folders under it, one in a run at most.')) . '</p></div></div></div>';
    }

    return '<div data-ws-keeper-pages><div class="pg-group-label mb-3">' . h(lang('New pages')) . '</div><div class="ws-keeper-allow">' . $html . '</div></div>';
}
