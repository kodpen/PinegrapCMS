<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages list (view_pages.php) on the list table driver: the screen,
 * the driver's rows action (list_table_rows) and the bulk actions
 * (edit_pages.php) read it through pg_page_list_source().
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The switches the list changes in place.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');

/**
 * The style each folder hands down to a page without a style of its own:
 * the folder's style for the device type, else its nearest parent's, as
 * get_style() walks the chain, but for all folders from one read. A root
 * folder (level 0) without a style, a missing parent or a loop ends at 0.
 *
 * @param array  $folders     rows: folder_id, folder_parent, folder_level,
 *                            folder_style, mobile_style_id
 * @param string $device_type 'desktop' or 'mobile'
 * @return array folder id => style id (0 for none)
 */
function pg_page_list_folder_styles($folders, $device_type)
{
    $column = ($device_type === 'mobile') ? 'mobile_style_id' : 'folder_style';
    $by_id = array();

    foreach ((array) $folders as $folder) {
        if (is_array($folder) && isset($folder['folder_id'])) {
            $by_id[(int) $folder['folder_id']] = $folder;
        }
    }

    $styles = array();

    foreach (array_keys($by_id) as $start) {
        $path = array();
        $id = $start;
        $style = 0;

        while (true) {
            if (isset($styles[$id])) {
                $style = $styles[$id];
                break;
            }

            if (!isset($by_id[$id]) || isset($path[$id])) {
                break;
            }

            $path[$id] = true;
            $folder = $by_id[$id];

            if ((int) ($folder[$column] ?? 0) > 0) {
                $style = (int) $folder[$column];
                break;
            }

            if ((int) ($folder['folder_level'] ?? 0) === 0) {
                break;
            }

            $id = (int) ($folder['folder_parent'] ?? 0);
        }

        foreach (array_keys($path) as $seen) {
            $styles[$seen] = $style;
        }
    }

    ksort($styles);

    return $styles;
}

/**
 * The views the filter menu offers: label (also the screen's heading),
 * description, condition, the folder access type it keeps to, and what
 * the custom form and RSS views join. The SEO views are offered only once
 * the columns they read exist.
 *
 * @return array filter => array('label', 'description', 'where' => SQL or
 *               '', 'access' => access control type or '', 'joins' => alias =>
 *               LEFT JOIN, 'select' => SQL or '', 'group' => bool)
 */
