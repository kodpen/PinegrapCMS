<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's link into the designer on a record: a record page's "Edit
 * record" opens the Page Design Studio on that page with the record chosen
 * in "Preview as" and "Edit content here" on; "Open the record" (the
 * record's own screen) stays beside it.
 *
 * The site side builds the address (edit_system_style.php?id=&page=&record=
 * and the way back) for a page of a visual design the person may edit in
 * the designer. The designer side reads ?record= once the editor opens on
 * that page and answers the record to open, only when the page shows one
 * record of its collection, the collection is outside the Recycle Bin and
 * the person may edit the record on its own screen (pg_rec_edit_may());
 * the editor then does what a row of the Pages
 * window's "Content" tab does.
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
 * The designer's address on a record: the design, its page, the record
 * and the page to come back to. '' when one of the ids is missing. Pure.
 *
 * @param string $base     the panel's directory, ending in a slash
 * @param int    $style_id the page's visual design
 * @param int    $page_id
 * @param int    $record_id the forms row
 * @param string $back     the site address to return to, '' for none
 * @return string unescaped
 */
function pg_rec_site_designer_url($base, $style_id, $page_id, $record_id, $back)
{
    $style_id = (int) $style_id;
    $page_id = (int) $page_id;
    $record_id = (int) $record_id;

    if (($style_id <= 0) || ($page_id <= 0) || ($record_id <= 0)) {
        return '';
    }

    return (string) $base . 'edit_system_style.php?id=' . $style_id . '&page=' . $page_id . '&record=' . $record_id
        . (((string) $back !== '') ? '&send_to=' . urlencode((string) $back) : '');
}

/**
 * Whether the site prints the designer link: the page is a page of a
 * visual design and the person may change it in the designer. Pure.
 *
 * @param bool   $designed the page is drawn by a visual design
 * @param int    $style_id
 * @param string $access   pg_designer_page_access()
 * @return bool
 */
function pg_rec_site_link_shown($designed, $style_id, $access)
{
    return $designed && ((int) $style_id > 0) && ($access === 'edit');
}

/**
 * The designer link of a record shown on a site page, '' when the site
 * prints none (pg_rec_site_link_shown()). Read once per page and person.
 *
 * @param array  $user     validate_user()
 * @param int    $page_id  the page drawn
 * @param int    $record_id
 * @param string $back     the site address to return to
 * @return string unescaped
 */
function pg_rec_site_designer_link($user, $page_id, $record_id, $back)
{
    static $pages = array();
    $page_id = (int) $page_id;

    if (($page_id <= 0) || ((int) $record_id <= 0) || !is_array($user)) {
        return '';
    }

    if (!isset($pages[$page_id])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
        $row = db_item(
            "SELECT page_id, page_folder, page_style FROM page
            WHERE page_id = '" . $page_id . "' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql('page.page_folder') . "
            LIMIT 1");
        $pages[$page_id] = is_array($row)
            && pg_rec_site_link_shown(true, (int) $row['page_style'], pg_designer_page_access($row, $user))
            ? (int) $row['page_style'] : 0;
    }

    return pg_rec_site_designer_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/', $pages[$page_id], $page_id, $record_id, $back);
}

/**
 * The ?record= value: a positive whole number, else 0. Pure.
 *
 * @param mixed $value
 * @return int
 */
function pg_rec_site_record_param($value)
{
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/', (string) $value)) {
        return 0;
    }

    return (int) $value;
}

/**
 * The record the designer opens on its page: the first widget of the page
 * that shows one record of the record's collection, for who may edit the
 * record on its own screen. null when there is none, and for a collection
 * in the Recycle Bin, whose items the editor reads as missing
 * (pg_rec_edit_item()). Pure.
 *
 * @param int           $page_id the page the editor opens
 * @param array         $widgets the page's widgets (pg_sw_page_widgets())
 * @param array|null    $record  id, form_page_id, title, reference_code, binned
 * @param callable      $may     function (): bool, pg_rec_edit_may() of the record's form
 * @return array|null page_id, sid, id, title
 */
function pg_rec_site_open_record($page_id, $widgets, $record, $may)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !is_array($record) || ((int) ($record['id'] ?? 0) <= 0) || !empty($record['binned'])) {
        return null;
    }

    $views = pg_rec_content_record_pages(array(array('page_id' => $page_id, 'widgets' => $widgets)));
    $form = (int) ($record['form_page_id'] ?? 0);

    if (!isset($views[$form]) || !$may()) {
        return null;
    }

    $row = pg_rec_content_row_out($record);

    return array('page_id' => $page_id, 'sid' => $views[$form]['sid'], 'id' => $row['id'], 'title' => $row['title']);
}

