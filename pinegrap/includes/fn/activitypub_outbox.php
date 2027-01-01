<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ActivityPub publishing: what the site publishes goes to its followers as
 * Create, Update and Delete activities through the ap_outbox queue.
 *
 * What is published: the records of the forms and the pages of the folders
 * chosen in ap_settings.publish (forms: custom form page ids, folders:
 * folder ids). A page counts while it is a standard page in a chosen
 * folder that is public, not the drafts and not in the recycle bin; a
 * record while it is complete and has an address on a public record page
 * that shows it (the record view open to everyone, its filters passed,
 * none comparing a field with the viewer). Anything else is never sent.
 *
 * How it is found: the general job sweeps (pg_ap_outbox_sweep()). It
 * compares what is published now, with each object's last change, against
 * the activities already logged, and queues the difference: Create for a
 * new object, Update for a changed one, Delete for one gone. Every path that
 * changes a page or a record (the panel, the designer, the API, a scheduled
 * move, the recycle bin) is covered, since none of them has to tell the
 * outbox. pg_announce() of a page or form event makes the next tick sweep;
 * otherwise a sweep runs every PG_AP_SWEEP_EVERY seconds. The first sweep
 * after the feature is switched on logs what is already published without
 * sending it, so followers do not receive the whole archive.
 *
 * What a record is dated (pg_ap_record_date()): a follower's server shows a
 * post in timelines only while its date is a few hours old, so one that
 * opened by itself long after it was sent carries the moment it came on.
 * Each sweep leaves what the next one needs to tell such a record from an
 * imported one or a newly chosen form's (pg_ap_opened_records()).
 *
 * The queue: one log row per activity (inbox '', state sent) that keeps the
 * activity for the outbox collection and the sweep, and one row per
 * follower inbox, a shared inbox once for all its followers. Delivery
 * (pg_ap_deliver()) signs and posts; a failure is retried on the mail
 * queue's ladder (pg_ap_backoff()); a refusal that will not change (4xx but
 * 408 and 429) fails at once.
 *
 * Loaded on demand (job.php, activitypub.php, pg_announce(), the tests).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_in_text.php');

// Seconds between two sweeps when nothing announced a change.
if (!defined('PG_AP_SWEEP_EVERY')) {
    define('PG_AP_SWEEP_EVERY', 900);
}

// Activities one sweep queues; the rest wait for the next sweep, so a bulk
// import reaches followers a few at a time.
if (!defined('PG_AP_SWEEP_LIMIT')) {
    define('PG_AP_SWEEP_LIMIT', 20);
}

// Days a delivery row is kept once it was sent or given up.
if (!defined('PG_AP_DELIVERY_KEEP_DAYS')) {
    define('PG_AP_DELIVERY_KEEP_DAYS', 30);
}

// Attempts of one delivery before it is given up, as the mail queue's: the
// first at once, then after 1, 5 and 30 minutes and 2 and 6 hours, eight and
// a half hours in all. Settings and the API reference say the same.
define('PG_AP_MAX_ATTEMPTS', 6);

define('PG_AP_PUBLIC', 'https://www.w3.org/ns/activitystreams#Public');

/**
 * The first address of a published object: under the actor, by kind and id,
 * so it stays the same when the page or the record is renamed. One put back
 * after a Delete goes out under a later one (pg_ap_live_addresses()).
 *
 * @param array  $site pg_ap_site()
 * @param string $kind 'p' page, 'r' record
 * @param int    $id
 * @return string
 */
function pg_ap_object_id($site, $kind, $id)
{
    $urls = pg_ap_urls($site);

    return $urls['id'] . '/' . $kind . '/' . (int) $id;
}

/**
 * An ISO 8601 time in UTC.
 *
 * @param int $time
 * @return string
 */
function pg_ap_time($time)
{
    return gmdate('Y-m-d\TH:i:s\Z', (int) $time);
}

/**
 * Rich text as it goes out: sanitized as the record's page prints it, every
 * site address made absolute (a follower's server reads it far from the
 * site).
 *
 * @param string $html
 * @param array  $site    pg_ap_site()
 * @param string $profile pg_record_rich_text_profile()
 * @return string
 */
