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

function get_search_results($properties) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

    $page_id = $properties['page_id'];
    $editable = $properties['editable'];

    $properties = get_page_type_properties($page_id, 'search results');

    $search_folder_id = $properties['search_folder_id'];
    $search_catalog_items = $properties['search_catalog_items'];
    $product_group_id = $properties['product_group_id'];
    $catalog_detail_page_id = $properties['catalog_detail_page_id'];

    $layout_type = get_layout_type($page_id);

    $form = new liveform('search_results');

    $featured_items = array();
    $catalog_items = array();
    $catalog_limited = false;
    $pages = array();
    $pages_info = array();
    $results = array();

    $query = '';
    
    // if there is a specific query for this page, then use it.
    // A query sent as an array (?query[]=x) counts as no query:
    // trim() refused it with an error page.
    if (isset($_GET[$page_id . '_query']) && is_string($_GET[$page_id . '_query'])) {
        $query = pg_search_query_text($_GET[$page_id . '_query']);
        
    // else if there is a general query, then use it (this is for backwards compatibility)
    } else if (isset($_GET['query']) && is_string($_GET['query'])) {
        $query = pg_search_query_text($_GET['query']);
    }

    // Add the search to the visit's site search terms.
    pg_search_record_visit_term($query);

    // get current URL parts in order to deal with query string parameters
    $url_parts = parse_url(defined('REQUEST_URL') ? pg_market_link_strip(REQUEST_URL) : '');

    // put query string parameters into an array.
    //
    // parse_url() omits the key entirely when the address carries no query
    // string, which is what a visitor arriving at the search page for the
    // first time looks like - so this is not an edge case, it is the first
    // request every visitor makes.
    parse_str($url_parts['query'] ?? '', $query_string_parameters);

    $output_hidden_fields = '';
    
    // loop through the query string parameters in order to prepare hidden fields for each query string parameter,
    // so that we don't lose any when the form is submitted
    foreach ($query_string_parameters as $name => $value) {
        // if this is not the specific query parameter (already going to be a field for that), then add hidden field for it.
        // A parameter sent as an array (?foo[]=x) is left out: h() refused it with an error page.
        if (($name != $page_id . '_query') && is_string($value)) {
            $output_hidden_fields .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
        }
    }

    // If the visitor has searched, then get search results.
    if ($query != '') {

        // If ecommerce is enabled and search catalog is enabled then get catalog search results.
        if (ECOMMERCE and $search_catalog_items) {
            // If there is no product group selected for this catalog page,
            // then get top-level product group.
            if ($product_group_id == 0) {
                $db_query = "SELECT id FROM product_groups WHERE parent_id = '0'";
                $result = mysqli_query(db::$con, $db_query) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $product_group_id = $row['id'];
            }

            $catalog_search_query = $query;

            // If search is set to advanced in the site settings,
            // then remove boolean characters from search query
            // because we don't support those for product searching.
            if (SEARCH_TYPE == 'advanced') {
                $catalog_search_query = str_replace('"', '', $catalog_search_query);
                $catalog_search_query = str_replace('+', '', $catalog_search_query);
            }
            
            $catalog_items = get_catalog_search_results($catalog_search_query, $product_group_id, false);

            // The best matches come first; the page shows the first 100 of
            // them, the limit of the page search below, and says so.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
            $best = pg_catalog_search_best($catalog_items);
            $catalog_items = pg_catalog_search_item_details($best['items']);
            $catalog_limited = $best['limited'];
            unset($best);

            // The title that opens a result: an item saved without a Product
            // Name has only its own name.
            foreach ($catalog_items as $key => $item) {
                $catalog_items[$key]['short_description'] = pg_product_store_name($item['short_description'], $item['name']);
            }

            // preorder_label: "Pre-order, ships from <date>", '' when none runs.
            $catalog_items = pg_preorder_label_rows($catalog_items);

            // No picture whose file was deleted, asked once for the page.
            $catalog_items = pg_shop_rows_pictures($catalog_items);
        }

        // Who may view each page found below.
        $may_view = pg_page_view_checker(true);

        // If the search type is simple, then get results in that way.
        if (SEARCH_TYPE == 'simple') {

            // Work out which pages list this query as one of their promote on keyword
            // terms. This is the same list the tag cloud is built from, so a visitor
            // clicking a tag lands on the pages that were tagged with it.
            $promoted_page_id_list = get_page_id_list_for_sql(get_page_ids_promoted_on_keyword($query));

            // A page in an archived folder or in the Recycle Bin answers 410
            // to a visitor, so none of the queries below lists it.
            $sql_live_pages = " AND (folder.folder_archived = '0')" . pg_designer_not_binned_sql('page.page_folder');

            // Get featured pages that we possibly need to include in results.
            // Featured pages are pages where the promote on keyword matches the search query.
            $featured_items = db_items(
                "SELECT
                    page.page_id AS id,
                    page.page_name AS name,
                    page.page_folder AS folder_id,
                    page.page_title AS title,
                    page.page_meta_description AS description
                FROM page
                LEFT JOIN folder ON page.page_folder = folder.folder_id
                WHERE
                    (page.page_search = '1')
                    AND (page.page_id IN (" . $promoted_page_id_list . "))
                    $sql_live_pages
                ORDER BY page.page_name ASC",
                'id');

            // Loop through the featured pages in order to prepare them.
            foreach ($featured_items as $key => $item) {
                // If the visitor does not have view access to the page,
                // then remove page from the array and continue to next one.
                if (!$may_view($key, $item['folder_id'])) {
                    unset($featured_items[$key]);
                    continue;
                }

                $item['url'] = PATH . encode_url_path($item['name']);
                $item['full_url'] = HOSTNAME_SETTING . $item['url'];

                if ($item['title'] == '') {
                    $item['title'] = $item['name'];
                }

                $featured_items[$key] = $item;
            }

            // The queries below skip the pages that ended up in the featured area, so that
            // the same page is not listed twice. It has to be the pages actually shown and
            // not every page that lists the keyword: a promoted page in an archived folder,
            // or one the visitor cannot view, never reaches the featured area, and skipping
            // it here as well would drop it out of the results altogether.
            $featured_page_id_list = get_page_id_list_for_sql(array_keys($featured_items));

            // get all pages that are not already featured
            $styles = array();
            $result = mysqli_query(db::$con, "SELECT page_id, page_name, page_folder, page_title, page_meta_description, page_style FROM page LEFT JOIN folder ON page.page_folder = folder.folder_id WHERE page_search = 1 and page_id NOT IN (" . $featured_page_id_list . ")" . $sql_live_pages) or output_error('Query failed');
            while($row = mysqli_fetch_array($result))
            {
                // This is the same check the featured area above makes, so that both halves
                // of one set of results agree on who may see a page. The check this replaced
                // only understood "private" folders, so the name, title and description of a
                // page in a membership folder were published to a visitor who is not a
                // member.
                if ($may_view($row['page_id'], $row['page_folder'])) {
                    // store page name and title
                    $pages_info[$row['page_id']] = array(
                        'name' => $row['page_name'],
                        'title' => $row['page_title'],
                        'meta_description' => $row['page_meta_description']);

                    $styles[$row['page_id']] = array('style' => (int) $row['page_style'], 'folder' => (int) $row['page_folder']);
                }
            }

            $pages = pg_search_simple_matches($styles, $query);

            // Get the pages that are not promoted on this query but still mention it inside
            // one of their keywords, so that searching for "tasarim" also reaches a page
            // tagged with "web tasarim".
            $db_query =
                "SELECT
                    page_id,
                    page_name,
                    page_folder,
                    page_title,
                    page_meta_description
                FROM page
                LEFT JOIN folder ON page.page_folder = folder.folder_id
                WHERE
                    (page_search = 1)
                    AND (page_id NOT IN (" . $featured_page_id_list . "))
                    AND (page_search_keywords LIKE ?)
                    $sql_live_pages";
            $result = db_q($db_query, array('%' . escape_like($query) . '%')) or output_error('Query failed.');
            while ($row = mysqli_fetch_array($result)) {
                $this_page_id = $row['page_id'];
                $page_name = $row['page_name'];
                $page_folder = $row['page_folder'];
                $page_title = $row['page_title'];
                $page_meta_description = $row['page_meta_description'];

                // Same access check as the two result sets above.
                if ($may_view($this_page_id, $page_folder)) {
                    // if this page is not already in the primary or pages arrays then add it
                    if ((array_key_exists($this_page_id, $featured_items) == FALSE) && (array_key_exists($this_page_id, $pages) == FALSE)) {
                        // store page name and title
                        $pages_info[$this_page_id]['name'] = $page_name;
                        $pages_info[$this_page_id]['title'] = $page_title;
                        $pages_info[$this_page_id]['meta_description'] = $page_meta_description;
                        
                        $pages[$this_page_id] = 1;
                    }
                }
            }
            
            // sort the array based upon how many matches each page had.
            arsort($pages);
            
            $comments = array();
            $pages_with_comment_matches = array();
            
            // get all comments for basic pages that are searchable
            $db_query = 
                "SELECT
                    comments.page_id,
                    comments.name,
                    comments.message,
                    page.page_folder
                FROM comments
                LEFT JOIN page ON page.page_id = comments.page_id
                LEFT JOIN folder ON page.page_folder = folder.folder_id
                WHERE
                    (comments.item_id = '0')
                    AND (comments.published = '1')
                    AND (page.page_search = '1')
                    $sql_live_pages
                    AND (LOWER(CONCAT_WS(',', comments.name, comments.message)) LIKE ?)";
            $result = db_q($db_query, array('%' . escape_like($query) . '%')) or output_error('Query failed.');
            while($row = mysqli_fetch_array($result)) {
                // if the page for this comment is not already a search result, then add the comment to the comments array
                if ((array_key_exists($row['page_id'], $featured_items) == FALSE) && (array_key_exists($row['page_id'], $pages) == FALSE)) {
                    $comments[] =
                        array(
                            'page_id' => $row['page_id'],
                            'page_folder' => $row['page_folder'],
                            'name' => $row['name'],
                            'message' => $row['message']
                        );
                }
            }
            
            // loop through all comments that matched the search results to see if they should be outputted
            foreach ($comments as $comment) {
                // Count the matches only where the visitor may view the page the
                // comment sits on - the same check the page results above use.
                // Testing for private folders alone let comments on membership
                // pages count towards the ranking, which told an anonymous
                // visitor whether a word appears in them.
                if ($may_view($comment['page_id'], $comment['page_folder'])) {
                    // increment rating depending on how many times the query is found (case-insensitive)
                    $increment_value = mb_substr_count(mb_strtolower($comment['name']), mb_strtolower($query));
                    $increment_value = $increment_value + mb_substr_count(mb_strtolower($comment['message']), mb_strtolower($query));
                    
                    // add comment to the array
                    $pages_with_comment_matches[$comment['page_id']] = (isset($pages_with_comment_matches[$comment['page_id']]) ? $pages_with_comment_matches[$comment['page_id']] : 0) + $increment_value;
                }
            }
            
            // sort the array based upon how many matches each page had in it's comments.
            arsort($pages_with_comment_matches);
            
            // loop through the pages with comment matches in order to add the pages to the pages array
            foreach ($pages_with_comment_matches as $this_page_id => $number_of_matches) {
                $pages[$this_page_id] = $number_of_matches;
            }

        // Otherwise the search is set to advanced so get results for that type.
        } else {

            // If the search folder no longer exists, then set search folder to the root folder.
            if (db_value("SELECT folder_id FROM folder WHERE folder_id = '" . escape($search_folder_id) . "'") == '') {
                $search_folder_id = db_value("SELECT folder_id FROM folder WHERE folder_parent = '0'");
            }

            // Create an array to store all folders that are within the scope of this search.
            $folders = array();

            // Start the folders off with the search folder.
            $folders[] = $search_folder_id;

            // Get all folders in order to add child folders to array.
            $all_folders = db_items(
                "SELECT
                    folder_id AS id,
                    folder_parent AS parent_folder_id
                FROM folder");
            
            // Get child folders that are within the scope of this search.
            $child_folders = get_child_folders($search_folder_id, $all_folders);

            // Add child folders to array.
            $folders = array_merge($folders, $child_folders);

            $search_folder_parent_id = db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . escape($search_folder_id) . "'");

            $sql_where_folders = "";

            // If the scope of this search is limited (i.e. not side wide) or if this visitor is not a manager or above,
            // then we need to limit the scope of the search to only certain folders
            if (
                ($search_folder_parent_id != 0)
                || (USER_LOGGED_IN == false)
                ||
                (
                    (USER_LOGGED_IN == true)
                    && (USER_ROLE == 3)
                )
            ) {
                // If this visitor is not a manager or above then remove folders that visitor does not have view access to.
                if (
                    (USER_LOGGED_IN == false)
                    || (USER_ROLE == 3)
                ) {
                    // Who may view a draft is asked page by page.
                    $draft_folder_id = pg_page_draft_folder_id(false);
                    $viewable_drafts = array();

                    if (($draft_folder_id > 0) && USER_LOGGED_IN && in_array($draft_folder_id, $folders)) {
                        foreach (db_items("SELECT page_id FROM page WHERE page_folder = '$draft_folder_id'") as $draft) {
                            if ($may_view($draft['page_id'], $draft_folder_id)) {
                                $viewable_drafts[] = (int) $draft['page_id'];
                            }
                        }
                    }

                    // Loop through folders in order to remove ones that visitor does not have access to.
                    foreach ($folders as $key => $folder_id) {
                        if (check_view_access($folder_id, $always_grant_access_for_registration_and_guest = true) == false) {
                            unset($folders[$key]);
                        }
                    }

                    // If visitor does not have access to any folders, then return error.
                    // This should not happen, because visitor should at least have access to the folder for this search results page
                    // however we just add this protection anyway, because if we allow this to proceed with no
                    // filter in the SQL query then it could be a security issue.
                    if (count($folders) == 0) {
                        return lang('Sorry, you do not have access to any of the content for this search.');
                    }
                }

                $sql_where_folders = "(";

                // Loop through the folders in order to prepare the filters for the SQL query.
                foreach ($folders as $folder_id) {
                    // If a folder filter has already been added, then add an "OR".
                    if ($sql_where_folders != '(') {
                        $sql_where_folders .= " OR ";
                    }

                    $sql_where_folders .= "(search_items.folder_id = '" . $folder_id . "')";

                    if (isset($draft_folder_id) && ($folder_id == $draft_folder_id)) {
                        $sql_where_folders .= " AND (search_items.page_id = 0)";
                    }
                }

                if (!empty($viewable_drafts)) {
                    $sql_where_folders .= " OR ((search_items.folder_id = '$draft_folder_id') AND (search_items.page_id IN (" . implode(', ', $viewable_drafts) . ")))";
                }

                $sql_where_folders .= ")";
            }

            // The search text as a condition and a score over the index;
            // null when nothing searchable is left in it.
            $match = pg_search_index_match($query);

            // Pages binned, archived or removed since the index was built
            // stay out of the results.
            $sql_where_live = pg_search_items_live_sql(pg_recycle_bin_folder_ids());

            $sql_where_and = "";

            // If there are folder filters, then add an "AND" for the featured query.
            if ($sql_where_folders != '') {
                $sql_where_and .= " AND ";
            }

            // Search the keywords column first in order to get
            // featured items.
            // A search MySQL refuses lists nothing instead of the error page.
            $featured_items = array();
            if ($match !== null) {
                $featured_items = pg_search_fulltext_items(
                    "SELECT
                        id,
                        page_id,
                        url,
                        title,
                        description,
                        {$match['featured_score']} AS score
                    FROM search_items
                    WHERE
                        $sql_where_folders
                        $sql_where_and
                        ({$match['featured_where']})
                        $sql_where_live
                    ORDER BY score DESC
                    LIMIT 100", $match['featured_params']);
            }

            // Prepare where filter in order to prevent getting results that
            // already appeared in featured area.
            $sql_where_not_featured = "";

            foreach ($featured_items as $key => $item) {

                // If there are folder filters or if this is not the first not featured filter,
                // then add an "AND".
                if (($sql_where_folders != '') || ($sql_where_not_featured != '')) {
                    $sql_where_not_featured .= " AND ";
                }

                $sql_where_not_featured .= "(id != '" . $item['id'] . "')";
                
                $item['url'] = PATH . $item['url'];
                $item['full_url'] = HOSTNAME_SETTING . $item['url'];

                $featured_items[$key] = $item;
            }

            $sql_where_and = "";

            // If there are folder or not featured filters, then add an "AND".
            if (($sql_where_folders != '') || ($sql_where_not_featured != '')) {
                $sql_where_and .= " AND ";
            }

            // Now search the text to get the normal results.
            $results = array();
            if ($match !== null) {
                $results = pg_search_fulltext_items(
                    "SELECT
                        page_id,
                        url,
                        title,
                        description,
                        {$match['score']} AS score
                    FROM search_items
                    WHERE
                        $sql_where_folders
                        $sql_where_not_featured
                        $sql_where_and
                        ({$match['where']})
                        $sql_where_live
                    ORDER BY score DESC
                    LIMIT 100", $match['params']);
            }
        }

        // The day's search rollup (includes/fn/site_search_stats.php).
        // A simple search keeps its pages in $pages, not in $results.
        pg_site_search_count($query, pg_search_legacy_result_count(SEARCH_TYPE, $featured_items, $catalog_items, $pages, $results));
    }

    if ($layout_type == 'system') {

        // If search is set to advanced in the site settings, then do that type of search.
        if (SEARCH_TYPE == 'advanced') {

            $site_search_value = h($query);

            if ($site_search_value == '') {
                $site_search_value = 'Search';
            }

            $output_featured_items = '';
            $output_catalog_items = '';
            $output_results = '';

            // If the search query is not blank, then continue to search.
            if ($query != '') {

                // If there is at least one featured item, then prepare to output them.
                if (count($featured_items) > 0) {
                    $output_featured_items .=
                        '<fieldset class="software_fieldset">
                            <legend class="software_legend">' . lang('Featured Search Results') . '</legend>
                            <div style="margin: 10px">';
                    
                    $row_count = 1;

                    // Loop through featured items in order to output them.
                    foreach ($featured_items as $item) {

                        $output_description = '';

                        if ($item['description'] != '') {
                            $output_description = h($item['description']);
                        }

                        $output_featured_items .=
                            '<div class="data row_' . ($row_count % 2) .'" style="margin-bottom: 1em">
                                <div class="search-title">
                                    <a href="' . h($item['url']) . '">' . h($item['title']) . '</a>
                                </div>
                                <div class="search-link">' . h($item['full_url']) . '</div>
                                <div class="search-description">' . $output_description . '</div>
                            </div>';

                        $row_count++;
                    }
                    
                    $output_featured_items .=
                        '   </div>
                        </fieldset>';
                }

                // if the amount of catalog items is greater than 0, then output items
                if (count($catalog_items) > 0) {
                    // get prices for products that have been discounted by offers, so we can show the discounted price
                    $discounted_product_prices = get_discounted_product_prices();

                    // The price before the discount of every product listed,
                    // read for the whole list at once, as the Catalog page does.
                    $reference_prices = pg_price_reference_catalog_items($catalog_items, $discounted_product_prices);

                    // Their addresses and price ranges, and the name of the
                    // page they open on, read once for the list.
                    $items_read = pg_catalog_items_read($catalog_items);
                    $catalog_detail_page_name = $catalog_detail_page_id ? get_page_name($catalog_detail_page_id) : '';
                    
                    $output_catalog_items .= '<div class="software_catalog_search_results">';

                    $row_count = 1;

                    // loop through all catalog items in order to prepare output
                    foreach ($catalog_items as $item) {
                        $output_link_start = '';
                        $output_link_end = '';
                        
                        // if there is a catalog detail page selected, then output link to catalog detail page
                        if ($catalog_detail_page_id != 0) {
                            $output_link_start = '<a href="' . OUTPUT_PATH . h(encode_url_path($catalog_detail_page_name)) . '/' . h(encode_url_path(pg_catalog_items_address($items_read, $item))) . '?previous_url_id=' . urlencode(generate_url_id()) . '">';
                            $output_link_end = '</a>';
                        }
                        
                        $output_image = '';
                        
                        // if there is an image name then prepare and output image
                        if ($item['image_name'] != '') {
                            // The size of a picture on another site is not known:
                            // the width alone, the browser works out the height.
                            if (pg_product_picture_outside($item['image_name']) !== '') {
                                $thumbnail_size = ' width="100"';
                            } else {
                                // The size the picture is shown at: a phone photo is
                                // stored on its side and turned by the browser.
                                list($image_width, $image_height) = pg_image_display_size(FILE_DIRECTORY_PATH . '/' . $item['image_name']);

                                // get scaled dimensions of the image
                                $thumbnail_dimensions = get_thumbnail_dimensions($image_width, $image_height, 100);
                                $thumbnail_size = ' width="' . $thumbnail_dimensions['width'] . '" height="' . $thumbnail_dimensions['height'] . '"';
                            }

                            // output image
                            $output_image = '<div class="image">' . $output_link_start . '<img class="image-primary" src="' . h(pg_product_picture_url($item['image_name'], PATH)) . '"' . $thumbnail_size . ' alt="" border="0" />' . $output_link_end . '</div>';
                            
                            // if edit mode is on then add the edit button to images in content
                            if ($editable == TRUE) {
                                $output_image = add_edit_button_for_images(str_replace(' ' , '_', $item['type']), $item['id'], $output_image, 'image_name');
                            }
                        }
                        
                        $output_short_description = '';
                        
                        // if there is a short description then output short description
                        if ($item['short_description'] != '') {
                            $output_short_description = '<div class="short_description search-title">' . $output_link_start . h($item['short_description']) . $output_link_end . '</div>';
                        }
                        
                        $output_price = '';
                        
                        // if this item is a product group, then get price range for all product groups and products in this product group
                        if ($item['type'] == 'product group') {
                            // this product group is appearing in search results, so we know it has a select display type
                            $item['display_type'] = 'select';
                            
                            $price_range = pg_price_range_shown(get_price_range($item['id'], $discounted_product_prices, $items_read['groups']));
                            
                            // if there are non-donation products in product group, then output price range
                            if ($price_range['non_donation_products_exist'] == true) {
                                // if the smallest price and largest price are the same, then just output a price without a range
                                if ($price_range['smallest_price'] == $price_range['largest_price']) {
                                    // if there is only one product and it is discounted, then prepare to show original price and discounted price
                                    if (($price_range['number_of_products'] == 1) && ($price_range['discounted_products_exist'] == TRUE)) {
                                        $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['original_price'], TRUE, $price_range['smallest_price'], 'html') . '</div>';
                                        
                                    // else there is more than one product or there are no discounted products, so prepare to just show original price
                                    } else {
                                        // if this product group has a select display type and there are discounted products in it, then prepare to output single price with discounted styling
                                        if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                            $output_price = '<div class="price search-description"><span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html') . '</span></div>';
                                            
                                        // else this product group does not have a select display type or there are no discounted products in it, so prepare to output single price without discounted styling
                                        } else {
                                            $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html') . '</div>';
                                        }
                                    }
                                    
                                // else the smallest price and largest price are not the same, so output price range
                                } else {
                                    // if this product group has a select display type and there are discounted products in it, then prepare to output price range with discounted styling
                                    if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                        $output_price = '<div class="price search-description"><span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html') . '</span></div>';
                                        
                                    // else this product group does not have a select display type or there are no discounted products in it, so prepare to output price without discounted styling
                                    } else {
                                        $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html') . '</div>';
                                    }
                                }
                            }

                            $output_price = pg_tax_note_range_box($output_price, $price_range, $item['display_type']);

                        // else this item is a product, so if product is not a donation, then output product's price
                        } elseif ($item['selection_type'] != 'donation') {
                            // assume that the product is not discounted, until we find out otherwise
                            $discounted = FALSE;
                            $discounted_price = '';

                            // if the product is discounted, then prepare to show that
                            if (isset($discounted_product_prices[$item['id']]) == TRUE) {
                                $discounted = TRUE;
                                $discounted_price = $discounted_product_prices[$item['id']];
                            }
                            
                            $output_price = '<div class="price search-description">' . pg_product_price_output($item['id'], $item['price'], $discounted, $discounted_price, 'html') . '</div>';
                            $output_price .= pg_price_reference_html(isset($reference_prices[$item['id']]) ? $reference_prices[$item['id']] : null);
                        }
                        
                        $output_catalog_items .=
                            '<div class="item data row_' . ($row_count % 2) . '" style="display: inline-block; text-align: center; width: 120px; margin-right: 2em; vertical-align: top;">
                                ' . $output_image . '
                                ' . $output_short_description . '
                                ' . $output_price . pg_preorder_note_html($item['preorder_label']) . '
                            </div>';
                        $row_count++;
                    }

                    $output_catalog_items .= '</div>';
                }

                $row_count = 1;

                foreach ($results as $result) {
                    $output_title = '';

                    if ($result['title'] != '') {
                        $output_title = '<a href="' . h(URL_SCHEME . HOSTNAME . PATH . $result['url']) . '">' . h($result['title']) . '</a>';
                    } else {
                        $output_title = '<a href="' . h(URL_SCHEME . HOSTNAME . PATH . $result['url']) . '">' . h(URL_SCHEME . HOSTNAME . PATH . $result['url']) . '</a>';
                    }

                    $output_description = '';

                    if ($result['description'] != '') {
                        $output_description = h($result['description']);
                    }

                    $output_url = '';

                    if ($result['url'] != '') {
                        $output_url = HOSTNAME . OUTPUT_PATH . h($result['url']);
                    }

                    $output_results .=
                        '<div class="data row_' . ($row_count % 2) .'" style="margin-bottom: 1em">
                            <div class="search-title">' . $output_title . '</div>
                            <div class="search-link">' . $output_url . '</div>
                            <div class="search-description">' . $output_description . '</div>
                        </div>';

                    $row_count++;
                }
            }

            $number_of_results = count($featured_items) + count($catalog_items) + count($results);

            // If there is at least one result, then output heading for that.
            if ($number_of_results > 0) {
                // If the number of results from the fulltext/boolean search is 100,
                // then that means the 100 result limit was enforced, so output message to express that.
                // The same when catalog items were left out.
                if ((count($results) == 100) || $catalog_limited) {
                    $output_heading = '<div class="search_results_heading" style="font-weight: bold; margin-bottom: 1.5em">' . pg_catalog_search_best_text($number_of_results, $query) . '</div>';

                // Otherwise the number of results from the fulltext/boolean search is less than 100,
                // so the results were not limited, so output message to express that.
                } else {
                    $plural_suffix = '';

                    if ($number_of_results > 1) {
                        $plural_suffix = 's';
                    }

                    $output_heading = '<div class="search_results_heading" style="font-weight: bold; margin-bottom: 1.5em">' . lang(array('string' => 'Found {var:1} result{suffix:1} for: {var:2}', 'vars' => array(pg_format_number($number_of_results, 0), h($query)), 'suffix' => array($plural_suffix))) . '</div>';
                }

            // Otherwise there are no results, so if there is a search query,
            // then output heading for that.
            } else if ($query != '') {
                $output_heading = '<div class="search_results_heading" style="font-weight: bold">' . lang(array('string' => 'No results were found for: {var:1}', 'vars' => h($query))) . '</div>';

            // Otherwise there are no results because there was no search query,
            // so output heading for that.
            } else {
                $output_heading = '<div class="search_results_heading" style="font-weight: bold">' . lang('Please enter keyword(s) or phrase to search.') . '</div>';
            }

            return pg_shop_html_with_texts(
                '<div class="software_search_results">
                    <div class="search_results_search">
                        <form class="mobile_align_left" action="" method="get" style="text-align: right; margin: 0em 0em 1em 0em">
                            ' . $output_hidden_fields . '
                            <span class="search">
                                <span class="simple">
                                    <input class="software_input_text mobile_fixed_width query" style="margin-bottom: 0 !important" type="text" name="' . $page_id . '_query" value="' . $site_search_value . '"
                                    onfocus="if ( this.value == \'Search\' ) { this.value = \'\';}" onblur="if ( this.value == \'\') { this.value = \'Search\';}" />
                                    <input type="submit" title="Search" value="" class="submit"/>
                                </span>
                            </span>
                        </form>
                    </div>
                    ' . $output_heading . '
                    ' . $output_featured_items . '
                    ' . $output_catalog_items . '
                    ' . $output_results . '
                </div>');

        // Otherwise search is set to simple in the site settings, so do that type of search.
        } else {

            $site_search_value = h($query);
            if ($site_search_value == '') {
                $site_search_value = 'Search';
            }
            
            $search_content =
                '<div class="search_results_search">
                    <form class="mobile_align_left" action="" method="get" style="text-align: right; margin: 0em 0em 1em 0em">
                        ' . $output_hidden_fields . '
                        <span class="search">
                            <span class="simple">
                                <input class="software_input_text mobile_fixed_width query" style="margin-bottom: 0 !important" type="text" name="' . $page_id . '_query" value="' . $site_search_value . '"
                                onfocus="if ( this.value == \'Search\' ) { this.value = \'\';}" onblur="if ( this.value == \'\') { this.value = \'Search\';}" />
                                <input type="submit" title="Search" value="" class="submit"/>
                            </span>
                        </span>
                    </form>
                </div>';
            
            // if there are more than 0 results
            if ((count($pages) > 0) || (count($featured_items) > 0) || (count($catalog_items) > 0)) {
                $number_of_results = count($pages) + count($featured_items) + count($catalog_items);

                if ($catalog_limited) {
                    $output_heading = pg_catalog_search_best_text($number_of_results, $query);
                } else {
                    $output_heading = lang(array('string' => 'Found {var:1} result(s) for &quot;{var:2}&quot;.', 'vars' => array(pg_format_number($number_of_results, 0), h($query))));
                }

                $search_content .= '<span class="search_results_heading" style="font-weight:bold; margin-bottom:1em">' . $output_heading . '</span><br /><br />';
                // If the keyword matching returned results, display them in separately.
                if (count($featured_items) > 0) {
                    $search_content .=
                        '<fieldset class="software_fieldset">
                            <legend class="software_legend">' . lang('Featured Search Results') . '</legend>
                            <div style="margin: 10px">';
                    
                    $row_count = 1;

                    // Loop through featured items in order to output them.
                    foreach ($featured_items as $item) {

                        $output_description = '';
                        
                        // if there is a description for page
                        if ($item['description']) {
                            $output_description = '<span class="search-description">' . h($item['description']) . '</span><br />';
                        }
                        
                        $search_content .=
                            '<div class="data row_' . ($row_count % 2) .'">' . '
                                <a href="' . h($item['url']) . '" class="search-title">' . h($item['title']) . '</a><br>
                                ' . $output_description . '<br>
                            </div>';

                        $row_count++;
                    }
                    
                    $search_content .=
                        '   </div>
                        </fieldset>';
                }
                
                // if the amount of catalog items is greater than 0, then output items
                if (count($catalog_items) > 0) {
                    // get prices for products that have been discounted by offers, so we can show the discounted price
                    $discounted_product_prices = get_discounted_product_prices();

                    // The price before the discount of every product listed,
                    // read for the whole list at once, as the Catalog page does.
                    $reference_prices = pg_price_reference_catalog_items($catalog_items, $discounted_product_prices);

                    // Their addresses and price ranges, and the name of the
                    // page they open on, read once for the list.
                    $items_read = pg_catalog_items_read($catalog_items);
                    $catalog_detail_page_name = $catalog_detail_page_id ? get_page_name($catalog_detail_page_id) : '';
                    
                    $output_catalog_items = '';
                    $row_count = 1;

                    // loop through all catalog items in order to prepare output
                    foreach ($catalog_items as $item) {
                        $output_link_start = '';
                        $output_link_end = '';
                        
                        // if there is a catalog detail page selected, then output link to catalog detail page
                        if ($catalog_detail_page_id != 0) {
                            $output_link_start = '<a href="' . OUTPUT_PATH . h(encode_url_path($catalog_detail_page_name)) . '/' . h(encode_url_path(pg_catalog_items_address($items_read, $item))) . '?previous_url_id=' . urlencode(generate_url_id()) . '">';
                            $output_link_end = '</a>';
                        }
                        
                        $output_image = '';
                        
                        // if there is an image name then prepare and output image
                        if ($item['image_name'] != '') {
                            // The size of a picture on another site is not known:
                            // the width alone, the browser works out the height.
                            if (pg_product_picture_outside($item['image_name']) !== '') {
                                $thumbnail_size = ' width="100"';
                            } else {
                                // The size the picture is shown at: a phone photo is
                                // stored on its side and turned by the browser.
                                list($image_width, $image_height) = pg_image_display_size(FILE_DIRECTORY_PATH . '/' . $item['image_name']);

                                // get scaled dimensions of the image
                                $thumbnail_dimensions = get_thumbnail_dimensions($image_width, $image_height, 100);
                                $thumbnail_size = ' width="' . $thumbnail_dimensions['width'] . '" height="' . $thumbnail_dimensions['height'] . '"';
                            }

                            // output image
                            $output_image = '<div class="image">' . $output_link_start . '<img class="image-primary" src="' . h(pg_product_picture_url($item['image_name'], PATH)) . '"' . $thumbnail_size . ' alt="" border="0" />' . $output_link_end . '</div>';
                            
                            // if edit mode is on then add the edit button to images in content
                            if ($editable == TRUE) {
                                $output_image = add_edit_button_for_images(str_replace(' ' , '_', $item['type']), $item['id'], $output_image, 'image_name');
                            }
                        }
                        
                        $output_short_description = '';
                        
                        // if there is a short description then output short description
                        if ($item['short_description'] != '') {
                            $output_short_description = '<div class="short_description search-title">' . $output_link_start . h($item['short_description']) . $output_link_end . '</div>';
                        }
                        
                        $output_price = '';
                        
                        // if this item is a product group, then get price range for all product groups and products in this product group
                        if ($item['type'] == 'product group') {
                            // this product group is appearing in search results, so we know it has a select display type
                            $item['display_type'] = 'select';
                            
                            $price_range = pg_price_range_shown(get_price_range($item['id'], $discounted_product_prices, $items_read['groups']));
                            
                            // if there are non-donation products in product group, then output price range
                            if ($price_range['non_donation_products_exist'] == true) {
                                // if the smallest price and largest price are the same, then just output a price without a range
                                if ($price_range['smallest_price'] == $price_range['largest_price']) {
                                    // if there is only one product and it is discounted, then prepare to show original price and discounted price
                                    if (($price_range['number_of_products'] == 1) && ($price_range['discounted_products_exist'] == TRUE)) {
                                        $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['original_price'], TRUE, $price_range['smallest_price'], 'html') . '</div>';
                                        
                                    // else there is more than one product or there are no discounted products, so prepare to just show original price
                                    } else {
                                        // if this product group has a select display type and there are discounted products in it, then prepare to output single price with discounted styling
                                        if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                            $output_price = '<div class="price search-description"><span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html') . '</span></div>';
                                            
                                        // else this product group does not have a select display type or there are no discounted products in it, so prepare to output single price without discounted styling
                                        } else {
                                            $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html') . '</div>';
                                        }
                                    }
                                    
                                // else the smallest price and largest price are not the same, so output price range
                                } else {
                                    // if this product group has a select display type and there are discounted products in it, then prepare to output price range with discounted styling
                                    if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                        $output_price = '<div class="price search-description"><span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html') . '</span></div>';
                                        
                                    // else this product group does not have a select display type or there are no discounted products in it, so prepare to output price without discounted styling
                                    } else {
                                        $output_price = '<div class="price search-description">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html') . '</div>';
                                    }
                                }
                            }

                            $output_price = pg_tax_note_range_box($output_price, $price_range, $item['display_type']);

                        // else this item is a product, so if product is not a donation, then output product's price
                        } elseif ($item['selection_type'] != 'donation') {
                            // assume that the product is not discounted, until we find out otherwise
                            $discounted = FALSE;
                            $discounted_price = '';

                            // if the product is discounted, then prepare to show that
                            if (isset($discounted_product_prices[$item['id']]) == TRUE) {
                                $discounted = TRUE;
                                $discounted_price = $discounted_product_prices[$item['id']];
                            }
                            
                            $output_price = '<div class="price search-description">' . pg_product_price_output($item['id'], $item['price'], $discounted, $discounted_price, 'html') . '</div>';
                            $output_price .= pg_price_reference_html(isset($reference_prices[$item['id']]) ? $reference_prices[$item['id']] : null);
                        }
                        
                        $output_catalog_items .=
                            '<div class="item data row_' . ($row_count % 2) . '" style="display: inline-block; text-align: center; width: 120px; margin-right: 2em; vertical-align: top;">
                                ' . $output_image . '
                                ' . $output_short_description . '
                                ' . $output_price . pg_preorder_note_html($item['preorder_label']) . '
                            </div>';
                        $row_count++;
                    }
                    
                    // output items
                    $search_content .= '<div class="software_catalog_search_results">' . $output_catalog_items . '</div>';
                    
                }
                
                // If there were still more results returned from the search that did not have a matching keyword, return them now.
                if (count($pages) > 0) {
                    $row_count = 1;

                    foreach ($pages as $key => $value) {
                        // if there is a title, then prepare link with title
                        if ($pages_info[$key]['title']) {
                            $output_link = '<a href="' . OUTPUT_PATH . h($pages_info[$key]['name']) . '" class="search-title">' . h($pages_info[$key]['title']) . '</a>';
                            
                        // else there is not a title, so prepare URL link
                        } else {
                            $output_link = '<a href="' . OUTPUT_PATH . h($pages_info[$key]['name']) . '" class="search-title">' . HOSTNAME_SETTING . OUTPUT_PATH . h($pages_info[$key]['name']) . '</a>';
                        }

                        $output_meta_description = '';
                        
                        // if there is a meta description for page
                        if ($pages_info[$key]['meta_description']) {
                            $output_meta_description = '<span class="search-description">' . h($pages_info[$key]['meta_description']) . '</span><br />';
                        }
                        
                        $search_content .=
                            '<div class="data row_' . ($row_count % 2) .'">'
                                . $output_link . '<br />
                                ' . $output_meta_description . '<br />
                            </div>';
                            
                        $row_count++;
                    }
                }
                
            // otherwise there were 0 results
            } else {
                if ($query != '') {
                    $search_content .= '<span class="search_results_heading" style="font-weight:bold">' . lang(array('string' => 'No results were found for &quot;{var:1}&quot;.', 'vars' => h($query))) . '</span><br /><br />';
                } else {
                    $search_content .= '<span class="search_results_heading" style="font-weight:bold">' . h(lang('Please enter a keyword or phrase to search.')) . '</span>';
                }
            }

            return pg_shop_html_with_texts(
                '<div class="software_search_results">
                    ' . $search_content . '
                </div>');

        }

    // Otherwise the layout is custom.
    } else {

        $form->add_fields_to_session();

        // A query sent as an array (?<id>_query[]=x) counts as no query above,
        // so the search field shows none either: h() refused it with an error page.
        if (is_array($form->get($page_id . '_query'))) {
            $form->set($page_id . '_query', '');
        }

        $attributes = 'action="" method="get"';
        
        $system = $output_hidden_fields;

        $limited = false;

        $number_of_results = 0;

        // If the visitor has entered a search query, then get results.
        if ($query != '') {

            // If this was an advanced search that was limited, or if catalog
            // items were left out, then store that, so that we can show a
            // specific message concerning that.
            if (((SEARCH_TYPE == 'advanced') and (count($results) == 100)) or $catalog_limited) {
                $limited = true;
            }

            if ($catalog_items) {

                if ($catalog_detail_page_id) {
                    $url = PATH . encode_url_path(get_page_name($catalog_detail_page_id)) . '/';
                    $query_string = '?previous_url_id=' . urlencode(generate_url_id());
                }

                // Get prices for products that have been discounted by offers,
                // so we can show the discounted price.
                $discounted_product_prices = get_discounted_product_prices();

                // Their addresses and price ranges, read together.
                $items_read = pg_catalog_items_read($catalog_items);

                // Loop through the catalog items in order to prepare more info.
                foreach ($catalog_items as $key => $item) {
                    $item['url'] = '';

                    if ($catalog_detail_page_id) {
                        $item['url'] = $url . encode_url_path(pg_catalog_items_address($items_read, $item)) . $query_string;
                    }

                    $item['image_url'] = '';

                    if ($item['image_name'] != '') {
                        $item['image_url'] = pg_product_picture_url($item['image_name'], PATH);
                    }

                    $output_price = '';
                    
                    // if this item is a product group, then get price range for all product groups and products in this product group
                    if ($item['type'] == 'product group') {
                        // this product group is appearing in search results, so we know it has a select display type
                        $item['display_type'] = 'select';
                        
                        $price_range = get_price_range($item['id'], $discounted_product_prices, $items_read['groups']);

                        $item['price_range'] = $price_range;
                        $price_range = pg_price_range_shown($price_range);
                        
                        // if there are non-donation products in product group, then output price range
                        if ($price_range['non_donation_products_exist'] == true) {
                            // if the smallest price and largest price are the same, then just output a price without a range
                            if ($price_range['smallest_price'] == $price_range['largest_price']) {
                                // if there is only one product and it is discounted, then prepare to show original price and discounted price
                                if (($price_range['number_of_products'] == 1) && ($price_range['discounted_products_exist'] == TRUE)) {
                                    $output_price = pg_shown_price_output($price_range['original_price'], TRUE, $price_range['smallest_price'], 'html');
                                    
                                // else there is more than one product or there are no discounted products, so prepare to just show original price
                                } else {
                                    // if this product group has a select display type and there are discounted products in it, then prepare to output single price with discounted styling
                                    if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                        $output_price = '<span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html') . '</span>';
                                        
                                    // else this product group does not have a select display type or there are no discounted products in it, so prepare to output single price without discounted styling
                                    } else {
                                        $output_price = pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html');
                                    }
                                }
                                
                            // else the smallest price and largest price are not the same, so output price range
                            } else {
                                // if this product group has a select display type and there are discounted products in it, then prepare to output price range with discounted styling
                                if (($item['display_type'] == 'select') && ($price_range['discounted_products_exist'] == TRUE)) {
                                    $output_price = '<span class="software_discounted_price">' . pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html') . '</span>';
                                    
                                // else this product group does not have a select display type or there are no discounted products in it, so prepare to output price without discounted styling
                                } else {
                                    $output_price = pg_shown_price_output($price_range['smallest_price'], FALSE, $discounted_price = '', 'html', $show_code = FALSE) . ' - ' . pg_shown_price_output($price_range['largest_price'], FALSE, $discounted_price = '', 'html');
                                }
                            }
                        }

                        $output_price .= pg_unit_price_range_html($price_range, $item['display_type']) . pg_tax_note_range_html($price_range);

                    // else this item is a product, so if product is not a donation, then output product's price
                    } elseif ($item['selection_type'] != 'donation') {
                        // assume that the product is not discounted, until we find out otherwise
                        $discounted = FALSE;
                        $discounted_price = '';

                        // if the product is discounted, then prepare to show that
                        if (isset($discounted_product_prices[$item['id']]) == TRUE) {
                            $discounted = TRUE;
                            $discounted_price = $discounted_product_prices[$item['id']];
                        }
                        
                        $output_price = pg_product_price_output($item['id'], $item['price'], $discounted, $discounted_price, 'html');
                    }

                    $item['price_info'] = $output_price;

                    // Product group rows carry no price column, and only product
                    // groups get a price range above.
                    $item['price'] = isset($item['price']) ? $item['price'] / 100 : 0;

                    if (!empty($item['price_range'])) {
                        $item['price_range']['smallest_price'] = $item['price_range']['smallest_price'] / 100;
                        $item['price_range']['largest_price'] = $item['price_range']['largest_price'] / 100;
                        $item['price_range']['original_price'] = $item['price_range']['original_price'] / 100;
                    }

                    $catalog_items[$key] = $item;
                }

            }

            // If the search type is simple, then prepare page info.
            if (SEARCH_TYPE == 'simple') {
                foreach ($pages as $this_page_id => $value) {
                    $page = $pages_info[$this_page_id];

                    $result = array();

                    if ($page['title']) {
                        $result['title'] = $page['title'];
                    } else {
                        $result['title'] = $page['name'];
                    }

                    $result['url'] = PATH . encode_url_path($page['name']);
                    $result['full_url'] = HOSTNAME_SETTING . $result['url'];
                    $result['description'] = $page['meta_description'];

                    $results[] = $result;
                }

            // Otherwise the search type is advanced, so prepare data for that.
            } else {
                foreach ($results as $key => $result) {
                    $result['url'] = PATH . $result['url'];
                    $result['full_url'] = HOSTNAME_SETTING . $result['url'];

                    if (!$result['title']) {
                        $result['title'] = $result['full_url'];
                    }

                    $results[$key] = $result;
                }
            }

            $number_of_results =
                count($featured_items) + count($catalog_items) + count($results);
        }

        $content = render_layout(array(
            'page_id' => $page_id,
            'messages' => $form->get_messages(),
            'form' => $form,
            'attributes' => $attributes,
            'system' => $system,
            'query' => $query,
            'limited' => $limited,
            'number_of_results' => $number_of_results,
            'featured_items' => $featured_items,
            'catalog_items' => $catalog_items,
            'results' => $results));

        $content = $form->prepare($content);

        $form->remove();

        return
            '<div class="software_search_results">
                ' . $content . '
            </div>';

    }
}

