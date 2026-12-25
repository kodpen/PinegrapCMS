<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The <lastmod> line of one address in sitemap.xml, empty when its change
 * date is not known (NULL or 0, as older versions left it): gmdate() of null
 * is the present moment, which told search engines at every drawing that the
 * page had just changed.
 *
 * @param int|string|null $timestamp
 * @return string
 */
function pg_sitemap_lastmod($timestamp)
{
    if (pg_time_not_known($timestamp)) {
        return '';
    }

    return '        <lastmod>' . gmdate('Y-m-d\TH:i:s\Z', (int) $timestamp) . '</lastmod>' . "\n";
}

/**
 * The settings of every record list widget of one type on the pages listed,
 * page by page: a page may carry several (categories, then articles).
 *
 * @param string $type  one of pg_sw_form_list_types()
 * @param array  $pages page id => anything
 * @return array[]
 */
function pg_sitemap_list_widgets($type, array $pages)
{
    $out = array();

    foreach (pg_sw_widget_pages($type) as $host) {
        foreach (isset($pages[(int) $host['page_id']]) ? pg_sw_page_widgets((int) $host['page_id']) : array() as $widget) {
            if (isset($widget['cfg']['regionType']) && ($widget['cfg']['regionType'] === $type)) {
                $out[] = $widget['cfg'];
            }
        }
    }

    return $out;
}

