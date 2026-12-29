<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Publishing a design opened from a template onto a site that has pages.
 * When the site has a home page, or a page whose name the template brings
 * too, the Publish sheet asks: "Make this the site's design" or "Install
 * beside it". The first sends the earlier pages of the same name to the
 * Recycle Bin (their names are parked there, so they can be restored),
 * gives the template's pages their own names instead of the "-2" ones they
 * opened with, and makes the template's home page the site's home page.
 * The second is what Publish did before. Nothing is deleted for good. The
 * sheet asks; the save does it, once nothing can refuse it any more.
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
 * The names the template's pages ask for, key => name, in the template's
 * order, as opening it chooses them (pg_design_template_page_name(): the
 * page's `name` in plain letters, else its key). A page whose `requires` this site
 * does not meet is left out, as opening the template leaves it out. Pure
 * when $met is.
 *
 * @param array    $tpl a template (pg_design_template())
 * @param callable $met function (string $requirement): bool
 * @return array key => name
 */
function pg_design_template_page_names($tpl, $met = '_pg_tpl_requirement_met')
{
    $out = array();

    foreach ((is_array($tpl) && isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if (!is_array($p) || !isset($p['key']) || !is_scalar($p['key'])) {
            continue;
        }

        if (!call_user_func($met, isset($p['requires']) ? $p['requires'] : '')) {
            continue;
        }

        $out[(string) $p['key']] = pg_design_template_page_name($p);
    }

    return $out;
}

/**
 * The names the template writes that are not the ones its pages get, key =>
 * name: "menü" of a page that opens as "menu". A site made from the template
 * before the names were put in plain letters has its pages under them. Pure.
 *
 * @param array $tpl   a template (pg_design_template())
 * @param array $names pg_design_template_page_names()
 * @return array key => name
 */
function pg_design_template_written_names($tpl, $names)
{
    $out = array();

    foreach ((is_array($tpl) && isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if (!is_array($p) || !isset($p['key'], $p['name']) || !is_scalar($p['key']) || !is_scalar($p['name'])) {
            continue;
        }

        $key = (string) $p['key'];
        $name = trim((string) $p['name']);

        if ($name !== '' && isset($names[$key]) && $name !== $names[$key]) {
            $out[$key] = $name;
        }
    }

    return $out;
}

/**
 * Which of the site's pages meet the template's: those with a name the
 * template brings too (compared without case, as page names are), and the
 * site's home page. Pure.
 *
 * @param array $names   key => name (pg_design_template_page_names())
 * @param array $site    the site's pages outside the Recycle Bin, each
 *                       array('page_id', 'page_name', 'page_home' => 'yes'|'no')
 * @param array $written key => name (pg_design_template_written_names()): a
 *                       page under such a name meets the template page too
 * @return array pages: the rows of the same name, each with the template
 *               `key` it meets; home: the home page's row or null
 */
function pg_design_template_clashes($names, $site, $written = array())
{
    $wanted = array();

    foreach ((array) $written as $key => $name) {
        $wanted[mb_strtolower((string) $name, 'UTF-8')] = (string) $key;
    }

    foreach ((array) $names as $key => $name) {
        $wanted[mb_strtolower((string) $name, 'UTF-8')] = (string) $key;
    }

    $out = array('pages' => array(), 'home' => null);

    foreach ((array) $site as $row) {
        if (!is_array($row) || !isset($row['page_name'])) {
            continue;
        }

        $lower = mb_strtolower((string) $row['page_name'], 'UTF-8');

        if (isset($wanted[$lower])) {
            $out['pages'][] = $row + array('key' => $wanted[$lower]);
        }

        if (isset($row['page_home']) && (string) $row['page_home'] === 'yes' && $out['home'] === null) {
            $out['home'] = $row;
        }
    }

    return $out;
}

/**
 * The clashes the open tabs answer: a page of the same name meets a template
 * page only while that page's tab is open, as nothing else of its name is
 * written; one whose tab the operator closed stays on the site. The home
 * page is kept as it is. Pure.
 *
 * @param array      $clashes pg_design_template_clashes()
 * @param array|null $tabs    the never-saved tabs (pg_design_template_replace_tabs()),
 *                            null when the editor did not send them
 * @return array pg_design_template_clashes()
 */
function pg_design_template_clashes_for_tabs($clashes, $tabs)
{
    if ($tabs === null || !is_array($clashes)) {
        return $clashes;
    }

    $open = array();

    foreach ((array) $tabs as $t) {
        if (is_array($t) && isset($t['key'])) {
            $open[(string) $t['key']] = true;
        }
    }

    $pages = array();

    foreach (isset($clashes['pages']) ? (array) $clashes['pages'] : array() as $row) {
        if (isset($row['key']) && isset($open[(string) $row['key']])) {
            $pages[] = $row;
        }
    }

    $clashes['pages'] = $pages;

    return $clashes;
}

/**
 * Whether Publish asks: the site has a home page or a page of a name the
 * template brings. Pure.
 *
 * @param array $clashes pg_design_template_clashes()
 * @return bool
 */
function pg_design_template_clash_asks($clashes)
{
    return is_array($clashes) && (!empty($clashes['pages']) || !empty($clashes['home']));
}

/**
 * Whether a tab's name is the one opening the template chose for the page:
 * its own name, or that name with a number (_pg_tpl_unique_page_name(),
 * "anasayfa-2"). A name the operator typed is neither. Pure.
 *
 * @param string $current the tab's page name now
 * @param string $wanted  the name the template asks for
 * @return bool
 */
function pg_design_template_opened_as($current, $wanted)
{
    $current = mb_strtolower(trim((string) $current), 'UTF-8');
    $wanted = mb_strtolower(trim((string) $wanted), 'UTF-8');

    if ($wanted === '' || $current === '') {
        return false;
    }

    if ($current === $wanted) {
        return true;
    }

    return strpos($current, $wanted . '-') === 0 && ctype_digit(substr($current, strlen($wanted) + 1));
}

/**
 * What "Make this the site's design" does to the tabs. Pure when $is_free
 * is.
 *
 * A tab opened with a numbered name ("anasayfa-2") gets the template's own
 * name when that is free now (the earlier page went to the Recycle Bin);
 * a name still taken (a page that could not be moved, a file) or one the
 * operator typed stays as it is. A tab opened under a name the template
 * writes ("menü-2", before the names were in plain letters) gets that one
 * back. The home tab is the template's page keyed 'home', else its first
 * page, as opening the template chooses it.
 *
 * @param array    $tabs    the never-saved tabs, each array('tab', 'key'
 *                          (the template page's key), 'name')
 * @param array    $names   key => name, in the template's order
 * @param callable $is_free function (string $name): bool
 * @param callable $address function (string $name): string, the page's
 *                          address as the links write it
 * @param array    $written key => name (pg_design_template_written_names())
 * @return array names: tab => new name; home: the home tab's key or '';
 *               map: old address => new address, for the links
 */
function pg_design_template_replace_plan($tabs, $names, $is_free, $address, $written = array())
{
    $out = array('names' => array(), 'home' => '', 'map' => array());
    $by_key = array();

    foreach ((array) $tabs as $t) {
        if (is_array($t) && isset($t['tab'], $t['key']) && isset($names[(string) $t['key']]) && !isset($by_key[(string) $t['key']])) {
            $by_key[(string) $t['key']] = $t;
        }
    }

    $held = array();

    foreach ($by_key as $t) {
        $held[mb_strtolower((string) $t['name'], 'UTF-8')] = true;
    }

    foreach ($names as $key => $wanted) {
        if (!isset($by_key[$key])) {
            continue;
        }

        $t = $by_key[$key];
        $current = trim((string) $t['name']);

        if ($out['home'] === '' && ((string) $key === 'home')) {
            $out['home'] = (string) $t['tab'];
        }

        if (isset($written[$key]) && !pg_design_template_opened_as($current, $wanted)) {
            $wanted = (string) $written[$key];
        }

        if ($current === $wanted || !pg_design_template_opened_as($current, $wanted)) {
            continue;
        }

        // Another tab of this design carries the name: two tabs of one name
        // stop the save.
        $lower = mb_strtolower($wanted, 'UTF-8');

        if (isset($held[$lower]) || !call_user_func($is_free, $wanted)) {
            continue;
        }

        $held[$lower] = true;
        $out['names'][(string) $t['tab']] = $wanted;
        $out['map'][call_user_func($address, $current)] = call_user_func($address, $wanted);
    }

    if ($out['home'] === '') {
        foreach ($names as $key => $wanted) {
            if (isset($by_key[$key])) {
                $out['home'] = (string) $by_key[$key]['tab'];
                break;
            }
        }
    }

    return $out;
}

/**
 * The site's pages outside the Recycle Bin that meet the template's: of a
 * name it brings, and the home page.
 *
 * @param array $names   key => name
 * @param array $written key => name (pg_design_template_written_names())
 * @return array pg_design_template_clashes()
 */
function pg_design_template_site_clashes($names, $written = array())
{
    $in = array();

    foreach (array_unique(array_merge(array_values((array) $names), array_values((array) $written))) as $name) {
        $in[] = "'" . e(mb_strtolower((string) $name, 'UTF-8')) . "'";
    }

    $where = $in ? "(LOWER(page_name) IN (" . implode(',', $in) . ") OR page_home = 'yes')" : "page_home = 'yes'";
    $rows = db_items("SELECT page_id, page_name, page_home FROM page WHERE " . $where
        . pg_designer_not_binned_sql('page_folder') . " ORDER BY page_name");

    return pg_design_template_clashes($names, is_array($rows) ? $rows : array(), $written);
}

/**
 * The requirement test of the template opened by $user, for
 * pg_design_template_page_names(): the pages Publish replaces are the ones
 * the template opened with (pg_design_template_requirement_met()).
 *
 * @param array $tpl
 * @param array $user
 * @return callable function (string $requirement): bool
 */
function pg_design_template_opened_met($tpl, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

    return function ($requirement) use ($tpl, $user) {
        return pg_design_template_requirement_met($tpl, $requirement, $user);
    };
}

/**
 * What the sheet asks before Publish, with its words: nothing for a site
 * with neither a home page nor a page of the same name, or for a user who
 * may not set the site up.
 *
 * @param array      $tpl
 * @param array      $user
 * @param array|null $tabs the never-saved tabs, null when not sent: a page
 *                         whose template tab is closed is no clash
 * @return array ask (bool), and with it heading, legend, choices
 *               (value, icon, title, text), pages (names), home (name), line
 */
function pg_design_template_replace_preview($tpl, $user, $tabs = null)
{
    if (!is_array($tpl) || !pg_design_template_publish_may($user)) {
        return array('ask' => false);
    }

    $names = pg_design_template_page_names($tpl, pg_design_template_opened_met($tpl, $user));
    $clashes = pg_design_template_clashes_for_tabs(pg_design_template_site_clashes($names, pg_design_template_written_names($tpl, $names)), $tabs);

    if (!pg_design_template_clash_asks($clashes)) {
        return array('ask' => false);
    }

    $pages = array();

    foreach ($clashes['pages'] as $row) {
        $pages[] = (string) $row['page_name'];
    }

    $home = $clashes['home'] ? (string) $clashes['home']['page_name'] : '';
    $home_kept = ($home !== '') && !in_array($home, $pages, true);

    return array(
        'ask'     => true,
        'heading' => lang('This site already has pages'),
        'legend'  => lang('How should this design go on the site?'),
        'choices' => array(
            array(
                'value' => 'replace',
                'icon'  => 'bi-house-check',
                'title' => lang('Make this the site\'s design'),
                'text'  => $pages
                    ? lang('Its home page becomes the site\'s home page. The earlier pages of the same name go to the Recycle Bin, where you can restore them.')
                    : lang('Its home page becomes the site\'s home page. The earlier pages stay on the site.'),
            ),
            array(
                'value' => 'beside',
                'icon'  => 'bi-layers',
                'title' => lang('Install beside it'),
                'text'  => lang('Every page stays and the site keeps its home page. A name already in use gets a number, such as -2.'),
            ),
        ),
        'pages'   => $pages,
        'home'    => $home,
        'line'    => $pages
            ? lang(array('string' => 'Same name on the site: {var:1}', 'vars' => implode(', ', array_slice($pages, 0, 8)) . ((count($pages) > 8) ? ' …' : '')))
            : '',
        'home_line' => $home_kept ? lang(array('string' => 'Home page now: {var:1}', 'vars' => $home)) : '',
        'missing' => lang('Choose how this design goes on the site.'),
    );
}

/**
 * Points the links in the template's own widget and shared component rows
 * at the new addresses. Only rows this template made (`template_origin` or
 * the `template:` category naming it) are written.
 *
 * @param array  $tpl
 * @param int[]  $ids the rows the editor opened the template with
 * @param array  $map old address => new address
 * @return int rows written
 */
function pg_design_template_replace_relink_rows($tpl, $ids, $map)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if (!$map || !$ids || !isset($tpl['id'])) {
        return 0;
    }

    $mark = (string) $tpl['id'] . '/';
    $rows = db_items("SELECT id, category, system_region_config, tree_json FROM shared_components
                      WHERE id IN (" . implode(',', array_slice($ids, 0, 500)) . ")");
    $written = 0;

    foreach (is_array($rows) ? $rows : array() as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);
        $origin = (is_array($cfg) && isset($cfg['template_origin'])) ? (string) $cfg['template_origin'] : '';
        $category = (string) $row['category'];

        if (strpos($origin, $mark) !== 0 && strpos($category, 'template:' . $mark) !== 0) {
            continue;
        }

        $set = array();

        if (is_array($cfg)) {
            $new_cfg = pg_design_template_relink($cfg, $map);

            if ($new_cfg !== $cfg) {
                $set[] = "system_region_config = '" . e(json_encode($new_cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "'";
            }
        }

        $tree = json_decode((string) $row['tree_json'], true);

        if (is_array($tree)) {
            $new_tree = pg_design_template_relink($tree, $map);
            $tree_json = ($new_tree !== $tree) ? pg_designer_tree_encode($new_tree) : '';

            if ($tree_json !== '') {
                $set[] = "tree_json = '" . e($tree_json) . "'";
            }
        }

        if ($set && db("UPDATE shared_components SET " . implode(', ', $set) . ", updated_at = '" . time() . "' WHERE id = '" . (int) $row['id'] . "' LIMIT 1") !== false) {
            $written++;
        }
    }

    return $written;
}

/**
 * The posted tabs a save writes for the first time, under the names its
 * pages carry now (pg_design_template_first_save_names() may have moved one
 * on). A tab the save does not hold replaces nothing. Pure.
 *
 * @param array $tabs  pg_design_template_replace_tabs()
 * @param array $pages the save's page list
 * @return array
 */
function pg_design_template_replace_saved_tabs($tabs, $pages)
{
    $new = array();

    foreach ((array) $pages as $p) {
        if (is_array($p) && isset($p['key']) && empty($p['page_id'])) {
            $new[(string) $p['key']] = trim((string) (isset($p['page_name']) ? $p['page_name'] : ''));
        }
    }

    $out = array();

    foreach ((array) $tabs as $t) {
        if (isset($new[$t['tab']])) {
            $out[] = array('tab' => $t['tab'], 'key' => $t['key'], 'name' => $new[$t['tab']]);
        }
    }

    return $out;
}

/**
 * The save's pages with the home tab as the site's home page, on the site,
 * and no other new page as one. Set before the save checks its pages, so
 * that they are checked in the state they are written in. Pure.
 *
 * @param array  $pages the save's page list
 * @param string $home  the home tab's key, '' for none
 * @return array $pages
 */
function pg_design_template_replace_home_pages($pages, $home)
{
    if ((string) $home === '') {
        return $pages;
    }

    foreach ($pages as $i => $p) {
        if (!is_array($p) || !empty($p['page_id'])) {
            continue;
        }

        $is_home = isset($p['key']) && (string) $p['key'] === (string) $home;
        $pages[$i]['page_home'] = $is_home ? 1 : 0;

        if ($is_home) {
            $pages[$i]['page_draft'] = 0;
        }
    }

    return $pages;
}

/**
 * The save's pages under the names of the plan, with the links of every
 * page (its tree, its settings, its form) following. Pure.
 *
 * @param array $pages the save's page list
 * @param array $plan  pg_design_template_replace_plan()
 * @return array $pages
 */
function pg_design_template_replace_name_pages($pages, $plan)
{
    foreach ($pages as $i => $p) {
        if (!is_array($p)) {
            continue;
        }

        foreach ($plan['map'] ? $p : array() as $field => $value) {
            if ($field !== 'page_name' && $field !== 'key') {
                $pages[$i][$field] = pg_design_template_relink($value, $plan['map']);
            }
        }

        if (empty($p['page_id']) && isset($p['key'], $plan['names'][(string) $p['key']])) {
            $pages[$i]['page_name'] = $plan['names'][(string) $p['key']];
        }
    }

    return $pages;
}

/**
 * The tab that becomes the site's home page, '' for none.
 *
 * @param array $tpl
 * @param array $user
 * @param array $tabs pg_design_template_replace_saved_tabs()
 * @return string
 */
function pg_design_template_replace_home($tpl, $user, $tabs)
{
    $plan = pg_design_template_replace_plan($tabs, pg_design_template_page_names($tpl, pg_design_template_opened_met($tpl, $user)),
        function () { return false; }, 'strval');

    return $plan['home'];
}

/**
 * "Make this the site's design", in the save that writes the design for the
 * first time: the earlier pages of the same name go to the Recycle Bin
 * (pg_recycle_page(): their names are parked, a restore brings them back),
 * then the plan for the tabs, and the template's rows relinked. A page that
 * may not be moved stays, and its tab keeps the numbered name. Called once
 * nothing can refuse the save any more, right before its pages are written.
 *
 * @param array $tpl
 * @param array $user
 * @param array $tabs    pg_design_template_replace_saved_tabs()
 * @param int[] $row_ids the template's rows the editor opened
 * @param array $pages   the save's page list: a name one of them carries is
 *                       not given to another
 * @return array names, home, map (pg_design_template_replace_plan()), and
 *               notes, warnings (pg_design_template_replace_messages())
 */
function pg_design_template_replace_run($tpl, $user, $tabs, $row_ids, $pages = array())
{
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    $binned = array();
    $refused = array();
    $names = pg_design_template_page_names($tpl, pg_design_template_opened_met($tpl, $user));
    $written = pg_design_template_written_names($tpl, $names);
    // A page whose template tab the operator closed is replaced by nothing:
    // it stays on the site.
    $clashes = pg_design_template_clashes_for_tabs(pg_design_template_site_clashes($names, $written), $tabs);

    foreach ($clashes['pages'] as $row) {
        $r = pg_recycle_page((int) $row['page_id'], $user);

        if ($r['status'] === 'binned') {
            $binned[] = (string) $row['page_name'];
        } elseif ($r['message'] !== '') {
            $refused[] = array('name' => (string) $row['page_name'], 'message' => (string) $r['message'], 'key' => (string) $row['key']);
        }
    }

    $held = array();

    foreach ((array) $pages as $p) {
        if (is_array($p) && isset($p['page_name'])) {
            $held[mb_strtolower(trim((string) $p['page_name']), 'UTF-8')] = true;
        }
    }

    $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $plan = pg_design_template_replace_plan(
        $tabs,
        $names,
        function ($name) use ($held) {
            return !isset($held[mb_strtolower((string) $name, 'UTF-8')]) && check_name_availability(array('name' => $name));
        },
        function ($name) use ($base) {
            return $base . encode_url_path($name);
        },
        $written
    );
    pg_design_template_replace_relink_rows($tpl, $row_ids, $plan['map']);

    foreach ($refused as $i => $r) {
        foreach ($tabs as $t) {
            if ($t['key'] === $r['key']) {
                $refused[$i]['saved'] = isset($plan['names'][$t['tab']]) ? $plan['names'][$t['tab']] : $t['name'];
            }
        }
    }

    if ($binned) {
        log_activity(lang(array(
            'string' => 'publishing the design template "{var:1}" as the site\'s design moved to the Recycle Bin: {var:2}',
            'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', implode(', ', $binned)))),
            isset($user['username']) ? (string) $user['username'] : '');
    }

    return $plan + pg_design_template_replace_messages($binned, $refused);
}

/**
 * What "Make this the site's design" did, for the save's notes and warnings:
 * the pages moved to the Recycle Bin (the first five by name), then one line a page that could not be
 * moved, with the reason and the name its new page is saved under. Pure but
 * for lang().
 *
 * @param string[] $binned  the names moved
 * @param array    $refused list of array('name', 'message', 'saved')
 * @return array notes, warnings: lists of texts
 */
function pg_design_template_replace_messages($binned, $refused)
{
    $out = array('notes' => array(), 'warnings' => array());

    if ($binned) {
        // A whole site's names would not fit a message: the first five, the
        // Site Log and the Recycle Bin hold them all.
        $more = count($binned) - 5;
        $list = implode(', ', array_slice($binned, 0, 5)) . ($more > 0
            ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');
        $out['notes'][] = lang(array('string' => 'Moved to the Recycle Bin: {var:1}', 'vars' => array($list)));
    }

    foreach ((array) $refused as $r) {
        $out['warnings'][] = lang(array(
            'string' => 'The earlier page "{var:1}" stayed on the site: {var:2} The new page was saved as "{var:3}".',
            'vars'   => array($r['name'], $r['message'], isset($r['saved']) ? $r['saved'] : '')));
    }

    return $out;
}

/**
 * The tabs the sheet posts, cleaned: at most 200, each array('tab', 'key',
 * 'name') of strings. Pure.
 *
 * @param mixed $posted
 * @return array
 */
function pg_design_template_replace_tabs($posted)
{
    $out = array();

    foreach (is_array($posted) ? array_slice($posted, 0, 200) : array() as $t) {
        if (!is_array($t) || !isset($t['tab'], $t['key'], $t['name']) || !is_scalar($t['tab']) || !is_scalar($t['key']) || !is_scalar($t['name'])) {
            continue;
        }

        $out[] = array('tab' => (string) $t['tab'], 'key' => (string) $t['key'], 'name' => (string) $t['name']);
    }

    return $out;
}