/**
 * How many times each page says the searched words, without regard to letter
 * case: in its page regions, and in the design of a visual designer page with
 * the shared components it places, a converted common region among them. The
 * pages are read a number at a time, never one by one, and never all at once:
 * a design can be some hundred kilobytes.
 *
 * @param array  $pages page id => array(style: its own style or 0, folder)
 * @param string $query
 * @return array page id => matches, in the order given, without those of none
 */
function pg_search_simple_matches(array $pages, $query)
{
    $matches = array_fill_keys(array_keys($pages), 0);
    $words = mb_strtolower($query);

    $by_collection = array();

    foreach (pg_search_page_collections($pages) as $page_id => $collection) {
        $by_collection[$collection][] = (int) $page_id;
    }

    foreach ($by_collection as $collection => $page_ids) {
        foreach (array_chunk($page_ids, 100) as $ids) {
            // A page whose content moved into its designer tree no longer
            // reads its rows.
            $result = db_q("SELECT pregion_page, pregion_content FROM pregion
                WHERE (pregion_page IN (" . implode(',', $ids) . ")) AND (collection = ?)
                  AND " . pg_page_region_read_sql(), array((string) $collection)) or output_error('Query failed');

            while ($row = mysqli_fetch_assoc($result)) {
                $matches[$row['pregion_page']] += mb_substr_count(mb_strtolower($row['pregion_content']), $words);
            }
        }
    }

    foreach (array_chunk(array_map('intval', array_keys($pages)), 25) as $ids) {
        $result = db_q("SELECT page.page_id, " . pg_page_tree_sql_expr() . " AS tree
            FROM page
            INNER JOIN style ON page.page_style = style.style_id
            WHERE page.page_id IN (" . implode(',', $ids) . ")") or output_error('Query failed');

        while ($row = mysqli_fetch_assoc($result)) {
            if ((string) $row['tree'] !== '') {
                $matches[$row['page_id']] += mb_substr_count(
                    mb_strtolower(pg_tree_search_plain_text(json_decode($row['tree'], true), pg_tree_search_components())),
                    $words);
            }
        }
    }

    return array_filter($matches);
}