function pg_ap_content_html($html, $site, $profile = 'visitor')
{
    $html = (string) $html;

    if (trim($html) === '') {
        return '';
    }

    if (function_exists('pg_sanitize_rich_text')) {
        $html = pg_sanitize_rich_text($html, $profile);
    }

    $parts = parse_url($site['base']);
    $origin = (isset($parts['scheme']) ? $parts['scheme'] : 'https') . '://' . (isset($parts['host']) ? $parts['host'] : $site['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');

    // A root-relative address takes the origin; one relative to the page
    // (no scheme, no slash, no fragment or query alone) takes the base.
    $html = preg_replace('#(\s(?:href|src)=")/(?!/)#i', '$1' . $origin . '/', $html);

    return preg_replace('#(\s(?:href|src)=")(?![a-z][a-z0-9+.\-]*:|/|\#|\?)#i', '$1' . $site['base'], $html);
}

/**
 * A description without the e-mail addresses in it, as the feeds print it
 * (pg_html_without_email()). One that held nothing else comes back empty,
 * as if it had not been filled in: a lone ellipsis tells a reader nothing.
 *
 * @param string $html pg_ap_content_html()
 * @return string
 */
function pg_ap_html_without_email($html)
{
    $clean = pg_html_without_email($html);

    if (($clean === $html) || preg_match('~<img\b~i', $clean)) {
        return $clean;
    }

    $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return (preg_match('~[\p{L}\p{N}]~u', $text) === 0) ? '' : $clean;
}

/**
 * The Article for one published object.
 *
 * @param array $site pg_ap_site()
 * @param array $item id, url, name, description (HTML), published (time),
 *                    updated (time), images (list of absolute addresses),
 *                    hide_email (whether the description leaves out the
 *                    e-mail addresses in it), rich_profile (the filter of
 *                    the description, a visitor's without it)
 * @return array
 */
function pg_ap_article($site, $item)
{
    $urls = pg_ap_urls($site);
    $link = htmlspecialchars((string) $item['url'], ENT_QUOTES, 'UTF-8');
    $description = pg_ap_content_html(isset($item['description']) ? $item['description'] : '', $site, $item['rich_profile'] ?? 'visitor');

    if (!empty($item['hide_email'])) {
        $description = pg_ap_html_without_email($description);
    }

    if (($description !== '') && (stripos($description, '<p') !== 0)) {
        $description = '<p>' . $description . '</p>';
    }

    // The description is part of the content: Mastodon shows an Article's
    // summary as a content warning that hides the post.
    $content = $description . '<p><a href="' . $link . '">' . $link . '</a></p>';

    $article = array(
        'id'           => (string) $item['id'],
        'type'         => 'Article',
        'attributedTo' => $urls['id'],
        'name'         => (string) $item['name'],
        'content'      => $content,
        'mediaType'    => 'text/html',
        'url'          => (string) $item['url'],
        'published'    => pg_ap_time($item['published']),
        'to'           => array(PG_AP_PUBLIC),
        'cc'           => array($urls['followers']),
    );

    if (!empty($item['updated']) && ((int) $item['updated'] > (int) $item['published'])) {
        $article['updated'] = pg_ap_time($item['updated']);
    }

    $attachments = array();

    foreach ((isset($item['images']) ? (array) $item['images'] : array()) as $image) {
        if (preg_match('#^https?://#i', (string) $image)) {
            $attachments[] = array('type' => 'Image', 'mediaType' => pg_ap_media_type($image), 'url' => (string) $image, 'name' => (string) $item['name']);
        }
    }

    if ($attachments) {
        $article['attachment'] = $attachments;
    }

    return $article;
}

/**
 * The Article of a page. Its texts are the ones typed for search results and
 * share cards, so an e-mail address in them was meant to be read and stays.
 *
 * @param array $page page_id, page_name, page_title, page_meta_description,
 *                    published (time), updated (time), address (only when
 *                    it was put back: pg_ap_put_back_row())
 * @param array $site pg_ap_site()
 * @return array
 */
function pg_ap_object_for_page($page, $site)
{
    $name = trim((string) $page['page_title']);
    $path = function_exists('encode_url_path') ? encode_url_path((string) $page['page_name']) : rawurlencode((string) $page['page_name']);
    $description = trim((string) $page['page_meta_description']);

    return pg_ap_article($site, array(
        'id'          => isset($page['address']) ? (string) $page['address'] : pg_ap_object_id($site, 'p', $page['page_id']),
        'url'         => $site['base'] . $path,
        'name'        => ($name !== '') ? $name : (string) $page['page_name'],
        'description' => ($description !== '') ? htmlspecialchars($description, ENT_QUOTES, 'UTF-8') : '',
        'published'   => (int) $page['published'],
        'updated'     => (int) $page['updated'],
        'images'      => array(),
    ));
}

/**
 * The Article of a record. While e-mail protection is on, its texts leave out
 * the e-mail addresses in them, as the page's head and its feed do.
 *
 * @param array $row  id, url (absolute), title, description (HTML or
 *                    text), images, published (time), updated (time),
 *                    address (only when it was put back), rich_profile
 *                    (pg_record_rich_text_profile())
 * @param array $site pg_ap_site()
 * @return array
 */
function pg_ap_object_for_record($row, $site)
{
    $title = trim((string) $row['title']);
    $hide = pg_email_protection_on(false, '');

    if ($hide) {
        $title = pg_text_without_email($title);
    }

    return pg_ap_article($site, array(
        'id'          => isset($row['address']) ? (string) $row['address'] : pg_ap_object_id($site, 'r', $row['id']),
        'url'         => (string) $row['url'],
        'name'        => ($title !== '') ? $title : (string) $row['url'],
        'description' => (string) $row['description'],
        'rich_profile' => $row['rich_profile'] ?? 'visitor',
        'published'   => (int) $row['published'],
        'updated'     => (int) $row['updated'],
        'images'      => isset($row['images']) ? (array) $row['images'] : array(),
        'hide_email'  => $hide,
    ));
}

/**
 * An activity around an object: Create and Update carry the Article, Delete
 * a Tombstone of its address. The activity's address names the object, the
 * type and the object's change time, which is how the sweep reads the log
 * back (pg_ap_activity_key()).
 *
 * @param array        $site   pg_ap_site()
 * @param string       $type   Create, Update or Delete
 * @param array|string $object the Article, or the object's address for Delete
 * @param int          $stamp  the object's change time (Delete: now)
 * @return array
 */
function pg_ap_activity($site, $type, $object, $stamp)
{
    $urls = pg_ap_urls($site);
    $object_id = is_array($object) ? (string) $object['id'] : (string) $object;
    $published = pg_ap_time($stamp);

    // An object is not published after its own Create: one put back, or
    // planned ahead, carries a later time than its last change.
    if (($type === 'Create') && is_array($object) && isset($object['published']) && (strcmp((string) $object['published'], $published) > 0)) {
        $published = (string) $object['published'];
    }

    $activity = array(
        '@context'  => 'https://www.w3.org/ns/activitystreams',
        'id'        => $object_id . '#' . strtolower($type) . '-' . (int) $stamp,
        'type'      => $type,
        'actor'     => $urls['id'],
        'published' => $published,
        'to'        => array(PG_AP_PUBLIC),
        'cc'        => array($urls['followers']),
        'object'    => ($type === 'Delete') ? array('id' => $object_id, 'type' => 'Tombstone') : $object,
    );

    return $activity;
}

/**
 * An activity address read back into the object, type and stamp, or null
 * for one this outbox did not write.
 *
 * @param string $activity_id
 * @return array|null object, type (create, update, delete), stamp
 */
function pg_ap_activity_key($activity_id)
{
    if (!preg_match('/^(.+\/[pr]\/\d+(?:\/\d+)?)#(create|update|delete)-(\d+)$/', (string) $activity_id, $match)) {
        return null;
    }

    return array('object' => $match[1], 'type' => $match[2], 'stamp' => (int) $match[3]);
}

/**
 * The last logged activity of each object.
 *
 * @param array $activity_ids the log's activity addresses, oldest first
 * @return array object address => array(type, stamp)
 */
function pg_ap_logged_objects($activity_ids)
{
    $out = array();

    foreach ((array) $activity_ids as $activity_id) {
        $key = pg_ap_activity_key($activity_id);

        if ($key !== null) {
            $out[$key['object']] = array('type' => $key['type'], 'stamp' => $key['stamp']);
        }
    }

    return $out;
}

/**
 * The address each published object goes by now. A server that keeps a
 * tombstone for a deleted address (Mastodon) refuses it for good, so an
 * object put back after its Delete takes the next address: the first one
 * with "/2", then "/3". One never deleted keeps the address it has. Pure.
 *
 * @param array $bases  first addresses (pg_ap_object_id())
 * @param array $logged pg_ap_logged_objects()
 * @return array first address => address
 */
function pg_ap_live_addresses($bases, $logged)
{
    $last = array();

    foreach ((array) $logged as $address => $entry) {
        $split = pg_ap_object_split($address);

        if (($split !== null) && (!isset($last[$split['base']]) || ($split['number'] > $last[$split['base']]['number']))) {
            $last[$split['base']] = array('number' => $split['number'], 'type' => $entry['type']);
        }
    }

    $out = array();

    foreach ((array) $bases as $base) {
        $number = 1;

        if (isset($last[$base])) {
            $number = $last[$base]['number'] + (($last[$base]['type'] === 'delete') ? 1 : 0);
        }

        $out[$base] = pg_ap_object_address($base, $number);
    }

    return $out;
}

/**
 * What a sweep queues: Create for a published object never sent or sent
 * deleted, Update for one changed after its last activity, Delete for a
 * sent object no longer published. Creates and Updates first in the order
 * given, Deletes after; at most $limit.
 *
 * @param array $current object address => change time, what is published now
 * @param array $logged  pg_ap_logged_objects()
 * @param int   $limit
 * @return array list of array(object, type: Create, Update or Delete)
 */
function pg_ap_sweep_plan($current, $logged, $limit = PG_AP_SWEEP_LIMIT)
{
    $plan = array();

    foreach ((array) $current as $object => $stamp) {
        $last = isset($logged[$object]) ? $logged[$object] : null;

        if (($last === null) || ($last['type'] === 'delete')) {
            $plan[] = array('object' => (string) $object, 'type' => 'Create');
        } elseif ((int) $stamp > $last['stamp']) {
            $plan[] = array('object' => (string) $object, 'type' => 'Update');
        }
    }

    foreach ((array) $logged as $object => $last) {
        if (($last['type'] !== 'delete') && !array_key_exists($object, (array) $current)) {
            $plan[] = array('object' => (string) $object, 'type' => 'Delete');
        }
    }

    return array_slice($plan, 0, max(0, (int) $limit));
}

/**
 * The inboxes one activity goes to: a follower's shared inbox, else its own,
 * each once, https only.
 *
 * @param array $followers rows with inbox and shared_inbox
 * @return array
 */
function pg_ap_delivery_inboxes($followers)
{
    $out = array();

    foreach ((array) $followers as $follower) {
        $inbox = trim((string) (!empty($follower['shared_inbox']) ? $follower['shared_inbox'] : (isset($follower['inbox']) ? $follower['inbox'] : '')));

        if (preg_match('#^https://#i', $inbox) && !in_array($inbox = pg_ap_address($inbox), $out, true)) {
            $out[] = $inbox;
        }
    }

    return $out;
}

/**
 * Seconds before the next attempt after $attempts failed ones, 0 past the
 * ladder: the mail queue's (pg_mail_backoff()). The sixth attempt is the
 * last (PG_AP_MAX_ATTEMPTS), so the day's wait after it is not used.
 *
 * @param int $attempts
 * @return int
 */
function pg_ap_backoff($attempts)
{
    $ladder = array(60, 300, 1800, 7200, 21600, 86400);
    $index = max(0, (int) $attempts - 1);

    return isset($ladder[$index]) ? $ladder[$index] : 0;
}

/**
 * What a delivery answer means: sent (2xx), failed (a refusal that will not
 * change: 4xx but 408 and 429) or retry (anything else).
 *
 * @param int $status 0 when no answer came
 * @return string
 */
function pg_ap_delivery_outcome($status)
{
    $status = (int) $status;

    if (($status >= 200) && ($status < 300)) {
        return 'sent';
    }

    if (($status >= 400) && ($status < 500) && !in_array($status, array(408, 429), true)) {
        return 'failed';
    }

    return 'retry';
}

/**
 * The row an attempt leaves: sent, failed, or queued again on the ladder.
 *
 * @param string $outcome  pg_ap_delivery_outcome()
 * @param int    $attempts attempts before this one
 * @param int    $now
 * @return array state, attempts, next_at
 */
function pg_ap_delivery_update($outcome, $attempts, $now)
{
    $attempt = (int) $attempts + 1;

    if ($outcome !== 'retry') {
        return array('state' => $outcome, 'attempts' => $attempt, 'next_at' => 0);
    }

    $wait = ($attempt < PG_AP_MAX_ATTEMPTS) ? pg_ap_backoff($attempt) : 0;

    return ($wait > 0)
        ? array('state' => 'queued', 'attempts' => $attempt, 'next_at' => (int) $now + $wait)
        : array('state' => 'failed', 'attempts' => $attempt, 'next_at' => 0);
}

/**
 * Whether the outbox can run: its tables are there (2026.11.0, 11.0.163).
 *
 * @return bool
 */
function pg_ap_outbox_ready()
{
    return pg_schema_has('ap_outbox') && pg_schema_has('ap_followers');
}

/**
 * The listener pg_announce() calls for a page or form event: the next tick
 * of the general job sweeps instead of waiting for PG_AP_SWEEP_EVERY.
 *
 * @param string $event
 */
function pg_ap_heard($event)
{
    if (preg_match('/^(page|form)\./', (string) $event) && pg_ap_enabled()) {
        pg_config_text_save('ap_outbox_due', '1');
    }
}

/**
 * The folders whose pages are published: the chosen ones that are public,
 * not archived, not the drafts and not in the recycle bin.
 *
 * @param array $folder_ids
 * @return array folder ids
 */
function pg_ap_open_folders($folder_ids)
{
    $folder_ids = array_values(array_filter(array_map('intval', (array) $folder_ids)));

    if (!$folder_ids) {
        return array();
    }

    $binned = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', pg_recycle_bin_folder_ids()) : array();
    $rows = db_items("SELECT folder_id FROM folder WHERE folder_id IN (" . implode(',', $folder_ids) . ") AND folder_archived = '0'");
    $out = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['folder_id'];

        if (in_array($id, $binned, true) || (function_exists('pg_page_is_draft') && pg_page_is_draft($id))) {
            continue;
        }

        if (get_access_control_type($id) === 'public') {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * The published pages: standard pages of the open chosen folders, the home
 * page left out.
 *
 * @param array $folder_ids pg_ap_open_folders()
 * @param int   $page_id    only this page, 0 for all
 * @return array page id => row (page_id, page_name, page_title,
 *               page_meta_description, stamp)
 */
function pg_ap_published_pages($folder_ids, $page_id = 0)
{
    if (!$folder_ids) {
        return array();
    }

    $rows = db_items(
        "SELECT page_id, page_name, page_title, page_meta_description, page_timestamp AS stamp
         FROM page
         WHERE page_folder IN (" . implode(',', array_map('intval', $folder_ids)) . ")
           AND page_type = 'standard'
           AND page_home != 'yes'" . (((int) $page_id > 0) ? " AND page_id = '" . (int) $page_id . "'" : '') . "
         ORDER BY page_id");

    $out = array();

    foreach ((array) $rows as $row) {
        $out[(int) $row['page_id']] = $row;
    }

    return $out;
}

/**
 * The page a form's records are addressed on: a standard page in a public
 * folder (not archived, not the drafts, not in the bin) with a record view
 * of the form that is open to everyone and does not compare a field with
 * the viewer. Null when there is none: the records are then not published.
 *
 * Only the pages whose layout tree names one of the form's record view
 * components (pg_ap_record_view_ids()) are read: reading and decoding every
 * page's tree took half a second on a site of 400 designed pages, on every
 * open of a submitted form (its "View on the page" button), and nothing
 * when the form has no record view at all.
 *
 * @param int $form_page_id
 * @return array|null page_id, page_name, cfg (the record view's)
 */
function pg_ap_record_page($form_page_id)
{
    $form_page_id = (int) $form_page_id;

    if (($form_page_id <= 0) || !function_exists('pg_sw_page_widget')) {
        return null;
    }

    $view_ids = pg_ap_record_view_ids($form_page_id);

    if (!$view_ids) {
        return null;
    }

    $binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';
    $tree_expr = function_exists('pg_page_tree_sql_expr') ? pg_page_tree_sql_expr() : 'style.style_tree_json';
    $pages = db_items(
        "SELECT page.page_id, page.page_name, page.page_folder
         FROM page
         INNER JOIN folder ON page.page_folder = folder.folder_id
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_type = 'standard' AND folder.folder_archived = '0'$binned
            AND " . pg_ap_tree_names_sql($tree_expr, $view_ids) . "
         ORDER BY page.page_id");
    $open = array();

    foreach ((array) $pages as $page) {
        $folder = (int) $page['page_folder'];

        if (!isset($open[$folder])) {
            $open[$folder] = !(function_exists('pg_page_is_draft') && pg_page_is_draft($folder)) && (get_access_control_type($folder) === 'public');
        }

        if (!$open[$folder]) {
            continue;
        }

        $view = pg_sw_page_widget((int) $page['page_id'], 'form_item_view', function ($cfg) use ($form_page_id) {
            return pg_sw_form_widget_form_page_id($cfg) === $form_page_id;
        });

        if ($view && pg_sw_form_widget_public($view['cfg']) && !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($view['cfg']))) {
            return array('page_id' => (int) $page['page_id'], 'page_name' => (string) $page['page_name'], 'cfg' => $view['cfg']);
        }
    }

    return null;
}

/**
 * The shared components that are a record view (form_item_view) of the
 * form, whatever their access: the only components pg_ap_record_page()
 * looks for on a page. Read once per form and request.
 *
 * @param int $form_page_id
 * @return int[]
 */
function pg_ap_record_view_ids($form_page_id)
{
    static $cache = array();
    $form_page_id = (int) $form_page_id;

    if (isset($cache[$form_page_id])) {
        return $cache[$form_page_id];
    }

    $configs = array();

    foreach ((array) db_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":\"form_item_view\"%'") as $row) {
        $configs[(int) $row['id']] = json_decode((string) $row['system_region_config'], true);
    }

    return $cache[$form_page_id] = pg_ap_record_view_pick($configs, $form_page_id, 'pg_sw_form_widget_form_page_id');
}

/**
 * The ids of $configs (component id => decoded system_region_config) that
 * are a record view of the form, in id order. Pure but for $form_of, which
 * names the form a config shows (pg_sw_form_widget_form_page_id()).
 *
 * @param array    $configs
 * @param int      $form_page_id
 * @param callable $form_of
 * @return int[]
 */
function pg_ap_record_view_pick(array $configs, $form_page_id, $form_of)
{
    $ids = array();

    foreach ($configs as $id => $cfg) {
        if (((int) $id <= 0) || !is_array($cfg) || (($cfg['regionType'] ?? '') !== 'form_item_view')) {
            continue;
        }

        if ((int) call_user_func($form_of, $cfg) === (int) $form_page_id) {
            $ids[] = (int) $id;
        }
    }

    sort($ids, SORT_NUMERIC);

    return $ids;
}

/**
 * The condition that a layout tree may name one of the shared components:
 * "sharedId":N, or the id written as a string, compared byte by byte. It
 * also matches a longer id that starts with N ("sharedId":930 for 93): the
 * caller confirms on the decoded tree (pg_sw_page_widget()). A binary
 * pattern, because a LIKE under the column's collation read the trees of
 * 400 pages about twenty times slower. FALSE for no id. Pure.
 *
 * @param string $tree_expr SQL expression of the tree (pg_page_tree_sql_expr())
 * @param array  $ids       shared component ids
 * @return string
 */
function pg_ap_tree_names_sql($tree_expr, array $ids)
{
    $likes = array();

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        if ($id <= 0) {
            continue;
        }

        $likes[] = $tree_expr . " LIKE CAST('%\"sharedId\":" . $id . "%' AS BINARY)";
        $likes[] = $tree_expr . " LIKE CAST('%\"sharedId\":\"" . $id . "\"%' AS BINARY)";
    }

    return $likes ? '(' . implode(' OR ', $likes) . ')' : '(TRUE = FALSE)';
}

/**
 * The date a record has of its own, null for none: the value of the one
 * date field its record page's filters hold to now. A later one than the
 * day it was sent is a planned publish date, counted from the moment the
 * page first shows the record, as the flows date it (flow_records.php). An
 * earlier one is the date of an old text brought in now. The day it was
 * sent and the day before are neither: a date without an hour stands for
 * midnight, and the writer may be a time zone behind the site. Pure.
 *
 * @param int    $submitted forms.submitted_timestamp
 * @param string $value     the date field's value, '' for none
 * @param array  $filters   the record page's filters
 * @return int|null
 */
function pg_ap_record_own_date($submitted, $value, $filters)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');

    $submitted = (int) $submitted;
    $field = ws_flow_records_live_field($filters);

    if ($field === '') {
        return null;
    }

    $planned = ws_flow_records_date($submitted, $value, ws_flow_records_live_rules($filters, $field));

    if ($planned > $submitted) {
        return $planned;
    }

    // The value's own moment; the first second of year 1 stands for no
    // date, which "0000-00-00" lies before.
    $none = -62135596800;
    $at = ws_flow_records_date($none, $value);

    return (($at > $none) && (strcmp(date('Y-m-d', $at), date('Y-m-d', strtotime('-1 day', $submitted))) < 0)) ? $at : null;
}

/**
 * When a record went on the site: when it was sent, or the later planned
 * moment its record page first shows it. The share card, the structured
 * data and the sitemap read it too (pg_record_published()), so an earlier
 * date typed changes nothing here; only a follower's timeline needs that
 * one (pg_ap_record_own_date()). Pure.
 *
 * @param int    $submitted forms.submitted_timestamp
 * @param string $value     the date field's value, '' for none
 * @param array  $filters   the record page's filters
 * @return int
 */
function pg_ap_record_published($submitted, $value, $filters)
{
    $own = pg_ap_record_own_date($submitted, $value, $filters);

    return ($own === null) ? (int) $submitted : max((int) $submitted, $own);
}

/**
 * The date a record's Article carries. The date of the first Create at its
 * address stands for good. Before that: a record a setting of the site
 * brought on, or that was open from the start, has the date it carries by
 * itself; one that opened by itself later has the moment it came on, unless
 * its date is its own; one taken off and put back by itself has the moment
 * it was put back. Pure.
 *
 * @param int      $natural  its own date (pg_ap_record_own_date()), else
 *                           when it was sent
 * @param bool     $dated    whether that is a date of its own: the date
 *                           field's, or the old site's of an imported one
 * @param int|null $logged   the date its first Create carried, null for none
 * @param bool     $opened   whether it opened by itself (pg_ap_opened_records())
 * @param bool     $put_back whether its address is one after a Delete
 * @param int      $now
 * @return int
 */
function pg_ap_record_date($natural, $dated, $logged, $opened, $put_back, $now)
{
    if ($logged !== null) {
        return (int) $logged;
    }

    return ($opened && ($put_back || !$dated)) ? (int) $now : (int) $natural;
}

/**
 * Which of the published records not sent yet opened by themselves: the row
 * was there at the last sweep, the record was not published, and its form
 * was shown by the same record page under the same filters. The others are
 * new rows (an import's carry an old date), records that waited for their
 * turn, and what a newly chosen form or a changed page brings on. Pure.
 *
 * @param array      $unsent record id => form page id
 * @param array|null $before pg_ap_openings_read(), null when nothing is
 *                           remembered: no record counts as opened
 * @param array      $forms  pg_ap_form_marks()
 * @return array record id => true
 */
function pg_ap_opened_records($unsent, $before, $forms)
{
    if (($before === null) || ($before['wait'] === true)) {
        return array();
    }

    $wait = array_flip($before['wait']);
    $out = array();

    foreach ((array) $unsent as $id => $form) {
        if (((int) $id <= $before['row']) && !isset($wait[$id])
            && isset($before['forms'][$form], $forms[$form]) && ($before['forms'][$form] === $forms[$form])) {
            $out[$id] = true;
        }
    }

    return $out;
}

/**
 * What shows each published form's records, as a short mark: it changes
 * with the record page or its filters. Pure.
 *
 * @param array $record_pages form page id => pg_ap_record_page()
 * @return array form page id => mark
 */
function pg_ap_form_marks($record_pages)
{
    $out = array();

    foreach ((array) $record_pages as $form => $record_page) {
        $out[(int) $form] = md5((int) $record_page['page_id'] . json_encode($record_page['cfg']['filters'] ?? array()));
    }

    return $out;
}

/**
 * What a sweep leaves for the next one (config_text ap_outbox_openings).
 * More waiting records than the row holds are kept as "all": until they are
 * sent no record counts as opened by itself. Pure.
 *
 * @param int   $row   the last record's id
 * @param array $forms pg_ap_form_marks()
 * @param array $wait  ids of the published records whose turn did not come,
 *                     those that opened by themselves left out
 * @return string
 */
function pg_ap_openings_text($row, $forms, $wait)
{
    $wait = array_values(array_map('intval', (array) $wait));

    return (string) json_encode(array('row' => (int) $row, 'forms' => (object) $forms, 'wait' => (count($wait) > 4000) ? true : $wait));
}

/**
 * pg_ap_openings_text() read back, null when there is none. Pure.
 *
 * @param string $text
 * @return array|null row, forms, wait (ids, or true for all)
 */
function pg_ap_openings_read($text)
{
    $read = json_decode((string) $text, true);

    if (!is_array($read) || !isset($read['row'], $read['forms'], $read['wait']) || !is_array($read['forms'])
        || (($read['wait'] !== true) && !is_array($read['wait']))) {
        return null;
    }

    return array('row' => (int) $read['row'], 'forms' => $read['forms'], 'wait' => $read['wait']);
}

/**
 * The id of the last record made on the site, 0 for none.
 *
 * @return int
 */
function pg_ap_last_record_id()
{
    return (int) db_value("SELECT MAX(id) FROM forms");
}

/**
 * Whether an import made the record with the old site's date.
 *
 * @param int $id forms.id
 * @return bool
 */
function pg_ap_record_imported($id)
{
    return pg_schema_has('imports') && pg_schema_has('import_items') && (bool) db_value(
        "SELECT forms.id
         FROM forms
         INNER JOIN import_items ON import_items.kind = 'record' AND import_items.item_id = forms.id
         INNER JOIN imports ON imports.id = import_items.import_id
         WHERE forms.id = '" . (int) $id . "' AND forms.submitted_timestamp < imports.started_at
         LIMIT 1");
}

/**
 * The published records of one form: complete, with a reference code, and
 * shown by its record page under that view's filters.
 *
 * @param int   $form_page_id
 * @param array $record_page pg_ap_record_page()
 * @param int   $record_id   only this record, 0 for all
 * @return array record id => row (id, reference_code, address_name,
 *               submitted_timestamp, stamp)
 */
function pg_ap_published_records($form_page_id, $record_page, $record_id = 0)
{
    $filter = pg_sw_record_filter_clause((int) $form_page_id, pg_sw_record_view_filters($record_page['cfg']), $record_page['page_id'], true);
    $rows = db_items(
        "SELECT forms.id, forms.reference_code, forms.address_name, forms.submitted_timestamp,
                GREATEST(forms.submitted_timestamp, forms.last_modified_timestamp) AS stamp
         FROM forms
         " . $filter['join'] . "
         WHERE forms.page_id = '" . (int) $form_page_id . "'
           AND forms.complete = 1
           AND forms.reference_code != ''" . (((int) $record_id > 0) ? " AND forms.id = '" . (int) $record_id . "'" : '') . "
           " . $filter['where'] . "
         ORDER BY forms.id");

    $out = array();

    foreach ((array) $rows as $row) {
        $out[(int) $row['id']] = $row;
    }

    return $out;
}

/**
 * What is published now, by each object's first address, whatever address
 * it goes by (pg_ap_live_addresses()).
 *
 * @param array $site     pg_ap_site()
 * @param array $settings pg_ap_settings()
 * @param array $only     kind and id of one object to look for, empty for all
 * @param array $record_pages takes the record page of each form that has one,
 *                        by form page id, also of one without a record
 * @return array object address => array(kind, row, stamp, record_page)
 */
function pg_ap_published($site, $settings, $only = array(), &$record_pages = array())
{
    $record_pages = array();
    $publish = $settings['publish'];
    $folders = isset($publish['folders']) ? $publish['folders'] : array();
    $forms = array_unique(array_map('intval', isset($publish['forms']) ? (array) $publish['forms'] : array()));
    $page_id = 0;
    $record_id = 0;
    $out = array();

    if ($only && ($only['kind'] === 'p')) {
        $page_id = (int) $only['id'];
        $forms = array();
    } elseif ($only) {
        $record_id = (int) $only['id'];
        $folders = array();
        $forms = array_intersect($forms, array((int) db_value("SELECT page_id FROM forms WHERE id = '" . $record_id . "'")));
    }

    foreach (pg_ap_published_pages(pg_ap_open_folders($folders), $page_id) as $id => $row) {
        $out[pg_ap_object_id($site, 'p', $id)] = array('kind' => 'p', 'row' => $row, 'stamp' => (int) $row['stamp'], 'record_page' => null);
    }

    foreach ($forms as $form_page_id) {
        $record_page = pg_ap_record_page($form_page_id);

        if ($record_page === null) {
            continue;
        }

        $record_page['form_page_id'] = $form_page_id;
        $record_pages[$form_page_id] = $record_page;

        foreach (pg_ap_published_records($form_page_id, $record_page, $record_id) as $id => $row) {
            $out[pg_ap_object_id($site, 'r', $id)] = array('kind' => 'r', 'row' => $row, 'stamp' => (int) $row['stamp'], 'record_page' => $record_page);
        }
    }

    return $out;
}

/**
 * The record fields an Article needs: its address, its RSS title, its
 * first RSS description (HTML kept, text escaped) and its media picture
 * when everyone may open it.
 *
 * @param array $row         pg_ap_published_records() row
 * @param array $record_page pg_ap_record_page() with form_page_id
 * @return array for pg_ap_object_for_record(), and dated: whether its
 *               published is a date of its own
 */
function pg_ap_record_fields($row, $record_page)
{
    $form_id = (int) $row['id'];
    $origin = URL_SCHEME . HOSTNAME_SETTING;
    $pretty = pg_sw_record_named_on_page((int) $record_page['page_id'], (int) $record_page['form_page_id']);
    $text = pg_sw_submitted_form_rss_text($form_id);

    $description = '';
    $profile = 'visitor';
    $values = pg_form_list_view_rss_fields((array) db_items(
        "SELECT form_data.data, form_data.type, form_fields.rss_field, form_fields.office_use_only
         FROM form_data
         INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.form_id = '" . $form_id . "' AND form_fields.rss_field = 'description' AND form_data.data != ''
         ORDER BY form_fields.sort_order ASC, form_data.id ASC"), 'description');
    $value = $values[0] ?? null;

    if (is_array($value)) {
        if ($value['type'] === 'html') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
            $profile = pg_record_rich_text_profile($form_id);
        }

        $description = ($value['type'] === 'html') ? (string) $value['data'] : nl2br(htmlspecialchars((string) $value['data'], ENT_QUOTES, 'UTF-8'));
    }

    $filters = pg_sw_record_view_filters($record_page['cfg'] ?? null);
    $live_field = 0;

    if ($filters) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');
        $live_field = ws_flow_records_live_field_id((int) $record_page['form_page_id'], ws_flow_records_live_field($filters));
    }

    $live = ($live_field > 0)
        ? (string) db_value("SELECT data FROM form_data WHERE form_id = '" . $form_id . "' AND form_field_id = '" . $live_field . "' LIMIT 1")
        : '';

    $own = pg_ap_record_own_date($row['submitted_timestamp'], $live, $filters);

    $images = array();
    $media_values = pg_form_list_view_rss_fields((array) db_items(
        "SELECT form_data.data, form_data.file_id, form_fields.rss_field, form_fields.office_use_only
         FROM form_data
         INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.form_id = '" . $form_id . "' AND form_fields.rss_field = 'media'
         ORDER BY form_fields.sort_order ASC"), 'media');
    $media = $media_values[0] ?? null;

    if (is_array($media) && !empty($media['file_id']) && pg_file_open_to_everyone($media['file_id'])) {
        $file = db_item("SELECT name FROM files WHERE id = '" . (int) $media['file_id'] . "' LIMIT 1");

        if (is_array($file)) {
            $images[] = $origin . PATH . rawurlencode((string) $file['name']);
        }
    } elseif (is_array($media) && preg_match('#^https?://\S+\.(jpe?g|png|gif|webp|avif)$#i', trim((string) $media['data']))) {
        $images[] = trim((string) $media['data']);
    }

    return array(
        'id'          => $form_id,
        'url'         => $origin . pg_sw_record_url($record_page['page_name'], $row['reference_code'], $row['address_name'], $pretty, PATH),
        'title'       => $text['title'],
        'description' => $description,
        'rich_profile' => $profile,
        'images'      => $images,
        'published'   => ($own === null) ? (int) $row['submitted_timestamp'] : $own,
        'dated'       => ($own !== null),
        'updated'     => (int) $row['stamp'],
    );
}

/**
 * The fields of an object put back after a Delete: its new address, and its
 * publishing time there, usually the moment that address went out. Mastodon
 * shows a post in home timelines only while that time is under six hours
 * old (Status::REAL_TIME_WINDOW), so the first date would leave the article
 * on the profile alone. A first address changes nothing. Pure.
 *
 * @param array  $row       for pg_ap_object_for_page() or _record()
 * @param string $object_id the address it goes by
 * @param int    $time      its publishing time there
 * @return array
 */
function pg_ap_put_back_row($row, $object_id, $time)
{
    $split = pg_ap_object_split($object_id);

    if (($split === null) || ($split['number'] < 2)) {
        return $row;
    }

    $row['address'] = (string) $object_id;
    $row['published'] = (int) $time;

    return $row;
}

/**
 * The first Create of an address, null for never. An underscore of the
 * handle matches any letter here, which the rest of the address keeps
 * exact.
 *
 * @param string $object_id
 * @return array|null time (when it went out), published (the date it
 *                    carried, null for one the first sweep only logged)
 */
function pg_ap_first_create($object_id)
{
    $row = db_item("SELECT created_at, body FROM ap_outbox WHERE inbox = '' AND activity_id LIKE '" . e($object_id) . "#create-%' ORDER BY id LIMIT 1");

    if (!is_array($row) || !isset($row['created_at'])) {
        return null;
    }

    $activity = json_decode((string) $row['body'], true);
    $published = (is_array($activity) && isset($activity['object']['published'])) ? strtotime((string) $activity['object']['published']) : false;

    return array('time' => (int) $row['created_at'], 'published' => ($published === false) ? null : $published);
}

/**
 * The Article of a published object.
 *
 * @param array    $site
 * @param string   $object_id the address it goes by (pg_ap_live_addresses())
 * @param array    $entry     pg_ap_published() entry
 * @param int|null $now       null: the current time
 * @param bool     $opened    a record not sent yet: whether it opened by
 *                            itself (pg_ap_opened_records())
 * @return array
 */
function pg_ap_published_article($site, $object_id, $entry, $now = null, $opened = false)
{
    $create = pg_ap_first_create($object_id);
    $first = ($create === null) ? 0 : $create['time'];
    $sent = ($first > 0) ? $first : (($now === null) ? time() : (int) $now);

    if ($entry['kind'] === 'r') {
        $record = pg_ap_record_fields($entry['row'], $entry['record_page']);
        $split = pg_ap_object_split($object_id);
        $record['published'] = pg_ap_record_date(
            $record['published'],
            $record['dated'] || ($opened && pg_ap_record_imported($record['id'])),
            ($create === null) ? null : $create['published'],
            $opened,
            ($split !== null) && ($split['number'] > 1),
            $sent);

        return pg_ap_object_for_record(pg_ap_put_back_row($record, $object_id, $record['published']), $site);
    }

    // A page has no time of its own for when it went out: its first Create.
    $page = $entry['row'];
    $page['published'] = ($first > 0) ? min($first, $entry['stamp']) : $entry['stamp'];
    $page['updated'] = $entry['stamp'];

    return pg_ap_object_for_page(pg_ap_put_back_row($page, $object_id, $sent), $site);
}

/**
 * Queues one activity: its log row, and one delivery row per inbox. A
 * delivery of an unlogged activity (an Accept) already waiting for the same
 * inbox is not queued twice, so a repeated Follow gets one Accept.
 *
 * @param array        $activity
 * @param array|string $inboxes pg_ap_delivery_inboxes(), or one inbox
 * @param int|null     $now     null: the current time
 * @param bool         $logged  true: also the log row the sweep reads back
 *                              (Create, Update, Delete)
 * @return bool false when a row could not be written
 */
function pg_ap_queue($activity, $inboxes, $now = null, $logged = false)
{
    $now = ($now === null) ? time() : (int) $now;
    $id = isset($activity['id']) ? (string) $activity['id'] : '';
    $body = json_encode($activity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ok = true;

    if ($logged) {
        $ok = (bool) db_q("INSERT INTO ap_outbox (activity_id, inbox, body, attempts, next_at, state, created_at) VALUES (?, '', ?, 0, 0, 'sent', ?)", array($id, $body, $now));
    }

    foreach ((array) $inboxes as $inbox) {
        $inbox = pg_ap_address($inbox);

        if (!$logged) {
            $waiting = db_q("SELECT id FROM ap_outbox WHERE activity_id = ? AND inbox = ? AND state = 'queued' LIMIT 1", array($id, $inbox));

            if ($waiting && mysqli_num_rows($waiting)) {
                continue;
            }
        }

        $ok = (bool) db_q("INSERT INTO ap_outbox (activity_id, inbox, body, attempts, next_at, state, created_at) VALUES (?, ?, ?, 0, ?, 'queued', ?)", array($id, $inbox, $body, $now, $now)) && $ok;
    }

    return $ok;
}

/**
 * One sweep: what is published compared with the log, the difference
 * queued. The first sweep only logs what is already published (no body, no
 * delivery).
 *
 * @param int $now
 * @return array queued (count), baseline (count)
 */
function pg_ap_outbox_sweep($now)
{
    $out = array('queued' => 0, 'baseline' => 0);
    $site = pg_ap_site();
    // Read before the records: one made in between is new at the next sweep.
    $last_row = pg_ap_last_record_id();
    $record_pages = array();
    $published = pg_ap_published($site, pg_ap_settings(), array(), $record_pages);
    $forms = pg_ap_form_marks($record_pages);
    $log = db_items("SELECT activity_id FROM ap_outbox WHERE inbox = '' ORDER BY id");
    $logged = pg_ap_logged_objects(array_column((array) $log, 'activity_id'));
    $live = pg_ap_live_addresses(array_keys($published), $logged);
    $current = array();
    $stamps = array();

    foreach ($published as $base => $entry) {
        $current[$live[$base]] = $entry;
        $stamps[$live[$base]] = $entry['stamp'];
    }

    if (pg_config_text('ap_outbox_since') === '') {
        foreach ($stamps as $object_id => $stamp) {
            if (!isset($logged[$object_id])) {
                db_q("INSERT INTO ap_outbox (activity_id, inbox, body, attempts, next_at, state, created_at) VALUES (?, '', '', 0, 0, 'sent', ?)", array($object_id . '#create-' . (int) $stamp, (int) $now));
                $out['baseline']++;
            }
        }

        pg_config_text_save('ap_outbox_since', (string) (int) $now);
        pg_config_text_save('ap_outbox_openings', pg_ap_openings_text($last_row, $forms, array()));

        return $out;
    }

    $unsent = array();

    foreach ($current as $object_id => $entry) {
        if (($entry['kind'] === 'r') && (!isset($logged[$object_id]) || ($logged[$object_id]['type'] === 'delete'))) {
            $unsent[(int) $entry['row']['id']] = (int) $entry['record_page']['form_page_id'];
        }
    }

    $before = pg_config_text('ap_outbox_openings');
    $opened = pg_ap_opened_records($unsent, pg_ap_openings_read($before), $forms);
    $plan = pg_ap_sweep_plan($stamps, $logged);
    $inboxes = $plan ? pg_ap_delivery_inboxes(db_items("SELECT inbox, shared_inbox FROM ap_followers ORDER BY id")) : array();

    foreach ($plan as $step) {
        $object_id = $step['object'];

        if ($step['type'] === 'Delete') {
            $activity = pg_ap_activity($site, 'Delete', $object_id, max((int) $now, $logged[$object_id]['stamp'] + 1));
        } else {
            $entry = $current[$object_id];
            $by_itself = ($entry['kind'] === 'r') && isset($opened[(int) $entry['row']['id']]);
            $activity = pg_ap_activity($site, $step['type'], pg_ap_published_article($site, $object_id, $entry, $now, $by_itself), $entry['stamp']);

            if ($entry['kind'] === 'r') {
                unset($unsent[(int) $entry['row']['id']]);
            }
        }

        pg_ap_queue($activity, $inboxes, $now, true);
        $out['queued']++;
    }

    $after = pg_ap_openings_text($last_row, $forms, array_keys(array_diff_key($unsent, $opened)));

    if ($after !== $before) {
        pg_config_text_save('ap_outbox_openings', $after);
    }

    return $out;
}

/**
 * Signs one delivery and posts it.
 *
 * @param array $row inbox, body
 * @return array status (0 without an answer), error
 */
function pg_ap_deliver($row)
{
    $inbox = (string) $row['inbox'];
    $body = (string) $row['body'];
    $signed = pg_ap_sign('POST', $inbox, $body);

    if (!$signed) {
        return array('status' => 0, 'error' => 'no key');
    }

    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $answer = pg_curl_run('POST', $inbox, array(
        'headers'       => array_merge(array('Content-Type: application/activity+json', 'Accept: application/activity+json'), $signed),
        'body'          => $body,
        'timeout'       => 10,
        'max_size'      => 65536,
        'check_address' => true,
    ));

    return array('status' => (int) $answer['status'], 'error' => (string) $answer['error']);
}

/**
 * The general job's part: a sweep when one is due, then the deliveries
 * that are due, then old delivery rows removed.
 *
 * @param int $limit deliveries in this run
 * @param int $now
 * @return array queued, baseline, sent, failed, retried
 */
function pg_ap_outbox_run($limit = 25, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $out = array('queued' => 0, 'baseline' => 0, 'sent' => 0, 'failed' => 0, 'retried' => 0);

    if (!pg_ap_enabled() || !pg_ap_outbox_ready()) {
        return $out;
    }

    $swept = (int) pg_config_text('ap_outbox_swept');

    if ((pg_config_text('ap_outbox_due') !== '') || (($now - $swept) >= PG_AP_SWEEP_EVERY)) {
        // Cleared first: a change announced while this sweep runs makes
        // the next tick sweep again.
        pg_config_text_save('ap_outbox_due', '');
        pg_config_text_save('ap_outbox_swept', (string) $now);
        $sweep = pg_ap_outbox_sweep($now);
        $out['queued'] = $sweep['queued'];
        $out['baseline'] = $sweep['baseline'];

        db("DELETE FROM ap_outbox WHERE inbox != '' AND state != 'queued' AND created_at < '" . ($now - (PG_AP_DELIVERY_KEEP_DAYS * 86400)) . "'");
    }

    $rows = db_items(
        "SELECT id, inbox, body, attempts, next_at
         FROM ap_outbox
         WHERE state = 'queued' AND next_at <= '$now' AND inbox != ''
         ORDER BY next_at, id
         LIMIT " . max(1, (int) $limit));

    // A server blocked after the delivery was queued gets nothing: the
    // row is dropped, as the block drops what waits for it.
    $blocked = array();

    if ($rows && pg_schema_has('ap_blocks')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');
        $blocked = array_flip(pg_ap_delivery_blocked_ids($rows, pg_ap_blocks()));
    }

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];

        if (isset($blocked[$id])) {
            db("DELETE FROM ap_outbox WHERE id = '$id' AND state = 'queued'");
            continue;
        }

        // The claims alone have used up the attempts: the outcome of the last
        // one was never written. Given up without a post.
        if ((int) $row['attempts'] >= PG_AP_MAX_ATTEMPTS) {
            $given_up = db("UPDATE ap_outbox SET state = 'failed', next_at = 0 WHERE id = '$id' AND state = 'queued' AND next_at = '" . (int) $row['next_at'] . "'");

            if ($given_up && (mysqli_affected_rows(db::$con) === 1)) {
                $out['failed']++;
            }

            continue;
        }

        // Claimed by moving its time on, so a run that overlaps this one
        // does not post it twice. The attempt is counted here, before the
        // post, so the limit holds when the outcome cannot be written; the
        // outcome below writes the same number.
        $claimed = db("UPDATE ap_outbox SET next_at = '" . ($now + 600) . "', attempts = attempts + 1 WHERE id = '$id' AND state = 'queued' AND next_at = '" . (int) $row['next_at'] . "' AND attempts = '" . (int) $row['attempts'] . "'");

        if (!$claimed || (mysqli_affected_rows(db::$con) !== 1)) {
            continue;
        }

        $answer = pg_ap_deliver($row);
        $update = pg_ap_delivery_update(pg_ap_delivery_outcome($answer['status']), (int) $row['attempts'], time());

        db("UPDATE ap_outbox SET state = '" . e($update['state']) . "', attempts = '" . (int) $update['attempts'] . "', next_at = '" . (int) $update['next_at'] . "' WHERE id = '$id'");

        $key = ($update['state'] === 'queued') ? 'retried' : $update['state'];
        $out[$key]++;
    }

    return $out;
}

/**
 * The activities the public outbox collection shows, newest first: of each
 * object only its newest activity. An older Create or Update carries the
 * content as it was then; once the object is deleted (taken off the site,
 * moved to a closed folder or the recycle bin, filtered out of its record
 * page) or rewritten, that content is no longer the site's to hand out, so
 * only the Tombstone or the newest Article stays, whichever of its addresses
 * the object went by. An activity whose address this outbox did not write is
 * kept as it is.
 *
 * @param array $activities decoded activities, newest first
 * @param int   $limit
 * @return array
 */
function pg_ap_outbox_visible($activities, $limit)
{
    $out = array();
    $seen = array();
    $limit = max(0, (int) $limit);

    foreach ((array) $activities as $activity) {
        if (count($out) >= $limit) {
            break;
        }

        if (!is_array($activity)) {
            continue;
        }

        $key = pg_ap_activity_key(isset($activity['id']) ? (string) $activity['id'] : '');

        if ($key !== null) {
            $base = pg_ap_object_base($key['object']);

            if (isset($seen[$base])) {
                continue;
            }

            $seen[$base] = true;
        }

        $out[] = $activity;
    }

    return $out;
}

/**
 * The last activities with a body, newest first, for the outbox collection
 * (pg_ap_outbox_visible()). More log rows than shown are read: the
 * superseded ones are left out.
 *
 * @param int $limit
 * @return array
 */
function pg_ap_outbox_items($limit = 20)
{
    if (!pg_ap_outbox_ready()) {
        return array();
    }

    $limit = max(1, (int) $limit);
    $activities = array();

    foreach ((array) db_items("SELECT body FROM ap_outbox WHERE inbox = '' AND body != '' ORDER BY id DESC LIMIT " . ($limit * 5)) as $row) {
        $activity = json_decode((string) $row['body'], true);

        if (is_array($activity)) {
            unset($activity['@context']);
            $activities[] = $activity;
        }
    }

    return pg_ap_outbox_visible($activities, $limit);
}

/**
 * What an object's address answers with. The log decides first: an address
 * whose last activity is a Delete is gone for good, also while the article
 * is back under a later one, and an address never sent is not known. One
 * taken off whose Delete is not sent yet is not found rather than gone: put
 * back before that, it keeps the address. Pure.
 *
 * @param string $address
 * @param array  $logged    pg_ap_logged_objects()
 * @param bool   $published whether the page or the record is published now
 * @return int 200, 404 or 410
 */
function pg_ap_object_status($address, $logged, $published)
{
    if (!isset($logged[$address])) {
        return 404;
    }

    if ($logged[$address]['type'] === 'delete') {
        return 410;
    }

    return $published ? 200 : 404;
}

/**
 * What stands at a deleted object's address.
 *
 * @param string $address
 * @param int    $time    when it was deleted
 * @return array
 */
function pg_ap_tombstone($address, $time)
{
    return array(
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id'       => (string) $address,
        'type'     => 'Tombstone',
        'deleted'  => pg_ap_time($time),
    );
}

/**
 * The answer at a published object's own address.
 *
 * @param array  $site pg_ap_site()
 * @param string $path the address after the actor's: p/<id> or r/<id>, with
 *                     "/2" and on for one put back
 * @return array status (200, 404 or 410), body (the Article with its
 *               @context, the Tombstone, or an error)
 */
function pg_ap_object_answer($site, $path)
{
    $urls = pg_ap_urls($site);
    $address = $urls['id'] . '/' . $path;
    $split = pg_ap_object_split($address);
    $missing = array('status' => 404, 'body' => array('error' => 'Not found'));

    if (($split === null) || !pg_ap_outbox_ready()) {
        return $missing;
    }

    $log = db_items("SELECT activity_id FROM ap_outbox WHERE inbox = '' AND activity_id LIKE '" . e($address) . "#%' ORDER BY id");
    $logged = pg_ap_logged_objects(array_column((array) $log, 'activity_id'));
    $status = pg_ap_object_status($address, $logged, true);

    if ($status === 410) {
        return array('status' => 410, 'body' => pg_ap_tombstone($address, $logged[$address]['stamp']));
    }

    if ($status === 404) {
        return $missing;
    }

    list($kind, $id) = explode('/', substr($split['base'], strlen($urls['id']) + 1));
    $published = pg_ap_published($site, pg_ap_settings(), array('kind' => $kind, 'id' => (int) $id));

    if (pg_ap_object_status($address, $logged, isset($published[$split['base']])) !== 200) {
        return $missing;
    }

    return array('status' => 200, 'body' => array('@context' => 'https://www.w3.org/ns/activitystreams') + pg_ap_published_article($site, $address, $published[$split['base']]));
}