function pg_page_list_filters()
{
    $types = function ($types) {
        $parts = array();

        foreach ($types as $type) {
            $parts[] = "page.page_type = '" . $type . "'";
        }

        return '(' . implode(' OR ', $parts) . ')';
    };

    $filters = array(
        'all_my_pages' => array(lang('All My Pages'), lang('All pages that I can edit &amp; duplicate.'), ''),
        'all_my_archived_pages' => array(lang('All My Archived Pages'), lang('All archived pages that I can edit & duplicate.'), ''),
        'my_home_pages' => array(lang('My Home Pages'), lang('These pages are rotated as the website\'s home page.'), "(page.page_home = 'yes')"),
        'my_searchable_pages' => array(lang('My Searchable Pages'), lang('Depending on the page\'s access control, these pages can be found using the built-in site search feature.'), "(page.page_search = '1')"),
        'my_unsearchable_pages' => array(lang('My Unsearchable Pages'), lang('These pages cannot be found using the built-in site search.'), "(page.page_search = '0')"),
        'my_sitemap_pages' => array(lang('My Site Map Pages'), lang('These are Public Pages that appear in the sitemap.xml file so search engines can find them.'), "(page.sitemap = '1')", 'public'),
        'my_rss_enabled_pages' => array(lang('My RSS Enabled Pages'), lang('These are Public Pages that are able to broadcast RSS feeds.'),
            "(((page.page_type = 'form list view') AND (form_fields.rss_field != '')) OR " . substr($types(array('calendar view', 'catalog', 'catalog detail', 'order form')), 1, -1) . ')', 'public'),
        'my_standard_pages' => array(lang('My Standard Pages'), lang('These pages only contain content and do not contain any built-in interactive features.'), $types(array('standard'))),
        'my_photo_gallery_pages' => array(lang('My Photo Gallery Pages'), lang('These pages display a photo gallery slideshow of all photos located in the same folder.'), $types(array('photo gallery'))),
        'my_calendar_pages' => array(lang('My Calendar Pages'), lang('These pages overlay one or more calendars, calendar details, and published events.'), $types(array('calendar event view', 'calendar view'))),
        'my_custom_form_pages' => array(lang('My Custom Form Pages'), lang('These pages either gather data through customizable forms or display submitted form confirmations.'), $types(array('custom form', 'custom form confirmation'))),
        'my_form_view_pages' => array(lang('My Form View Pages'), lang('These pages display submitted form data in customizable views.'), $types(array('form list view', 'form item view', 'form view directory'))),
        'my_commerce_pages' => array(lang('My Commerce Pages'), lang('These pages provide the built-in ecommerce features.'),
            $types(array('order form', 'view order', 'catalog', 'catalog detail', 'express order', 'shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'order receipt', 'update address book'))),
        'my_account_pages' => array(lang('My Account Pages'), lang('These pages provide the built-in account self-management for all site users.'),
            $types(array('my account', 'my account profile', 'email preferences', 'view order', 'update address book', 'change password'))),
        'my_login_pages' => array(lang('My Login Pages'), lang('These pages provide the built-in user account creation and login capabilities for all site users.'),
            $types(array('registration entrance', 'registration confirmation', 'membership entrance', 'membership confirmation', 'forgot password', 'login', 'logout', 'set password'))),
        'my_affiliate_pages' => array(lang('My Affiliate Pages'), lang('These pages provide the built-in affiliate sign up features.'), $types(array('affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome'))),
        'my_miscellaneous_pages' => array(lang('My Miscellaneous Pages'), lang('These pages provide responses to other site-wide built-in features.'), $types(array('email a friend', 'error', 'folder view', 'search results'))),
        'my_public_pages' => array(lang('My Public Access Pages'), lang('These pages are visible by any website visitor.'), '', 'public'),
        'my_guest_pages' => array(lang('My Guest Access Pages'), lang('These pages are visible to any website visitor after they are offered the option to login or register.'), '', 'guest'),
        'my_registration_pages' => array(lang('My Registration Access Pages'), lang('These pages are visible to any website visitor, but only after they login or register.'), '', 'registration'),
        'my_membership_pages' => array(lang('My Member Access Pages'), lang('These pages are visible to any website user, but only after they have either registered with a valid member id, purchased a membership product, completed a membership trial custom form, or logged in as an unexpired member.'), '', 'membership'),
        'my_private_pages' => array(lang('My Private Access Pages'), lang('These pages are visible only to website users who have been granted view access to the parent folder, or who have purchased a product that grants private access to the parent folder.'), '', 'private'),
    );

    // Uncalculated rows are left out of the score views on purpose: their
    // stored 0 means unknown, not a real score. The seo_flags bits are the
    // ones pg_seo_evaluate() sets.
    if (pg_seo_schema_ready()) {
        $filters['seo_critical'] = array(lang('SEO Score Critical (0-29)'), lang('These pages have the most severe SEO problems and should be reviewed first.'), '(page.seo_score < 30) AND (page.seo_analysis_current = 1)');
        $filters['seo_weak'] = array(lang('SEO Score Weak (30-54)'), lang('These pages have significant SEO problems.'), '(page.seo_score BETWEEN 30 AND 54) AND (page.seo_analysis_current = 1)');
        $filters['seo_sitemap_no_title'] = array(lang('In Site Map, Missing Title'), lang('These pages are listed in sitemap.xml but have no web browser title, so search engines have to guess one.'), "(page.sitemap = '1') AND ((page.seo_flags & 1) != 0)", 'public');
        $filters['seo_sitemap_no_description'] = array(lang('In Site Map, Missing Description'), lang('These pages are listed in sitemap.xml but have no web browser description, so search engines compose their own snippet.'), "(page.sitemap = '1') AND ((page.seo_flags & 32) != 0)", 'public');
        $filters['seo_duplicate'] = array(lang('Duplicate Title or Description'), lang('These pages share a web browser title or description with another page, which makes them compete with each other in search results.'), '((page.seo_flags & 264) != 0)');
        $filters['seo_search_weak_keywords'] = array(lang('In Site Search, Weak Keywords'), lang('These pages are included in the built-in site search but have missing or too few keywords, so visitors have a hard time finding them.'), "(page.page_search = '1') AND ((page.seo_flags & 1536) != 0)");
        $filters['seo_not_calculated'] = array(lang('SEO Score Not Calculated'), lang('The SEO score of these pages is stale or has never been calculated. Scores are refreshed automatically while browsing, by the nightly job, or with the Refresh SEO Scores button.'), '((page.seo_checked_at = 0) OR (page.seo_analysis_current = 0))');
    }

    // The structure views read bits only the HTML analysis pass fills in.
    if (pg_seo_structure_schema_ready()) {
        $filters['seo_no_h1'] = array(lang('Missing H1 Heading'), lang('The rendered HTML of these pages has no H1 heading, so nothing states what the page is about.'), '((page.seo_flags & 131072) != 0)');
        $filters['seo_struct_error'] = array(lang('HTML Structure Errors'), lang('The markup of these pages has at least one serious fault, such as invalid nesting or images with no alt text.'), '((page.seo_flags & 32768) != 0)');
        $filters['seo_img_no_alt'] = array(lang('Images Without Alt Text'), lang('These pages contain images with no alt text, which search engines and screen readers cannot interpret.'), '((page.seo_flags & 524288) != 0)');
    }

    // The link views read bits the graph pass fills in (2026.4.2 columns).
    if (pg_seo_structure_schema_ready() && pg_schema_has('seo_link')) {
        $filters['seo_broken_links'] = array(lang('Pages With Broken Internal Links'), lang('These pages link to an address that no longer resolves to a page, file or product.'), '((page.seo_flags & 2097152) != 0)');
        $filters['seo_orphan'] = array(lang('Orphan Pages'), lang('These pages are listed in sitemap.xml but no other page links to them, so a visitor can only arrive by search or by typing the address.'), '((page.seo_flags & 4194304) != 0)', 'public');
    }

    $views = array();

    foreach ($filters as $name => $filter) {
        $views[$name] = array(
            'label' => $filter[0],
            'description' => $filter[1],
            'where' => $filter[2],
            'access' => $filter[3] ?? '',
            'joins' => array(),
            'select' => '',
            'group' => false,
        );
    }

    $views['my_rss_enabled_pages']['joins'] = array('form_fields' =>
        "LEFT JOIN form_list_view_pages ON (form_list_view_pages.page_id = page.page_id) AND (form_list_view_pages.collection = 'a')
        LEFT JOIN form_fields ON form_fields.page_id = form_list_view_pages.custom_form_page_id");
    $views['my_rss_enabled_pages']['group'] = true;

    $views['my_custom_form_pages']['joins'] = array('custom_form_pages' => 'LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id');
    $views['my_custom_form_pages']['select'] = ', custom_form_pages.form_name, custom_form_pages.enabled AS enabled';

    return $views;
}

/**
 * A view name from the request: a known view, else 'default' (all pages
 * outside the archive, under the All My Pages heading). A view the
 * upgrade has not made available yet, or one sent as an array, is unknown.
 *
 * @param mixed $value
 * @param array|null $filters pg_page_list_filters(), read when null
 * @return string
 */
function pg_page_list_filter_name($value, $filters = null)
{
    if ($filters === null) {
        $filters = pg_page_list_filters();
    }

    if (is_string($value) && isset($filters[$value])) {
        return $value;
    }

    return 'default';
}

/**
 * The folders of the access type a view keeps to (public, private...), or
 * null when it keeps to none. A page is of the type of the folder it sits
 * in: a draft is private, whichever folder it is published to.
 *
 * @param string $access access control type the view keeps to, or ''
 * @return array|null folder ids
 */
function pg_page_list_folder_ids($access)
{
    if ($access === '') {
        return null;
    }

    $ids = array();
    $result = db_q('SELECT folder_id FROM folder', array());

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        // get_access_control_type() reads the folder tree once per request.
        if (get_access_control_type($row['folder_id']) == $access) {
            $ids[] = (int) $row['folder_id'];
        }
    }

    return $ids;
}

/**
 * The condition that keeps a basic user (role 3) to the pages they can
 * edit, '' for the roles that edit every page. A draft is judged by the
 * folder it is published to, as the Page Design Studio judges it
 * (pg_page_judged_folder()).
 *
 * @param array $user the signed-in user (id, role)
 * @return string
 */
function pg_page_list_rights_where($user)
{
    if ((int) $user['role'] < 3) {
        return '';
    }

    return pg_page_judged_folder_sql(get_folders_that_user_has_access_to($user['id']));
}

/**
 * The condition every read of the view shares (without WHERE).
 *
 * @param string     $where      the view's own condition, or ''
 * @param bool       $archive    true for the archive view
 * @param array      $bin        pg_recycle_bin_folder_ids()
 * @param array|null $folder_ids pg_page_list_folder_ids()
 * @param string     $rights     pg_page_list_rights_where()
 * @return string
 */
function pg_page_list_where($where, $archive, $bin, $folder_ids, $rights = '')
{
    $parts = array();

    if ($where !== '') {
        $parts[] = $where;
    }

    // A page in no folder has NULL folder columns through the LEFT JOIN.
    // A folder carried into the Recycle Bin keeps folder_archived = 0, so
    // the bin's folders count as archived here (pg_pages_bin_sql()).
    if ($archive) {
        $parts[] = "((folder.folder_archived = '1')" . pg_pages_bin_sql($bin, true) . ')';
    } else {
        $parts[] = "((folder.folder_archived = '0' OR folder.folder_archived IS NULL)" . pg_pages_bin_sql($bin, false) . ')';
    }

    if ($folder_ids !== null) {
        $parts[] = $folder_ids ? '(page.page_folder IN (' . implode(', ', array_map('intval', $folder_ids)) . '))' : '(1 = 0)';
    }

    if ($rights !== '') {
        $parts[] = $rights;
    }

    return implode(' AND ', $parts);
}

/**
 * The device type whose styles the list shows ('desktop' or 'mobile').
 *
 * @return string
 */
function pg_page_list_device_type()
{
    return (($_SESSION['software']['device_type'] ?? '') === 'mobile') ? 'mobile' : 'desktop';
}

/**
 * The view: its name, heading and description, columns and sort, the
 * condition and joins, and the theme preview the style column follows.
 *
 * @param array  $user   the signed-in user
 * @param string $filter pg_page_list_filter_name()'s answer
 * @return array
 */
function pg_page_list_view($user, $filter)
{
    $filters = pg_page_list_filters();
    $filter = pg_page_list_filter_name($filter, $filters);
    $definition = $filters[($filter === 'default') ? 'all_my_pages' : $filter];
    $device_type = pg_page_list_device_type();

    // A theme other than the activated one is being previewed: its styles
    // come from preview_styles row by row, so the style column is not sorted.
    $preview_theme_id = (int) ($_SESSION['software']['preview_theme_id'] ?? 0);
    $activated_theme_id = 0;

    if ($preview_theme_id) {
        $activated_theme_id = (int) db_value("SELECT id FROM files WHERE activated_" . sql_device_type($device_type) . "_theme = '1'");
    }

    $previewing_other_theme = ($preview_theme_id && ($preview_theme_id != $activated_theme_id));
    $style_heading = ($device_type === 'mobile') ? lang('Mobile Page Style') : lang('Desktop Page Style');
    $custom_form = ($filter === 'my_custom_form_pages');

    // The columns this view sorts by, in the order the table shows them. The
    // style column is one code for both device types, so a sort by it
    // carries over when the device toggle is used.
    $sort_columns = array('name' => lang('Name'));

    if ($custom_form) {
        $sort_columns['form_name'] = lang('Form Name');
        $sort_columns['form_enabled'] = lang('Form Enabled');
    }

    $sort_columns['folder'] = lang('Folder');

    if (!$previewing_other_theme) {
        $sort_columns['style'] = $style_heading;
    }

    $sort_columns['page_type'] = lang('Page Type');
    $sort_columns['searchable'] = lang('Searchable');
    $sort_columns['comments'] = lang('Comments');
    $sort_columns['sitemap'] = lang('Site Map');
    $sort_columns['seo'] = lang('SEO');
    $sort_columns['impact'] = lang('Impact');
    $sort_columns['last_modified'] = lang('Last Modified');

    $sort_default = array('sort' => 'last_modified', 'order' => 'desc');
    $list_state = pg_list_state('view_pages', $sort_columns, $sort_default);

    return array(
        'filter' => $filter,
        'heading' => $definition['label'],
        'description' => $definition['description'],
        'custom_form' => $custom_form,
        'device_type' => $device_type,
        'style_join' => ($device_type === 'mobile') ? 'page.mobile_style_id' : 'page.page_style',
        'style_heading' => $style_heading,
        'preview_theme_id' => $preview_theme_id,
        'previewing_other_theme' => $previewing_other_theme,
        'sort_columns' => $sort_columns,
        'sort_levels' => $list_state['sorts'],
        'sort_default' => $sort_default,
        'joins' => $definition['joins'],
        'select' => $definition['select'],
        'group' => $definition['group'],
        'where' => pg_page_list_where(
            $definition['where'],
            ($filter === 'all_my_archived_pages'),
            pg_recycle_bin_folder_ids(),
            pg_page_list_folder_ids($definition['access']),
            pg_page_list_rights_where($user)),
    );
}

/**
 * The tables a list row's names come from beside page, what the RSS view
 * asks of a page's form, and the traffic the impact figure sorts by. None of
 * them picks a row, so the list table driver reads each only where the SQL
 * names it.
 *
 * The traffic is a sum over every page's visits: read for the sort alone.
 * What a row prints is read for the rows of the batch
 * (pg_page_list_impacts()).
 *
 * @param array $view pg_page_list_view()
 * @return array alias => LEFT JOIN
 */
function pg_page_list_joins($view)
{
    $traffic = pg_seo_traffic_join('page', 'page.page_id', true);

    return array(
        'folder' => 'LEFT JOIN folder ON page.page_folder = folder.folder_id',
        'style' => 'LEFT JOIN style ON ' . $view['style_join'] . ' = style.style_id',
        'user' => 'LEFT JOIN user ON page.page_user = user.user_id',
    ) + $view['joins'] + (($traffic !== '') ? array('seo_traffic' => $traffic) : array());
}

/**
 * The columns the search box looks in: name, folder, the page's own style,
 * the user who last changed it, the form name on the custom form view, and
 * the page type by its label.
 *
 * @param array $view pg_page_list_view()
 * @return array array('columns', 'labels') for pg_list_search_where()
 */
function pg_page_list_search_columns($view)
{
    $columns = array('page.page_name', 'folder.folder_name', 'style.style_name', 'user.user_username');

    if ($view['custom_form']) {
        $columns[] = 'custom_form_pages.form_name';
    }

    return array(
        'columns' => $columns,
        'labels' => array(array('expr' => 'page.page_type', 'labels' => get_page_type_names())),
    );
}

/**
 * The list's columns for the list table driver, in the order the table
 * shows them, each with the SQL it sorts by. The style column does not
 * sort while another theme is previewed (its styles come row by row), and
 * the custom form view adds the form's name and state.
 *
 * @param array $view pg_page_list_view()
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_page_list_columns($view)
{
    $columns = array(
        'name' => array('heading' => lang('Name'), 'width' => '18rem', 'kind' => 'link', 'sort' => 'page.page_name', 'editable' => 'text'),
        // The score bar in a narrow column of its own beside the name.
        'seo' => pg_list_table_seo_column('page.seo_score'),
    );

    if (!empty($view['custom_form'])) {
        $columns['form_name'] = array('heading' => lang('Form Name'), 'sort' => 'custom_form_pages.form_name', 'editable' => 'text');
        $columns['form_enabled'] = array('heading' => lang('Form Enabled'), 'kind' => 'check', 'sort' => 'custom_form_pages.enabled', 'editable' => 'select');
    }

    $columns['folder'] = array('heading' => lang('Folder'), 'width' => '14rem', 'sort' => 'folder.folder_name', 'editable' => 'select');
    $columns['style'] = array('heading' => $view['style_heading'], 'width' => '12rem', 'sort' => empty($view['previewing_other_theme']) ? 'style.style_name' : '', 'editable' => 'select');
    $columns['page_type'] = array('heading' => lang('Page Type'), 'width' => '10rem', 'sort' => pg_list_label_order('page.page_type', get_page_type_names()), 'editable' => 'select');
    $columns['searchable'] = array('heading' => lang('Searchable'), 'kind' => 'check', 'sort' => 'page.page_search', 'editable' => 'select');
    $columns['comments'] = array('heading' => lang('Comments'), 'kind' => 'check', 'sort' => 'page.comments', 'editable' => 'select');
    $columns['sitemap'] = array('heading' => lang('Site Map'), 'kind' => 'check', 'sort' => 'page.sitemap', 'editable' => 'select');
    $columns['impact'] = array('heading' => lang('Impact'), 'kind' => 'number', 'sort' => pg_seo_impact_sql('page.seo_score', 'page.seo_checked_at'));
    $columns['last_modified'] = array('heading' => lang('Last Modified'), 'width' => '10rem', 'kind' => 'date', 'sort' => 'page.page_timestamp');
    $columns['actions'] = array('heading' => lang('Action'), 'width' => '7.5rem', 'kind' => 'actions');

    return $columns;
}

/**
 * The columns the rows are built from (pg_page_list_rows()).
 *
 * @param array $view pg_page_list_view()
 * @return string
 */
function pg_page_list_select($view)
{
    return 'page.page_id,
        page.page_name,
        page.page_folder,
        page.page_style,
        page.mobile_style_id,
        page.layout_type,
        ' . (pg_multi_page_design_ready() ? "(page.page_tree_json IS NOT NULL AND page.page_tree_json <> '') AS has_tree," : "'0' AS has_tree,") . '
        folder.folder_name,
        style.style_name,
        page.page_search,
        page.page_home,
        page.page_type,
        page.comments,
        page.seo_score,
        ' . (pg_seo_schema_ready() ? 'page.seo_flags, page.seo_checked_at,' : "'0' AS seo_flags, '0' AS seo_checked_at,") . '
        page.seo_analysis_current,
        page.sitemap,
        user.user_username,
        page.page_timestamp' . $view['select'];
}

/**
 * The pages of a batch with what the impact column prints: the recent visits
 * of each, read for these pages alone, and the figure they make with the
 * score (pg_seo_impact_sql() is the same figure for the sort).
 *
 * @param array $pages rows of pg_page_list_select()
 * @return array the rows with seo_views and seo_impact
 */
function pg_page_list_impacts($pages)
{
    $views = pg_seo_traffic_views('page', array_column($pages, 'page_id'));

    foreach ($pages as $key => $page) {
        $seen = $views[(int) $page['page_id']] ?? 0;
        $pages[$key]['seo_views'] = $seen;
        // A score never worked out is stored as 0, which is no figure.
        $pages[$key]['seo_impact'] = ((int) $page['seo_checked_at'] > 0) ? pg_seo_impact_value($page['seo_score'], $seen) : null;
    }

    return $pages;
}

/**
 * The pages list as the list table driver's source (includes/fn/list_table.php),
 * for the screen, the rows action and the bulk actions' selection alike.
 * It is the screen's gate too: a basic user needs edit rights to some
 * folder (validate_area_access($user, 'user')).
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'filter' (the view)
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_page_list_source($user, $params)
{
    if (((int) $user['role'] > 3) || (((int) $user['role'] == 3) && !no_acl_check($user['id']))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $filter = (is_array($params) && isset($params['filter']) && is_string($params['filter'])) ? $params['filter'] : '';
    $view = pg_page_list_view($user, $filter);
    $view['quick_edit'] = pg_page_quick_edit_columns($user);

    return pg_list_table_source(array(
        'list' => 'view_pages',
        'records' => 'page',
        'columns' => pg_page_list_columns($view),
        'from' => 'page',
        'joins' => pg_page_list_joins($view),
        'where' => $view['where'],
        'id' => 'page.page_id',
        'id_order' => 'desc',
        'select' => pg_page_list_select($view),
        // The RSS view's joins give a page one row per form field.
        'group' => $view['group'],
        'search' => pg_page_list_search_columns($view),
        'levels' => $view['sort_levels'],
        'rows' => function ($records) use ($view) {
            return pg_page_list_rows($view, pg_page_list_impacts($records));
        },
        'params_out' => array('filter' => $view['filter']),
        // The cells change in place on the screen's own endpoint, told the
        // view so its answer draws the row as this list does; the write
        // checks the page's folder (pg_page_quick_update()).
        'edit' => array('url' => 'view_pages.php?filter=' . rawurlencode($view['filter']), 'columns' => $view['quick_edit']),
    ));
}

/**
 * The pages a bulk action of the list acts on: the selection the list
 * table driver posted (JSON), read with the list's own query and rights.
 * A selection of ids is read in the view the list showed, sent beside it;
 * a condition carries its view itself.
 *
 * @param array $user        the signed-in user
 * @param mixed $selection   the posted selection, JSON
 *                           (pg_list_table_selection_parse())
 * @param mixed $list_params the posted list parameters, JSON ('filter')
 * @return array|false|null page ids (empty when nothing or nothing
 *                          reachable was selected), false when the query
 *                          failed, null when the selection holds more than
 *                          10,000 pages
 */
function pg_page_list_selected_ids($user, $selection, $list_params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $params = ($selection['mode'] === 'condition') ? $selection['params'] : json_decode(is_string($list_params) ? $list_params : '', true);
    $source = pg_page_list_source($user, is_array($params) ? $params : array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}

/**
 * Style names by id, one query for all of them.
 *
 * @param array $ids style ids
 * @return array id => name
 */
function pg_page_list_style_names($ids)
{
    $ids = array_values(array_filter(array_unique(array_map('intval', (array) $ids))));
    $names = array();

    if (!$ids) {
        return $names;
    }

    $result = db_q('SELECT style_id, style_name FROM style WHERE style_id IN (' . implode(', ', $ids) . ')', array());

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $names[(int) $row['style_id']] = $row['style_name'];
    }

    return $names;
}

/**
 * The styles folders hand down, for the desktop and mobile device types,
 * read once per request (pg_page_list_folder_styles()).
 *
 * @return array 'desktop' and 'mobile' => folder id => style id
 */
function pg_page_list_inherited_styles()
{
    static $styles = null;

    if ($styles === null) {
        $folders = db_items('SELECT folder_id, folder_parent, folder_level, folder_style, mobile_style_id FROM folder');
        $folders = is_array($folders) ? $folders : array();

        $styles = array(
            'desktop' => pg_page_list_folder_styles($folders, 'desktop'),
            'mobile' => pg_page_list_folder_styles($folders, 'mobile'),
        );
    }

    return $styles;
}

/**
 * The style a page without one of its own for the device type is shown in,
 * as get_activated_style() picks it: its folder's for the device type; on
 * the mobile view without one, the page's own desktop style, else its
 * folder's desktop style (fallback).
 *
 * @param array  $page        page_folder, page_style
 * @param array  $styles      pg_page_list_inherited_styles()
 * @param string $device_type 'desktop' or 'mobile'
 * @return array array('id' => style id, 0 for none, 'fallback' => bool)
 */
function pg_page_list_inherited_style($page, $styles, $device_type)
{
    $folder_id = (int) ($page['page_folder'] ?? 0);
    $style_id = (int) ($styles[$device_type][$folder_id] ?? 0);
    $fallback = false;

    if (($device_type === 'mobile') && !$style_id) {
        $style_id = (int) ($page['page_style'] ?? 0);

        if (!$style_id) {
            $style_id = (int) ($styles['desktop'][$folder_id] ?? 0);
        }

        $fallback = true;
    }

    return array('id' => $style_id, 'fallback' => $fallback);
}

/**
 * The style column of each page: a previewed theme's style ([P]), the
 * page's own style, or its folder's ("Default: …"; red on the mobile view
 * when only a desktop style was found), with [A] while a theme is previewed.
 *
 * @param array $view  pg_page_list_view()
 * @param array $pages records of the list's read (pg_page_list_select())
 * @return array page id => array('html', 'class', 'value' => the style id
 *               a quick edit opens with)
 */
function pg_page_list_style_cells($view, $pages)
{
    $preview = array();
    $preview_ids = array();

    if ($view['previewing_other_theme'] && $pages) {
        $ids = array();

        foreach ($pages as $page) {
            $ids[] = (int) $page['page_id'];
        }

        $result = db_q(
            'SELECT preview_styles.page_id, preview_styles.style_id, style.style_name
            FROM preview_styles
            LEFT JOIN style ON preview_styles.style_id = style.style_id
            WHERE
                (preview_styles.page_id IN (' . implode(', ', $ids) . '))
                AND (preview_styles.theme_id = ?)
                AND (preview_styles.device_type = ?)',
            array((string) $view['preview_theme_id'], $view['device_type']));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            if ((string) $row['style_name'] !== '') {
                $preview[(int) $row['page_id']] = $row['style_name'];
                $preview_ids[(int) $row['page_id']] = (int) $row['style_id'];
            }
        }
    }

    // The folders' styles, and their names, only for pages without one.
    $inherited = array();

    foreach ($pages as $page) {
        $page_id = (int) $page['page_id'];

        if (!isset($preview[$page_id]) && ((string) $page['style_name'] === '')) {
            $inherited[$page_id] = pg_page_list_inherited_style($page, pg_page_list_inherited_styles(), $view['device_type']);
        }
    }

    $names = pg_page_list_style_names(array_column($inherited, 'id'));
    $cells = array();

    foreach ($pages as $page) {
        $page_id = (int) $page['page_id'];
        $class = 'align-middle';

        // The style the cell's field opens with: the previewed theme's for
        // the page, the page's own otherwise (0: the folder's).
        $own = ($view['device_type'] === 'mobile') ? (int) ($page['mobile_style_id'] ?? 0) : (int) $page['page_style'];
        $value = $view['previewing_other_theme'] ? ($preview_ids[$page_id] ?? 0) : $own;

        if (isset($preview[$page_id])) {
            $cells[$page_id] = array('html' => '[P] ' . h($preview[$page_id]), 'class' => $class, 'value' => $value);
            continue;
        }

        $html = '';

        if ((string) $page['style_name'] !== '') {
            $html = h($page['style_name']);
        } else {
            if ($inherited[$page_id]['fallback']) {
                $class .= ' fg-danger';
            }

            if (isset($names[$inherited[$page_id]['id']])) {
                $html = lang(array('string' => 'Default: {var:1}', 'vars' => h($names[$inherited[$page_id]['id']])));
            }
        }

        if ($view['preview_theme_id']) {
            $html = '[A] ' . $html;
        }

        $cells[$page_id] = array('html' => $html, 'class' => $class, 'value' => $value);
    }

    return $cells;
}

/**
 * The access type that holds for a page's folder, its own or the one it takes
 * from the folders above, '' for a page whose folder is gone. The folders are
 * read once a request, not once a row.
 *
 * @param array $page page_folder, folder_name (empty when no folder was joined)
 * @return string
 */
function pg_page_list_folder_access($page)
{
    if (((int) ($page['page_folder'] ?? 0) <= 0) || ((string) ($page['folder_name'] ?? '') === '')) {
        return '';
    }

    return (string) get_access_control_type((int) $page['page_folder']);
}

/**
 * The list's rows for a page of pages.
 *
 * @param array $view  pg_page_list_view()
 * @param array $pages records of the list's read (pg_page_list_select())
 * @return array rows as pg_list_table_page() hands them on: id, class,
 *               cells by column key, ref (pg_list_table_ref())
 */
function pg_page_list_rows($view, $pages)
{
    $styles = pg_page_list_style_cells($view, $pages);
    $quick_edit = $view['quick_edit'] ?? pg_page_quick_edit_columns();
    $check = pg_page_list_check_html();
    $view_filter = (($view['filter'] ?? 'default') !== 'default') ? (string) $view['filter'] : '';
    $rows = array();

    // Experiments: a chip on a page with an open one and on its variant
    // draft; the sheet's button for designers on a designed page.
    $experiment_states = pg_experiment_page_states(array_column($pages, 'page_id'));
    $experiments_open = pg_experiment_sheet_ready() && defined('USER_ROLE') && ((int) USER_ROLE <= 1);

    foreach ($pages as $page) {
        $id = (int) $page['page_id'];

        // A page or folder in the Recycle Bin is listed under its own name;
        // the page's address stays the parked one.
        $page['folder_name'] = pg_row_own_name($page['folder_name'], $page['page_folder']);
        $shown_name = pg_row_shown_name($page['page_name'], $id, $page['page_folder'], pg_recycle_bin_folder_id());

        // These page types show their form or record only with ?from=control_panel.
        $from = in_array($page['page_type'], array('view order', 'custom form', 'custom form confirmation', 'calendar event view', 'catalog detail', 'shipping address and arrival', 'shipping method', 'logout'), true)
            ? '?from=control_panel' : '';
        $link_url = PATH . encode_url_path($page['page_name']) . $from;

        // A visual-editor page opens in the visual editor; everything else
        // (custom style, folder default) in the page screen.
        $edit_url = pg_page_edit_url($page);

        // Either screen's back arrow returns to the view the row stood in.
        if ($view_filter !== '') {
            $edit_url .= (strpos($edit_url, 'edit_page.php') === 0)
                ? '&filter=' . $view_filter
                : '&send_to=' . urlencode(PATH . SOFTWARE_DIRECTORY . '/view_pages.php?filter=' . $view_filter);
        }

        $visual = pg_page_is_visual_design($page);
        $quick = function ($field, $value) use ($quick_edit, $id, $page, $visual) {
            return pg_page_quick_cell_editable($field, $page, $visual, $quick_edit)
                ? pg_list_edit_cell_attributes($quick_edit, $field, $id, $value)
                : array();
        };
        $home = ($page['page_home'] == 'yes') ? '<span class="material-icons" role="img" aria-label="' . h(lang('Home Page')) . '">home</span>' : '';

        // The name opens the page's editor: a double-click or Enter on the
        // row follows it (data-pg-open).
        $cells = array(
            'name' => pg_list_cell($home . '<a class="pg-link-body-emphasis text-decoration-none" data-pg-open href="' . h($edit_url) . '">' . h($shown_name) . '</a>' . pg_experiment_chip_html($experiment_states[$id] ?? null), 'align-middle chart_label position-relative', $quick('name', pg_page_quick_edit_value('name', $page))),
            'seo' => pg_list_table_seo_cell('page', $page['page_id'], $page),
        );

        if ($view['custom_form']) {
            $cells['form_name'] = pg_list_cell(h($page['form_name']), 'align-middle', $quick('form_name', pg_page_quick_edit_value('form_name', $page)));
            $cells['form_enabled'] = pg_list_cell(($page['enabled'] == 1) ? $check : '', 'align-middle', $quick('form_enabled', pg_page_quick_edit_value('form_enabled', $page)));
        }

        $access = pg_page_list_folder_access($page);
        $cells['folder'] = pg_list_cell(pg_folder_list_name($page['folder_name'], $access), 'align-middle text-start text-wrap ' . $access, $quick('folder', pg_page_quick_edit_value('folder', $page)));
        $cells['style'] = pg_list_cell($styles[$id]['html'], $styles[$id]['class'], $quick('style', (string) $styles[$id]['value']));
        $cells['page_type'] = pg_list_cell(h(get_page_type_name($page['page_type'])), 'align-middle', $quick('page_type', pg_page_quick_edit_value('page_type', $page)));
        // The switches change in place too (pg_page_quick_edit_columns()).
        $cells['searchable'] = pg_list_cell(($page['page_search'] == 1) ? $check : '', 'align-middle', pg_list_edit_cell_attributes($quick_edit, 'searchable', $id, pg_page_quick_edit_value('searchable', $page)));
        $cells['comments'] = pg_list_cell(($page['comments'] == '1') ? $check : '', 'align-middle', pg_list_edit_cell_attributes($quick_edit, 'comments', $id, pg_page_quick_edit_value('comments', $page)));
        $cells['sitemap'] = pg_list_cell(($page['sitemap'] == '1') ? $check : '', 'align-middle', pg_list_edit_cell_attributes($quick_edit, 'sitemap', $id, pg_page_quick_edit_value('sitemap', $page)));
        $cells['impact'] = pg_list_cell(pg_seo_render_impact($page), 'align-middle');
        $cells['last_modified'] = pg_list_cell(pg_list_when($page['page_timestamp'], $page['user_username'] ?? ''));
        // A draft has no sheet of its own; a variant draft opens its live page's.
        $experiment_sheet = ($experiments_open && $visual)
            ? pg_experiment_sheet_page_for_row($id, pg_page_is_draft($page['page_folder']), $experiment_states[$id] ?? null) : 0;
        // Edit and Preview; Experiments and "Ask the assistant" (the row's
        // tag, below) in the row menu.
        $menu = ($experiment_sheet > 0)
            ? '<li><a class="menu-item" href="page_experiments.php?page_id=' . $experiment_sheet . '"><i class="bi bi-signpost-split me-3" aria-hidden="true"></i>' . h(lang('Experiments')) . '</a></li>'
            : '';
        $cells['actions'] = pg_list_cell(
            '<a class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Edit')) . '" aria-label="' . h(lang('Edit')) . '" href="' . h($edit_url) . '"><i class="bi bi-pencil" aria-hidden="true"></i></a> '
            . '<a class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Preview')) . '" aria-label="' . h(lang('Preview')) . '" href="' . h($link_url) . '"><i class="bi bi-link" aria-hidden="true"></i></a> '
            . pg_list_row_ask_menu($menu),
            'align-middle text-nowrap action-buttons');

        $rows[] = array('id' => $id, 'class' => '', 'cells' => pg_list_cells_export($cells, pg_page_list_export_figures($page)),
            'ref' => pg_list_table_ref('page', $id, $shown_name, 'bi-window'));
    }

    return $rows;
}

/**
 * What "Export this view to Excel" writes for a page's figures, from its
 * record: the SEO impact (a dash when it is not measured stays text) and
 * the last change's moment. Pure.
 *
 * @param array $page a record of pg_page_list_select()
 * @return array key => array(type, value), for pg_list_cells_export()
 */
function pg_page_list_export_figures($page)
{
    return array(
        'impact' => array('number', (isset($page['seo_impact']) && ($page['seo_impact'] !== null)) ? (int) $page['seo_impact'] : false),
        'last_modified' => array('datetime', pg_list_export_time($page['page_timestamp'] ?? null)),
    );
}