/**
 * The editor's openRecord setting: the record ?record= names, opened on
 * the active page (pg_rec_site_open_record()). null for none.
 *
 * @param array $user    validate_user()
 * @param int   $page_id the active page
 * @param mixed $param   $_GET['record']
 * @return array|null
 */
function pg_rec_site_open_record_read($user, $page_id, $param)
{
    $record_id = pg_rec_site_record_param($param);

    if (($record_id <= 0) || ((int) $page_id <= 0) || !pg_coll_ready()) {
        return null;
    }

    $record = db_item(
        "SELECT forms.id, forms.page_id AS form_page_id, forms.reference_code, page.page_folder AS folder_id
        FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id AND custom_form_pages.collection = '1'
        INNER JOIN page ON page.page_id = forms.page_id
        WHERE forms.id = '" . $record_id . "'
        LIMIT 1");

    if (!is_array($record)) {
        return null;
    }

    $record['binned'] = pg_folder_binned((int) $record['folder_id']);
    $record['title'] = (string) db_value(
        "SELECT form_data.data FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . $record_id . "' AND form_fields.rss_field = 'title'
        ORDER BY form_fields.sort_order ASC, form_fields.id ASC, form_data.id ASC
        LIMIT 1");

    return pg_rec_site_open_record((int) $page_id, pg_sw_page_widgets((int) $page_id), $record, function () use ($user, $record) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

        return pg_rec_edit_may($user, pg_page_edit_access((int) $record['form_page_id'], (int) $record['folder_id']) === true);
    });
}

/**
 * Whether the designer can open a record (pg_rec_site_open_record_read()):
 * an item of a collection outside the Recycle Bin. A submission of a plain
 * form (a request, an application) is not opened there. Pure.
 *
 * @param array|null $form   the record's custom_form_pages row: collection
 * @param bool       $binned the form's page is in the Recycle Bin
 * @return bool
 */
function pg_rec_site_record_opens($form, $binned)
{
    return is_array($form) && ((string) ($form['collection'] ?? '') === '1') && !$binned;
}

/**
 * pg_rec_site_record_opens() of a stored record. Each form is read once.
 *
 * @param int $record_id the forms row
 * @return bool
 */
function pg_rec_site_record_opens_read($record_id)
{
    static $forms = array();

    if (((int) $record_id <= 0) || !pg_coll_ready()) {
        return false;
    }

    $form_page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $record_id . "' LIMIT 1");

    if (!isset($forms[$form_page_id])) {
        $form = db_item(
            "SELECT custom_form_pages.collection, page.page_folder AS folder_id
            FROM custom_form_pages
            INNER JOIN page ON page.page_id = custom_form_pages.page_id
            WHERE custom_form_pages.page_id = '" . $form_page_id . "'
            LIMIT 1");
        $forms[$form_page_id] = is_array($form)
            && pg_rec_site_record_opens($form, pg_folder_binned((int) $form['folder_id']));
    }

    return $forms[$form_page_id];
}

/**
 * The designer link of a record drawn on the page a visitor's request
 * shows (pg_rendered_page()), for the signed-in person: the record page's
 * "Edit record" in the "not live" strip and on its edit chip. '' in the
 * designer's own Preview, which registers no page, for anyone the designer
 * does not let change the page, and for a record the designer does not open
 * (pg_rec_site_record_opens()): its link is the panel's screen.
 *
 * @param int $record_id the forms row
 * @return string unescaped
 */
function pg_rec_site_record_link($record_id)
{
    $page_id = function_exists('pg_rendered_page') ? (int) pg_rendered_page() : 0;

    if (($page_id <= 0) || !defined('USER_LOGGED_IN') || (USER_LOGGED_IN !== true) || !defined('USER_ID') || ((int) USER_ID <= 0)) {
        return '';
    }

    if (!pg_rec_site_record_opens_read($record_id)) {
        return '';
    }

    $user = array('id' => (int) USER_ID, 'role' => defined('USER_ROLE') ? (int) USER_ROLE : 3);
    $back = function_exists('get_request_uri') ? (string) get_request_uri() : '';

    return pg_rec_site_designer_link($user, $page_id, $record_id, $back);
}

/**
 * The link of a record's "Edit record" placed by a design (^^__edit_url^^):
 * the designer on the page and record where the person may change the page
 * there, else the panel's Edit Submitted Form screen, as the record's own
 * pencil chip. Pure.
 *
 * @param string $designer_url pg_rec_site_record_link(), '' for none
 * @param string $panel_url    the panel's edit screen, '' for none
 * @return string unescaped
 */
function pg_rec_site_edit_url($designer_url, $panel_url)
{
    $designer_url = (string) $designer_url;

    return ($designer_url !== '') ? $designer_url : (string) $panel_url;
}
