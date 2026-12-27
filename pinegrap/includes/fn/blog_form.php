<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which custom form is the site's blog: the form a post is a record of.
 * The dashboard's "Write a post" shortcut opens the Add Submitted Form screen
 * with this form already chosen, and is left out where there is none.
 *
 * First the form page a design template's installation recorded from its
 * page key blog_new (config_text blog_form_page_id), while that page is still
 * a custom form outside the recycle bin; else the custom form named BLOG,
 * the starters' blog (the rule pg_cf_seed_sample_records() uses); else none.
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
 * The config_text name holding the page id a design template's installation
 * recorded for its blog form.
 *
 * @return string
 */
function pg_blog_form_config_name()
{
    return 'blog_form_page_id';
}

/**
 * The design template's page key whose form is the blog.
 *
 * @return string
 */
function pg_blog_form_template_key()
{
    return 'blog_new';
}

/**
 * The page id to record from a design template's installed pages (key =>
 * page id), 0 when the template has no blog form page. Pure.
 *
 * @param array $pages key => page id, as pg_design_template_install() returns
 * @return int
 */
function pg_blog_form_template_page_id($pages)
{
    $key = pg_blog_form_template_key();

    return (is_array($pages) && isset($pages[$key])) ? max(0, (int) $pages[$key]) : 0;
}

/**
 * A template page's form settings as the editor's Choose a Template hands
 * them out: the blog form page's carry the mark blog_form, which the form
 * save that creates the form records (pg_blog_form_record_settings()), since
 * a design published from the editor never passes the template's page keys
 * to the server. Pure.
 *
 * @param string     $page_key the template's page key
 * @param array|null $form     the page's form settings, null for none
 * @return array|null
 */
function pg_blog_form_template_form_settings($page_key, $form)
{
    if (!is_array($form) || ((string) $page_key !== pg_blog_form_template_key())) {
        return $form;
    }
    $form['blog_form'] = 1;

    return $form;
}

/**
 * Do these form settings carry the blog form mark? Pure.
 *
 * @param mixed $settings
 * @return bool
 */
function pg_blog_form_settings_marked($settings)
{
    return is_array($settings) && !empty($settings['blog_form']);
}

/**
 * Record the form a save has just created as the site's blog form when its
 * settings carry the mark.
 *
 * @param int   $page_id
 * @param array $settings
 * @return void
 */
function pg_blog_form_record_settings($page_id, $settings)
{
    if (((int) $page_id > 0) && pg_blog_form_settings_marked($settings)) {
        pg_config_text_save(pg_blog_form_config_name(), (string) (int) $page_id);
    }
}

/**
 * The blog form among the candidates: the recorded template form when it is
 * still a form, else the form named BLOG, else none. Pure.
 *
 * @param array|null $recorded the recorded page's row (page_id, folder_id) when it is still a live custom form
 * @param array|null $named    the first live custom form named BLOG (page_id, folder_id)
 * @return array array('page_id' => int, 'folder_id' => int), page_id 0 for none
 */
function pg_blog_form_choose($recorded, $named)
{
    foreach (array($recorded, $named) as $row) {
        if (is_array($row) && isset($row['page_id']) && ((int) $row['page_id'] > 0)) {
            return array(
                'page_id'   => (int) $row['page_id'],
                'folder_id' => isset($row['folder_id']) ? (int) $row['folder_id'] : 0,
            );
        }
    }

    return array('page_id' => 0, 'folder_id' => 0);
}

/**
 * Record the blog form of a design template just installed; a template
 * without one leaves the record as it was.
 *
 * @param array $pages key => page id, as pg_design_template_install() returns
 * @return void
 */
function pg_blog_form_record_template($pages)
{
    $page_id = pg_blog_form_template_page_id($pages);

    if ($page_id > 0) {
        pg_config_text_save(pg_blog_form_config_name(), (string) $page_id);
    }
}

/**
 * The site's blog form, read once per request.
 *
 * @return array array('page_id' => int, 'folder_id' => int), page_id 0 for none
 */
function pg_blog_form()
{
    static $found = null;

    if ($found !== null) {
        return $found;
    }

    // No connection (the unit tests): no blog form.
    if (!class_exists('db') || !isset(db::$con) || !db::$con) {
        return pg_blog_form_choose(null, null);
    }

    $live = pg_form_page_sql('page');
    $binned = array_map('intval', (array) pg_recycle_bin_folder_ids());
    $not_binned = $binned ? ' AND page.page_folder NOT IN (' . implode(',', $binned) . ')' : '';

    $recorded = null;
    $recorded_id = (int) pg_config_text(pg_blog_form_config_name());

    if ($recorded_id > 0) {
        $row = db_item(
            "SELECT page.page_id, page.page_folder AS folder_id
            FROM page
            WHERE page.page_id = '" . $recorded_id . "' AND " . $live . $not_binned);
        $recorded = is_array($row) ? $row : null;
    }

    $named = db_item(
        "SELECT page.page_id, page.page_folder AS folder_id
        FROM custom_form_pages
        INNER JOIN page ON page.page_id = custom_form_pages.page_id
        WHERE UPPER(custom_form_pages.form_name) = 'BLOG' AND " . $live . $not_binned . "
        ORDER BY page.page_id ASC
        LIMIT 1");

    $found = pg_blog_form_choose($recorded, is_array($named) ? $named : null);

    return $found;
}

/**
 * The site's blog form page id, 0 for none.
 *
 * @return int
 */
function pg_blog_form_page_id()
{
    $form = pg_blog_form();

    return $form['page_id'];
}

/**
 * May the person open the blog form on the Add Submitted Form screen? The
 * screen's own gate: a staff role or the Forms right, and edit access to the
 * form's folder.
 *
 * @param array $user
 * @return bool
 */
function pg_blog_form_allowed($user)
{
    $form = pg_blog_form();

    if ($form['page_id'] <= 0) {
        return false;
    }

    if (((int) $user['role'] >= 3) && empty($user['manage_forms'])) {
        return false;
    }

    return (bool) pg_page_person_edit_access($form['page_id'], $form['folder_id'], (int) $user['id'], (int) $user['role']);
}

/**
 * The heading of the Add Submitted Form screen once a form is chosen: the
 * form's name and "New". Plain text, escaped by the caller.
 *
 * @param string $form_name
 * @return string
 */
function pg_add_submitted_form_heading($form_name)
{
    return lang(array('string' => '{var:1}: New', 'vars' => array((string) $form_name)));
}