// create function that is responsible for generating sitemap content for the sitemap.xml file
//
// $records, when given, receives each record (a submitted form) the sitemap
// lists under its own address, keyed by its id: the record page that shows it
// (page_id, page_name, page_type), its reference_code and address_name and its
// last_modified_timestamp. The SEO pass audits exactly these
// (includes/fn/seo_record.php), so which records are public stays one rule.
function get_sitemap_info(&$records = null) {

    $records = array();

    // An installation that has taken the code without running the database
    // upgrade has no indexing columns. Every page there is indexable, which is
    // what these conditions collapse to when the columns are missing.
    $noindex_ready = pg_page_noindex_ready();

    $sql_page_noindex = ($noindex_ready == TRUE) ? "AND (noindex = '0')" : "";
    $sql_catalog_detail_noindex = ($noindex_ready == TRUE) ? "catalog_detail_page.noindex" : "'0'";
    $sql_form_item_view_noindex = ($noindex_ready == TRUE) ? "form_item_view_page.noindex" : "'0'";
    $sql_calendar_event_view_noindex = ($noindex_ready == TRUE) ? "calendar_event_view_page.noindex" : "'0'";

    // A page that names another address as its canonical one
    // (page.canonical_url) is not listed at its own address; before the
    // upgrade that adds the column every page keeps the automatic one.
    $sql_page_canonical = pg_page_seo_extras_ready() ? 'canonical_url' : "''";

    // get all non-archived folders in order to determine which are public
    $query = "SELECT folder_id AS id FROM folder WHERE folder_archived = '0'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    $folders = array();

    // loop through folders in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $folders[] = $row;
    }

    $public_folder_ids = array();

    // loop through folders in order to add public folder ID's to array
    foreach ($folders as $folder) {
        // get access control type for folder
        $access_control_type = get_access_control_type($folder['id']);
        
        // if this folder is public, then add it to the public folder ID's array
        if ($access_control_type == 'public') {
            $public_folder_ids[] = $folder['id'];
        }
    }

    // get pages that might need to appear in sitemap (sitemap is enabled and page type is valid)
    $page_types = pg_sitemap_page_types();
    $query =
        "SELECT
            page_id as id,
            page_name as name,
            page_folder as folder_id,
            page_home as home,
            page_timestamp as last_modified_timestamp,
            page_type as type,
            $sql_page_canonical as canonical_url
        FROM page
        WHERE
            (sitemap = '1')
            $sql_page_noindex
            AND (page_type IN (" . implode(', ', array_fill(0, count($page_types), '?')) . "))
        ORDER BY page_timestamp DESC";
    $result = db_q($query, $page_types) or output_error('Query failed.');

    $pages = array();

    // loop through pages in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $pages[] = $row;
    }

    $output_sitemap_urls = '';
    $home_page_added = FALSE;
    $catalog_pages = array();
    $form_list_view_pages = array();
    $calendar_view_pages = array();

    // While the shop or Calendars is switched off a product, product group or
    // event page draws nothing (pg_sw_feature_off()), so none is listed.
    $shop_open = (pg_sw_feature_off('catalog_listing') === '');
    $calendars_open = (pg_sw_feature_off('calendar_event_view') === '');

    // Pages built in the visual editor whose system widget makes them a page
    // type the query above leaves out (an error page, a login, logout or
    // account page, a checkout step, a record or product detail page): not
    // listed themselves, whatever their site map switch says. The home page
    // is always listed.
    $unlisted_page_ids = array();

    if (function_exists('pg_sw_widget_pages') && function_exists('pg_sw_page_type_widgets')) {
        foreach (pg_sitemap_unlisted_widget_types(pg_sw_page_type_widgets()) as $widget_type) {
            foreach (pg_sw_widget_pages($widget_type) as $row) {
                $unlisted_page_ids[(int) $row['page_id']] = true;
            }
        }
    }

    // loop through pages in order to prepare sitemap
    foreach ($pages as $page) {
        // if this page is public, then continue to add it to the sitemap
        if (in_array($page['folder_id'], $public_folder_ids) == TRUE) {
            // A home page is listed once, at the site root: the root is its
            // canonical address (get_page_content()), so its own name - and
            // that of any other page marked as home - is not listed beside it.
            //
            // A page whose own canonical address names another address is not
            // listed itself; the items it lists below keep their own address.
            $own_url = URL_SCHEME . HOSTNAME_SETTING . (($page['home'] == 'yes') ? PATH : PATH . encode_url_path($page['name']));

            if (pg_sitemap_canonical_elsewhere($page['canonical_url'], URL_SCHEME . HOSTNAME_SETTING, $own_url)) {
                // Not listed.
            } else if ($page['home'] == 'yes') {
                if ($home_page_added == FALSE) {
                    $output_sitemap_urls .=
                        '    <url>' . "\n" .
                        '        <loc>' . URL_SCHEME . HOSTNAME_SETTING . h(PATH) . '</loc>' . "\n" .
                        pg_sitemap_lastmod($page['last_modified_timestamp']) .
                        '        <priority>1.0</priority>' . "\n" .
                        '    </url>' . "\n";

                    $home_page_added = TRUE;
                }
            } else if (($page['type'] != 'standard') || !isset($unlisted_page_ids[(int) $page['id']])) {
                $output_path = h(PATH . encode_url_path($page['name']));

                $output_sitemap_urls .=
                    '    <url>' . "\n" .
                    '        <loc>' . URL_SCHEME . HOSTNAME_SETTING . $output_path . '</loc>' . "\n" .
                    pg_sitemap_lastmod($page['last_modified_timestamp']) .
                    '    </url>' . "\n";
            }
            
            // for certain types of pages add page to array so that we can later get items that appear through the page
            // we don't want to prepare URL's for all of the items yet, because we want to make sure we get all normal pages before we hit the 50,000 URL limit
            switch ($page['type']) {
                case 'catalog':
                    if ($shop_open) {
                        $catalog_pages[] = $page;
                    }

                    break;
                
                case 'form list view':
                    $form_list_view_pages[] = $page;
                    break;
                    
                case 'calendar view':
                    if ($calendars_open) {
                        $calendar_view_pages[] = $page;
                    }

                    break;
            }
        }
    }
    
    // create an array that will hold all added URL's so that we don't add duplicates
    // different catalog pages might link to the same catalog detail with the same catalog items
    $added_urls = array();

    // loop through all catalog pages in order to prepare URL's to catalog items
    foreach ($catalog_pages as $catalog_page) {
        // get info about this catalog page and the catalog detail page
        $query =
            "SELECT
                catalog_pages.product_group_id,
                catalog_detail_page.page_folder as catalog_detail_folder_id,
                catalog_detail_page.page_name as catalog_detail_page_name,
                catalog_detail_page.sitemap as catalog_detail_sitemap,
                $sql_catalog_detail_noindex as catalog_detail_noindex
            FROM catalog_pages
            LEFT JOIN page AS catalog_detail_page ON catalog_pages.catalog_detail_page_id = catalog_detail_page.page_id
            WHERE catalog_pages.page_id = ?";
        $result = db_q($query, array((string) $catalog_page['id'])) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $product_group_id = $row['product_group_id'];
        $catalog_detail_folder_id = $row['catalog_detail_folder_id'];
        $catalog_detail_page_name = $row['catalog_detail_page_name'];
        $catalog_detail_sitemap = $row['catalog_detail_sitemap'];
        $catalog_detail_noindex = $row['catalog_detail_noindex'];
        
        // if there is no product group selected for this catalog page, then get top-level product group
        if ($product_group_id == 0) {
            $query = "SELECT id FROM product_groups WHERE parent_id = '0'";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $product_group_id = $row['id'];
        }

        // If the product group is disabled, then skip this catalog page.
        if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($product_group_id) . "'")) {
            continue;
        }
        
        $get_catalog_detail_items = FALSE;
        
        // if the catalog detail page is public, sitemap is enabled and it is not marked noindex, then remember that we should add URL's for it to the sitemap
        if ((in_array($catalog_detail_folder_id, $public_folder_ids) == TRUE) && ($catalog_detail_sitemap == 1) && ($catalog_detail_noindex == 0)) {
            $get_catalog_detail_items = TRUE;
        }
        
        $catalog_items = get_catalog_items_for_sitemap($product_group_id, $get_catalog_detail_items);
        
        // if there is at least one catalog item, then prepare sitemap URL(s)
        if (count($catalog_items) > 0) {
            // loop through the catalog items in order to prepare sitemap URL's
            foreach ($catalog_items as $catalog_item) {
                $item_path = pg_sitemap_catalog_item_path($catalog_item, PATH, $catalog_page['name'], $catalog_detail_page_name);

                if ($item_path === '') {
                    continue;
                }

                $output_url = URL_SCHEME . HOSTNAME_SETTING . h($item_path);
                
                // if this URL has not already been added then add URL to sitemap
                if (in_array($output_url, $added_urls) == FALSE) {
                    $output_sitemap_urls .=
                        '    <url>' . "\n" .
                        '        <loc>' . $output_url . '</loc>' . "\n" .
                        pg_sitemap_lastmod($catalog_item['last_modified_timestamp']) .
                        '    </url>' . "\n";
                    
                    // remember that we have added this URL
                    $added_urls[] = $output_url;
                }
            }
        }
    }

    // If there is at least one form list view, then prepare URLs for them.
    if (count($form_list_view_pages) > 0) {
        // create an array that will hold all added URL's so that we don't add duplicates
        // different form list views might link to the same form item view
        $added_urls = array();

        // get MySQL version so we can decide how we want to prepare the query
        // in order to optimize performance
        $query = "SELECT VERSION()";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        $mysql_version = $row[0];

        $mysql_version_parts = explode('.', $mysql_version);
        $mysql_major_version = $mysql_version_parts[0];
        $mysql_minor_version = $mysql_version_parts[1];

        // if the MySQL version is at least 4.1 then get submitted forms
        // by using subqueries which are not available in previous version.
        // We are not going to get submitted forms if MySQL is older,
        // because performance is poor.
        if (
            (
                ($mysql_major_version == 4)
                && ($mysql_minor_version >= 1)
            )
            || ($mysql_major_version >= 5)
        ) {
            // loop through all form list view pages in order to prepare URL's to submitted forms on form item view pages
            foreach ($form_list_view_pages as $form_list_view_page) {
                // get info about custom form and form item view for this page
                $query =
                    "SELECT
                        form_list_view_pages.custom_form_page_id,
                        form_list_view_pages.viewer_filter,
                        form_item_view_page.page_id as form_item_view_page_id,
                        form_item_view_page.page_folder as form_item_view_folder_id,
                        form_item_view_page.page_name as form_item_view_page_name,
                        form_item_view_page.sitemap as form_item_view_sitemap,
                        $sql_form_item_view_noindex as form_item_view_noindex
                    FROM form_list_view_pages
                    LEFT JOIN page AS form_item_view_page ON form_list_view_pages.form_item_view_page_id = form_item_view_page.page_id
                    WHERE
                        (form_list_view_pages.page_id = ?)
                        AND (form_list_view_pages.collection = 'a')";
                $result = db_q($query, array((string) $form_list_view_page['id'])) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                
                $custom_form_page_id = $row['custom_form_page_id'];
                $viewer_filter = $row['viewer_filter'];
                $form_item_view_page_id = $row['form_item_view_page_id'];
                $form_item_view_folder_id = $row['form_item_view_folder_id'];
                $form_item_view_page_name = $row['form_item_view_page_name'];
                $form_item_view_sitemap = $row['form_item_view_sitemap'];
                $form_item_view_noindex = $row['form_item_view_noindex'];
                
                // If the viewer filter for the form list view is disabled,
                // and the form item view page is public and sitemap is enabled,
                // then continue to add URL's for it to the sitemap
                if (
                    ($viewer_filter == 0)
                    && (in_array($form_item_view_folder_id, $public_folder_ids) == TRUE)
                    && ($form_item_view_sitemap == 1)
                    && ($form_item_view_noindex == 0)
                ) {
                    $standard_fields = get_standard_fields_for_view();

                    $custom_fields = db_items(
                        "SELECT
                            id,
                            name,
                            type,
                            multiple
                        FROM form_fields
                        WHERE page_id = '$custom_form_page_id'");

                    // Assume that we don't need to join various tables until we find out otherwise.
                    $submitter_join_required = FALSE;
                    $last_modifier_join_required = FALSE;
                    $submitted_form_info_join_required = FALSE;
                    $newest_comment_join_required = FALSE;

                    $sql_where = "";

                    // We order by form_field_id ASC in order to get filters for standard
                    // fields first, in order to improve performance.
                    $filters = db_items(
                        "SELECT
                            form_field_id,
                            standard_field,
                            operator,
                            value,
                            dynamic_value,
                            dynamic_value_attribute
                        FROM form_list_view_filters
                        WHERE page_id = '" . $form_list_view_page['id'] . "'
                        ORDER BY form_field_id ASC");

                    // A list that compares a field with the viewer shows each
                    // visitor other records; this kept sitemap is drawn by
                    // whoever asks first (a signed-in save included) and served
                    // to everyone, so it lists none of them.
                    if (pg_sitemap_legacy_filters_compare_viewer($filters)) {
                        continue;
                    }

                    // A filter that cannot be applied closes the list, so the sitemap
                    // lists none of its records.
                    $filters_closed = pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields);

                    if ($filters_closed) {
                        $sql_where = " AND (0 = 1)";
                    }

                    // Loop through all filters in order to prepare SQL.
                    foreach ($filters_closed ? array() : $filters as $filter) {
                        // get operand 1
                        $operand_1 = '';
                        
                        // if a standard field was selected for filter
                        if ($filter['standard_field'] != '') {
                            // determine if a join is required based on the field
                            switch ($filter['standard_field']) {
                                case 'submitter':
                                    $submitter_join_required = TRUE;
                                    break;

                                case 'last_modifier':
                                    $last_modifier_join_required = TRUE;
                                    break;

                                case 'number_of_views':
                                case 'number_of_comments':
                                case 'comment_attachments':
                                    $submitted_form_info_join_required = TRUE;
                                    break;

                                case 'newest_comment_name':
                                case 'newest_comment':
                                case 'newest_comment_date_and_time':
                                case 'newest_comment_id':
                                case 'newest_activity_date_and_time':
                                    $submitted_form_info_join_required = TRUE;
                                    $newest_comment_join_required = TRUE;
                                    break;
                            }

                            // get operand 1 which is sql name by looping through standard fields
                            foreach ($standard_fields as $standard_field) {
                                // if this is the standard field that was selected for this filter, then set operand 1 and break out of loop
                                if ($standard_field['value'] == $filter['standard_field']) {
                                    $operand_1 = $standard_field['sql_name'];
                                    break;
                                }
                            }
                            
                        // else a custom field was selected for the filter
                        } else {
                            // Assume that the custom field for this filter is not valid, until we find out otherwise.
                            // A custom field for a filter is valid if the custom field exists on the custom form for this form list view.
                            $custom_field_is_valid = FALSE;
                            
                            // get field type and determine if field is valid by looping through custom fields
                            foreach ($custom_fields as $custom_field) {
                                // if this is the custom field that was selected for this filter,
                                // then we know the custom field is valid, so break out of loop
                                if ($custom_field['id'] == $filter['form_field_id']) {
                                    $field_type = $custom_field['type'];
                                    $field_multiple = $custom_field['multiple'];
                                    $custom_field_is_valid = TRUE;
                                    break;
                                }
                            }
                            
                            // If the custom field for this filter is not valid, then do not prepare SQL filter and skip to the next filter.
                            // We have to do this in order to prevent a database error.
                            if ($custom_field_is_valid == FALSE) {
                                continue;
                            }

                            // If this custom field is a pick list and allow multiple selection is enabled,
                            // or if this custom field is a check box, then prepare operand in a certain way,
                            // because there might be multiple values.
                            if (
                                (
                                    ($field_type == 'pick list')
                                    && ($field_multiple == 1)
                                )
                                || ($field_type == 'check box')
                            ) {
                                // If the operator is "is equal to" or "is not equal to" then prepare special filter in a way
                                // so that it looks at individual values instead of a string of grouped values.
                                if (
                                    ($filter['operator'] == 'is equal to')
                                    || ($filter['operator'] == 'is not equal to')
                                ) {
                                    $operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') AND (form_data.data = '" . escape($filter['value']) . "'))";

                                    // If the operator is "is equal to", then change operator to "is greater than",
                                    // because of the special comparison we are using.
                                    if ($filter['operator'] == 'is equal to') {
                                        $filter['operator'] = 'is greater than';

                                    // Otherwise the operator is "is not equal to", so change operator to "is equal to",
                                    // because of the special comparison we are using.
                                    } else {
                                        $filter['operator'] = 'is equal to';
                                    }

                                    // Change the filter value to 0 in order for our special comparison to work.
                                    $filter['value'] = '0';

                                // Otherwise the operator is a different operator, so prepare operand 1,
                                // so that multiple values are grouped into one concatenated string, separated by commas.
                                } else {
                                    $operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "'))";
                                }

                            // else if this custom field is a file upload or a signature field, then prepare operand so it contains file name
                            } else if (in_array($field_type, array('file upload', 'signature'), true)) {
                                $operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";

                            // else this custom field has any other type, so prepare operand in the default way
                            } else {
                                $operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";
                            }
                        }
                        
                        // if a basic value was entered, use that value
                        if ($filter['value'] != '') {
                            $operand_2 = $filter['value'];
                            
                        // else a dynamic value was entered, so use dynamic value
                        } else {
                            $operand_2 = get_dynamic_value($filter['dynamic_value'], $filter['dynamic_value_attribute']);
                        }
                        
                        $sql_where .= " AND (" . prepare_sql_operation($filter['operator'], $operand_1, $operand_2) . ")";
                    }

                    $sql_join = "";

                    // if a submitter join is required, then add join
                    if ($submitter_join_required == TRUE) {
                        $sql_join .= "LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id\n";
                    }

                    // if a last modifier join is required, then add join
                    if ($last_modifier_join_required == TRUE) {
                        $sql_join .= "LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id\n";
                    }

                    // if a submitted form comment info join is required, then add join
                    if ($submitted_form_info_join_required == TRUE) {
                        $sql_join .= "LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '" . $form_item_view_page_id . "'))\n";
                    }

                    // if a newest comment join is required, then add join
                    if ($newest_comment_join_required == TRUE) {
                        $sql_join .= "LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id\n";
                    }

                    // Get all submitted forms for this form list view.
                    $submitted_forms = db_items(
                        "SELECT
                            forms.id,
                            forms.reference_code,
                            forms.address_name,
                            forms.last_modified_timestamp
                        FROM forms
                        $sql_join
                        WHERE
                            (forms.page_id = '$custom_form_page_id')
                            " . pg_form_list_view_complete_sql(false) . "
                            $sql_where
                        ORDER BY forms.last_modified_timestamp DESC");
                    
                    // if there is at least one submitted form, then prepare sitemap URL(s)
                    if (count($submitted_forms) > 0) {
                        $pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);

                        // If pretty URLs are enabled, then prepare pretty path.
                        if ($pretty_urls == true) {
                            $output_pretty_path = h(PATH . encode_url_path($form_list_view_page['name']) . '/');
                        }

                        // We still need to prepare ugly path even if pretty URLs are enabled,
                        // in case a submitted form does not have an address name.

                        $output_ugly_path = h(PATH . encode_url_path($form_item_view_page_name));
                        
                        // loop through submitted forms in order to prepare sitemap URL's
                        foreach ($submitted_forms as $submitted_form) {
                            // If pretty URLs are enabled for the custom form, and this submitted form has
                            // an address name, then prepare pretty URL.
                            if (($pretty_urls == true) && ($submitted_form['address_name'] != '')) {
                                $output_url = URL_SCHEME . HOSTNAME_SETTING . $output_pretty_path . h($submitted_form['address_name']);

                            // Otherwise, prepare ugly URL.
                            } else {
                                $output_url = URL_SCHEME . HOSTNAME_SETTING . $output_ugly_path . '?r=' . $submitted_form['reference_code'];
                            }
                            
                            // if this URL has not already been added then add URL to sitemap
                            if (in_array($output_url, $added_urls) == FALSE) {
                                $output_sitemap_urls .=
                                    '    <url>' . "\n" .
                                    '        <loc>' . $output_url . '</loc>' . "\n" .
                                    pg_sitemap_lastmod($submitted_form['last_modified_timestamp']) .
                                    '    </url>' . "\n";

                                if (!isset($records[(int) $submitted_form['id']])) {
                                    $records[(int) $submitted_form['id']] = array(
                                        'page_id' => (int) $form_item_view_page_id,
                                        'page_name' => (string) $form_item_view_page_name,
                                        'page_type' => 'form item view',
                                        'reference_code' => (string) $submitted_form['reference_code'],
                                        'address_name' => (string) $submitted_form['address_name'],
                                        'last_modified_timestamp' => (int) $submitted_form['last_modified_timestamp'],
                                    );
                                }
                                
                                // remember that we have added this URL
                                $added_urls[] = $output_url;
                            }
                        }
                    }
                }
            }
        }
    }
    
    // create an array that will hold all added URL's so that we don't add duplicates
    // different calendar views might link to the same calendar event view
    $added_urls = array();

    // loop through all calendar view pages in order to prepare URL's to calendar events on calendar event view pages
    foreach ($calendar_view_pages as $calendar_view_page) {
        // get calendars that are allowed for this calendar view page
        $query = "SELECT calendar_id as id FROM calendar_views_calendars_xref WHERE page_id = ?";
        $result = db_q($query, array((string) $calendar_view_page['id'])) or output_error('Query failed.');
        
        $calendar_ids = array();
        
        // loop through calendars in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $calendar_ids[] = $row['id'];
        }
        
        // if there is at least one calendar allowed for this calendar view page, then continue
        if (count($calendar_ids) > 0) {
            // get calendar event view page info for this calendar view page
            $query =
                "SELECT
                    calendar_event_view_page.page_id as calendar_event_view_page_id,
                    calendar_event_view_page.page_folder as calendar_event_view_folder_id,
                    calendar_event_view_page.page_name as calendar_event_view_page_name,
                    calendar_event_view_page.sitemap as calendar_event_view_sitemap,
                    $sql_calendar_event_view_noindex as calendar_event_view_noindex
                FROM calendar_view_pages
                LEFT JOIN page AS calendar_event_view_page ON calendar_view_pages.calendar_event_view_page_id = calendar_event_view_page.page_id
                WHERE calendar_view_pages.page_id = ?";
            $result = db_q($query, array((string) $calendar_view_page['id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            
            $calendar_event_view_page_id = $row['calendar_event_view_page_id'];
            $calendar_event_view_folder_id = $row['calendar_event_view_folder_id'];
            $calendar_event_view_page_name = $row['calendar_event_view_page_name'];
            $calendar_event_view_sitemap = $row['calendar_event_view_sitemap'];
            $calendar_event_view_noindex = $row['calendar_event_view_noindex'];
            
            // if the calendar event view page is public, sitemap is enabled and it is not marked noindex, then continue to add URL's for it to the sitemap
            if ((in_array($calendar_event_view_folder_id, $public_folder_ids) == TRUE) && ($calendar_event_view_sitemap == 1) && ($calendar_event_view_noindex == 0)) {
                $sql_calendar_condition = "";
                
                // loop through the calendar ID's in order to prepare SQL condition
                foreach ($calendar_ids as $calendar_id) {
                    // if the SQL condition is not blank, then add OR separator
                    if ($sql_calendar_condition != '') {
                        $sql_calendar_condition .= " OR ";
                    }
                    
                    $sql_calendar_condition .= "(calendar_events_calendars_xref.calendar_id = '" . $calendar_id . "')";
                }
                
                // get all calendar events for this calendar view page
                $query =
                    "SELECT
                        DISTINCT(calendar_events.id),
                        calendar_events.last_modified_timestamp
                    FROM calendar_events_calendars_xref
                    LEFT JOIN calendar_events ON calendar_events_calendars_xref.calendar_event_id = calendar_events.id
                    WHERE
                        (calendar_events.published = 1)
                        AND ($sql_calendar_condition)
                    ORDER BY calendar_events.last_modified_timestamp DESC";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');        
                
                $calendar_events = array();

                // loop through calendar events in order to add them to array
                while ($row = mysqli_fetch_assoc($result)) {
                    $calendar_events[] = $row;
                }
                
                // if there is at least one calendar event, then prepare sitemap URL(s)
                if (count($calendar_events) > 0) {
                    
                    $output_path = h(PATH . encode_url_path($calendar_event_view_page_name));
                    
                    // loop through calendar events in order to prepare sitemap URL's
                    foreach ($calendar_events as $calendar_event) {
                        $output_url = URL_SCHEME . HOSTNAME_SETTING . $output_path . '?id=' . $calendar_event['id'];
                        
                        // if this URL has not already been added then add URL to sitemap
                        if (in_array($output_url, $added_urls) == FALSE) {
                            $output_sitemap_urls .=
                                '    <url>' . "\n" .
                                '        <loc>' . $output_url . '</loc>' . "\n" .
                                pg_sitemap_lastmod($calendar_event['last_modified_timestamp']) .
                                '    </url>' . "\n";
                            
                            // remember that we have added this URL
                            $added_urls[] = $output_url;
                        }
                    }
                }
            }
        }
    }
    
    // Pages built in the visual editor are page_type 'standard' and carry
    // their catalog and their record lists as system widgets. The product
    // groups a Catalog widget drills down to are listed under its page, its
    // products and select-type groups under the page of its Catalog Detail
    // widget, and the records of a list under its detail page (?r=) - the
    // addresses the widgets link to and the item pages name as canonical
    // (pg_sw_page_item()). The detail page itself is usually left out of the
    // sitemap, since bare it shows no item; only its folder and its noindex
    // setting decide whether the items behind it are listed.
    if (function_exists('pg_sw_widget_pages') && function_exists('_pg_find_system_widget_on_page')) {
        // The standard pages listed above, and every public page that is not
        // marked noindex, by id: the hosts and the possible detail pages.
        $listed_standard_pages = array();

        foreach ($pages as $page) {
            if (($page['type'] == 'standard') && in_array($page['folder_id'], $public_folder_ids)) {
                $listed_standard_pages[(int) $page['id']] = $page;
            }
        }

        $indexable_pages = array();

        foreach ((array) db_items("SELECT page_id, page_name, page_folder FROM page WHERE (page_type = 'standard') $sql_page_noindex") as $row) {
            if (in_array($row['page_folder'], $public_folder_ids)) {
                $indexable_pages[(int) $row['page_id']] = $row;
            }
        }

        $added_urls = array();

        $add_url = function ($url, $timestamp) use (&$added_urls, &$output_sitemap_urls) {
            if (isset($added_urls[$url])) {
                return;
            }

            $added_urls[$url] = true;

            $output_sitemap_urls .=
                '    <url>' . "\n" .
                '        <loc>' . $url . '</loc>' . "\n" .
                pg_sitemap_lastmod($timestamp) .
                '    </url>' . "\n";
        };

        // Several pages can carry a Catalog widget over the same groups (a
        // shop page, a lookbook, the home page). A group is listed once,
        // under the oldest page that reaches it; the home page, which shows a
        // group only through ?cat=, lists none, but the products and select
        // groups it opens on its detail page are listed there.
        $listing_hosts = array();

        foreach ($shop_open ? pg_sw_widget_pages('catalog_listing') : array() as $host) {
            $host_id = (int) $host['page_id'];

            if (isset($listed_standard_pages[$host_id])) {
                $listing_hosts[$host_id] = $host;
            }
        }

        ksort($listing_hosts);

        $listed_groups = array();

        foreach ($listing_hosts as $host_id => $host) {
            $listing = _pg_find_system_widget_on_page($host_id, 'catalog_listing');

            if (!$listing) {
                continue;
            }

            $product_group_id = (int) $listing['product_group_id'];

            if ($product_group_id == 0) {
                $product_group_id = (int) db_value("SELECT id FROM product_groups WHERE parent_id = '0' LIMIT 1");
            }

            if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($product_group_id) . "'")) {
                continue;
            }

            // The page product links open (pg_sw_catalog_detail_page_name()),
            // when it is public, not marked noindex and carries a Catalog
            // Detail widget. Its own group, when it has one, narrows which
            // products resolve there.
            $detail_page_name = function_exists('pg_sw_catalog_detail_page_name')
                ? pg_sw_catalog_detail_page_name(isset($listing['cfg']['detail_page_id']) ? (int) $listing['cfg']['detail_page_id'] : 0)
                : '';
            $detail_page_id = 0;

            foreach ($indexable_pages as $candidate_id => $candidate) {
                if ((string) $candidate['page_name'] === $detail_page_name) {
                    $detail_page_id = $candidate_id;
                    break;
                }
            }

            $detail = ($detail_page_id > 0) ? _pg_find_system_widget_on_page($detail_page_id, 'catalog_item_view') : null;
            $detail_products = null;

            if ($detail && ((int) $detail['product_group_id'] > 0)) {
                $detail_products = array();

                foreach ((array) db_items("SELECT products.address_name FROM products
                                           INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
                                           WHERE products_groups_xref.product_group = '" . (int) $detail['product_group_id'] . "'") as $row) {
                    $detail_products[mb_strtolower((string) $row['address_name'], 'UTF-8')] = true;
                }
            }

            $output_listing_path = h(PATH . encode_url_path($host['page_name']) . '/');
            $output_detail_path = $detail ? h(PATH . encode_url_path($detail_page_name) . '/') : '';

            $host_is_home = ($listed_standard_pages[$host_id]['home'] == 'yes');

            // A home page Catalog widget without a detail page lists nothing.
            if ($host_is_home && !$detail) {
                continue;
            }

            // A group is not opened by its address on the home page, nor
            // beside a record view that reads the address.
            $groups_shut = $host_is_home || pg_sw_record_reads_segment(pg_sw_page_widgets($host_id));

            foreach (get_catalog_items_for_sitemap($product_group_id, ($detail != null)) as $catalog_item) {
                $target = pg_sitemap_widget_catalog_item_target($catalog_item, $groups_shut);

                if ($target === '') {
                    continue;
                }

                if ($target === 'listing') {
                    $group_key = mb_strtolower((string) $catalog_item['address_name'], 'UTF-8');

                    if (isset($listed_groups[$group_key])) {
                        continue;
                    }

                    $listed_groups[$group_key] = true;
                    $output_path = $output_listing_path;
                } else {
                    if (($catalog_item['type'] == 'product') && ($detail_products !== null)
                        && !isset($detail_products[mb_strtolower((string) $catalog_item['address_name'], 'UTF-8')])) {
                        continue;
                    }

                    $output_path = $output_detail_path;
                }

                $add_url(URL_SCHEME . HOSTNAME_SETTING . $output_path . h(encode_url_path($catalog_item['address_name'])), $catalog_item['last_modified_timestamp']);
            }
        }

        // The records of a list widget, under the list's own filters and the
        // detail page's, on that page when it shows the same form to
        // everybody. A viewer filtered list shows an anonymous visitor
        // nothing and lists nothing here, as in the legacy branch above. Then
        // the records only a list inside a record leads to.
        if (function_exists('pg_sw_page_widget') && function_exists('pg_sw_form_widget_form_page_id') && function_exists('pg_sw_list_record_filter_clause')) {
            $record_lists = array();

            // A record is remembered once, at the first address it is listed
            // under.
            $add_record = function ($record, $page_id, $page_name) use (&$records) {
                if (!isset($records[(int) $record['id']])) {
                    $records[(int) $record['id']] = array(
                        'page_id' => (int) $page_id,
                        'page_name' => (string) $page_name,
                        'page_type' => 'standard',
                        'reference_code' => (string) $record['reference_code'],
                        'address_name' => (string) $record['address_name'],
                        'last_modified_timestamp' => (int) $record['last_modified_timestamp'],
                    );
                }
            };

            foreach (pg_sw_form_list_types() as $list_type) {
                foreach (pg_sitemap_list_widgets($list_type, $listed_standard_pages) as $cfg) {
                    $form_page_id = pg_sw_form_widget_form_page_id($cfg);
                    $detail_page_id = isset($cfg['detail_page_id']) ? (int) $cfg['detail_page_id'] : 0;

                    if (($form_page_id <= 0) || !isset($indexable_pages[$detail_page_id])) {
                        continue;
                    }

                    if (!pg_sw_form_widget_public($cfg)) {
                        continue;
                    }

                    $record_view = pg_sw_page_widget($detail_page_id, 'form_item_view', function ($c) use ($form_page_id) {
                        return pg_sw_form_widget_form_page_id($c) === $form_page_id;
                    });

                    if (!$record_view || (isset($record_view['cfg']['access_control']) && !in_array($record_view['cfg']['access_control'], array('', 'public'), true))) {
                        continue;
                    }

                    // Filters compared with the viewer read whoever draws this
                    // kept sitemap (with nobody signed in, every record sent
                    // while signed out), as the search index knows.
                    if (pg_sw_filters_compare_viewer(pg_sw_merge_record_filters($cfg, $record_view['cfg']))) {
                        continue;
                    }

                    // A list that shows each submitter's newest record hands
                    // out no address of an older one; another list may.
                    $newest_sql = pg_sw_form_list_one_per_submitter_sql($cfg);

                    $record_lists[] = array('page_id' => $detail_page_id, 'form' => $form_page_id, 'list' => $cfg, 'view' => $record_view['cfg'], 'where' => $newest_sql);
                    $filter_sql = pg_sw_list_record_filter_clause($form_page_id, $cfg, $record_view['cfg'], $detail_page_id);
                    $filter_join = $filter_sql['join'];

                    // A record is listed under the address its page names as
                    // canonical: its name where the page answers for it.
                    $detail_page_name = $indexable_pages[$detail_page_id]['page_name'];
                    $pretty = pg_sw_record_named_on_page($detail_page_id, $form_page_id);

                    // A post planned ahead changed for its readers when it
                    // went live, not when it was last saved before that.
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');
                    $view_filters = pg_sw_record_view_filters($record_view['cfg']);
                    $live_field_id = pg_record_published_field_id($form_page_id, $view_filters);

                    foreach ((array) db_items(
                        "SELECT forms.id, forms.reference_code, forms.address_name, forms.submitted_timestamp, forms.last_modified_timestamp" . (($live_field_id > 0) ? pg_sw_form_feed_live_select($live_field_id) : '') . "
                        FROM forms
                        $filter_join
                        WHERE
                            (forms.page_id = '" . (int) $form_page_id . "')
                            AND (forms.complete = 1)
                            " . $filter_sql['where'] . $newest_sql . "
                        ORDER BY forms.last_modified_timestamp DESC") as $record) {
                        $add_url(URL_SCHEME . HOSTNAME_SETTING . h(pg_sw_record_url($detail_page_name, $record['reference_code'], $record['address_name'], $pretty)), ($live_field_id > 0)
                            ? pg_record_modified_after($record['last_modified_timestamp'], pg_record_published($record['submitted_timestamp'], (string) $record['pg_feed_live_value'], $view_filters))
                            : $record['last_modified_timestamp']);

                        $add_record($record, $detail_page_id, $detail_page_name);
                    }
                }
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree_reach.php');

            foreach (pg_sw_tree_reach($listed_standard_pages, $indexable_pages, $record_lists) as $record) {
                // A classic list above has it at its own address.
                if (isset($records[$record['id']])) {
                    continue;
                }

                $add_url(URL_SCHEME . HOSTNAME_SETTING . h(pg_sw_record_url($record['page_name'], $record['reference_code'], $record['address_name'], $record['pretty'])), $record['last_modified_timestamp']);
                $add_record($record, $record['page_id'], $record['page_name']);
            }
        }
    }
    
    // get additional sitemap content
    $query = "SELECT additional_sitemap_content FROM config";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $additional_sitemap_content = $row['additional_sitemap_content'];
    
    // One file holds at most PG_SITEMAP_URL_LIMIT addresses: past that a
    // search engine refuses the whole file. The pages were written first, so
    // the items behind them are what gives way, and the addresses the site
    // owner added keep their room.
    $output_sitemap_urls = pg_sitemap_cap_urls($output_sitemap_urls, PG_SITEMAP_URL_LIMIT - substr_count((string) $additional_sitemap_content, '<url>'));

    // if additional sitemap content exists, then add it to the sitemap URL's
    if ($additional_sitemap_content != '') {
        $output_sitemap_urls .= $additional_sitemap_content . "\n";
    }
    
    $sitemap_info = array();
    
    // assume that URL's do not exist until we find out otherwise
    $sitemap_info['urls_exist'] = FALSE;
    
    // if URL's exist, then remember that, because we will return that info
    if ($output_sitemap_urls != '') {
        $sitemap_info['urls_exist'] = TRUE;
    }
    
    // prepare content for sitemap
    $sitemap_info['content'] =
        '<?xml version="1.0" encoding="UTF-8" ?>' . "\n" .
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" .
        $output_sitemap_urls . 
        '</urlset>';

    // The same pages in the site's other languages, with their alternates.
    if (function_exists('pg_tr_sitemap')) {
        $sitemap_info['content'] = pg_tr_sitemap($sitemap_info['content']);
    }
    
    return $sitemap_info;
}

// create function that will be used below to get catalog items for each catalog page for sitemap
function get_catalog_items_for_sitemap($product_group_id, $get_catalog_detail_items, $product_groups = array(), $products_product_groups_xrefs = array()) {

    // if the product groups array is empty, then this is the first time this function has run, so get data for arrays
    if (count($product_groups) == 0) {
        // get all product groups so we can determine which product groups appear in catalog
        $query =
            "SELECT
                id,
                parent_id,
                display_type,
                address_name,
                timestamp as last_modified_timestamp
            FROM product_groups
            WHERE enabled = '1'
            ORDER BY timestamp DESC";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        
        $product_groups = array();
        
        // add each product group to an array
        while ($row = mysqli_fetch_assoc($result)) {
            $product_groups[] = $row;
        }
        
        // if we should get catalog detail items, then get all relationships between products and product groups
        // so we can determine which products appear in catalog
        if ($get_catalog_detail_items == TRUE) {
            $query =
                "SELECT
                    products_groups_xref.product as product_id,
                    products_groups_xref.product_group as product_group_id,
                    products.address_name as product_address_name,
                    products.timestamp as product_last_modified_timestamp
                FROM products_groups_xref
                LEFT JOIN products ON products_groups_xref.product = products.id
                WHERE products.enabled = '1'
                ORDER BY products.timestamp DESC";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            
            $products_product_groups_xrefs = array();
            
            // add each relationship to an array
            while ($row = mysqli_fetch_assoc($result)) {
                $products_product_groups_xrefs[] = $row;
            }
        }
    }
    
    $child_product_groups = array();
    
    // loop through product groups array in order to get all product groups that are in parent product group
    foreach ($product_groups as $product_group) {
        // if the parent product group id for this product group is equal to the parent product group id, then this is a child product group, so add to array
        if ($product_group['parent_id'] == $product_group_id) {
            $child_product_groups[] = $product_group;
        }
    }
    
    $catalog_items = array();

    // the product groups that hold a product on sale
    $product_groups_on_sale = array_flip(array_column($products_product_groups_xrefs, 'product_group_id'));
    
    // loop through child product groups in order to get catalog items in each one
    foreach ($child_product_groups as $child_product_group) {
        // if this child product group is a browse product group, then add child product group to array and get items under this product group via recursion
        if ($child_product_group['display_type'] == 'browse') {
            $catalog_items[] = array(
                'type' => 'product_group',
                'display_type' => 'browse',
                'address_name' => $child_product_group['address_name'],
                'last_modified_timestamp' => $child_product_group['last_modified_timestamp']
            );
            
            $catalog_items = array_merge($catalog_items, get_catalog_items_for_sitemap($child_product_group['id'], $get_catalog_detail_items, $product_groups, $products_product_groups_xrefs));
            
        // else this child product group is a select product group that should appear on a catalog detail page,
        // so if we should get catalog detail items and one of its products is on sale, then add child product group to array
        // (the address of a variant set with every variant disabled answers 410)
        } else if (($get_catalog_detail_items == TRUE) && isset($product_groups_on_sale[$child_product_group['id']])) {
            $catalog_items[] = array(
                'type' => 'product_group',
                'display_type' => 'select',
                'address_name' => $child_product_group['address_name'],
                'last_modified_timestamp' => $child_product_group['last_modified_timestamp']
            );
        }
    }
    
    // if we should get catalog detail items, then add products to array
    if ($get_catalog_detail_items == TRUE) {
        // loop through products_product_groups_xrefs array in order to get all products that are in the parent product group
        foreach ($products_product_groups_xrefs as $products_product_groups_xref) {
            // if this product is in the parent product group, then add it to the array
            if ($products_product_groups_xref['product_group_id'] == $product_group_id) {
                $catalog_items[] = array(
                    'type' => 'product',
                    'address_name' => $products_product_groups_xref['product_address_name'],
                    'last_modified_timestamp' => $products_product_groups_xref['product_last_modified_timestamp']
                );
            }
        }
    }
    
    return $catalog_items;
}