<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The remaining system widgets: form list and item view, my account, login, registration, search results, order view, membership, custom form, calendar view.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * A month's name in the site's language, for the 'd M Y' long-date format.
 *
 * Keeps the month out of date()'s own locale: date('F') is always English, so
 * it is used as the lang() key and translated from there. Replaces the four
 * hard-coded Turkish month arrays this file used to carry.
 *
 * @param  int    $month  1-12
 * @return string         '' when the number is out of range
 */
function pg_widget_month_name($month)
{
    $month = (int)$month;
    if ($month < 1 || $month > 12) return '';
    return lang(date('F', mktime(0, 0, 0, $month, 1, 2000)));
}

/**
 * A system widget's kind (system_region_config.regionType) => its name, for
 * panel screens outside the editor.
 *
 * Mirror of SW_TYPES in assets/js/style_designer.js: same kinds, same English
 * keys. Keep the two in step when a kind is added.
 */
function pg_sw_type_labels()
{
    return array(
        'form_list_view'      => lang('Form List View'),
        'form_item_view'      => lang('Form Item View'),
        'catalog_listing'     => lang('Catalog'),
        'catalog_item_view'   => lang('Catalog Detail'),
        'my_account'          => lang('My Account'),
        'login_form'          => lang('Login'),
        'login_region'        => lang('Login Region'),
        'cart_link'           => lang('Cart Link'),
        'forgot_password'     => lang('Forgot Password'),
        'search_results'      => lang('Search Results'),
        'registration'        => lang('Registration Entrance'),
        'shopping_cart'       => lang('Shopping Cart'),
        'express_order'       => lang('Express Order'),
        'order_view'          => lang('View Order'),
        'membership'          => lang('Membership Entrance'),
        'custom_form'         => lang('Custom Form'),
        'calendar_view'       => lang('Calendar View'),
        'calendar_event_view' => lang('Calendar Event'),
        'account_profile'     => lang('Account Profile'),
        'change_password'     => lang('Change Password'),
        'set_password'        => lang('Set Password'),
        'email_preferences'   => lang('Email Preferences'),
        'address_book'        => lang('Address Book'),
        'account_security'    => lang('Account Security'),
        'account_invoices'    => lang('My Invoices'),
        'wishlist'            => lang('Favourites'),
        'account_email'       => lang('Account E-mail'),
        'logout'              => lang('Logout'),
        'error_page'          => lang('Error Page (404)'),
        'language_switcher'   => lang('Language Switcher'),
        'comments'            => lang('Comments'),
        'comments_recent'     => lang('Recent Comments'),
        'shipping_address_and_arrival' => lang('Shipping Address and Arrival'),
        'shipping_method'     => lang('Shipping Method'),
        'billing_information' => lang('Billing Information'),
        'order_preview'       => lang('Order Preview'),
        'order_form'          => lang('Order Form'),
        'folder_view'         => lang('Folder View'),
        'photo_gallery'       => lang('Photo Gallery'),
        'affiliate_sign_up_form' => lang('Affiliate Sign Up Form'),
        'menu_region'         => lang('Menu'),
        'menu_sequence_region' => lang('Menu Sequence'),
        'ad_region'           => lang('Ad Region'),
        'tag_cloud_region'    => lang('Tag Cloud'),
        'google_reviews'      => lang('Google Reviews'),
        'accessibility_statement' => lang('Accessibility Statement'),
        'booking'             => lang('Booking'),
        'data_view'           => lang('Data'),
    );
}

// ============================================================================
// Standard (system) fields of a submitted form
//
// The classic form list and form item view screens resolve ^^token^^ against
// get_standard_fields_for_view() — reference_code, submitted_date_and_time,
// newest_comment and the rest. The system widgets resolve the same registry,
// so an identifier means the same thing on both sides and a site builder can
// carry what they already know into the designer.
//
// Four entries have no row in that registry: the link to the detail page (the
// classic screens carry it as their own ^^form_item_view^^ token) and the two
// ids, which have an empty `sql` because the renderer supplies their value,
// and submitter_name, the author's name a public page may print (see
// pg_sw_submitter_name_sql()).
//
// `join` names the query joins a field's SQL depends on. A template that never
// mentions the field keeps them out of the query, so a listing that prints
// nothing but its own fields stays a single-table read.
// ============================================================================
function pg_sw_standard_fields()
{
    static $fields = null;
    if ($fields !== null) return $fields;

    $joins = array(
        'submitter'                     => array('submitter'),
        'last_modifier'                 => array('last_modifier'),
        'number_of_comments'            => array('submitted_form_info'),
        'comment_attachments'           => array('submitted_form_info'),
        'newest_comment_name'           => array('submitted_form_info', 'newest_comment', 'newest_comment_submitter'),
        'newest_comment'                => array('submitted_form_info', 'newest_comment'),
        'newest_comment_date_and_time'  => array('submitted_form_info', 'newest_comment'),
        'newest_comment_id'             => array('submitted_form_info', 'newest_comment'),
        'newest_activity_date_and_time' => array('submitted_form_info', 'newest_comment'),
    );

    $fields = array();
    foreach (get_standard_fields_for_view() as $standard_field) {
        $name = (string)$standard_field['value'];
        $fields[$name] = array(
            'label' => (string)$standard_field['name'],
            'sql'   => (string)$standard_field['sql_name'],
            'type'  => (string)$standard_field['type'],
            'join'  => isset($joins[$name]) ? $joins[$name] : array(),
        );
    }

    $fields['form_item_view'] = array(
        'label' => lang('Form Item View URL'),
        'sql'   => '',
        'type'  => '',
        'join'  => array(),
    );
    $fields['submitted_form_id'] = array(
        'label' => lang('Submitted Form ID'),
        'sql'   => '',
        'type'  => '',
        'join'  => array(),
    );
    $fields['submitter_user_id'] = array(
        'label' => lang('Submitter User ID'),
        'sql'   => '',
        'type'  => '',
        'join'  => array(),
    );
    // `submitter` is the login username: right for staff screens and the
    // classic pages, wrong for a public byline, where it publishes half of a
    // credential (a member's username defaults to the local part of their
    // e-mail address). This one is the contact's name, the same rule as the
    // BlogPosting author, pg_contact_display_name() (includes/fn/contacts.php).
    $fields['submitter_name'] = array(
        'label' => lang('Author Name'),
        'sql'   => pg_sw_submitter_name_sql('submitter_contact'),
        'type'  => '',
        'join'  => array('submitter_contact'),
    );

    return $fields;
}

// The SQL for a submission's author name, read from the contact joined as
// $alias (forms.contact_id): the first and last name, else the nickname, ''
// when the record has no contact or the contact no name. The login username
// is never read. Mirrors pg_contact_display_name() (includes/fn/contacts.php):
// CONCAT_WS skips the NULL halves, so a name with one part has no stray space.
function pg_sw_submitter_name_sql($alias)
{
    $a = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$alias));
    return "IFNULL(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM($a.first_name), ''), NULLIF(TRIM($a.last_name), ''))), ''),"
         . " IFNULL(TRIM($a.nickname), ''))";
}

// Whether a form's own field named $name overrides the standard field of that
// name. The rule is the other way round for the classic registry's names (a
// standard field beats a same-named form field, as on the classic screens).
// These are newer than forms that may already have a field called that, so
// their field keeps printing what it printed before: submitter_name is
// widget-only, order_number and paid tell of the order a form was paid with,
// and a form that asks the visitor for an order number shows the answer.
// record_like_count is how many members like the record.
// style_designer.js keeps submitter_name and record_like_count in
// _SW_FORM_FIELD_WINS; it does not offer the other two as record fields, so
// they need no entry there.
function pg_sw_form_field_wins($name)
{
    return in_array(mb_strtolower((string)$name, 'UTF-8'), array('submitter_name', 'order_number', 'paid', 'record_like_count'), true);
}

// The standard fields a classic form view's layout reads for a form with
// $form_fields (rows with name and type): those whose name a field of the
// form's own takes (pg_sw_form_field_wins()) are left out, so the layout's
// ^^order_number^^ falls through to the form's field. $any_case is for the
// list view, whose layout names are matched in lower case. A saved filter or
// sort order names a standard field outright and reads the full list.
function pg_form_view_standard_fields($standard_fields, $form_fields, $any_case = false)
{
    $own = array();
    foreach ($form_fields as $field) {
        if (isset($field['type']) && $field['type'] === 'information') continue;
        $name = (string)$field['name'];
        $own[$any_case ? mb_strtolower($name, 'UTF-8') : $name] = true;
    }
    $kept = array();
    foreach ($standard_fields as $standard_field) {
        $name = $standard_field['value'];
        if (isset($own[$name]) && pg_sw_form_field_wins($name)) continue;
        $kept[] = $standard_field;
    }
    return $kept;
}

// The identifiers a form's own fields answer to in a widget template, as a
// lookup set: the name, the name without hyphens, the label and the label's
// slug, the keys pg_sw_index_form_data() files a record's values under.
// $rows are form_fields rows carrying `name` and `label`.
function pg_sw_form_field_identifiers($rows)
{
    $ids = array();
    foreach ((array)$rows as $row) {
        $keys  = array();
        $name  = isset($row['name']) ? trim((string)$row['name']) : '';
        $label = isset($row['label']) ? trim((string)$row['label']) : '';
        if ($name !== '') {
            $keys[] = $name;
            $keys[] = preg_replace('/[^a-z0-9_]/i', '', $name);
        }
        if ($label !== '') {
            $keys[] = $label;
            $keys[] = pg_sw_slugify($label);
        }
        foreach ($keys as $key) {
            $key = mb_strtolower(trim((string)$key), 'UTF-8');
            if ($key !== '') $ids[$key] = true;
        }
    }
    return $ids;
}

// The standard names in $tokens (name => true) that yield to a field of the
// form, given that form's identifiers (pg_sw_form_field_identifiers()). The
// form decides, not the record: a record with no value for that field prints
// nothing, as it did before the standard name existed, and never the standard
// value in its place. The filter and the editor decide the same way.
function pg_sw_yielded_standard_names($tokens, $identifiers)
{
    $names = array();
    foreach ((array)$tokens as $name => $unused) {
        $name = mb_strtolower((string)$name, 'UTF-8');
        if (pg_sw_form_field_wins($name) && isset($identifiers[$name])) $names[] = $name;
    }
    return array_values(array_unique($names));
}

// pg_sw_yielded_standard_names() for form $custom_form_page_id. The form's
// fields are read only when $tokens names a standard field that may yield.
function pg_sw_form_yields($tokens, $custom_form_page_id)
{
    $may_yield = false;
    foreach ((array)$tokens as $name => $unused) {
        if (pg_sw_form_field_wins($name)) {
            $may_yield = true;
            break;
        }
    }
    if (!$may_yield) return array();
    $rows = db_items(
        "SELECT name, label
         FROM form_fields
         WHERE page_id = '" . (int)$custom_form_page_id . "'"
    );
    return pg_sw_yielded_standard_names($tokens, pg_sw_form_field_identifiers($rows));
}

// Every identifier a widget template names, as a lookup set. The optional
// %%…%% format suffix is not part of the identifier, so it stays out of the key.
function pg_sw_template_tokens($template)
{
    $tokens = array();
    if (!is_string($template) || $template === '') return $tokens;
    if (preg_match_all('/\^\^(.*?)\^\^/', $template, $matches)) {
        foreach ($matches[1] as $name) {
            $name = mb_strtolower(trim($name), 'UTF-8');
            if ($name !== '') $tokens[$name] = true;
        }
    }
    return $tokens;
}

// SELECT columns and JOINs for the standard fields a template actually names.
//
// $skip lists identifiers the caller already selects for itself (the listing
// query carries reference_code), so no column is aliased twice.
//
// submitted_form_info rows are kept per form item view page, so the view and
// comment counters are the ones recorded against the widget's configured detail
// page. With no detail page configured there is no row to join and the counters
// come back empty, which is the truth: nothing has been read through a page
// that does not exist.
function pg_sw_standard_sql($tokens, $detail_page_id, $skip = array())
{
    $fields = pg_sw_standard_fields();
    $select = array();
    $needed = array();

    foreach ($fields as $name => $field) {
        if ($field['sql'] === '')            continue;
        if (!isset($tokens[$name]))          continue;
        if (in_array($name, $skip, true))    continue;
        $select[] = $field['sql'] . " AS `" . $name . "`";
        foreach ($field['join'] as $join_name) $needed[$join_name] = true;
    }

    // The badge columns ride along with the three fields that print a person's
    // name. They are not values of their own: the renderer appends the badge
    // after the name has been prepared.
    if (isset($tokens['submitter'])) {
        $select[] = "submitter.user_badge AS submitter_badge";
        $select[] = "submitter.user_badge_label AS submitter_badge_label";
        $needed['submitter'] = true;
    }
    if (isset($tokens['last_modifier'])) {
        $select[] = "last_modifier.user_badge AS last_modifier_badge";
        $select[] = "last_modifier.user_badge_label AS last_modifier_badge_label";
        $needed['last_modifier'] = true;
    }
    if (isset($tokens['newest_comment_name'])) {
        $select[] = "newest_comment_submitter.user_badge AS newest_comment_submitter_badge";
        $select[] = "newest_comment_submitter.user_badge_label AS newest_comment_submitter_badge_label";
        // A commenter who left no name is shown as anonymous, but only when
        // there is a comment at all — an empty name and no comment are two
        // different things and the id is what tells them apart.
        if (!isset($tokens['newest_comment_id'])) {
            $select[] = "newest_comment.id AS `newest_comment_id`";
        }
    }

    // The number of comments also needs the other pages the record has some
    // on (pg_sw_record_comment_counts()).
    if (isset($tokens['number_of_comments']) && !in_array('number_of_comments', $skip, true)) {
        $select[] = pg_comment_elsewhere_sql($detail_page_id) . " AS pg_elsewhere";
    }

    $join = '';
    if (isset($needed['submitter'])) {
        $join .= " LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id";
    }
    if (isset($needed['last_modifier'])) {
        $join .= " LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id";
    }
    if (isset($needed['submitter_contact'])) {
        $join .= " LEFT JOIN contacts AS submitter_contact ON (forms.contact_id = submitter_contact.id) AND (forms.contact_id > 0)" . pg_contact_since_sql('forms', null);
    }
    if (isset($needed['submitted_form_info'])) {
        $join .= " LEFT JOIN submitted_form_info"
               . " ON ((forms.id = submitted_form_info.submitted_form_id)"
               . " AND (submitted_form_info.page_id = '" . (int)$detail_page_id . "'))";
    }
    if (isset($needed['newest_comment'])) {
        $join .= " LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id";
    }
    if (isset($needed['newest_comment_submitter'])) {
        $join .= " LEFT JOIN user AS newest_comment_submitter ON newest_comment.created_user_id = newest_comment_submitter.user_id";
    }

    return array(
        'select' => $select ? ",\n" . implode(",\n", $select) : '',
        'join'   => $join,
    );
}

// The record rows with the number of comments this visitor sees of each: the
// page's stored counter, or, for a record with comments on pages it left,
// those counted with them (includes/fn/comment_record_threads.php).
function pg_sw_record_comment_counts($rows, $page_id, $custom_form_page_id)
{
    if (!is_array($rows) || implode('', array_column($rows, 'pg_elsewhere')) === '') return $rows;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
    return pg_comment_record_counts($rows, $page_id, $custom_form_page_id, pg_comment_own_session());
}

// The badge the classic form list view appends after a person's name.
// Returns '' when the user carries no badge or the site has no label for one.
function _pg_sw_badge_html($row, $badge_column, $label_column)
{
    $on = isset($row[$badge_column]) ? $row[$badge_column] : 0;
    if ($on != 1) return '';

    $label = isset($row[$label_column]) ? (string)$row[$label_column] : '';
    if ($label === '') $label = defined('BADGE_LABEL') ? BADGE_LABEL : '';
    if ($label === '') return '';

    return ' <span class="software_badge ' . h(get_class_name($label)) . '">' . h($label) . '</span>';
}

// Replace every ^^token^^ — with its optional %%format%% — in one template.
//
// Resolution order follows the classic screens: a standard field wins over a
// form field of the same name. Values go through prepare_form_data_for_output()
// so a date obeys the format the designer wrote, a signature prints as the
// drawing, and everything else is escaped the way the classic screens escape it.
// A format that is a text filter chain (%%upper%%, %%number:2%%;
// widgets_fill.php) works on that output, a date in its default format
// included, and on an $extra value; a signature takes no filter.
//
// Each token is replaced once per match rather than globally, because the same
// identifier may appear twice with two different formats and a global replace
// would overwrite the second with the first one's output.
//
// $row           forms row, carrying whatever pg_sw_standard_sql() selected
// $custom        identifier => array('data' => raw value, 'type' => …, 'wysiwyg' => …,
//                'rich_profile' => the filter of its rich text)
// $extra         identifier => finished string (ids, the detail URL, widget state)
// $extra_fields  identifier => array('type' => …) for a widget that carries a
//                typed value of its own, so it reads a format suffix the same
//                way a standard field does
function pg_sw_apply_tokens($template, $row, $custom = array(), $extra = array(), $extra_fields = array())
{
    if (!is_string($template) || $template === '') return $template;
    if (is_array($custom) && $custom) $template = pg_sw_file_link_names($template, $custom);
    if (!preg_match_all('/\^\^(.*?)\^\^(%%(.*?)%%)?/', $template, $variables, PREG_SET_ORDER)) {
        return $template;
    }

    $standard = pg_sw_standard_fields();
    if (is_array($extra_fields) && $extra_fields) $standard = array_merge($standard, $extra_fields);
    if (!is_array($row))    $row    = array();
    if (!is_array($custom)) $custom = array();
    if (!is_array($extra))  $extra  = array();

    foreach ($variables as $variable) {
        $whole_string = $variable[0];
        $name         = mb_strtolower($variable[1], 'UTF-8');

        // A format typed into the rich-text editor may carry HTML entities, and
        // date() would read those as format characters. The suffix is a text
        // filter chain (pg_sw_fill_parse()) or, as before filters existed, a
        // date format.
        $mods        = isset($variable[3]) ? unhtmlspecialchars($variable[3]) : '';
        $filters     = pg_sw_fill_parse($mods);
        $date_format = ($filters === null) ? $mods : '';

        // Values the renderer already finished — ids, URLs, widget state.
        if (array_key_exists($name, $extra)) {
            $value = (string)$extra[$name];
            if ($filters !== null) $value = pg_sw_fill_value($value, $mods);
            // A finished value may still be a visitor's text (a URL filter's
            // value): it opens an address under the same rule as a field.
            if (pg_sw_token_starts_address($template, $whole_string) && pg_sw_address_runs_script($value)
                && !(pg_sw_address_is_inline_image($value) && pg_sw_token_starts_img_src($template, $whole_string))) {
                $value = '#';
            }
            $template = preg_replace(
                '/' . preg_quote($whole_string, '/') . '/',
                addcslashes($value, '\\$'),
                $template,
                1
            );
            continue;
        }

        $is_standard      = false;
        $prepare_for_html = true;
        $type             = '';
        $data             = '';

        // A form's own field wins over the few standard names that yield to
        // it (pg_sw_form_field_wins()); every other standard name beats it.
        $form_wins = isset($custom[$name]) && pg_sw_form_field_wins($name);

        if (!$form_wins && isset($standard[$name]) && array_key_exists($name, $row)) {
            $is_standard = true;
            $type        = $standard[$name]['type'];
            $data        = (string)pg_form_standard_shown($name, (string)$row[$name]);
        } elseif (isset($custom[$name])) {
            $type = (string)$custom[$name]['type'];
            $data = (string)$custom[$name]['data'];
            if (!empty($custom[$name]['duration'])) $data = pg_duration_shown($data, $custom[$name]['duration']);
            // Markup from a WYSIWYG area is filtered rather than escaped, by
            // who wrote the record (pg_record_rich_text_rows()); a value that
            // does not say is a visitor's. It is printed raw, so PHP open
            // tags are defused before the page's PHP_REGIONS eval.
            if (!empty($custom[$name]['wysiwyg'])) {
                $prepare_for_html = false;
                $data = pg_defuse_php_tags(pg_sanitize_rich_text($data, $custom[$name]['rich_profile'] ?? 'visitor'));
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                $data = pg_rich_text_fit($data);
            }
        } else {
            // Not a field of this form. Left in place here and swept by the
            // caller, so one unknown identifier never eats the markup after it.
            continue;
        }

        if ($is_standard) {
            // Two standard fields are rewritten before they are escaped.
            // Trimming or splitting the escaped string would slice an entity in
            // half and print "&am".
            if ($name === 'newest_comment' && mb_strlen($data) > 100) {
                $data = mb_substr($data, 0, 100) . '...';
            }
            if ($name === 'comment_attachments') {
                $links = array();
                foreach (array_filter(explode('||', $data)) as $attachment) {
                    $links[] = '<a href="' . h((defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($attachment))
                             . '" target="_blank">' . h($attachment) . '</a>';
                }
                $template = preg_replace(
                    '/' . preg_quote($whole_string, '/') . '/',
                    addcslashes(implode(', ', $links), '\\$'),
                    $template,
                    1
                );
                continue;
            }
        }

        // No format written after the token: the site's reading order in a
        // display shape ("13.09.2026 14:10"), not the classic screens' input
        // shape ("13/9/2026 2:10 PM").
        if ($date_format === '' && $data !== '') {
            $date_format = pg_sw_default_date_format($type);
        }

        if ($type === 'signature' && $data !== '') {
            $data    = pg_sw_signature_output($data, pg_sw_token_wants_text($template, $whole_string));
            $filters = null;
        } elseif ($type === 'video player') {
            $data    = pg_sw_player_output($custom[$name], $custom, pg_sw_token_wants_text($template, $whole_string));
            $filters = null;
        } else {
            $data = prepare_form_data_for_output($data, $type, $prepare_for_html, $date_format);
        }

        if ($is_standard) {
            switch ($name) {
                // A counter reads as a number, not as an empty cell.
                case 'number_of_views':
                case 'number_of_comments':
                    $data = ($data === '') ? '0' : pg_format_number((float)$data, 0);
                    break;

                case 'newest_comment_name':
                    if (($data === '' || $data === 'Anonymous') && !empty($row['newest_comment_id'])) {
                        $data = h(lang('Anonymous'));
                    }
                    $data .= _pg_sw_badge_html($row, 'newest_comment_submitter_badge', 'newest_comment_submitter_badge_label');
                    break;

                case 'submitter':
                    $data .= _pg_sw_badge_html($row, 'submitter_badge', 'submitter_badge_label');
                    break;

                case 'last_modifier':
                    $data .= _pg_sw_badge_html($row, 'last_modifier_badge', 'last_modifier_badge_label');
                    break;
            }
        }

        // A text filter works on what the field shows: a date in its format,
        // a counter as a number. A value with markup (rich text, a badge, a
        // relative date) comes back as it is.
        if ($filters !== null) $data = pg_sw_fill_value($data, $mods);

        // A player whose field is empty prints no address at all: the
        // browser asks for nothing and pg-hide-if-empty sees it empty.
        if ($data === '') {
            $dropped = pg_sw_drop_media_address($template, $whole_string);
            if ($dropped !== $template) {
                $template = $dropped;
                continue;
            }
        }

        // A submitted value that starts a link's, a form's or a player's
        // address must not carry a scheme that runs script or embeds data.
        // A picture's src may hold an inline image (data:image/png, svg…):
        // an img never runs what it shows.
        if (pg_sw_token_starts_address($template, $whole_string) && pg_sw_address_runs_script($data)
            && !(pg_sw_address_is_inline_image($data) && pg_sw_token_starts_img_src($template, $whole_string))) {
            $data = '#';
        }

        $template = preg_replace(
            '/' . preg_quote($whole_string, '/') . '/',
            addcslashes($data, '\\$'),
            $template,
            1
        );
    }

    return $template;
}

// What a signature field prints: $names is the drawing's file name, several
// joined with ', ' (pg_sw_index_form_data()). In text the pictures, as a
// written layout prints them, and in an e-mail, where no picture loads, the
// words that say it was signed; with $as_text the first one's address, escaped.
function pg_sw_signature_output($names, $as_text)
{
    $names = explode(', ', (string)$names);
    if ($as_text) return h((defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($names[0]));
    $out = array();
    $email = !empty(pg_sw_render_context()['email']);
    if ($email) require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_view_signature.php');
    foreach ($names as $name) {
        $out[] = $email
            ? h(pg_form_view_signature_words(true, false, pg_signature_file_method_note($name)))
            : prepare_form_data_for_output($name, 'signature');
    }
    return implode(' ', $out);
}

// Whether the first $token in $template stands where markup is no markup: in
// a tag (an attribute's value), in an element that holds text alone, or in
// the hidden carrier a condition or an attribute reads (widgets_finish.php),
// which keeps the words and drops the tags.
function pg_sw_token_wants_text($template, $token)
{
    $at = strpos($template, $token);
    if ($at === false) return false;
    $before = substr($template, 0, $at);
    $open = strrpos($before, '<');
    if ($open === false) return false;
    $tail = substr($before, $open);
    if (strpos($tail, '>') === false) return (bool)preg_match('/^<[a-z]/i', $tail);
    return (bool)preg_match('/^<(?:!--pg-cv:[^>]*--|(?:textarea|title|option|script|style)\b[^>]*)>/i', $tail);
}

// Whether the first $token in $template opens an href, action, formaction,
// src or poster value: the address then starts with what the field holds.
function pg_sw_token_starts_address($template, $token)
{
    $at = strpos($template, $token);
    if ($at === false) return false;
    return (bool)preg_match('/\b(?:href|action|formaction|src|poster)\s*=\s*["\']?$/i', substr($template, max(0, $at - 40), min(40, $at)));
}

// Whether the first $token in $template opens the src value of an img tag.
// Attribute values are escaped, so the tag holds no '>'.
function pg_sw_token_starts_img_src($template, $token)
{
    $at = strpos($template, $token);
    if ($at === false) return false;
    $open = strrpos(substr($template, 0, $at), '<');
    if ($open === false) return false;
    return (bool)preg_match('/^<img\b[^>]*\ssrc\s*=\s*["\']?$/i', substr($template, $open, $at - $open));
}

// Whether an address escaped for HTML ($html) is an inline picture: a data:
// address of a PNG, JPEG, GIF, WebP, AVIF or SVG image.
function pg_sw_address_is_inline_image($html)
{
    $raw = html_entity_decode((string)$html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $raw = strtolower(preg_replace('/[\x00-\x20]+/', '', $raw));
    return (bool)preg_match('/^data:image\/(?:png|jpeg|jpg|gif|webp|avif|svg\+xml)[;,]/', $raw);
}

// $template without the attribute the first $token fills, when $token is the
// whole src or poster value of an audio, video or source tag; else
// $template unchanged. Attribute values are escaped, so the tag holds no '>'.
function pg_sw_drop_media_address($template, $token)
{
    $at = strpos($template, $token);
    if ($at === false || substr($template, $at + strlen($token), 1) !== '"') return $template;
    $open = strrpos(substr($template, 0, $at), '<');
    if ($open === false) return $template;
    if (!preg_match('/^<(?:audio|video|source)\b[^>]*(\s(?:src|poster)=")$/i', substr($template, $open, $at - $open), $m)) return $template;
    return substr($template, 0, $at - strlen($m[1])) . substr($template, $at + strlen($token) + 1);
}

// Whether an address escaped for HTML ($html) opens with a scheme that runs
// script. Browsers drop control characters and spaces inside a scheme
// ("java\tscript:"), so they are dropped before the check.
function pg_sw_address_runs_script($html)
{
    $raw = html_entity_decode((string)$html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $raw = strtolower(preg_replace('/[\x00-\x20]+/', '', $raw));
    return (bool)preg_match('/^(?:javascript|vbscript|livescript|data):/', $raw);
}

// An element marked pg-hide-if-empty is dropped when it came out empty, so
// a record that left a field blank shows no bare label and no empty box. A
// "label: value" row (the form starters mark each field row so) is judged by
// its pg-field-value element; an element without one by everything inside
// it. Text counts as content, and so do a picture or a player with an
// address, a frame, a link and a form control. Marked elements inside marked elements
// go first, so a box whose rows all left goes with them. Any element can
// carry the class; the designer keeps one by taking the class off.
// With $mark (the finish pass's cut point, widgets_finish.php) only the
// elements that hold $mark are judged, and one that goes leaves $mark in
// its place, so the element around it is judged in turn.
// With $wait (a product page whose variant picker redraws the values bound
// to data-pg-bind, and the "Quantity prices" and attribute boxes,
// data-pg-civ-qty-prices and data-pg-civ-attributes),
// an empty element holding such a value, or that box, stays, marked hidden
// and data-pg-empty-wait, for the picker to show when it fills it; an
// element already so marked is left as it is.
// A value element that carries the mark itself leaves a note where it stood,
// so the row around it is judged by its value and not by its label.
function pg_sw_hide_empty_fields($html, $mark = null, $wait = false)
{
    if (!is_string($html) || strpos($html, 'pg-hide-if-empty') === false) return $html;
    $mark = ($mark === null) ? '' : (string)$mark;
    if ($mark !== '' && strpos($html, $mark) === false) return $html;
    if (!preg_match_all('#<([a-z][a-z0-9]*)\b[^>]*\bclass="[^"]*\bpg-hide-if-empty\b[^"]*"[^>]*>#i', $html, $opens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $html;
    }

    // Last first: an element inside another one is met before it, and
    // cutting it leaves the offsets of the elements before it as they were.
    for ($i = count($opens) - 1; $i >= 0; $i--) {
        $open  = $opens[$i][0][0];
        $start = $opens[$i][0][1];
        $tag   = strtolower($opens[$i][1][0]);

        if (strpos($open, ' data-pg-empty-wait') !== false) continue;

        if (pg_sw_is_void_tag($tag)) {
            if ($mark !== '' || pg_sw_has_content($open)) continue;
            $html = ($wait && strpos($open, 'data-pg-bind=') !== false)
                ? substr($html, 0, $start) . pg_sw_empty_wait_tag($open) . substr($html, $start + strlen($open))
                : substr($html, 0, $start) . pg_sw_empty_value_note($open) . substr($html, $start + strlen($open));
            continue;
        }

        $close = pg_sw_closing_tag($html, $tag, $start + strlen($open));
        if ($close === null) continue;
        $inner = substr($html, $start + strlen($open), $close[0] - $start - strlen($open));
        if ($mark !== '' && strpos($inner, $mark) === false) continue;
        // A player is judged with its own address, which its opening tag holds.
        $judged = pg_sw_is_player_tag($tag) ? $open . $inner . '</' . $tag . '>' : pg_sw_field_value($inner);
        if (pg_sw_has_content($judged)) continue;
        if ($wait && ((strpos($open . $inner, 'data-pg-bind=') !== false) || (strpos($open, 'data-pg-civ-qty-prices') !== false) || (strpos($open, 'data-pg-civ-attributes') !== false))) {
            $html = substr($html, 0, $start) . pg_sw_empty_wait_tag($open) . substr($html, $start + strlen($open));
            continue;
        }
        $html = substr($html, 0, $start) . pg_sw_empty_value_note($open) . $mark . substr($html, $close[1]);
    }

    return str_replace('<!--pg-empty-value-->', '', $html);
}

// The note pg_sw_hide_empty_fields() leaves in place of an empty element
// that was the value of the row around it; '' for any other element.
function pg_sw_empty_value_note($open)
{
    return preg_match('/\bclass="[^"]*\bpg-field-value\b/i', $open) ? '<!--pg-empty-value-->' : '';
}

// An opening tag marked as an empty element waiting for a variant to fill
// it: hidden, and data-pg-empty-wait for the variant picker to find it.
function pg_sw_empty_wait_tag($open)
{
    $end = (substr($open, -2) === '/>') ? -2 : -1;
    return rtrim(substr($open, 0, $end)) . ' hidden data-pg-empty-wait' . substr($open, $end);
}

// The elements whose address sits in their opening tag and whose inside is
// only words for a browser that cannot play them.
function pg_sw_is_player_tag($tag)
{
    return in_array(strtolower((string)$tag), array('audio', 'video'), true);
}

// The elements that have no closing tag.
function pg_sw_is_void_tag($tag)
{
    return in_array(strtolower((string)$tag), array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'), true);
}

// Where the element whose content starts at $from closes: array(offset of
// its closing tag, offset just past it), counting the same tag nested inside
// it. null when it never closes.
function pg_sw_closing_tag($html, $tag, $from)
{
    $depth = 1;
    $re    = '#<(/?)' . preg_quote($tag, '#') . '\b[^>]*>#i';
    while (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE, $from)) {
        $at   = $m[0][1];
        $from = $at + strlen($m[0][0]);
        if ($m[1][0] === '/') {
            if (--$depth === 0) return array($at, $from);
        } elseif (substr($m[0][0], -2) !== '/>') {
            $depth++;
        }
    }
    return null;
}

// What a marked element's value is: the inside of its pg-field-value
// element (the element itself when it has no closing tag, a picture, or is
// a player), or the whole of $inner when it has none; '' when that element
// was dropped as empty (pg_sw_empty_value_note()).
function pg_sw_field_value($inner)
{
    if (!preg_match('#<([a-z][a-z0-9]*)\b[^>]*\bclass="[^"]*\bpg-field-value\b[^"]*"[^>]*>#i', $inner, $m, PREG_OFFSET_CAPTURE)) {
        return (strpos($inner, '<!--pg-empty-value-->') !== false) ? '' : $inner;
    }
    if (pg_sw_is_void_tag($m[1][0])) return $m[0][0];
    $from  = $m[0][1] + strlen($m[0][0]);
    $close = pg_sw_closing_tag($inner, strtolower($m[1][0]), $from);
    // A player is its whole element: its address is in its opening tag.
    if (pg_sw_is_player_tag($m[1][0])) return ($close === null) ? substr($inner, $m[0][1]) : substr($inner, $m[0][1], $close[1] - $m[0][1]);
    return ($close === null) ? substr($inner, $from) : substr($inner, $from, $close[0] - $from);
}

// Does this markup show anything: words (spaces and &nbsp; are not), a
// picture with an address (a file field left empty comes out as
// <img src="">), a player with an address of its own or of a <source>, a
// frame, a drawing, a link or a form control?
// The value a condition reads (its carrier, widgets_finish.php) is not shown
// and does not count. A list inside a record (its span, widgets_lists.php)
// counts: its rows are drawn by the finish pass, which judges the element
// again when the list comes out empty.
function pg_sw_has_content($html)
{
    if (strpos((string)$html, '<!--pg-list:' . pg_sw_marker_nonce() . ':') !== false) return true;
    $html = pg_sw_media_without_fallback(pg_sw_finish_strip_carriers((string)$html));
    $text = str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (trim($text) !== '') return true;
    if (preg_match('#<(iframe|object|embed|svg|canvas|a|input|select|textarea|button)\b#i', (string)$html)) return true;
    // A picture, a player or a player's source counts with an address.
    return (bool)preg_match('#<(?:img|video|audio|source)\b[^>]*\bsrc="[^"]+"#i', (string)$html);
}

// $html with the words inside each audio and video element dropped: a
// browser that plays the element never shows them, so a player is judged by
// its address and its <source> tags alone, which stay.
function pg_sw_media_without_fallback($html)
{
    $html = (string)$html;
    if (stripos($html, '<audio') === false && stripos($html, '<video') === false) return $html;
    return preg_replace_callback('#(<(audio|video)\b[^>]*>)(.*?)(</\2\s*>)#is', function ($m) {
        preg_match_all('#<source\b[^>]*>#i', $m[3], $sources);
        return $m[1] . implode('', $sources[0]) . $m[4];
    }, $html);
}

// Can the element a widget prints its records into hold nothing but its
// rows? A list holds list items and a table rows: a message, a search box
// or a pagination written into one is broken markup (a <div> in a <ul>).
function pg_sw_loop_parent_is_closed($tag)
{
    return in_array((string)$tag, array('ul', 'ol', 'menu', 'dl', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'select', 'datalist', 'optgroup'), true);
}

// How many cells a row of a table template has, so a message row can span
// them all. 1 when the template is no table row.
function pg_sw_row_cells($html)
{
    $html = (string)$html;
    if (preg_match('#<tr\b.*?</tr>#is', $html, $m)) $html = $m[0];
    return max(1, (int)preg_match_all('#<t[dh]\b#i', $html));
}

// A state message (no records, no record to show) printed where the records
// would be, as an element that may stand there: an item in a list, a row
// spanning a table, a column in a grid row, a line in text, a block anywhere
// else. $class names the state (pg-sw-empty, pg-sw-not-found) for the
// design's own stylesheet; the rest are Bootstrap 5.3 / 6 utilities.
function pg_sw_state_message_html($message, $parent_tag, $class, $cells = 1)
{
    $text  = h((string)$message);
    $class = h(trim($class));
    $look  = 'text-body-secondary py-3';
    switch ((string)$parent_tag) {
        case 'ul':
        case 'ol':
        case 'menu':
            return '<li class="' . $class . ' ' . $look . '">' . $text . '</li>';
        case 'table':
        case 'thead':
        case 'tbody':
        case 'tfoot':
            return '<tr class="' . $class . '"><td colspan="' . max(1, (int)$cells) . '" class="' . $look . '">' . $text . '</td></tr>';
        case 'tr':
            return '<td colspan="' . max(1, (int)$cells) . '" class="' . $class . ' ' . $look . '">' . $text . '</td>';
        case 'dl':
            return '<dd class="' . $class . ' ' . $look . '">' . $text . '</dd>';
        case 'select':
        case 'datalist':
        case 'optgroup':
            return '<option value="" disabled>' . $text . '</option>';
        case 'row':
            return '<div class="col-12 ' . $class . ' ' . $look . '">' . $text . '</div>';
        case 'p':
        case 'span':
        case 'a':
        case 'button':
        case 'label':
        case 'strong':
        case 'em':
        case 'small':
        case 'h1':
        case 'h2':
        case 'h3':
        case 'h4':
        case 'h5':
        case 'h6':
            return '<span class="' . $class . ' text-body-secondary">' . $text . '</span>';
        default:
            return '<div class="' . $class . ' ' . $look . '">' . $text . '</div>';
    }
}

// Make one loop row's element ids its own.
//
// A loop template is the same markup repeated, so every row carries the same
// id — and an accordion, tab or collapse in row two then targets row one.
// Suffixing with the widget and the record keeps two instances of the same
// widget on one page apart as well.
//
// Every attribute that points at an id moves with it, or the pairing breaks
// rather than being preserved: `for` loses its control, `data-bs-parent`
// leaves an accordion closing a panel in a different row, and `aria-controls`
// leaves a screen reader describing the wrong one. The renderers used to
// disagree about which of these they rewrote — that is the bug this exists to
// end, not the suffix itself.
function pg_sw_uniquify_row_ids($html, $widget_id, $row_id)
{
    if (!is_string($html) || $html === '') return $html;

    $suffix = '_pgw' . (int)$widget_id . 'r' . (int)$row_id;
    // id and for only after whitespace: data-id, data-product-id and
    // data-for carry bound values and keep them.
    $moves  = array(
        '/(?<=\s)id="([^"]+)"/'           => 'id="$1',
        '/(?<=\s)for="([^"]+)"/'          => 'for="$1',
        '/data-bs-target="#([^"]+)"/'     => 'data-bs-target="#$1',
        '/aria-controls="([^"]+)"/'       => 'aria-controls="$1',
        '/aria-labelledby="([^"]+)"/'     => 'aria-labelledby="$1',
        '/aria-describedby="([^"]+)"/'    => 'aria-describedby="$1',
        '/href="#([^"]+)"/'               => 'href="#$1',
        '/data-bs-parent="#([^"]+)"/'     => 'data-bs-parent="#$1',
    );
    foreach ($moves as $pattern => $replacement) {
        $html = preg_replace($pattern, $replacement . $suffix . '"', $html);
    }

    return $html;
}

// Whether widget $widget_id was drawn before in this request; the call
// counts this drawing, so a renderer asks once per drawing.
function pg_sw_widget_drawn_before($widget_id)
{
    static $drawn = array();
    $widget_id = (int)$widget_id;
    $before = isset($drawn[$widget_id]);
    $drawn[$widget_id] = true;
    return $before;
}

// pg_sw_uniquify_row_ids() for a row of a widget's main loop. $again: 0
// when the widget is drawn for the first time in the request, else its
// placement's number, whose suffix (1000 + n) the static part takes: the
// row's ids take it too, so a widget placed twice (a header and an
// offcanvas menu) shares no id or toggle target between its copies. The
// first drawing keeps the ids it always had.
function pg_sw_uniquify_loop_row_ids($html, $widget_id, $row_id, $again = 0)
{
    $html = pg_sw_uniquify_row_ids($html, $widget_id, $row_id);
    return ((int)$again > 0) ? pg_sw_uniquify_row_ids($html, $widget_id, 1000 + (int)$again) : $html;
}

// The token keys whose values are HTML on purpose: the rich-text columns an
// operator writes in the editor, and the blocks the renderer builds itself
// (filter chips, variant picker, the strike-through
// price). Everything else a token map carries is plain text, a number or a
// URL.
function pg_sw_raw_token_keys()
{
    static $keys = null;
    if ($keys !== null) return $keys;

    $keys = array_flip(array(
        // Operator rich text.
        '__description',
        '__details',
        '__out_of_stock_message',
        // Prices that expand to strike-through markup when an offer applies.
        '__price_formatted',
        '__price_block_html',
        '__price_range',
        // A product group's rich text and code field (catalog listing).
        '__active_cat_description',
        '__active_cat_code',
        // A product's code field and its lines (catalog detail).
        '__code',
        '__product_line',
        '__product_line_price_html',
        '__product_lines_html',
        '__product_choice_options',
        '__recipient_options_inner_html',
        '__keywords_html',
        // Renderer-built blocks.
        '__variant_picker',
        '__group_tree_html',
        '__group_tree_inner_html',
        '__attribute_filters_html',
        '__attribute_filters_inner_html',
        '__filters_button',
        '__filters_offcanvas',
        '__filters_offcanvas_inner_html',
        '__clear_filters_button',
        // Comments widget.
        '__comment_message_html',
        '__comment_seller_reply_html',
        // Order view: product form answers, information text and a gift
        // card's message with its line breaks (widgets_lists_order.php).
        '__field_value_html',
        '__field_info_html',
        '__gift_card_message_html',
        // Order view: a return's notes with their line breaks, the order it
        // was exchanged with and the customer's moves, built by returns.php.
        '__return_customer_note_html',
        '__return_decision_note_html',
        '__return_exchange_html',
        '__return_actions_html',
        // Shipping method: the recipient's items as the classic page's table
        // prints them (pg_sm_list_rows()).
        '__item_description_html',
        '__item_price_html',
        '__item_amount_html',
        '__item_stock_html',
        '__item_event_dates_html',
        // Order view: a proof's note and answer with their line breaks.
        '__proof_note_html',
        '__proof_answer_note_html',
        // Order view: why a withdrawal was not accepted, with its line breaks.
        '__withdrawal_reason_html',
        // My account: a volunteer's buttons and forms, with the form token
        // (widgets_volunteering.php).
        '__volunteer_shift_actions_html',
        '__volunteer_offer_actions_html',
        '__volunteer_hours_form_html',
        '__volunteer_document_form_html',
        '__volunteer_calls_form_html',
        '__volunteer_moves_html',
        // My account: a subscription's action forms, built by
        // subscriptions_account.php with the form token.
        '__subscription_actions_html',
        // Cart: a payment schedule's frequency choices, the value selected.
        '__schedule_period_options_html',
        // Cart: a product form's pick list choices, the value selected.
        '__field_options_html',
        // Order view: a return request's reasons (the return form part) and
        // the ticks of a line's pieces (pg_return_pieces_form_html()).
        '__return_reason_options_html',
        '__return_item_pieces_html',
        // Order preview: a recipient's shipping cost and custom form
        // answers, an item's description, prices, stock note and product
        // form answers, as the classic page prints them.
        '__ship_to_cost_html',
        '__ship_to_form_html',
        '__line_title_html',
        '__line_price_html',
        '__line_amount_html',
        '__line_stock_html',
        '__line_forms_html',
        '__line_description_html',
        '__line_event_dates_html',
        '__line_gift_message_html',
        '__answer_info_html',
        '__answer_html',
        '__answer_label_html',
        '__period_subtotal_html',
        '__period_tax_html',
        '__period_total_html',
        '__gift_card_balance_html',
        // Ad Region widget: the ad's own markup.
        '__ad_content_html',
        '__ad_caption_html',
        // Data widget: the mark of a chart's series (widgets_lists_data.php).
        '__series_mark_html',
    ));

    return $keys;
}

// Escape a token map's plain-text values once, before substitution.
//
// A token is substituted into the designer's markup wherever they bound it,
// and that is as often an attribute as a text node — a product named
// `24" Monitor` bound to an image's alt closes the attribute and everything
// after it is markup. So the map is escaped as a whole and the raw-HTML keys
// are named, rather than each renderer remembering which of its own values to
// wrap: the one that forgets is the one that breaks.
//
// $raw_extra names further keys this particular map fills with markup.
//
// A raw value is still not code: the widget is drawn into the page before
// get_page_content.php evaluates it (PHP_REGIONS), so a PHP open tag in a
// product's rich description written by a manager, a role-3 user with
// manage_ecommerce or a products:write API key would run on the server. Every
// raw value goes through pg_defuse_php_tags(); renderer-built blocks never
// carry `<?`, so they pass unchanged.
function pg_sw_escape_token_values($values, $raw_extra = array())
{
    if (!is_array($values)) return $values;

    $raw = pg_sw_raw_token_keys();
    foreach ($raw_extra as $key) {
        $raw[$key] = true;
    }

    foreach ($values as $key => $value) {
        if (isset($raw[$key])) {
            $values[$key] = pg_defuse_php_tags($value);

            // An operator's rich text stays as wide as its place.
            if (in_array($key, array('__description', '__details', '__active_cat_description', '__event_description', '__event_notes'), true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                $values[$key] = pg_rich_text_fit($values[$key]);
            }
            continue;
        }
        $values[$key] = h((string)$value);
    }

    return $values;
}

// Drop the identifiers nothing answered, with their format suffix, so a raw
// ^^token^^ never reaches the browser. While a widget renders, the six row
// position tokens (^^__loop_index^^ and the rest) stay for the finish pass,
// which fills them per row and takes out any left (widgets_finish.php);
// outside a widget render they go like any other. Both read the markup as
// the same run of tokens, left to right: a kept token is matched whole, so
// its closing carets never pair with the next token's opening ones.
function pg_sw_sweep_tokens($html)
{
    if (!is_string($html) || $html === '') return $html;
    if (strpos($html, '^^__loop_') !== false && pg_sw_finish_active()) {
        return preg_replace('/(\^\^__loop_(?:index|count|is_first|is_last|is_odd|is_even)\^\^(?:%%.*?%%)?)|\^\^[^\^]*\^\^(?:%%.*?%%)?/', '$1', $html);
    }
    return preg_replace('/\^\^[^\^]*\^\^(%%.*?%%)?/', '', $html);
}

// The form's own fields, indexed by every identifier a designer might write for
// them: the field name, the denormalized copy on the data row, and the label in
// its written, lowercased and slugified spellings.
//
// Values stay raw here — pg_sw_apply_tokens() escapes them, and escaping twice
// is how "&" becomes "&amp;amp;". A field that holds several values (a
// multi-select, a check box group) has them joined the way the classic screens
// join them.
//
// A file upload's value is the file's address; its name stands beside it under
// the same identifiers with pg_sw_file_name_suffix() added (cv__file_name),
// unless the form has a field of that very name.
//
// A video field's value is the address as written; its player stands beside
// it with pg_sw_player_suffix() added (video__player, record_video_update.php).
//
// A signature is a file too, but it is there to be seen: its value is the
// file's name and its type stays, and pg_sw_apply_tokens() prints the picture.
// Two signatures under one label are joined like other values; a signature
// and another answer never are, the first that was given stands.
//
// A row that says its field's form (field_page_id) answers the label's
// spelling with plain letters too (prenom for "Prénom",
// pg_sw_filter_form_fields()), after every other identifier.
function pg_sw_index_form_data($data_rows)
{
    $index = array();
    $file_names = array();
    $players = array();
    $titles = array();
    $spelled = array();
    if (!is_array($data_rows)) return $index;

    foreach ($data_rows as $data_row) {
        $form_id = isset($data_row['form_id']) ? (int)$data_row['form_id'] : 0;
        $type    = isset($data_row['field_type']) ? (string)$data_row['field_type'] : '';
        $value   = isset($data_row['data']) ? (string)$data_row['data'] : '';

        // A file upload keeps its file name in `files`, not in form_data.data,
        // and what a reader wants from it is an address they can open.
        $file_name = '';
        if ($type === 'file upload' && !empty($data_row['file_name'])) {
            $file_name = (string)$data_row['file_name'];
            $value = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . $data_row['file_name'];
            $type  = '';
        } elseif ($type === 'signature') {
            $value = isset($data_row['file_name']) ? (string)$data_row['file_name'] : '';
        }

        $keys = array();
        if (!empty($data_row['field_name'])) {
            $keys[] = (string)$data_row['field_name'];
            // A binding typed before hyphens were kept in tokens reads the
            // name without them ("publish-date" → "publishdate").
            $bare = preg_replace('/[^a-z0-9_]/i', '', (string)$data_row['field_name']);
            if ($bare !== '') $keys[] = $bare;
        }
        if (!empty($data_row['data_name']))   $keys[] = (string)$data_row['data_name'];
        if (!empty($data_row['field_label'])) {
            $label  = (string)$data_row['field_label'];
            $keys[] = $label;
            $slug   = pg_sw_slugify($label);
            if ($slug !== '') $keys[] = $slug;
        }

        // One row answers each of its identifiers once. The field name and
        // the data row's copy of it are usually the same word, and without
        // this the value was appended to itself ("Başlık, Başlık").
        $keys = array_unique(array_map(function ($k) { return mb_strtolower(trim($k), 'UTF-8'); }, $keys));
        if (isset($data_row['field_rss']) && $data_row['field_rss'] === 'title' && !isset($titles[$form_id])) $titles[$form_id] = (string)reset($keys);
        if (!empty($data_row['field_page_id']) && !empty($data_row['field_name']) && preg_match('/[^\x00-\x7F]/', (string)($data_row['field_label'] ?? ''))) {
            $field = pg_sw_filter_form_fields($data_row['field_page_id'])[mb_strtolower((string)$data_row['field_name'], 'UTF-8')] ?? array();
            if (!empty($field['spelled'])) $spelled[$form_id][$field['spelled']] = (string)reset($keys);
        }
        $is_video = !empty($data_row['field_rules'])
            && pg_cf_field_kind(array('type' => $type, 'rules' => $data_row['field_rules']))['is'] === 'video';
        foreach ($keys as $key) {
            if ($key === '') continue;
            if ($is_video) {
                $players[$form_id][$key . pg_sw_player_suffix()] = array('data' => $value, 'type' => 'video player', 'wysiwyg' => 0, 'translate' => 0,
                    'form_id' => $form_id, 'label' => isset($data_row['field_label']) ? (string)$data_row['field_label'] : '');
            }
            if ($file_name !== '') $file_names[$form_id][$key . pg_sw_file_name_suffix()][] = $file_name;
            if (isset($index[$form_id][$key]) && $index[$form_id][$key]['data'] !== '') {
                $signed = ($type === 'signature') + ($index[$form_id][$key]['type'] === 'signature');
                if ($signed === 1 || ($signed === 2 && $value === '')) continue;
                $index[$form_id][$key]['data'] .= ', ' . $value;
            } else {
                $index[$form_id][$key] = array(
                    'data'    => $value,
                    'type'    => $type,
                    'wysiwyg' => (!empty($data_row['field_wysiwyg']) && $type === 'text area') ? 1 : 0,
                    // Whether the field's answers are translated
                    // (pg_tr_field_on_column()); read before the column
                    // existed, they are.
                    'translate' => (isset($data_row['field_translate']) && (string)$data_row['field_translate'] === '0') ? 0 : 1,
                );
                if (isset($data_row['rich_profile'])) $index[$form_id][$key]['rich_profile'] = (string)$data_row['rich_profile'];
                // The value stays as stored; its token prints it shorter.
                $unit = isset($data_row['field_coll_kind']) ? pg_duration_unit(pg_coll_field_kind($data_row['field_coll_kind'], $type)) : '';
                if ($unit !== '') $index[$form_id][$key]['duration'] = $unit;
            }
        }
    }

    foreach ($file_names as $form_id => $names) {
        foreach ($names as $key => $list) {
            if (isset($index[$form_id][$key])) continue;
            $index[$form_id][$key] = array('data' => implode(', ', $list), 'type' => '', 'wysiwyg' => 0, 'translate' => 0);
        }
    }

    foreach ($players as $form_id => $entries) {
        foreach ($entries as $key => $entry) {
            if (isset($index[$form_id][$key])) continue;
            $index[$form_id][$key] = $entry + array('title_key' => isset($titles[$form_id]) ? $titles[$form_id] : '');
        }
    }

    foreach ($spelled as $form_id => $names) {
        foreach ($names as $name => $key) {
            foreach (array('', pg_sw_file_name_suffix(), pg_sw_player_suffix()) as $suffix) {
                if (isset($index[$form_id][$key . $suffix]) && !isset($index[$form_id][$name . $suffix])) {
                    $index[$form_id][$name . $suffix] = $index[$form_id][$key . $suffix];
                }
            }
        }
    }

    return $index;
}

// What a file upload field's identifier ends with when it names the file
// instead of its address.
function pg_sw_file_name_suffix()
{
    return '__file_name';
}

// A link bound to one file upload field for both its address and its words
// prints the file's name as the words: designs saved before the name had an
// identifier of its own bind it that way, and the address was printed twice.
// _apply_bindings() marks such a link data-pg-bind="href:cv;text:cv". Only the
// first words that name the field change; the link's attributes, a picture in
// it, links bound to another kind of field and markup typed by hand stay as
// they are.
function pg_sw_file_link_names($template, $custom)
{
    if (strpos($template, 'data-pg-bind="') === false) return $template;
    $suffix = pg_sw_file_name_suffix();
    $any = false;
    foreach ($custom as $key => $unused) {
        if (substr((string)$key, -strlen($suffix)) === $suffix) {
            $any = true;
            break;
        }
    }
    if (!$any) return $template;

    $out = preg_replace_callback(
        '/(<a\s[^>]*>)(.*?)(<\/a>)/is',
        function ($m) use ($custom, $suffix) {
            if (!preg_match('/\shref="\^\^([^"^]+)\^\^"/i', $m[1], $href)) return $m[0];
            if (!preg_match('/\sdata-pg-bind="([^"]*)"/i', $m[1], $bind)) return $m[0];
            $field = $href[1];
            $pairs = explode(';', $bind[1]);
            if (!in_array('href:' . $field, $pairs, true) || !in_array('text:' . $field, $pairs, true)) return $m[0];
            if (!isset($custom[mb_strtolower($field, 'UTF-8') . $suffix])) return $m[0];
            $parts = preg_split('/(<[^>]*>)/', $m[2], -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $i => $part) {
                $at = ($i % 2 === 0) ? strpos($part, '^^' . $field . '^^') : false;
                if ($at === false) continue;
                $parts[$i] = substr_replace($part, $suffix, $at + 2 + strlen($field), 0);
                break;
            }
            return $m[1] . implode('', $parts) . $m[3];
        },
        $template
    );
    return is_string($out) ? $out : $template;
}

// "Açıklama Alanı" → "aciklama_alani". Turkish letters are folded first so a
// label written in the site's own language still yields an identifier a
// designer can type. Another accented letter leaves a hole ("Prénom" →
// "pr_nom"): designs name fields that way, so it stays, and a new name is made
// from pg_transliterate_to_ascii($string) instead.
function pg_sw_slugify($string)
{
    $string = trim((string)$string);
    if ($string === '') return '';
    $string = mb_strtolower($string, 'UTF-8');
    $string = strtr($string, array(
        'ı' => 'i', 'İ' => 'i', 'ğ' => 'g', 'Ğ' => 'g',
        'ü' => 'u', 'Ü' => 'u', 'ş' => 's', 'Ş' => 's',
        'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c',
        'â' => 'a', 'î' => 'i', 'û' => 'u',
    ));
    $string = preg_replace('/[^a-z0-9_]+/', '_', $string);
    return trim($string, '_');
}

// The page this request resolved to, as a page.page_id.
//
// submitted_form_info keeps its counters per form item view page, so a widget
// that prints a view or comment count has to say whose counters it means — and
// for the detail widget that is the page it is rendering on. The router leaves
// the resolved slug in $_GET['page']; any segments after it address the record,
// not the page.
function _pg_sw_current_page_id()
{
    static $page_id = null;
    if ($page_id !== null) return $page_id;

    $page_id = 0;
    // A non-string page (page[]=2) is no slug; casting it raised a warning.
    $slug = (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : '';
    if ($slug !== '') {
        $first_slash = mb_strpos($slug, '/');
        if ($first_slash !== false) $slug = mb_substr($slug, 0, $first_slash);
        if ($slug !== '') {
            $page_id = (int)db_value(
                "SELECT page_id FROM page WHERE page_name = '" . e($slug) . "' LIMIT 1"
            );
        }
    }

    return $page_id;
}

// The record statistics a form_list_view can order by, beside the built-ins
// and the form's own fields: the detail page's counters and the record's
// newest activity, star rating and likes. They win over a form field of the same
// name, as a standard field does in pg_sw_apply_tokens(). style_designer.js
// keeps the same list in _SW_FORM_ORDER_COUNTERS.
function pg_sw_form_order_counters()
{
    return array('number_of_views', 'number_of_comments', 'recent_views', 'newest_activity_date_and_time', 'comment_rating_average', 'record_like_count');
}

// The window of the recent_views order, in days: today and the days before
// it. 1 to 180, 7 when unset or not a positive number. The daily view rows
// are swept at six months, so a longer window would read rows that are gone.
function pg_sw_recent_views_days($value)
{
    if (!is_numeric($value)) return 7;
    $days = (int)$value;
    if ($days < 1) return 7;
    if ($days > 180) return 180;
    return $days;
}

// The ORDER BY term of a counter order (pg_sw_form_order_counters()), or null
// when $field is not one of them and '' when it is but the list names no
// detail page: the counters and the newest comment are kept per detail page,
// so without one there is nothing to order by and the list keeps its date
// order.
//
// Correlated scalar subqueries rather than joins: submitted_form_info has no
// unique key, and a joined duplicate row would print a record twice. MAX()
// picks one row; the daily rows are summed over the window, counted in
// MySQL's clock (CURDATE(), as the writer stamps them). Without the daily
// table, recent_views reads the all-time counter. Newest activity is the later
// of the record's submitted time and the time of the comment the detail
// page's row names as its newest. Every value that reaches the SQL is
// whitelisted or cast to int.
function pg_sw_counter_order_sql($field, $direction, $detail_page_id, $recent_days, $stats_ready)
{
    $field = (string)$field;
    if (!in_array($field, pg_sw_form_order_counters(), true)) return null;

    $page = is_scalar($detail_page_id) ? (int)$detail_page_id : 0;
    if ($page <= 0) return '';

    // An average is read by a join: pg_sw_counter_order().
    if ($field === 'comment_rating_average') return '';

    $dir = (strtoupper((string)$direction) === 'ASC') ? 'ASC' : 'DESC';

    // How many members like the record (includes/fn/record_likes.php), counted
    // from the rows: a like belongs to the record, not to the detail page.
    if ($field === 'record_like_count') {
        return pg_record_likes_ready() ? "(SELECT COUNT(*) FROM record_likes pg_ord_l WHERE pg_ord_l.form_id = forms.id) $dir" : '';
    }

    // The same source as the ^^newest_activity_date_and_time^^ token and the
    // classic list's order: submitted_form_info.newest_comment_id. MAX()
    // because the row has no unique key. Compared as integers, with 0 (never
    // '') when there is no row or the comment is gone, so the submitted time
    // stands.
    if ($field === 'newest_activity_date_and_time') {
        return "GREATEST(forms.submitted_timestamp, IFNULL((SELECT MAX(pg_ord_c.created_timestamp)"
             . " FROM submitted_form_info pg_ord_i"
             . " INNER JOIN comments pg_ord_c ON pg_ord_c.id = pg_ord_i.newest_comment_id"
             . " WHERE pg_ord_i.submitted_form_id = forms.id AND pg_ord_i.page_id = '$page'), 0)) $dir";
    }

    // A record's views are those on every page of the form, as they are shown.
    if ($field === 'recent_views' && $stats_ready) {
        $back = pg_sw_recent_views_days($recent_days) - 1;
        return "IFNULL((SELECT SUM(pg_ord_s.views) FROM submitted_form_view_stats pg_ord_s"
             . " WHERE pg_ord_s.submitted_form_id = forms.id"
             . " AND pg_ord_s.view_date >= DATE_SUB(CURDATE(), INTERVAL $back DAY)), 0) $dir";
    }

    if ($field !== 'number_of_comments') return "IFNULL(" . pg_record_views_sql() . ", 0) $dir";
    return "IFNULL((SELECT MAX(pg_ord_i.number_of_comments) FROM submitted_form_info pg_ord_i"
         . " WHERE pg_ord_i.submitted_form_id = forms.id AND pg_ord_i.page_id = '$page'), 0) $dir";
}

// A record statistic as a list's order: the terms (`sql`), the join they read
// and `last`, the terms that settle a tie after the list's second order.
// null when $field is none of them, array() when it is but gives no order.
//
// The star rating (pg_comment_record_ratings_sql()) is worked out once for
// all records and joined, one row a record: a member's newest rating alone
// counts, which one subquery a record could only find by reading its thread
// again for every comment. A record nobody rated stands last in both
// directions; equal averages go by the number of ratings, then the newest
// record.
function pg_sw_counter_order($field, $direction, $detail_page_id, $recent_days, $stats_ready, $alias)
{
    $sql = pg_sw_counter_order_sql($field, $direction, $detail_page_id, $recent_days, $stats_ready);
    if ($sql === null) return null;
    if ($field !== 'comment_rating_average') return ($sql === '') ? array() : array('sql' => $sql, 'join' => '', 'last' => '');

    $page = is_scalar($detail_page_id) ? (int)$detail_page_id : 0;
    if ($page <= 0) return array();

    $dir = (strtoupper((string)$direction) === 'ASC') ? 'ASC' : 'DESC';
    return array(
        'sql'  => "($alias.average IS NULL) ASC, $alias.average $dir, $alias.number DESC",
        'join' => "LEFT JOIN (" . pg_comment_record_ratings_sql($page) . ") AS $alias ON $alias.item_id = forms.id",
        'last' => 'forms.submitted_timestamp DESC, forms.id DESC',
    );
}

// The record a form_item_view widget showed on this request, for
// get_page.php to count once the page has been sent.
//   null  — read: array() or array('form_id' => …, 'page_id' => …)
//   false — clear
//   ints  — register, when nothing is registered yet and both are positive;
//           the first record wins, as in pg_track_content()
function pg_sw_record_view_seen($form_id = null, $page_id = null)
{
    static $seen = array();

    if ($form_id === false) {
        $seen = array();
        return $seen;
    }

    if ($form_id !== null) {
        $form_id = (int)$form_id;
        $page_id = (int)$page_id;
        if (!$seen && $form_id > 0 && $page_id > 0) {
            $seen = array('form_id' => $form_id, 'page_id' => $page_id);
        }
    }

    return $seen;
}

// Whether a registered record view counts: a record and a page, a GET
// (link checkers' HEAD and form posts are not reads) and a person, not an
// automated client (pg_request_is_automated()) nor staff who act as a
// customer.
function pg_sw_should_count_record_view($seen, $method, $automated)
{
    if (!is_array($seen) || empty($seen['form_id']) || empty($seen['page_id'])) return false;
    if ((int)$seen['form_id'] <= 0 || (int)$seen['page_id'] <= 0) return false;
    if (strtoupper((string)$method) !== 'GET') return false;
    return !$automated && !pg_consent_staff_session($_SESSION['software'] ?? null);
}

// Query parameter names a list filter may not read its value from: the
// software reads them itself on public pages, several with side effects
// (t and a store a tracking or affiliate code in the session and a cookie,
// o a special-offer code, rss/pdf/email/icalendar switch the output,
// pg_lang the language, highlight marks text, send_to redirects), and the
// widgets read the rest (page_number, query, r, ...; the comments widget
// comments, comment, comments_page and reply_to, and add_comment.php's
// redirect adds comment= to every page). The names starting with utm_ or
// pg_ are refused in pg_sw_url_param_name(). The editor keeps a copy
// (_SW_URL_PARAM_RESERVED in style_designer.js); a test compares them.
// A designed form control's _cf.url_param obeys the same names.
function pg_sw_url_param_reserved()
{
    return array(
        'page', 'page_number', 'query', 'r', 'rss', 'pdf', 'icalendar', 'email',
        'edit', 'edit_theme', 'edit_submitted_form', 'theme_id', 'from', 'logged_out',
        'send_to', 'mode', 'name', 'local', 't', 'a', 'o', 'k', 'sig', 'secure_mode',
        'highlight', 'preview_auto_dialog', 'pg_lang', 'id', 'date', 'view', 'cat',
        'pid', 'pmin', 'pmax', 'sort', 'stock', 'q', 'search', 'calendar_id',
        'recurrence_number', 'folder_id', 'comments', 'comment', 'comments_page', 'reply_to',
        'order_id', 'oid', 'cancelled', 'token', 'password', 'add_watcher', 'connect_to_contact',
        'comment_replies', 'comment_edit', 'comment_delete',
    );
}

// The query parameter a list filter reads its value from, as stored in the
// filter's dynamic_value_attribute: lower case, a letter first, then letters,
// digits and underscores, at most 32 characters, not reserved. '' when the
// name cannot be used; such a filter is left out.
function pg_sw_url_param_name($name)
{
    if (!is_string($name) && !is_int($name)) return '';
    $name = strtolower(trim((string)$name));
    if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name)) return '';
    if (strpos($name, 'utm_') === 0 || strpos($name, 'pg_') === 0) return '';
    if (in_array($name, pg_sw_url_param_reserved(), true)) return '';
    return $name;
}

// The value of query parameter $name in $request, as a list filter compares
// it: a string only (?author[]=x is no value), trimmed, valid UTF-8 without
// control or format characters (C0 and C1 controls, zero-width characters,
// the byte order mark, bidi controls) or line and paragraph separators, at
// most 100 characters. '' when there is none, and the filter is then left
// out.
function pg_sw_url_param_value($request, $name)
{
    if ($name === '' || !is_array($request) || !isset($request[$name]) || !is_string($request[$name])) return '';
    $value = trim($request[$name]);
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', $value)) return '';
    return mb_substr($value, 0, 100, 'UTF-8');
}

// The query parameters a list's URL filters read: the visitor's address,
// except when the page is drawn as an e-mail body, inside another request
// (the SEO pass, the editor's preview) or by the search indexer, where no
// address belongs to the page and every URL filter is left out. The record
// such a render draws (?r=, a reserved name no URL filter reads) stays, as
// the page's record view reads it there too: a list "of the shown record"
// then lists what a visitor of that record's page sees.
function pg_sw_filter_request()
{
    $ctx = pg_sw_render_context();
    if (!empty($ctx['email'])) return array();
    $get = is_array($_GET) ? $_GET : array();
    if (function_exists('pg_seo_rendering') && pg_seo_rendering()) return array_intersect_key($get, array('r' => true));
    if (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true) return array_intersect_key($get, array('r' => true));
    return $get;
}

// The page title of a list page whose URL filters found records: the
// list's filter_title with {value} replaced by the value, text without
// {value} after the value, or the value alone. '' without a value.
function pg_sw_filter_title($pattern, $value)
{
    $value   = (string)$value;
    $pattern = trim((string)$pattern);
    if ($value === '') return '';
    if ($pattern === '') return $value;
    if (strpos($pattern, '{value}') !== false) return str_replace('{value}', $value, $pattern);
    return $value . ' ' . $pattern;
}

// A list's filter_title setting, at most 120 characters, in the language the
// page is served in (the setting is extracted for translation by its name).
function pg_sw_list_filter_title($cfg)
{
    $title = (is_array($cfg) && isset($cfg['filter_title']) && is_string($cfg['filter_title']))
        ? mb_substr(trim($cfg['filter_title']), 0, 120, 'UTF-8') : '';
    if ($title !== '' && function_exists('pg_tr_text')) $title = trim((string)pg_tr_text($title, 'text', 'seo'));
    return $title;
}

// The applied value as ^^__filter_value^^ prints it: escaped once, and its
// carets written as entities so text from the address cannot form another
// ^^token^^ that a later replacement or the sweep would act on.
function pg_sw_filter_value_html($value)
{
    return str_replace('^', '&#94;', h((string)$value));
}

// The query string (without "?") that names a list page: the applied
// address parameters sorted by name, encoded as RFC 3986, then the page
// number under the list's page parameter (`page_param`, else page_number)
// when the list showed a later page and $with_page. '' when neither
// applies: page 1 of a list keeps its bare canonical.
function pg_sw_url_filter_query($state, $with_page = true)
{
    $params = (is_array($state) && isset($state['params']) && is_array($state['params'])) ? $state['params'] : array();
    ksort($params, SORT_STRING);
    $query = $params ? http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';
    $page  = (is_array($state) && isset($state['page_number'])) ? (int)$state['page_number'] : 0;
    $name  = (is_array($state) && isset($state['page_param'])) ? pg_sw_list_page_param(array('page_param' => $state['page_param'])) : 'page_number';
    if ($with_page && $page > 1) $query .= (($query !== '') ? '&' : '') . $name . '=' . $page;
    return $query;
}

// The text ^^__filter_value^^, the page title and the feed's channel title
// give what a list's URL filters applied ($filter_sql, from
// pg_sw_form_list_filter_sql()): the values joined with ", ", only when
// every one was compared with "is equal to", $total_records were found and
// `inexact` is still off. Any text matches "is not equal to", "does not
// contain" or a size comparison ('!' sorts below every date), so such a
// value is never printed. "is equal to" alone proves nothing either: it
// compares under the column's collation, which ignores case, accents,
// zero-width characters and combining marks. The caller therefore sets
// `inexact` unless one of the records it found holds every value byte for
// byte (the `exact` condition). Only text stored in the data is printed,
// so a crafted link cannot put its own words on the page, its title or its
// social card. A reference value prints the label of the record it named
// (`labels`), also text found in the data; an account's number has an empty
// one and prints nothing. '' otherwise.
function pg_sw_url_filter_value($filter_sql, $total_records)
{
    if (!pg_sw_url_filter_found($filter_sql, $total_records)) return '';
    $labels = (isset($filter_sql['labels']) && is_array($filter_sql['labels'])) ? $filter_sql['labels'] : array();
    $values = array();
    foreach ($filter_sql['params'] as $name => $value) {
        $text = isset($labels[$name]) ? (string)$labels[$name] : (string)$value;
        if ($text !== '') $values[] = $text;
    }
    return implode(', ', $values);
}

// Whether the values a list took from the address name records it found, as
// stored: what has_filter_value tells, also for a value that prints nothing.
function pg_sw_url_filter_found($filter_sql, $total_records)
{
    if (!is_array($filter_sql) || empty($filter_sql['params']) || !is_array($filter_sql['params'])) return false;
    return empty($filter_sql['inexact']) && (int)$total_records > 0;
}

// The page number a list adds to the page's canonical: the later page it
// showed, when it is not being searched (a searched page 2 is not page 2
// of the list) and showed the page the address asked for (a page past the
// last one is clamped to it, and that page is not this address). Every
// later page is its own address, with or without an address value. 0
// otherwise.
function pg_sw_url_filter_page($filter_sql, $request, $current_page, $total_pages, $search_active, $page_param = 'page_number')
{
    if ($search_active) return 0;
    $current_page = (int)$current_page;
    if ((int)$total_pages <= 1 || $current_page <= 1) return 0;
    if (!is_array($request) || !isset($request[$page_param]) || !is_scalar($request[$page_param])) return 0;
    return ((int)$request[$page_param] === $current_page) ? $current_page : 0;
}

// Whether a URL-filtered list page stays out of search engines: a value
// applied whose list found nothing, or one compared other than "is equal
// to" (any text then shows some records). The bare page is unaffected.
function pg_sw_url_filter_noindex($state)
{
    if (!is_array($state) || empty($state['params'])) return false;
    return !empty($state['empty']) || !empty($state['inexact']);
}

// What the page's lists took from its address, for the head the page gets
// after its widgets are drawn (canonical, title, robots, feed link).
// get_page_content() resets it (false) before its widget pass; a list adds
// an array: its applied parameters (the first value of a name wins),
// whether one was compared inexactly, whether it found no record, its
// title, whether that title is the list's own filter_title
// (`title_configured`), and the page number it showed (with `page_param`
// when the list pages under a name of its own). An e-mail body and a
// render inside another request (SEO pass, preview) add nothing.
// Several lists on one page may read the same address (an archive and a
// "most read" box): the page is `empty` only when every list that applied a
// value found nothing, `inexact` and the title come only from lists that
// found records, and the first configured title wins over a bare value.
// Returns the state.
function pg_sw_url_filter_state($add = null)
{
    static $state = null;
    $blank = array('params' => array(), 'inexact' => false, 'empty' => false, 'title' => '', 'title_configured' => false, 'page_number' => 0);
    if ($state === null || $add === false) $state = $blank;
    if (!is_array($add)) return $state;

    $ctx = pg_sw_render_context();
    if (!empty($ctx['email']) || (function_exists('pg_seo_rendering') && pg_seo_rendering())) return $state;

    $params = (isset($add['params']) && is_array($add['params'])) ? $add['params'] : array();
    $first  = !$state['params'];
    foreach ($params as $name => $value) {
        if (!isset($state['params'][$name])) $state['params'][$name] = (string)$value;
    }
    $found = $params && empty($add['empty']);
    if ($params) $state['empty'] = $first ? !$found : ($state['empty'] && !$found);
    if ($found && !empty($add['inexact'])) $state['inexact'] = true;
    $title      = ($found && isset($add['title'])) ? (string)$add['title'] : '';
    $configured = !empty($add['title_configured']);
    if ($title !== '' && ($state['title'] === '' || ($configured && !$state['title_configured']))) {
        $state['title']            = $title;
        $state['title_configured'] = $configured;
    }
    if ($state['page_number'] <= 1 && isset($add['page_number']) && (int)$add['page_number'] > 1) {
        $state['page_number'] = (int)$add['page_number'];
        // The list's own page parameter names that page in the canonical.
        if (isset($add['page_param']) && $add['page_param'] !== 'page_number') $state['page_param'] = (string)$add['page_param'];
    }
    return $state;
}

// The later pages the address asked the page's lists for, by page
// parameter: whether a list showed that page (`shown`) and whether one had
// fewer pages than that (`past`). get_page_content() resets it (false)
// before its widget pass and asks pg_sw_list_page_past() after it. A list
// adds array(page_param, requested, pages); a request for page 1 or less,
// an e-mail body and a render inside another request (SEO pass, preview)
// add nothing. Returns the state.
function pg_sw_list_page_requests($add = null)
{
    static $state = array();
    if ($add === false) $state = array();
    if (!is_array($add) || count($add) !== 3) return $state;

    list($param, $requested, $pages) = array_values($add);
    $requested = is_scalar($requested) ? (int)$requested : 0;
    if ($requested <= 1) return $state;

    $ctx = pg_sw_render_context();
    if (!empty($ctx['email']) || (function_exists('pg_seo_rendering') && pg_seo_rendering())) return $state;

    $param = (string)$param;
    if (!isset($state[$param])) $state[$param] = array('shown' => false, 'past' => false);
    if ($requested <= (int)$pages) {
        $state[$param]['shown'] = true;
    } else {
        $state[$param]['past'] = true;
    }
    return $state;
}

// Whether the address asked for a page past the last one: some list had
// fewer pages than the number under its page parameter and no list on the
// page reading that parameter showed it (a short "latest" box beside the
// main list does not make page 3 of the main list a missing page).
function pg_sw_list_page_past($requests)
{
    if (!is_array($requests)) return false;
    foreach ($requests as $one) {
        if (is_array($one) && !empty($one['past']) && empty($one['shown'])) return true;
    }
    return false;
}

// The fields a filter may name on form $custom_form_page_id, keyed by their
// lower-case name: every named field but the information blocks. Read once
// per form and request: every list and filter of a page asks for it.
function pg_sw_filter_form_fields($custom_form_page_id)
{
    static $forms = array();
    $custom_form_page_id = (int)$custom_form_page_id;
    if (isset($forms[$custom_form_page_id])) return $forms[$custom_form_page_id];
    $custom = array();
    $rows = db_items(
        "SELECT id, name, label, type, multiple, office_use_only"
         . (pg_coll_ready() ? ", collection_kind, reference_page_id" : ", '' AS collection_kind, 0 AS reference_page_id")
         . (pg_schema_has('form_fields', 'rules') ? ", IF(rules LIKE '%\"earlier\"%', rules, '') AS rules" : ", '' AS rules") . "
         FROM form_fields
         WHERE page_id = '" . (int)$custom_form_page_id . "'
           AND type != 'information'
           AND name != ''"
    );
    // 'spelled' is the label's slug with its accented letters kept as plain
    // ones ("Prénom" is prenom, where pg_sw_slugify() gives pr_nom), or ''
    // when it says nothing new: an identifier of any field of the form comes
    // first, then the first field spelled so, and a standard name that yields
    // to a form's field never yields to a spelling.
    $taken = pg_sw_form_field_identifiers($rows);
    foreach ((array)$rows as $row) {
        $spelled = pg_sw_slugify(pg_transliterate_to_ascii((string)$row['label']));
        if ($spelled === '' || isset($taken[$spelled]) || pg_sw_form_field_wins($spelled)) $spelled = '';
        else $taken[$spelled] = true;
        $custom[mb_strtolower((string)$row['name'], 'UTF-8')] = $row + array('spelled' => $spelled);
    }
    return $forms[$custom_form_page_id] = $custom;
}

// The filters a form_list_view widget applies to its records: the classic
// form list view's filters (edit_form_list_view.php, form_list_view_filters),
// kept in the widget's system_region_config as `filters`, a list of
//   { field, operator, value, dynamic_value, dynamic_value_attribute }
//
// `field` is a standard field (reference_code, submitter, submitted_date_and_time
// …, see pg_sw_standard_fields()) or the name of one of the form's own fields;
// a form field named like a standard field that yields (pg_sw_form_field_wins())
// is the one compared.
// A filter with a value compares against that value. One without compares
// against its dynamic value, worked out on every request the way the classic
// screen does it (get_dynamic_value()): today, N days ago, the signed-in
// viewer, the viewer's e-mail address. Which dynamic values a field offers
// depends on its type, so the editor lists only those that fit.
//
// A filter naming a field the form no longer has, or an operator outside the
// classic list, is left out of the SQL rather than failing the query, and
// counted: the caller then shows no record (pg_sw_filter_sql_closed()).
// Every filter must match (AND), as on the classic screen.
//
// "Is (not) equal to" an option of a choice field takes the values the
// option had before it was renamed too (pg_cf_option_answers()). An address
// value written as one of them stands in `params` as the option is called
// today; on a field for office use only it stays as asked, so the
// address tells no name it was not given.
//
// Returns the SQL to add to the listing's WHERE, the standard fields it
// reads (name => true) so the caller joins the tables they live in,
// `missing`, how many filters were left out for naming a field the form
// does not have, and `invalid`, how many named a field with an operator
// outside the list (lists and record views fail closed on either). A row
// with no field is blank and counts in neither.
//
// The dynamic value 'url parameter' (lists only) takes the value from the
// query parameter its dynamic_value_attribute names (pg_sw_url_param_name():
// a reserved or malformed name gives no value). $request holds the
// parameters; only the list's render and the list's feed pass one
// (pg_sw_filter_request()). Without a value in it the filter is left out,
// so the list shows every record. With $request null there is no address
// in this context (record views, sitemap, search index, preview): the
// filter is left out and counted in `address`, on which a record view
// closes. A value applied is returned in `params` (name => value), with
// `inexact` set when its operator is not "is equal to". For the values
// compared with "is equal to", `exact` holds the same comparisons byte for
// byte (" AND (...)"): the caller looks for one record that passes them
// before it prints a value (pg_sw_url_filter_value()). Compared by size, a
// value PHP reads as a number but that is not a plain decimal (1e400, .5)
// matches nothing rather than reaching the SQL unquoted. On a collection's
// number field such a value is read with the site's marks first ("400.000"
// is 400000 where the decimal mark is a comma) and one that is no number
// matches nothing; `params` keep it as it was asked. "Is equal to" compares
// the stored text and reads no marks.
//
// A collection's reference field compared with "is (not) equal to" takes
// the record the value names by address name or code
// (pg_coll_reference_lookup(): ?category=news) and compares its code; a
// text box of several codes is compared by membership. An address value
// that names a record prints that record's label (`labels`, name => text)
// instead of the value; the canonical keeps the value.
//
// The dynamic value 'shown record' (lists only) takes the code of the
// record the detail page shows (pg_coll_shown_record_code()): a list of the
// posts whose category is the shown category, or, on reference_code with
// "is not equal to", the other records. On a reference field the code must
// name a complete record of the target form, else the list shows nothing.
// It is not an address filter of the page: no `params`, no label. Without
// a shown record it is left out and without an address counted in
// `address`, as 'url parameter' is.
//
// The dynamic value 'shown record rows' (lists only, on reference_code with
// "is equal to"; its attribute names a rows field) lists the records of
// this form that the shown record's rows field holds, and returns their
// order in `order` (an ORDER BY part put before the list's own). Without a
// shown record, a rows field or a row it lists none; without an address it
// is counted in `address`. Anywhere else it is counted in `invalid`.
function pg_sw_form_list_filter_sql($custom_form_page_id, $filters, $request = null)
{
    $out = array('where' => '', 'tokens' => array(), 'missing' => 0, 'invalid' => 0,
                 'params' => array(), 'inexact' => false, 'address' => 0, 'exact' => '', 'labels' => array(), 'order' => '');
    if (!is_array($filters) || !$filters) return $out;

    $operators = array(
        'contains', 'does not contain', 'is equal to', 'is not equal to',
        'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to',
    );
    $dynamic_values = array(
        'current date', 'current date and time', 'current time', 'days ago',
        'viewer', 'viewers email address', 'url parameter', 'shown record', 'shown record rows',
    );
    $size_operators = array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');
    $standard = pg_sw_standard_fields();
    $custom   = null;
    // The renderer supplies this one itself, so its entry has no SQL; a
    // filter compares the column, which tells two members of one name apart.
    $standard['submitter_user_id']['sql'] = 'forms.user_id';

    // At most 50 filters are applied. A filter past them cannot be applied
    // and is counted in `invalid`, so the set closes rather than showing the
    // records it would hold back.
    foreach (array_values($filters) as $position => $filter) {
        if (!is_array($filter)) continue;
        $field    = isset($filter['field'])    ? trim((string)$filter['field']) : '';
        $operator = isset($filter['operator']) ? (string)$filter['operator']    : '';
        if ($field === '') continue;
        if ($position >= 50 || !in_array($operator, $operators, true)) {
            $out['invalid']++;
            continue;
        }

        $value    = isset($filter['value']) ? (string)$filter['value'] : '';
        $dynamic  = isset($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';
        if (!in_array($dynamic, $dynamic_values, true)) $dynamic = '';

        // The value from the address. A fixed value wins, as it does over
        // every dynamic value.
        $url_param = '';
        $url_value = '';
        $asked_operator = $operator;
        if ($dynamic === 'url parameter') {
            $dynamic = '';
            if ($value === '') {
                if ($request === null) {
                    $out['address']++;
                    continue;
                }
                $attribute = isset($filter['dynamic_value_attribute']) ? $filter['dynamic_value_attribute'] : '';
                $url_param = is_scalar($attribute) ? pg_sw_url_param_name((string)$attribute) : '';
                $value     = pg_sw_url_param_value($request, $url_param);
                if ($value === '') continue;
                $url_value = $value;
            }
        }
        // The record the detail page shows (lists only): its code, compared
        // like a fixed value. Without one the filter is left out, as an
        // address value is; without an address it is counted.
        $shown = false;
        if ($dynamic === 'shown record') {
            $dynamic = '';
            if ($value === '') {
                if ($request === null) {
                    $out['address']++;
                    continue;
                }
                $value = pg_coll_shown_record_code($request);
                if ($value === '') continue;
                $shown = true;
            }
        }
        // The rows of the record the detail page shows (lists only): a
        // condition and an order of its own, never a comparison. A fixed
        // value wins.
        if ($dynamic === 'shown record rows') {
            $dynamic = '';
            if ($value === '') {
                if (mb_strtolower($field, 'UTF-8') !== 'reference_code' || $operator !== 'is equal to') {
                    $out['invalid']++;
                    continue;
                }
                if ($request === null) {
                    $out['address']++;
                    continue;
                }
                $attribute  = isset($filter['dynamic_value_attribute']) ? $filter['dynamic_value_attribute'] : '';
                $rows_field = is_scalar($attribute) ? trim((string)$attribute) : '';
                $shown_code = pg_coll_shown_record_code($request);
                $rows_codes = ($shown_code === '' || $rows_field === '')
                    ? array()
                    : pg_coll_rows_codes(pg_coll_rows_shown_value($custom_form_page_id, $shown_code, $rows_field));
                $rows_sql = pg_coll_rows_list_sql($rows_codes);
                $out['where'] .= $rows_sql['where'];
                if ($out['order'] === '') $out['order'] = $rows_sql['order'];
                continue;
            }
        }
        $dynamic_attribute = isset($filter['dynamic_value_attribute']) ? (int)$filter['dynamic_value_attribute'] : 0;
        $number_field = false;
        // The byte-for-byte twin of an address value's "is equal to", for
        // the `exact` condition.
        $exact_sql = '';

        $use_standard = isset($standard[$field]) && $standard[$field]['sql'] !== '';
        // A form that has its own field for a yielding name compares that
        // field; one known only by its label is not comparable and is
        // skipped as missing, as it was before the standard name existed.
        if ($use_standard && pg_sw_form_yields(array($field => true), $custom_form_page_id)) {
            $use_standard = false;
        }

        if ($use_standard) {
            $operand_1 = $standard[$field]['sql'];
            $type      = $standard[$field]['type'];
            $out['tokens'][$field] = true;
        } else {
            if ($custom === null) $custom = pg_sw_filter_form_fields($custom_form_page_id);
            $key = mb_strtolower($field, 'UTF-8');
            if (!isset($custom[$key])) {
                $out['missing']++;
                continue;
            }

            $field_id = (int)$custom[$key]['id'];
            $type     = (string)$custom[$key]['type'];
            $number_field = pg_coll_field_kind(isset($custom[$key]['collection_kind']) ? $custom[$key]['collection_kind'] : '', $type) === 'number';

            // A length is compared by its seconds. An address value is kept
            // as stored, so ?time=59:07 and ?time=0:59:07 name one page, and
            // printed as a page shows it; one that is no length lists none.
            $unit = pg_duration_unit(pg_coll_field_kind(isset($custom[$key]['collection_kind']) ? $custom[$key]['collection_kind'] : '', $type));
            $duration_sql = ($unit === '') ? '' : pg_duration_filter_sql($field_id, $unit, $operator, $value);
            if ($duration_sql !== '') {
                if ($url_param !== '') {
                    $stored = pg_duration_read($value, $unit, true);
                    $out['params'][$url_param] = ($stored === null) ? $value : $stored;
                    if ($stored !== null) $out['labels'][$url_param] = pg_duration_shown($stored, $unit);
                    if ($operator === 'is equal to') $out['exact'] .= ' AND ' . $duration_sql; else $out['inexact'] = true;
                }
                $out['where'] .= ' AND ' . $duration_sql;
                continue;
            }

            $reference = null;
            if (($operator === 'is equal to' || $operator === 'is not equal to') && $value !== ''
                && pg_coll_field_kind(isset($custom[$key]['collection_kind']) ? $custom[$key]['collection_kind'] : '', $type) === 'reference'
                && !empty($custom[$key]['reference_page_id'])) {
                $reference = pg_coll_reference_lookup((int)$custom[$key]['reference_page_id'], $value);
                // The shown record must be a complete record of the target
                // form, named by its code (the record view reads codes only).
                if ($shown && ($reference === null || $reference['code'] !== $value)) {
                    $out['where'] .= ' AND (TRUE = FALSE)';
                    continue;
                }
                if ($reference !== null) {
                    $value = $reference['code'];
                    if ($url_param !== '' && pg_reference_told($custom[$key]['reference_page_id'], $reference['code'])) $out['labels'][$url_param] = $reference['label'];
                } elseif ($url_param !== '' && $operator === 'is equal to' && pg_coll_reference_code_shaped($value)) {
                    // The code of a deleted or incomplete record, which the
                    // records here still store: the address lists nothing, as
                    // one that never existed, and no code becomes a title.
                    $out['where'] .= ' AND (TRUE = FALSE)';
                }
            }

            // A renamed option: its answers are counted under each value it had.
            $option = null;
            if (($operator === 'is equal to' || $operator === 'is not equal to') && $value !== '' && $reference === null && !empty($custom[$key]['rules'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
                $option = pg_cf_option_answers($custom[$key], pg_cf_option_values($field_id), $value);
            }

            // A multi-select pick list or a check box keeps one row per
            // chosen value, so "is (not) equal to" counts the matching rows
            // and every other operator reads the values joined together —
            // the classic screen's own treatment.
            if ($option !== null) {
                if ($url_param !== '' && $option['today'] !== '') {
                    $exact_sql = pg_cf_option_answers_sql($option, $field_id, 'e', true) . ' > 0';
                    if (empty($custom[$key]['office_use_only'])) $url_value = $option['today'];
                } elseif ($url_param !== '') {
                    // Written otherwise than the option: no answer has it so.
                    $exact_sql = 'TRUE = FALSE';
                }
                $operand_1 = pg_cf_option_answers_sql($option, $field_id, 'e');
                $operator  = ($operator === 'is equal to') ? 'is greater than' : 'is equal to';
                $value     = '0';
                $dynamic   = '';
            } elseif (($type === 'pick list' && (int)$custom[$key]['multiple'] === 1) || $type === 'check box') {
                if ($operator === 'is equal to' || $operator === 'is not equal to') {
                    if ($url_param !== '') {
                        $exact_sql = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') AND (CAST(form_data.data AS BINARY) = CAST('" . e($value) . "' AS BINARY))) > 0";
                    }
                    $operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') AND (form_data.data = '" . e($value) . "'))";
                    $operator  = ($operator === 'is equal to') ? 'is greater than' : 'is equal to';
                    $value     = '0';
                    $dynamic   = '';
                } else {
                    $operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id'))";
                }
            } elseif ($reference !== null && $type === 'text box') {
                $operand_1 = pg_coll_reference_holds_sql("(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)", $value);
                if ($url_param !== '') $exact_sql = $operand_1;
                $value     = '1';
                $dynamic   = '';
            } elseif ($type === 'file upload' || $type === 'signature') {
                // The answer is a file (a signature's drawing too, whose
                // form_data.data is always empty): compared by its name.
                $operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
            } else {
                $operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
            }
        }

        if ($value !== '') {
            // Dates are compared as stored (YYYY-MM-DD, YYYY-MM-DD HH:MM:SS).
            // The editor's date inputs already write that; a value typed in
            // the site's own date format is converted the classic way. An
            // address value compared with "is equal to" is kept in the
            // stored form, so 31.12.2024 names the page ?date=2024-12-31 and
            // prints the stored text.
            if ($type === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}$/', $value)) {
                $value = (string)prepare_form_data_for_input(str_replace('.', '-', $value), 'date');
                if ($url_param !== '' && $asked_operator === 'is equal to') $url_value = $value;
            } elseif ($type === 'date and time') {
                $value = str_replace('T', ' ', $value);
                if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) $value .= ':00';
                if ($url_param !== '' && $asked_operator === 'is equal to') $url_value = $value;
            }
            $operand_2 = $value;
        } elseif ($dynamic !== '') {
            $operand_2 = (string)get_dynamic_value($dynamic, $dynamic_attribute);
        } else {
            $operand_2 = '';
        }

        if ($url_param !== '') {
            $out['params'][$url_param] = $url_value;
            // An account's number names the page but is never printed.
            if ($field === 'submitter_user_id') $out['labels'][$url_param] = '';
            if ($asked_operator !== 'is equal to') {
                $out['inexact'] = true;
            } else {
                if ($exact_sql === '') {
                    $exact_sql = "CAST(IFNULL(" . $operand_1 . ", '') AS BINARY) = CAST('" . e((string)$operand_2) . "' AS BINARY)";
                }
                $out['exact'] .= ' AND (' . $exact_sql . ')';
            }
            // prepare_sql_operation() leaves a numeric operand of a size
            // comparison unquoted; only a plain decimal may go that way.
            // Checked on the operand it receives: a date-and-time value has
            // had its T replaced by then ('1e400T' became '1e400 ').
            $operand_2 = (string)$operand_2;
            if ($number_field && in_array($asked_operator, $size_operators, true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');
                $separators = pg_number_separators();
                $number     = pg_import_cell_number($operand_2, ($separators['decimal'] === ',') ? '.' : ',');
                $operand_2  = ($number === null) ? '' : (string)pg_coll_number_value($number);
                if ($operand_2 === '') {
                    $out['where'] .= ' AND (TRUE = FALSE)';
                    continue;
                }
            }
            if (in_array($asked_operator, $size_operators, true) && is_numeric($operand_2)
                && !preg_match('/^-?\d{1,15}(\.\d{1,6})?$/', $operand_2)) {
                $out['where'] .= ' AND (TRUE = FALSE)';
                continue;
            }
        }

        // A record without the number is neither below nor above one: its
        // empty text would be compared as 0.
        $answered = ($number_field && in_array($operator, $size_operators, true) && is_numeric($operand_2))
            ? "IFNULL(" . $operand_1 . ", '') != '' AND " : '';

        $out['where'] .= ' AND (' . $answered . prepare_sql_operation($operator, $operand_1, $operand_2) . ')';
    }

    return $out;
}

// Whether a set of filters, as pg_sw_form_list_filter_sql() returned it,
// shows no record at all. A filter that names a field the form no longer
// has (renamed or deleted) or an operator outside the list cannot be
// applied, and leaving it out would show the records it holds back: a
// "Status is equal to Published" list would list the drafts. So the list,
// its feeds, the sitemap and the search index show none, as the record view
// does. $record_view also closes on a filter valued from the page address,
// which a record view never reads; a list leaves such a filter out when the
// address carries no value (`address` counts only the contexts without one).
function pg_sw_filter_sql_closed($filter_sql, $record_view = false)
{
    if (!is_array($filter_sql)) return false;
    $missing = isset($filter_sql['missing']) ? (int)$filter_sql['missing'] : 0;
    $invalid = isset($filter_sql['invalid']) ? (int)$filter_sql['invalid'] : 0;
    $address = isset($filter_sql['address']) ? (int)$filter_sql['address'] : 0;
    if ($missing > 0 || $invalid > 0) return true;
    return $record_view && $address > 0;
}

// Whether the signed-in user may edit every record of a list's form: a staff
// role, or edit access to the form's folder. The caller asks first whether
// somebody is signed in.
function pg_sw_list_viewer_edits($custom_form_page_id)
{
    if (defined('USER_ROLE') && USER_ROLE < 3) return true;
    $folder_id = db_value("SELECT page_folder FROM page WHERE page_id = '" . e($custom_form_page_id) . "'");
    return function_exists('check_edit_access') && pg_page_edit_access($custom_form_page_id, $folder_id) === true;
}

// Render a system widget's form_list_view. Loop-area aware:
//
//   1. _split_widget_tree pulls the loop_area out of the tree (replaced by a marker).
//   2. Static portion of the tree is rendered ONCE — search box, header, pagination,
//      empty-state messages, etc. live here.
//   3. Loop_area's children are compiled into a per-record template; each submitted_form
//      gets a clone with ^^token^^ placeholders replaced.
//   4. The accumulated loop output is str_replace'd into the static HTML at the marker.
//
// If the widget has NO loop_area (legacy / non-loop widgets), the entire tree is
// treated as the per-record template (old behavior preserved for backwards-compat).
//
// Tokens supported (per record):
//   ^^{form_field.name}^^   — value from form_data.data for the field with that name
//   ^^{form_field.label}^^  — also matched (case-insensitive + slugified variants)
//   ^^{standard_field}^^    — every field pg_sw_standard_fields() carries, i.e. the
//                             same registry the classic form list view resolves
//                             against: reference_code, submitted_date_and_time,
//                             submitter, number_of_comments, newest_comment …,
//                             plus form_item_view (the detail link),
//                             submitted_form_id, submitter_user_id and
//                             submitter_name (the contact's name, for a
//                             public byline; submitter is the username)
//
// A date or date-and-time field takes an optional format suffix, as on the
// classic screens: ^^submitted_date_and_time^^%%d.m.Y%% or %%relative%%.
//
// Config (`system_region_config`) keys used here:
//   items_per_page      int (default 10, max 500)
//   max_results         int (default 0 = no cap, max 100000): the records a
//                       visitor can page through
//   search_enabled      bool (default false)
//   search_fields       array<string>  form_fields.name tokens to search on,
//                                      and columns of the record itself, e.g.
//                                      reference_code (pg_sw_list_search_columns()),
//                                      for a visitor where the list shows them
//                                      (pg_sw_list_search_reads())
//   empty_message       string         shown when no records match (default: the
//                                      translated "No records found."); a search
//                                      that finds nothing says so instead
//                                      (pg_sw_form_list_empty_message())
//   order_by_field      string  submitted_date_and_time | submitted_form_id |
//                               number_of_views | number_of_comments |
//                               recent_views | newest_activity_date_and_time |
//                               comment_rating_average | record_like_count |
//                               form_fields.name (the record statistics need
//                               detail_page_id, whose counters and newest
//                               comment they read: pg_sw_counter_order())
//   order_by_direction  ASC | DESC (default DESC)
//   order_by_2_field, order_by_2_direction — the second order, same values
//   order_recent_days   int 1-180 (default 7): the recent_views window,
//                       today and the days before it
//   filters             list  the classic form list view's filters, see
//                             pg_sw_form_list_filter_sql()
//   one_per_submitter   bool (default false): each signed-in submitter's
//                       newest record only, see
//                       pg_sw_form_list_one_per_submitter_sql()
//   filter_title        string the page title while a value from the address
//                             is applied with "is equal to" and records
//                             match; {value} stands
//                             for the value (pg_sw_filter_title())
//
// A filter whose dynamic value is 'url parameter' reads its value from the
// visitor's address (?author=Jane), for archive pages. ^^__filter_value^^
// prints the applied values when each was compared with "is equal to" and
// records match; the visibility flags has_filter_value (that case) and
// no_filter_value (no value applied) tell the states apart; the page's
// head follows them through pg_sw_url_filter_state().
//
// ^^__result_count^^ prints, in the surround and in every row, how many
// complete records the list matched (its filters, the visitor's search and
// the viewer filter), capped at max_results like the classic list's "Found
// N results", grouped with the site's separators. The flags has_records and
// no_records follow that number. A list whose loop area is empty but whose
// surround is not (a "1,284 topics" strip) runs only the count and returns
// the surround, without rows or pagination.
//
// URL parameters (shared across the page — if multiple system widgets render on
// the same page they share `page_number` / `query` state; cleaner URLs at the
// cost of per-widget independence):
//   page_number   page index (1-based); a list with a `page_param` of its own
//                 pages under that name instead (pg_sw_list_page_param())
//   query         search query string
//
// `offset` skips that many matched records before the first row; the count,
// the pages and max_results all start after them. ^^__page_number^^,
// ^^__page_count^^, ^^__prev_page_url^^, ^^__next_page_url^^ and the flags
// has_prev_page, has_next_page, has_more_pages describe the pages
// (pg_sw_list_paging()).
//
// NOTE: We deliberately avoid the bare key `page` because Pinegrap's router
// uses `$_GET['page']` as the URL slug (set by .htaccess rewrite). A
// pagination link of the form `?page=2` would overwrite the slug and break
// routing entirely. Match the legacy form_list_view's `page_number` instead.
/**
 * The form list's empty-state words: a search that matched nothing says so
 * (the list itself may hold records); otherwise the configured message, or
 * "No records found." when none is set.
 *
 * @param  mixed $configured    the widget's empty_message setting
 * @param  bool  $search_active a search query is applied
 * @return string Plain text.
 */
function pg_sw_form_list_empty_message($configured, $search_active)
{
    if ($search_active) {
        return lang('Nothing matched your search. Try fewer or different words.');
    }
    $configured = is_string($configured) ? $configured : '';

    return ($configured !== '') ? $configured : lang('No records found.');
}

/**
 * The form list's "newest record per submitter" condition: with the
 * one_per_submitter option on, a record of a signed-in submitter
 * (forms.user_id > 0) is listed only when no newer complete record of the
 * same form has the same submitter, so a member who sent the form again
 * shows once, with the newest record. Records without a submitter
 * (user_id 0) are never collapsed. The condition looks at every complete
 * record of the form, before the list's filters, the visitor's search and
 * the viewer filter, which then apply to what is left: an older record
 * never stands in for a newer one those hold back, and the count and the
 * pages number the cards shown.
 *
 * @param  array $cfg the widget's system_region_config
 * @return string An " AND (...)" fragment over the unaliased forms table,
 *                or '' when the option is off.
 */
function pg_sw_form_list_one_per_submitter_sql($cfg)
{
    if (!is_array($cfg) || empty($cfg['one_per_submitter'])) return '';

    return " AND (forms.user_id = 0 OR NOT EXISTS (SELECT 1 FROM forms newer_form
                  WHERE newer_form.page_id = forms.page_id
                    AND newer_form.complete = 1
                    AND newer_form.user_id = forms.user_id
                    AND newer_form.id > forms.id))";
}

/**
 * The condition that leaves out of a list the records of cancelled orders
 * and of tickets given back (includes/fn/order_made_state.php), so a list of
 * attendees names nobody who does not come. The list's "Cancelled and given
 * back tickets" setting (cancelled_tickets) keeps them.
 *
 * @param array $cfg                 the widget's system_region_config
 * @param int   $custom_form_page_id the list's form
 * @return string An " AND (...)" fragment over the unaliased forms table, or
 *                '' when nothing is left out.
 */
function pg_sw_form_list_attendees_sql($cfg, $custom_form_page_id)
{
    if (!empty($cfg['cancelled_tickets']) || ((int)$custom_form_page_id <= 0)) return '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
    return pg_order_made_attendees_sql(array((int)$custom_form_page_id));
}

/**
 * The Reference field a list is sorted by, for the visitor of this request:
 * pg_sw_list_search_visitor_references() of one field.
 *
 * @param int    $custom_form_page_id the list's form
 * @param int    $field_id
 * @param string $collection_kind     form_fields.collection_kind
 * @return array|null row of field, form, title, shown; null for a field that
 *                    is no reference or names records without a title
 */
function pg_sw_list_sort_reference($custom_form_page_id, $field_id, $collection_kind)
{
    if ((string)$collection_kind !== 'reference') return null;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');
    $references = pg_sw_list_search_visitor_references($custom_form_page_id, array((int)$field_id));

    return $references ? $references[0] : null;
}

/**
 * The ORDER BY part (and join) of a form_list sorted by one form field. A
 * check box, or a pick list that allows several values, keeps one form_data
 * row per chosen value, so a join would list the record once per value:
 * those sort by their values joined in a subquery, as the classic list view
 * does (get_form_list_view.php). A collection's number field sorts as a
 * number, empty ones last. A Reference field sorts by the title of the
 * record it names, which the page prints, not by the stored code. Pure.
 *
 * @param string     $alias      the form_data alias (sort_data, sort_data2)
 * @param int        $field_id
 * @param string     $type       form_fields.type
 * @param int|string $multiple   form_fields.multiple
 * @param string     $collection_kind form_fields.collection_kind
 * @param string     $direction  ASC or DESC
 * @param array|null $reference  pg_sw_list_sort_reference() of the field
 * @param array      $earlier    pg_sw_list_sort_earlier() of the field: a
 *                               renamed option sorts by its value of today
 * @return array array('sql' => ORDER BY part, 'join' => '' or a LEFT JOIN)
 */
function pg_sw_form_list_field_order($alias, $field_id, $type, $multiple, $collection_kind, $direction, $reference = null, $earlier = array())
{
    $alias     = preg_replace('/[^a-z0-9_]/i', '', (string)$alias);
    $field_id  = (int)$field_id;
    $direction = (strtoupper((string)$direction) === 'ASC') ? 'ASC' : 'DESC';
    $type      = (string)$type;

    if ($type === 'check box' || ($type === 'pick list' && (int)$multiple === 1)) {
        if ($reference) {
            return array(
                'sql'  => "(SELECT GROUP_CONCAT({$alias}_named.title ORDER BY $alias.id ASC SEPARATOR ', ') FROM form_data $alias"
                        . " INNER JOIN " . pg_sw_list_reference_titles_sql($reference) . " {$alias}_named ON {$alias}_named.code = LEFT($alias.data, 240)"
                        . " WHERE ($alias.form_id = forms.id) AND ($alias.form_field_id = '$field_id')) $direction",
                'join' => '',
            );
        }
        return array(
            'sql'  => "(SELECT GROUP_CONCAT(" . ($earlier ? pg_cf_option_today_sql("$alias.data", $earlier) : "$alias.data") . " ORDER BY $alias.id ASC SEPARATOR ', ') FROM form_data $alias"
                    . " WHERE ($alias.form_id = forms.id) AND ($alias.form_field_id = '$field_id')) $direction",
            'join' => '',
        );
    }

    $join = "LEFT JOIN form_data $alias
                   ON $alias.form_id = forms.id
                  AND $alias.form_field_id = '$field_id'";

    if ($reference) {
        // A text box may hold several codes joined by commas: the first counts.
        // Cut as pg_sw_list_reference_titles_sql() cuts it, the value is looked
        // up by key; the longtext column cannot be.
        $code = ($type === 'text box') ? "LEFT(TRIM(SUBSTRING_INDEX($alias.data, ',', 1)), 240)" : "LEFT($alias.data, 240)";
        return array(
            'sql'  => "{$alias}_named.title $direction",
            'join' => $join . " LEFT JOIN " . pg_sw_list_reference_titles_sql($reference) . " {$alias}_named ON {$alias}_named.code = $code",
        );
    }
    if (pg_coll_field_kind((string)$collection_kind, $type) === 'number') {
        return array('sql' => pg_coll_number_order_sql($alias, $direction), 'join' => $join);
    }
    $unit = pg_duration_unit(pg_coll_field_kind((string)$collection_kind, $type));
    if ($unit !== '') {
        return array('sql' => pg_duration_order_sql($alias, $unit, $direction), 'join' => $join);
    }

    return array('sql' => ($earlier ? pg_cf_option_today_sql("$alias.data", $earlier) : "$alias.data") . " $direction", 'join' => $join);
}

// The earlier values of a field's renamed options, for the order by it
// (pg_cf_option_earlier()); empty for a field without one. $field: a
// form_fields row (type, rules). Pure.
function pg_sw_list_sort_earlier($field)
{
    if (strpos((string)($field['rules'] ?? ''), '"earlier"') === false) return array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
    return pg_cf_option_earlier($field);
}

// The value conditions of a record widget's tree on a renamed option, each
// written with the option's value of today, as its answers are printed.
function pg_sw_option_conditions(&$tree, $custom_form_page_id)
{
    if (strpos((string)json_encode($tree), '"show_if') === false) return;
    $fields = array_filter(pg_sw_filter_form_fields($custom_form_page_id), function ($field) { return !empty($field['rules']); });
    if (!$fields) return;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
    pg_cf_option_tree_today($tree, pg_cf_option_tokens($fields));
}

function _render_system_widget_form_list($custom_form_page_id, $tree_json, $widget_id, $cfg = array())
{
    $custom_form_page_id = (int)$custom_form_page_id;
    $widget_id           = (int)$widget_id;
    if ($custom_form_page_id <= 0 || $tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    // ── Resolve config values with defaults ───────────────────────────────
    $items_per_page = isset($cfg['items_per_page']) ? (int)$cfg['items_per_page'] : 10;
    if ($items_per_page <= 0)  $items_per_page = 10;
    if ($items_per_page > 500) $items_per_page = 500;

    // Outer dataset cap. 0 / missing = unlimited. Capped at 100k to keep
    // pathological values from killing the server even if config is tampered.
    $max_results = isset($cfg['max_results']) ? (int)$cfg['max_results'] : 0;
    if ($max_results < 0) $max_results = 0;
    if ($max_results > 100000) $max_results = 100000;

    $search_enabled = !empty($cfg['search_enabled']);
    $search_fields  = (isset($cfg['search_fields']) && is_array($cfg['search_fields'])) ? $cfg['search_fields'] : array();

    // search_width → Bootstrap utility class on the search wrapper. Whitelisted
    // so config tampering can't inject arbitrary classes.
    $search_width_map = array(
        'full'    => 'w-100',
        'half'    => 'w-50',
        'quarter' => 'w-25',
        'auto'    => 'w-auto',
    );
    $search_width_key = (isset($cfg['search_width']) && isset($search_width_map[$cfg['search_width']]))
                            ? $cfg['search_width'] : 'full';
    $search_width_cls = $search_width_map[$search_width_key];

    // Placeholder text for the search input. Empty config falls back to the translated "Search...".
    $search_label = (isset($cfg['search_label']) && is_string($cfg['search_label']) && $cfg['search_label'] !== '')
                        ? mb_substr($cfg['search_label'], 0, 100, 'UTF-8')
                        : (string)lang('Search...');

    $empty_message  = (isset($cfg['empty_message']) && is_string($cfg['empty_message'])) ? $cfg['empty_message'] : '';

    $order_by_field    = isset($cfg['order_by_field']) ? (string)$cfg['order_by_field'] : 'submitted_date_and_time';
    $order_by_direction = (isset($cfg['order_by_direction']) && strtoupper($cfg['order_by_direction']) === 'ASC') ? 'ASC' : 'DESC';

    // viewer_filter family. Sub-toggles default to true once the parent is on,
    // mirroring the legacy form_list_view defaults.
    $viewer_filter           = !empty($cfg['viewer_filter']);
    $viewer_filter_submitter = isset($cfg['viewer_filter_submitter']) ? !empty($cfg['viewer_filter_submitter']) : true;
    $viewer_filter_watcher   = isset($cfg['viewer_filter_watcher'])   ? !empty($cfg['viewer_filter_watcher'])   : true;
    $viewer_filter_editor    = isset($cfg['viewer_filter_editor'])    ? !empty($cfg['viewer_filter_editor'])    : true;

    $offset_records = pg_sw_list_offset($cfg);

    // ── URL params ────────────────────────────────────────────────────────
    // The search text is page-wide; the page number too unless the list
    // pages under a name of its own.
    $page_param     = pg_sw_list_page_param($cfg);
    $query_param    = 'query';
    $requested_page = isset($_GET[$page_param]) ? $_GET[$page_param] : null;
    // The parameters the URL filters read; none in an e-mail or a preview.
    $request      = pg_sw_filter_request();
    // The rows of the shown record drawn for its site search entry: every
    // row its pages lead to at once, no field for office use only, and
    // nothing at all without a row.
    $index_rows = defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true && pg_coll_rows_lists_shown(isset($cfg['filters']) ? $cfg['filters'] : array());
    if ($index_rows) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');
        $items_per_page = 500;
    }
    $search_query = ($search_enabled && isset($_GET[$query_param]) && is_scalar($_GET[$query_param])) ? trim((string)$_GET[$query_param]) : '';
    if (mb_strlen($search_query, 'UTF-8') > 100) $search_query = mb_substr($search_query, 0, 100, 'UTF-8');

    // Decode + split the widget tree into static + loop-template halves.
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';
    // Messages: liveform 'form_list_view', as on the legacy page (a record
    // deleted from its item view leaves its notice there). An unnamed node
    // would print and use up every form's messages on the page.
    _pg_inject_messages_node($tree_decoded, 'form_list_view');
    // "Show only when" is resolved once the count is known.
    // Only the flags a list evaluates are marked: a flag from another widget
    // type (a pasted record block's record_found) leaves its element drawn,
    // as lists did before they had flags of their own.
    _pg_sw_mark_visibility($tree_decoded, array('has_filter_value', 'no_filter_value', 'has_records', 'no_records', 'has_prev_page', 'has_next_page', 'has_more_pages'));
    pg_sw_record_href_bindings($tree_decoded);
    pg_sw_option_conditions($tree_decoded, $custom_form_page_id);
    // Links to another page with the record's values: a token each, and
    // their pages read once, before the surround and the rows are drawn.
    // Outside the rows (the surround, an empty list) such a link opens the
    // bare page, never the current address.
    $page_links = pg_sw_page_link_bindings($tree_decoded);
    pg_sw_page_link_resolve($page_links);
    $page_link_bare = pg_sw_page_link_values($page_links, array(), array(), array());
    // Fields of the records a record points at: a token each, filled per
    // row once the rows are read (includes/fn/collections.php).
    $refs = pg_coll_ref_bindings($tree_decoded);
    $split = _split_widget_tree($tree_decoded, true);

    // Render the loop template (per-record). If no loop_area was found, fall back to
    // rendering the whole tree as the template (legacy widgets without a loop_area).
    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree_decoded, 0, 0));
        $static_html   = '';  // no static surround — output is purely the loop
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }

    // ── Resolve order_by field to a SQL clause (whitelist!) ───────────────
    // Built-ins map to forms.* columns; otherwise the value must match a real
    // form_fields.name for THIS form_pid — anything else falls back to the
    // safe default (submitted_timestamp). No raw user input ever hits SQL.
    //
    // Resolves a single token to {sql, join_alias} with optional secondary
    // sort-data join. Returns null for "no contribution" (empty/invalid input).
    $_resolve_order = function ($field, $direction, $alias) use ($custom_form_page_id, $cfg) {
        if ($field === '' || $field === null) return null;
        if ($field === 'submitted_form_id') {
            return array('sql' => "forms.id $direction", 'join' => '');
        }
        if ($field === 'submitted_date_and_time') {
            return array('sql' => "forms.submitted_timestamp $direction", 'join' => '');
        }
        // A record statistic (counter or newest activity), read for the
        // list's detail page. It wins over a form field of the same name;
        // without a detail page it gives no order (the date order then
        // applies) and no form field is tried.
        $counter = pg_sw_counter_order(
            $field,
            $direction,
            isset($cfg['detail_page_id']) ? $cfg['detail_page_id'] : 0,
            isset($cfg['order_recent_days']) ? $cfg['order_recent_days'] : null,
            pg_sfv_stats_ready(),
            $alias
        );
        if ($counter !== null) return $counter ? $counter : null;
        $row = db_item(
            "SELECT id, type, multiple" . (pg_coll_ready() ? ", collection_kind" : ", '' AS collection_kind")
             . (pg_schema_has('form_fields', 'rules') ? ", rules" : "") . "
             FROM form_fields
             WHERE page_id = '" . e($custom_form_page_id) . "'
               AND name = '" . e($field) . "'
             LIMIT 1"
        );
        $fid = $row ? (int)$row['id'] : 0;
        if ($fid <= 0) return null;
        return pg_sw_form_list_field_order($alias, $fid, (string)$row['type'], $row['multiple'], (string)$row['collection_kind'], $direction,
            pg_sw_list_sort_reference($custom_form_page_id, $fid, $row['collection_kind']), pg_sw_list_sort_earlier($row));
    };

    $order_join   = '';
    $order_parts  = array();
    $primary = $_resolve_order($order_by_field, $order_by_direction, 'sort_data');
    if ($primary) {
        $order_parts[] = $primary['sql'];
        if ($primary['join']) $order_join .= ' ' . $primary['join'];
    } else {
        // Fallback to the safe default if the configured primary is invalid.
        $order_parts[] = "forms.submitted_timestamp $order_by_direction";
    }

    // Secondary sort — cfg key is order_by_2_field; same whitelist guard.
    $order_by_2_field     = isset($cfg['order_by_2_field']) ? (string)$cfg['order_by_2_field'] : '';
    $order_by_2_direction = (isset($cfg['order_by_2_direction']) && strtoupper($cfg['order_by_2_direction']) === 'ASC') ? 'ASC' : 'DESC';
    if ($order_by_2_field !== '') {
        $secondary = $_resolve_order($order_by_2_field, $order_by_2_direction, 'sort_data2');
        if ($secondary) {
            $order_parts[] = $secondary['sql'];
            if ($secondary['join']) $order_join .= ' ' . $secondary['join'];
        }
    }
    // A converted classic list orders numbers as numbers where its page did,
    // and leaves equal records in the order they were sent.
    $classic_row = !empty($cfg['classic_row']);
    if ($classic_row) {
        foreach (array('order_by_numeric', 'order_by_2_numeric') as $i => $numeric) {
            if (!empty($cfg[$numeric]) && isset($order_parts[$i])) $order_parts[$i] = preg_replace('/ (ASC|DESC)$/', ' + 0 $1', $order_parts[$i]);
        }
    }
    if ($primary && !empty($primary['last'])) $order_parts[] = $primary['last'];
    // Final tie-breaker so identical primary/secondary values don't reorder
    // mid-page on subsequent loads.
    $order_parts[] = 'forms.id ' . ($classic_row ? 'ASC' : $order_by_direction);
    $order_by_sql  = implode(', ', $order_parts);

    // ── Resolve search-field tokens to ids (whitelist) ────────────────────
    $search_field_ids = array();
    $search_columns   = array();
    if ($search_enabled && $search_query !== '' && !empty($search_fields)) {
        $clean = array();
        foreach ($search_fields as $f) {
            $f = trim((string)$f);
            if ($f !== '') $clean[] = "'" . e($f) . "'";
        }
        if ($clean) {
            $clean_in = implode(',', $clean);
            $rows = db_items(
                "SELECT id, name, office_use_only FROM form_fields
                 WHERE page_id = '$custom_form_page_id'
                   AND name IN ($clean_in)"
            );
            $search_field_names = array();
            if (is_array($rows)) {
                foreach ($rows as $r) $search_field_names[] = (string)$r['name'];
            }
            // Names that are no field of the form may be columns of the
            // record, its reference code first.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');
            $search_columns = pg_sw_list_search_columns($search_fields, $search_field_names, pg_form_payment_ready());
            $search_reads   = pg_sw_list_search_visitor_reads(
                $search_columns,
                is_array($rows) ? $rows : array(),
                $loop_template,
                $page_links,
                isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0,
                $custom_form_page_id
            );
            $search_columns   = $search_reads['columns'];
            $search_field_ids = $search_reads['field_ids'];
        }
    }
    $search_active = $search_enabled && $search_query !== '' && (!empty($search_field_ids) || !empty($search_columns));

    // ── viewer_filter SQL (audience-based row visibility) ─────────────────
    // Ported from get_form_list_view.php's logic. Three audiences can be
    // ORed: submitter, editor, watcher. Empty/anonymous viewer or all-three-
    // disabled with the parent on => "no rows" (TRUE=FALSE).
    $sql_viewer_filter = '';
    if ($viewer_filter) {
        $all_disabled = !$viewer_filter_submitter && !$viewer_filter_watcher && !$viewer_filter_editor;
        // The visitor (pg_preview_as_viewer()): the sample account of a
        // Preview submitted, edits and watches nothing, so it sees no row.
        $viewer       = pg_preview_as_viewer();
        $logged_in    = $viewer['signed_in'];
        if ($all_disabled || !$logged_in || $viewer['sample']) {
            $sql_viewer_filter = ' AND (TRUE = FALSE) ';
        } else {
            // Editor short-circuit: if the viewer can edit the custom form, they
            // see everything — no per-row audience filter needed.
            $edit_custom_form_access = false;
            if ($viewer_filter_editor) $edit_custom_form_access = pg_sw_list_viewer_edits($custom_form_page_id);

            if (!$viewer_filter_editor || !$edit_custom_form_access) {
                $clauses = array();
                $uid     = $viewer['id'];
                // Only a proven address counts as the submitter's or a watcher's.
                $umail   = pg_proven_email_address($uid, $viewer['email']);

                if ($viewer_filter_submitter) {
                    $clauses[] = "(forms.user_id = '" . e($uid) . "')";
                }
                if ($viewer_filter_editor) {
                    $clauses[] = "(forms.form_editor_user_id = '" . e($uid) . "')";
                }
                if ($viewer_filter_submitter) {
                    // Connect-to-contact email-address field also counts as submitter.
                    $submitter_field_id = db_value(
                        "SELECT id FROM form_fields
                         WHERE page_id = '" . e($custom_form_page_id) . "'
                           AND contact_field = 'email_address'"
                    );
                    if ($submitter_field_id) {
                        $clauses[] = pg_viewer_email_match_sql("(SELECT form_data.data FROM form_data
                                         WHERE form_data.form_id = forms.id
                                           AND form_data.form_field_id = '" . (int)$submitter_field_id . "'
                                         LIMIT 1)", $umail);
                    }
                }
                if ($viewer_filter_watcher) {
                    // Watchers of the configured detail page: a classic form
                    // item view page, or a designed page whose record view
                    // shows this form, with comments and watching on
                    // (pg_sw_list_watcher_page_id()). Without one, the watcher
                    // contribution collapses to FALSE — same as legacy logic.
                    $watcher_page_id = pg_sw_list_watcher_page_id(isset($cfg['detail_page_id']) ? $cfg['detail_page_id'] : 0, $custom_form_page_id);
                    if ($watcher_page_id > 0) {
                        $clauses[] = "(EXISTS (SELECT 1 FROM watchers
                                              WHERE watchers.page_id = '" . (int)$watcher_page_id . "'
                                                AND watchers.item_id = forms.id
                                                AND watchers.item_type = 'submitted_form'
                                                AND ( watchers.user_id = '" . e($uid) . "'
                                                   OR " . pg_viewer_email_match_sql('watchers.email_address', $umail) . " )
                                              LIMIT 1))";
                    } else {
                        $clauses[] = '(TRUE = FALSE)';
                    }
                }
                if ($clauses) {
                    $sql_viewer_filter = ' AND (' . implode(' OR ', $clauses) . ') ';
                }
            }
        }
    }
    // The Preview's case "Empty": the list as it is with no record.
    $sql_viewer_filter .= pg_preview_as_empty_where();

    // ── Filters the designer set (every record must match all of them) ────
    $filter_sql   = pg_sw_form_list_filter_sql($custom_form_page_id, isset($cfg['filters']) ? $cfg['filters'] : array(), $request);
    // A filter that cannot be applied (its field gone, its operator unknown)
    // lists nothing rather than everything it was meant to hold back.
    if (pg_sw_filter_sql_closed($filter_sql)) {
        $filter_sql['where']  = ' AND (0 = 1)';
        $filter_sql['tokens'] = array();
    }
    $filter_where = $filter_sql['where'];
    // A record's rows (dynamic value 'shown record rows') stand in their
    // field's order, before the list's own.
    if (!empty($filter_sql['order'])) $order_by_sql = $filter_sql['order'] . ', ' . $order_by_sql;
    // The Preview's case "Long": the records with the most text first.
    $order_by_sql = pg_preview_as_order('long', '(SELECT COALESCE(SUM(CHAR_LENGTH(form_data.data)), 0) FROM form_data WHERE form_data.form_id = forms.id)') . $order_by_sql;
    // The submitter's older records leave the list before anything else
    // counts them; the address check below reads the same rows.
    $filter_where .= pg_sw_form_list_one_per_submitter_sql($cfg);
    $filter_where .= pg_sw_form_list_attendees_sql($cfg, $custom_form_page_id);
    // The value from the address, printed only once records match it
    // exactly, so the page never repeats text that names nothing in the
    // data.
    $filter_value = '';
    $flags        = array('has_filter_value' => false, 'no_filter_value' => empty($filter_sql['params']));
    $filter_join  = ($filter_where !== '' && $filter_sql['tokens'])
        ? pg_sw_standard_sql($filter_sql['tokens'], isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0, array('reference_code'))
        : array('select' => '', 'join' => '');
    // ^^__result_count^^ and its flags, set once the records are counted.
    $result_count      = 0;
    $result_count_html = '0';
    $paging_tokens     = array();

    // ── Build the optional EXISTS clause for search filtering ─────────────
    $search_where = '';
    if ($search_active) {
        $search_day_format = pg_sw_default_date_format('date');
        $search_references = pg_sw_list_search_visitor_references($custom_form_page_id, $search_field_ids);
        $search_rows = pg_sw_list_search_rows_fields($search_field_ids, pg_coll_field_kinds($custom_form_page_id), 'pg_sw_list_search_title_field');
        $search_text_ids = pg_sw_list_search_text_ids($search_field_ids, pg_coll_field_kinds($custom_form_page_id));
        $search_options = array_filter(pg_sw_filter_form_fields($custom_form_page_id), function ($field) { return !empty($field['rules']); });
        if ($search_options) require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
        $search_found = pg_sw_list_search_conditions($search_query, function ($text) use ($search_field_ids, $search_text_ids, $search_columns, $search_references, $search_rows, $custom_form_page_id, $cfg, $search_day_format, $search_options) {
            $search_or = array();
            if ($search_field_ids) {
                $sf_in  = implode(',', $search_text_ids);
                // A typed backslash, % or _ is a plain character, not a LIKE escape.
                $q_found = pg_list_search_text_sql('fd_q.data', $text);
                // Dates are stored as 2027-03-04 and typed as the page prints them.
                $q_found = pg_sw_list_search_found($q_found, 'fd_q.data', $text, $search_day_format);
                // A renamed option is found by the value the page prints.
                if ($search_options) $q_found = '(' . implode(' OR ', array_merge(array($q_found), pg_cf_option_search_sql($search_options, $search_text_ids, 'fd_q', $text))) . ')';
                $search_or[] = "EXISTS (SELECT 1 FROM form_data fd_q
                          WHERE fd_q.form_id = forms.id
                            AND fd_q.form_field_id IN ($sf_in)
                            AND $q_found)";
                // On a page in another language, a list that includes its records in
                // the translation also finds a record by its translated text; the
                // count and the rows read this one condition.
                $tr_ids = !empty($cfg['translate_records'])
                    ? pg_tr_search_list_records($custom_form_page_id, $search_field_ids, $text)
                    : array();
                if ($tr_ids) $search_or[] = "forms.id IN (" . implode(',', array_map('intval', $tr_ids)) . ")";
            }
            $record_or = $search_columns ? pg_sw_list_search_record_sql($search_columns, $text) : array();
            $title_sql = $search_references
                ? pg_sw_list_search_reference_sql($search_references, pg_list_search_text_sql('title_q.data', $text))
                : array();
            if ($search_rows) {
                $title_sql = array_merge($title_sql, pg_sw_list_search_rows_sql(
                    $search_rows,
                    pg_list_search_text_sql('title_q.data', $text),
                    empty($cfg['translate_records']) ? null : function ($field) use ($text) {
                        return pg_tr_search_list_records($field['form'], array($field['title']), $text);
                    }
                ));
            }
            if (($record_or || $title_sql) && $search_field_ids) {
                $record_or = array_merge($record_or, array_slice($search_or, 1));
                $search_or = array(pg_sw_list_search_union_sql($custom_form_page_id, $sf_in, $q_found, $record_or, $title_sql));
            } elseif ($record_or) {
                $search_or = $record_or;
            }
            return $search_or;
        }, $search_day_format);
        $search_where = ' AND ' . $search_found['where'];
        // What only the words find comes after what holds the text as typed.
        if ($search_found['whole'] !== '') $order_by_sql = $search_found['whole'] . ' DESC, ' . $order_by_sql;
    }

    // ── Build search box HTML (rendered above the loop output) ────────────
    // Preserves all current URL params except the widget-specific page/query
    // so the user keeps their wider page state. Hidden inputs replay the rest.
    $search_html = '';
    if ($search_enabled) {
        $search_html = _pg_sw_search_box_html($query_param, $search_query, $search_label, $search_width_cls, $page_param);
    }

    // Empty-state HTML used when no records match, as an element the
    // records' parent may hold: a search that found nothing says so, not
    // that the list has no records.
    $empty_html = pg_sw_state_message_html(pg_sw_form_list_empty_message($empty_message, $search_active), $split['loop_parent'], 'pg-sw-empty', pg_sw_row_cells($loop_template));
    // A converted classic list holds its page's own words for it.
    if ($classic_row && strpos($tree_json, '"eo_visible_if":"no_records"') !== false) $empty_html = '';

    // The records go where the loop_area was. The search box and the
    // pagination go there too, except into a list or a table: those may
    // hold only their rows, so the two stand before and after it.
    // The surround renders once, outside any record, so no record's values
    // are applied to it — but an identifier left standing there is one the
    // visitor would read, and form_item_view and my_account both sweep theirs.
    // "Show only when" is resolved on the surround before the records go in
    // (the rows come from a template resolved the same way), so the pattern
    // never spans record HTML: a long span would exceed PCRE's backtrack
    // limit and empty the list, and a record's own text could close a span.
    $stitch = function ($rows, $pagination) use ($static_html, $search_html, &$filter_value, &$flags, &$result_count_html, &$paging_tokens, $page_link_bare) {
        if ($static_html === '') return $search_html . $rows . $pagination;
        $html = _pg_sw_resolve_visibility(
            pg_sw_sweep_tokens(_pg_sw_fill_tokens($static_html, array(
                '__filter_value' => pg_sw_filter_value_html($filter_value),
                '__result_count' => $result_count_html,
            ) + $paging_tokens + $page_link_bare)),
            $flags
        );
        if (strpos($html, '<!--pg-loop-before-->') !== false) {
            return str_replace(
                array('<!--pg-loop-before-->', '<!--pg-loop-slot-->', '<!--pg-loop-after-->'),
                array($search_html, $rows, $pagination),
                $html
            );
        }
        return str_replace('<!--pg-loop-slot-->', $search_html . $rows . $pagination, $html);
    };

    // An empty loop area has no record to repeat, but its surround may still
    // print the count, the flags and the search box (a "1,284 topics" strip):
    // such a list runs only the count below and returns before the rows.
    // Taken before "Show only when" is resolved on the template, so a loop
    // area that only a flag empties stays a list with rows and pages.
    // With neither loop nor surround there is nothing to print.
    $loop_empty = ($loop_template === '');
    if ($loop_empty && $static_html === '') return '';

    // ── Count total matching rows (for pagination) ────────────────────────
    $total_records = (int)db_value(
        "SELECT COUNT(*) FROM forms
         {$filter_join['join']}
         WHERE forms.page_id = '$custom_form_page_id'
           AND forms.complete = 1
           $filter_where
           $search_where
           $sql_viewer_filter"
    );
    // The number a visitor can page through, as the classic list's "Found
    // N results" and the search results widget count it: what is left after
    // the offset, capped by max_results.
    $listed_records = max(0, $total_records - $offset_records);
    $result_count = ($max_results > 0) ? min($listed_records, $max_results) : $listed_records;
    $result_count_html = h(pg_format_number($result_count, 0));

    // The pages: a count strip draws no rows, so it has one page at most.
    $total_pages  = $loop_empty ? min(1, $result_count) : (int)ceil($result_count / $items_per_page);
    $current_page = pg_sw_list_current_page($requested_page, $total_pages);
    // A later page the address asked for, shown or past the last one; a
    // count strip draws no pages and has no say.
    if (!$loop_empty && isset($request[$page_param])) {
        pg_sw_list_page_requests(array($page_param, $request[$page_param], $total_pages));
    }
    $paging       = pg_sw_list_paging($page_param, $current_page, $total_pages);
    $paging_tokens = $paging['tokens'];

    // What the address applied, for this list's tokens and flags and for
    // the page's head (canonical, title, robots, feed link).
    // Printed only when it is text found in the data (pg_sw_url_filter_value()):
    // one of the records found must hold every value byte for byte, not
    // only under the column's collation.
    if ($total_records > 0 && $filter_sql['params'] && !$filter_sql['inexact']
        && ($filter_sql['exact'] === '' || !db_value(
            "SELECT 1 FROM forms
             {$filter_join['join']}
             WHERE forms.page_id = '$custom_form_page_id'
               AND forms.complete = 1
               $filter_where
               {$filter_sql['exact']}
               $search_where
               $sql_viewer_filter
             LIMIT 1"
        ))
    ) {
        $filter_sql['inexact'] = true;
    }
    $filter_value = pg_sw_url_filter_value($filter_sql, $total_records);
    $flags = array(
        'has_filter_value' => pg_sw_url_filter_found($filter_sql, $total_records),
        'no_filter_value'  => empty($filter_sql['params']),
        'has_records'      => $result_count > 0,
        'no_records'       => $result_count === 0,
    ) + $paging['flags'];
    // The flags are final: the per-record template is resolved once, before
    // any record is drawn into it.
    $loop_template = _pg_sw_resolve_visibility($loop_template, $flags);
    if ($filter_sql['params']) {
        $list_filter_title = pg_sw_list_filter_title($cfg);
        pg_sw_url_filter_state(array(
            'params'  => $filter_sql['params'],
            'inexact' => $filter_sql['inexact'],
            'empty'   => $total_records === 0,
            'title'   => pg_sw_filter_title($list_filter_title, $filter_value),
            'title_configured' => $list_filter_title !== '',
        ));
    }

    if ($index_rows && $result_count === 0) return '';
    if ($result_count === 0) return $stitch($empty_html, '');
    // A count strip: the head state above is registered, no row is read.
    if ($loop_empty) return $stitch('', '');

    // A later page of a list is its own address (the classic list keeps
    // page_number in its canonical too).
    $url_filter_page = pg_sw_url_filter_page($filter_sql, $request, $current_page, $total_pages, $search_active, $page_param);
    if ($url_filter_page > 0) {
        pg_sw_url_filter_state(array('page_number' => $url_filter_page, 'page_param' => $page_param));
    }
    // The pages run through the $result_count records after the offset, so
    // max_results caps them: the last page's LIMIT may be shorter than
    // $items_per_page (max=23, ipp=10 → page 3 reads 3).
    $page_start = ($current_page - 1) * $items_per_page;
    $page_limit = min($items_per_page, $result_count - $page_start);
    $offset     = $offset_records + $page_start;

    // Resolve the detail page (if configured) once. Each row then links to
    // its own record there, matching the legacy form_list_view pattern:
    //   PATH . encode_url_path(page_name) . '?r=' . forms.reference_code
    // or, when the form has pretty URLs on and the record has a name,
    //   PATH . encode_url_path(page_name) . '/' . forms.address_name
    // which get_page.php resolves for the detail page's widget
    // (pg_sw_route_record_address()).
    //
    // This URL is INTENTIONALLY independent of `_pg_sw_build_query`. The detail
    // link points at a *different* page (the form_item_view), so it must NOT
    // carry the current page's pagination/search params (page_number, query) —
    // if it did, the browser would land on the detail page with stale list-view
    // state in the query string (and on installs without URL rewriting, the
    // `page=<slug>` slug param could even point at the wrong page entirely).
    //
    // The detail page must show the SAME custom form the widget is listing:
    // the detail screen's WHERE clause asserts
    //   forms.page_id = $custom_form_page_id AND forms.reference_code = ?
    // so a page bound to another form would 404 every link. A stale config
    // gives no address ('#' per record). pg_sw_list_detail_target() applies
    // that guard to a classic form item view page and to a designed page
    // alike.
    $detail_page_id = isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0;
    $detail_target  = pg_sw_list_detail_target($detail_page_id, $custom_form_page_id);

    // Which standard fields this design actually prints decides what the
    // listing query reads: a template that never mentions a commenter never
    // joins the comments table. A link's values are read from the record
    // too.
    $template_tokens = pg_sw_template_tokens($loop_template) + pg_sw_page_link_tokens($page_links);
    // A filter on a standard field needs that field's table joined too.
    // A standard name the form has its own field for is not selected, so the
    // token prints that field or nothing (pg_sw_yielded_standard_names()).
    $form_yields     = pg_sw_form_yields($template_tokens, $custom_form_page_id);
    $standard_skip   = array_merge(array('reference_code', 'address_name'), $form_yields);
    $standard_sql    = pg_sw_standard_sql($template_tokens + $filter_sql['tokens'], $detail_page_id, $standard_skip);

    // 1. Pull submitted form rows (the `forms` table) for this custom form,
    //    applying ordering + search + pagination.
    //    Only `complete=1` rows are shown — incomplete sessions are drafts.
    $forms = db_items(
        "SELECT forms.id, forms.page_id, forms.user_id, forms.reference_code, forms.address_name
                {$standard_sql['select']}
         FROM forms
         $order_join
         {$standard_sql['join']}
         WHERE forms.page_id = '$custom_form_page_id'
           AND forms.complete = 1
           $filter_where
           $search_where
           $sql_viewer_filter
         ORDER BY $order_by_sql
         LIMIT $page_limit OFFSET $offset"
    );
    if (!$forms) return $stitch($empty_html, '');
    $forms = pg_sw_record_comment_counts($forms, $detail_page_id, $custom_form_page_id);
    // The records shown, in their order, for the page's ItemList
    // (get_page_content.php).
    pg_jsonld_list_shown($widget_id, array(
        'records'      => $forms,
        'form_page_id' => $custom_form_page_id,
        'detail'       => $detail_target,
    ));

    // 2. Bulk-fetch form_data rows for all those submissions in one query.
    //    Pull BOTH form_fields.name AND form_fields.label (plus form_data.name denormalized
    //    copy) so the token can match whichever identifier the designer used — written
    //    tokens are free text ("^^description^^" etc.) and may correspond to any of them.
    $form_ids = array();
    foreach ($forms as $f) { $form_ids[] = (int)$f['id']; }
    $form_ids_str = implode(',', $form_ids);

    // JOIN files so file-upload fields resolve to a usable URL instead of an empty string.
    // form_data.data is empty for file-upload rows; the actual filename lives on
    // form_data.file_id → files.id → files.name. Pinegrap serves uploaded files at
    // OUTPUT_PATH . file_name (as the File Manager's file window previews it).
    $data_rows = db_items(
        "SELECT
            form_data.form_id,
            form_data.id        AS data_id,
            form_data.data,
            form_data.name      AS data_name,
            form_data.file_id   AS data_file_id,
            form_fields.name    AS field_name,
            form_fields.label   AS field_label,
            form_fields.type    AS field_type,
            form_fields.wysiwyg AS field_wysiwyg,
            form_fields.office_use_only AS field_office_use,
            form_fields.rss_field AS field_rss,
            form_fields.page_id AS field_page_id,"
            . (pg_coll_ready() ? " form_fields.collection_kind AS field_coll_kind," : "")
            . (pg_schema_has('form_fields', 'rules') ? " form_fields.rules AS field_rules," : "")
            . pg_tr_field_on_column() . "
            files.name          AS file_name
         FROM form_data
         LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
         LEFT JOIN files       ON form_data.file_id       = files.id
         WHERE form_data.form_id IN ($form_ids_str)"
    );
    // An update time that does not count reads as empty.
    $data_rows = pg_record_update_rows((array)$data_rows);
    // An answer given for a renamed option reads as it is called today.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
    $data_rows = pg_cf_option_rows_today($data_rows);
    if ($index_rows) $loop_template = pg_search_rows_open_template($loop_template, $data_rows);
    // The rows of the lists inside each record (a field's values, the
    // attachments), drawn by the finish pass for the records shown here.
    pg_sw_list_publish('form_record', $index_rows ? pg_search_rows_open_data($data_rows) : $data_rows, array('translate' => !empty($cfg['translate_records'])));

    // Index the form's own fields under every identifier a designer might
    // write for them. Values stay raw — escaping happens once, at replace time.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
    $by_form = pg_sw_index_form_data(pg_record_rich_text_rows($data_rows));
    // The values as stored, for the links to another page: the list there
    // compares them with what it stores, not with a translation.
    $by_form_source = $by_form;
    // A converted classic list: its conditions, dates and links read as the
    // classic page reads them (includes/fn/classic_record_row.php).
    if ($classic_row) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_row.php');
        $classic_base = pg_classic_row_list_name($detail_page_id, $custom_form_page_id);
        $classic_fields = pg_classic_row_fields($custom_form_page_id);
        $classic_values = pg_classic_row_values(pg_record_rich_text_rows($data_rows), $classic_fields);
        $loop_template  = str_replace('?r=^^reference_code^^', pg_classic_row_url('?r=^^reference_code^^'), $loop_template);
    }

    // A widget that includes its records in the translation prints their
    // texts in the language the page is served in (includes/fn/translate.php).
    if (!empty($cfg['translate_records'])) {
        $by_form = array_map('pg_tr_record_fields', $by_form);
    }
    pg_coll_ref_fill($refs, $by_form, $by_form_source);

    // The members' likes of the records shown, when a card prints them and
    // the form has no field of that name.
    $like_counts = (isset($template_tokens['record_like_count']) && !in_array('record_like_count', $form_yields, true))
        ? pg_record_like_counts($form_ids) : array();

    // 3. Render each submission by cloning the LOOP template and replacing tokens.
    //    An identifier this form does not answer is swept after the pass, so a
    //    raw "^^something^^" never leaks into the page.
    $loop_output = '';
    foreach ($forms as $f) {
        $fid = (int)$f['id'];

        // Detail link → configured form_item_view page + reference_code.
        //
        // Fallback to `#` (not '') when no detail page is configured. An empty
        // href is resolved by browsers to the *current* URL — which on this
        // page already carries `page_number` / `query` from the list-view's
        // pagination/search state. That made the rendered detail link look
        // like `?page=deneme&page_number=1` instead of pointing nowhere, and
        // tripped users into thinking the URL builder was leaking those
        // params. `#` makes the inert state explicit.
        $extra = array(
            'form_item_view'    => ($detail_target['page_name'] !== '' && !empty($f['reference_code']))
                                       ? pg_sw_record_url($detail_target['page_name'], $f['reference_code'],
                                                          isset($f['address_name']) ? $f['address_name'] : '', $detail_target['pretty'])
                                       : '#',
            'submitted_form_id' => (string)$fid,
            'submitter_user_id' => isset($f['user_id']) ? (string)$f['user_id'] : '',
        );
        if ($classic_row) {
            if ($classic_base !== '' && (string)$f['address_name'] !== '') $extra['form_item_view'] = PATH . encode_url_path($classic_base) . '/' . h($f['address_name']);
            $extra['form_item_view'] = pg_classic_row_url($extra['form_item_view']);
        }
        // The catalog's name for the same link. A link bound to it in a
        // form list printed an empty address.
        $extra['__detail_url'] = $extra['form_item_view'];
        $extra['__filter_value'] = pg_sw_filter_value_html($filter_value);
        $extra['__result_count'] = $result_count_html;
        if (isset($like_counts[$fid])) $extra['record_like_count'] = h(pg_record_like_count_shown($like_counts[$fid]));
        $extra += $paging_tokens;
        // Links to another page, valued from this record (its address as a
        // whole address, pg_sw_page_link_record_value()).
        $extra += pg_sw_page_link_values($page_links, $f, isset($by_form_source[$fid]) ? $by_form_source[$fid] : array(), array(
            'form_item_view'    => pg_sw_page_link_record_value($extra['form_item_view'], pg_sw_ai_page_url($extra['form_item_view'] !== '#' ? $extra['form_item_view'] : '')),
            'submitted_form_id' => $extra['submitted_form_id'],
            'submitter_user_id' => $extra['submitter_user_id'],
        ));

        $rendered = $classic_row
            ? pg_classic_row_html($loop_template, $f, isset($classic_values[$fid]) ? $classic_values[$fid] : array(), $classic_fields, $extra, true)
            : pg_sw_sweep_tokens(pg_sw_apply_tokens(
                $loop_template,
                $f,
                isset($by_form[$fid]) ? $by_form[$fid] : array(),
                $extra
            ));
        $rendered = pg_sw_hide_empty_fields($rendered);

        // Uniquify Bootstrap component IDs per loop iteration so tabs, collapses
        // and dropdowns in different rows don't share the same id/target.
        // Using both widget_id and record's DB id as suffix prevents collisions
        // across multiple instances of the same widget on the same page.
        $rendered = pg_sw_uniquify_row_ids($rendered, $widget_id, $fid);

        // The pencil for whoever may edit the submissions of this form; a
        // classic list has none.
        if (!$classic_row && pg_sw_can_edit_submitted_forms($custom_form_page_id)) {
            $rendered = pg_sw_add_edit_chip($rendered, pg_sw_backend_edit_url('edit_submitted_form.php', $fid), lang('Edit the record'), 'forms');
        }

        $loop_output .= $rendered;
    }

    // 4. Pagination (Bootstrap 5 nav) — only when there is more than one page.
    //    A design holding a list of the page links draws them itself: its
    //    rows are published and the built-in pagination is left out.
    if (pg_sw_list_wanted('paging')) {
        pg_sw_list_publish('paging', pg_sw_list_paging_rows($page_param, $current_page, $total_pages));
        $pagination_html = '';
    } else {
        $pagination_html = pg_sw_pagination_html($page_param, $current_page, $total_pages);
    }

    // 5. Stitch search + loop output + pagination into the static surround
    //    (legacy widgets with no loop_area: the records with their controls).
    return $stitch($loop_output, $pagination_html);
}

/**
 * May the visitor see this submitted form on a detail page?
 *
 * $access_control is the form_item_view widget's setting. 'public' lets
 * everybody in, 'logged_in' every signed-in visitor, and 'submitter_only'
 * applies the legacy form item view's submitter security rule for rule
 * (get_page_content.php, add_comment.php): the visitor who submitted it in
 * this browser session; signed in, anybody who may edit the custom form, its
 * form editor, its submitter, the account whose proven address is in its
 * connect-to-contact email field, and a watcher of the record on this
 * detail page.
 *
 * $form carries id, page_id (the custom form), reference_code, user_id and
 * form_editor_user_id.
 */
function pg_sw_submitted_form_visible($form, $access_control, $detail_page_id = 0)
{
    if (!is_array($form) || empty($form['id'])) return false;
    // The search index stores what an anonymous visitor reads, even when an
    // editor's click on the panel button runs it with their session's
    // sign-in and role: another record view on the page that only signed-in
    // visitors or the submitter may see then counts the record as missing,
    // as it does in a command line run.
    if (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true) {
        return $access_control !== 'logged_in' && $access_control !== 'submitter_only';
    }
    $viewer    = pg_preview_as_viewer();
    $signed_in = $viewer['signed_in'];
    if ($access_control === 'logged_in') return $signed_in;
    if ($access_control !== 'submitter_only') return true;

    $codes = (isset($_SESSION['software']['submitted_form_reference_codes'])
              && is_array($_SESSION['software']['submitted_form_reference_codes']))
        ? $_SESSION['software']['submitted_form_reference_codes'] : array();
    if (in_array((string)$form['reference_code'], $codes, true)) return true;
    // The sample account of a Preview submitted and watches nothing.
    if (!$signed_in || $viewer['sample']) return false;

    $user_id = $viewer['id'];
    if ($user_id > 0 && ((int)$form['user_id'] === $user_id || (int)$form['form_editor_user_id'] === $user_id)) return true;

    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int)$form['page_id'] . "' LIMIT 1");
    if ($folder !== null && $folder !== '' && pg_page_edit_access($form['page_id'], $folder)) return true;

    $email = pg_proven_email_address($user_id, $viewer['email']);
    $submitter_email = ($email === '') ? '' : db_value(
        "SELECT form_data.data FROM form_data
         LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.form_id = '" . (int)$form['id'] . "'
           AND form_fields.contact_field = 'email_address'
         LIMIT 1");
    if (pg_email_address_matches($email, $submitter_email)) return true;

    return (int)$detail_page_id > 0 && (int)db_value(
        "SELECT COUNT(*) FROM watchers
         WHERE (user_id = '" . $user_id . "' OR " . pg_viewer_email_match_sql('email_address', $email) . ")
           AND page_id = '" . (int)$detail_page_id . "'
           AND item_id = '" . (int)$form['id'] . "'
           AND item_type = 'submitted_form'") > 0;
}

// The filters a list's records go through when each is addressed on the
// list's detail page: the record view's own first (they decide what the
// page shows), then the list's. pg_sw_form_list_filter_sql() applies at
// most fifty and closes on a filter past them.
function pg_sw_merge_record_filters($list_cfg, $view_cfg)
{
    $list = (is_array($list_cfg) && isset($list_cfg['filters']) && is_array($list_cfg['filters']))
        ? array_values($list_cfg['filters']) : array();
    return array_merge(pg_sw_record_view_filters($view_cfg), $list);
}

// Whether a form widget shows the same records to every visitor: its access
// setting is public and, for a list, the viewer filter is off. Only such a
// widget gets a public feed and puts its records in the sitemap; a viewer
// filtered list shows an anonymous visitor nothing, as on the legacy page.
// A record view never reads `viewer_filter`: a list switched to a record
// view in the editor keeps the key, and it stays inert there.
function pg_sw_form_widget_public($cfg)
{
    if (!is_array($cfg)) return false;
    $access = isset($cfg['access_control']) ? (string)$cfg['access_control'] : 'public';
    if ($access !== '' && $access !== 'public') return false;
    if (isset($cfg['regionType']) && $cfg['regionType'] === 'form_item_view') return true;
    return empty($cfg['viewer_filter']);
}

// Whether a record view shows Complete records only: every visitor reads the
// same records there. A view for the submitter or signed-in visitors, or one
// with a filter on the viewer, is where people read their own records, the
// unfinished ones too. An access setting the renderer does not know is drawn
// as public, so it counts as public here. Pure.
function pg_sw_record_view_complete_only($cfg)
{
    if (!is_array($cfg)) return true;
    $access = isset($cfg['access_control']) ? $cfg['access_control'] : 'public';
    if ($access === 'submitter_only' || $access === 'logged_in') return false;
    return !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg));
}

// The same for the record being drawn now: a widget drawn in the Preview takes
// its record from pg_preview_as_record_target(), which picks a Complete one
// unless the operator chose another they may edit.
function pg_sw_record_draw_complete_only($cfg, $record = null)
{
    return !pg_preview_as_current() && pg_sw_record_asked_complete_only($cfg, $record);
}

// The same for one record and the person asking: a converted classic page
// shows a record that is not Complete to whom the classic page shows it.
// $record: id, page_id, reference_code, user_id, form_editor_user_id, complete.
function pg_sw_record_asked_complete_only($cfg, $record)
{
    if (!pg_sw_record_view_complete_only($cfg)) return false;
    if (empty($cfg['classic_row']) || !is_array($record) || !empty($record['complete'])) return true;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');
    return !pg_classic_record_sees(pg_classic_record_widget_view($cfg), pg_classic_record_widget_row($record));
}

// The condition that holds a query over `forms` to the records a record view
// shows by their status (pg_sw_record_view_complete_only()), '' for none.
// Pure.
function pg_sw_record_view_complete_sql($cfg)
{
    return pg_sw_record_view_complete_only($cfg) ? ' AND (forms.complete = 1)' : '';
}

// Whether a record view shows its record without its filters: only on an
// e-mail drawn for a record the server named (a form's confirmation or
// notification, $form_id passed with the call). An address's ?r= on a page
// asked for with ?email=true is still held to the filters.
function pg_sw_record_filter_bypass($email, $form_id)
{
    return (bool)$email && (int)$form_id > 0;
}

// The JOIN and WHERE that hold the records of a form to a list of filters,
// for a query over `forms`. The detail page is the one whose view counters
// a standard field reads. Both parts are '' when no filter applies.
//
// A filter naming a field the form no longer has (renamed or deleted) or an
// operator outside the list (a translated "eşittir" in a hand-written
// config) matches no record (`closed`, pg_sw_filter_sql_closed()). $strict
// is for a record view's filters: a value taken from the address (a
// list-only dynamic value; a record view never reads the address) closes
// it too, where a list leaves that filter out.
//
// $request is the query the list's URL filters read (pg_sw_filter_request());
// null leaves them out. `params`, `inexact` and `exact` say what was applied
// (pg_sw_form_list_filter_sql()).
function pg_sw_record_filter_clause($custom_form_page_id, $filters, $detail_page_id = 0, $strict = false, $request = null)
{
    $out = array('join' => '', 'where' => '', 'closed' => false, 'params' => array(), 'inexact' => false, 'exact' => '');
    if (!is_array($filters) || !$filters) return $out;
    $filter_sql = pg_sw_form_list_filter_sql((int)$custom_form_page_id, $filters, $request);
    if (pg_sw_filter_sql_closed($filter_sql, $strict)) {
        $out['where']  = ' AND (0 = 1)';
        $out['closed'] = true;
        return $out;
    }
    $out['params']  = $filter_sql['params'];
    $out['inexact'] = $filter_sql['inexact'];
    $out['exact']   = $filter_sql['exact'];
    if ($filter_sql['where'] === '') return $out;
    $out['where'] = $filter_sql['where'];
    if ($filter_sql['tokens']) {
        $standard    = pg_sw_standard_sql($filter_sql['tokens'], (int)$detail_page_id, array('reference_code'));
        $out['join'] = $standard['join'];
    }
    return $out;
}

// The JOIN and WHERE for a list's records as its detail page shows them:
// the record view's filters and the list's (pg_sw_merge_record_filters()),
// and no record at all when the record view's own filters fail closed or a
// filter of the list cannot be applied (pg_sw_filter_sql_closed()).
// For the list's feed and the sitemap, whose links lead to that page.
// $request: the feed passes the address its list's URL filters read; the
// sitemap passes none, so those filters are left out and every record the
// detail page shows is listed. The record view's part never reads it.
function pg_sw_list_record_filter_clause($custom_form_page_id, $list_cfg, $view_cfg, $detail_page_id = 0, $request = null)
{
    $view = pg_sw_record_filter_clause($custom_form_page_id, pg_sw_record_view_filters($view_cfg), 0, true);
    if ($view['closed']) return $view;
    $clause = pg_sw_record_filter_clause($custom_form_page_id, pg_sw_merge_record_filters($list_cfg, $view_cfg), $detail_page_id, false, $request);
    $clause['where'] .= pg_sw_form_list_attendees_sql($list_cfg, $custom_form_page_id);
    return $clause;
}

// How one record of a form stands against a record view's filters: 'pass',
// 'rows' (the filters apply and the record's rows fail them: a draft, a
// future date; or the record is not Complete and $complete_only, the view's
// pg_sw_record_view_complete_only(), is on), 'closed' (a filter names a field the form lacks, an unknown
// operator or a value from the address), 'error' (a failed query) or 'none'
// (no form or record named). A query of its own: the standard fields' joins
// use fixed aliases (submitter, submitted_form_info, ...) that the record
// query may already hold.
//
// One request asks the same question up to three times (the pretty address,
// the head context, the widget), so the answer is kept for the request.
function pg_sw_record_filter_state($custom_form_page_id, $filters, $form_id, $detail_page_id = 0, $complete_only = false)
{
    static $cache = array();
    $custom_form_page_id = (int)$custom_form_page_id;
    $form_id             = (int)$form_id;
    if ($custom_form_page_id <= 0 || $form_id <= 0) return 'none';
    if (!is_array($filters)) $filters = array();
    if (!$filters && !$complete_only) return 'pass';
    $key = $custom_form_page_id . '|' . $form_id . '|' . (int)$detail_page_id . '|' . ($complete_only ? '1' : '0') . '|' . md5(serialize($filters));
    if (isset($cache[$key])) return $cache[$key];
    $clause = pg_sw_record_filter_clause($custom_form_page_id, $filters, $detail_page_id, true);
    if ($complete_only && !$clause['closed']) $clause['where'] .= ' AND (forms.complete = 1)';
    $count  = null;
    if (!$clause['closed'] && $clause['where'] !== '') {
        $count = db_value(
            "SELECT COUNT(*) FROM forms
             {$clause['join']}
             WHERE forms.id = '" . $form_id . "'
               AND forms.page_id = '" . $custom_form_page_id . "'
               {$clause['where']}"
        );
    }
    // The search index asks once per record of the site in one process.
    if (count($cache) >= 256) $cache = array();
    return $cache[$key] = pg_sw_record_filter_state_of($clause, $count);
}

// pg_sw_record_filter_state()'s answer from the clause
// (pg_sw_record_filter_clause(..., true)) and the count its query returned
// (null or false when it failed or was not run). Pure.
function pg_sw_record_filter_state_of($clause, $count)
{
    if (!is_array($clause) || !empty($clause['closed'])) return 'closed';
    if (!isset($clause['where']) || $clause['where'] === '') return 'pass';
    if ($count === null || $count === false || !is_scalar($count)) return 'error';
    return ((int)$count > 0) ? 'pass' : 'rows';
}

// Whether one record of a form passes a record view's filters
// (pg_sw_record_filter_state()). A failed query, or a filter naming a field
// the form no longer has or an unknown operator, counts as not passing.
function pg_sw_record_passes_filters($custom_form_page_id, $filters, $form_id, $detail_page_id = 0, $complete_only = false)
{
    return pg_sw_record_filter_state($custom_form_page_id, $filters, $form_id, $detail_page_id, $complete_only) === 'pass';
}

// Whether a record that is not live is drawn on its designed page for the
// person asking: its rows alone failed the record view's filters ($state
// 'rows', pg_sw_record_filter_state()), a person is signed in, and that
// person may edit the form's records (the Submitted Form screen's right).
// $may_edit is a bool or a callable asked last, so a visitor's request reads
// nothing more. A page closed for another reason ('closed', 'error') stays
// closed. Pure.
function pg_sw_record_staff_preview($state, $signed_in, $may_edit)
{
    if ($state !== 'rows' || !$signed_in) return false;
    return (bool)(is_callable($may_edit) ? call_user_func($may_edit) : $may_edit);
}

// What a record view answers for one record: 'visible' (the page shows it to
// anyone the access setting lets in: head tags, comments, watchers) and
// 'staff_preview' (only the body is drawn, for staff, marked not live).
// $found: the record exists; $access_visible: the access setting lets this
// person see it (pg_sw_submitted_form_visible()); $bypass: an e-mail drawn
// for a record the server named (pg_sw_record_filter_bypass()). Pure.
function pg_sw_record_view_answer($found, $access_visible, $bypass, $state, $signed_in, $may_edit)
{
    $open    = $found && $access_visible;
    $visible = $open && ($bypass || $state === 'pass');
    return array(
        'visible'       => $visible,
        'staff_preview' => $open && !$visible && !$bypass && pg_sw_record_staff_preview($state, $signed_in, $may_edit),
    );
}

// Whether a record view page's pretty address keeps the record its name
// names: a live record, or one staff with the right see. Pure.
function pg_sw_record_route_keeps($state, $signed_in, $may_edit)
{
    return $state === 'pass' || pg_sw_record_staff_preview($state, $signed_in, $may_edit);
}

// The record this request draws as a staff view, or, with an id, marks it
// (the record view widget does, once it draws one). null when none.
// get_page.php reads it for the headers and the strip.
function pg_sw_record_staff_preview_shown($form_id = null)
{
    static $shown = null;
    if ($form_id !== null) $shown = ((int)$form_id > 0) ? (int)$form_id : null;
    return $shown;
}

// The header lines of a staff view: kept out of every index and every
// cache. Pure.
function pg_sw_record_staff_preview_headers()
{
    return array('X-Robots-Tag: noindex, nofollow', 'Cache-Control: private, no-store');
}

// The strip that marks a staff view, at the top of the page body and outside
// the design's tree: in the page flow (the editor toolbar, fixed above the
// page, is never covered), its own colours in light and dark whatever the
// design. The right padding keeps the text clear of the editor's button box
// (#software_pinegrap_button_container, fixed top right on every width, at
// most 175px wide): in pixels, since a theme may set a small root font.
// $edit_url: the panel's edit screen, '' for no link. $designer_url: the
// designer on this page and record (pg_rec_site_record_link()); with it,
// "Edit record" opens the designer and "Open the record" the panel's
// screen. Pure.
function pg_sw_record_staff_preview_strip_html($edit_url, $designer_url = '')
{
    $css = '.pg-record-staff-preview{box-sizing:border-box;margin:0;padding:.75rem 184px .75rem 1rem;background:#fff3cd;color:#523e02;border-bottom:1px solid #e9c46a;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;font-size:1rem;line-height:1.5;text-align:center}'
        . '.pg-record-staff-preview a{color:inherit;font-weight:600;text-decoration:underline;margin-inline-start:.75rem;white-space:nowrap}'
        . '[data-bs-theme="dark"] .pg-record-staff-preview,.pg-record-staff-preview[data-bs-theme="dark"]{background:#332701;color:#ffe69c;border-bottom-color:#664d03}';
    $edit_url = (string)$edit_url;
    $designer_url = (string)$designer_url;
    $links = ($designer_url !== '')
        ? '<a href="' . h($designer_url) . '">' . h(lang('Edit record')) . '</a>'
          . ($edit_url !== '' ? '<a href="' . h($edit_url) . '">' . h(lang('Open the record')) . '</a>' : '')
        : ($edit_url !== '' ? '<a href="' . h($edit_url) . '">' . h(lang('Edit record')) . '</a>' : '');
    return '<style>' . pg_style_tag_css($css) . '</style>'
        . '<div class="pg-record-staff-preview" role="status">'
        . h(lang('This record is not live. Only staff who may edit it see this page.'))
        . $links
        . '</div>';
}

// Puts the strip right after the page's <body> tag, or first in a page
// without one. Pure.
function pg_sw_record_staff_preview_insert($content, $html)
{
    $content = (string)$content;
    if ((string)$html === '') return $content;
    if (preg_match('/<body\b[^>]*>/i', $content, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1] + strlen($match[0][0]);
        return substr($content, 0, $at) . $html . substr($content, $at);
    }
    return $html . $content;
}

// get_page.php: a page that drew a staff view (pg_sw_record_staff_preview_shown())
// gets the strip, the headers, and is marked drawn for this person, so the
// page cache neither keeps nor serves it.
function pg_sw_record_staff_preview_inject($content)
{
    $form_id = pg_sw_record_staff_preview_shown();
    if ($form_id === null) return $content;
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('record_staff_preview');
    if (!headers_sent()) {
        foreach (pg_sw_record_staff_preview_headers() as $line) header($line);
    }
    return pg_sw_record_staff_preview_insert($content, pg_sw_record_staff_preview_strip_html(
        pg_sw_backend_edit_url('edit_submitted_form.php', $form_id),
        pg_rec_site_record_link($form_id)
    ));
}

// The panel's Submitted Form screen: the record's address on its designed
// record page when the record is not live there and the person may see it
// as staff (pg_sw_record_staff_preview()), else ''. $row: forms row with id,
// page_id, complete, reference_code and address_name.
function pg_sw_record_staff_preview_page_url($row)
{
    if (!is_array($row) || (string)($row['reference_code'] ?? '') === '') return '';
    $form_page_id = (int)($row['page_id'] ?? 0);
    if ($form_page_id <= 0) return '';
    if (!function_exists('pg_ap_record_page') && defined('PG_FUNCTIONS_DIR')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    }
    if (!function_exists('pg_ap_record_page')) return '';
    $page = pg_ap_record_page($form_page_id);
    if ($page === null) return '';
    $state = pg_sw_record_filter_state($form_page_id, pg_sw_record_view_filters($page['cfg']), (int)$row['id'], (int)$page['page_id'], pg_sw_record_view_complete_only($page['cfg']));
    if (!pg_sw_record_staff_preview($state, true, function () use ($form_page_id) {
        return pg_sw_can_edit_submitted_forms($form_page_id);
    })) return '';
    return pg_sw_record_url($page['page_name'], (string)$row['reference_code'], (string)($row['address_name'] ?? ''), pg_sw_record_named_on_page($page['page_id'], $form_page_id));
}

// The Submitted Form screen's "View on the page" button (new tab), '' for
// no address. Pure.
function pg_sw_record_staff_preview_panel_button($url)
{
    $url = (string)$url;
    if ($url === '') return '';
    return '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . h(lang('View on the page')) . '</a>';
}

/**
 * The record a designed page's comments belong to.
 *
 * A page built in the visual editor shows a submitted form through its
 * form_item_view widget, not through a page type, so the comment code asks
 * here what a legacy form item view page answers through its page type: the
 * submitted form the page shows - by id when a comment names one, else by
 * ?r= - taken from the widget's own custom form only, and whether the
 * visitor may see it under the widget's access setting.
 *
 * A record outside the widget's filters (pg_sw_record_view_filters()), or
 * one not Complete on a public view (pg_sw_record_view_complete_only()), is
 * not visible either, except on an e-mail drawn for a record the server
 * named ($email with $form_id, pg_sw_record_filter_bypass()): a form's
 * confirmation or notification shows the record just submitted, whatever
 * its state. A ?r= record on a page asked for with ?email=true is not one.
 * Staff who may edit the form's records see such a record's body
 * (`staff_preview`, pg_sw_record_view_answer()); `visible` stays false, so
 * the head, comments and watchers stay as for a hidden record.
 *
 * Returns null when the page carries no such widget, otherwise
 * array('custom_form_page_id', 'access_control', 'form' => row or null,
 * 'visible' => bool, 'staff_preview' => bool). The row carries id, page_id, reference_code, user_id,
 * complete, form_editor_user_id, form_editor_username, form_editor_email_address and
 * elsewhere (the other pages with comments on the record,
 * pg_comment_elsewhere_sql()).
 */
function pg_sw_record_comment_context($page_id, $form_id = 0, $email = false)
{
    static $cache = array();
    $page_id = (int)$page_id;
    $form_id = (int)$form_id;
    $email   = pg_sw_record_filter_bypass($email, $form_id);
    if ($page_id <= 0) return null;
    $key = $page_id . ':' . $form_id . ($email ? ':email' : '');
    // Without an id the record is the one ?r= names; the search index draws
    // one record after another on the same page in one process.
    if ($form_id <= 0) $key .= ':' . ((isset($_GET['r']) && is_scalar($_GET['r'])) ? (string)$_GET['r'] : '');
    if (array_key_exists($key, $cache)) return $cache[$key];
    // The search index asks once per record of the site in one process.
    if (count($cache) >= 256) $cache = array();
    $cache[$key] = null;

    $widget = pg_sw_page_widget($page_id, 'form_item_view');
    if (!$widget) return null;
    $cfg = $widget['cfg'];
    $custom_form_page_id = pg_sw_record_view_form_page_id($cfg);
    $access = (isset($cfg['access_control']) && in_array($cfg['access_control'], array('public', 'submitter_only', 'logged_in'), true))
        ? $cfg['access_control'] : 'public';

    $where = '';
    if ($form_id > 0) {
        $where = "forms.id = '" . $form_id . "'";
    } else {
        $reference = (isset($_GET['r']) && is_scalar($_GET['r'])) ? trim((string)$_GET['r']) : '';
        if ($reference !== '' && strlen($reference) <= 100) $where = "forms.reference_code = '" . e($reference) . "'";
    }
    $form = null;
    if ($custom_form_page_id > 0 && $where !== '') {
        $form = db_item(
            "SELECT forms.id, forms.page_id, forms.reference_code, forms.address_name, forms.user_id, forms.form_editor_user_id, forms.complete,
                    user.user_username AS form_editor_username, user.user_email AS form_editor_email_address,
                    " . pg_comment_elsewhere_sql($page_id) . " AS elsewhere
             FROM forms
             LEFT JOIN user ON forms.form_editor_user_id = user.user_id
             WHERE forms.page_id = '" . $custom_form_page_id . "' AND " . $where . "
             LIMIT 1");
        if (!is_array($form) || empty($form['id'])) $form = null;
    }

    $found  = ($form !== null);
    $answer = pg_sw_record_view_answer(
        $found,
        $found && pg_sw_submitted_form_visible($form, $access, $page_id),
        $email,
        $found ? pg_sw_record_filter_state($custom_form_page_id, pg_sw_record_view_filters($cfg), $form['id'], $page_id, pg_sw_record_draw_complete_only($cfg, $form)) : 'none',
        pg_sw_edit_chips_on(),
        function () use ($custom_form_page_id) {
            return pg_sw_can_edit_submitted_forms($custom_form_page_id);
        }
    );

    return $cache[$key] = array(
        'custom_form_page_id' => $custom_form_page_id,
        'access_control'      => $access,
        'form'                => $form,
        'visible'             => $answer['visible'],
        'staff_preview'       => $answer['staff_preview'],
    );
}

// The custom form a record view's comments and watchers belong to:
// custom_form_page_id, else the older form_page_id; 0 when it names neither.
// The source_page name is not looked up (pg_sw_form_widget_form_page_id()
// does), so the comment context above and the list's watcher page below
// read the same form. Pure.
function pg_sw_record_view_form_page_id($cfg)
{
    if (!is_array($cfg)) return 0;
    foreach (array('custom_form_page_id', 'form_page_id') as $key) {
        if (!empty($cfg[$key])) return is_scalar($cfg[$key]) ? (int)$cfg[$key] : 0;
    }
    return 0;
}

// The page whose watchers a viewer filtered form list counts as the
// viewer's records (viewer_filter_watcher), or 0 when none counts. Pure:
// $page is the detail page's row (page_id, page_type, comments,
// comments_watcher_email_page_id), $view_form_page_id the form of the
// page's first record view widget (pg_sw_record_view_form_page_id(), 0
// without one).
//
// - Comments and watching must be on: add_or_remove_watcher.php stores no
//   watcher on a page without them.
// - A classic form item view page counts by its page type, as it always did.
// - Any other page counts when its record view shows the list's own form:
//   add_or_remove_watcher.php and add_comment.php take that widget's record
//   as the page's thread (pg_sw_record_comment_context(),
//   pg_comment_thread_verify()). A page without one, or whose record view
//   shows another form, counts no watcher.
function pg_sw_list_watcher_page_decision($page, $list_form_page_id, $view_form_page_id)
{
    if (!is_array($page)) return 0;
    $page_id = (isset($page['page_id']) && is_scalar($page['page_id'])) ? (int)$page['page_id'] : 0;
    if ($page_id <= 0) return 0;
    $comments = (isset($page['comments']) && is_scalar($page['comments'])) ? (int)$page['comments'] : 0;
    $watching = (isset($page['comments_watcher_email_page_id']) && is_scalar($page['comments_watcher_email_page_id']))
        ? (int)$page['comments_watcher_email_page_id'] : 0;
    if ($comments !== 1 || $watching === 0) return 0;
    $page_type = (isset($page['page_type']) && is_scalar($page['page_type'])) ? (string)$page['page_type'] : '';
    if ($page_type === 'form item view') return $page_id;
    $list_form = is_scalar($list_form_page_id) ? (int)$list_form_page_id : 0;
    $view_form = is_scalar($view_form_page_id) ? (int)$view_form_page_id : 0;
    return ($list_form > 0 && $view_form === $list_form) ? $page_id : 0;
}

// The page whose watchers a viewer filtered list of $custom_form_page_id
// counts: pg_sw_list_watcher_page_decision() over the list's detail page
// and, on a page other than a classic form item view, its first record view
// widget, the one pg_sw_record_comment_context() asks. One page query; the
// widget lookup is kept per request (pg_sw_page_widgets()), and the list's
// record links read the same page. 0 when no watcher counts.
function pg_sw_list_watcher_page_id($detail_page_id, $custom_form_page_id)
{
    $detail_page_id      = is_scalar($detail_page_id) ? (int)$detail_page_id : 0;
    $custom_form_page_id = is_scalar($custom_form_page_id) ? (int)$custom_form_page_id : 0;
    if ($detail_page_id <= 0 || $custom_form_page_id <= 0) return 0;
    $page = db_item(
        "SELECT page_id, page_type, comments, comments_watcher_email_page_id
         FROM page
         WHERE page_id = '" . $detail_page_id . "'
           AND comments = '1'
           AND comments_watcher_email_page_id != '0'
         LIMIT 1");
    if (!is_array($page)) return 0;
    $view_form = 0;
    if ((string)$page['page_type'] !== 'form item view') {
        $widget = pg_sw_page_widget($detail_page_id, 'form_item_view');
        if ($widget) $view_form = pg_sw_record_view_form_page_id($widget['cfg']);
    }
    return pg_sw_list_watcher_page_decision($page, $custom_form_page_id, $view_form);
}

// ============================================================================
// Pretty record addresses (the custom form's "Enable Pretty URLs")
// ============================================================================
// A form with pretty URLs on gives every record a name made from its Title
// field (forms.address_name, written by custom_form.php and
// update_submitted_form_address_name()). The classic screens reach such a
// record through the list page (/blog/<name>, get_page.php). A page built in
// the visual editor reaches it through the page that shows it, the page with
// the Form Item View widget, the way a Catalog Detail page is reached
// (/<page>/<product address>). The reference code (?r=) keeps answering
// either way, so links written before the setting was turned on still work.

// A link bound to a record's Address Name opens the record. The name alone
// is not an address: printed as an href it resolves against the page it is
// on (/blog/<name> on the list page), and that page shows the list again.
// Such a link takes the record's own address (form_item_view: the detail
// page with the name when the form has pretty URLs on, ?r= otherwise).
// Text bound to the name keeps printing the name.
function pg_sw_record_href_bindings(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['href'])
        && is_string($node['props']['_bindings']['href'])
        && strtolower(trim($node['props']['_bindings']['href'])) === 'address_name') {
        $node['props']['_bindings']['href'] = 'form_item_view';
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_record_href_bindings($child);
        unset($child);
    }
}

// ============================================================================
// Links to another page with the record's values in the address.
//
// A link in a form list row or on a form detail page may open another page
// of the site with query parameters valued from the record: a board badge
// opens /board?board=<board>, a byline /members?member=<author name>. The
// link node stores the sentinel binding and, beside it, the page and the
// values:
//   props._bindings.href   = '__page_link'
//   props._bindParams.href = array('page_id' => 12,
//                                  'params'  => array(array('name' => 'board', 'token' => 'board'), ...))
// A value may also be fixed text, the same in every record
// (array('name' => 'topic', 'text' => 'Reserving a seat')): a form on the
// other page opens with that answer chosen.
// The renderer gives each such link a token of its own (__page_link_<n>, the
// way the catalog expands __link_label), reads the pages once and fills the
// token per record with the finished, escaped address. Names and values
// follow the rules of the list filters that read them on the other page
// (pg_sw_url_param_name(), pg_sw_url_param_value()), so whatever a link
// sends is a value that filter can read. The editor's twins are
// _swPageLinkSpec() and _SW_PAGE_LINK_MAX in style_designer.js.

// The most values one link carries.
function pg_sw_page_link_max()
{
    return 8;
}

// A stored link spec in the shape the renderer reads: page_id a positive id
// or 0 (a tab not published yet, 'tab:<key>', is 0 here), params a list of
// name/token pairs, or name/text pairs for fixed text (read only when the
// token is empty, trimmed). A name the URL filters refuse, a pair with
// neither a token nor a text, or a name given twice is dropped (the first
// one stays); at most pg_sw_page_link_max() pairs. Tokens keep the
// characters _apply_bindings() keeps, lowercased as the token map is keyed.
function pg_sw_page_link_spec($spec)
{
    $out = array('page_id' => 0, 'params' => array());
    if (!is_array($spec)) return $out;

    $page_id = isset($spec['page_id']) ? $spec['page_id'] : 0;
    if (is_int($page_id) && $page_id > 0) {
        $out['page_id'] = $page_id;
    } elseif (is_string($page_id) && $page_id !== '' && ctype_digit($page_id) && (int)$page_id > 0) {
        $out['page_id'] = (int)$page_id;
    }

    $params = (isset($spec['params']) && is_array($spec['params'])) ? $spec['params'] : array();
    $seen   = array();
    foreach ($params as $param) {
        if (count($out['params']) >= pg_sw_page_link_max()) break;
        if (!is_array($param)) continue;
        $name  = pg_sw_url_param_name(isset($param['name']) ? $param['name'] : '');
        $token = (isset($param['token']) && is_string($param['token']))
            ? strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $param['token'])) : '';
        $text  = ($token === '' && isset($param['text']) && is_string($param['text'])) ? trim($param['text']) : '';
        if ($name === '' || ($token === '' && $text === '') || isset($seen[$name])) continue;
        $seen[$name] = true;
        $out['params'][] = ($token !== '') ? array('name' => $name, 'token' => $token) : array('name' => $name, 'text' => $text);
    }
    return $out;
}

// The pre-pass over a widget tree: every link bound to '__page_link' gets a
// token of its own (__page_link_0, __page_link_1, ... in walk order) and its
// spec is collected under that token, with an empty 'base' that
// pg_sw_page_link_resolve() fills. A node with a spec under another binding
// is left alone: the spec is kept for the editor and does nothing here.
// A link drawn in a list inside the record (a loop_area with a source) may
// take a value from the list's row (__value_param, __file_name): such a
// param is marked 'row', and the list's node lists the link's token in
// props._pgRowLinks, which its row template keeps (pg_sw_list_span()) so
// the pass fills the address per row (pg_sw_page_link_row_value()). Only
// the nearest list's row tokens count, as the editor offers them.
function pg_sw_page_link_bindings(&$tree)
{
    $links = array();
    $none  = array();
    _pg_sw_page_link_walk($tree, $links, 0, $none, array());
    return $links;
}

function _pg_sw_page_link_walk(&$node, &$links, $depth, &$row_links, $row_tokens)
{
    if (!is_array($node) || $depth > 80) return;
    if (isset($node['props']['_bindings']['href']) && $node['props']['_bindings']['href'] === '__page_link') {
        $token = '__page_link_' . count($links);
        $node['props']['_bindings']['href'] = $token;
        $spec = pg_sw_page_link_spec(isset($node['props']['_bindParams']['href']) ? $node['props']['_bindParams']['href'] : null);
        $by_row = false;
        foreach ($spec['params'] as $i => $param) {
            if (!isset($param['token']) || !isset($row_tokens[$param['token']])) continue;
            $spec['params'][$i]['row'] = true;
            $by_row = true;
        }
        $links[$token] = array('page_id' => $spec['page_id'], 'params' => $spec['params'], 'base' => '');
        if ($by_row) $row_links[] = $token;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    if (pg_sw_list_is_sourced($node)) {
        $sources = pg_sw_list_sources();
        $mine    = array();
        $tokens  = array();
        if (isset($sources[$node['props']['source']])) {
            foreach ($sources[$node['props']['source']]['tokens'] as $pair) $tokens[$pair[0]] = true;
        }
        foreach ($node['children'] as &$child) _pg_sw_page_link_walk($child, $links, $depth + 1, $mine, $tokens);
        unset($child);
        if ($mine) {
            $node['props']['_pgRowLinks'] = $mine;
        } else {
            unset($node['props']['_pgRowLinks']);
        }
        return;
    }
    foreach ($node['children'] as &$child) _pg_sw_page_link_walk($child, $links, $depth + 1, $row_links, $row_tokens);
    unset($child);
}

// The tokens the links read their values from, as a lookup set, so the
// record query selects the standard fields they name.
function pg_sw_page_link_tokens($links)
{
    $tokens = array();
    foreach ((array)$links as $link) {
        if (empty($link['params']) || !is_array($link['params'])) continue;
        foreach ($link['params'] as $param) {
            $token = isset($param['token']) ? strtolower((string)$param['token']) : '';
            if ($token !== '') $tokens[$token] = true;
        }
    }
    return $tokens;
}

// The address of the page a link opens, from its page row (page_name,
// page_folder) and the folder ids of the Recycle Bin: $base (PATH when null)
// plus the page name, the base a record's own address uses
// (pg_sw_record_url()). '' for a page that is gone or in the bin; the link
// then prints '#'.
function pg_sw_page_link_base($row, $bin_folder_ids, $base = null)
{
    if (!is_array($row) || !isset($row['page_name']) || trim((string)$row['page_name']) === '') return '';
    $folder = isset($row['page_folder']) ? (int)$row['page_folder'] : 0;
    if ($folder > 0 && in_array($folder, array_map('intval', (array)$bin_folder_ids), true)) return '';
    if ($base === null) $base = defined('PATH') ? PATH : '/';
    return $base . encode_url_path((string)$row['page_name']);
}

// Fill each link's 'base' with the address of its page. The pages are read
// in one query per request; a renderer with no link to a page asks nothing.
function pg_sw_page_link_resolve(&$links)
{
    static $pages = array();
    if (!is_array($links) || !$links) return;

    $wanted = array();
    foreach ($links as $link) {
        $page_id = isset($link['page_id']) ? (int)$link['page_id'] : 0;
        if ($page_id > 0 && !array_key_exists($page_id, $pages)) $wanted[$page_id] = true;
    }
    if ($wanted) {
        foreach (array_keys($wanted) as $page_id) $pages[$page_id] = null;
        $rows = db_items(
            "SELECT page.page_id, page.page_name, page.page_folder,
                    EXISTS (SELECT 1 FROM custom_form_pages WHERE custom_form_pages.page_id = page.page_id) AS has_form
             FROM page
             WHERE page.page_id IN (" . implode(',', array_map('intval', array_keys($wanted))) . ")"
        );
        foreach ((is_array($rows) ? $rows : array()) as $row) $pages[(int)$row['page_id']] = $row;
    }

    $bin = null;
    foreach ($links as $token => $link) {
        $page_id = isset($link['page_id']) ? (int)$link['page_id'] : 0;
        if ($page_id <= 0 || empty($pages[$page_id])) {
            $links[$token]['base'] = '';
            continue;
        }
        if ($bin === null) $bin = pg_recycle_bin_folder_ids();
        $links[$token]['base'] = pg_sw_page_link_base($pages[$page_id], $bin);
        $links[$token]['form'] = !empty($pages[$page_id]['has_form']);
    }
}

// The raw value of token $name for one record, in the order
// pg_sw_apply_tokens() resolves it: a value the renderer worked out
// ($extra_raw: the record's address, its id, its submitter's id), then a
// standard field the record query selected (unless the form's own field of
// that name wins, pg_sw_form_field_wins()), then the form's own field as
// stored: unescaped, no date format, a file upload as its address, several
// values joined with ', '. Columns the query reads for itself (id, user_id)
// are no standard field and give nothing; so does a name nobody answers.
function pg_sw_raw_token_value($name, $row, $custom, $extra_raw)
{
    $name = mb_strtolower(trim((string)$name), 'UTF-8');
    if ($name === '') return '';
    if (is_array($extra_raw) && array_key_exists($name, $extra_raw)) return (string)$extra_raw[$name];

    $custom    = is_array($custom) ? $custom : array();
    $standard  = pg_sw_standard_fields();
    $form_wins = isset($custom[$name]) && pg_sw_form_field_wins($name);
    if (!$form_wins && isset($standard[$name]) && is_array($row) && array_key_exists($name, $row)) {
        return (string)$row[$name];
    }
    if (isset($custom[$name]) && is_array($custom[$name])) {
        return isset($custom[$name]['data']) ? (string)$custom[$name]['data'] : '';
    }
    return '';
}

// The address a link opens, not yet escaped: $base followed by the
// name => value pairs in their order, each name and value encoded once
// (RFC 3986). A value is sent only as the URL filter on the other page
// would read it (pg_sw_url_param_value(): trimmed, without control or
// format characters, at most 100 characters); an empty or unreadable one is
// left out, and with none left the bare page opens, which lists everything,
// as a URL filter with no value does. '#' when there is no page.
// $form: the page holds a form, whose fields read a longer value
// (pg_cf_url_prefill_value()): a long title reaches the form it is asked on.
function pg_sw_page_link_url($base, $pairs, $form = false)
{
    $base = (string)$base;
    if ($base === '') return '#';
    $query = array();
    foreach ((array)$pairs as $name => $raw) {
        $name = pg_sw_url_param_name($name);
        if ($name === '' || !is_scalar($raw)) continue;
        $value = trim((string)$raw);
        if ($value === '') continue;
        if (pg_sw_url_param_value(array('v' => $value), 'v') !== $value
            && (!$form || pg_cf_url_prefill_value(array('v' => $value), 'v') !== $value)) continue;
        $query[] = rawurlencode($name) . '=' . rawurlencode($value);
    }
    return $query ? $base . '?' . implode('&', $query) : $base;
}

// The finished token values of one record: token => the escaped address.
// pg_sw_apply_tokens() prints the values of its $extra map as they are, so
// the address is escaped here, once: '&' between the values becomes '&amp;'
// and a value's own '&' is %26 before that. A link with a value from a list
// row is not finished yet while a widget renders: its value is a placeholder
// carrying the page and the record's values (pg_sw_page_link_defer()),
// which the list fills per row.
function pg_sw_page_link_values($links, $row, $custom, $extra_raw)
{
    $values = array();
    foreach ((array)$links as $token => $link) {
        $base  = isset($link['base']) ? (string)$link['base'] : '';
        $form  = !empty($link['form']);
        $pairs = array();
        $defer = array();
        if ($base !== '' && !empty($link['params']) && is_array($link['params'])) {
            foreach ($link['params'] as $param) {
                $by_row  = !empty($param['row']);
                if (isset($param['text'])) {
                    $value = (string)$param['text'];
                } else {
                    $value = $by_row ? '' : pg_sw_raw_token_value($param['token'], $row, $custom, $extra_raw);
                }
                $pairs[$param['name']] = $value;
                $defer[] = array($param['name'], $by_row ? $param['token'] : '', $value);
            }
        }
        $values[$token] = ($base !== '' && pg_sw_finish_active() && pg_sw_page_link_has_row($link))
            ? pg_sw_page_link_defer($base, $defer, $form)
            : h(pg_sw_page_link_url($base, $pairs, $form));
    }
    return $values;
}

// The value a record's address (the form_item_view token) gives a link to
// another page: the whole address ($absolute, pg_sw_ai_page_url() of
// $path), so whoever reads it on that page can paste it into a browser; the
// path when the whole address is unknown or longer than a URL filter reads
// (pg_sw_url_param_value(): 100 characters); '' without a record.
function pg_sw_page_link_record_value($path, $absolute)
{
    $path = (string)$path;
    if ($path === '' || $path === '#') return '';
    $absolute = (string)$absolute;
    return ($absolute !== '' && mb_strlen($absolute, 'UTF-8') <= 100) ? $absolute : $path;
}

// Whether a link takes a value from a list row.
function pg_sw_page_link_has_row($link)
{
    if (empty($link['params']) || !is_array($link['params'])) return false;
    foreach ($link['params'] as $param) {
        if (!empty($param['row'])) return true;
    }
    return false;
}

// The placeholder of a link whose address waits for a list row: plain
// characters (base64 with '.', '_' and '~' for '+', '/' and '='), so it
// passes every fill and h() unchanged, with this request's nonce, so a
// value shaped like one is text. $pairs: array(name, row token or '', the
// record's value) each, in the link's order; $form as pg_sw_page_link_url()
// takes it.
function pg_sw_page_link_defer($base, $pairs, $form = false)
{
    $json = json_encode(array((string)$base, array_values($pairs), $form ? 1 : 0), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return 'pgpl-' . pg_sw_marker_nonce() . '-' . strtr(base64_encode((string)$json), '+/=', '._~') . '-';
}

// The escaped address one placeholder opens, its row values read from $row
// (token => raw value, as a list source gives it; null: no row, those values
// are left out). __value_param is already address-encoded and is decoded
// first, so it is encoded once. '' for text that is no placeholder of $nonce.
function pg_sw_page_link_row_value($placeholder, $nonce, $row)
{
    $head = 'pgpl-' . $nonce . '-';
    $placeholder = (string)$placeholder;
    if (strncmp($placeholder, $head, strlen($head)) !== 0 || substr($placeholder, -1) !== '-') return '';
    $json = base64_decode(strtr(substr($placeholder, strlen($head), -1), '._~', '+/='), true);
    $data = ($json === false) ? null : json_decode($json, true);
    if (!is_array($data) || count($data) !== 3 || !is_string($data[0]) || !is_array($data[1])) return '';

    $pairs = array();
    foreach ($data[1] as $pair) {
        if (!is_array($pair) || count($pair) !== 3) continue;
        $value = (string)$pair[2];
        if ((string)$pair[1] !== '') {
            $value = (is_array($row) && isset($row[$pair[1]])) ? (string)$row[$pair[1]] : '';
            if ($pair[1] === '__value_param') $value = rawurldecode($value);
        }
        $pairs[(string)$pair[0]] = $value;
    }
    return h(pg_sw_page_link_url($data[0], $pairs, !empty($data[2])));
}

// $html with every link placeholder of $nonce still standing (a link no list
// row filled) as its address without the row values.
function pg_sw_page_link_settle($html, $nonce)
{
    if (!is_string($html) || strpos($html, 'pgpl-' . $nonce . '-') === false) return $html;
    $out = preg_replace_callback('/pgpl-' . preg_quote($nonce, '/') . '-[A-Za-z0-9._~]*-/', function ($m) use ($nonce) {
        return pg_sw_page_link_row_value($m[0], $nonce, null);
    }, $html);
    return ($out === null) ? $html : $out;
}

// A widget tree with the links' unpublished pages ('tab:<key>' in
// props._bindParams.*.page_id) and the forms a reference field points into
// (props._cf.ref, a template's form naming another tab's form) as the ids
// the tabs got on Publish ($tab_ids, key => id); a key with no id (a tab
// closed meanwhile) gives 0. Nothing else is read: a text or an attribute
// that reads 'tab:...' stays as it is, and a tree with nothing to resolve
// comes back unchanged.
function pg_sw_page_link_resolve_tabs($node, $tab_ids, $depth = 0)
{
    if (!is_array($node) || $depth > 80) return $node;
    if (isset($node['props']['_cf']['ref']) && is_string($node['props']['_cf']['ref'])
        && strncmp($node['props']['_cf']['ref'], 'tab:', 4) === 0) {
        $key = substr($node['props']['_cf']['ref'], 4);
        $node['props']['_cf']['ref'] = isset($tab_ids[$key]) ? (int)$tab_ids[$key] : 0;
    }
    if (isset($node['props']['_bindParams']) && is_array($node['props']['_bindParams'])) {
        foreach ($node['props']['_bindParams'] as $prop => $spec) {
            if (!is_array($spec) || !isset($spec['page_id']) || !is_string($spec['page_id'])
                || strncmp($spec['page_id'], 'tab:', 4) !== 0) {
                continue;
            }
            $key = substr($spec['page_id'], 4);
            $node['props']['_bindParams'][$prop]['page_id'] = isset($tab_ids[$key]) ? (int)$tab_ids[$key] : 0;
        }
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            $node['children'][$i] = pg_sw_page_link_resolve_tabs($child, $tab_ids, $depth + 1);
        }
    }
    return $node;
}

// The list widget types: form_list_view under its older names.
function pg_sw_form_list_types()
{
    return array('form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');
}

// Whether the form names its records in their addresses. Asked once per form
// per request; $reset forgets the answers (a save that just changed it).
function pg_sw_form_pretty_urls($form_page_id, $reset = false)
{
    static $cache = array();
    if ($reset) $cache = array();
    $form_page_id = (int)$form_page_id;
    if ($form_page_id <= 0) return false;
    if (!isset($cache[$form_page_id])) {
        $cache[$form_page_id] = (check_if_pretty_urls_are_enabled($form_page_id) == true);
    }
    return $cache[$form_page_id];
}

// The address of one record on the page that shows it, from $base (PATH when
// null): /<page>/<address name> when $pretty and the record has a name,
// /<page>?r=<reference code> otherwise.
function pg_sw_record_url($page_name, $reference_code, $address_name, $pretty, $base = null)
{
    if ($base === null) $base = defined('PATH') ? PATH : '/';
    $url = $base . encode_url_path((string)$page_name);
    $address_name = trim((string)$address_name);
    if ($pretty && $address_name !== '') return $url . '/' . encode_url_path($address_name);
    return $url . '?r=' . rawurlencode((string)$reference_code);
}

// The address segment a page was asked for: what follows the page name in
// $_GET['page'] (/blog-post/<segment>), up to the next slash, decoded the
// way the catalog widgets decode theirs. '' when there is none.
function pg_sw_request_segment($page_parameter = null)
{
    $full = ($page_parameter === null) ? (isset($_GET['page']) ? (string)$_GET['page'] : '') : (string)$page_parameter;
    $slash = mb_strpos($full, '/', 0, 'UTF-8');
    if ($slash === false) return '';
    $segment = mb_substr($full, $slash + 1, null, 'UTF-8');
    $next = mb_strpos($segment, '/', 0, 'UTF-8');
    if ($next !== false) $segment = mb_substr($segment, 0, $next, 'UTF-8');
    $segment = trim(urldecode(trim($segment)));
    return (strlen($segment) > 255) ? '' : $segment;
}

// Whether a widget read the address segment (pg_sw_request_segment()) as the
// product, product group or record it shows. Pass true to mark (the widget
// read it), false to clear (get_page_content() before its widget pass),
// nothing to read. Marking and clearing return the value before.
function pg_sw_segment_read($mark = null)
{
    static $read = false;
    $before = $read;
    if ($mark !== null) $read = (bool)$mark;
    return $before;
}

// Whether the page answers 404 for its address segment: there is one, no
// widget read it, and the page's type does not read it itself (a classic
// catalog or catalog detail page takes its product or group from it).
function pg_sw_unread_segment_missing($segment, $read, $page_type)
{
    if ((string)$segment === '' || $read) return false;
    return !in_array((string)$page_type, array('catalog', 'catalog detail'), true);
}

// Whether the address segment is the name of the record a page shows, among
// the page's $widgets (pg_sw_page_widgets()): its first record view, the one
// the router fills, is of a form with pretty URLs on, and no catalog widget
// beside it reads the segment. A product detail widget does (a product's
// address), and so does a product list that opens its groups by address: the
// list wins there. A product list whose group navigation is 'none' or
// 'variant_sets' does not.
// $pretty tells whether a form page has pretty URLs on;
// pg_sw_form_pretty_urls() when null.
function pg_sw_record_reads_segment($widgets, $pretty = null)
{
    $item_view = null;
    foreach ((array)$widgets as $w) {
        $cfg  = (isset($w['cfg']) && is_array($w['cfg'])) ? $w['cfg'] : array();
        $type = isset($cfg['regionType']) ? (string)$cfg['regionType'] : '';
        if ($type === 'catalog_item_view') return false;
        // Unset or unknown is 'drill_down', as the list itself reads it.
        if ($type === 'catalog_listing' && (!isset($cfg['group_navigation']) || !in_array($cfg['group_navigation'], array('none', 'variant_sets'), true))) return false;
        if ($type === 'form_item_view' && $item_view === null) $item_view = $cfg;
    }
    if ($item_view === null) return false;
    $form_page_id = pg_sw_form_widget_form_page_id($item_view);
    if ($form_page_id <= 0) return false;
    return (bool)(($pretty !== null) ? $pretty($form_page_id) : pg_sw_form_pretty_urls($form_page_id));
}

// Whether a catalog widget among a page's $widgets reads the address segment
// (a product, a product group): there is one, and the segment is not the
// record's (pg_sw_record_reads_segment()).
function pg_sw_catalog_reads_segment($widgets, $pretty = null)
{
    foreach ((array)$widgets as $w) {
        $type = isset($w['cfg']['regionType']) ? (string)$w['cfg']['regionType'] : '';
        if ($type === 'catalog_listing' || $type === 'catalog_item_view') return !pg_sw_record_reads_segment($widgets, $pretty);
    }
    return false;
}

// The record of a form a pretty address names: array('id', 'reference_code',
// 'address_name'), or null.
function pg_sw_record_by_address($form_page_id, $address_name)
{
    $form_page_id = (int)$form_page_id;
    $address_name = trim((string)$address_name);
    if ($form_page_id <= 0 || $address_name === '') return null;
    $row = db_item(
        "SELECT id, page_id, reference_code, address_name, user_id, form_editor_user_id, complete FROM forms
         WHERE page_id = '" . $form_page_id . "'
           AND address_name = '" . e($address_name) . "'
         ORDER BY id ASC
         LIMIT 1");
    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * A pretty record address asked of a page built in the visual editor.
 *
 * Called by get_page.php before the page is drawn, with the page the address
 * starts with and the segment after it.
 *
 *   /<page>/<name>, the page shows the record (a Form Item View widget of a
 *   form with pretty URLs on): the record's reference code goes into
 *   $_GET['r'], where the widget, its comments and the page's canonical
 *   address read it. A name that matches no record, or one the widget's
 *   filters keep out, leaves an empty reference and the widget shows its
 *   not-found state, unless another live page shows the record
 *   (pg_record_moved_target()): then its code stays, and the page sends the
 *   visitor there.
 *
 *   /<list page>/<name>, the classic shape: a list widget whose detail page
 *   shows the same form sends the visitor on to the record's own address,
 *   when that page's record view is public, the visitor may open that
 *   page's private or membership folder and its filters let the record
 *   through.
 *
 * A page whose catalog widget reads the segment (a product, a product group;
 * pg_sw_catalog_reads_segment()) keeps it, and an explicit ?r= wins over the
 * segment.
 *
 * @return string '' when nothing more is to be done, else the address (from
 *                PATH) to send the visitor to
 */
function pg_sw_route_record_address($page_id, $segment)
{
    $page_id = (int)$page_id;
    $segment = trim((string)$segment);
    if ($page_id <= 0 || $segment === '') return '';
    if (isset($_GET['r']) && is_scalar($_GET['r']) && trim((string)$_GET['r']) !== '') return '';

    $item_view = null;
    $lists = array();
    $widgets = pg_sw_page_widgets($page_id);
    if (pg_sw_catalog_reads_segment($widgets)) return '';
    foreach ($widgets as $w) {
        $type = isset($w['cfg']['regionType']) ? (string)$w['cfg']['regionType'] : '';
        if ($type === 'form_item_view' && $item_view === null) $item_view = $w;
        if (in_array($type, pg_sw_form_list_types(), true)) $lists[] = $w;
    }

    if ($item_view !== null) {
        $form_page_id = pg_sw_form_widget_form_page_id($item_view['cfg']);
        if ($form_page_id > 0 && pg_sw_form_pretty_urls($form_page_id)) {
            $record = pg_sw_record_by_address($form_page_id, $segment);
            // A record the filters keep out keeps its name only for staff
            // who may edit it (pg_sw_record_staff_preview()); for everyone
            // else the name answers like an unknown one.
            if ($record && !pg_sw_record_route_keeps(
                pg_sw_record_filter_state($form_page_id, pg_sw_record_view_filters($item_view['cfg']), $record['id'], $page_id, pg_sw_record_asked_complete_only($item_view['cfg'], $record)),
                pg_sw_edit_chips_on(),
                function () use ($form_page_id) {
                    return pg_sw_can_edit_submitted_forms($form_page_id);
                }
            )) {
                $record = null;
            }
            if (!$record) {
                // A name the record had before: sent on to its name of
                // today, never drawn here.
                $address = pg_sw_route_old_record_address($page_id, $item_view['cfg'], $form_page_id, $segment);
                if ($address !== '') return $address;
                // A record another page shows now keeps its code: get_page.php
                // sends the visitor on (pg_record_moved_redirect()).
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');
                $record = pg_record_moved_by_name($page_id, $form_page_id, $segment);
            }
            $_GET['r'] = $record ? (string)$record['reference_code'] : '';
        }
        return '';
    }

    foreach ($lists as $w) {
        $form_page_id   = pg_sw_form_widget_form_page_id($w['cfg']);
        $detail_page_id = isset($w['cfg']['detail_page_id']) ? (int)$w['cfg']['detail_page_id'] : 0;
        if ($form_page_id <= 0 || $detail_page_id <= 0 || $detail_page_id === $page_id) continue;
        if (!pg_sw_form_pretty_urls($form_page_id)) continue;
        $detail_view = pg_sw_page_widget($detail_page_id, 'form_item_view', function ($c) use ($form_page_id) {
            return pg_sw_form_widget_form_page_id($c) === $form_page_id;
        });
        if (!$detail_view) continue;
        // A record view not open to every visitor (submitter_only,
        // logged_in) gets no redirect either: the 301 would tell a signed-out
        // visitor which names exist, drafts included. The answer is the one
        // an unknown name gets.
        if (!pg_sw_form_widget_public($detail_view['cfg'])) continue;
        // Nor does a detail page in a private or membership folder this
        // visitor may not open: this runs before any folder check, and the
        // 301 would name what the detail page's own sign-in answer keeps
        // hidden. A visitor with access keeps the redirect. Registration and
        // guest folders pass (second argument): anyone gets in by signing up
        // or choosing guest, and the 301 lets the detail page ask for that.
        $detail_page = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . $detail_page_id . "'" . pg_designer_not_binned_sql('page_folder') . " LIMIT 1");
        $detail_page_name = is_array($detail_page) ? (string)$detail_page['page_name'] : '';
        if ($detail_page_name === '') continue;
        if (!pg_preview_as_page_view_access($detail_page_id, $detail_page['page_folder'], true)) continue;
        // A live name first, then a name a record had before.
        $record = pg_sw_record_by_address($form_page_id, $segment);
        if (!$record && function_exists('pg_record_old_address_record')) {
            $record = pg_record_old_address_record($form_page_id, $segment);
        }
        if (!$record) continue;
        // A record the detail page's filters keep out gets no redirect: the
        // answer would tell which names exist.
        if (!pg_sw_record_passes_filters($form_page_id, pg_sw_record_view_filters($detail_view['cfg']), $record['id'], $detail_page_id, pg_sw_record_view_complete_only($detail_view['cfg']))) continue;
        // Under the language directory the visitor came in with (/en/...).
        return pg_sw_record_url($detail_page_name, $record['reference_code'], $record['address_name'],
            pg_sw_record_named_on_page($detail_page_id, $form_page_id), defined('LANGUAGE_PATH') ? LANGUAGE_PATH : null);
    }
    return '';
}

/**
 * A record view page asked for a name its record had before
 * (form_old_address): the record's address of today on this page, under the
 * checks a list's redirect to it makes (a public record view, a folder the
 * visitor may open, the view's filters), so an old name tells no more than a
 * live one. '' when no record had the name or a check fails: the page then
 * answers as for an unknown name. A record without a name today (a title in
 * Arabic) is sent on to its reference code.
 *
 * @param int    $page_id      the page asked for
 * @param array  $cfg          its Form Item View widget's settings
 * @param int    $form_page_id the custom form's page
 * @param string $segment      the name asked for
 * @return string
 */
function pg_sw_route_old_record_address($page_id, $cfg, $form_page_id, $segment)
{
    if (!function_exists('pg_record_old_address_record')) return '';
    $record = pg_record_old_address_record($form_page_id, $segment);
    if (!$record) return '';
    if (!pg_sw_form_widget_public($cfg)) return '';
    $page = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1");
    $page_name = is_array($page) ? (string)$page['page_name'] : '';
    if ($page_name === '' || !pg_preview_as_page_view_access($page_id, $page['page_folder'], true)) return '';
    if (!pg_sw_record_passes_filters($form_page_id, pg_sw_record_view_filters($cfg), $record['id'], $page_id, pg_sw_record_view_complete_only($cfg))) return '';
    return pg_sw_record_url($page_name, $record['reference_code'], $record['address_name'], true, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : null);
}

// The name of a page a widget's setting chose, for a link to it: '' when the
// page is gone or in the Recycle Bin, where its parked name answers 410. Read
// once per request, as pg_page_name_for_link().
function pg_sw_live_page_name($page_id)
{
    static $names = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return '';
    if (!isset($names[$page_id])) {
        $names[$page_id] = (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $page_id . "'" . pg_designer_not_binned_sql('page_folder') . " LIMIT 1");
    }
    return $names[$page_id];
}

// The address a list links each record to: the detail page's, resolved once
// per render and kept for the request (several lists of a page often share
// one). A detail page that shows another form gives no address (its
// widget would not find the record), nor does one in the Recycle Bin. Returns array('page_name' => '' when
// there is none, 'pretty' => bool).
function pg_sw_list_detail_target($detail_page_id, $custom_form_page_id)
{
    static $targets = array();
    $out = array('page_name' => '', 'pretty' => false);
    $detail_page_id = (int)$detail_page_id;
    $custom_form_page_id = (int)$custom_form_page_id;
    if ($detail_page_id <= 0 || $custom_form_page_id <= 0) return $out;
    $key = $detail_page_id . '|' . $custom_form_page_id;
    if (isset($targets[$key])) return $targets[$key];

    // A classic form item view page bound to the same form.
    $name = (string)db_value(
        "SELECT page.page_name
         FROM page
         INNER JOIN form_item_view_pages
                 ON form_item_view_pages.page_id = page.page_id
                AND form_item_view_pages.collection = 'a'
                AND form_item_view_pages.custom_form_page_id = '" . $custom_form_page_id . "'
         WHERE page.page_id = '" . $detail_page_id . "'" . pg_designer_not_binned_sql('page.page_folder') . "
         LIMIT 1"
    );
    $classic = ($name !== '');
    // A page built in the visual editor shows the record through a
    // form_item_view widget; it must be bound to the same form.
    if (!$classic && pg_sw_page_widget($detail_page_id, 'form_item_view', function ($c) use ($custom_form_page_id) {
        return pg_sw_form_widget_form_page_id($c) === $custom_form_page_id;
    })) {
        $name = pg_sw_live_page_name($detail_page_id);
    }
    $out['page_name'] = $name;
    // A classic detail page answers only ?r= under its own name; its pretty
    // address is the classic list page's (get_page.php).
    $out['pretty'] = ($name !== '' && !$classic && pg_sw_record_named_on_page($detail_page_id, $custom_form_page_id));
    return $targets[$key] = $out;
}

// ============================================================================
// Render a form_item_view system widget — single submitted-form detail.
//
// Companion to _render_system_widget_form_list: the list view's
// ^^__detail_url^^ token links here (`?r=<reference_code>`). This renderer
// resolves that reference back to a `forms` row, joins all of its `form_data`,
// and applies tokens to the loop_area template ONCE (no iteration).
//
// Differs from form_list_view in three ways:
//   1. No pagination, no search, no order_by, no max_results — there's only
//      ever one record in scope.
//   2. ?r= is the trigger; missing ?r= or no matching row → not_found_message
//      (configurable). Empty `?r=` is intentional, not an error.
//   3. Access control is per-record audience (public / submitter_only /
//      logged_in), not per-list-row audience like form_list_view's viewer_filter.
//
// Tokens (loop_area template + static portion) — the same registry
// form_list_view resolves, so a design moves between the two widgets intact:
//   ^^{standard_field}^^    — everything pg_sw_standard_fields() carries
//                             (reference_code, submitted_date_and_time,
//                             submitter, tracking_code, address_name,
//                             number_of_comments, newest_comment …), with the
//                             optional %%format%% suffix on date fields
//   ^^form_item_view^^      — this page's URL with ?r= preserved (canonical self)
//   ^^submitted_form_id^^   — forms.id
//   ^^submitter_user_id^^   — forms.user_id
//   ^^submitter_name^^      — the contact's name, never the username (a
//                             public byline binds this, not submitter)
//   ^^not_found^^           — empty when the record is shown; the configured
//                             message when ?r= is missing or the visitor may
//                             not see it (wrap a hide/show region around it);
//                             ^^__not_found_message^^ is the same value under
//                             the name the catalog and calendar widgets use
//   ^^{form_field.name}^^   — value from form_data
//   ^^{form_field.name}__file_name^^ — a file upload's name; the field itself
//                                   is the file's address
//   ^^{form_field.name}__label^^  — when show_field_labels is on, the field's
//                                   label as a separate token
//
// Config:
//   custom_form_page_id   — bound custom form (page.page_id of page_type=custom_form)
//   not_found_message     — string shown via ^^not_found^^ token when miss
//   hide_when_not_found   — bool, default on: with no record, the loop_area
//                           keeps only what is meant for that state
//                           (pg_sw_prune_record_layout())
//   access_control        — 'public' | 'submitter_only' | 'logged_in'
//   show_field_labels     — bool: emit {field}__label tokens beside the values
//   title_field, title_suffix — the page's <title> (pg_sw_record_title())
//   likes                 — bool, default off: signed-in members like the
//                           record (includes/fn/record_likes.php)
//   filters               — the list widget's filters: a record outside them
//                           is not found (pg_sw_record_passes_filters());
//                           an e-mail page shows its record regardless, and
//                           staff who may edit it see it marked not live
//                           (pg_sw_record_staff_preview())
//   (no key)              — the record shown counts one view on this page,
//                           in get_page.php (pg_sw_record_view_seen())
//
// URL params:
//   r — reference_code (matches Pinegrap's classic form item view convention);
//       on /<page>/<address name> of a form with pretty URLs on, get_page.php
//       fills it from the name (pg_sw_route_record_address())
function _render_system_widget_form_item_view($custom_form_page_id, $tree_json, $widget_id, $cfg = array())
{
    $custom_form_page_id = (int)$custom_form_page_id;
    $widget_id           = (int)$widget_id;
    if ($custom_form_page_id <= 0 || $tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    // ── Config resolution ────────────────────────────────────────────────
    $not_found_message = (isset($cfg['not_found_message']) && is_string($cfg['not_found_message']) && $cfg['not_found_message'] !== '')
                            ? $cfg['not_found_message']
                            : lang('No records found.');
    $access_control = isset($cfg['access_control']) ? (string)$cfg['access_control'] : 'public';
    if (!in_array($access_control, array('public', 'submitter_only', 'logged_in'), true)) {
        $access_control = 'public';
    }
    $show_field_labels = !empty($cfg['show_field_labels']);

    // Decode + split the widget tree into static + loop-template halves.
    // The loop_area renders ONCE (no iteration). If the tree has no loop_area
    // we render the whole tree as the template, matching form_list_view's
    // legacy fallback so designers without a loop_area still get output.
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';
    // Messages: liveform 'form_item_view', as on the legacy page (a record
    // saved through send_to leaves its notice there).
    _pg_inject_messages_node($tree_decoded, 'form_item_view');
    pg_sw_record_href_bindings($tree_decoded);
    pg_sw_option_conditions($tree_decoded, $custom_form_page_id);
    // Links to another page with the record's values: a token each, and
    // their pages read once (pg_sw_page_link_bindings()). Before the copy
    // below, so the no-record layout carries the same tokens.
    $page_links = pg_sw_page_link_bindings($tree_decoded);
    pg_sw_page_link_resolve($page_links);
    // Fields of the records this record points at (includes/fn/collections.php).
    $refs = pg_coll_ref_bindings($tree_decoded);
    // The tree as designed, for the no-record layout below.
    $tree_designed = $tree_decoded;
    // "Was this helpful?" answers a collection's record on its page; in an
    // e-mail, or on another form, its buttons stay hidden (kb_votes.php).
    $_fiv_render_ctx = pg_sw_render_context();
    $kb_vote_open    = empty($_fiv_render_ctx['email']) && pg_kb_vote_form_open($custom_form_page_id);
    // Members' likes: how this visitor likes, '' while the switch is off.
    $like_page_id = (int)_pg_sw_current_page_id();
    $like_mode    = pg_record_like_mode($cfg, $widget_id, $like_page_id, !empty($_fiv_render_ctx['email']));
    $like_own     = ($like_mode !== '') && (strpos($tree_json, 'record_like_count') !== false)
        && (bool)pg_sw_form_yields(array('record_like_count' => true), $custom_form_page_id);
    // The record template (loop_area) and the surround, drawn from a tree.
    $draw = function ($tree) use ($kb_vote_open, $like_mode, $like_page_id, $like_own) {
        // The like's control, count and conditions, before the marks below.
        $like_said = false;
        pg_record_like_bindings($tree, $like_mode, $like_page_id, true, $like_said, $like_own);
        // Visibility flag has_new_account, known once the record is read.
        _pg_sw_mark_visibility($tree);
        // The in-browser summary's button and box.
        _pg_sw_apply_ai_summary_bindings($tree);
        // The Yes and No buttons of "Was this helpful?".
        _pg_sw_apply_kb_vote_bindings($tree, $kb_vote_open);
        $split = _split_widget_tree($tree);
        if ($split['loop_children'] === null) {
            return array(trim(_render_tree_node($tree, 0, 0)), '', $split);
        }
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        return array(trim($loop_template), trim(_render_tree_node($split['static_tree'], 0, 0)), $split);
    };
    list($loop_template, $static_html, $split) = $draw($tree_decoded);

    // ── Resolve the requested record ─────────────────────────────────────
    // Empty ?r= is treated as "no record" (not an error) — designer might
    // place this widget on a page hit without a reference, and we want the
    // not_found template to render gracefully.
    // Which standard fields this design prints decides what the record query
    // reads — the same rule the listing follows. `?r=` identifies the record,
    // and the detail page whose view counters apply is this page itself.
    $template_tokens = pg_sw_template_tokens($loop_template . $static_html) + pg_sw_page_link_tokens($page_links);
    // As on the list: a standard name the form has its own field for is not
    // selected (pg_sw_yielded_standard_names()).
    $form_yields     = pg_sw_form_yields($template_tokens, $custom_form_page_id);
    $standard_skip   = array_merge(array('reference_code', 'address_name'), $form_yields);
    $standard_sql    = pg_sw_standard_sql($template_tokens, _pg_sw_current_page_id(), $standard_skip);

    // ?r[]=x is no reference, not an "Array to string conversion" warning.
    $reference_code = (isset($_GET['r']) && is_scalar($_GET['r'])) ? trim((string)$_GET['r']) : '';
    // An e-mail page (a form's confirmation or notification) is drawn for
    // the record just submitted: its id comes with the call, not the URL.
    $sw_ctx          = pg_sw_render_context();
    $email_record_id = (!empty($sw_ctx['email']) && !empty($sw_ctx['form_id'])) ? (int)$sw_ctx['form_id'] : 0;
    $form_row = null;
    if ($email_record_id > 0) {
        $form_row = db_item(
            "SELECT forms.id, forms.page_id, forms.user_id, forms.form_editor_user_id,
                    forms.reference_code, forms.submitted_timestamp, forms.address_name,
                    forms.tracking_code, forms.complete, forms.quiz_score
                    {$standard_sql['select']}
             FROM forms
             {$standard_sql['join']}
             WHERE forms.page_id = '" . (int)$custom_form_page_id . "'
               AND forms.id      = '" . $email_record_id . "'
             LIMIT 1"
        );
    } elseif ($reference_code !== '' && strlen($reference_code) <= 100) {
        $form_row = db_item(
            "SELECT forms.id, forms.page_id, forms.user_id, forms.form_editor_user_id,
                    forms.reference_code, forms.submitted_timestamp, forms.address_name,
                    forms.tracking_code, forms.complete, forms.quiz_score
                    {$standard_sql['select']}
             FROM forms
             {$standard_sql['join']}
             WHERE forms.page_id   = '" . (int)$custom_form_page_id . "'
               AND forms.reference_code = '" . e($reference_code) . "'
             LIMIT 1"
        );

        // Register the article/record for visitor tracking. Registered before
        // the access check below on purpose: a denied view is still a view of
        // this record, and treating it as an unnamed hit on the host page
        // would put it back in the bucket this change exists to empty.
        if (is_array($form_row) && !empty($form_row['id'])) {
            pg_track_content('form', $form_row['id']);
        }
    }

    // ── Access control ───────────────────────────────────────────────────
    // Translates the cfg.access_control enum into a single allowed/denied bit.
    // We treat denied as a "not found" state — same UX as missing record so
    // the page never leaks the existence of a record the visitor can't see.
    // 'submitter_only' is the legacy submitter security: see
    // pg_sw_submitted_form_visible().
    // The e-mail's recipient was chosen by the server (the sender, the
    // form's administrators), not by whoever holds the session.
    // A record outside the widget's filters (a draft under a "Status is
    // equal to Published" filter) is not there for the address either.
    // Staff who may edit the form's records see such a record, marked not
    // live (pg_sw_record_staff_preview(); get_page.php sends the strip and
    // the headers); it counts no view.
    $staff_preview = false;
    if ($form_row && $email_record_id === 0) {
        $answer = pg_sw_record_view_answer(
            true,
            pg_sw_submitted_form_visible($form_row, $access_control, _pg_sw_current_page_id()),
            false,
            pg_sw_record_filter_state($custom_form_page_id, pg_sw_record_view_filters($cfg), $form_row['id'], _pg_sw_current_page_id(), pg_sw_record_draw_complete_only($cfg, $form_row)),
            pg_sw_edit_chips_on(),
            function () use ($custom_form_page_id) {
                return pg_sw_can_edit_submitted_forms($custom_form_page_id);
            }
        );
        $staff_preview = $answer['staff_preview'];
        $allowed = $answer['visible'] || $staff_preview;
        if ($staff_preview) pg_sw_record_staff_preview_shown((int)$form_row['id']);
    } else {
        $allowed = true;
    }
    $found_and_allowed = ($form_row && $allowed);
    if ($found_and_allowed && $email_record_id === 0) {
        $form_row = pg_sw_record_comment_counts(array($form_row), _pg_sw_current_page_id(), $custom_form_page_id)[0];
    }

    // With pretty URLs on, the segment names the record (the router turned
    // it into ?r=): the page does not answer 404 for it as an unread one.
    // Beside a catalog widget that reads it, that widget answers for it.
    if ($email_record_id === 0 && pg_sw_request_segment() !== '' && pg_sw_record_named_on_page(_pg_sw_current_page_id(), $custom_form_page_id)) {
        pg_sw_segment_read(true);
    }

    // The address asked for a record (?r=, or a name under the page, unless
    // a catalog widget on the page reads that segment instead) and there is
    // none to show: a 404, not the page.
    if (!$found_and_allowed && $email_record_id === 0) {
        $asked = ($reference_code !== '');
        if (!$asked && pg_sw_request_segment() !== '') {
            $asked = !pg_sw_catalog_reads_segment(pg_sw_page_widgets(_pg_sw_current_page_id()));
        }
        if ($asked) {
            // A page converted from the classic type ends in the error page.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
            pg_converted_missing_record_answer($form_row, $access_control);
            pg_sw_item_missing(true);
        }
        // The bare record page (/blog-detay) asked for none: it shows only
        // the not-found text, so it stays out of the index.
        // A page converted from the classic type answers 404 as it did.
        if (!$asked && $reference_code === '' && pg_sw_request_segment() === '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
            pg_converted_bare_item_answer('form_item_view');
            pg_sw_item_view_bare(true);
        }
    }

    // The record shown here counts one view on this page. Only registered:
    // get_page.php does the counting once the page has been sent, so a
    // background render (search index, SEO pass, canvas preview, e-mail)
    // never counts, and the flags below only say so twice. A record not
    // found, denied or outside the filters is never registered.
    if ($found_and_allowed && !$staff_preview && $email_record_id === 0 && empty($sw_ctx['email'])
        && !(function_exists('pg_seo_rendering') && pg_seo_rendering())
        && !(defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)) {
        pg_sw_record_view_seen((int)$form_row['id'], _pg_sw_current_page_id());
    }

    // A page converted from the classic type: its Back and Edit buttons lead
    // where the classic page's do, and its edit form is the classic page's.
    $classic_buttons = null;
    if (!empty($cfg['classic_row']) && $found_and_allowed && $email_record_id === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');
        $classic_buttons = pg_classic_record_widget_buttons($cfg, $form_row);
        if ($classic_buttons !== null && $classic_buttons['form'] !== '') return $classic_buttons['form'];
    }

    // No record to show: the record's layout would print as a column of
    // empty fields. Unless the widget is set to keep it, the record template
    // keeps only what is meant for this state, and a design that shows the
    // not-found state nowhere gets the message where the record would be.
    if (!$found_and_allowed && (!isset($cfg['hide_when_not_found']) || !empty($cfg['hide_when_not_found']))) {
        $tree_missing  = $tree_designed;
        $shows_message = pg_sw_prune_record_layout($tree_missing);
        list($loop_template, $static_html, $split) = $draw($tree_missing);
        if (!$shows_message) {
            $loop_template .= pg_sw_state_message_html($not_found_message, $split['loop_parent'], 'pg-sw-not-found');
        }
    }

    // Helper: build current page URL with `?r=<code>` for the ^^form_item_view^^ token.
    // Mirrors form_list_view's detail-link convention so the same token name
    // works in both widget kinds (designer can paste the same link patterns).
    $self_url = '';
    if (defined('PATH')) {
        // Reconstruct slug from $_GET['page'] (router writes the resolved page slug there)
        $page_slug = isset($_GET['page']) ? (string)$_GET['page'] : '';
        if ($page_slug !== '') {
            // Strip trailing /<group>/... segments — keep only the page slug itself
            $first_slash = mb_strpos($page_slug, '/');
            if ($first_slash !== false) $page_slug = mb_substr($page_slug, 0, $first_slash);
            // The record's own address: its name when this page answers for
            // it (pg_sw_route_record_address()), else its reference code.
            $self_url = $found_and_allowed
                ? pg_sw_record_url($page_slug, $form_row['reference_code'], $form_row['address_name'], pg_sw_record_named_on_page(_pg_sw_current_page_id(), $custom_form_page_id))
                : PATH . encode_url_path($page_slug);
        }
    }

    // ── Build the token map ──────────────────────────────────────────────
    $custom = array();
    // The record's values as stored, for the links to another page (the
    // list there compares stored values, not a translation).
    $custom_source = array();
    $panel_edit_url = '';
    $designer_url = '';
    if (!$found_and_allowed) {
        // No record, or one this visitor may not see. Only the widget's own
        // state answers; every field identifier is left unanswered and swept,
        // so the designer's not_found region renders and nothing else does.
        $form_row = array();
        $extra    = array(
            'form_item_view'         => '#',
            'submitted_form_id'      => '',
            'submitter_user_id'      => '',
            'not_found'              => $not_found_message,
            '__not_found_message'    => $not_found_message,
            '__new_account_email'    => '',
            '__new_account_password' => '',
            '__new_account_set_password_url' => '',
            '__edit_url'             => '',
            '__back_url'             => '',
        ) + pg_sw_entity_values('form_record', null);
        // No record: the page's record is not found (page_facts.php).
        pg_page_record_publish('form_record', null);
    } else {
        // Pull all form_data rows for the matched submission. Same JOIN shape
        // as form_list_view's batch fetcher (single `form_id`) — file-upload
        // fields resolve to a public URL via OUTPUT_PATH + files.name.
        $data_rows = db_items(
            "SELECT
                '" . (int)$form_row['id'] . "' AS form_id,
                form_data.id        AS data_id,
                form_data.data,
                form_data.name      AS data_name,
                form_data.file_id   AS data_file_id,
                form_data.form_field_id AS field_id,
                form_fields.name    AS field_name,
                form_fields.label   AS field_label,
                form_fields.type    AS field_type,
                form_fields.wysiwyg AS field_wysiwyg,
                form_fields.office_use_only AS field_office_use,
                form_fields.rss_field AS field_rss,
                form_fields.contact_field AS field_contact,
                form_fields.page_id AS field_page_id,"
                . (pg_coll_ready() ? " form_fields.collection_kind AS field_coll_kind," : "")
                . (pg_schema_has('form_fields', 'rules') ? " form_fields.rules AS field_rules," : "")
                . pg_tr_field_on_column() . "
                files.name          AS file_name
             FROM form_data
             LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
             LEFT JOIN files       ON form_data.file_id       = files.id
             WHERE form_data.form_id = '" . (int)$form_row['id'] . "'"
        );
        // An update time that does not count reads as empty.
        $data_rows = pg_record_update_rows((array)$data_rows);
        // An answer given for a renamed option reads as it is called today.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
        $data_rows = pg_cf_option_rows_today($data_rows);
        // A real customer's e-mail, phone and address are masked in a
        // Preview drawn for a signed-in visitor.
        if (pg_preview_as_viewer()['signed_in'] && pg_preview_as_viewer()['preview']) {
            $data_rows = pg_preview_as_mask_rows((array)$data_rows);
        }
        // An e-mail prints a chosen option's text where a reader reads it.
        if ($email_record_id > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
            $data_rows = pg_form_mail_option_rows($data_rows, $custom_form_page_id);
        }
        // The rows of the lists inside the record, drawn by the finish pass;
        // the record is this page's own words ('own').
        pg_sw_list_publish('form_record', $data_rows, array('translate' => !empty($cfg['translate_records']), 'own' => true));

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
        $indexed = pg_sw_index_form_data(pg_record_rich_text_rows($data_rows));
        $custom  = isset($indexed[(int)$form_row['id']]) ? $indexed[(int)$form_row['id']] : array();
        $custom_source = $custom;

        // The record's texts in the page's language, when the widget includes
        // its records in the translation (includes/fn/translate.php). They
        // are this page's own words: it stays out of the search engines
        // until they are translated and reviewed, while a list's records
        // never keep a page out.
        if (!empty($cfg['translate_records'])) {
            $custom = pg_tr_record_fields($custom, true);
        }
        $by_record = array((int)$form_row['id'] => $custom);
        pg_coll_ref_fill($refs, $by_record, array((int)$form_row['id'] => $custom_source));
        $custom = $by_record[(int)$form_row['id']];

        // An account the form's auto-registration just opened for this
        // visitor: the confirmation page tells them how to sign in, as the
        // legacy custom form confirmation screen did. No password is handed
        // out. The set password link, for the visitor alone, has a token of
        // its own for a button's href; the password token, which older
        // designs print as text, carries a sentence with that link
        // (pg_cf_new_account_password_note()).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
        $form_row = pg_account_opening_record_shown($form_row);
        $new_account_email = pg_cf_new_account_email((int)$form_row['id']);
        $new_account_link  = ($new_account_email !== '') ? pg_cf_new_account_link((int)$form_row['id']) : '';
        $new_account_note  = ($new_account_email !== '')
            ? pg_cf_new_account_password_note($new_account_link, pg_cf_new_account_for_submitter(), pg_cf_new_account_link_mailed((int)$form_row['id'])) : '';

        // The record's edit link, for whoever may edit this form's
        // submissions: the designer on this page and record where the
        // person may change the page there, else the panel's screen.
        $panel_edit_url = ($classic_buttons === null && pg_sw_can_edit_submitted_forms($custom_form_page_id))
            ? pg_sw_backend_edit_url('edit_submitted_form.php', (int)$form_row['id']) : '';
        $designer_url = ($panel_edit_url !== '') ? pg_rec_site_record_link((int)$form_row['id']) : '';
        $extra = array(
            'form_item_view'         => $self_url !== '' ? $self_url : '#',
            'submitted_form_id'      => (string)$form_row['id'],
            'submitter_user_id'      => (string)$form_row['user_id'],
            'not_found'              => '',  // empty when found — the not_found region renders empty
            '__not_found_message'    => '',
            '__new_account_email'    => h($new_account_email),
            '__new_account_password' => h($new_account_note),
            // Empty unless the link is live and the viewer sent the form.
            '__new_account_set_password_url' => h($new_account_link),
            // A design's own Edit button gives the pencil chip's link.
            '__edit_url'             => h($classic_buttons === null ? pg_rec_site_edit_url($designer_url, $panel_edit_url) : $classic_buttons['edit_url']),
            '__back_url'             => h($classic_buttons['back_url'] ?? ''),
        );

        // The record's allow-listed values (widgets_entity_fields.php): the
        // quiz score of a quiz form, the title, summary, picture, date and
        // author the record's page shows anybody. This view shows one record
        // to whoever may open it; the list view offers none of them. A form
        // saved for later has no score yet.
        $_fiv_entity = pg_sw_entity_values('form_record', $form_row + array(
            'quiz' => empty($form_row['complete']) ? 0 : (int)db_value("SELECT quiz FROM custom_form_pages WHERE page_id = '" . $custom_form_page_id . "' LIMIT 1"),
            'post_author' => pg_submitted_form_author_name((int)$form_row['id']),
        ) + pg_sw_entity_post_values($data_rows, $custom), array(
            'format_stamp' => function ($stamp) { return date(pg_sw_default_date_format('date'), $stamp); },
        ));
        $extra += array_map('h', $_fiv_entity);
        // The record is the page's record (page_facts.php), with its public
        // fields by name for the elements outside the widget.
        $record_values = $_fiv_entity + pg_sw_entity_field_values($data_rows, $custom);
        if ($email_record_id > 0) {
            $texts = pg_form_mail_option_values($data_rows, $email_record_id, $custom, array_diff_key(array_intersect_key(pg_sw_standard_fields(), $form_row),
                array_filter(array_flip(array_keys($custom)), 'pg_sw_form_field_wins', ARRAY_FILTER_USE_KEY)) + $extra);
            $custom += $texts['custom'];
            $record_values += $texts['fields'];
            $loop_template = pg_form_mail_option_tokens($loop_template, $texts['names']);
            $static_html   = pg_form_mail_option_tokens($static_html, $texts['names']);
        }
        pg_page_record_publish('form_record', $record_values, $data_rows);

        // Optional label tokens: {field}__label beside the value, when toggled on.
        if ($show_field_labels && is_array($data_rows)) {
            foreach ($data_rows as $data_row) {
                if (empty($data_row['field_name'])) continue;
                $extra[mb_strtolower((string)$data_row['field_name'], 'UTF-8') . '__label'] =
                    isset($data_row['field_label']) ? h((string)$data_row['field_label']) : '';
            }
        }
    }

    // The AI assistants' links carry the record's address, so they are
    // filled only for a record anybody may open, on the page itself: an
    // assistant cannot open a page behind a sign-in (the widget's own access
    // setting or the page's folder) nor a record only staff are shown, and an
    // e-mail has no page of its own.
    $ai_page_url = ($found_and_allowed && !$staff_preview && (empty($cfg['classic_row']) || !empty($form_row['complete'])) && $access_control === 'public' && empty($sw_ctx['email']) && $self_url !== ''
        && pg_sw_feed_page_access(_pg_sw_current_page_id()) === 'public')
        ? pg_sw_ai_page_url($self_url) : '';
    $extra = array_merge($extra, pg_sw_ai_tokens($ai_page_url, $cfg));
    // The record's likes, for a record the site shows (not one only staff
    // see). A form's own field named record_like_count keeps the token.
    $likes = array('count' => 0, 'liked' => false, 'ok' => false);
    if ($like_mode !== '' && $found_and_allowed && !$staff_preview && pg_record_like_drawn($loop_template . $static_html)) {
        $likes = pg_record_like_state($form_row);
        // The end of the voting is told to the record's sender too.
        $likes['ok'] = $likes['ok'] || ($like_mode === 'ended');
    }
    if ($like_mode !== '') {
        $extra['pg_record_like_action']  = $likes['liked'] ? 'unlike' : 'like';
        $extra['pg_record_like_pressed'] = $likes['liked'] ? 'true' : 'false';
        if (!in_array('record_like_count', $form_yields, true)) {
            $extra['record_like_count'] = h(pg_record_like_count_shown($likes['count']));
        }
    }
    // Links to another page, valued from the record, in the record template
    // and the surround alike. With no record to show every value is empty
    // and such a link opens the bare page.
    $extra += pg_sw_page_link_values($page_links, $form_row, $custom_source, array(
        'form_item_view'    => pg_sw_page_link_record_value($extra['form_item_view'], pg_sw_ai_page_url($extra['form_item_view'] !== '#' ? (string)$extra['form_item_view'] : '')),
        'submitted_form_id' => (string)$extra['submitted_form_id'],
        'submitter_user_id' => (string)$extra['submitter_user_id'],
    ));

    // ── Apply tokens to template + static_html (single render, NO loop) ──
    if (!empty($cfg['classic_row']) && $found_and_allowed) {
        // A converted classic record page: its conditions and dates read as
        // the classic page reads them (includes/fn/classic_record_row.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_row.php');
        $classic_fields = pg_classic_row_fields($custom_form_page_id);
        $classic_values = pg_classic_row_values(pg_record_rich_text_rows($data_rows), $classic_fields);
        $rendered = pg_sw_hide_empty_fields(pg_classic_row_html($loop_template, $form_row, $classic_values[(int)$form_row['id']] ?? array(), $classic_fields, $extra, false));
    } else {
        $rendered = pg_sw_hide_empty_fields(pg_sw_sweep_tokens(pg_sw_apply_tokens($loop_template, $form_row, $custom, $extra)));
    }
    $static   = $static_html;
    if ($static !== '') {
        $static = pg_sw_hide_empty_fields(pg_sw_sweep_tokens(pg_sw_apply_tokens($static, $form_row, $custom, $extra)));
    }

    // Sent from this browser session: the page a form hands its visitor to
    // after they submit (a thank-you, the first message of a conversation).
    $own_codes = (isset($_SESSION['software']['submitted_form_reference_codes']) && is_array($_SESSION['software']['submitted_form_reference_codes']))
        ? $_SESSION['software']['submitted_form_reference_codes'] : array();
    $flags = array(
        'has_new_account'        => $found_and_allowed && $extra['__new_account_email'] !== '',
        'has_set_password_link'  => $found_and_allowed && $extra['__new_account_set_password_url'] !== '',
        'record_found'           => (bool)$found_and_allowed,
        'record_not_found'       => !$found_and_allowed,
        'submitted_this_session' => $found_and_allowed && in_array((string)$form_row['reference_code'], array_map('strval', $own_codes), true),
        'can_edit'               => $found_and_allowed && $extra['__edit_url'] !== '',
        'has_back_button'        => $found_and_allowed && $extra['__back_url'] !== '',
        'has_ai_links'           => $ai_page_url !== '',
        // Read by the like's own marks while its switch is on.
        'record_has_likes'       => $likes['count'] > 0,
        'record_liked_by_me'     => $likes['liked'],
    );
    // The pencil on the record itself, for a design that places no Edit
    // button of its own: the designer on this page and record where the
    // person may change the page there, else the panel's screen.
    if ($flags['can_edit'] && $classic_buttons === null && strpos($loop_template . $static_html, '^^__edit_url^^') === false) {
        $rendered = ($designer_url !== '')
            ? pg_sw_add_edit_chip($rendered, $designer_url, lang('Edit record'), 'forms')
            : pg_sw_add_edit_chip($rendered, $panel_edit_url, lang('Edit the record'), 'forms');
    }
    // In kiosk mode the set password link went by e-mail alone: a layout that
    // does not print the note says so above the record.
    if ($found_and_allowed && pg_cf_new_account_link_mailed((int)$form_row['id'])
        && strpos($loop_template . $static_html, '^^__new_account_password^^') === false) {
        $rendered = '<div class="alert alert-info pg-form-told" role="status">' . $extra['__new_account_password'] . '</div>' . $rendered; /* @pg-site-output */
    }
    if ($found_and_allowed) {
        $rendered = pg_account_opening_alert(pg_account_opening_form_told((int)$form_row['id'])) . $rendered;
    }
    $closed = (string)($classic_buttons['closed'] ?? '');
    // Above the buttons of the classic page's built-in layout, below a layout file.
    if ($closed !== '' && strpos($static, '<div class="software_form_item_view">') !== false) {
        $rendered .= $closed;
        $closed = '';
    }
    $drawn = _pg_sw_resolve_visibility(($static === '') ? $rendered : str_replace('<!--pg-loop-slot-->', $rendered, $static), $flags + array('pg_record_like_ok' => $likes['ok'])) . $closed;
    return ($like_mode === '') ? $drawn : pg_record_like_finish($drawn, $likes['count'] > 0, $likes['liked'], $like_mode === 'press' && $likes['ok']);
}

// Does $node stand for the no-record state of a form_item_view widget:
// shown only when there is no record, or carrying the not-found message?
function _pg_sw_is_not_found_node($node)
{
    $b = (is_array($node) && isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    return (isset($b['eo_visible_if']) && $b['eo_visible_if'] === 'record_not_found')
        || (isset($b['text']) && in_array($b['text'], array('not_found', '__not_found_message'), true));
}

// $nodes cut to what a page with no record to show keeps: the elements for
// that state (whole), the message area, and the elements around them.
// Anything shown only in another state goes: with no record, every other
// flag a form_item_view widget knows is off.
function _pg_sw_keep_for_not_found($nodes)
{
    $out = array();
    foreach ((array)$nodes as $node) {
        if (!is_array($node)) continue;
        if (_pg_sw_is_not_found_node($node)
            || (isset($node['type'], $node['props']['contentType']) && $node['type'] === 'content' && $node['props']['contentType'] === 'messages')) {
            $out[] = $node;
            continue;
        }
        if (!empty($node['props']['_bindings']['eo_visible_if'])) continue;
        if (empty($node['children']) || !is_array($node['children'])) continue;
        $kept = _pg_sw_keep_for_not_found($node['children']);
        if (!$kept) continue;
        $node['children'] = $kept;
        $out[] = $node;
    }
    return $out;
}

// A form_item_view tree as it shows when there is no record: the record
// template (the main loop_area's children; the whole widget when it has no
// main loop_area) cut by _pg_sw_keep_for_not_found(), the surround as
// designed. A list inside a record (a loop_area with props.source) is not
// the record template. Returns whether the tree still shows the no-record
// state anywhere - a not-found message, an element shown only then. When it
// does not, the renderer writes the message itself.
function pg_sw_prune_record_layout(&$tree)
{
    if (!is_array($tree)) return false;
    $cut = function (&$node) use (&$cut) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return false;
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_list_is_sourced($child)) continue;
            if (isset($child['type']) && $child['type'] === 'loop_area') {
                $node['children'][$i]['children'] = _pg_sw_keep_for_not_found(isset($child['children']) ? $child['children'] : array());
                return true;
            }
            if ($cut($node['children'][$i])) return true;
        }
        return false;
    };
    if (!$cut($tree) && !empty($tree['children'])) {
        $tree['children'] = _pg_sw_keep_for_not_found($tree['children']);
    }

    $shows = function ($node) use (&$shows) {
        if (!is_array($node)) return false;
        if (_pg_sw_is_not_found_node($node)) return true;
        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            if ($shows($child)) return true;
        }
        return false;
    };
    return $shows($tree);
}

// The <title> of a page that shows a record through its form_item_view
// widget, from the widget's settings: the value of the field it names
// (title_field, a field of the form or a standard field such as the
// reference code), else $rss_title (the form's RSS title fields), followed
// by title_suffix ("| Inbox"). '' when there is no text, and the page keeps
// its own title. $values: field name => the record's value, as plain text.
function pg_sw_record_title($cfg, $values, $rss_title = '')
{
    $cfg   = is_array($cfg) ? $cfg : array();
    $field = isset($cfg['title_field']) ? strtolower(trim((string)$cfg['title_field'])) : '';
    $title = '';
    if ($field !== '' && is_array($values) && isset($values[$field])) {
        $title = trim(preg_replace('/\s+/u', ' ', (string)$values[$field]));
    }
    if ($title === '') $title = trim((string)$rss_title);
    if ($title === '') return '';

    $suffix = isset($cfg['title_suffix']) ? trim((string)$cfg['title_suffix']) : '';
    if ($suffix !== '' && function_exists('pg_tr_text')) $suffix = trim((string)pg_tr_text($suffix, 'text', 'seo'));
    return ($suffix !== '') ? $title . ' ' . $suffix : $title;
}

// The in-browser summary (assets/js/pg_ai_summary.js), bound rather than
// hand-wired:
//   button   _bindings.action = 'ai_summarize' → data-pg-ai-summarize; a
//            plain button (a link keeps no address to follow), shown by the
//            script only in a browser that can summarize
//   any      _bindings.text   = '__ai_summary' → data-pg-ai-summary, the box
//            the summary is written into, shown once there is one
// Both start hidden twice over: by the attribute, and by d-none for a design
// whose display utilities (d-flex and the like) would show a [hidden]
// element anyway. The script takes both away.
function _pg_sw_apply_ai_summary_bindings(&$node)
{
    if (!is_array($node)) return;
    $b    = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $type = isset($node['type']) ? $node['type'] : '';
    $tag  = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';

    $mark = function (&$n, $add) {
        $kept = array();
        foreach ((isset($n['props']['_attrs']) && is_array($n['props']['_attrs'])) ? $n['props']['_attrs'] : array() as $a) {
            if (is_array($a) && isset($a['name']) && !array_key_exists(strtolower((string)$a['name']), $add)) $kept[] = $a;
        }
        foreach ($add as $name => $value) $kept[] = array('name' => $name, 'value' => $value);
        $n['props']['_attrs'] = $kept;
        $class = isset($n['props']['cssClass']) ? trim((string)$n['props']['cssClass']) : '';
        if (!preg_match('/(^|\s)d-none(\s|$)/', $class)) $n['props']['cssClass'] = trim($class . ' d-none');
    };

    if (isset($b['action']) && $b['action'] === 'ai_summarize') {
        $is_btn  = ($type === 'component' && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn');
        $is_link = ($type === 'semantic' && $tag === 'a')
                || ($type === 'content' && isset($node['props']['contentType']) && $node['props']['contentType'] === 'link');
        if ($is_btn) {
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'button';
            $mark($node, array('data-pg-ai-summarize' => '', 'hidden' => ''));
        } elseif ($type === 'semantic' && $tag === 'button') {
            $mark($node, array('type' => 'button', 'data-pg-ai-summarize' => '', 'hidden' => ''));
        } elseif ($is_link) {
            $node['props']['href'] = '#';
            $mark($node, array('role' => 'button', 'data-pg-ai-summarize' => '', 'hidden' => ''));
        }
    }
    if (isset($b['text']) && $b['text'] === '__ai_summary') {
        $mark($node, array('data-pg-ai-summary' => '', 'aria-live' => 'polite', 'hidden' => ''));
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) _pg_sw_apply_ai_summary_bindings($child);
        unset($child);
    }
}

// The address of the page being drawn, absolute and in the language it is
// shown in. $path is the page's address under PATH; on a language page the
// router has cut the language's directory off the request (LANGUAGE_PATH),
// so it is put back.
function pg_sw_ai_page_url($path)
{
    $path = (string)$path;
    if ($path === '' || !defined('URL_SCHEME') || !defined('HOSTNAME_SETTING')) return '';
    $base = defined('PATH') ? (string)PATH : '/';
    if (defined('LANGUAGE_PATH') && strpos($path, $base) === 0) {
        $path = LANGUAGE_PATH . substr($path, strlen($base));
    }
    return URL_SCHEME . HOSTNAME_SETTING . $path;
}

// The question the AI assistants' links ask about a page: the widget's own
// wording (ai_prompt_text, in the page's language when the Translations
// screen has it) or the software's. {url} stands for the page's address; a
// wording without it gets the address at its end.
function pg_sw_ai_prompt($cfg, $page_url)
{
    $prompt = (is_array($cfg) && isset($cfg['ai_prompt_text']) && is_string($cfg['ai_prompt_text'])) ? trim($cfg['ai_prompt_text']) : '';
    if ($prompt !== '' && function_exists('pg_tr_text')) $prompt = trim((string)pg_tr_text($prompt));
    if ($prompt === '') $prompt = lang('Summarize the main points of this article: {url}');
    return (strpos($prompt, '{url}') !== false) ? str_replace('{url}', $page_url, $prompt) : $prompt . ' ' . $page_url;
}

// The addresses that open an AI assistant with $prompt already typed in,
// by service. Gemini takes no question from its address, so Google's AI
// Mode answers for Google.
function pg_ai_assistant_urls($prompt)
{
    $q = rawurlencode((string)$prompt);
    return array(
        'chatgpt'    => 'https://chatgpt.com/?q=' . $q,
        'claude'     => 'https://claude.ai/new?q=' . $q,
        'perplexity' => 'https://www.perplexity.ai/search/new?q=' . $q,
        'google'     => 'https://www.google.com/search?udm=50&q=' . $q,
    );
}

// A record's AI tokens: the assistants' links (empty without an address)
// and the in-browser summary's box, which the page carries empty
// (pg_ai_summary.js writes into it).
function pg_sw_ai_tokens($page_url, $cfg = array())
{
    $links = ($page_url !== '') ? pg_ai_assistant_urls(pg_sw_ai_prompt($cfg, $page_url)) : array();
    $link  = function ($service) use ($links) {
        return isset($links[$service]) ? h($links[$service]) : '';
    };
    return array(
        '__ai_summary'        => '',
        '__ai_chatgpt_url'    => $link('chatgpt'),
        '__ai_claude_url'     => $link('claude'),
        '__ai_perplexity_url' => $link('perplexity'),
        '__ai_google_url'     => $link('google'),
    );
}

/**
 * The in-browser summary's script, for a page whose HTML holds a button
 * bound to the ai_summarize action (data-pg-ai-summarize). Asked once every
 * shared component and system widget is drawn in (get_page_content.php), so
 * the file follows the button wherever it was placed. The labels are in the
 * page's language.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_ai_summary_inject($content)
{
    if (strpos($content, 'data-pg-ai-summarize') === false) return $content;
    if (strpos($content, '/assets/js/pg_ai_summary.js') !== false) return $content;

    // pg_ai_summary.js falls back to the English key.
    $labels = array(
        'The browser is summarizing the post...' => lang('The browser is summarizing the post...'),
        'Downloading the AI model: {n}%'          => lang(array('string' => 'Downloading the AI model: {var:1}%', 'vars' => array('{n}'))),
        'The summary could not be made in this browser.' => lang('The summary could not be made in this browser.'),
        'Summarized on your device by the browser\'s built-in AI. It may contain mistakes.' => lang('Summarized on your device by the browser\'s built-in AI. It may contain mistakes.'),
    );
    $file = '<script>window.pgAiSummaryLabels = ' . encode_json($labels) . ';</script>' . "\n"
          . '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_ai_summary.js?v='
          . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_ai_summary.js') . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

// Render a system widget's my_account view.  Loop-area aware:
//
//   1. _split_widget_tree pulls the loop_area out of the tree.
//   2. The static portion is rendered ONCE — profile info, header/footer.
//   3. If the widget has a loop_area AND show_submissions is enabled, each
//      of the user's form submissions gets a clone of the loop template with
//      per-submission tokens replaced.
//   4. If there is no loop_area, the entire tree acts as the profile display
//      (backwards-compat; no submission list rendered).
//
// If the visitor is NOT logged in:
//   - If redirect_to_login is true and login_page_id is configured → redirect.
//   - Otherwise render with ^^__not_logged_in^^ = not_logged_in_message; all
//     other tokens collapse to empty, the loop outputs nothing.
//
// Static tokens (always available when logged in):
//   ^^account_id^^               — user.user_id
//   ^^username^^                 — user.user_username
//   ^^email_address^^            — user.user_email
//   ^^full_name^^                — contacts.first_name + last_name
//   ^^first_name^^               — contacts.first_name
//   ^^last_name^^                — contacts.last_name
//   ^^registered_date_and_time^^ — user.user_timestamp, with the same optional
//                                  %%format%% suffix the form widgets take
//   ^^avatar_url^^               — address of the contact's picture (or empty)
//   ^^member_id^^                — contacts.member_id
//   ^^member^^                   — "1" if active member, "0" otherwise
//   ^^not_logged_in^^            — empty when logged in, cfg message when not
//   ^^__member_id_label^^        — the site's word for the member number
//
// Per-submission loop tokens (loop_area + show_submissions) — named as the two
// form widgets name them, so a row design carries over:
//   ^^form_name^^                — page.page_title of the form
//   ^^reference_code^^           — forms.reference_code
//   ^^submitted_date_and_time^^  — forms.submitted_timestamp (+ %%format%%)
//   ^^form_item_view^^           — submissions_detail_page?r=<code> (or '#')
//   ^^submitted_form_id^^        — forms.id
//
// Config (`system_region_config`) keys used here:
//   not_logged_in_message      string  shown via ^^__not_logged_in^^ when not logged in
//   redirect_to_login          bool    redirect to login_page_id when not logged in
//   login_page_id              int     page.page_id of the login page
//   show_submissions           bool    enable loop_area submission list
//   filter_form_id             int     0 = all forms, >0 = one specific form
//   submissions_detail_page_id int     page_id of the form_item_view detail page
//   staff_page_id              int     page_id of the staff page (^^__staff_url^^, is_staff)
function _render_system_widget_my_account($tree_json, $widget_id, $cfg = array())
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    // ── Config resolution ─────────────────────────────────────────────────
    $not_logged_in_message = (isset($cfg['not_logged_in_message']) && is_string($cfg['not_logged_in_message']) && $cfg['not_logged_in_message'] !== '')
                                ? $cfg['not_logged_in_message']
                                : lang('You must be logged in to view this page.');
    $redirect_to_login  = !empty($cfg['redirect_to_login']);
    $login_page_id      = isset($cfg['login_page_id']) ? (int)$cfg['login_page_id'] : 0;
    $show_submissions   = !empty($cfg['show_submissions']);
    $filter_form_id     = isset($cfg['filter_form_id']) ? (int)$cfg['filter_form_id'] : 0;
    $detail_page_id     = isset($cfg['submissions_detail_page_id']) ? (int)$cfg['submissions_detail_page_id'] : 0;

    // ── Decode + split the widget tree ────────────────────────────────────
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';
    // Messages: liveform 'my_account', as on the legacy page — the notices
    // the account screens send here (password changed, order retrieved,
    // reordered, deleted). Unnamed, this widget printed and used up the
    // messages of every other widget on the page drawn after it.
    _pg_inject_messages_node($tree_decoded, 'my_account');

    // Links to the other account pages and the order history
    // (widgets_account.php): a link with nowhere to go leaves with its node,
    // the list lands in its section.
    $viewer    = pg_preview_as_viewer();
    $logged_in = $viewer['signed_in'];
    pg_widget_load('account');
    $extras    = _pg_my_account_extras($logged_in, $cfg, $tree_decoded);
    _pg_member_drop_empty_links($tree_decoded, $extras['links']);
    if ($extras['requests_note'] !== '') pg_support_request_account_unlink($tree_decoded, $extras['requests_note'], $extras['requests_confirm']);
    foreach (array('orders' => 'order_history', 'subscriptions' => 'subscriptions', 'tickets' => 'tickets') as $kind => $section) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');
        if ($extras['notes']['__' . $kind . '_note'] !== '') $tree_decoded = pg_acct_newest_place($tree_decoded, $kind, $section);
    }
    // Before the sections: an order history without rows leaves the tree.
    // The sample account of a Preview (id 0) bought nothing.
    if ($logged_in && $viewer['id'] > 0) {
        // What the design has no place for stands under the orders.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
        pg_acct_place_bought_access($tree_decoded, pg_acct_unplaced_html($tree_decoded, $extras['sections'], $extras['notes']['__subscriptions_note'],
            pg_acct_bought_access_html(pg_order_access_bought($viewer['id'], date('Y-m-d')))));
        // Only on an account page, as the bought access: not in a greeting
        // of a page header.
        $account_page = $tree_decoded;
        if (pg_acct_place_bought_access($account_page, '-')) {
            _pg_inject_html_after_messages($tree_decoded, pg_membership_account_note($viewer['id']));
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
            pg_confirm_address_place($tree_decoded, pg_confirm_address_block($viewer['id'], 'address'));
        }
    }
    pg_cf_apply_section_bindings($tree_decoded, $extras['sections']);
    _eo_apply_visibility_bindings($tree_decoded, $extras['flags']);
    $link_values = array();
    foreach ($extras['links'] as $k => $v) $link_values[$k] = h($v);

    $split = _split_widget_tree($tree_decoded);

    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree_decoded, 0, 0));
        $static_html   = '';
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }

    // ── Auth check ────────────────────────────────────────────────────────

    if (!$logged_in) {
        // Redirect mode: send to login page when configured and accessible.
        // A page drawn inside another request (SEO pass, prototype frame)
        // draws the signed-out view instead: go() would send a Location
        // header and end that request in the middle of the render.
        $background = function_exists('pg_seo_rendering') && pg_seo_rendering();
        if ($redirect_to_login && $login_page_id > 0 && !$background) {
            $login_page_name = (string)db_value(
                "SELECT page_name FROM page WHERE page_id = '" . (int)$login_page_id . "' LIMIT 1"
            );
            if ($login_page_name !== '') {
                $login_url = _pg_sw_page_base() . encode_url_path($login_page_name);
                go($login_url);
                return '';
            }
        }

        // A tree with no place for ^^not_logged_in^^ (the starter has none)
        // showed a signed-out visitor an empty profile card and one blank
        // row of the submissions list: say why instead, with the way in.
        if (strpos(pg_sw_cond_tree_json($tree_decoded), 'not_logged_in') === false) {
            $login_url = _pg_acct_page_url($login_page_id, 'login');
            return _pg_sw_render_message_only($tree_decoded, 'my_account',
                h($not_logged_in_message)
                . ($login_url !== '' ? ' <a href="' . h($login_url) . '" class="alert-link">' . h(lang('Log In')) . '</a>' : ''),
                'warning');
        }

        // Render with "not logged in" token map; loop_area outputs nothing.
        $values = array(
            'account_id'               => '',
            'username'                 => '',
            'email_address'            => '',
            'full_name'                => '',
            'first_name'               => '',
            'last_name'                => '',
            'registered_date_and_time' => '',
            'avatar_url'               => '',
            'member_id'                => '',
            'member'                   => '0',
            'not_logged_in'            => $not_logged_in_message,
            '__display_name'           => '',
        ) + $link_values;
        // The list rows belong to a signed-in member: none for a visitor.
        $rendered = ($static_html !== '') ? '' : pg_sw_sweep_tokens(pg_sw_apply_tokens($loop_template, array(), array(), $values));
        $static   = $static_html;
        if ($static !== '') {
            $static = pg_sw_sweep_tokens(pg_sw_apply_tokens($static, array(), array(), $values));
        }
        if ($static === '') return $rendered;
        return str_replace('<!--pg-loop-slot-->', $rendered, $static);
    }

    // ── Fetch logged-in user data (user + contact JOIN) ───────────────────
    // The sample account of a Preview has no row: its values are the
    // sample's (pg_preview_as_sample_account()).
    $uid = $viewer['id'];
    $user_row = null;
    if ($viewer['sample']) {
        $sample   = pg_preview_as_sample_account();
        $user_row = array('user_id' => 0, 'user_username' => $viewer['username'], 'user_email' => $viewer['email'],
                          'registered_date_and_time' => '', 'first_name' => $viewer['first_name'],
                          'last_name' => $viewer['last_name'], 'avatar_image' => '', 'member_id' => $sample['account']['member_id']);
    } elseif ($uid > 0) {
        $user_row = db_item(
            "SELECT
                user.user_id,
                user.user_username,
                user.user_email,
                " . pg_site_datetime_sql('user.user_timestamp') . " AS registered_date_and_time,
                contacts.first_name,
                contacts.last_name,
                contacts.image    AS avatar_image,
                contacts.file_id  AS avatar_file_id,
                files.name        AS avatar_file_name,
                files.timestamp   AS avatar_file_timestamp,
                contacts.member_id
             FROM user
             LEFT JOIN contacts ON contacts.id = user.user_contact
             LEFT JOIN files ON files.id = contacts.file_id
             WHERE user.user_id = '" . e($uid) . "'
             LIMIT 1"
        );
    }

    $output_base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';

    // Build full_name from contact record; fall back gracefully.
    $fn = ($user_row && isset($user_row['first_name'])) ? trim((string)$user_row['first_name']) : '';
    $ln = ($user_row && isset($user_row['last_name']))  ? trim((string)$user_row['last_name'])  : '';
    $full_name = trim($fn . ' ' . $ln);

    // Avatar: the contact's file, else the address or bare file name in
    // contacts.image, which counts only without a file id.
    $avatar_url = '';
    if (!empty($user_row['avatar_file_id'])) {
        if ((string) $user_row['avatar_file_name'] !== '') {
            $avatar_url = pg_file_stamped_address($output_base, $user_row['avatar_file_name'], $user_row['avatar_file_timestamp']);
        }
    } elseif (!empty($user_row['avatar_image'])) {
        $avatar_url = pg_contact_image_address($user_row['avatar_image'], $output_base);
    }

    // The registration date keeps its MySQL shape so the format suffix can work
    // on it; it is declared below as a typed field rather than pre-formatted here.
    $account_row = array(
        'registered_date_and_time' => ($user_row && isset($user_row['registered_date_and_time']))
                                          ? (string)$user_row['registered_date_and_time'] : '',
    );
    $account_fields = array(
        'registered_date_and_time' => array('label' => lang('Registration Date & Time'), 'sql' => '', 'type' => 'date and time', 'join' => array()),
    );

    // Base token map shared by the static portion and every loop row. Values
    // are escaped here because they go in as finished strings — a contact's
    // own first name is not markup.
    $values = array(
        'account_id'    => $user_row ? (string)$user_row['user_id']       : (string)$uid,
        'username'      => h($user_row ? (string)$user_row['user_username'] : $viewer['username']),
        'email_address' => h($user_row ? (string)$user_row['user_email']    : $viewer['email']),
        'full_name'     => h($full_name),
        'first_name'    => h($fn),
        'last_name'     => h($ln),
        'avatar_url'    => h($avatar_url),
        'member_id'     => h(($user_row && !empty($user_row['member_id'])) ? (string)$user_row['member_id'] : ''),
        'member'        => $viewer['member'] ? '1' : '0',
        // The name to greet the member by: their full name, else their user name.
        '__display_name' => h($full_name !== '' ? $full_name : ($user_row ? (string)$user_row['user_username'] : $viewer['username'])),
        'not_logged_in' => '',
    ) + $link_values;
    // The member's store credit balance, as the store credit section prints it.
    $values['__store_credit_balance'] = h($extras['store_credit']['balance_info']);
    // The sentences of the lists that hold only the newest rows.
    foreach ($extras['notes'] as $k => $v) $values[$k] = h($v);
    // The site's word for the member number (a converted classic layout).
    $values['__member_id_label'] = h(defined('MEMBER_ID_LABEL') ? (string)MEMBER_ID_LABEL : '');
    // The member's own allow-listed account values (pg_sw_entity_fields('account')).
    $values += pg_sw_entity_account_tokens($uid, pg_sw_cond_tree_json($tree_decoded));

    // A list of the member's orders (widgets_lists_order.php): the order
    // history's rows, filed only when the tree drew one.
    if (pg_sw_list_wanted('account')) {
        pg_widget_load('order_lists');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteering.php');
        pg_sw_list_publish('account', pg_sw_list_account_rows($values['account_id'], $extras['orders'], $extras['order_view_url'], pg_sw_default_date_format('date'))
            + pg_sw_list_account_booking_rows($values['account_id'], $extras['bookings'])
            + pg_sw_list_account_subscription_rows($values['account_id'], $extras['subscriptions'])
            + pg_sw_list_account_credit_rows($values['account_id'], $extras['store_credit']['cards'])
            + pg_sw_list_account_ticket_rows($values['account_id'], $extras['tickets'])
            + pg_sw_list_account_volunteering_rows($values['account_id'], $extras['volunteering'])
            + pg_sw_list_account_volunteer_rows($values['account_id'], $extras['volunteer_programmes']));
    }

    // ── No loop_area — render entire tree once with account tokens ─────────
    if ($split['loop_children'] === null) {
        return pg_sw_sweep_tokens(
            pg_sw_apply_tokens($loop_template, $account_row, array(), $values, $account_fields)
        );
    }

    // ── Loop_area present — build submission rows ─────────────────────────
    $loop_rendered = '';
    if ($show_submissions && $loop_template !== '') {
        // Resolve the detail page URL base, and the form its record widget
        // shows: only that form's records may take their pretty address
        // there (pg_sw_route_record_address() resolves no other).
        $detail_page_name = '';
        $detail_form_id   = 0;
        if ($detail_page_id > 0) {
            $detail_page_name = pg_sw_live_page_name($detail_page_id);
            $detail_widget = pg_sw_page_widget($detail_page_id, 'form_item_view');
            if ($detail_widget) $detail_form_id = pg_sw_form_widget_form_page_id($detail_widget['cfg']);
        }

        // Optional single-form filter — validate that page_id exists and is a custom form.
        $form_where = '';
        if ($filter_form_id > 0) {
            $valid_pid = (int)db_value(
                "SELECT page_id FROM page
                 WHERE page_id = '" . e($filter_form_id) . "'
                   AND " . pg_form_page_sql('page') . "
                 LIMIT 1"
            );
            if ($valid_pid > 0) {
                $form_where = " AND forms.page_id = '" . e($valid_pid) . "'";
            }
        }

        // Fetch at most 200 completed submissions of this account.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
        $submission_rows = db_items(
            "SELECT
                forms.id,
                forms.page_id,
                forms.reference_code,
                forms.address_name,
                " . pg_site_datetime_sql('forms.submitted_timestamp') . " AS submitted_date_and_time,
                page.page_title AS form_name
             FROM forms
             LEFT JOIN page ON forms.page_id = page.page_id
             WHERE " . pg_submission_customer_account_where($uid, $viewer['email']) . "
               AND forms.complete = 1
               $form_where
             ORDER BY forms.submitted_timestamp DESC
             LIMIT 200"
        );

        if (is_array($submission_rows)) {
            foreach ($submission_rows as $sr) {
                // Build detail link — the same ^^form_item_view^^ the two form
                // widgets carry, so a row design moves between them.
                $detail_url = '#';
                if ($detail_page_name !== '') {
                    $sr_pretty  = ($detail_form_id > 0) && ((int)$sr['page_id'] === $detail_form_id)
                                  && pg_sw_record_named_on_page($detail_page_id, $detail_form_id);
                    $detail_url = pg_sw_record_url($detail_page_name, $sr['reference_code'], $sr['address_name'], $sr_pretty, $output_base);
                }

                // Per-row tokens extend the base account map. The row itself
                // answers the two typed standard fields (reference_code and the
                // submission date), so a format suffix works here as well.
                $row_extra = array_merge($values, array(
                    'form_name'         => h(isset($sr['form_name']) ? (string)$sr['form_name'] : ''),
                    'form_item_view'    => $detail_url,
                    // The name the settings once gave it; designs written
                    // with it keep their links.
                    '__detail_url'      => $detail_url,
                    'submitted_form_id' => (string)$sr['id'],
                ));

                $row_html = pg_sw_sweep_tokens(
                    pg_sw_apply_tokens($loop_template, array_merge($account_row, $sr), array(), $row_extra, $account_fields)
                );

                // Uniquify Bootstrap component IDs per loop iteration so tabs, collapses
                // and dropdowns in different rows don't share the same id/target.
                // Using both widget_id and record's DB id as suffix prevents collisions
                // across multiple instances of the same widget on the same page.
                $row_html = pg_sw_uniquify_row_ids($row_html, $widget_id, (int)$sr['id']);

                $loop_rendered .= $row_html;
            }
        }
    }

    // ── Apply account tokens to static portion + assemble output ──────────
    $static = $static_html;
    if ($static !== '') {
        $static = pg_sw_sweep_tokens(
            pg_sw_apply_tokens($static, $account_row, array(), $values, $account_fields)
        );
    }

    if ($static === '') return $loop_rendered;
    return str_replace('<!--pg-loop-slot-->', $loop_rendered, $static);
}

// ── Member widgets: login_form, forgot_password ─────────────────────────────
//
// The designer draws the controls; the server owns everything that has to be
// right for the legacy processors to accept the post. Same model as the
// custom form widget: a control IS a field, its `name` attribute is the
// contract, and the names are the ones index.php / forgot_password.php have
// always read (email, password, remember_me, screen). The rendered widget is
// wrapped in the <form> those scripts expect, with the hidden fields they
// need; the designer never draws a form tag.
//
// Errors and notices come back on the processors' liveforms ('login',
// 'forgot_password') and are printed by the widget's Messages node, scoped to
// that form. A feature that is switched off (remember me, forgot-password
// link, Google sign-in) leaves no element behind — the control, its label and
// an emptied wrapper are dropped rather than rendered inert.

// The `name` attribute of a semantic form control, or '' for anything else.
function _pg_member_control_name($node)
{
    if (!is_array($node) || !isset($node['type']) || $node['type'] !== 'semantic') return '';
    $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    if (!in_array($tag, array('input', 'select', 'textarea', 'button'), true)) return '';
    $attrs = _pg_cf_node_attrs($node);
    return isset($attrs['name']) ? (string)$attrs['name'] : '';
}

// Set (or remove, with null) one attribute in a node's `_attrs` list.
function _pg_member_set_attr(&$node, $attr, $value)
{
    if (!isset($node['props']['_attrs']) || !is_array($node['props']['_attrs'])) $node['props']['_attrs'] = array();
    $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($a) use ($attr) {
        return !(is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === $attr);
    }));
    if ($value !== null) $node['props']['_attrs'][] = array('name' => $attr, 'value' => $value);
}

// Fill the control named $name: a text-like input gets `value`, a checkbox
// gets `checked` (or loses it). Password inputs are never refilled.
function _pg_member_fill_control(&$tree, $name, $value, $checked = null)
{
    if (!is_array($tree)) return;
    if (_pg_member_control_name($tree) === $name) {
        $attrs = _pg_cf_node_attrs($tree);
        $type  = strtolower((string)(isset($attrs['type']) ? $attrs['type'] : 'text'));
        $tag   = strtolower((string)$tree['props']['tag']);
        if ($type === 'checkbox' || $type === 'radio') {
            _pg_member_set_attr($tree, 'checked', $checked ? '' : null);
        } elseif ($tag === 'textarea') {
            $tree['props']['text'] = (string)$value;
        } elseif ($tag === 'input' && $type !== 'password' && $type !== 'file') {
            if ((string)$value !== '') _pg_member_set_attr($tree, 'value', (string)$value);
        }
        return;
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as &$c) _pg_member_fill_control($c, $name, $value, $checked);
        unset($c);
    }
}

// Remove the controls $match says yes to, together with the <label for> that
// pointed at each and any wrapper left with nothing in it — an empty
// `.form-check` under a heading reads as a broken form, not a hidden option.
// $match receives (tag, attrs, node) and returns true to drop.
function _pg_member_drop_controls(&$tree, $match)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $had_children = count($tree['children']) > 0;
    $drop_ids = array();
    $kept = array();
    foreach ($tree['children'] as $child) {
        if (!is_array($child)) { $kept[] = $child; continue; }
        $is_control = false;
        if (isset($child['type']) && $child['type'] === 'semantic' && isset($child['props']['tag'])) {
            $tag = strtolower((string)$child['props']['tag']);
            if (in_array($tag, array('input', 'select', 'textarea', 'button'), true)) {
                $attrs = _pg_cf_node_attrs($child);
                if ($match($tag, $attrs, $child)) {
                    $is_control = true;
                    if (!empty($attrs['id'])) $drop_ids[(string)$attrs['id']] = true;
                }
            }
        } elseif (isset($child['type']) && $child['type'] === 'component'
                  && isset($child['props']['componentType']) && $child['props']['componentType'] === 'btn'
                  && $match('btn', array(), $child)) {
            $is_control = true;
        }
        if (!$is_control) $kept[] = $child;
    }
    if (!empty($drop_ids)) {
        $kept = array_values(array_filter($kept, function ($c) use ($drop_ids) {
            if (!is_array($c) || !isset($c['props']['tag']) || strtolower((string)$c['props']['tag']) !== 'label') return true;
            $la = _pg_cf_node_attrs($c);
            return !(isset($la['for']) && isset($drop_ids[(string)$la['for']]));
        }));
    }
    $tree['children'] = $kept;
    foreach ($tree['children'] as &$c) _pg_member_drop_controls($c, $match);
    unset($c);
    // A wrapper that only ever held what was dropped goes with it.
    $tree['children'] = array_values(array_filter($tree['children'], function ($c) {
        return !(is_array($c) && !empty($c['props']['_pg_member_empty']));
    }));
    if ($had_children && empty($tree['children']) && isset($tree['type']) && $tree['type'] === 'semantic') {
        $tree['props']['_pg_member_empty'] = true;
    }
}

// The SMS marketing box (opt_in_sms) stays only while SMS is on and the
// form asks for the mobile number (pg_consent_sms_offered()); otherwise it
// goes with its label, so a site without SMS shows nothing new. The editor
// keeps it, so it can be placed before SMS is set up.
function _pg_member_sms_box(&$tree, $mode)
{
    if ($mode === 'edit' || !is_array($tree)) return;
    if (!pg_consent_sms_offered(pg_member_tree_asks_mobile($tree))) {
        _pg_member_drop_control($tree, 'opt_in_sms');
    }
}

// Drop the control named $name (see _pg_member_drop_controls).
function _pg_member_drop_control(&$tree, $name)
{
    _pg_member_drop_controls($tree, function ($tag, $attrs) use ($name) {
        return isset($attrs['name']) && (string)$attrs['name'] === $name;
    });
}

// Drop every control and button — the form has done its job (a confirmation
// screen) and only the words around it stay.
function _pg_member_drop_all_controls(&$tree)
{
    _pg_member_drop_controls($tree, function ($tag, $attrs, $node) { return true; });
}

// The strong password rules a designer built (a password_rules box with
// children of its own) print as designed while the site prints rules
// ($rules_html not ''): the box loses its section binding, so the section
// pass keeps its children instead of filling the server's block. With no
// rules the binding stays and the section pass drops the box, as it drops
// an empty one. A box without children is the server's block, as before.
function pg_member_keep_designed_rules(&$tree, $rules_html)
{
    if ((string)$rules_html === '' || !is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    foreach ($tree['children'] as &$c) {
        if (!is_array($c)) continue;
        if (isset($c['props']['_bindings']['section']) && $c['props']['_bindings']['section'] === 'password_rules'
            && !empty($c['children'])) {
            unset($c['props']['_bindings']['section']);
            if (empty($c['props']['_bindings'])) unset($c['props']['_bindings']);
            continue;
        }
        pg_member_keep_designed_rules($c, $rules_html);
    }
    unset($c);
}

// Drop links whose href is bound to a token that resolved to '': a feature
// that is off must not leave an <a href=""> behind. Covers semantic <a>,
// content links and button components. $tokens is token => resolved value.
// A kept link bound to an action address (pg_sw_action_link_tokens()) gets
// rel="nofollow" on the way, so every member widget passing its links here
// is stamped by the server whatever its design or template left out.
function _pg_member_drop_empty_links(&$tree, $tokens)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $actions = pg_sw_action_link_tokens();
    $kept = array();
    foreach ($tree['children'] as $child) {
        if (is_array($child) && isset($child['props']['_bindings']['href'])) {
            $tok = (string)$child['props']['_bindings']['href'];
            if (array_key_exists($tok, $tokens) && (string)$tokens[$tok] === '') continue;
            if (in_array($tok, $actions, true)) _pg_sw_rel_stamp_nofollow($child);
        }
        $kept[] = $child;
    }
    $tree['children'] = $kept;
    foreach ($tree['children'] as &$c) _pg_member_drop_empty_links($c, $tokens);
    unset($c);
}

/**
 * The bound addresses that are actions, not pages: signing in, signing up,
 * resetting a password, signing out, an identity provider's sign-in. The
 * sign-in, sign-up and reset links carry ?send_to= the page they sit on, so
 * every page links to another address, and a crawler that follows them all
 * spends the site's crawl budget on the sign-in page.
 *
 * @return string[]
 */
function pg_sw_action_link_tokens()
{
    return array(
        '__login_url',
        '__register_url',
        '__forgot_password_url',
        '__logout_url',
        '__google_signin_url',
        '__google_signup_url',
    );
}

/**
 * Stamp rel="nofollow" on every node under $node whose href is bound to one
 * of $tokens. The rel prop is what a content link, a semantic <a> and a
 * button drawn as <a> print, and a set prop hides an Attributes panel rel,
 * so the words of both are kept and nofollow is added once.
 *
 * @param array    $node
 * @param string[] $tokens bound addresses, e.g. pg_sw_action_link_tokens()
 * @return void
 */
function pg_sw_stamp_nofollow(&$node, $tokens)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['href'])
        && in_array((string)$node['props']['_bindings']['href'], (array)$tokens, true)) {
        _pg_sw_rel_stamp_nofollow($node);
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_stamp_nofollow($child, $tokens);
        unset($child);
    }
}

// Set one node's rel prop to its own words, those of an Attributes panel
// rel, and nofollow, each once.
function _pg_sw_rel_stamp_nofollow(&$node)
{
    $rel = isset($node['props']['rel']) && is_string($node['props']['rel']) ? $node['props']['rel'] : '';
    $attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
    foreach ($attrs as $a) {
        if (is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === 'rel' && isset($a['value'])) {
            $rel .= ' ' . (string)$a['value'];
        }
    }
    $node['props']['rel'] = pg_sw_rel_with_nofollow($rel);
}

/**
 * A rel value with nofollow among its words; every word once, in order.
 *
 * @param mixed $rel
 * @return string
 */
function pg_sw_rel_with_nofollow($rel)
{
    $words = array();
    foreach (preg_split('/\s+/', trim((is_string($rel) ? $rel : '') . ' nofollow'), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $key = strtolower($word);
        if (!isset($words[$key])) $words[$key] = $word;
    }
    return implode(' ', $words);
}

// Site name for the ^^__site_name^^ token: the organization name from the
// config row (init.php defines it). There is no `settings` table in this
// product; a query against one is fatal, not empty.
function _pg_member_site_name()
{
    return defined('ORGANIZATION_NAME') ? (string)ORGANIZATION_NAME : '';
}

// Front-end address of a page id, '' when the page is gone or lies in the
// Recycle Bin: it keeps its row there under a parked name, which answers 410.
// Each id is read once per request.
function _pg_member_page_url($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return '';
    static $names = array();
    if (!isset($names[$page_id])) {
        $names[$page_id] = (string)db_value(
            "SELECT page_name FROM page WHERE page_id = '" . $page_id . "'" . pg_designer_not_binned_sql('page_folder') . " LIMIT 1"
        );
    }
    $name = $names[$page_id];
    if ($name === '') return '';
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($name);
}

/**
 * Address of the visitor's cart page, '' when the site has none.
 *
 * The chosen page first; then the cart (or express order) page this visitor
 * last saw, as the legacy cart region does; then the site's own.
 */
function pg_sw_cart_url($page_id = 0)
{
    $page_id = (int)$page_id;
    if ($page_id > 0) {
        $url = _pg_member_page_url($page_id);
        if ($url !== '') return $url;
    }
    foreach (array('shopping_cart_page_id', 'express_order_page_id') as $key) {
        $seen = isset($_SESSION['ecommerce'][$key]) ? (int)$_SESSION['ecommerce'][$key] : 0;
        if ($seen > 0) {
            $url = _pg_member_page_url($seen);
            if ($url !== '') return $url;
        }
    }
    foreach (array('shopping cart', 'express order') as $type) {
        $url = get_page_type_url($type);
        if ($url) return (string)$url;
    }
    return '';
}

// A same-origin path from the query string, or '' — the caller decides the
// default. pg_safe_redirect_path() falls back to PATH, which is not an
// answer to "did the visitor give us one".
function _pg_member_query_path($key)
{
    if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) return '';
    $v = (string)$_GET[$key];
    if ($v === '') return '';
    return (pg_safe_redirect_path($v, '/__none__') === '/__none__') ? '' : $v;
}

// Wrap the rendered widget in the <form> a legacy processor expects. The
// hidden fields ride along with the CSRF token; the controls are the
// designer's and nothing is added under them.
function _pg_member_form_wrap($rendered, $action, $hidden, $class)
{
    // Bootstrap's own validation, as on the custom form: `novalidate` stops
    // the browser's bubbles, `needs-validation` + the shared snippet show the
    // styled :invalid feedback on the first submit attempt. The server checks
    // the same `required` again.
    $open = '<form action="' . h($action) . '" method="post" novalidate class="needs-validation pg-cf-form ' . h($class) . '">' . get_token_field();
    foreach ($hidden as $k => $v) {
        $open .= '<input type="hidden" name="' . h($k) . '" value="' . h((string)$v) . '">';
    }
    $script = function_exists('pg_cf_validation_script') ? pg_cf_validation_script() : '';

    // Opened from a link with "#...": a sign-in form keeps that part too.
    if (isset($hidden['send_to'], $_GET['send_to'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/sign_in_fragment.php');
        $script .= pg_sign_in_fragment_script();
    }

    return $open . $rendered . $script . '</form>';
}

// Replace ^^tokens^^ (longest key first) and strip whatever is left. A
// template with a format after a token (^^x^^%%upper%%) is filled in one
// typed pass instead (pg_sw_fill_typed()), so the format is read, never
// printed; one without fills as it always did.
function _pg_member_apply_tokens($rendered, $values)
{
    if (is_string($rendered) && strpos($rendered, '^^%%') !== false) {
        return pg_sw_sweep_tokens(pg_sw_fill_typed($rendered, $values));
    }
    $keys = array_keys($values);
    usort($keys, function ($a, $b) { return strlen($b) - strlen($a); });
    foreach ($keys as $k) {
        $rendered = str_replace('^^' . $k . '^^', (string)$values[$k], $rendered);
    }
    return pg_sw_sweep_tokens($rendered);
}

// A signed-in visitor on a sign-in / sign-up page. The widget keeps its
// shape - container, heading, the Messages block where the designer put it
// - and only the form goes: every control, button, link and server block is
// dropped and the word is printed as a notice on the form's own liveform,
// so it lands exactly where errors would have. $sections are the widget's
// section names, $tokens its link tokens; both are emptied so nothing is
// left pointing at a sign-in the visitor no longer needs. $body is what the
// widget has for a signed-in visitor, printed after the messages.
function _pg_member_render_signed_in(&$tree, $form, $form_name, $send_to, $page_url, $sections, $tokens, $values, $body = '')
{
    $software   = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
    // The token lets logout.php sign the member out at once instead of asking
    // for confirmation first; pg_lang keeps a page in another language in it.
    $logout_url = pg_tr_script_url($software . '/logout.php?send_to=' . urlencode(pg_url_without_send_to($page_url)) . '&token=' . urlencode($_SESSION['software']['token'] ?? ''));

    $notice = h(lang('You are already signed in.'));
    if ($send_to !== '') {
        $notice .= ' <a href="' . h($send_to) . '" class="alert-link">' . h(lang('Continue')) . '</a>';
    }
    $notice .= ' <a href="' . h($logout_url) . '" class="alert-link" rel="nofollow">' . h(lang('Logout')) . '</a>';
    $form->add_notice($notice);

    _pg_member_drop_all_controls($tree);
    $empty_sections = array();
    foreach ($sections as $name) $empty_sections[$name] = '';
    pg_cf_apply_section_bindings($tree, $empty_sections);
    $empty_tokens = array();
    foreach ($tokens as $name) $empty_tokens[$name] = '';
    _pg_member_drop_empty_links($tree, $empty_tokens);
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, $form_name);
    _pg_inject_html_after_messages($tree, $body);

    $rendered = trim(_render_tree_node($tree, 0, 0));
    $form->remove();
    return _pg_member_apply_tokens($rendered, $values);
}

// Every semantic form control in the tree, in document order:
// array('name' => ..., 'node' => array, 'contact_field' => ...). Controls
// without a name are skipped; a submit button is not a field.
function _pg_member_controls($tree)
{
    $out = array();
    $walk = function ($n) use (&$walk, &$out) {
        if (!is_array($n)) return;
        $name = _pg_member_control_name($n);
        if ($name !== '' && strtolower((string)$n['props']['tag']) !== 'button') {
            $attrs = _pg_cf_node_attrs($n);
            $type  = strtolower((string)(isset($attrs['type']) ? $attrs['type'] : 'text'));
            if (!in_array($type, array('submit', 'reset', 'button', 'image'), true)) {
                $cf = (isset($n['props']['_cf']) && is_array($n['props']['_cf'])) ? $n['props']['_cf'] : array();
                $out[] = array(
                    'name'          => $name,
                    'type'          => $type,
                    'node'          => $n,
                    'contact_field' => isset($cf['contact_field']) ? (string)$cf['contact_field'] : '',
                );
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as $c) $walk($c);
        }
    };
    $walk($tree);
    return $out;
}

// Put what the visitor typed back into every control the liveform knows,
// by name. Passwords are never refilled; a checkbox is checked when the
// stored value matches its own value (or is truthy when it has none).
function _pg_member_fill_from_form(&$tree, $form, $skip = array())
{
    // The controls the refused attempt failed on are marked, passwords too.
    // The layout's autofocus goes to the first of them, which names the reason.
    if (method_exists($form, 'field_error_texts')) {
        $errors = $form->field_error_texts();
        pg_form_focus_refused_control($tree, $errors);
        pg_form_mark_invalid_controls($tree, $errors);
    }
    foreach (_pg_member_controls($tree) as $c) {
        if (in_array($c['name'], $skip, true)) continue;
        if (!$form->field_in_session($c['name'])) continue;
        $value = $form->get_field_value($c['name']);
        if ($c['type'] === 'checkbox' || $c['type'] === 'radio') {
            $attrs = _pg_cf_node_attrs($c['node']);
            $own   = isset($attrs['value']) ? (string)$attrs['value'] : '';
            $checked = ($own !== '') ? ((string)$value === $own) : ((string)$value !== '' && (string)$value !== '0');
            _pg_member_fill_control($tree, $c['name'], $own, $checked);
        } else {
            _pg_member_fill_control($tree, $c['name'], (string)$value);
        }
    }
}

// Apply $fn (by reference) to every control named $name.
function _pg_member_edit_control(&$tree, $name, $fn)
{
    if (!is_array($tree)) return;
    if (_pg_member_control_name($tree) === $name) {
        $fn($tree);
        return;
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as &$c) _pg_member_edit_control($c, $name, $fn);
        unset($c);
    }
}

/**
 * Mark the controls of a member form its handler refuses when they are
 * empty: each gets `required`, and its label the red star the checkout and
 * the other forms of a site draw. Run on the tree as it is drawn, after the
 * controls a setting turns off are gone; a saved design is not changed. A
 * label that has a star already keeps its own, and a box without a label
 * keeps its placeholder.
 *
 * @param array    $tree
 * @param string[] $names  the controls the handler refuses empty
 * @param array    $values token => text of the labels bound to one
 * @return void
 */
function pg_member_mark_required(&$tree, array $names, array $values = array())
{
    $wanted = array();   // control name => still without a mark
    $by_id  = array();
    foreach (_pg_member_controls($tree) as $c) {
        if ($c['type'] === 'hidden' || !in_array($c['name'], $names, true)) continue;
        $wanted[$c['name']] = true;
        $id = (string)(_pg_cf_node_attrs($c['node'])['id'] ?? '');
        if ($id !== '') $by_id[$id] = $c['name'];
        _pg_member_edit_control($tree, $c['name'], function (&$node) {
            _pg_member_set_attr($node, 'required', '');
        });
    }

    // Visits every label of a wanted control, tied by its for or around it.
    $labels = function (&$node, $fn) use (&$labels, $wanted, $by_id) {
        if (!is_array($node)) return;
        if (strtolower((string)($node['props']['tag'] ?? '')) === 'label') {
            $name = $by_id[(string)(_pg_cf_node_attrs($node)['for'] ?? '')] ?? (_pg_member_controls($node)[0]['name'] ?? '');
            if (isset($wanted[$name])) $fn($node, $name);
            return;
        }
        if (empty($node['children']) || !is_array($node['children'])) return;
        foreach ($node['children'] as &$child) $labels($child, $fn);
        unset($child);
    };

    $labels($tree, function (&$label, $name) use (&$wanted, $values) {
        $text = _pg_cf_node_text($label);
        $code = (string)json_encode($label);
        foreach ($values as $token => $value) {
            if (strpos($code, (string)$token) !== false) $text .= $value;
        }
        if (strpos($text, '*') !== false) $wanted[$name] = false;
    });

    $labels($tree, function (&$label, $name) use (&$wanted) {
        if (!$wanted[$name]) return;
        $wanted[$name] = false;
        $kids = (!empty($label['children']) && is_array($label['children'])) ? array_values($label['children']) : array();
        // Right after the words; the label's own text is drawn before its children.
        $at = 0;
        foreach ($kids as $i => $kid) {
            if (!_pg_member_controls($kid) && _pg_cf_node_text($kid) !== '') $at = $i + 1;
        }
        array_splice($kids, $at, 0, array(array('type' => 'semantic', 'props' => array(
            'tag' => 'span', 'cssClass' => 'text-danger ms-1', 'text' => '*',
            '_attrs' => array(array('name' => 'aria-hidden', 'value' => 'true')),
        ), 'children' => array())));
        $label['children'] = $kids;
    });
}

// True when a live page (not in the recycle bin) carries a system widget of
// this type. The Google sign-up gate asks this: a designed registration page
// is an entrance page even though no page_type says so.
function pg_member_widget_published($type)
{
    static $cache = array();
    $type = (string)$type;
    if (isset($cache[$type])) return $cache[$type];
    $cache[$type] = false;

    // page_tree_json arrived with the multi-page editor; on a database the
    // upgrade has not reached, no designed page can carry a widget yet.
    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) return false;

    $rows = db_items(
        "SELECT id FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":\"" . e($type) . "\"%'");
    if (!is_array($rows) || count($rows) === 0) return false;

    $binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';
    foreach ($rows as $r) {
        $wid = (int)$r['id'];
        if ($wid <= 0) continue;
        // The page's tree with its style's as the fallback: a page whose
        // tree still lives on its style has an empty page_tree_json. LEFT
        // JOIN keeps a page with its own tree whose style row is gone.
        $hit = db_value(
            "SELECT page.page_id FROM page
             LEFT JOIN style ON style.style_id = page.page_style
             WHERE (" . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":" . $wid . ",%'
                 OR " . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":" . $wid . "}%')" . $binned . "
             LIMIT 1");
        if ($hit) { $cache[$type] = true; break; }
    }
    return $cache[$type];
}

// The name a member form's control is called by in a message: the text of the
// label tied to it, without its required mark, else its aria-label, else ''.
function _pg_member_control_label($tree, $node)
{
    $attrs = _pg_cf_node_attrs($node);
    $id = isset($node['props']['id']) ? (string)$node['props']['id'] : (string)($attrs['id'] ?? '');
    $find = function ($n) use (&$find, $id) {
        if (!is_array($n)) return '';
        if (strtolower((string)($n['props']['tag'] ?? '')) === 'label' && (string)(_pg_cf_node_attrs($n)['for'] ?? '') === $id) {
            return trim(_pg_cf_node_text($n), " \t*:");
        }
        foreach ((!empty($n['children']) && is_array($n['children'])) ? $n['children'] : array() as $c) {
            $text = $find($c);
            if ($text !== '') return $text;
        }
        return '';
    };
    $label = ($id !== '') ? $find($tree) : '';
    return ($label !== '') ? $label : trim((string)($attrs['aria-label'] ?? ''));
}

// Marks the controls of a member form whose text is longer than the contact
// column they are bound to: the session is not strict, so the end of the text
// would be cut without a word. Only what the visitor types is held to the
// column, as on a custom form (pg_cf_contact_width()). The columns the
// handler fills itself are left to its own checks (pg_member_text_lengths()).
// $lengths: contacts column => length, null to read them.
function pg_member_contact_lengths($tree, $form, $type, $lengths = null)
{
    $own = array('image', 'first_name', 'last_name', 'email_address', 'opt_in');
    if ((string)$type === 'membership') array_push($own, 'member_id', 'expiration_date');

    foreach (_pg_member_controls($tree) as $c) {
        if (in_array($c['contact_field'], $own, true) || !$form->field_in_session($c['name'])
            || $form->check_field_error($c['name'])) continue;

        $tag = strtolower((string)$c['node']['props']['tag']);
        if ($tag === 'textarea') {
            $kind = 'text area';
        } elseif ($tag === 'input' && !in_array($c['type'], array('checkbox', 'radio', 'hidden', 'file'), true)) {
            $kind = 'text box';
        } else {
            continue;
        }

        $field = array('type' => $kind, 'contact_field' => $c['contact_field']);
        $width = pg_cf_contact_width($field, $lengths);
        if ($width <= 0) continue;

        $label = _pg_member_control_label($tree, $c['node']);
        if ($label === '') $label = (string)(pg_cf_contact_fields()[$c['contact_field']] ?? $c['name']);

        $value = $form->get_field_value($c['name']);
        if (is_array($value)) $value = implode(', ', array_map('strval', $value));
        $error = pg_cf_answer_length_error($field + array('label' => $label), $value, $width);
        if ($error !== null) $form->mark_error($c['name'], $error);
    }
}

// The entrance scripts' extras for a post that came from a member widget
// (registration or membership): the address-book columns its contact-bound
// controls fill, read from the widget's own tree (the visitor names the
// widget, the tree names the columns), and the contact group the widget
// chose. An answer too long for its column is marked on $form, which the
// handler then refuses. $type is the widget type the caller serves; another
// type's id is ignored.
function pg_member_widget_register_opts($widget_id, $form, $type = 'registration')
{
    $opts = array('contact_fields' => array());
    $widget_id = (int)$widget_id;
    if ($widget_id <= 0) return $opts;

    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '" . $widget_id . "' LIMIT 1");
    if (empty($row)) return $opts;
    $cfg = json_decode((string)$row['system_region_config'], true);
    if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== (string)$type) return $opts;
    $tree = json_decode((string)$row['tree_json'], true);
    if (!is_array($tree)) return $opts;

    foreach (_pg_member_controls($tree) as $c) {
        if (!pg_cf_contact_column($c['contact_field']) || !$form->field_in_session($c['name'])) continue;
        $opts['contact_fields'][$c['contact_field']] = $form->get_field_value($c['name']);
    }
    pg_member_contact_lengths($tree, $form, $type);
    if (!empty($cfg['contact_group_id']) && (int)$cfg['contact_group_id'] > 0) {
        $opts['contact_group_id'] = (int)$cfg['contact_group_id'];
    }
    return $opts;
}

// Render a 'login_form' system widget.
//
// Posts to <software>/index.php, the same script the legacy login page and
// the login region post to. Controls by name: email, password, remember_me.
// Tokens: ^^__site_name^^, ^^__redirect_url^^, ^^__forgot_password_url^^,
// ^^__register_url^^, ^^__google_signin_url^^. Sections: google_signin
// (every sign-in button that is on: Google, Microsoft, Apple),
// forgot_password_link, register_link. Visibility: shows_remember_me,
// has_forgot_password_link. Errors: liveform 'login', printed by the
// Messages node.
//
// cfg: redirect_page_id (after sign-in), show_remember_me (default on),
// forgot_password_page_id, register_page_id (a page carrying the matching
// widget; the legacy page types are the fallback), show_register_link.
function _render_system_widget_login_form($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $software  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
    $page_url  = function_exists('get_request_uri') ? (string)get_request_uri() : '';
    $site_name = _pg_member_site_name();

    // Where a successful sign-in lands: the configured page, else what the
    // link that brought the visitor here asked for, else nothing — and
    // send_user_to_login_home() decides (the user's home page, the account
    // page, the control panel).
    $send_to = '';
    if (!empty($cfg['redirect_page_id']) && (int)$cfg['redirect_page_id'] > 0) {
        $send_to = _pg_member_page_url($cfg['redirect_page_id']);
    }
    $asked = _pg_member_query_path('send_to');
    // That page is the site's own choice, passed over while it is closed to
    // the account; noted before a refused page takes its place, as the sign-in
    // falls back to it.
    if ($mode !== 'edit' && !pg_preview_as_viewer()['preview']) {
        pg_sign_in_site_page_note($cfg['redirect_page_id'] ?? 0, $send_to, ($asked !== '') ? $asked : _pg_member_query_path('redirect'));
    }
    // A page that refused this visitor, an order's too, goes before that page.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    $refused_return = pg_order_sign_in_return($asked, $send_to);
    if ($refused_return !== '') $send_to = $refused_return;
    if ($send_to === '') $send_to = _pg_member_query_path('send_to');
    if ($send_to === '') $send_to = _pg_member_query_path('redirect');

    $lf = new liveform('login');
    // The Preview's case "Error": as after a submission with a required
    // field left empty.
    pg_preview_as_form_error($lf, 'login');

    // Already signed in: the form would only sign them in again. Editors
    // still see the form in edit mode, so the page can be worked on.
    if ($mode !== 'edit' && _pg_member_session_signed_in()) {
        return _pg_member_render_signed_in($tree, $lf, 'login', $send_to, $page_url,
            array('google_signin', 'forgot_password_link', 'register_link'),
            array('__forgot_password_url', '__register_url', '__google_signin_url'),
            array('__site_name' => h($site_name), '__redirect_url' => h($send_to)));
    }

    // What the visitor typed, back in the boxes after a refused attempt.
    // index.php keeps the email and blanks the password; the messages node
    // prints the error and then consumes the form, so read first.
    $submitted = $lf->field_in_session('token');
    _pg_member_fill_from_form($tree, $lf, array('password', 'remember_me'));

    // Remember me: the site setting first, then the widget's own switch.
    // Checked by default when the visitor asked for it last time (legacy
    // behaviour, read from the cookie), or when they had it on in the attempt
    // that was just refused.
    $remember_ok = defined('REMEMBER_ME') && REMEMBER_ME
                && !(isset($cfg['show_remember_me']) && ($cfg['show_remember_me'] === false || $cfg['show_remember_me'] === 0 || $cfg['show_remember_me'] === '0'));
    if (!$remember_ok) {
        _pg_member_drop_control($tree, 'remember_me');
    } else {
        $checked = $submitted
            ? ((string)$lf->get_field_value('remember_me') === '1')
            : ((isset($_COOKIE['software']['remember_me']) ? (string)$_COOKIE['software']['remember_me'] : '') === 'true');
        _pg_member_fill_control($tree, 'remember_me', '1', $checked);
    }

    // Forgot password: the widget page when one is chosen, else the legacy
    // page type, else the script itself. Off with the site setting.
    $forgot_url = '';
    if (defined('FORGOT_PASSWORD_LINK') && FORGOT_PASSWORD_LINK) {
        if (!empty($cfg['forgot_password_page_id'])) $forgot_url = _pg_member_page_url($cfg['forgot_password_page_id']);
        if ($forgot_url === '') {
            $legacy = function_exists('get_page_type_url') ? get_page_type_url('forgot password') : false;
            $forgot_url = ($legacy !== false && $legacy !== '') ? (string)$legacy : $software . '/forgot_password.php';
        }
        $forgot_url = pg_url_with_send_to($forgot_url, pg_visitor_return_url());
    }

    // Registration: a page carrying the registration widget when chosen;
    // otherwise, when the switch is on, the legacy registration entrance.
    $register_url = '';
    if (!empty($cfg['register_page_id'])) $register_url = _pg_member_page_url($cfg['register_page_id']);
    if ($register_url === '' && !empty($cfg['show_register_link']) && function_exists('get_page_type_url')) {
        $legacy = get_page_type_url('registration entrance');
        if ($legacy !== false && $legacy !== '') $register_url = (string)$legacy;
    }
    $register_url = pg_url_with_send_to($register_url, pg_visitor_return_url());

    // A converted classic layout shows its remember box (whose label holds
    // words of its own) and its forgot-password link under these flags.
    _eo_apply_visibility_bindings($tree, array(
        'shows_remember_me'        => $remember_ok,
        'has_forgot_password_link' => $forgot_url !== '',
    ));

    // Google, Microsoft, Apple: sign-in only from here (the staff login does
    // the same); an identity nobody matches is refused, not registered.
    $google_url  = function_exists('pg_google_signin_url') ? pg_google_signin_url($send_to, 'none') : '';
    $google_html = function_exists('pg_signin_buttons') ? pg_signin_buttons($send_to, 'none') : '';

    $sections = array(
        'google_signin'        => $google_html,
        'forgot_password_link' => ($forgot_url !== '')
            ? '<a href="' . h($forgot_url) . '" class="pg-member-link pg-forgot-password-link" rel="nofollow">' . h(lang('Forgot password?')) . '</a>' : '',
        'register_link'        => ($register_url !== '')
            ? '<a href="' . h($register_url) . '" class="pg-member-link pg-register-link" rel="nofollow">' . h(lang('Sign Up')) . '</a>' : '',
    );
    pg_cf_apply_section_bindings($tree, $sections);
    _pg_member_drop_empty_links($tree, array(
        '__forgot_password_url' => $forgot_url,
        '__register_url'        => $register_url,
        '__google_signin_url'   => $google_url,
    ));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'login');

    $rendered = trim(_render_tree_node($tree, 0, 0));
    // The screen has been drawn from it; the legacy screen drops the form at
    // this point too, so a stale attempt never shapes a later visit.
    $lf->remove();
    $rendered = _pg_member_form_wrap($rendered, $software . '/index.php', array(
        'send_to'         => $send_to,
        // Where index.php sends a refused attempt: back to this page, with
        // the error on the liveform the Messages node prints.
        'return_to'       => $page_url,
        'require_cookies' => 'true',
    ), 'pg-login-form');

    return _pg_member_apply_tokens($rendered, array(
        '__site_name'           => h($site_name),
        '__redirect_url'        => h($send_to),
        '__forgot_password_url' => h($forgot_url),
        '__register_url'        => h($register_url),
        '__google_signin_url'   => h($google_url),
    ));
}

// Render a 'forgot_password' system widget.
//
// Posts to <software>/forgot_password.php. Control by name: email. Tokens:
// ^^__site_name^^, ^^__back_url^^. Screens follow the processor's `screen`
// field on the 'forgot_password' liveform: '' (the form), 'confirm' (the
// controls are gone, the notice stays — worded the same for a known and an
// unknown address). The account's password hint is never shown: it would
// tell anyone which addresses hold an account. A saved tree that still has
// the old password_hint section or token gets it emptied.
//
// cfg: redirect_page_id (send_to: where the visitor may go afterwards),
// login_page_id (the "back to sign-in" link; the legacy login page type is
// the fallback), reset_email_page_id / reset_email_subject (the designed
// reset e-mail, read by forgot_password.php; widgets_account.php).
function _render_system_widget_forgot_password($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $software  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
    $page_url  = function_exists('get_request_uri') ? (string)get_request_uri() : '';
    $site_name = _pg_member_site_name();

    $lf     = new liveform('forgot_password');
    // The Preview's case "Error": as after a submission with a required
    // field left empty.
    pg_preview_as_form_error($lf, 'forgot_password');
    $screen = (string)$lf->get_field_value('screen');
    $email  = (string)$lf->get_field_value('email');

    $send_to = '';
    if (!empty($cfg['redirect_page_id'])) $send_to = _pg_member_page_url($cfg['redirect_page_id']);
    if ($send_to === '') $send_to = _pg_member_query_path('send_to');
    if ($send_to === '') $send_to = defined('PATH') ? PATH : '/';

    $back_url = _pg_acct_page_url(isset($cfg['login_page_id']) ? $cfg['login_page_id'] : 0, 'login');
    $back_url = pg_url_with_send_to($back_url, pg_visitor_return_url());
    if ($back_url === '') $back_url = $send_to;

    if ($screen === 'confirm') {
        _pg_member_drop_all_controls($tree);
    } else {
        _pg_member_fill_control($tree, 'email', $email);
    }

    // A tree saved with the old hint section loses that container.
    pg_cf_apply_section_bindings($tree, array('password_hint' => ''));
    _pg_member_drop_empty_links($tree, array('__back_url' => $back_url));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'forgot_password');

    $rendered = trim(_render_tree_node($tree, 0, 0));
    $lf->remove();
    if ($screen !== 'confirm') {
        // pg_widget_id: this widget's reset_email_page_id chooses the e-mail.
        $rendered = _pg_member_form_wrap($rendered, $software . '/forgot_password.php', array(
            'send_to'      => $send_to,
            'return_to'    => $page_url,
            'screen'       => $screen,
            'pg_widget_id' => $widget_id,
        ), 'pg-forgot-password-form');
    }

    return _pg_member_apply_tokens($rendered, array(
        '__site_name' => h($site_name),
        '__back_url'  => h($back_url),
    ));
}

// ============================================================================
// Pages and the widgets placed on them
// ============================================================================

// The design of the site's home page - the published design - or 0. Read
// once per request.
function pg_sw_home_style_id()
{
    static $style_id = null;
    if ($style_id === null) {
        $style_id = (int)db_value("SELECT page_style FROM page WHERE page_home = 'yes'" . pg_designer_not_binned_sql('page_folder') . " ORDER BY page_id ASC LIMIT 1");
    }
    return $style_id;
}

// The page product links open when a widget names none: the first designed
// page carrying a Catalog Detail widget, else the first legacy catalog
// detail page, that the visitor can open. A page in a private folder (a
// draft) sent every visitor who clicked a product to the sign-in page, so it
// is skipped; a guest or registration folder counts, as the visitor can get
// in. A page in the Recycle Bin is left out for everyone: a Manager or above
// may view its folder, but its address answers 410. Without a visitor (a
// scheduled job writing a feed or an e-mail) the page must be open to anyone.
// array('page_id', 'page_name') or null; read once per request.
function pg_sw_auto_catalog_detail_page()
{
    static $picked = false;
    // A Preview widget's visitor is not the request's: picked again.
    if ($picked !== false && !pg_preview_as_viewer()['preview']) return $picked;
    $can_view = function ($folder_id, $page_id) {
        if (defined('USER_LOGGED_IN') || pg_preview_as_viewer()['preview']) return pg_preview_as_page_view_access($page_id, $folder_id, true);
        return !pg_page_is_draft($folder_id) && in_array(get_access_control_type($folder_id), array('public', 'guest', 'registration'), true);
    };
    $page = pg_sw_first_viewable_page(pg_sw_widget_pages('catalog_item_view'), $can_view);
    if ($page === null) {
        $legacy = db_items("SELECT page_id, page_name, page_folder FROM page WHERE page_type = 'catalog detail'" . pg_designer_not_binned_sql('page_folder') . " ORDER BY page_id ASC");
        $page = pg_sw_first_viewable_page(is_array($legacy) ? array_values($legacy) : array(), $can_view);
    }
    $picked = ($page === null) ? null : array('page_id' => (int)$page['page_id'], 'page_name' => (string)$page['page_name']);
    return $picked;
}

// Name of the page product links open: the configured page unless it is gone
// or in the Recycle Bin, else the one
// pg_sw_auto_catalog_detail_page() picks. '' when the site has none. A bare
// /<product-slug> does not resolve, so the lists, the cart and the checkout
// all ask here instead of falling back to it.
function pg_sw_catalog_detail_page_name($page_id = 0)
{
    $page_id = (int)$page_id;
    if ($page_id > 0) {
        $name = pg_sw_live_page_name($page_id);
        if ($name !== '') return $name;
    }
    $auto = pg_sw_auto_catalog_detail_page();
    return ($auto === null) ? '' : $auto['page_name'];
}

// ============================================================================
// RSS feed of the form widgets (Form List View, Form Item View)
// ============================================================================
// A legacy "form list view" page answers ?rss=true with the form's newest
// records and announces the feed in its head; a page built in the visual
// editor is page_type 'standard' and got neither. These helpers give such a
// page one feed, chosen by the widget it carries, built from the same custom
// form, filters and detail page the widget renders with.

// The widget a page's feed is built from: the record page (form_item_view)
// wins over a list (form_list_view, under any of its older type names), so
// a page that shows one record and lists others feeds the record's form.
// null when the page has no form widget, the widget is not public or is a
// viewer filtered list (pg_sw_form_widget_public()), or the form has no
// field with an RSS element - then there is nothing to feed.
// Returns array('type' => 'form_item_view' | 'form_list_view',
//               'widget' => the pg_sw_page_widget() row,
//               'custom_form_page_id' => int).
function pg_sw_page_form_feed_widget($page_id)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return null;
    if (array_key_exists($page_id, $cache)) return $cache[$page_id];
    $cache[$page_id] = null;

    $types = array(
        'form_item_view'       => 'form_item_view',
        'form_list_view'       => 'form_list_view',
        'submitted_forms_list' => 'form_list_view',
        'form_list'            => 'form_list_view',
        'blog_list'            => 'form_list_view',
    );
    foreach ($types as $region_type => $kind) {
        $widget = pg_sw_page_widget($page_id, $region_type);
        if (!$widget) continue;
        $cfg = $widget['cfg'];
        if (!pg_sw_form_widget_public($cfg)) return null;
        $form_page_id = pg_sw_form_widget_form_page_id($cfg);
        if ($form_page_id <= 0) continue;
        $rss_fields = (int)db_value(
            "SELECT COUNT(*) FROM form_fields WHERE page_id = '" . $form_page_id . "' AND rss_field != ''"
        );
        if ($rss_fields === 0) continue;
        return $cache[$page_id] = array(
            'type'                => $kind,
            'widget'              => $widget,
            'custom_form_page_id' => $form_page_id,
        );
    }
    return null;
}

// The lists of a page that may each have a feed, in page order, from
// pg_sw_page_widgets(): every form list (under any of its type names) that
// shows the same records to every visitor (pg_sw_form_widget_public()) and
// every catalog list while the shop is on (a catalog list draws nothing
// with E-commerce off, pg_sw_feature_off(); $features overrides the site's
// switches as it does there). Each as array('id' => widget id, 'kind' =>
// 'form' or 'catalog', 'cfg' => its config). Pure.
function pg_sw_list_feed_candidates($widgets, $features = null)
{
    $form_types = array('form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');
    $out = array();
    foreach (is_array($widgets) ? $widgets : array() as $w) {
        $id = isset($w['id']) ? (int)$w['id'] : 0;
        if ($id <= 0 || !isset($w['cfg']) || !is_array($w['cfg']) || !isset($w['cfg']['regionType'])) continue;
        $type = $w['cfg']['regionType'];
        if (in_array($type, $form_types, true)) {
            if (!pg_sw_form_widget_public($w['cfg'])) continue;
            $out[] = array('id' => $id, 'kind' => 'form', 'cfg' => $w['cfg']);
        } elseif ($type === 'catalog_listing') {
            if (pg_sw_feature_off($type, $features) !== '') continue;
            $out[] = array('id' => $id, 'kind' => 'catalog', 'cfg' => $w['cfg']);
        }
    }
    return $out;
}

// The list a feed address names with ?list=<widget id>, among $lists (as
// pg_sw_page_list_feeds() gives them), or null: no value, not a plain
// number, or an id the page does not carry. Pure.
function pg_sw_list_feed_pick($lists, $param)
{
    if (!is_string($param) && !is_int($param)) return null;
    $param = (string)$param;
    if (!preg_match('/^[1-9][0-9]{0,9}$/', $param)) return null;
    foreach (is_array($lists) ? $lists : array() as $list) {
        if ((int)$list['id'] === (int)$param) return $list;
    }
    return null;
}

// The <link rel="alternate"> entries of a page that carries lists: $first
// is the entry the page announced before (array('id' => the widget its
// ?rss=true answers from, 'sort', 'output_title', 'output_url')); $lists the
// page's feeds in page order, each with 'id', 'name' (not escaped), 'path'
// (the escaped address without query) and 'query' ('' or the list's URL
// filter query, not escaped). With one list, or when $first is not among
// them, the answer is $first alone, unchanged. With several, $first comes
// first under its list's name and each other list follows in page order at
// its path with list=<id>&rss=true, named after its list: the titles read
// "<$host> - <name>", $host escaped; a list without a name keeps the
// title $first had. A $first of id 0 is a page whose ?rss=true answers none
// of its lists (its first form list is not public): each list, even a lone
// one, is announced at its list= address, none at all without lists. Pure.
function pg_sw_list_feed_links($lists, $first, $host)
{
    $entry = array('sort' => $first['sort'], 'output_title' => $first['output_title'], 'output_url' => $first['output_url']);
    $lists = is_array($lists) ? array_values($lists) : array();
    $out = array();
    if ((int)$first['id'] !== 0) {
        $found = false;
        foreach ($lists as $list) {
            if ((int)$list['id'] === (int)$first['id']) $found = $list;
        }
        if (count($lists) < 2 || $found === false) return array($entry);

        if (trim((string)$found['name']) !== '') $entry['output_title'] = $host . ' - ' . h(trim((string)$found['name']));
        $out[] = $entry;
    }
    $n = 0;
    foreach ($lists as $list) {
        if ((int)$list['id'] === (int)$first['id']) continue;
        $n++;
        $name  = trim((string)$list['name']);
        $query = ((string)$list['query'] !== '' ? $list['query'] . '&' : '') . 'list=' . (int)$list['id'] . '&rss=true';
        $out[] = array(
            // After the first, in page order: sort() orders by this first.
            'sort'         => $first['sort'] + $n / 1000,
            'output_title' => ($name !== '') ? $host . ' - ' . h($name) : $first['output_title'],
            'output_url'   => $list['path'] . '?' . h($query),
        );
    }
    return $out;
}

// The feeds of a page's lists (pg_sw_list_feed_candidates()), in page
// order: a form list whose form has a field with an RSS element, and every
// catalog list. Each as array('id', 'kind', 'name' => the form's name or
// the active group's feed title (_pg_catalog_group_channel()), and
// 'feed' => what the feed is built from: for a form list the shape of
// pg_sw_page_form_feed_widget(), for a catalog list that of
// _pg_find_system_widget_on_page()).
function pg_sw_page_list_feeds($page_id)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    if (isset($cache[$page_id])) return $cache[$page_id];

    $out = array();
    foreach (pg_sw_list_feed_candidates(pg_sw_page_widgets($page_id)) as $list) {
        $cfg = $list['cfg'];
        if ($list['kind'] === 'form') {
            $form_page_id = pg_sw_form_widget_form_page_id($cfg);
            if ($form_page_id <= 0) continue;
            if (!(int)db_value("SELECT COUNT(*) FROM form_fields WHERE page_id = '" . $form_page_id . "' AND rss_field != ''")) continue;
            $form = db_item(
                "SELECT custom_form_pages.form_name, page.page_title, page.page_name
                 FROM page
                 LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
                 WHERE page.page_id = '" . $form_page_id . "' LIMIT 1");
            $name = '';
            if (is_array($form)) {
                foreach (array('form_name', 'page_title', 'page_name') as $key) {
                    if (trim((string)$form[$key]) !== '') { $name = trim((string)$form[$key]); break; }
                }
            }
            $out[] = array('id' => $list['id'], 'kind' => 'form', 'name' => $name, 'feed' => array(
                'type'                => 'form_list_view',
                'widget'              => array('id' => $list['id'], 'cfg' => $cfg),
                'custom_form_page_id' => $form_page_id,
            ));
        } else {
            $group_id = isset($cfg['product_group_id']) ? (int)$cfg['product_group_id'] : 0;
            pg_widget_load('catalog');
            $active   = _pg_catalog_listing_resolve_active_group($group_id, isset($_GET['page']) ? (string)$_GET['page'] : '');
            $channel  = _pg_catalog_group_channel($active, '');
            $out[] = array('id' => $list['id'], 'kind' => 'catalog', 'name' => $channel['title'], 'feed' => array(
                'widget_id'        => $list['id'],
                'cfg'              => $cfg,
                'product_group_id' => $group_id,
            ));
        }
    }
    return $cache[$page_id] = $out;
}

// The ItemList of the records the page's first form list showed on this
// request (pg_jsonld_list_shown()), each named by the form's RSS title
// fields in the page's language (pg_jsonld_page_text()): only for a list every
// visitor sees alike (pg_sw_form_widget_public())
// that links to a record page, of a form whose record pages are described
// (schema type not 'none'). A record page a visitor must sign in for gives
// the names and addresses the list itself shows, nothing more. null otherwise.
function pg_sw_form_list_jsonld($page_id)
{
    $types = array('form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');
    foreach (pg_sw_page_widgets((int)$page_id) as $widget) {
        if (!isset($widget['cfg']['regionType']) || !in_array($widget['cfg']['regionType'], $types, true)) continue;
        if (!pg_sw_form_widget_public($widget['cfg'])) return null;
        $shown = pg_jsonld_list_shown(isset($widget['id']) ? $widget['id'] : 0);
        if (!is_array($shown) || $shown['detail']['page_name'] === '') return null;
        if (pg_form_page_schema_type($shown['form_page_id']) === 'none') return null;
        $records = array();
        foreach ($shown['records'] as $record) {
            $text = pg_sw_submitted_form_rss_text($record['id'], array(), 'pg_jsonld_page_text');
            $records[] = array(
                'reference_code' => (string)$record['reference_code'],
                'address_name'   => isset($record['address_name']) ? (string)$record['address_name'] : '',
                'name'           => $text['title'],
            );
        }
        return pg_form_list_jsonld($records, URL_SCHEME . HOSTNAME_SETTING, defined('PATH') ? PATH : '/',
            $shown['detail']['page_name'], $shown['detail']['pretty']);
    }
    return null;
}

// The RSS title and description of one record, from the form's fields whose
// RSS element is "title" (every one, in field order, joined by a space, as
// the page title does) and "description" (the first). Rich-text values are
// flattened: neither tag takes markup. $figures names the fields
// (pg_sw_feed_figure_tokens()) written with the marks of the page's language;
// without it a number stays as stored, as structured data reads it. $say
// gives each value another wording (pg_jsonld_page_text()).
// Returns array('title' => string, 'description' => string).
function pg_sw_submitted_form_rss_text($form_id, $figures = array(), $say = null)
{
    return pg_sw_rss_text_of_rows(db_items(
        "SELECT form_data.data, form_data.type, form_fields.rss_field, form_fields.office_use_only, form_fields.id AS field_id, form_fields.name AS field_name, form_fields.type AS field_type"
         . (pg_schema_has('form_fields', 'rules') ? ", form_fields.rules AS field_rules" : "") . "
         FROM form_data
         INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.form_id = '" . (int)$form_id . "'
           AND form_fields.rss_field IN ('title', 'description')
         ORDER BY form_fields.sort_order ASC, form_data.id ASC"
    ), $figures, $say);
}

// pg_sw_submitted_form_rss_text() of the values read, those of the fields
// everybody may read (pg_form_list_view_search_fields()), a number of the
// fields $figures names as a figure.
function pg_sw_rss_text_of_rows($rows, $figures = array(), $say = null)
{
    $out = array('title' => '', 'description' => '');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
    foreach (pg_cf_option_rows_today(pg_form_list_view_search_fields((array)$rows, false)) as $row) {
        $text = (string)$row['data'];
        if ($row['type'] == 'html' && $text != '') $text = trim(convert_html_to_text($text));
        $text = trim($text);
        if ($text === '') continue;
        if ($figures) {
            $name = trim((string)$row['field_name']);
            if (in_array(($name !== '') ? mb_strtolower($name, 'UTF-8') : 'field_' . (int)$row['field_id'], $figures, true)) $text = pg_sw_fill_figure($text);
        }
        if ($say !== null) $text = (string)$say($text);
        if ($row['rss_field'] == 'title') {
            $out['title'] .= ($out['title'] !== '' ? ' ' : '') . $text;
        } elseif ($out['description'] === '') {
            $out['description'] = $text;
        }
    }
    return $out;
}

// The RSS categories of one record's category field: $values are its stored
// rows, each split at "||" (a multiple choice the legacy feed joined). A
// reference, product or page field ($kind) holds codes or ids, split as
// pg_coll_ref_codes() does, and prints what $label_of() returns for each.
// A code without a label (a record deleted or made incomplete since, or one
// with no title) is left out: a code tells a reader nothing. Any other field
// prints its text. Each category once, in order.
function pg_sw_feed_categories($values, $kind, $label_of)
{
    $by_reference = in_array((string)$kind, array('reference', 'product', 'page'), true);
    $out = array();
    foreach ((array)$values as $value) {
        foreach (explode('||', is_scalar($value) ? (string)$value : '') as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $labels = array($part);
            if ($by_reference) {
                $labels = array();
                foreach (pg_coll_ref_codes($part) as $code) {
                    $label = $label_of($code);
                    $label = ($label === null) ? '' : trim((string)$label);
                    if ($label !== '' && $label !== (string)$code) $labels[] = $label;
                }
            }
            foreach ($labels as $label) {
                if (!in_array($label, $out, true)) $out[] = $label;
            }
        }
    }
    return $out;
}

// The label of reference $code in field $spec (pg_coll_field_kinds()):
// a reference's record by pg_coll_reference_lookup(), a product's or a
// page's by its id (pg_reference_labels(), which a caller with a list fills
// first with pg_reference_labels_prepare()); null when it names nothing or
// nothing the visitor may be told. Read-only and cached for the request.
function pg_sw_feed_reference_label($spec, $code)
{
    static $cache = array();
    $kind    = isset($spec['kind']) ? (string)$spec['kind'] : '';
    $page_id = isset($spec['reference_page_id']) ? (int)$spec['reference_page_id'] : 0;
    $key     = $kind . ':' . $page_id . ':' . $code;
    if (array_key_exists($key, $cache)) return $cache[$key];

    $label = null;
    if ($kind === 'reference') {
        $record = pg_coll_reference_lookup($page_id, $code);
        if ($record) $label = $record['label'];
    } elseif ($kind === 'product' || $kind === 'page') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_labels.php');
        $labels = pg_reference_labels($kind, array($code));
        $label  = reset($labels);
    }
    return $cache[$key] = $label;
}

// The <guid> of a form feed item. A record with its own address
// ($permalink, the detail page, under the first name the record had there:
// readers take another guid for another item, and the first address leads on
// to the one of today) keeps it as a permalink guid; a list
// without a detail page links every item to the page, so the guid is the
// page address $page_url with the record's reference code, marked as not
// a permalink: readers de-duplicate by guid, and a shared one would fold
// every item into one.
function pg_sw_feed_guid_xml($permalink, $page_url, $reference_code)
{
    $permalink = (string)$permalink;
    if ($permalink !== '') {
        return '<guid>' . h($permalink) . '</guid>';
    }
    return '<guid isPermaLink="false">' . h((string)$page_url . '#' . rawurlencode((string)$reference_code)) . '</guid>';
}

// A picture of a record's media field for a feed: array(url, length, type,
// width, height), url not escaped. This one is an address typed into the
// field (not an upload): its size is not known here, so length is 0 as RSS
// allows, and its type comes from the extension of the address's path. A
// site path is made absolute with $site (scheme and host). Null when the
// type cannot be known or the text is not a web address or site path,
// rather than a made-up type. Pure.
function pg_sw_feed_url_picture($url, $site = '')
{
    $url = trim((string)$url);
    if (preg_match('~^/(?!/)~', $url)) {
        $url = (string)$site . $url;
    }
    if (!preg_match('~^https?://~i', $url)) {
        return null;
    }
    $path = (string)parse_url($url, PHP_URL_PATH);
    $ext  = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === '') {
        return null;
    }
    $type = get_mime_type($ext);
    if ($type === '' || $type === 'application/octet-stream') {
        return null;
    }
    return array('url' => $url, 'length' => 0, 'type' => $type, 'width' => 0, 'height' => 0);
}

// The <enclosure> of an address typed into a media field
// (pg_sw_feed_url_picture()); '' when it gives no picture.
function pg_sw_feed_url_enclosure_xml($url, $site = '')
{
    $picture = pg_sw_feed_url_picture($url, $site);
    return $picture ? pg_sw_feed_enclosure_xml($picture) : '';
}

// The <enclosure> of a feed's media file (pg_sw_feed_url_picture() shape).
// Pure.
function pg_sw_feed_enclosure_xml($picture)
{
    return '<enclosure url="' . h((string)$picture['url']) . '" length="' . (int)$picture['length'] . '" type="' . h((string)$picture['type']) . '"/>';
}

// The Media RSS medium of a MIME type: image, video or audio by its top
// level, any other file a document. Pure.
function pg_feed_media_medium($type)
{
    $top = strtolower((string)strtok((string)$type, '/'));
    return in_array($top, array('image', 'video', 'audio'), true) ? $top : 'document';
}

// The <media:content> of a feed picture: url, type, medium, and width and
// height only when both are known. Pure.
function pg_sw_feed_media_content_xml($picture)
{
    $size = '';
    if ((int)$picture['width'] > 0 && (int)$picture['height'] > 0) {
        $size = ' width="' . (int)$picture['width'] . '" height="' . (int)$picture['height'] . '"';
    }
    return '<media:content url="' . h((string)$picture['url']) . '" type="' . h((string)$picture['type']) . '" medium="' . pg_feed_media_medium($picture['type']) . '"' . $size . '/>';
}

// The media of a feed item from its files in field order. RSS allows one
// <enclosure>, and a podcast app passes over an item whose enclosure is a
// picture: the first sound or video (pg_media_types()) is it, else the
// first file. With $media_rss each is also a <media:content>, which the
// channel declares (pg_feed_namespaces_xml()). '' for none. Pure.
function pg_sw_feed_pictures_xml($pictures, $media_rss)
{
    $pictures = array_values(array_filter((array)$pictures, 'is_array'));
    if (!$pictures) {
        return '';
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/media_types.php');
    $playable  = pg_media_types();
    $enclosure = $pictures[0];
    foreach ($pictures as $picture) {
        if (in_array((string)$picture['type'], $playable, true)) {
            $enclosure = $picture;
            break;
        }
    }
    $xml = pg_sw_feed_enclosure_xml($enclosure);
    if ($media_rss) {
        foreach ($pictures as $picture) {
            $xml .= pg_sw_feed_media_content_xml($picture);
        }
    }
    return $xml;
}

// The ids of form page $form_page_id's fields with the media role that
// everybody may read, in field order (pg_record_media_field_ids()).
function pg_sw_feed_media_field_ids($form_page_id)
{
    return pg_record_media_field_ids(pg_form_list_view_rss_fields(db_items(
        "SELECT id, type, rss_field, office_use_only FROM form_fields
         WHERE page_id = '" . (int)$form_page_id . "' AND rss_field = 'media'
         ORDER BY sort_order ASC, id ASC"), 'media'));
}

// The pictures of record $form_id in its media fields $field_ids, in that
// order: an upload only when a visitor who is not signed in may open it
// (pg_file_open_to_everyone()), as the enclosure's address must not answer
// with the sign-in screen; an address typed into the field by
// pg_sw_feed_url_picture(). $site is scheme and host.
function pg_sw_feed_record_pictures($form_id, $field_ids, $site)
{
    $pictures = array();
    foreach ((array)$field_ids as $field_id) {
        $media = db_item("SELECT data, file_id FROM form_data WHERE form_id = '" . (int)$form_id . "' AND form_field_id = '" . (int)$field_id . "' LIMIT 1");
        if (!is_array($media)) {
            continue;
        }
        if (!empty($media['file_id'])) {
            if (!pg_file_open_to_everyone($media['file_id'])) {
                continue;
            }
            // SELECT *: image_width and image_height came with a later upgrade.
            $file = db_item("SELECT * FROM files WHERE id = '" . (int)$media['file_id'] . "' LIMIT 1");
            if (is_array($file) && (string)$file['name'] !== '') {
                $pictures[] = array(
                    'url'    => $site . PATH . rawurlencode($file['name']),
                    'length' => (int)$file['size'],
                    'type'   => get_mime_type($file['type']),
                    'width'  => (int)($file['image_width'] ?? 0),
                    'height' => (int)($file['image_height'] ?? 0),
                );
            }
        } elseif (trim((string)$media['data']) !== '' && ($picture = pg_sw_feed_url_picture($media['data'], $site))) {
            $pictures[] = $picture;
        }
    }
    return $pictures;
}

// The stored values of a record's category field, one of a renamed option as
// the option is called today.
function pg_sw_category_values_today($form_page_id, $field_id, $values)
{
    $earlier = array();
    foreach (pg_sw_filter_form_fields($form_page_id) as $field) {
        if ((int)$field['id'] === (int)$field_id) $earlier = pg_cf_option_earlier($field);
    }
    return $earlier ? array_map(function ($value) use ($earlier) {
        return $earlier[(string)$value] ?? $value;
    }, (array)$values) : $values;
}

// The <category> elements of a record's category field $field_id of form
// page $form_page_id, its stored rows $values: a reference prints its
// label (pg_sw_feed_categories()). '' when it holds nothing.
function pg_sw_feed_category_xml($form_page_id, $field_id, $values)
{
    $kinds = pg_coll_field_kinds($form_page_id);
    $spec  = isset($kinds[(int)$field_id]) ? $kinds[(int)$field_id] : array();
    $kind  = isset($spec['kind']) ? $spec['kind'] : '';
    $xml   = '';
    $values = pg_sw_category_values_today($form_page_id, $field_id, $values);
    foreach (pg_sw_feed_categories($values, $kind, function ($code) use ($spec) {
        return pg_reference_told_label($spec, $code);
    }) as $category) {
        $xml .= '<category>' . h($category) . '</category>';
    }
    return $xml;
}

// The records a form feed lists, as rows, picked as the feed picks them:
// the record page's own filters, or the list's (and its newest record per
// submitter) together with its detail page's, complete records only, the newest first by the moment each was
// made, or first shown where the filters hold one date field to now
// (`feed_timestamp`, ws_flow_records_date()), 50 at most. The feed and the
// flows' list box (flow_records.php) read through it; $extra widens the
// pick for the box alone: `select` columns, a `join`, a `where` condition
// and a `limit`, each SQL its caller built, or a function given the filters
// and the form that answers them.
// Returns records, cfg, form_page_id, detail_page_name, detail_page_id
// (0 without a detail page), detail_pretty,
// filter_clause and filters (the filters applied).
function pg_sw_form_feed_pick($page_id, $page_name, $feed, $extra = array())
{
    $cfg          = $feed['widget']['cfg'];
    $form_page_id = (int)$feed['custom_form_page_id'];

    // Where an item links: the record page is its own detail page; a list
    // links to its detail page when that page is bound to the same form.
    // A record links by its name where that page answers for it.
    $detail_page_name = '';
    $detail_page_id   = 0;
    $detail_pretty    = false;
    if ($feed['type'] === 'form_item_view') {
        $detail_page_name = $page_name;
        $detail_page_id   = (int)$page_id;
        $detail_pretty    = pg_sw_record_named_on_page($page_id, $form_page_id);
    } else {
        $detail_target    = pg_sw_list_detail_target(isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0, $form_page_id);
        $detail_page_name = $detail_target['page_name'];
        $detail_page_id   = ($detail_page_name !== '') ? (int)$cfg['detail_page_id'] : 0;
        $detail_pretty    = $detail_target['pretty'];
    }

    // The records, under the filters the designer set: the record page's
    // own (the records it would show), or the list's together with its
    // detail page's, so that no item links to a record that page keeps out.
    if ($feed['type'] === 'form_item_view') {
        $filters       = pg_sw_record_view_filters($cfg);
        $filter_clause = pg_sw_record_filter_clause($form_page_id, $filters, (int)$page_id, true);
    } else {
        $filter_detail_id = isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0;
        $detail_view      = ($filter_detail_id > 0)
            ? pg_sw_page_widget($filter_detail_id, 'form_item_view', function ($c) use ($form_page_id) {
                return pg_sw_form_widget_form_page_id($c) === $form_page_id;
            })
            : null;
        $filters       = pg_sw_merge_record_filters($cfg, $detail_view ? $detail_view['cfg'] : array());
        // The list's URL filters read the feed's own address
        // (/tag?tag=climate&rss=true lists that tag's records).
        $filter_clause = pg_sw_list_record_filter_clause($form_page_id, $cfg, $detail_view ? $detail_view['cfg'] : array(), $filter_detail_id, pg_sw_filter_request());
        $filter_clause['where'] .= pg_sw_form_list_one_per_submitter_sql($cfg);
    }

    if (is_callable($extra)) $extra = (array)$extra($filters, $form_page_id);

    // The date field that holds a post planned ahead back, and its rules:
    // the flows' reading of the filters, so that a feed, a flow and a
    // Fediverse post date one record alike.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');
    $live_name     = ws_flow_records_live_field($filters);
    $live_field_id = ws_flow_records_live_field_id($form_page_id, $live_name);
    $live_rules    = ($live_field_id > 0) ? ws_flow_records_live_rules($filters, $live_name) : array();
    $records       = pg_sw_form_feed_rows($extra, $live_field_id, $live_rules, function ($extra) use ($form_page_id, $filter_clause) {
        return db_items(pg_sw_form_feed_pick_sql($form_page_id, $filter_clause, $extra));
    });

    return array(
        'records'          => $records,
        'cfg'              => $cfg,
        'form_page_id'     => $form_page_id,
        'detail_page_name' => $detail_page_name,
        'detail_page_id'   => $detail_page_id,
        'detail_pretty'    => $detail_pretty,
        'filter_clause'    => $filter_clause,
        'filters'          => $filters,
    );
}

// The rows of a form feed's pick, designed or classic (get_page.php), dated
// and in order (pg_sw_form_feed_newest()). $read runs the list's own query,
// its filters on, with the `select`, `where`, `order` and `limit` of the
// $extra it is given. $live_field_id is the date field the filters hold to
// now and $live_rules its rules; 0 and none ask the one query, unchanged.
// $ids reads the ids of the records planned ahead, db_items() by default.
function pg_sw_form_feed_rows($extra, $live_field_id, $live_rules, $read, $ids = 'db_items')
{
    $limit = pg_sw_form_feed_limit($extra);
    if ($live_field_id > 0) {
        $extra['select'] = (isset($extra['select']) ? (string)$extra['select'] : '') . pg_sw_form_feed_live_select($live_field_id);
    }

    $records = pg_sw_form_feed_newest($read($extra), $live_rules, $limit);

    // Every record of the right 50 is among the 50 sent last or, of those
    // sent before them, the 50 that went live last: the second lot is asked
    // only when the first is full.
    $planned_from = ($live_field_id > 0) ? pg_sw_form_feed_planned_from($records, $limit) : '';
    if ($planned_from !== '') {
        $sent    = min(array_map('intval', array_column($records, 'submitted_timestamp')));
        $planned = array_column((array)$ids(pg_sw_form_feed_planned_sql($live_field_id, $planned_from, $sent)), 'id');
        if ($planned) {
            $planned = $read(pg_sw_form_feed_planned_extra($extra, $planned));
            $records = pg_sw_form_feed_newest(array_merge($records, (array)$planned), $live_rules, $limit);
        }
    }

    return $records;
}

// How many records a feed's pick gives: 50, or the `limit` of $extra. Pure.
function pg_sw_form_feed_limit($extra)
{
    return isset($extra['limit']) ? max(1, (int)$extra['limit']) : 50;
}

// The column of a record's date field $field_id, read as the filters read
// it (pg_sw_form_list_filter_sql()). Pure.
function pg_sw_form_feed_live_select($field_id)
{
    return ", (SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . (int)$field_id . "') LIMIT 1) AS pg_feed_live_value";
}

// The rows of a pick with their `feed_timestamp` (ws_flow_records_date() by
// $rules, the list's rules on its date field), each record once, the newest
// $limit first. Without rules the rows stay as the query gave them. Pure.
function pg_sw_form_feed_newest($rows, $rules, $limit)
{
    if (!$rules) {
        return array_map(function ($row) {
            return $row + array('feed_timestamp' => (int)$row['submitted_timestamp']);
        }, array_values((array)$rows));
    }
    $dated = array();
    foreach ((array)$rows as $row) {
        $id = (int)$row['id'];
        if (isset($dated[$id])) continue;
        $sent = (int)$row['submitted_timestamp'];
        $row['feed_timestamp'] = ws_flow_records_date($sent, (string)($row['pg_feed_live_value'] ?? ''), $rules);
        $dated[$id] = array('at' => $row['feed_timestamp'], 'sent' => $sent, 'place' => count($dated), 'row' => $row);
    }
    // By place last: PHP 7 does not keep the order of equal rows.
    usort($dated, function ($a, $b) {
        return ($b['at'] <=> $a['at']) ?: (($b['sent'] <=> $a['sent']) ?: ($a['place'] <=> $b['place']));
    });
    return array_slice(array_column($dated, 'row'), 0, (int)$limit);
}

// The day from which a value of the date field can belong to a record that
// is newer than the oldest of $records (pg_sw_form_feed_newest()); '' when
// they are fewer than $limit, every record then being there. Two days
// earlier than that oldest date: a value can show its record only from the
// next midnight, after a day of 25 hours. Pure.
function pg_sw_form_feed_planned_from($records, $limit)
{
    if (!$records || count($records) < (int)$limit) return '';
    $oldest = end($records);
    return date('Y-m-d', strtotime('-2 days', (int)$oldest['feed_timestamp']));
}

// The query of the records planned ahead that a pick can miss: sent no later
// than $sent, their date field $field_id holding $from or later. It asks for
// ids alone, before the list's filters: joined to them, the database tried
// the filters on every record of the form. Pure.
function pg_sw_form_feed_planned_sql($field_id, $from, $sent)
{
    return "SELECT DISTINCT forms.id
         FROM form_data
         INNER JOIN forms ON forms.id = form_data.form_id
         WHERE form_data.form_field_id = '" . (int)$field_id . "'
           AND form_data.data >= '" . e($from) . "'
           AND forms.submitted_timestamp <= '" . (int)$sent . "'";
}

// The $extra of a pick's second query: only the records $ids, the latest
// value of the date field first. Pure.
function pg_sw_form_feed_planned_extra($extra, $ids)
{
    $extra['where'] = (isset($extra['where']) ? (string)$extra['where'] : '')
        . ' AND forms.id IN (' . implode(', ', array_map('intval', (array)$ids)) . ')';
    $extra['order'] = 'pg_feed_live_value DESC';
    return $extra;
}

// The query of pg_sw_form_feed_pick(): the feed's own without $extra.
// Pure.
function pg_sw_form_feed_pick_sql($form_page_id, $filter_clause, $extra)
{
    $limit = pg_sw_form_feed_limit($extra);
    return "SELECT forms.id, forms.reference_code, forms.address_name, forms.submitted_timestamp" . (isset($extra['select']) ? (string)$extra['select'] : '') . "
         FROM forms
         " . $filter_clause['join'] . (isset($extra['join']) ? (string)$extra['join'] : '') . "
         WHERE forms.page_id = '" . (int)$form_page_id . "'
           AND forms.complete = 1
           " . $filter_clause['where'] . (isset($extra['where']) ? (string)$extra['where'] : '') . "
         ORDER BY " . (isset($extra['order']) ? (string)$extra['order'] : 'forms.submitted_timestamp DESC') . "
         LIMIT " . $limit;
}

// The form item view page a form list view's layout links to, read from a
// "{path}<page>?r=^^reference_code^^" link; '' when the layout has none.
// Used by the list's feed when no form item view page is set. Pure.
function pg_sw_feed_layout_item_page_name($layout)
{
    if (preg_match('/{path}(pages\/)*(.*?)\?r=\^\^reference_code\^\^/is', (string)$layout, $matches) && isset($matches[2])) {
        return (string)$matches[2];
    }
    return '';
}

// Whether a feed item that opens a page of this folder access is a teaser:
// any access but public ('' is no detail page, the item opens the public
// feed page). Pure.
function pg_sw_feed_teaser_access($access_control_type)
{
    return (string)$access_control_type !== '' && (string)$access_control_type !== 'public';
}

// The folder access of a page ('' for no page), as get_access_control_type()
// gives it.
function pg_sw_feed_page_access($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return '';
    $folder_id = db_value("SELECT page_folder FROM page WHERE page_id = '" . $page_id . "' LIMIT 1");
    if ($folder_id === null || $folder_id === false || $folder_id === '') return '';
    return (string)get_access_control_type((int)$folder_id);
}

// One <item> of a form feed. $item holds title, link and description as
// text, guid, categories and enclosure as XML, pubDate as RFC 2822, and
// optionally creator as text (the record's author) and page_title, the name
// an item without a title and a description takes. A teaser leaves out the
// description, the enclosure and the author; an empty description leaves its
// element out, which RSS allows beside a title. Pure.
function pg_sw_feed_item_xml($item, $teaser)
{
    $described = !$teaser && trim((string)$item['description']) !== '';
    return '
        <item>
            ' . pg_sw_feed_title_xml((string)$item['title'], $described, isset($item['page_title']) ? (string)$item['page_title'] : '') . '
            <link>' . h((string)$item['link']) . '</link>
            ' . $item['guid'] . '
            ' . ($described ? '<description>' . h((string)$item['description']) . '</description>' : '') . '
            <pubDate>' . $item['pubDate'] . '</pubDate>
            ' . $item['categories'] . ($teaser ? '' : $item['enclosure'] . pg_sw_feed_creator_xml(isset($item['creator']) ? $item['creator'] : '') . (isset($item['content']) ? (string)$item['content'] : '')) . '
        </item>';
}

// The <title> of a feed item. RSS asks for a title or a description: one
// without a title leaves the element out beside a description ($described),
// else it takes the page's name $page_title. Pure.
function pg_sw_feed_title_xml($title, $described, $page_title)
{
    $title = trim((string)$title);
    if ($title === '') {
        if ($described) return '';
        $title = trim((string)$page_title);
    }
    return '<title>' . h($title) . '</title>';
}

// The <dc:creator> of a form feed item: the name the record's JSON-LD
// author gives (pg_submitted_form_author_name()); '' when it names none,
// as when the form names the site as author. The channel declares the dc
// namespace (pg_feed_namespaces_xml()). Pure.
function pg_sw_feed_creator_xml($name)
{
    $name = trim(is_scalar($name) ? (string)$name : '');
    return ($name !== '') ? '<dc:creator>' . h($name) . '</dc:creator>' : '';
}

// The full text of a feed item from the stored value $data of the field
// with the RSS role "content", as the record page prints it: rich text
// ($type 'html') through pg_sanitize_rich_text() in the record's $profile
// (pg_record_rich_text_profile()) with its {path} placeholders filled, any other text escaped with its line breaks kept.
// Addresses are made absolute against $site (scheme and host) and
// $base_path (the site's path), since a reader shows the text away from
// the site. '' for an empty value. Pure.
function pg_feed_content_html($data, $type, $site, $base_path, $profile = 'visitor')
{
    $data = is_scalar($data) ? (string)$data : '';
    if (trim($data) === '') {
        return '';
    }
    $site = rtrim((string)$site, '/');
    $base = $site . '/' . ltrim((string)$base_path, '/');
    if ((string)$type !== 'html') {
        return nl2br(h(trim($data)));
    }
    $html = function_exists('pg_sanitize_rich_text') ? pg_sanitize_rich_text($data, $profile) : h($data);
    $html = preg_replace('#(\s(?:href|src)=["\'])\{path\}#i', '$1' . $base, $html);
    // A root-relative address takes the site; one relative to the site's
    // path (no scheme, no slash, no fragment or query alone) takes the base.
    $html = preg_replace('#(\s(?:href|src)=["\'])/(?!/)#i', '$1' . $site . '/', $html);
    return trim((string)preg_replace('#(\s(?:href|src)=["\'])(?![a-z][a-z0-9+.\-]*:|/|\#|\?|["\'])#i', '$1' . $base, $html));
}

// The <content:encoded> of a feed item: $html in a CDATA section, a "]]>"
// inside it split across two sections; '' for no text. The channel
// declares the content namespace (pg_feed_namespaces_xml()). Pure.
function pg_feed_content_encoded_xml($html)
{
    $html = is_scalar($html) ? (string)$html : '';
    if (trim($html) === '') {
        return '';
    }
    return '<content:encoded><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $html) . ']]></content:encoded>';
}

// The id of form page $form_page_id's field with the RSS role "content"
// (the first in field order everybody may read), under the Structured data
// switch; 0 without one or with the switch off.
function pg_feed_content_field_id($form_page_id)
{
    if ((int)$form_page_id <= 0 || !pg_feed_structured_data_on()) {
        return 0;
    }
    $fields = pg_form_list_view_rss_fields(db_items("SELECT id, rss_field, office_use_only FROM form_fields WHERE page_id = '" . (int)$form_page_id . "' AND rss_field = 'content' ORDER BY sort_order ASC, id ASC"), 'content');
    return (int)($fields[0]['id'] ?? 0);
}

// The <content:encoded> of submitted form $form_id's feed item: the value of
// field $field_id (pg_feed_content_field_id()) as the page prints it, with
// absolute addresses (pg_feed_content_html()). '' for a teaser, without the
// field or for an empty value.
function pg_feed_item_content_xml($form_id, $field_id, $teaser, $site)
{
    if ($teaser || (int)$form_id <= 0 || (int)$field_id <= 0) {
        return '';
    }
    $row = db_item("SELECT data, type FROM form_data WHERE form_id = '" . (int)$form_id . "' AND form_field_id = '" . (int)$field_id . "' ORDER BY id ASC LIMIT 1");
    if (!is_array($row) || !isset($row['data'])) {
        return '';
    }
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
    return pg_feed_content_encoded_xml(pg_feed_content_html($row['data'], isset($row['type']) ? $row['type'] : '', $site, $base_path, pg_record_rich_text_profile($form_id)));
}

// The namespace declarations a feed's <rss> element needs for the elements
// its channel and items carry: atom for the self link, dc when an item
// names its author, media when an item carries Media RSS pictures, content
// when an item carries its full text.
// $declared is what the element already declares (the
// Google namespace of a product feed). Pure.
function pg_feed_namespaces_xml($declared, $items_xml)
{
    $declared = (string)$declared;
    $out = $declared;
    if (strpos($declared, 'xmlns:atom=') === false) {
        $out .= ' xmlns:atom="http://www.w3.org/2005/Atom"';
    }
    if (strpos((string)$items_xml, '<dc:creator>') !== false && strpos($declared, 'xmlns:dc=') === false) {
        $out .= ' xmlns:dc="http://purl.org/dc/elements/1.1/"';
    }
    if (strpos((string)$items_xml, '<media:content ') !== false && strpos($declared, 'xmlns:media=') === false) {
        $out .= ' xmlns:media="http://search.yahoo.com/mrss/"';
    }
    if (strpos((string)$items_xml, '<content:encoded>') !== false && strpos($declared, 'xmlns:content=') === false) {
        $out .= ' xmlns:content="http://purl.org/rss/1.0/modules/content/"';
    }
    return $out;
}

// The newest <pubDate> among a feed's items, as a timestamp, leaving out
// dates after $now (an event that has not started yet); 0 when no item
// carries a date. Pure.
function pg_feed_newest_date($items_xml, $now)
{
    $newest = 0;
    if (preg_match_all('~<pubDate>([^<]*)</pubDate>~i', (string)$items_xml, $m)) {
        foreach ($m[1] as $value) {
            $time = strtotime(html_entity_decode(trim($value), ENT_QUOTES, 'UTF-8'));
            if ($time !== false && $time > 0 && $time <= (int)$now && $time > $newest) {
                $newest = $time;
            }
        }
    }
    return $newest;
}

// The address a feed answers at: its channel link ($channel_link, escaped
// once as the channel writes it) with rss=true added to the query. Pure.
function pg_feed_self_url($channel_link)
{
    $url = html_entity_decode((string)$channel_link, ENT_QUOTES, 'UTF-8');
    $fragment = strpos($url, '#');
    if ($fragment !== false) $url = substr($url, 0, $fragment);
    return $url . ((strpos($url, '?') === false) ? '?' : '&') . 'rss=true';
}

// The channel elements every feed carries after its description: the
// atom self link to $self_url and, when an item has a date ($newest, a
// timestamp), lastBuildDate. Pure.
function pg_feed_channel_extra_xml($self_url, $newest)
{
    $xml = '<atom:link href="' . h((string)$self_url) . '" rel="self" type="application/rss+xml"/>';
    if ((int)$newest > 0) {
        $xml .= "\n        " . '<lastBuildDate>' . gmdate('D, d M Y H:i:s', (int)$newest) . ' +0000</lastBuildDate>';
    }
    return $xml;
}

// The title and description of a classic page's feed channel, escaped once:
// the page's browser title, else its name; its browser description, else
// the title, as the designed feeds name theirs (pg_sw_form_feed_parts()).
// Pure.
function pg_feed_channel_names($page_title, $page_meta_description, $page_name)
{
    $title = trim((string)$page_title);
    if ($title === '') $title = trim((string)$page_name);
    $description = trim((string)$page_meta_description);
    if ($description === '') $description = $title;
    return array('title' => h($title), 'description' => h($description));
}

// The <link rel="alternate"> tags of a page's feeds: $feeds as
// get_page_content.php gathers them (sort, output_title and output_url, both
// escaped), ordered by sort then title, each address once (two regions
// showing one widget page announce one feed). '' for none. Pure.
function pg_feed_alternate_links_html($feeds)
{
    $feeds = array_values(array_filter((array)$feeds, 'is_array'));
    sort($feeds);
    $html = '';
    $seen = array();
    foreach ($feeds as $feed) {
        $url = (string)$feed['output_url'];
        if (isset($seen[$url])) continue;
        $seen[$url] = true;
        $html .= '
        <link rel="alternate" type="application/rss+xml" title="' . $feed['output_title'] . '" href="' . $url . '" />' . "\n";
    }
    return $html;
}

// A feed document as XML 1.0 can carry it: a byte that is not UTF-8 becomes
// U+FFFD, and the control bytes below 0x20 but tab and line breaks, and
// U+FFFE and U+FFFF, are left out. A record text pasted from a word
// processor can hold a vertical tab or a form feed, and a reader drops the
// whole feed for one such byte. Pure.
function pg_feed_xml_clean($xml)
{
    $xml = (string)$xml;
    if (!preg_match('//u', $xml)) {
        $xml = htmlspecialchars_decode(htmlspecialchars($xml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);
    }
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $xml);
    return ($clean === null) ? $xml : $clean;
}

// The validator of a feed's answer: a strong ETag over the bytes written.
// Pure.
function pg_feed_etag($content)
{
    return '"' . md5((string)$content) . '"';
}

// Whether the Structured data switch is on (the STRUTURED_DATA constant,
// on when not defined): a feed's self link, build date, validators and item
// authors are written under it.
function pg_feed_structured_data_on()
{
    return !defined('STRUTURED_DATA') || STRUTURED_DATA == true;
}

// The author of the feed item of submitted form $form_id, under the
// Structured data switch: the name its BlogPosting JSON-LD gives
// (pg_submitted_form_author_name()); '' for a teaser or when the form names
// the site.
function pg_feed_item_author($form_id, $teaser)
{
    if ($teaser || (int)$form_id <= 0 || !pg_feed_structured_data_on() || !function_exists('pg_submitted_form_author_name')) {
        return '';
    }
    return (string)pg_submitted_form_author_name((int)$form_id);
}

// The <dc:creator> of a classic list feed's item (pg_feed_item_author()).
function pg_feed_item_creator($form_id, $teaser)
{
    return pg_sw_feed_creator_xml(pg_feed_item_author($form_id, $teaser));
}

// Sends a feed's validators and answers 304 when the reader's match: an
// ETag over the bytes written and, when an item has a date ($newest),
// Last-Modified. Only for a GET or HEAD answered 200 to a visitor who is
// not signed in: a signed-in reader's feed may hold what a viewer filter
// lets only them see. Returns the body to send ('' for a 304).
function pg_feed_conditional_answer($content, $newest)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';
    if ((defined('USER_LOGGED_IN') && USER_LOGGED_IN) || headers_sent()
        || ($method !== 'GET' && $method !== 'HEAD') || (int)http_response_code() !== 200) {
        return $content;
    }
    $etag = pg_feed_etag($content);
    header('ETag: ' . $etag);
    if ((int)$newest > 0) {
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int)$newest) . ' GMT');
    }
    // The reader may keep the answer but asks again each time (the session's
    // no-store would forbid keeping it); a shared cache keeps none, as the
    // answer may carry the session's cookie.
    header('Cache-Control: private, no-cache');
    header_remove('Pragma');
    header_remove('Expires');
    if (pg_feed_not_modified(
        isset($_SERVER['HTTP_IF_NONE_MATCH']) ? $_SERVER['HTTP_IF_NONE_MATCH'] : '',
        isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? $_SERVER['HTTP_IF_MODIFIED_SINCE'] : '',
        $etag,
        $newest
    )) {
        http_response_code(304);
        header_remove('Content-Type');
        return '';
    }
    return $content;
}

// Whether a reader that sent back the feed's validators gets 304: only by
// If-None-Match (a listed tag, weak or not, or *). If-Modified-Since
// ($if_modified_since, against $last_modified) never does: the newest
// item's date stays where it was when an item is edited or removed, or a
// record is published under an older date, so a reader that sends only the
// date would keep the old feed. A server that compresses the
// answer adds its coding to the tag it sends (Apache: "-gzip", "-br"), and
// the reader sends that tag back: it matches as the bare tag. Pure.
function pg_feed_not_modified($if_none_match, $if_modified_since, $etag, $last_modified)
{
    $if_none_match = trim((string)$if_none_match);
    if ($if_none_match !== '') {
        if ($if_none_match === '*') return true;
        foreach (explode(',', $if_none_match) as $tag) {
            $tag = trim($tag);
            if (strncmp($tag, 'W/', 2) === 0) $tag = substr($tag, 2);
            if ($tag !== '' && ($tag === (string)$etag || preg_replace('/-(?:gzip|br|deflate)"$/', '"', $tag) === (string)$etag)) return true;
        }
    }
    return false;
}

// The channel and the items of a form widget page's feed: the newest fifty
// complete records of the form, the widget's own filters applied, each
// with the fields whose RSS element is title, description, media or category.
// An item links to the widget's detail page (?r=) when it has one, and to the
// page itself for a record page; the channel describes the host page.
// An item whose page is not public is a teaser (pg_sw_feed_item_xml()).
// Same return shape as _pg_build_catalog_listing_rss_parts(), with self: the
// feed's own address when the channel link is another page's ('' otherwise).
function pg_sw_form_feed_parts($page_id, $page_name, $page_title, $page_meta_description, $feed)
{
    $pick             = pg_sw_form_feed_pick($page_id, $page_name, $feed);
    $cfg              = $pick['cfg'];
    $form_page_id     = $pick['form_page_id'];
    $base_path        = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $site             = URL_SCHEME . HOSTNAME_SETTING;
    $detail_page_name = $pick['detail_page_name'];
    $detail_pretty    = $pick['detail_pretty'];
    $filter_clause    = $pick['filter_clause'];
    $filter_where     = $filter_clause['where'];
    $filter_join      = $filter_clause['join'];
    $records          = $pick['records'];
    // Items that open a page a signed-out visitor may not read are teasers,
    // whoever asks: no description and no media.
    $teaser = pg_sw_feed_teaser_access(pg_sw_feed_page_access($pick['detail_page_id']));
    // The page cache keeps no such feed, nor one whose filters (the detail
    // page's among them) compare a field with the viewer.
    if ($teaser) pg_page_cache_personal('teaser');
    if (pg_sw_filters_compare_viewer($pick['filters'])) pg_page_cache_personal('viewer');

    // The category and media fields, read once; title and description per
    // record through pg_sw_submitted_form_rss_text().
    $category_fields   = pg_form_list_view_rss_fields(db_items("SELECT id, rss_field, office_use_only FROM form_fields WHERE page_id = '" . $form_page_id . "' AND rss_field = 'category' ORDER BY sort_order ASC"), 'category');
    $category_field_id = (int)($category_fields[0]['id'] ?? 0);
    $media_field_ids   = pg_sw_feed_media_field_ids($form_page_id);
    $media_rss         = pg_feed_structured_data_on();
    $content_field_id  = pg_feed_content_field_id($form_page_id);

    // The name each record was first on the site under, for its guid.
    $first_names = $detail_pretty ? pg_record_first_address_names(array_column((array)$records, 'id')) : array();
    $item_name   = trim((string)$page_title) !== '' ? (string)$page_title : (string)$page_name;

    // The numbers the list itself writes with the marks of the page's language.
    $figures = pg_sw_feed_figure_tokens(isset($feed['widget']['id']) ? $feed['widget']['id'] : 0);

    $items = '';
    foreach ((array)$records as $record) {
        $form_id = (int)$record['id'];
        $text    = pg_sw_submitted_form_rss_text($form_id, $figures);
        $permalink = ($detail_page_name !== '')
            ? $site . pg_sw_record_url($detail_page_name, $record['reference_code'], $record['address_name'], $detail_pretty, $base_path)
            : '';
        $link    = ($permalink !== '') ? $permalink : $site . $base_path . encode_url_path($page_name);
        $first   = ($permalink !== '' && isset($first_names[$form_id]))
            ? $site . pg_sw_record_url($detail_page_name, $record['reference_code'], $first_names[$form_id], true, $base_path)
            : $permalink;
        $guid    = pg_sw_feed_guid_xml($first, $link, $record['reference_code']);

        $categories = '';
        if ($category_field_id > 0) {
            $values = db_items("SELECT data FROM form_data WHERE form_id = '" . $form_id . "' AND form_field_id = '" . $category_field_id . "' ORDER BY id ASC");
            $categories = pg_sw_feed_category_xml($form_page_id, $category_field_id, array_column((array)$values, 'data'));
        }

        // Every media field's picture; a teaser carries none.
        $enclosure = ($media_field_ids && !$teaser)
            ? pg_sw_feed_pictures_xml(pg_sw_feed_record_pictures($form_id, $media_field_ids, $site), $media_rss)
            : '';

        $items .= pg_sw_feed_item_xml(array(
            'title'       => $text['title'],
            'page_title'  => $item_name,
            'link'        => $link,
            'guid'        => $guid,
            'description' => $text['description'],
            'pubDate'     => date('r', (int)$record['feed_timestamp']),
            'categories'  => $categories,
            'enclosure'   => $enclosure,
            'creator'     => pg_feed_item_author($form_id, $teaser),
            'content'     => pg_feed_item_content_xml($form_id, $content_field_id, $teaser, $site),
        ), $teaser);
    }

    // A record page's feed is named after the page that lists its records
    // (pg_sw_form_feed_list_channel()); its items stay its own.
    $self = '';
    if ($feed['type'] === 'form_item_view' && ($list = pg_sw_form_feed_list_channel($page_id))) {
        // The feed's own address stays the record page's.
        $self                  = pg_feed_self_url($site . $base_path . encode_url_path($page_name));
        $page_name             = $list['page_name'];
        $page_title            = $list['page_title'];
        $page_meta_description = $list['page_meta_description'];
    }
    // A further list's feed (?list=) is named after its list.
    if ($feed['type'] !== 'form_item_view' && isset($feed['channel_title']) && trim((string)$feed['channel_title']) !== '') {
        $page_title = $feed['channel_title'];
    }
    $channel_title = trim((string)$page_title) !== '' ? trim((string)$page_title) : $page_name;
    $channel_desc  = trim((string)$page_meta_description) !== '' ? trim((string)$page_meta_description) : $channel_title;
    $channel_link  = $site . $base_path . encode_url_path($page_name);

    // A feed for one value of the address (an author, a tag) is that
    // value's channel. It is named after the value only when it found
    // records and every value was compared with "is equal to", as on the
    // page.
    $filter_params = !empty($filter_clause['params']) ? $filter_clause['params'] : array();
    if ($filter_params && $records) {
        // Named only after text one of the records holds byte for byte.
        if (!$filter_clause['inexact'] && ($filter_clause['exact'] === '' || !db_value(
            "SELECT 1 FROM forms
             $filter_join
             WHERE forms.page_id = '" . $form_page_id . "'
               AND forms.complete = 1
               $filter_where
               {$filter_clause['exact']}
             LIMIT 1"
        ))) {
            $filter_clause['inexact'] = true;
        }
        $filter_value = pg_sw_url_filter_value($filter_clause, count($records));
        if ($filter_value !== '') $channel_title = pg_sw_filter_title(pg_sw_list_filter_title($cfg), $filter_value);
        $channel_link .= '?' . h(pg_sw_url_filter_query(array('params' => $filter_params), false));
    }

    return array(
        'title'       => h($channel_title),
        'link'        => $channel_link,
        'description' => h($channel_desc),
        'items'       => $items,
        'self'        => $self,
    );
}

// The list page a record page's feed is named after, under the Structured
// data switch: pg_record_list_page() picks it; its page_name, page_title,
// page_meta_description and query: what the address of the list page's
// feed of these records adds before rss=true ('' or list=<widget id>,
// pg_sw_record_list_feed_query()). null without one, or when that page
// feeds no list of these records: the record page names its feed itself.
function pg_sw_form_feed_list_channel($record_page_id)
{
    if (!pg_feed_structured_data_on() || !function_exists('pg_record_list_page')) return null;
    $list = pg_record_list_page((int)$record_page_id);
    if (!is_array($list) || (string)$list['page_name'] === '') return null;
    $page = db_item("SELECT page_id, page_title, page_meta_description FROM page WHERE page_name = '" . escape($list['page_name']) . "' LIMIT 1");
    $list_page_id = is_array($page) ? (int)$page['page_id'] : 0;
    $first = ($list_page_id > 0) ? pg_sw_page_form_feed_widget($list_page_id) : null;
    $query = pg_sw_record_list_feed_query(
        pg_sw_page_widgets($list_page_id),
        pg_sw_page_list_feeds($list_page_id),
        ($first && $first['type'] === 'form_list_view') ? (int)$first['widget']['id'] : 0,
        (int)$record_page_id
    );
    if ($query === null) return null;
    return array(
        'page_name'             => (string)$list['page_name'],
        'page_title'            => is_array($page) ? (string)$page['page_title'] : '',
        'page_meta_description' => is_array($page) ? (string)$page['page_meta_description'] : '',
        'query'                 => $query,
    );
}

// Which feed of a list page carries the records of record page
// $record_page_id: $widgets are the list page's widgets
// (pg_sw_page_widgets()), $feeds its list feeds (pg_sw_page_list_feeds()),
// $first the widget id its ?rss=true answers from (0 when that is no form
// list). '' when ?rss=true answers it (a classic list page, which carries
// no list widget linking here, too); 'list=<widget id>' for the first fed
// list linking here that is not the page's first; null when list widgets
// link here but none is fed (not public, no RSS field). Pure.
function pg_sw_record_list_feed_query($widgets, $feeds, $first, $record_page_id)
{
    $form_types = array('form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');
    $links_here = function ($cfg) use ($form_types, $record_page_id) {
        return is_array($cfg) && isset($cfg['regionType']) && in_array($cfg['regionType'], $form_types, true)
            && (int)(isset($cfg['detail_page_id']) ? $cfg['detail_page_id'] : 0) === (int)$record_page_id;
    };
    $linked = false;
    foreach ((array)$widgets as $w) {
        if (isset($w['cfg']) && $links_here($w['cfg'])) { $linked = true; break; }
    }
    if (!$linked) return '';
    foreach ((array)$feeds as $feed) {
        if (!isset($feed['kind']) || $feed['kind'] !== 'form' || !isset($feed['feed']['widget']['cfg'])) continue;
        if (!$links_here($feed['feed']['widget']['cfg'])) continue;
        return ((int)$feed['id'] === (int)$first) ? '' : 'list=' . (int)$feed['id'];
    }
    return null;
}

// The query parameter a list pages under: its own `page_param` setting, a
// name pg_sw_url_param_name() accepts (so never one the software reads
// itself), else page_number, the name every list shared before and the one
// running sites' addresses carry. Two lists with names of their own on one
// page turn their pages apart.
function pg_sw_list_page_param($cfg)
{
    $name = (is_array($cfg) && isset($cfg['page_param'])) ? pg_sw_url_param_name($cfg['page_param']) : '';
    return ($name !== '') ? $name : 'page_number';
}

// How many of the matched records a list skips before its first row
// (`offset`, 0 to 100000): a box shows the newest record, the list beside it
// starts at the second.
function pg_sw_list_offset($cfg)
{
    $n = (is_array($cfg) && isset($cfg['offset']) && is_scalar($cfg['offset'])) ? (int)$cfg['offset'] : 0;
    return max(0, min(100000, $n));
}

// The page a list shows: the address value $requested as a whole number,
// clamped to 1 .. $pages (a page past the last one is the last); 1 without
// a usable value or without pages.
function pg_sw_list_current_page($requested, $pages)
{
    $n = is_scalar($requested) ? (int)$requested : 1;
    return max(1, min(max(1, (int)$pages), $n));
}

// The paging tokens and flags of a list showing page $current of $pages
// under $page_param. Tokens, escaped once: ^^__page_number^^ (the page
// shown), ^^__page_count^^, ^^__prev_page_url^^ and ^^__next_page_url^^
// ('' on the first and the last page; the links keep every other query
// parameter, as the pagination's do). Flags: has_prev_page,
// has_next_page, has_more_pages (more than one page). $fragment: the
// anchor the links land on (the comments widget's #software_comments), as
// pg_sw_pagination_html() takes it.
function pg_sw_list_paging($page_param, $current, $pages, $fragment = '')
{
    $current = (int)$current;
    $pages   = (int)$pages;
    $url = function ($n) use ($page_param, $fragment) {
        return h('?' . _pg_sw_build_query($page_param, $n)) . (($fragment !== '') ? '#' . h($fragment) : '');
    };
    $prev = ($current > 1);
    $next = ($current < $pages);
    return array(
        'tokens' => array(
            '__page_number'   => (string)$current,
            '__page_count'    => (string)$pages,
            '__prev_page_url' => $prev ? $url($current - 1) : '',
            '__next_page_url' => $next ? $url($current + 1) : '',
        ),
        'flags' => array(
            'has_prev_page'  => $prev,
            'has_next_page'  => $next,
            'has_more_pages' => ($pages > 1),
        ),
    );
}

// Bootstrap pagination for a widget list: previous / next, a window of two
// pages around the current one, the first and the last. '' for a single page.
// Links keep every other query parameter (search text, filters).
function pg_sw_pagination_html($page_param, $current_page, $total_pages, $fragment = '')
{
    $current_page = (int)$current_page;
    $total_pages  = (int)$total_pages;
    if ($total_pages <= 1) return '';

    // $fragment: the anchor every link lands on (the comments widget's
    // #software_comments); without one the links are as they always were.
    $link = function ($n, $label, $aria = '') use ($page_param, $fragment) {
        return '<li class="page-item"><a class="page-link" href="?' . h(_pg_sw_build_query($page_param, $n)) . (($fragment !== '') ? '#' . h($fragment) : '') . '"'
             . ($aria !== '' ? ' aria-label="' . h($aria) . '"' : '') . '>' . $label . '</a></li>';
    };
    $html = '<nav class="pg-sw-pagination" aria-label="' . h(lang('Page navigation')) . '"><ul class="pagination pagination-sm justify-content-center mt-3 mb-0">';
    $html .= ($current_page > 1)
        ? $link($current_page - 1, '&laquo;', lang('Previous'))
        : '<li class="page-item disabled"><span class="page-link">&laquo;</span></li>';
    $window = 2;
    $from = max(1, $current_page - $window);
    $to   = min($total_pages, $current_page + $window);
    if ($from > 1) {
        $html .= $link(1, '1');
        if ($from > 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }
    for ($i = $from; $i <= $to; $i++) {
        $html .= ($i === $current_page)
            ? '<li class="page-item active" aria-current="page"><span class="page-link">' . $i . '</span></li>'
            : $link($i, (string)$i);
    }
    if ($to < $total_pages) {
        if ($to < $total_pages - 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        $html .= $link($total_pages, (string)$total_pages);
    }
    $html .= ($current_page < $total_pages)
        ? $link($current_page + 1, '&raquo;', lang('Next'))
        : '<li class="page-item disabled"><span class="page-link">&raquo;</span></li>';
    return $html . '</ul></nav>';
}

// Visibility bindings for a renderer that learns its flags only after it has
// drawn the tree. Every node carrying _bindings.eo_visible_if is wrapped
// between two numbered comments; _pg_sw_resolve_visibility() then keeps or
// cuts each span. (_eo_apply_visibility_bindings() drops the node from the
// tree instead, which needs the flags before the render.) With $only, a
// flag not in that list is left unmarked, so its node is always drawn.
// A flag naming a value of the list row it stands in ($row) is the row's
// (pg_sw_list_flag_alias()), never marked.
function _pg_sw_mark_visibility(&$tree, $only = null, $row = array())
{
    static $seq = 0;
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    if (pg_sw_list_is_sourced($tree)) $row += pg_sw_list_row_flags($tree['props']['source']);
    $out = array();
    foreach ($tree['children'] as $child) {
        if (!is_array($child)) { $out[] = $child; continue; }
        _pg_sw_mark_visibility($child, $only, $row);
        $flag = isset($child['props']['_bindings']['eo_visible_if'])
            ? preg_replace('/[^a-z0-9_]/', '', (string)$child['props']['_bindings']['eo_visible_if']) : '';
        if ($flag === '' || isset($row[$flag]) || (is_array($only) && !in_array($flag, $only, true))) { $out[] = $child; continue; }
        $n = ++$seq;
        $out[] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!--pg-vis:' . $flag . ':' . $n . '-->'), 'children' => array());
        $out[] = $child;
        $out[] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!--/pg-vis:' . $n . '-->'), 'children' => array());
    }
    $tree['children'] = $out;
}

// Keep only the branches of $node that lead to a messages content node.
// Returns whether $node is or holds one.
function _pg_sw_prune_to_messages(&$node)
{
    if (!is_array($node)) return false;
    if (isset($node['type'], $node['props']['contentType'])
        && $node['type'] === 'content' && $node['props']['contentType'] === 'messages') {
        return true;
    }
    if (empty($node['children']) || !is_array($node['children'])) return false;
    $keep = array();
    foreach ($node['children'] as $child) {
        if (_pg_sw_prune_to_messages($child)) $keep[] = $child;
    }
    $node['children'] = $keep;
    return (bool)$keep;
}

// The widget drawn as its message area alone, carrying $message_html (already
// escaped; it may hold a link). For the states where the rest of the design
// has nothing to show - a signed-out account page, an order that cannot be
// shown, an empty cart: the designer's container and message block stay, the
// alert comes through them, and no empty labels or dead buttons are left.
// $extra_html (already safe) follows the message area - the empty cart's
// quick add box.
//
// A background or e-mail render (pg_sw_messages_held_back()) draws the alert
// in place instead: its Messages node prints nothing, and a message written
// to the session would wait for the next page the admin opens, one more for
// every Preview and publish.
function _pg_sw_render_message_only($tree, $form_name, $message_html, $kind = 'notice', $extra_html = '')
{
    if (!is_array($tree)) return '';
    _pg_inject_messages_node($tree, $form_name);
    _pg_sw_prune_to_messages($tree);
    if ($extra_html !== '') {
        _pg_inject_html_after_messages($tree, $extra_html);
    }
    if ($message_html !== '') {
        if (pg_sw_messages_held_back()) {
            // Inserted right after the Messages node, so above $extra_html.
            _pg_inject_html_after_messages($tree, pg_sw_message_alert_html($message_html, $kind));
        } elseif (class_exists('liveform')) {
            $lf = new liveform($form_name);
            if ($kind === 'warning') $lf->add_warning($message_html);
            else $lf->add_notice($message_html);
        }
    }
    return trim(_render_tree_node($tree, 0, 0));
}

/**
 * Whether this render leaves the session's pending messages alone: the
 * editor's Preview and the SEO pass (pg_seo_rendering()) and an e-mail page
 * (render context 'email'). Those messages belong to the page the visitor
 * or the admin opens next.
 *
 * @return bool
 */
function pg_sw_messages_held_back()
{
    if (function_exists('pg_seo_rendering') && pg_seo_rendering()) return true;
    $ctx = pg_sw_render_context();
    return !empty($ctx['email']);
}

/**
 * One alert written the way the Messages node writes a session notice or
 * warning (liveform::output_errors() markup), for a message drawn in place.
 *
 * @param string $message_html Already safe; it may hold a link
 * @param string $kind         'warning' or 'notice'
 * @return string
 */
function pg_sw_message_alert_html($message_html, $kind = 'notice')
{
    $warning = ($kind === 'warning');
    return '<div class="' . ($warning ? 'software_warning alert alert-warning' : 'software_notice alert alert-success') . ' show" role="alert">'
        . '<p class="' . ($warning ? 'warning' : 'notice') . '">' . $message_html . '</p>'
        . '</div>';
}

// Keeps or cuts each span _pg_sw_mark_visibility() marked. Spans nest (a
// record's part holds the button only its editors see), so a span that is
// kept has the spans inside it resolved in turn.
function _pg_sw_resolve_visibility($html, $flags)
{
    if (!is_string($html) || strpos($html, '<!--pg-vis:') === false) return $html;
    return preg_replace_callback('/<!--pg-vis:([a-z0-9_]+):(\d+)-->(.*?)<!--\/pg-vis:\2-->/s', function ($m) use ($flags) {
        return !empty($flags[$m[1]]) ? _pg_sw_resolve_visibility($m[3], $flags) : '';
    }, $html);
}

// Fill ^^token^^ slots from an already-escaped map in one pass. strtr() never
// rescans what it wrote, so a value that itself reads "^^x^^" stays literal.
// A template with a format after a token (^^x^^%%upper%%) goes through the
// typed pass, which never rescans either and reads the format; $typed names
// the keys that hold a date (key => array('type', 'data')) for a date
// format. A template without one fills through strtr() as it always did.
function _pg_sw_fill_tokens($html, $values, $typed = array())
{
    if (!is_string($html) || $html === '' || !$values) return $html;
    if (strpos($html, '^^%%') !== false) return pg_sw_fill_typed($html, $values, $typed);
    $map = array();
    foreach ($values as $k => $v) $map['^^' . $k . '^^'] = (string)$v;
    return strtr($html, $map);
}

// The address the visitor is on, without its query string — the target of
// the widget's own GET forms and navigation links.
function _pg_sw_current_path()
{
    return (string)strtok((string)get_request_uri(), '?');
}

// Whether a request's address is one to send the visitor back to: a page
// opened with GET (or HEAD). A posted form's answer is not, nor is a script
// of the software (/pinegrap/reserve_calendar_event.php), whose error screen
// draws the site's design too; index.php serves pages (/index.php?page=…).
// Pure.
function pg_sw_page_address_kept($method, $address)
{
    if (!in_array(strtoupper((string)$method), array('GET', 'HEAD'), true)) return false;
    $path = (string)strtok((string)$address, '?');
    if ($path === '') return false;
    if (!preg_match('#([^/]*\.php)(?:/|$)#i', $path, $script)) return true;
    return strtolower($script[1]) === 'index.php';
}

// Keeps the address of the calendar the visitor looks at, where the event
// page's "Back to Calendar" leads (the calendar widget and the classic
// calendar view page). A copy from the page cache does not write the address,
// so the page is drawn at every visit unless $kept says that its event page
// reads it from the browser (pg_page_cache_calendar_kept()). Returns the
// script that keeps it there.
function pg_sw_keep_calendar_address($kept = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');
    if (!$kept && function_exists('pg_page_cache_personal')) pg_page_cache_personal('calendar');
    $address = (string)get_request_uri();
    if (pg_sw_page_address_kept(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '', $address)) {
        $_SESSION['software']['last_calendar_view_url'] = $address;
        return pg_calendar_back_script();
    }
    return '';
}

// The visitor's query parameters. On a pretty address (/widget-takvim) the
// router puts the page's name into $_GET['page'] itself; carrying it into our
// own links and forms would only repeat the path. On /index.php?page=… and
// on the site's root (/?page=…, which the router hands on as it came) it is
// the address and stays. cart_added is the one-off notice of an add to
// cart that came back to the page (pg_sw_cart_toast_script()): a page,
// sort or filter link carrying it would show the notice again on the next
// page with nothing added.
function _pg_sw_query_params()
{
    $params = is_array($_GET) ? $_GET : array();
    unset($params['cart_added']);
    $path   = _pg_sw_current_path();
    $root   = defined('OUTPUT_PATH') ? (string)OUTPUT_PATH : '/';
    if (isset($params['page']) && !preg_match('/\.php$/i', $path) && $path !== $root && $path !== '/') unset($params['page']);
    return $params;
}

// Hidden inputs that carry the current query string through a GET form,
// except the keys the form sets itself. Without them a search submitted from
// a page reached as /page?lang=en would drop lang.
function _pg_sw_hidden_query_inputs($skip)
{
    $html = '';
    foreach (_pg_sw_query_params() as $name => $value) {
        if (in_array((string)$name, $skip, true) || !is_scalar($value)) continue;
        $html .= '<input type="hidden" name="' . h($name) . '" value="' . h((string)$value) . '">';
    }
    return $html;
}

// The search box a list widget prints above its items (form list, catalog
// listing). The text box and the icon-only buttons carry accessible names:
// a placeholder is no label. Hidden inputs replay the visitor's other query
// parameters, without the router's page name on a pretty address.
function _pg_sw_search_box_html($query_param, $search_query, $search_label, $width_cls, $page_param)
{
    $skip = array((string)$query_param, (string)$page_param);
    $clear_params = _pg_sw_query_params();
    foreach ($skip as $key) unset($clear_params[$key]);

    return
        '<form method="get" class="pg-sw-search mb-3" role="search">' .
            _pg_sw_hidden_query_inputs($skip) .
            '<div class="input-group input-group-sm ' . h($width_cls) . '">' .
                '<input type="text" class="form-control" name="' . h($query_param) . '" ' .
                       'value="' . h($search_query) . '" placeholder="' . h($search_label) . '" ' .
                       'aria-label="' . h($search_label) . '" maxlength="100">' .
                '<button type="submit" class="btn btn-outline-secondary" aria-label="' . h(lang('Search')) . '">' .
                    '<span class="bi bi-search" aria-hidden="true"></span></button>' .
                ((string)$search_query !== ''
                    ? '<a class="btn btn-outline-secondary" href="?' . h(http_build_query($clear_params)) . '" ' .
                          'aria-label="' . h(lang('Clear search')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></a>'
                    : '') .
            '</div>' .
        '</form>';
}

// The designer's search form, bound rather than hand-wired:
//   form   _bindings.action = 'search_form'   → GET to this page (+ carried params)
//   input  _bindings.value  = 'search_query'  → name=<param>, the current text
//   button _bindings.action = 'submit_search' → a submit button
// $ctx: action_url, hidden_html, param, query.
function _pg_sw_apply_search_form_bindings(&$node, $ctx)
{
    if (!is_array($node)) return;
    $b    = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $type = isset($node['type']) ? $node['type'] : '';
    $tag  = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';

    $set_attrs = function (&$n, $managed, $add) {
        $kept = array();
        foreach ((isset($n['props']['_attrs']) && is_array($n['props']['_attrs'])) ? $n['props']['_attrs'] : array() as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) $kept[] = $a;
        }
        foreach ($add as $name => $value) $kept[] = array('name' => $name, 'value' => $value);
        $n['props']['_attrs'] = $kept;
    };

    if ($type === 'semantic' && $tag === 'form' && isset($b['action']) && $b['action'] === 'search_form') {
        $set_attrs($node, array('action' => 1, 'method' => 1, 'role' => 1),
            array('action' => $ctx['action_url'], 'method' => 'get', 'role' => 'search'));
        if ($ctx['hidden_html'] !== '') {
            if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
            array_unshift($node['children'], array('type' => 'content',
                'props' => array('contentType' => 'custom_html', 'html' => $ctx['hidden_html']), 'children' => array()));
        }
    }
    if ($type === 'semantic' && $tag === 'input' && isset($b['value']) && $b['value'] === 'search_query') {
        $set_attrs($node, array('type' => 1, 'name' => 1, 'value' => 1, 'maxlength' => 1),
            array('type' => 'search', 'name' => $ctx['param'], 'value' => $ctx['query'], 'maxlength' => '100'));
    }
    if (isset($b['action']) && $b['action'] === 'submit_search') {
        if ($type === 'component') {
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'submit';
        } elseif ($type === 'semantic' && $tag === 'button') {
            $set_attrs($node, array('type' => 1), array('type' => 'submit'));
        }
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) _pg_sw_apply_search_form_bindings($child, $ctx);
        unset($child);
    }
}

// The readable text of a layout tree: what a visitor sees on a page built in
// the visual editor, for the site search. Class names, bindings and other
// props are not text and are left out.
function _pg_sw_tree_text($node)
{
    if (!is_array($node)) return '';
    $type = isset($node['type']) ? $node['type'] : '';
    if ($type === 'region' || $type === 'shared_ref') return '';
    $p   = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $out = '';
    foreach (array('text', 'html', 'alt') as $k) {
        if (isset($p[$k]) && is_string($p[$k]) && $p[$k] !== '') {
            $out .= ' ' . html_entity_decode(strip_tags($p[$k]), ENT_QUOTES, 'UTF-8');
        }
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $c) $out .= _pg_sw_tree_text($c);
    }
    return $out;
}

// About $length characters of $text around the first match of $query, with
// an ellipsis where it was cut — the excerpt of a page that has no meta
// description.
function _pg_sw_snippet($text, $query, $length = 180)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if ($text === '') return '';
    $pos = mb_stripos($text, (string)$query);
    if ($pos === false) $pos = 0;
    $start = max(0, $pos - (int)($length / 3));
    // Start on a word, not in the middle of one.
    if ($start > 0) {
        $space = mb_strpos($text, ' ', $start);
        if ($space !== false && $space < $pos) $start = $space + 1;
    }
    $snip  = mb_substr($text, $start, $length);
    return ($start > 0 ? '… ' : '') . trim($snip) . (($start + $length) < mb_strlen($text) ? ' …' : '');
}

// ============================================================================
// Search sections
// ============================================================================
//
// A part of a page the visual editor marked as a search section
// (props.searchSection, Search and SERP in the options): the site search
// points a matching result at it, the visitor lands on it with the words
// marked (assets/js/pg_search_highlight.js), and the page's structured data
// names it with its anchor (pg_search_sections_jsonld()). The element's id is
// the anchor; the editor makes one when the switch goes on.

// The first heading inside a node, as text: a heading content node, or an
// h1-h6 element. '' when there is none.
function _pg_search_first_heading($node, $depth = 0)
{
    if (!is_array($node) || $depth > 80) return '';
    $type = isset($node['type']) ? $node['type'] : '';
    if ($type === 'region' || $type === 'shared_ref') return '';
    $p = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    if ($type === 'content' && isset($p['contentType']) && $p['contentType'] === 'heading') {
        return trim(preg_replace('/\s+/u', ' ', _pg_sw_tree_text($node)));
    }
    if ($type === 'semantic' && isset($p['tag']) && preg_match('/^h[1-6]$/i', (string)$p['tag'])) {
        return trim(preg_replace('/\s+/u', ' ', _pg_sw_tree_text($node)));
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $c) {
            $h = _pg_search_first_heading($c, $depth + 1);
            if ($h !== '') return $h;
        }
    }
    return '';
}

// The search sections of a page's layout tree, in page order. Each:
// ['id', 'title' (props.searchTitle, else the first heading inside, else ''),
// 'keywords' (props.searchKeywords split on commas), 'text' (what a visitor
// reads in it)]. A section without an id has no anchor and is left out; one
// inside a shared component or a widget belongs to that, not to the page.
function pg_search_sections($tree)
{
    $out = array();
    $walk = function ($node, $depth) use (&$walk, &$out) {
        if (!is_array($node) || $depth > 80) return;
        $type = isset($node['type']) ? $node['type'] : '';
        if ($type === 'region' || $type === 'shared_ref') return;
        $p = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $id = isset($p['id']) ? trim((string)$p['id']) : '';
        if (!empty($p['searchSection']) && $id !== '') {
            $title = isset($p['searchTitle']) ? trim(strip_tags((string)$p['searchTitle'])) : '';
            if ($title === '') $title = _pg_search_first_heading($node);
            $keywords = array();
            foreach (explode(',', isset($p['searchKeywords']) ? (string)$p['searchKeywords'] : '') as $k) {
                $k = trim(strip_tags($k));
                if ($k !== '') $keywords[] = $k;
            }
            $out[] = array(
                'id'       => $id,
                'title'    => $title,
                'keywords' => $keywords,
                'text'     => trim(preg_replace('/\s+/u', ' ', _pg_sw_tree_text($node))),
            );
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $c) $walk($c, $depth + 1);
        }
    };
    $walk($tree, 0);
    return $out;
}

// The topics given to the search sections of a layout tree, as one text: they
// are words of the page for the site search, as its promoted keywords are,
// though nothing on the page shows them.
function pg_search_section_topics($tree)
{
    $topics = array();
    foreach (pg_search_sections($tree) as $s) {
        foreach ($s['keywords'] as $k) $topics[] = $k;
    }
    return implode(', ', array_unique($topics));
}

// Lower case for matching, with the Turkish i's made one letter: "İade" is
// lowered to an i with a combining dot, which "iade" would not find, and a
// visitor types ı and i alike.
function _pg_search_fold($text)
{
    return str_replace(array("\u{0307}", "\u{0131}"), array('', 'i'), mb_strtolower((string)$text, 'UTF-8'));
}

// The section that answers a search, or null. The whole phrase counts most -
// in the title, then in the text - and a topic that is the phrase itself;
// for a search of several words each word found adds a little, so "kargo
// süresi" still reaches the shipping part.
function pg_search_section_match($sections, $query)
{
    $needle = _pg_search_fold(trim(str_replace(array('"', '+'), ' ', (string)$query)));
    $needle = trim(preg_replace('/\s+/u', ' ', $needle));
    if ($needle === '' || !$sections) return null;
    $words = array();
    foreach (explode(' ', $needle) as $w) {
        if (mb_strlen($w) >= 2) $words[] = $w;
    }

    $best = null;
    $best_score = 0;
    foreach ($sections as $s) {
        $title = _pg_search_fold($s['title']);
        $text  = _pg_search_fold($s['text']);
        $score = 8 * mb_substr_count($title, $needle) + 4 * mb_substr_count($text, $needle);
        foreach ($s['keywords'] as $k) {
            $k = _pg_search_fold($k);
            if ($k === $needle) {
                $score += 10;
            } elseif (mb_strpos($k, $needle) !== false) {
                $score += 3;
            } elseif (count($words) > 1 && mb_strpos($needle, $k) !== false) {
                $score += 2;
            }
        }
        if (count($words) > 1) {
            foreach ($words as $w) $score += min(3, mb_substr_count($title . ' ' . $text, $w));
        }
        if ($score > $best_score) {
            $best = $s;
            $best_score = $score;
        }
    }
    return $best;
}

// Point the page results of a search at the section that answers it: the
// link carries the search (?highlight=) for the marking and the section's
// anchor, the excerpt comes from the section, and 'section' names it
// (^^__result_section^^). Rows of pages without a matching section are left
// as they are. One query for every page of the list.
function _pg_sw_search_attach_sections($rows, $query)
{
    if (!$rows || !function_exists('pg_multi_page_design_ready') || !pg_multi_page_design_ready()) return $rows;
    $names = array();
    foreach ($rows as $r) {
        if (isset($r['name']) && (string)$r['name'] !== '') $names[(string)$r['name']] = true;
    }
    if (!$names) return $rows;

    $list = array();
    foreach (array_keys($names) as $n) $list[] = "'" . e($n) . "'";
    $trees = array();
    foreach ((array)db_items(
        "SELECT page_name, page_tree_json FROM page
         WHERE page_name IN (" . implode(',', $list) . ") AND page_tree_json LIKE '%searchSection%'") as $p) {
        $trees[(string)$p['page_name']] = (string)$p['page_tree_json'];
    }
    if (!$trees) return $rows;

    $mark = trim(preg_replace('/\s+/u', ' ', str_replace(array('"', '+'), ' ', (string)$query)));
    foreach ($rows as $i => $r) {
        if (!isset($r['name']) || !isset($trees[(string)$r['name']])) continue;
        $section = pg_search_section_match(pg_search_sections(json_decode($trees[(string)$r['name']], true)), $query);
        if (!$section) continue;
        $url = (string)$r['url'];
        $rows[$i]['url'] = $url . ((strpos($url, '?') === false) ? '?' : '&') . 'highlight=' . rawurlencode($mark)
                         . '#' . rawurlencode($section['id']);
        $rows[$i]['section'] = $section['title'];
        // The excerpt comes from the section, around the phrase or the first
        // of its words found there; a section reached through its topics
        // alone shows its beginning.
        $folded = _pg_search_fold($section['text']);
        $anchor = '';
        foreach (array_merge(array($mark), explode(' ', $mark)) as $w) {
            if (mb_strlen($w) >= 2 && mb_strpos($folded, _pg_search_fold($w)) !== false) {
                $anchor = $w;
                break;
            }
        }
        if ($section['text'] !== '') {
            $rows[$i]['excerpt'] = _pg_sw_snippet($section['text'], ($anchor !== '') ? $anchor : mb_substr($section['text'], 0, 1));
        }
    }
    return $rows;
}

// The page's search sections as structured data: a WebPage whose parts are
// named, with the anchor of each - what lets a search engine point a result
// at the part of the page that answers it. Null when the page has no named
// section. $page_url is the canonical address.
function pg_search_sections_jsonld($page_id, $page_url, $page_name)
{
    if (!function_exists('pg_page_tree_json')) return null;
    $tree = json_decode((string)pg_page_tree_json((int)$page_id), true);
    if (!is_array($tree)) return null;
    $page_url = (string)strtok((string)$page_url, '#');
    $parts = array();
    foreach (pg_search_sections($tree) as $s) {
        // A part without a name says nothing a search engine could show.
        if ($s['title'] === '') continue;
        $part = array(
            '@type'       => 'WebPageElement',
            'name'        => $s['title'],
            'url'         => $page_url . '#' . rawurlencode($s['id']),
            'cssSelector' => '#' . $s['id'],
        );
        if ($s['keywords']) $part['keywords'] = implode(', ', $s['keywords']);
        $parts[] = $part;
    }
    if (!$parts) return null;
    return array(
        '@context' => 'https://schema.org',
        '@type'    => 'WebPage',
        '@id'      => $page_url,
        'url'      => $page_url,
        'name'     => (string)$page_name,
        'hasPart'  => $parts,
    );
}

// pg_search_sections_jsonld() as printed inside <script type=
// "application/ld+json">: < > & written as \u escapes, so no name in it (a
// page title that a list took from its address, a section name) can close
// the element; slashes and non-ASCII text stay as they are.
function pg_search_sections_jsonld_json($data)
{
    return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

// The marking of a search on the page the result led to: the words of
// ?highlight= marked inside the section named by the address's anchor, the
// section outlined (assets/js/pg_search_highlight.js). Only on such a request;
// a page asked for without it gets nothing.
function pg_search_highlight_inject($content)
{
    if (strpos($content, '/assets/js/pg_search_highlight.js') !== false) return $content;
    $file = '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_search_highlight.js?v='
          . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_search_highlight.js') . '" defer></script>' . "\n";
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

// ============================================================================
// search_results
// ============================================================================

// The site search of the legacy Search Results page (get_search_results.php),
// gathered as rows instead of markup: featured pages (promoted on the query as
// a keyword), catalog items, then the other matching pages — ranked by how
// often the query appears in them (simple search) or by the fulltext score
// over search_items (advanced search, Site Settings → Search).
//
// Same fences as the legacy page: only pages that opted into site search, none
// in an archived folder or the Recycle Bin, none the visitor may not view.
// A page built in the visual editor keeps its text in its layout tree, not in
// page regions, so the simple search reads the tree as well — and the title
// and meta description, which a visitor expects a search to find.
//
// cfg: search_scope ('all' | 'pages' | 'products'), product_group_id (the
// catalog branch searched; 0 = the top-level group), catalog_detail_page_id
// (the page a catalog item opens on; without one, chosen or found, the
// catalog is left out: an item nobody can open is no result).
// search_folder_id ("Search only in", pg_search_folder_setting()): that
// folder and its sub-folders only, read from the search index whatever the
// site's search type, without the catalog or the pinned results.
// The advanced search covers the whole site, within what the visitor may view.
// Returns ['featured' => rows, 'catalog' => rows, 'pages' => rows,
// 'limited' => bool]; every row is ['title', 'url', 'full_url', 'excerpt',
// 'type', 'image', 'price'] with raw (unescaped) values, 'price' being HTML.
// A catalog row has no address and no price yet: it carries 'item_id' and
// 'item_price', and _pg_sw_search_catalog_details() reads both for the rows
// that are drawn, on the page named by 'catalog_page' of the answer;
// a page row adds 'name' and 'section' - a page with a search section that
// answers the query links to it (_pg_sw_search_attach_sections()).
// $advanced: null follows the site setting; true / false picks the search.
// The site's synonyms add the results of the other words of a group, and
// its promoted results come first (includes/fn/site_search_tuning.php).
function _pg_sw_search_collect($query, $cfg, $advanced = null)
{
    $found = _pg_sw_search_collect_one($query, $cfg, $advanced);
    if (trim((string)$query) === '' || !function_exists('pg_search_tuning_apply')) return $found;
    $groups   = pg_search_synonyms();
    // A search of products only, or only in a folder, lists no pinned page.
    $promoted = ((is_array($cfg) && isset($cfg['search_scope']) && $cfg['search_scope'] === 'products') || pg_search_folder_setting($cfg) > 0)
        ? array() : pg_search_promoted();
    if (!$groups && !$promoted) return $found;
    $detail_name = isset($found['catalog_page']) ? (string)$found['catalog_page'] : '';
    return pg_search_tuning_apply($query, $found, function ($alt) use ($cfg, $advanced) {
        return _pg_sw_search_collect_one($alt, $cfg, $advanced);
    }, $groups, $promoted, 'pg_search_promoted_row', function ($addresses) use ($detail_name) {
        return _pg_sw_search_address_items($addresses, $detail_name);
    });
}

// The catalog items some addresses open, as pg_search_result_key() names
// them: the part after the product detail page is an address name. One query
// for the products and one for the groups, whatever the search found.
function _pg_sw_search_address_items($addresses, $detail_name)
{
    if ((string)$detail_name === '') return array();
    $base  = (defined('PATH') ? PATH : '/') . encode_url_path((string)$detail_name) . '/';
    $names = array();
    foreach ((array)$addresses as $address) {
        if (strpos((string)$address, $base) !== 0) continue;
        $tail = (string)substr((string)$address, strlen($base));
        if ($tail !== '') $names[$tail] = "'" . e(rawurldecode($tail)) . "'";
    }
    if (!$names) return array();
    $keys = array();
    foreach (array('product' => 'products', 'product group' => 'product_groups') as $type => $table) {
        foreach ((array)db_items("SELECT id, address_name FROM $table WHERE address_name IN (" . implode(',', $names) . ")") as $item) {
            // The column compares without letter case, an address does not.
            if (isset($names[encode_url_path((string)$item['address_name'])])) $keys[] = $type . ':' . (int)$item['id'];
        }
    }
    return $keys;
}

// The address and the price of the catalog rows among $rows
// (_pg_sw_search_collect()), read together: one query for the address names
// of the products, one for those of the groups, and the prices likewise. Asked
// for the page drawn, so a search costs the same whatever it found. Rows of
// another kind, and rows filled before, are left as they are.
function _pg_sw_search_catalog_details($rows, $detail_name)
{
    $ids = array('product' => array(), 'product group' => array());
    foreach ($rows as $r) {
        if (isset($r['item_id'])) $ids[$r['type']][] = (int)$r['item_id'];
    }
    if (!$ids['product'] && !$ids['product group']) return $rows;

    $names = array();
    foreach (array('product' => 'products', 'product group' => 'product_groups') as $type => $table) {
        if (!$ids[$type]) continue;
        foreach ((array)db_items("SELECT id, address_name FROM $table WHERE id IN (" . implode(',', $ids[$type]) . ")") as $item) {
            $names[$type][(int)$item['id']] = (string)$item['address_name'];
        }
    }

    // No picture whose file was deleted, asked once for the rows shown.
    $rows = pg_shop_rows_pictures($rows, 'item_id', 'image_name');

    $path       = defined('PATH') ? PATH : '/';
    $host       = (defined('URL_SCHEME') ? URL_SCHEME : '') . (defined('HOSTNAME') ? HOSTNAME : '');
    $base       = $path . encode_url_path((string)$detail_name) . '/';
    $back_query = '?previous_url_id=' . urlencode(generate_url_id());
    $discounted = get_discounted_product_prices();
    pg_market_prices_read($ids['product']);
    $groups     = $ids['product group'] ? _pg_sw_search_groups_read($ids['product group']) : null;
    $preorders  = pg_preorder_labels($ids['product']);

    foreach ($rows as $i => $r) {
        if (!isset($r['item_id'])) continue;
        $id  = (int)$r['item_id'];
        $url = $base . encode_url_path(isset($names[$r['type']][$id]) ? $names[$r['type']][$id] : '');
        $rows[$i]['url'] = $url . $back_query;
        // Shown under the title, so without the back-link query.
        $rows[$i]['full_url'] = $host . $url;
        $rows[$i]['image'] = pg_product_picture_url($r['image_name'] ?? '', $path);
        if ($r['type'] === 'product group') {
            $rows[$i]['price'] = _pg_sw_search_group_price(get_price_range($id, $discounted, $groups));
        } else {
            $rows[$i]['preorder_label'] = (string)($preorders[$id] ?? '');
        }
        if ($r['type'] !== 'product group' && $r['item_price'] !== null) {
            $is_discounted = isset($discounted[$id]);
            $rows[$i]['price'] = pg_product_price_output($id, $r['item_price'], $is_discounted, $is_discounted ? $discounted[$id] : '', 'html');
        }
        unset($rows[$i]['item_id'], $rows[$i]['item_price'], $rows[$i]['image_name']);
    }
    return $rows;
}

// What get_price_range() reads for each of some groups, read together: the
// enabled groups below them, a query a level, then the products of all of
// them in one query, with their fixed prices in the visitor's market.
// ['groups' => group id => rows, 'products' => group id => rows].
function _pg_sw_search_groups_read($group_ids)
{
    $read  = array('groups' => array(), 'products' => array());
    $all   = array();
    $level = array_unique(array_map('intval', $group_ids));
    while ($level) {
        $all += array_fill_keys($level, true);
        $next = array();
        foreach (array_chunk($level, 1000) as $ids) {
            foreach ((array)db_items("SELECT id, parent_id FROM product_groups WHERE parent_id IN (" . implode(',', $ids) . ") AND enabled = '1'") as $group) {
                $read['groups'][(int)$group['parent_id']][] = array('id' => $group['id']);
                // Two of the groups asked for can stand one below the other.
                if (!isset($all[(int)$group['id']])) $next[] = (int)$group['id'];
            }
        }
        $level = $next;
    }
    if (!$all) return $read;
    $products = array();
    foreach (array_chunk(array_keys($all), 1000) as $ids) {
        foreach ((array)db_items(
            "SELECT products_groups_xref.product_group, products.id, products.price
             FROM products_groups_xref INNER JOIN products ON products.id = products_groups_xref.product
             WHERE products_groups_xref.product_group IN (" . implode(',', $ids) . ")
               AND products.enabled = '1' AND products.selection_type != 'donation'") as $product) {
            $read['products'][(int)$product['product_group']][] = array('id' => $product['id'], 'price' => $product['price']);
            $products[] = $product['id'];
        }
    }
    pg_market_prices_read($products);
    return $read;
}

// The price of a product group's row as HTML, from its get_price_range().
function _pg_sw_search_group_price($range)
{
    // The groups found are variant sets.
    $tax_note = pg_unit_price_range_html($range, 'select') . pg_tax_note_range_html($range);
    $range = pg_price_range_shown($range);
    if (empty($range['non_donation_products_exist'])) return '';
    $discounted = !empty($range['discounted_products_exist']);
    if ($range['smallest_price'] == $range['largest_price']) {
        if (($range['number_of_products'] == 1) && $discounted) {
            return pg_shown_price_output($range['original_price'], true, $range['smallest_price'], 'html') . $tax_note;
        }
        $price = pg_shown_price_output($range['smallest_price'], false, '', 'html');
    } else {
        $price = pg_shown_price_output($range['smallest_price'], false, '', 'html', false) . ' - '
               . pg_shown_price_output($range['largest_price'], false, '', 'html');
    }
    return ($discounted ? '<span class="software_discounted_price">' . $price . '</span>' : $price) . $tax_note;
}

// The collection of page regions each page shows, read together: that of its
// style, or of its folder's for a page without one, and "a" when the style
// names none. $pages: page id => array(style: its own style or 0, folder).
function pg_search_page_collections(array $pages)
{
    $styles = array_map('intval', array_column($pages, 'style'));
    if (in_array(0, $styles, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_list.php');
        $of_folder = pg_page_list_folder_styles(db_items("SELECT folder_id, folder_parent, folder_level, folder_style FROM folder"), 'desktop');
    }
    $style_of = array();
    foreach ($pages as $page_id => $page) {
        $style_of[$page_id] = (int)$page['style'] ?: (isset($of_folder[(int)$page['folder']]) ? $of_folder[(int)$page['folder']] : 0);
    }
    $collections = array();
    foreach (array_chunk(array_unique($style_of), 1000) as $ids) {
        foreach ((array)db_items("SELECT style_id, collection FROM style WHERE style_id IN (" . implode(',', $ids) . ")") as $row) {
            $collections[(int)$row['style_id']] = (string)$row['collection'];
        }
    }
    foreach ($style_of as $page_id => $style_id) {
        $style_of[$page_id] = (isset($collections[$style_id]) && $collections[$style_id] !== '') ? $collections[$style_id] : 'a';
    }
    return $style_of;
}

// One search of _pg_sw_search_collect(), without synonyms or promoted results.
function _pg_sw_search_collect_one($query, $cfg, $advanced = null)
{
    $out = array('featured' => array(), 'catalog' => array(), 'pages' => array(), 'limited' => false);
    $query = trim((string)$query);
    if ($query === '') return $out;
    if (!is_array($cfg)) $cfg = array();

    $scope = (isset($cfg['search_scope']) && in_array($cfg['search_scope'], array('all', 'pages', 'products'), true))
        ? $cfg['search_scope'] : 'all';
    $want_pages   = ($scope !== 'products');
    $want_catalog = ($scope !== 'pages') && defined('ECOMMERCE') && ECOMMERCE;
    if ($advanced === null) $advanced = defined('SEARCH_TYPE') && SEARCH_TYPE === 'advanced';
    // "Search only in" a folder: the pages and records of that folder and
    // its sub-folders, read from the search index (records, such as the
    // articles of a collection, are only there), never the catalog.
    $in_folder = pg_search_folder_setting($cfg);
    $subtree   = null;
    $all_folders = null;
    if ($in_folder > 0) {
        $want_pages   = true;
        $want_catalog = false;
        $advanced     = true;
        $all_folders  = db_items("SELECT folder_id AS id, folder_parent AS parent_folder_id FROM folder");
        $subtree      = pg_search_narrow_folders(array_merge(array($in_folder), get_child_folders($in_folder, (array)$all_folders)), null);
    }
    $path         = defined('PATH') ? PATH : '/';
    $host         = (defined('URL_SCHEME') ? URL_SCHEME : '') . (defined('HOSTNAME') ? HOSTNAME : '');
    // $item: a search_items row read with its page's name and title
    // (pg_search_item_type()), so a record or a file is not labelled a page.
    $page_row     = function ($title, $name_or_url, $excerpt, $is_url = false, $item = null) use ($path, $host) {
        $url = $is_url ? $path . $name_or_url : $path . encode_url_path((string)$name_or_url);
        // On a page in another language the title reads in it; the link gets
        // the language's directory with the rest of the page's links.
        if (function_exists('pg_tr_text')) {
            $title   = pg_tr_text((string)$title, 'text', 'seo');
            $excerpt = pg_tr_text((string)$excerpt, 'text', 'seo');
        }
        $type  = 'page';
        $label = '';
        if (is_array($item)) {
            $type = pg_search_item_type($item);
            // A record (or an event) is named by the page that shows it:
            // "Topic", "Guide"; a page without a title says "Record".
            if ($type === 'record') {
                $label = isset($item['page_title']) ? trim((string)$item['page_title']) : '';
                if ($label !== '' && function_exists('pg_tr_text')) $label = pg_tr_text($label, 'text', 'seo');
                if ($label === '') $label = lang('Record');
            }
        }
        return array(
            'title'    => ((string)$title !== '') ? (string)$title : $host . $url,
            'url'      => $url,
            'full_url' => $host . $url,
            'excerpt'  => (string)$excerpt,
            'type'     => $type,
            'type_label' => $label,
            'image'    => '',
            'price'    => '',
            // The page, for its search sections (_pg_sw_search_attach_sections());
            // search_items keeps the address encoded.
            'name'     => $is_url ? rawurldecode((string)$name_or_url) : (string)$name_or_url,
            'section'  => '',
        );
    };

    // ── Catalog ──────────────────────────────────────────────────────────
    // The page a catalog item opens on: the configured detail page, else the
    // first page with a Catalog Detail widget or the legacy catalog detail
    // page that the visitor can open (pg_sw_auto_catalog_detail_page()). A
    // site without one has no address for an item, so its catalog is not
    // searched: an item listed with a '#' link, or one linking to a private
    // draft, would be counted in the heading and clicked for nothing.
    $detail_name = '';
    if ($want_catalog) {
        $detail_page_id = isset($cfg['catalog_detail_page_id']) ? (int)$cfg['catalog_detail_page_id'] : 0;
        if ($detail_page_id <= 0) {
            $auto = pg_sw_auto_catalog_detail_page();
            if ($auto !== null) $detail_page_id = $auto['page_id'];
        }
        $detail_name = ($detail_page_id > 0) ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $detail_page_id . "' LIMIT 1") : '';
    }
    if ($want_catalog && $detail_name !== '') {
        $group_id = isset($cfg['product_group_id']) ? (int)$cfg['product_group_id'] : 0;
        if ($group_id <= 0) $group_id = (int)db_value("SELECT id FROM product_groups WHERE parent_id = '0' LIMIT 1");
        // Boolean operators belong to the fulltext page search only.
        $catalog_query = $advanced ? str_replace(array('"', '+'), '', $query) : $query;
        $out['catalog_page'] = $detail_name;

        foreach ((array)get_catalog_search_results($catalog_query, $group_id) as $item) {
            $is_group = ($item['type'] === 'product group');
            // A donation has no price to show, and a group's is a range.
            $priced = !$is_group && (!isset($item['selection_type']) || $item['selection_type'] !== 'donation');
            $out['catalog'][] = array(
                'title'      => ((string)$item['short_description'] !== '') ? (string)$item['short_description'] : (string)$item['name'],
                'url'        => '',
                'full_url'   => '',
                'excerpt'    => '',
                'type'       => $is_group ? 'product group' : 'product',
                'image'      => '',
                'image_name' => (string)($item['image_name'] ?? ''),
                'price'      => '',
                'item_id'    => (int)$item['id'],
                'item_price' => $priced ? (int)$item['price'] : null,
            );
        }
    }

    if (!$want_pages) return $out;

    // On a page served in another language the visitor searches in that
    // language: the translated texts of the visual pages are searched, and
    // their pages come first; what the source text matched follows.
    $tr_pages = array();
    if (function_exists('pg_tr_search_pages')) {
        foreach (pg_tr_search_pages($query) as $hit) {
            if ($subtree !== null && !in_array((int)$hit['folder_id'], $subtree, true)) continue;
            if (!pg_preview_as_page_view_access($hit['page_id'], $hit['folder_id'], true)) continue;
            $tr_pages[] = $page_row($hit['title'], $hit['name'], $hit['excerpt']);
        }
    }

    $binned = pg_designer_not_binned_sql('page.page_folder');

    // ── Advanced: fulltext over search_items ─────────────────────────────
    if ($advanced) {
        // A visitor (not a manager or above) searches only the folders they
        // may view — the same narrowing the legacy page applies.
        $sql_folders = '';
        $folders = null;
        $viewer = pg_preview_as_viewer();
        if (!$viewer['signed_in'] || $viewer['role'] == 3) {
            $root    = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' LIMIT 1");
            if ($all_folders === null) $all_folders = db_items("SELECT folder_id AS id, folder_parent AS parent_folder_id FROM folder");
            $folders = array_merge(array($root), get_child_folders($root, (array)$all_folders));
            $folders = array_values(array_filter($folders, function ($f) { return pg_preview_as_view_access($f, true); }));
        }
        // A folder search reads only that folder's branch, and of it only
        // what the visitor may view.
        if ($subtree !== null) $folders = pg_search_narrow_folders($subtree, $folders);
        if ($folders !== null) {
            if (!$folders) return $out;
            $sql_folders = "(search_items.folder_id IN (" . implode(',', array_map('intval', $folders)) . ")) AND ";
        }
        // Nothing searchable left (null) finds nothing.
        $match = pg_search_index_match($query);
        $featured = $results = array();
        // Pages since binned, archived or removed stay out until the index
        // is rebuilt.
        $sql_live = pg_search_items_live_sql(pg_recycle_bin_folder_ids());
        // The records whose translated texts match come first too, at the
        // address and behind the folder fence of their search index item.
        if (function_exists('pg_tr_search_records')) {
            foreach (pg_tr_search_records($query, $sql_folders, $sql_live) as $item) {
                $tr_pages[] = $page_row($item['title'], $item['url'], $item['description'], true, $item);
            }
        }
        if ($match !== null) $featured = pg_search_fulltext_items(
            "SELECT search_items.id, url, title, description, search_items.page_id,
                    sp.page_name, sp.page_title,
                    {$match['featured_score']} AS score
             FROM search_items LEFT JOIN page AS sp ON sp.page_id = search_items.page_id
             WHERE $sql_folders ({$match['featured_where']})$sql_live
             ORDER BY score DESC LIMIT 100", $match['featured_params']);
        $not_featured = '';
        foreach ($featured as $item) {
            $out['featured'][] = $page_row($item['title'], $item['url'], $item['description'], true, $item);
            $not_featured .= "(search_items.id != '" . (int)$item['id'] . "') AND ";
        }
        if ($match !== null) $results = pg_search_fulltext_items(
            "SELECT url, title, description, search_items.page_id,
                    sp.page_name, sp.page_title,
                    {$match['score']} AS score
             FROM search_items LEFT JOIN page AS sp ON sp.page_id = search_items.page_id
             WHERE $sql_folders $not_featured ({$match['where']})$sql_live
             ORDER BY score DESC LIMIT 100", $match['params']);
        foreach ($results as $item) {
            $out['pages'][] = $page_row($item['title'], $item['url'], $item['description'], true, $item);
        }
        $out['limited'] = (count($results) === 100);
        $out['pages'] = _pg_sw_search_merge_pages($tr_pages, $out['pages']);
        $out['featured'] = _pg_sw_search_attach_sections($out['featured'], $query);
        $out['pages']    = _pg_sw_search_attach_sections($out['pages'], $query);
        return $out;
    }

    // ── Simple: featured, then pages ranked by matches ───────────────────
    $by_page  = pg_page_view_checker(true);
    $preview  = pg_preview_as_viewer()['preview'];
    $allowed  = function ($page_id, $folder_id) use ($by_page, $preview) {
        return $preview ? pg_preview_as_view_access($folder_id, true) : $by_page($page_id, $folder_id);
    };
    $needle   = mb_strtolower($query);
    $like     = "'" . e(pg_list_like_pattern($query)) . "'";
    $promoted = get_page_id_list_for_sql(get_page_ids_promoted_on_keyword($query));
    $featured = db_items(
        "SELECT page.page_id AS id, page.page_name AS name, page.page_folder AS folder_id,
                page.page_title AS title, page.page_meta_description AS description
         FROM page
         LEFT JOIN folder ON page.page_folder = folder.folder_id
         WHERE page.page_search = '1' AND folder.folder_archived = '0'
           AND page.page_id IN ($promoted)$binned
         ORDER BY page.page_name ASC", 'id');
    $featured_ids = array();
    foreach ((array)$featured as $id => $item) {
        if (!$allowed($id, $item['folder_id'])) continue;
        $featured_ids[] = (int)$id;
        $out['featured'][] = $page_row($item['title'], $item['name'], $item['description']);
    }
    $not_featured = get_page_id_list_for_sql($featured_ids);

    $scores  = array();   // page_id => number of matches
    $texts   = array();   // page_id => searchable text, for the excerpt
    $info    = array();   // page_id => page row
    $base_sql = "FROM page LEFT JOIN folder ON page.page_folder = folder.folder_id
                 LEFT JOIN style ON style.style_id = page.page_style
                 WHERE page.page_search = '1' AND folder.folder_archived = '0'
                   AND page.page_id NOT IN ($not_featured)$binned";

    // Classic pages: occurrences in the regions of the page's own collection.
    // A page whose content moved into its designer tree keeps its region
    // rows but never draws them (pg_page_region_read_sql()), as the legacy
    // search results page leaves them out.
    $region_rows = db_items(
        "SELECT page.page_id, page.page_style, page.page_folder, pregion.collection, pregion.pregion_content
         FROM pregion INNER JOIN page ON page.page_id = pregion.pregion_page
         LEFT JOIN folder ON page.page_folder = folder.folder_id
         WHERE page.page_search = '1' AND folder.folder_archived = '0'
           AND page.page_id NOT IN ($not_featured)$binned
           AND pregion.pregion_content LIKE $like
           AND " . pg_page_region_read_sql('pregion.pregion_page'));
    $region_pages = array();
    foreach ((array)$region_rows as $r) {
        if ($allowed($r['page_id'], $r['page_folder'])) $region_pages[(int)$r['page_id']] = array('style' => $r['page_style'], 'folder' => $r['page_folder']);
    }
    $collections = pg_search_page_collections($region_pages);
    foreach ((array)$region_rows as $r) {
        $pid = (int)$r['page_id'];
        if (!isset($collections[$pid]) || (string)$r['collection'] !== $collections[$pid]) continue;
        $plain = html_entity_decode(strip_tags((string)$r['pregion_content']), ENT_QUOTES, 'UTF-8');
        $hits  = mb_substr_count(mb_strtolower($plain), $needle);
        if ($hits > 0) {
            $scores[$pid] = (isset($scores[$pid]) ? $scores[$pid] : 0) + $hits;
            $texts[$pid]  = (isset($texts[$pid]) ? $texts[$pid] . ' ' : '') . $plain;
        }
    }

    // Title, meta description, keywords and — for a page built in the visual
    // editor — the words of the tree it is drawn from (its own, else its
    // design's) and of the shared components it places, as the legacy
    // Search Results page counts them. A page whose words sit only in a
    // placed component is a candidate through that component's id.
    $tree_expr  = pg_page_tree_sql_expr();
    $components = pg_tree_search_components();
    $shared_sql = pg_tree_search_shared_ref_sql($tree_expr, pg_tree_search_matching_components($components, $query));
    // An inline text stores & < > as entities: both forms pre-select.
    $tree_likes = array();
    foreach (pg_tree_search_like_terms($query) as $term) {
        $tree_likes[] = "$tree_expr LIKE '" . e(pg_list_like_pattern($term)) . "'";
    }
    $candidates = db_items(
        "SELECT page.page_id, page.page_name, page.page_folder, page.page_title,
                page.page_meta_description, page.page_search_keywords,
                $tree_expr AS page_tree
         $base_sql
           AND (page.page_title LIKE $like OR page.page_meta_description LIKE $like
                OR page.page_search_keywords LIKE $like
                OR " . implode(' OR ', $tree_likes)
             . (($shared_sql !== '') ? " OR " . $shared_sql : "") . ")");
    foreach ((array)$candidates as $r) {
        $pid = (int)$r['page_id'];
        if (!$allowed($pid, $r['page_folder'])) continue;
        $info[$pid] = $r;
        $hits = 0;
        if ((string)$r['page_tree'] !== '') {
            $tree      = json_decode((string)$r['page_tree'], true);
            $tree_text = pg_tree_search_plain_text($tree, $components);
            $hits += mb_substr_count(mb_strtolower($tree_text), $needle);
            if ($tree_text !== '') $texts[$pid] = (isset($texts[$pid]) ? $texts[$pid] . ' ' : '') . $tree_text;
            // The topics of its search sections count as the page's words.
            if (strpos((string)$r['page_tree'], 'searchSection') !== false) {
                $hits += 2 * mb_substr_count(_pg_search_fold(pg_search_section_topics($tree)), _pg_search_fold($query));
            }
        }
        $hits += 3 * mb_substr_count(mb_strtolower((string)$r['page_title']), $needle);
        $hits += 2 * mb_substr_count(mb_strtolower((string)$r['page_meta_description']), $needle);
        // A keyword match alone still lists the page, as the legacy search
        // does: searching "tasarim" reaches a page tagged "web tasarim".
        if ($hits === 0 && mb_stripos((string)$r['page_search_keywords'], $query) !== false) $hits = 1;
        if ($hits > 0) $scores[$pid] = (isset($scores[$pid]) ? $scores[$pid] : 0) + $hits;
    }
    arsort($scores);

    // Comments on pages not matched yet, ranked after them.
    $comment_rows = db_items(
        "SELECT comments.page_id, comments.name, comments.message, page.page_folder
         FROM comments LEFT JOIN page ON page.page_id = comments.page_id
         LEFT JOIN folder ON page.page_folder = folder.folder_id
         WHERE comments.item_id = '0' AND comments.published = '1'
           AND page.page_search = '1' AND folder.folder_archived = '0'
           AND page.page_id NOT IN ($not_featured)$binned
           AND LOWER(CONCAT_WS(',', comments.name, comments.message)) LIKE $like");
    $comment_scores = array();
    foreach ((array)$comment_rows as $r) {
        $pid = (int)$r['page_id'];
        if (isset($scores[$pid]) || !$allowed($pid, $r['page_folder'])) continue;
        $comment_scores[$pid] = (isset($comment_scores[$pid]) ? $comment_scores[$pid] : 0)
            + mb_substr_count(mb_strtolower((string)$r['name']), $needle)
            + mb_substr_count(mb_strtolower((string)$r['message']), $needle);
    }
    arsort($comment_scores);
    foreach ($comment_scores as $pid => $n) $scores[$pid] = $n;

    // Page rows for the ids that came from regions or comments only.
    $missing = array_diff(array_keys($scores), array_keys($info));
    if ($missing) {
        foreach ((array)db_items(
            "SELECT page_id, page_name, page_folder, page_title, page_meta_description
             FROM page WHERE page_id IN (" . implode(',', array_map('intval', $missing)) . ")") as $r) {
            $info[(int)$r['page_id']] = $r;
        }
    }
    foreach ($scores as $pid => $n) {
        if (!isset($info[$pid])) continue;
        $r = $info[$pid];
        $excerpt = trim((string)$r['page_meta_description']);
        if ($excerpt === '' && isset($texts[$pid])) $excerpt = _pg_sw_snippet($texts[$pid], $query);
        $out['pages'][] = $page_row($r['page_title'], $r['page_name'], $excerpt);
    }
    $out['pages'] = _pg_sw_search_merge_pages($tr_pages, $out['pages']);
    $out['featured'] = _pg_sw_search_attach_sections($out['featured'], $query);
    $out['pages']    = _pg_sw_search_attach_sections($out['pages'], $query);
    return $out;
}

// The pages the translated texts matched, then the others, each page once.
function _pg_sw_search_merge_pages($first, $rest)
{
    if (!$first) return $rest;
    $seen = array();
    $out  = array();
    foreach (array_merge($first, $rest) as $row) {
        if (isset($seen[$row['url']])) continue;
        $seen[$row['url']] = true;
        $out[] = $row;
    }
    return $out;
}

// ============================================================================
// Search index items for the records of the visual editor's lists
// ============================================================================
// update_search_index.php writes one item per record a public list reaches,
// at the record's address on the list's detail page. These helpers decide
// which lists qualify and what each item holds.

// Whether a list's records may be indexed through its detail page's record
// view: both widgets show the same records to every visitor
// (pg_sw_form_widget_public()), and no filter of either compares a field
// with the viewer. The index run has no visitor, so such a filter has nobody
// to compare with and "is not equal to" would let every record through.
function pg_sw_search_index_eligible($list_cfg, $view_cfg)
{
    if (!pg_sw_form_widget_public($list_cfg) || !pg_sw_form_widget_public($view_cfg)) return false;
    return !pg_sw_filters_compare_viewer(pg_sw_merge_record_filters($list_cfg, $view_cfg));
}

// Whether a list of record filters compares a field with the viewer: a
// filter with a field, no fixed value and the dynamic value 'viewer' or
// 'viewers email address'. Such a filter shows each visitor other records
// and has nobody to compare with while nobody is signed in, so a render with
// no visitor of its own (the search index, a list of recent comments drawn
// for a visitor who is not signed in) must not apply it. Pure.
function pg_sw_filters_compare_viewer($filters)
{
    if (!is_array($filters)) return false;
    foreach ($filters as $filter) {
        if (!is_array($filter)) continue;
        $field   = isset($filter['field']) ? trim((string)$filter['field']) : '';
        $value   = isset($filter['value']) ? (string)$filter['value'] : '';
        $dynamic = isset($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';
        if ($field === '' || $value !== '') continue;
        if ($dynamic === 'viewer' || $dynamic === 'viewers email address') return true;
    }
    return false;
}

// The address a record's search item is stored under: relative to PATH, as
// page items are (search_items.url, varchar 255, cut silently when longer).
// A pretty address too long for the column falls back to ?r=; '' when even
// that does not fit or the record has no reference code.
function pg_sw_search_index_record_url($page_name, $reference_code, $address_name, $pretty)
{
    $reference_code = trim((string)$reference_code);
    if ($reference_code === '') return '';
    $url = pg_sw_record_url($page_name, $reference_code, $address_name, $pretty, '');
    if (strlen($url) > 255) $url = pg_sw_record_url($page_name, $reference_code, '', false, '');
    return (strlen($url) > 255) ? '' : $url;
}

// The title and description of a record's search item. $rows: the record's
// values in form field order, each with the field's name, rss_field and
// office_use_only and the value's data and type; those of a field for office
// use only are not read. The title is the one the record page names it
// by (pg_sw_record_title(): the record view's title field, else the form's
// RSS title fields) without the page's title suffix; the description is the
// first RSS description value as text. Both fit the columns' 255.
function pg_sw_search_index_record_texts($view_cfg, $rows, $reference_code)
{
    $values      = array('reference_code' => (string)$reference_code);
    $titles      = array();
    $description = null;
    foreach (pg_form_list_view_search_fields(is_array($rows) ? $rows : array(), false) as $row) {
        if (!is_array($row)) continue;
        $text = isset($row['data']) ? (string)$row['data'] : '';
        if ($text !== '' && isset($row['type']) && $row['type'] === 'html') $text = convert_html_to_text($text);
        $text = trim($text);
        if ($text === '') continue;
        $rss = isset($row['rss_field']) ? (string)$row['rss_field'] : '';
        if ($rss === 'title') $titles[] = $text;
        if ($rss === 'description' && $description === null) $description = $text;
        $name = isset($row['name']) ? strtolower(trim((string)$row['name'])) : '';
        if ($name === '') continue;
        $values[$name] = isset($values[$name]) ? $values[$name] . ', ' . $text : $text;
    }

    $cfg = is_array($view_cfg) ? $view_cfg : array();
    unset($cfg['title_suffix']);
    $title = mb_substr(pg_sw_record_title($cfg, $values, implode(' ', $titles)), 0, 255);

    $description = ($description === null) ? '' : $description;
    if (mb_strlen($description) > 255) $description = mb_substr($description, 0, 255) . '...';

    return array('title' => $title, 'description' => $description);
}

// Whether site search shows an anonymous visitor the items of a folder with
// this access control type. Site search narrows a visitor with
// check_view_access($folder, true), which lets registration and guest
// folders through as well as public ones.
function pg_sw_search_index_folder_open($access_control_type)
{
    return in_array((string)$access_control_type, array('public', 'registration', 'guest'), true);
}

// The folder a record's search item is filed under; site search shows a
// visitor only the items of folders they may view. The detail page's when
// the list sits on a page site search opens to everyone
// (pg_sw_search_index_folder_open()); otherwise the list's page decides, so
// a staff or draft page listing records puts them in the search of that
// page's audience only, never of the record page's (everyone, or every
// member or holder of its folder's access).
function pg_sw_search_index_folder($host_folder_id, $host_open, $detail_folder_id, $detail_open)
{
    return $host_open ? (int)$detail_folder_id : (int)$host_folder_id;
}

// Write one search item ($item: url, content, title, description, keywords,
// page_id, folder_id), replacing the one stored under the same address.
function pg_sw_search_index_save_item($item, $timestamp)
{
    $url = (string)$item['url'];
    $set = "content = '" . e($item['content']) . "',
            title = '" . e($item['title']) . "',
            description = '" . e($item['description']) . "',
            keywords = '" . e($item['keywords']) . "',
            page_id = '" . (int)$item['page_id'] . "',
            folder_id = '" . (int)$item['folder_id'] . "',
            timestamp = '" . (int)$timestamp . "'";
    if ((int)db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . e($url) . "'") > 0) {
        db("UPDATE search_items SET " . $set . " WHERE url = '" . e($url) . "'");
    } else {
        db("INSERT INTO search_items SET url = '" . e($url) . "', " . $set);
    }
}

// Render a 'search_results' system widget: the site search for ?query=,
// one loop row per result, paginated.
//
// Static tokens: ^^__search_query^^, ^^__result_count^^ (grouped in the page's
//   language like the heading's number: 1.284 / 1,284), ^^__results_heading^^
//   (the sentence the legacy page prints: found N / none found / enter a
//   search), ^^__empty_message^^ (when a search found nothing), ^^__page_count^^.
// Row tokens: ^^__result_title^^, ^^__result_url^^, ^^__result_full_url^^,
//   ^^__result_excerpt^^, ^^__result_type^^ (page | product | product group),
//   ^^__result_type_label^^, ^^__result_image^^, ^^__result_price^^ (HTML),
//   ^^__result_is_featured^^ ('1' or ''), ^^__result_number^^,
//   ^^__result_section^^ (the search section the result links to, or ''),
//   ^^__result_preorder_label^^ ("Pre-order, ships from <date>", or '').
// Bindings: form action search_form, input value search_query, button action
//   submit_search, section pagination; visibility (eo_visible_if) has_query,
//   has_results, no_results, has_prev_page, has_next_page, has_more_pages;
//   for a converted classic layout (pg_sr_layout_flags()) no_query,
//   is_limited, not_limited, many_results, one_result and the kinds shown on
//   this page: has_featured_results, has_catalog_results, has_page_results,
//   has_featured_or_catalog_results.
// Row flags (pg_sr_row_flags()): result_is_featured, result_is_catalog,
//   result_is_page, result_has_excerpt, result_has_image, result_has_price.
//   Every loop area after the first is a further place of the one list (a
//   classic layout lists each kind under its own heading): each draws every
//   row, its nodes under a row flag kept or cut per row.
// Paging tokens, as a form list gives them (pg_sw_list_paging()):
//   ^^__page_number^^, ^^__prev_page_url^^, ^^__next_page_url^^; a list of
//   the page links (paging.pages) replaces the pagination section.
// URL: query (the search text, as the legacy search box sends it), the
//   widget's own `page_param`, else page_number (as the catalog and form
//   lists page). cfg `offset` skips the first results.
function _render_system_widget_search_results($tree_json, $widget_id, $cfg = array())
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // Read-only widget: liveform 'search_results', as on the legacy page.
    // An unnamed node would take the messages of a form beside it (the
    // footer's sign-up form among them).
    _pg_inject_messages_node($tree, 'search_results');

    $param      = 'query';
    $page_param = pg_sw_list_page_param($cfg);
    $query = (isset($_GET[$param]) && is_scalar($_GET[$param])) ? pg_search_query_text(strip_tags((string)$_GET[$param])) : '';

    // The Preview's case "Empty" is a search that found nothing.
    $found = pg_preview_as_flag('empty')
        ? array('featured' => array(), 'catalog' => array(), 'pages' => array())
        : _pg_sw_search_collect($query, $cfg);
    $rows  = array();
    foreach ($found['featured'] as $r) { $r['featured'] = '1'; $r['group'] = 'featured'; $rows[] = $r; }
    foreach ($found['catalog']  as $r) { $r['featured'] = '';  $r['group'] = 'catalog';  $rows[] = $r; }
    foreach ($found['pages']    as $r) { $r['featured'] = '';  $r['group'] = 'pages';    $rows[] = $r; }
    $rows  = pg_search_order_rows($rows, $query, pg_search_order_setting($cfg));
    // The Preview's case "Long" orders the rows by all the text they show.
    $detail_name = isset($found['catalog_page']) ? (string)$found['catalog_page'] : '';
    if (pg_preview_as_flag('long')) $rows = _pg_sw_search_catalog_details($rows, $detail_name);
    $rows  = pg_preview_as_rows($rows);
    // The results start after `offset` of them; the count and the pages
    // run through what is left.
    $rows  = array_slice($rows, pg_sw_list_offset($cfg));
    $total = count($rows);

    $per_page = (isset($cfg['results_per_page']) && (int)$cfg['results_per_page'] > 0)
        ? min(200, (int)$cfg['results_per_page']) : 20;
    $total_pages  = max(1, (int)ceil($total / $per_page));
    $current_page = isset($_GET[$page_param]) ? max(1, min($total_pages, (int)$_GET[$page_param])) : 1;
    $offset       = ($current_page - 1) * $per_page;
    $paging       = pg_sw_list_paging($page_param, $current_page, $total_pages);

    // The visit records the search once: a later results page of the same
    // search does not add it again.
    // The day's rollup counts it the same once (pg_site_search_count()).
    if ($current_page === 1 && !isset($_GET[$page_param])) {
        pg_search_record_visit_term($query);
        if ($query !== '') pg_site_search_count($query, $total);
    }

    _pg_sw_apply_search_form_bindings($tree, array(
        'action_url'  => _pg_sw_current_path(),
        'hidden_html' => _pg_sw_hidden_query_inputs(array($param, $page_param)),
        'param'       => $param,
        'query'       => $query,
    ));
    // The pagination section is filled after the render: a list of the page
    // links, known only once the tree is drawn, replaces it. A single page
    // has no pagination, so its section is left out as before.
    pg_cf_apply_section_bindings($tree, array(
        'pagination' => ($total_pages > 1) ? '<!--pg-sr-pagination-->' : '',
    ));
    // Visibility bindings (eo_visible_if) — e.g. a heading shown only once
    // something was searched.
    // A row's own flags are left for the rows.
    $shown = _pg_sw_search_catalog_details(array_slice($rows, $offset, $per_page), $detail_name);
    $flags = array(
        'has_query'   => $query !== '',
        'has_results' => $total > 0,
        'no_results'  => $query !== '' && $total === 0,
    ) + pg_sr_layout_flags($query, $total, !empty($found['limited']), $shown) + $paging['flags'];
    _eo_apply_visibility_bindings($tree, $flags, array_fill_keys(array_keys(pg_sr_row_flags(array())), true));

    // The list's further places: each drawn row by row with the first.
    $extra_nodes = pg_cart_extra_loops($tree);
    $split = _split_widget_tree($tree);
    $loop_nodes = array();
    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree, 0, 0));
        $static_html   = '';
    } else {
        $loop_nodes    = $split['loop_children'];
        $loop_template = '';
        foreach ($loop_nodes as $child) $loop_template .= _render_tree_node($child, 0, 0);
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }
    if (pg_sw_list_wanted('paging')) {
        pg_sw_list_publish('paging', pg_sw_list_paging_rows($page_param, $current_page, $total_pages));
        $pagination_html = '';
    } else {
        $pagination_html = pg_sw_pagination_html($page_param, $current_page, $total_pages);
    }
    $loop_template = str_replace('<!--pg-sr-pagination-->', $pagination_html, $loop_template);
    $static_html   = str_replace('<!--pg-sr-pagination-->', $pagination_html, $static_html);

    $type_labels = array('page' => lang('Page'), 'file' => lang('File'), 'product' => lang('Product'), 'product group' => lang('Product Group'));
    $loop_rendered = '';
    $extra_rendered = array_fill_keys(array_keys($extra_nodes), '');
    // A tree without a loop_area has nowhere to put rows: it renders once.
    if ($loop_template !== '' && $static_html !== '') {
        foreach ($shown as $i => $r) {
            $values = pg_sw_escape_token_values(array(
                '__result_title'        => $r['title'],
                '__result_url'          => ($r['url'] !== '') ? $r['url'] : '#',
                '__result_full_url'     => $r['full_url'],
                '__result_excerpt'      => $r['excerpt'],
                '__result_type'         => $r['type'],
                '__result_type_label'   => (isset($r['type_label']) && $r['type_label'] !== '') ? $r['type_label']
                                         : (isset($type_labels[$r['type']]) ? $type_labels[$r['type']] : ''),
                '__result_image'        => $r['image'],
                '__result_price'        => $r['price'],
                '__result_is_featured'  => $r['featured'],
                '__result_number'       => (string)($offset + $i + 1),
                '__result_section'      => isset($r['section']) ? (string)$r['section'] : '',
                '__result_preorder_label' => (string)($r['preorder_label'] ?? ''),
            ), array('__result_price')) + $paging['tokens'];
            $row_flags = pg_sr_row_flags($r) + $flags;
            $row_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens(pg_sr_row_template($loop_nodes, $row_flags, $pagination_html), $values));
            $loop_rendered .= pg_sw_uniquify_row_ids($row_html, $widget_id, $offset + $i);
            foreach ($extra_nodes as $k => $nodes) {
                $row_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens(pg_sr_row_template($nodes, $row_flags, $pagination_html), $values));
                $extra_rendered[$k] .= pg_sw_uniquify_row_ids($row_html, $widget_id, ($k + 1) * 100000 + $offset + $i);
            }
        }
    }

    $empty_message = (!empty($cfg['empty_message']) && is_string($cfg['empty_message'])) ? $cfg['empty_message'] : lang('No results found.');
    // The starter tree has no element for ^^__empty_message^^, so a message
    // typed into the settings never showed. Without such an element the
    // heading carries it - unless it is still the default, where the
    // heading's own wording (which repeats the query) says more.
    $empty_has_slot = (strpos($static_html . $loop_template, '^^__empty_message^^') !== false);

    if ($query === '') {
        $heading = lang('Please enter keyword(s) or phrase to search.');
    } elseif ($total === 0) {
        $heading = (!$empty_has_slot && $empty_message !== lang('No results found.')
                    && (!function_exists('pg_tr_source_language') || $empty_message !== lang(array('string' => 'No results found.', 'language' => pg_tr_source_language()))))
            ? $empty_message
            : lang(array('string' => 'No results were found for: {var:1}', 'vars' => $query));
    } elseif (!empty($found['limited'])) {
        $heading = lang(array('string' => 'Showing {var:1} of the most relevant results for: {var:2}', 'vars' => array(pg_format_number($total, 0), $query)));
    } else {
        $heading = lang(array('string' => 'Found {var:1} result(s) for: {var:2}', 'vars' => array(pg_format_number($total, 0), $query)));
    }

    $static_values = pg_sw_escape_token_values(array(
        '__search_query'    => $query,
        '__result_count'    => pg_format_number($total, 0),
        '__results_heading' => $heading,
        '__page_count'      => (string)$total_pages,
        '__empty_message'   => ($query !== '' && $total === 0) ? $empty_message : '',
    )) + $paging['tokens'];

    if ($static_html === '') {
        return pg_sw_sweep_tokens(_pg_sw_fill_tokens($loop_template, $static_values));
    }
    $static_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($static_html, $static_values));
    // A click on a result shown here is counted for the term through
    // page_view.php (pg_site_search_click()).
    $click_script = ($loop_rendered !== '')
        ? pg_site_search_click_script_for($query, array_column($shown, 'url'))
        : '';
    foreach ($extra_rendered as $k => $html) $static_html = str_replace('<!--pg-cart-loop-' . $k . '-->', $html, $static_html);
    return str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html) . $click_script;
}

/**
 * The search results widget's flags a converted classic layout reads: no
 * search yet, a list cut at the most relevant results, one or many
 * results, and which kinds of results the page shown holds. Pure.
 *
 * @param string $query   the search text
 * @param int    $total   the results found
 * @param bool   $limited the advanced search stopped at its most relevant
 * @param array  $shown   the rows on the page shown (each with 'group':
 *                        featured, catalog or pages)
 * @return array flag => bool
 */
function pg_sr_layout_flags($query, $total, $limited, $shown)
{
    $groups = array_count_values(array_map(function ($r) { return (string)($r['group'] ?? ''); }, (array)$shown));
    $featured = !empty($groups['featured']);
    $catalog  = !empty($groups['catalog']);
    // Named as the renderer hands it on: check_bindings.php reads the keys.
    $flags = array(
        'no_query'     => (string)$query === '',
        'is_limited'   => $total > 0 && (bool)$limited,
        'not_limited'  => $total > 0 && !$limited,
        'many_results' => $total > 1,
        'one_result'   => $total === 1,
        'has_featured_results' => $featured,
        'has_catalog_results'  => $catalog,
        'has_page_results'     => !empty($groups['pages']),
        'has_featured_or_catalog_results' => $featured || $catalog,
    );
    return $flags;
}

/**
 * A search result's row flags: its kind (the list it came from) and the
 * values it has. Pure.
 *
 * @param array $r a result row ('group', 'excerpt', 'image', 'price')
 * @return array flag => bool
 */
function pg_sr_row_flags($r)
{
    $group = (string)($r['group'] ?? '');
    $row_flags = array(
        'result_is_featured' => $group === 'featured',
        'result_is_catalog'  => $group === 'catalog',
        'result_is_page'     => $group === 'pages',
        'result_has_excerpt' => (string)($r['excerpt'] ?? '') !== '',
        'result_has_image'   => (string)($r['image'] ?? '') !== '',
        'result_has_price'   => (string)($r['price'] ?? '') !== '',
    );
    return $row_flags;
}

/**
 * One row's template from a place's nodes: a node under a row flag the row
 * does not hold goes; the pagination marker gets its links. Tokens are
 * left for the caller.
 *
 * @param array  $nodes      the loop area's children
 * @param array  $row_flags  pg_sr_row_flags(), with the widget's flags
 * @param string $pagination the pagination's HTML
 * @return string HTML
 */
function pg_sr_row_template($nodes, $row_flags, $pagination)
{
    $holder = array('type' => 'root', 'props' => array(), 'children' => array_values((array)$nodes));
    _eo_apply_visibility_bindings($holder, $row_flags);
    $html = '';
    foreach ($holder['children'] as $child) $html .= _render_tree_node($child, 0, 0);
    return str_replace('<!--pg-sr-pagination-->', $pagination, trim($html));
}

// The guest's way on a registration widget: the section `guest` (drawn
// only while the request carries allow_guest=true) and the button bound to
// the action continue_as_guest. Allowed, the section's node stays (its
// binding spent; an empty one gets the site's button) and every guest
// button submits the form $form_id, the small guest form printed after the
// widget's own: nothing nested, and Enter in a sign-up field never presses
// it. Not allowed, both go. Answers whether the tree holds a guest button.
function _pg_member_guest_apply(&$tree, $allowed, $form_id)
{
    $found = false;
    $button = '<button type="submit" form="' . h($form_id) . '" class="btn btn-outline-primary pg-guest-button">' . h(lang('Continue as a Guest')) . '</button>';
    $walk = function (&$node) use (&$walk, &$found, $allowed, $form_id, $button) {
        if (empty($node['children']) || !is_array($node['children'])) return;
        $kept = array();
        foreach ($node['children'] as $child) {
            if (!is_array($child)) { $kept[] = $child; continue; }
            $b = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
            $is_section = (string)($b['section'] ?? '') === 'guest';
            $is_button = (string)($b['action'] ?? '') === 'continue_as_guest';
            if (($is_section || $is_button) && !$allowed) continue;
            if ($is_section) {
                unset($child['props']['_bindings']['section']);
                if (!$child['props']['_bindings']) unset($child['props']['_bindings']);
                if (empty($child['children'])) {
                    $child['children'] = array(array('type' => 'content',
                        'props' => array('contentType' => 'custom_html', 'html' => $button), 'children' => array()));
                    $found = true;
                }
            }
            if ($is_button) {
                _pg_member_set_attr($child, 'type', 'submit');
                _pg_member_set_attr($child, 'form', (string)$form_id);
                $found = true;
            }
            $walk($child);
            $kept[] = $child;
        }
        $node['children'] = $kept;
    };
    if (is_array($tree)) $walk($tree);
    return $allowed && $found;
}

// The small form a guest button submits (registration_entrance.php with
// continue=true, as the classic guest form posts): the token, where to go
// on, allow_guest. With $with_button it brings its own button, for a tree
// that has none (a page moved before the widget had the guest section).
function _pg_member_guest_form_html($form_id, $action, $send_to, $token_field, $with_button)
{
    return '<form id="' . h($form_id) . '" action="' . h($action) . '" method="post" class="pg-guest-form">' . $token_field
        . '<input type="hidden" name="continue" value="true">'
        . '<input type="hidden" name="send_to" value="' . h((string)$send_to) . '">'
        . '<input type="hidden" name="allow_guest" value="true">'
        . ($with_button ? '<button type="submit" class="btn btn-outline-primary pg-guest-button">' . h(lang('Continue as a Guest')) . '</button>' : '')
        . '</form>';
}

// Render a 'registration' system widget.
//
// Posts to <software>/registration_entrance.php with register=true - the
// script the legacy entrance page posts to; pg_member_register() does the
// rest for both. Controls by name: first_name, last_name, username (optional;
// derived from the address when absent), email, email_verify, password,
// password_verify, password_hint, opt_in, register_remember_me. Any other
// control whose `_cf.contact_field` names an address-book column is written
// to the new contact (see pg_member_widget_register_opts()).
//
// Tokens: ^^__site_name^^, ^^__login_url^^, ^^__google_signup_url^^,
// ^^__password_rules^^, ^^__opt_in_label^^. Sections: captcha,
// password_rules, google_signup (every sign-in button that is on),
// login_link, guest (with allow_guest=true; its button bound to the action
// continue_as_guest, see _pg_member_guest_apply()). Visibility:
// shows_remember_me. Errors and the "you are registered" notice: liveform
// 'register', printed by the Messages node.
//
// cfg: redirect_page_id (after sign-up), login_page_id (the "already a
// member" link; the legacy login page type is the fallback), contact_group_id
// (the site setting when empty), show_remember_me (default on).
function _render_system_widget_registration($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $software  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
    $page_url  = function_exists('get_request_uri') ? (string)get_request_uri() : '';
    $site_name = _pg_member_site_name();

    $send_to = '';
    if (!empty($cfg['redirect_page_id']) && (int)$cfg['redirect_page_id'] > 0) {
        $send_to = _pg_member_page_url($cfg['redirect_page_id']);
    }
    // A page that refused this visitor goes before that page.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    $refused_return = pg_order_sign_in_return(_pg_member_query_path('send_to'), $send_to);
    if ($refused_return !== '') $send_to = $refused_return;
    if ($send_to === '') $send_to = _pg_member_query_path('send_to');

    $login_url = _pg_acct_page_url(isset($cfg['login_page_id']) ? $cfg['login_page_id'] : 0, 'login');
    if ($login_url === '') $login_url = $software . '/';
    $login_url = pg_url_with_send_to($login_url, pg_visitor_return_url());

    $lf = new liveform('register');
    // The Preview's case "Error": as after a submission with a required
    // field left empty.
    pg_preview_as_form_error($lf, 'register');

    // Signed in: the form would open a second account. The notice a
    // sign-up just left ("you are registered") prints with it; an editor
    // still sees the form.
    if ($mode !== 'edit' && _pg_member_session_signed_in()) {
        _pg_member_guest_apply($tree, false, '');
        return _pg_member_render_signed_in($tree, $lf, 'register', $send_to, $page_url,
            array('captcha', 'password_rules', 'google_signup', 'login_link'),
            array('__login_url', '__google_signup_url'),
            array('__site_name' => h($site_name), '__login_url' => h($login_url),
                  '__opt_in_label' => h(defined('OPT_IN_LABEL') ? (string)OPT_IN_LABEL : '')));
    }

    // First view: consent checked, remember-me as the visitor left it last
    // time. A refused attempt refills everything but the passwords.
    $submitted = $lf->field_in_session('token');
    if (!$submitted) {
        $remembered = ((isset($_COOKIE['software']['remember_me']) ? (string)$_COOKIE['software']['remember_me'] : '') === 'true');
        _pg_member_fill_control($tree, 'opt_in', '1', true);
        _pg_member_fill_control($tree, 'opt_in_sms', '1', true);
        _pg_member_fill_control($tree, 'register_remember_me', '1', $remembered);
        _pg_member_fill_control($tree, 'remember_me', '1', $remembered);
    } else {
        _pg_member_fill_from_form($tree, $lf, array('password', 'password_verify', 'captcha_submitted_answer'));
    }

    // Features that are off leave nothing behind.
    _pg_member_sms_box($tree, $mode);
    // While the site does not say whether an address has an account, the
    // password is chosen after the link of the e-mail (confirm_sign_up.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');
    $after_link = pg_email_confirmation_on();
    if ($after_link) {
        _pg_member_drop_control($tree, 'password');
        _pg_member_drop_control($tree, 'password_verify');
    }
    if ($after_link || !(defined('PASSWORD_HINT') && PASSWORD_HINT)) {
        _pg_member_drop_control($tree, 'password_hint');
    }
    $remember_ok = defined('REMEMBER_ME') && REMEMBER_ME
                && !(isset($cfg['show_remember_me']) && ($cfg['show_remember_me'] === false || $cfg['show_remember_me'] === 0 || $cfg['show_remember_me'] === '0'));
    if (!$remember_ok) {
        _pg_member_drop_control($tree, 'register_remember_me');
        _pg_member_drop_control($tree, 'remember_me');
    }
    // A converted classic layout shows its remember box (whose label holds
    // words of its own) under this flag.
    _eo_apply_visibility_bindings($tree, array('shows_remember_me' => $remember_ok));

    // A guest may go on without an account when the link that brought the
    // visitor says so (allow_guest=true), as on the classic screen.
    $guest_ok = (($_GET['allow_guest'] ?? '') === 'true') || (($_POST['allow_guest'] ?? '') === 'true') || $mode === 'edit';
    $guest_form_id = 'pg-guest-form-' . $widget_id;
    $guest_button = _pg_member_guest_apply($tree, $guest_ok, $guest_form_id);

    $rules_html  = (!$after_link && defined('STRONG_PASSWORD') && STRONG_PASSWORD && function_exists('get_strong_password_requirements'))
        ? '<div class="pg-password-rules small text-muted">' . get_strong_password_requirements() . '</div>' : '';
    $captcha     = (defined('CAPTCHA') && CAPTCHA && function_exists('get_captcha_fields')) ? (string)get_captcha_fields($lf) : '';
    $google_url  = function_exists('pg_google_signin_url') ? pg_google_signin_url($send_to, 'create') : '';
    $google_html = function_exists('pg_signin_buttons') ? pg_signin_buttons($send_to, 'create') : '';
    $opt_label   = defined('OPT_IN_LABEL') ? (string)OPT_IN_LABEL : '';

    pg_member_keep_designed_rules($tree, $rules_html);
    // The sign-up asks the CAPTCHA while it is on (validate_captcha_answer()),
    // so a design without the block gets one before its submit button.
    if ($captcha !== '') pg_cf_ensure_section($tree, 'captcha');
    pg_cf_apply_section_bindings($tree, array(
        'captcha'        => $captcha,
        'password_rules' => $rules_html,
        'google_signup'  => $google_html,
        'login_link'     => '<a href="' . h($login_url) . '" class="pg-member-link pg-login-link">' . h(lang('Already have an account? Sign in')) . '</a>',
    ));
    _pg_member_drop_empty_links($tree, array(
        '__login_url'         => $login_url,
        '__google_signup_url' => $google_url,
    ));
    pg_cf_link_labels($tree);
    // What pg_member_register() refuses empty; the passwords are gone by now
    // where it does not ask for them.
    pg_member_mark_required($tree, array('first_name', 'last_name', 'username', 'email', 'password', 'password_verify'));
    _pg_inject_messages_node($tree, 'register');

    $rendered = trim(_render_tree_node($tree, 0, 0));
    $lf->remove();
    $hidden = array(
        'register'        => 'true',
        'send_to'         => $send_to,
        'return_to'       => $page_url,
        'require_cookies' => 'true',
        // Which widget drew the form: its tree says which controls fill
        // which address-book columns.
        'pg_widget_id'    => $widget_id,
    );
    // A refused sign-up keeps the guest's way, as the classic forms do.
    if ($guest_ok) $hidden['allow_guest'] = 'true';
    $rendered = _pg_member_form_wrap($rendered, $software . '/registration_entrance.php', $hidden, 'pg-register-form');
    if ($guest_ok) {
        // After the widget's form, never inside it.
        $guest_to = _pg_member_query_path('send_to');
        $rendered .= _pg_member_guest_form_html($guest_form_id, $software . '/registration_entrance.php',
            ($guest_to !== '') ? $guest_to : $send_to, get_token_field(), !$guest_button);
    }

    return _pg_member_apply_tokens($rendered, array(
        '__site_name'         => h($site_name),
        '__login_url'         => h($login_url),
        '__google_signup_url' => h($google_url),
        '__password_rules'    => $rules_html,
        '__opt_in_label'      => h($opt_label),
    ));
}

/**
 * The page being drawn, for a widget whose data is the page's own (a custom
 * form whose fields are drawn on it). A visitor's request registers its page
 * (pg_rendered_page()); the editor's Preview registers none and names the page
 * in pg_sw_render_context()'s 'page_id'. 0 when neither knows one.
 *
 * @return int
 */
function pg_sw_drawn_page_id()
{
    $page_id = function_exists('pg_rendered_page') ? (int)pg_rendered_page() : 0;
    if ($page_id > 0) return $page_id;
    $ctx = pg_sw_render_context();
    return isset($ctx['page_id']) ? max(0, (int)$ctx['page_id']) : 0;
}

/**
 * The page's address names a record, product or product group that is not
 * there, or a record the visitor may not see: the widget draws its not-found
 * state, and the response says so. The status is 404 with an X-Robots-Tag
 * noindex header, and get_page_content() writes a robots noindex tag and no
 * canonical link, so search engines drop the address instead of indexing the
 * not-found screen under it.
 *
 * Pass true to mark (a widget that found nothing for the address), false to
 * clear (get_page_content() before its widget pass), nothing to read. An
 * e-mail body and the SEO pass (which renders pages inside another request)
 * are never marked: the status there belongs to another response.
 *
 * @param bool|null $mark
 * @param int       $code 410 for an item that is there and not on sale: no
 *                        short link stands for it and the 404 log leaves it out
 * @return bool
 */
function pg_sw_item_missing($mark = null, $code = 404)
{
    static $missing = false;
    if ($mark === null) return $missing;
    if (!$mark) {
        $missing = false;
        return false;
    }
    $sw_ctx = pg_sw_render_context();
    if (!empty($sw_ctx['email']) || (function_exists('pg_seo_rendering') && pg_seo_rendering())) {
        return false;
    }
    // The address may be one that a short link with a * in its name stands
    // for (includes/fn/short_link_redirects.php); then this does not return.
    // Otherwise it goes into the 404 log (includes/fn/not_found_log.php).
    if ($code === 404 && function_exists('pg_short_link_not_found')) {
        pg_short_link_not_found();
        pg_not_found_log_mark();
    }
    $missing = true;
    if (!headers_sent()) {
        set_response_code($code);
        header('X-Robots-Tag: noindex');
    }
    return true;
}

// Whether this request drew an item view (a record view or a product view)
// on its page with no item asked for: the bare page (/blog-detay, /arac)
// shows only the not-found text, and get_page_content() gives it a noindex
// robots meta (not on the home page, which sitemap.xml lists whatever widget
// it carries). Pass true to mark, false to clear (get_page_content() before
// its widget pass), nothing to read. An e-mail body and a render inside
// another request (SEO pass) mark nothing, as for pg_sw_item_missing().
function pg_sw_item_view_bare($mark = null)
{
    static $bare = false;
    if ($mark === null) return $bare;
    if (!$mark) {
        $bare = false;
        return false;
    }
    $sw_ctx = pg_sw_render_context();
    if (!empty($sw_ctx['email']) || (function_exists('pg_seo_rendering') && pg_seo_rendering())) {
        return false;
    }
    $bare = true;
    return true;
}

// The order view's not-found message as HTML: $message escaped, then a
// My Account link when $account_url is not ''.
function pg_sw_order_not_found_message_html($message, $account_url)
{
    $account_url = (string)$account_url;
    return h((string)$message)
        . ($account_url !== '' ? ' <a href="' . h($account_url) . '" class="alert-link">' . h(lang('My Account')) . '</a>' : '');
}

/**
 * A one-line, plain-text summary of a product's rich description, for order
 * lines (cart, express order, order view). products.full_description is the
 * operator's page-sized HTML — headings, galleries, embedded styles — and
 * does not belong under a product name in a table row. Style and script
 * bodies are dropped, tags stripped, entities decoded, whitespace collapsed
 * and the result cut at a word boundary. Returns plain text: escape it.
 *
 * @param string $html Rich description
 * @param int    $max  Maximum length in characters, ellipsis included
 * @return string
 */
function pg_sw_item_summary($html, $max = 140)
{
    $text = (string) $html;
    if ($text === '') return '';
    $text = preg_replace('~<(style|script|noscript|template)\b[^>]*>.*?</\1\s*>~is', ' ', $text);
    $text = preg_replace('~<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>~i', ' ', (string) $text);
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim((string) preg_replace('~[\s\x{00A0}]+~u', ' ', $text));
    if ($text === '') return '';
    $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($len <= $max) return $text;
    $cut = function_exists('mb_substr') ? mb_substr($text, 0, $max - 1, 'UTF-8') : substr($text, 0, $max - 1);
    $space = strrpos($cut, ' ');
    if ($space !== false && $space > strlen($cut) * 0.6) $cut = substr($cut, 0, $space);
    return rtrim($cut, " ,.;:-") . "\u{2026}";
}

// Order view trees saved before the starter's card surcharge row carried
// has_surcharge printed "Card surcharge 0,00" on every order. The outermost
// node whose only text-bound token is __order_surcharge, with no
// eo_visible_if of its own, gets has_surcharge; a node that already has a
// condition is left alone, and a node holding another figure too is not the
// row.
function pg_ov_stamp_surcharge_row(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['eo_visible_if']) && (string)$node['props']['_bindings']['eo_visible_if'] !== '') {
        return;
    }
    $marks = _pg_op_subtree_marks($node);
    if (array_keys($marks['tokens']) === array('__order_surcharge')) {
        if (!isset($node['props']) || !is_array($node['props'])) $node['props'] = array();
        if (!isset($node['props']['_bindings']) || !is_array($node['props']['_bindings'])) $node['props']['_bindings'] = array();
        $node['props']['_bindings']['eo_visible_if'] = 'has_surcharge';
        return;
    }
    if (!isset($marks['tokens']['__order_surcharge']) || empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) {
        pg_ov_stamp_surcharge_row($child);
    }
    unset($child);
}

// Order view trees saved before the starter's tax row carried shows_tax printed
// "Tax (VAT) 0,00" in a shop that charges none. The outermost node that holds
// the tax's amount and no other figure, with no eo_visible_if of its own, gets
// shows_tax where it is a line of one label and that amount
// (pg_ov_gift_card_row_from() reads the same line). A table's cell, or an
// amount whose label stands beside it, is left alone: without it the cells
// would shift or the label would stand over nothing.
function pg_ov_stamp_tax_row(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['eo_visible_if']) && (string)$node['props']['_bindings']['eo_visible_if'] !== '') {
        return;
    }
    $marks = _pg_op_subtree_marks($node);
    if (!isset($marks['tokens']['__order_tax'])) return;
    if (count($marks['tokens']) === 1) {
        $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
        if ($tag === 'td' || $tag === 'th' || pg_ov_gift_card_row_from($node) === null) return;
        if (!isset($node['props']['_bindings']) || !is_array($node['props']['_bindings'])) $node['props']['_bindings'] = array();
        $node['props']['_bindings']['eo_visible_if'] = 'shows_tax';
        return;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) {
        pg_ov_stamp_tax_row($child);
    }
    unset($child);
}

// The text bindings (tokens) and control names in a node's subtree.
function _pg_op_subtree_marks($node)
{
    $marks = array('tokens' => array(), 'controls' => array());
    if (!is_array($node)) return $marks;
    if (!empty($node['props']['_bindings']['text'])) $marks['tokens'][(string)$node['props']['_bindings']['text']] = true;
    $name = _pg_member_control_name($node);
    if ($name !== '') $marks['controls'][$name] = true;
    foreach ((array)($node['children'] ?? array()) as $child) {
        $sub = _pg_op_subtree_marks($child);
        $marks['tokens'] += $sub['tokens'];
        $marks['controls'] += $sub['controls'];
    }
    return $marks;
}

// The order view's payment card printed its label over nothing on an order
// that names no payment method. The outermost node that names the method and
// no value of anything but the payment gets has_payment_method; a node that
// already has a condition is left alone.
function pg_ov_stamp_payment_card(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['eo_visible_if']) && (string)$node['props']['_bindings']['eo_visible_if'] !== '') {
        return;
    }
    preg_match_all('/"(__[a-z0-9_]+)"|\^\^(__[a-z0-9_]+)\^\^/', (string)json_encode($node), $found);
    $names = array_unique(array_filter(array_merge($found[1], $found[2])));
    if (!array_intersect($names, array('__payment_method', '__payment_method_pretty'))) return;
    if (!array_diff($names, array('__payment_method', '__payment_method_pretty', '__card_number_masked', '__card_type',
        '__transaction_id', '__installment_count', '__installment_charges', '__installment_per_month'))) {
        if (!isset($node['props']) || !is_array($node['props'])) $node['props'] = array();
        if (!isset($node['props']['_bindings']) || !is_array($node['props']['_bindings'])) $node['props']['_bindings'] = array();
        $node['props']['_bindings']['eo_visible_if'] = 'has_payment_method';
        return;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) {
        pg_ov_stamp_payment_card($child);
    }
    unset($child);
}

// Order view trees saved while the starter's "Shipment Tracking" block stood
// under has_tracking_link hid the number of a parcel whose carrier is not
// known. That block is read as the starter's block of today: every parcel's
// number under has_tracking_code, the link alone under has_tracking_link. A
// block in any other shape is left alone, and so is a tree that already names
// has_tracking_code or __tracking_codes. Pure.
function pg_ov_stamp_tracking_block(&$tree)
{
    if (!is_array($tree) || preg_match('/\bhas_tracking_code\b|\b__tracking_codes\b/', (string)json_encode($tree))) return;
    _pg_ov_stamp_tracking_node($tree);
}

// pg_ov_stamp_tracking_block() for one node and its children.
function _pg_ov_stamp_tracking_node(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
    if (_pg_ov_is_old_tracking_block($node)) {
        $last = count($node['children']) - 1;
        $node['props']['_bindings']['eo_visible_if'] = 'has_tracking_code';
        $node['children'][$last - 1]['props']['_bindings']['text'] = '__tracking_codes';
        $node['children'][$last]['props']['_bindings']['eo_visible_if'] = 'has_tracking_link';
        return;
    }
    foreach ($node['children'] as &$child) {
        _pg_ov_stamp_tracking_node($child);
    }
    unset($child);
}

// Whether a node is the old default block: under has_tracking_link, unbound
// paragraphs (the label), then the number's paragraph and the carrier's link,
// whose text is the carrier's name or its own words.
function _pg_ov_is_old_tracking_block($node)
{
    $bound = function ($part, $bindings) {
        $props = isset($part['props']) && is_array($part['props']) ? $part['props'] : array();
        return (isset($props['_bindings']) ? $props['_bindings'] : array()) == $bindings
            && empty($props['_bindParams']) && empty($props['_bindFormats']);
    };
    $part = function ($child, $kind) {
        return is_array($child) && isset($child['type'], $child['props']['contentType']) && $child['type'] === 'content'
            && $child['props']['contentType'] === $kind && empty($child['children'])
            && strpos((string)json_encode($child), '^^') === false;
    };
    $children = array_values($node['children']);
    if ($children !== $node['children'] || count($children) < 2 || !$bound($node, array('eo_visible_if' => 'has_tracking_link'))) return false;
    $link = array_pop($children);
    $number = array_pop($children);
    foreach ($children as $label) {
        if (!$part($label, 'paragraph') || !$bound($label, array())) return false;
    }
    return $part($number, 'paragraph') && $bound($number, array('text' => '__tracking_code'))
        && $part($link, 'link')
        && ($bound($link, array('href' => '__tracking_link', 'text' => '__tracking_company_name')) || $bound($link, array('href' => '__tracking_link')));
}

// The order view's flags a classic view order layout reads once it is
// converted (layout_convert.php): the billing address's optional lines,
// the PO number, tax exemption and its note, gift card discount and custom fields of
// $order (the orders row with the columns of pg_sw_entity_order_read()
// merged in), and whether a line shows its shipped quantity ($shipped).
// Pure.
function pg_ov_layout_flags(array $order, $shipped)
{
    $text = function ($key) use ($order) {
        return isset($order[$key]) && is_scalar($order[$key]) ? trim((string)$order[$key]) : '';
    };
    return array(
        'billing_has_company'    => $text('billing_company') !== '',
        'billing_has_address_2'  => $text('billing_address_2') !== '',
        'billing_has_fax'        => $text('billing_fax_number') !== '',
        'has_po_number'          => $text('po_number') !== '',
        'is_tax_exempt'          => !empty($order['tax_exempt']),
        'has_vat_note'           => $text('vat_note') !== '',
        'has_gift_card_discount' => (int)$text('gift_card_discount') > 0,
        'shows_custom_field_1'   => $text('custom_field_1_label') !== '' && $text('custom_field_1') !== '',
        'shows_custom_field_2'   => $text('custom_field_2_label') !== '' && $text('custom_field_2') !== '',
        'shows_shipped_quantity' => (bool)$shipped,
    );
}

// Whether the widget tree's JSON names a flag of pg_ov_layout_flags() (its
// extra reads are made only then).
function pg_ov_layout_flags_named($tree_json)
{
    foreach (array_keys(pg_ov_layout_flags(array(), false)) as $flag) {
        if (strpos((string)$tree_json, '"' . $flag . '"') !== false) return true;
    }
    return false;
}

// Render an 'order_view' system widget. Reads a single completed order via
// $_GET['order_id'] (or ?oid=) and iterates order_items in loop_area.
// Security: order must belong to the currently logged-in user (orders.user).
//
// ── ORDER STATIC TOKENS ────────────────────────────────────────────────────
//   ^^__order_id^^              numeric order ID (orders.id)
//   ^^__order_no^^              order number (orders.order_number)
//   ^^__order_date^^            formatted per cfg.date_format
//   ^^__order_status^^          raw status text
//   ^^__order_status_text^^     the status as the badge shows it ("Awaiting
//                               Payment" for an unpaid bank transfer)
//   ^^__order_status_stage^^    complete|pending|shipped|cancelled|refunded|default
//                               (_pg_order_status_stage()); the status badge part
//                               draws one badge per stage (widgets_parts.php)
//   ^^__order_total^^           formatted with currency symbol
//   ^^__order_subtotal^^        formatted
//   ^^__order_discount^^        formatted
//   ^^__order_tax^^             formatted; "... included" where the prices hold it
//   ^^__order_shipping^^        formatted (shipping cost)
//   ^^__order_surcharge^^       formatted (card surcharge)
//   ^^__order_item_count^^      # of distinct line items
//   ^^__order_unit_count^^      total units across all items
//   ^^__order_notes^^           the buyer's note (nl2br'd)
//
//   ^^__payment_method^^        raw key (Credit/Debit Card / PayPal Express / Offline)
//   ^^__payment_method_pretty^^ localised label
//   ^^__card_number_masked^^    masked PAN ("4111********1111"); '' when not resolvable
//                               visibility flag: has_card_number
//   ^^__card_type^^             card brand as stored (Visa / MasterCard / …)
//                               visibility flag: has_card_type
//   ^^__transaction_id^^        gateway transaction ref
//   ^^__special_offer_code^^    applied coupon
//
//   Billing (orders.billing_*):
//     __billing_first_name, __billing_last_name, __billing_name,
//     __billing_salutation, __billing_company, __billing_email, __billing_phone,
//     __billing_address_1, __billing_address_2, __billing_city, __billing_state,
//     __billing_zip, __billing_country,
//     __billing_full_address (one-liner CSV), __billing_address_html (<br>-joined)
//
//   Shipping (first ship_to row):
//     __shipping_first_name, __shipping_last_name, __shipping_name,
//     __shipping_company, __shipping_phone, __shipping_address_1,
//     __shipping_address_2, __shipping_city, __shipping_state, __shipping_zip,
//     __shipping_country, __shipping_full_address, __shipping_address_html,
//     __shipping_method, __arrival_date, __has_shipping (1/0)
//
//   Tracking (parcel numbers, from shipping_tracking_numbers):
//     __tracking_code          first parcel's number (raw)
//     __tracking_codes         every parcel: number, carrier, linked when known
//     __tracking_link          first parcel's carrier page (empty when unknown)
//     __tracking_company_name  first parcel's carrier ("Yurtiçi Kargo" etc.)
//     visibility flags: has_tracking_code, has_tracking_link
//     Carrier from the parcel, then the shipping method (its carrier, else
//     its code: pg_shipment_methods()), then the site's default
//     (the ECOMMERCE_DEFAULT_TRACKING_PROVIDER define), then the number's own
//     shape (pg_shipping_carrier); the keys are those of pg_shipping_carriers().
//     Known: yurtici | surat | aras | mng | ptt | ups | fedex | usps
//     NOT orders.tracking_code - that is the campaign code the visitor
//     arrived with, and was shown here as a parcel number until 2026.4.4.
//
//   Timeline (order lifecycle event list): the order.steps list
//     (widgets_lists_order.php); a layout binding the old __timeline token
//     is given the timeline part (widgets_parts.php).
//     visibility flag: has_timeline (true when at least one event has a timestamp)
//     Events emitted only when their timestamps are real (no hollow rows).
//
//   Legal documents (copies kept at checkout, includes/fn/legal_documents.php):
//     __legal_preinfo_url      the pre-information form's kept copy
//     __legal_contract_url     the distance sales contract's kept copy
//     __legal_kvkk_url         the KVKK copy: the notice the checkout linked
//                              and the consent sentence, whether it was given
//     visibility flags: has_legal_documents, has_legal_preinfo,
//                       has_legal_contract, has_legal_kvkk
//     Empty in the receipt e-mail (it attaches the copies). A layout that
//     binds no link gets a card listing them after the widget; one that
//     binds a document link but not the KVKK copy gets that line in a card
//     of its own.
//     __withdrawal_deadline    last day of the right of withdrawal (the legal
//                              period from the last delivery; date text)
//     visibility flags: has_withdrawal_deadline, withdrawal_deadline_firm,
//     withdrawal_deadline_estimated, withdrawal_ended (the last three never
//     two at once). None in the receipt e-mail; the card after the widget
//     carries the line when the layout does not bind the token.
//
//   Invoice print:
//     __order_invoice_pdf_url  URL to customer-facing printable invoice endpoint
//     visibility flag: can_print_invoice (true only for the logged-in owner)
//
//   Returns (includes/fn/returns.php, posted to order_return.php):
//     __returns                the order's return requests with their status (HTML)
//     __return_form            the request form (HTML); '' when none may be made
//     visibility flags: show_returns, can_request_return, has_returns
//     Signed-in owner only; asking needs pg_customer_returns_on(). A
//     layout that places neither token gets both after the widget.
//
//   Proofs of the order's lines (includes/fn/order_proofs_buyer.php): the list
//     order.proofs; visibility flag: has_proofs. Signed-in owner only.
//
//   Withdrawals stated online (includes/fn/withdrawal_told.php): the list
//     order.withdrawals; visibility flag: has_withdrawals. Signed-in owner
//     only. A layout without the list gets its card after the widget.
//
//   What the order brought beside its lines (includes/fn/widgets_order_told.php):
//     __new_account_email      the account the order opened, on the receipt only
//     __new_account_set_password_url  its set password link, for the customer
//     __access_waiting_text    what was bought is not open yet
//     __no_renewal_text        the subscription will not renew by itself
//     __access_return_url      the page the buyer was refused at before
//     visibility flags: has_new_account, has_set_password_link,
//                       has_access_waiting, has_no_renewal, has_access_return
//     A layout that places none of them gets one block above the order; so
//     does the membership's line without ^^__item_member_line^^ in the row,
//     and a bundle's contents without ^^__item_contents^^, a deposit's
//     booking without ^^__item_booking^^, and the reserved events without
//     ^^__item_event_name^^ or ^^__item_event_date^^.
//
//   Legacy (kept for backward compat):
//     __shipping_address — same as __shipping_full_address (or billing fallback)
//
// ── ITEM LOOP TOKENS (per order_items row) ────────────────────────────────
//   ^^__item_id^^               order_items.id
//   ^^__item_name^^             oi.product_name
//   ^^__item_number^^           oi.product_name (products.name = Product ID / SKU)
//   ^^__item_short_description^^ products.short_description (preferred display name)
//   ^^__item_description^^      products.full_description
//   ^^__item_summary^^          plain one-line summary of full_description
//   ^^__item_image^^            absolute image URL
//   ^^__item_image_alt^^        alt text (short_description ?: name)
//   ^^__item_qty^^              quantity
//   ^^__item_price^^            unit price, formatted
//   ^^__item_original_price^^   the unit price an offer lowered, formatted; empty when none did
//   ^^__item_total^^            line total, formatted
//   ^^__item_url^^              detail page link (products.address_name)
//   ^^__item_ship_to^^          per-item shipping address summary (one-liner)
//   ^^__item_member_line^^      member number and where the membership is open (HTML)
//   ^^__item_contents^^         "Contents: 2 × …", what a bundle held when it was sold
//   ^^__item_booking^^          the booking a deposit holds: service, day, hour, person, status
//
// Note: while the shop is off (ECOMMERCE) an order is drawn without Cancel,
// whose endpoint refuses then; a shop that holds no placed order returns empty
// (pg_shop_off_order_drawn()). With no order id, no such
// order, or an order that is not the visitor's, the widget draws the not-found
// message with a My Account link and the page answers 404 with noindex
// (pg_sw_item_missing()).
function _render_system_widget_order_view($tree_json, $widget_id, $cfg = array())
{
    pg_widget_load('cart_lists');
    pg_widget_load('express_order');
    pg_widget_load('order_lists');
    pg_widget_load('part_forms');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';
    // Messages: liveform 'order_receipt', as on the legacy receipt page.
    // This widget posts no form of its own; an unnamed node would take the
    // messages of a form beside it (the footer's sign-up form among them).
    _pg_inject_messages_node($tree_decoded, 'order_receipt');

    // NOTE: split + render are DEFERRED to AFTER order data is fetched and
    // visibility bindings are applied. Otherwise nodes with
    // `_bindings.eo_visible_if='has_X'` would render BEFORE we know whether
    // the order actually has X (e.g. the Shipping Address card on a digital
    // order, the Order Notes card when the order has no notes).

    $output_base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';

    // Currency symbol: cfg overrides site constant
    $currency_symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
    if (!empty($cfg['currency_symbol']) && is_string($cfg['currency_symbol'])) {
        $currency_symbol = $cfg['currency_symbol'];
    }

    // Date format from cfg (validates against safe whitelist)
    // One of the widget's formats, or empty for the site's own
    // (pg_sw_default_date_format()).
    $date_format_choice = (isset($cfg['date_format']) && in_array($cfg['date_format'], array('d.m.Y', 'Y-m-d', 'd M Y')))
                           ? $cfg['date_format'] : '';
    $date_format     = ($date_format_choice !== '') ? $date_format_choice : pg_sw_default_date_format('date');
    // The time beside a chosen format is the one the page's own format has.
    $time_format     = substr(pg_sw_default_date_format('date and time'), strlen(pg_sw_default_date_format('date')));
    $datetime_format = $date_format . $time_format;
    // 'd M Y' spells the month out; the name itself comes from lang() so it
    // follows the site language, not date()'s always-English output.
    $use_long_month  = ($date_format === 'd M Y');

    // Not-found message from cfg
    $not_found_message = (!empty($cfg['not_found_message']) && is_string($cfg['not_found_message']))
                             ? $cfg['not_found_message'] : lang('The order could not be found.');

    // Get order ID from URL — support both ?order_id= and ?oid=. An order
    // receipt e-mail names its order in the call (pg_sw_render_context()).
    $order_id = 0;
    $sw_ctx         = pg_sw_render_context();
    $email_order_id = (!empty($sw_ctx['email']) && !empty($sw_ctx['order_id'])) ? (int)$sw_ctx['order_id'] : 0;
    if ($email_order_id > 0) {
        $order_id = $email_order_id;
    } elseif (!empty($_GET['order_id']) && is_numeric($_GET['order_id'])) {
        $order_id = (int)$_GET['order_id'];
    } elseif (!empty($_GET['oid']) && is_numeric($_GET['oid'])) {
        $order_id = (int)$_GET['oid'];
    } elseif (!empty($_GET['id']) && is_numeric($_GET['id'])) {
        // The legacy my account screen and the my account widget's order
        // history link with ?id=, the legacy view order page's parameter.
        $order_id = (int)$_GET['id'];
    }

    $shop_off = pg_shop_off();
    $shop_orders = pg_shop_part_open('orders');
    // The checkout sends the receipt e-mail before the session names the order
    // as completed, so the e-mail counts as asking for its own order.
    if (!pg_shop_off_order_drawn($order_id, ($email_order_id > 0) ? $email_order_id : ($_SESSION['ecommerce']['completed_order_id'] ?? 0))) return '';

    // No order to show (no id, no such order, or not this visitor's). A tree
    // that places ^^__not_found_message^^ draws its own empty state; any
    // other tree came out as a page of headings with nothing under them, or
    // as nothing at all, so it shows the message through its message area.
    // Every way here answers 404 (nothing in an e-mail or an SEO pass).
    $render_not_found = function () use ($tree_decoded, $not_found_message) {
        pg_sw_item_missing(true);
        if (strpos(pg_sw_cond_tree_json($tree_decoded), '__not_found_message') === false) {
            $acct_url = _pg_acct_page_url(0, 'my account');
            return _pg_sw_render_message_only($tree_decoded, 'order_view',
                pg_sw_order_not_found_message_html($not_found_message, $acct_url), 'warning');
        }
        $split_empty = _split_widget_tree($tree_decoded);
        if ($split_empty['loop_children'] === null) {
            $rendered = trim(_render_tree_node($tree_decoded, 0, 0));
        } else {
            $rendered = trim(_render_tree_node($split_empty['static_tree'], 0, 0));
        }
        $rendered = str_replace('^^__not_found_message^^', h($not_found_message), $rendered);
        return pg_sw_sweep_tokens($rendered);
    };

    if ($order_id <= 0) {
        return $render_not_found();
    }

    // A visitor who is not signed in signs in first and comes back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    pg_order_sign_in_first($order_id);

    $oid_esc = e($order_id);

    // Fetch order — comprehensive column list. Tokens map 1:1 so designers
    // can drop ^^__order_X^^ anywhere without going back to the docs.
    // Security: verify the order belongs to the current logged-in user
    // (orders.user_id is the FK to users — initialize_order() maintains it).
    //
    // `notes` (pg_order_note()) and `member_id`, which lives on `contacts`,
    // are read on their own, so the widget also draws while an update has yet
    // to run its steps, and without a contact row. The base SELECT below
    // contains ONLY columns guaranteed by the legacy schema
    // (data/backups/*/sql.sql).
    // The visitor's own orders only: the sample account of a Preview (id 0)
    // owns none.
    $current_user_id = pg_preview_as_viewer()['id'];
    $order = db_item(
        "SELECT id, order_number, order_date, status,
                billing_first_name, billing_last_name, billing_company,
                billing_email_address, billing_phone_number, billing_salutation,
                billing_address_1, billing_address_2,
                billing_city, billing_state, billing_zip_code, billing_country,
                subtotal, discount, tax, shipping, surcharge, total,
                payment_method, transaction_id, special_offer_code,
                gift_card_discount, payment_installment, installment_charges,
                reference_code, tracking_code,
                card_type, card_number,
                user_id, contact_id
         FROM orders
         WHERE id = '$oid_esc'
         LIMIT 1"
    );

    if (!$order) {
        return $render_not_found();
    }

    // A counter sale belongs to its buyer: its user_id is the cashier.
    $order['user_id'] = pg_order_rights_user_id($order);
    $order['transaction_id'] = pg_payment_unanswered_shown($order['transaction_id']);

    // Order ids are sequential, so an arbitrary visitor must never see an order.
    // Only the logged-in owner, or the visitor whose session just completed
    // this order (guest checkout stores user_id = 0 and submit_order.php
    // redirects to the thank-you page with ?order_id=N), may see it.
    $is_owner = ($current_user_id > 0 && (int)$order['user_id'] === $current_user_id);
    $just_completed = ((int)($_SESSION['ecommerce']['completed_order_id'] ?? 0) === (int)$order['id']);
    // The receipt e-mail goes to the order's own billing address.
    $is_receipt_mail = ($email_order_id > 0 && $email_order_id === (int)$order['id']);
    if (!$is_owner && !$just_completed && !$is_receipt_mail) {
        // No logged-in owner and not the order this session just placed:
        // the same answer as a missing order, so ids cannot be probed.
        return $render_not_found();
    }

    // Resolve member_id via contacts table (orders.contact_id → contacts.id).
    // Defensive: missing contact row returns empty, never fatals.
    $member_id = '';
    if (!empty($order['contact_id'])) {
        $member_id = (string)db_value("SELECT member_id FROM contacts WHERE id = '" . (int)pg_contact_since_rows('orders', array($order))[0]['contact_id'] . "' LIMIT 1");
    }

    // The buyer's note.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
    $order_notes = pg_order_note($order['id']);

    // Money formatter — reused everywhere so currency symbol + locale are consistent.
    // VISITOR_CURRENCY_SYMBOL is sometimes stored as an HTML entity (e.g. "&#8378;"
    // for ₺) — when the formatted string is later h()'d in the per-item token
    // map, the leading "&" gets escaped to "&amp;" and visitors see raw
    // "&#8378;499.95" text. Decode once here so the symbol is always a real
    // Unicode glyph by the time it hits h(). ENT_QUOTES | ENT_HTML5 covers
    // numeric (&#8378;), hex (&#x20BA;), and named (&#nbsp;) entities.
    $currency_symbol = html_entity_decode((string)$currency_symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // A placed order is a record: its amounts print in the currency the order
    // is kept in, as on its printed summary, whatever currency the visitor
    // picked. The widget's own symbol stands for the base currency's.
    $order_charged = pg_order_kept_in($order['id']);
    $order_symbol = (!empty($cfg['currency_symbol']) && is_string($cfg['currency_symbol']))
        ? $currency_symbol
        : html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $fmt_money = function ($cents) use ($order_charged, $order_symbol) {
        return pg_order_money($order_charged, (int)$cents, $order_symbol);
    };

    // 'YYYY-MM-DD' → display string, honouring cfg.date_format (including the
    // Turkish long-month variant). Used by the read-only gift-card block; kept
    // next to $fmt_money so both formatters are defined before the item loop.
    $fmt_gc_date = function ($ymd) use ($use_long_month, $date_format) {
        $ts = strtotime((string)$ymd);
        if ($ts <= 0) return '';
        if ($use_long_month) {
            return date('d', $ts) . ' ' . pg_widget_month_name(date('n', $ts)) . ' ' . date('Y', $ts);
        }
        return date($date_format, $ts);
    };

    // Build addresses — full one-line (legacy) AND per-line variants
    // (each on its own paragraph for cleaner designer composition).
    $billing_name = pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country']);
    // The address names the country in the site language; the
    // __billing_country token keeps the stored code.
    $billing_full_parts = pg_address_lines(array(
        'name' => $billing_name, 'country_label' => pg_geo_country_label_site($order['billing_country']),
    ) + pg_address_of($order, 'billing_'));
    $billing_full_address = implode(', ', $billing_full_parts);

    // Multi-line variant — designer can drop ^^__billing_address_html^^ to get
    // a pre-formatted <br>-separated address (Bootstrap-friendly).
    $billing_address_html = implode('<br>', array_map('h', $billing_full_parts));

    // Shipping address — pull the FIRST ship_to row for this order (most
    // single-recipient orders have exactly one). Multi-recipient orders fall
    // back to this for the top-level summary; per-item shipping is exposed
    // in the loop via __item_ship_to. shipping_method NAME comes from the
    // JOIN with shipping_methods (ship_tos.shipping_method_id → fk).
    $ship_to = db_item(
        "SELECT ship_tos.first_name, ship_tos.last_name, ship_tos.company,
                ship_tos.phone_number, ship_tos.address_1, ship_tos.address_2,
                ship_tos.city, ship_tos.state, ship_tos.zip_code, ship_tos.country,
                ship_tos.arrival_date" . (pg_ship_to_district_ready() ? ", ship_tos.district" : "") . pg_sw_entity_select('ship_to', 'ship_tos') . ",
                ship_tos.shipping_method_id, shipping_methods.name AS shipping_method
         FROM ship_tos
         LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
         WHERE ship_tos.order_id = '$oid_esc' AND ship_tos.complete = 1
         ORDER BY ship_tos.id ASC
         LIMIT 1"
    );
    if (!is_array($ship_to)) $ship_to = array();
    $shipping_name = pg_person_name($ship_to['first_name'] ?? '', $ship_to['last_name'] ?? '', $ship_to['country'] ?? '');
    $shipping_full_parts = pg_address_lines(array(
        'name' => $shipping_name, 'country_label' => pg_geo_country_label_site($ship_to['country'] ?? ''),
    ) + $ship_to);
    $shipping_full_address = implode(', ', $shipping_full_parts);
    $shipping_address_html = implode('<br>', array_map('h', $shipping_full_parts));
    $has_shipping = !empty($ship_to);
    if ($has_shipping) $ship_to['shipping_method'] = pg_ov_shipping_method_text($ship_to);

    // Legacy ^^__shipping_address^^ token: prefer the real shipping address
    // when a ship_to row exists; fall back to billing for digital orders.
    $shipping_address = $has_shipping ? $shipping_full_address : $billing_full_address;

    // Format order date using configured format.
    // orders.order_date is stored as a unix timestamp (int), NOT a datetime
    // string — see submit_order.php:3734 ($order_date = time()). Earlier
    // code used strtotime() which returns false for raw int strings, so the
    // formatted date silently came out empty. Cast directly to int instead.
    $order_date_ts = (int)$order['order_date'];
    if ($order_date_ts > 0) {
        if ($use_long_month) {
            $order_date = date('d', $order_date_ts) . ' ' . pg_widget_month_name(date('n', $order_date_ts)) . ' ' . date('Y', $order_date_ts);
        } else {
            $order_date = date($date_format, $order_date_ts);
        }
    } else {
        $order_date = '';
    }

    // Status badge — the TEXT comes from the order, the LOOK comes from the
    // designer: the status badge part draws one badge per lifecycle stage,
    // each with its own classes (widgets_parts.php).
    //
    // paid_at came with the 2026.4.4 upgrade, so it is probed like the other
    // optional columns and read once here; the timeline below reuses it.
    static $_order_view_has_paid_at_col = null;
    if ($_order_view_has_paid_at_col === null) {
        $_order_view_has_paid_at_col = pg_schema_has('orders', 'paid_at');
    }
    $paid_at_ts = 0;
    if ($_order_view_has_paid_at_col) {
        $paid_at_ts = (int)db_value("SELECT paid_at FROM orders WHERE id = '$oid_esc' LIMIT 1");
    }
    $order['paid_at'] = $paid_at_ts;
    // A part the gift cards left unpaid keeps the order awaiting payment too.
    $order['gift_card_short'] = pg_order_gift_card_short_ready()
        ? (int)db_value("SELECT gift_card_short FROM orders WHERE id = '$oid_esc' LIMIT 1")
        : 0;
    // Whose rest that is: an exchange's difference holds back the step
    // "Payment Received" (pg_sw_order_paid_step_ts()).
    $order['follows_kind'] = pg_schema_has('orders', 'follows_kind')
        ? (string)db_value("SELECT follows_kind FROM orders WHERE id = '$oid_esc' LIMIT 1")
        : '';

    // A complete bank transfer order whose money has not arrived reads as
    // "awaiting payment" ("partially paid" once a part came) to the customer,
    // not as complete: the status text is
    // replaced and the badge takes the pending colour, while orders.status
    // itself stays what it is.
    // The customer reads the status in the site's language, never the
    // stored key; the colour comes from the key.
    // The printed order summary asks the same function
    // (includes/fn/order_summary_sheet.php).
    $_ov_state    = pg_order_customer_state_of($order);
    $status_text  = $_ov_state['text'];
    $status_stage = $_ov_state['stage'];

    // Fetch order items — much richer column set. address_name lets designers
    // link to the product detail page; short/full description give them a
    // choice of display name; ship_to_id resolves via JOIN for per-item
    // shipping address.
    //
    // Note: order_items has NO item_number / sku column. The SKU is the
    // product's "Product ID / SKU" (products.name), copied into
    // order_items.product_name when the order is placed; __item_number
    // carries it so the token name stays familiar to designers.
    // products.code is the product's image-slider template (HTML), never
    // an identifier, so it is not selected here.
    // p.form / p.form_name / p.form_quantity_type / p.gift_card drive the
    // per-row READ-ONLY blocks below: a product carrying an order form shows
    // what the visitor typed at checkout, a gift card shows the recipient
    // details. Both are output-only here — the order is already placed.
    // The line's and its product's allow-listed values
    // (pg_sw_entity_fields('order_line') and 'product'), read only when the
    // tree names one.
    $_ov_tree_cond  = pg_sw_cond_tree_json($tree_decoded);
    $_ov_line_want  = pg_sw_entity_wanted('order_line', $_ov_tree_cond);
    $_ov_prod_want  = pg_sw_entity_wanted('product', $_ov_tree_cond);
    $_ov_entity_sql = ($_ov_line_want ? pg_sw_entity_select('order_line', 'oi') : '')
                    . ($_ov_prod_want ? pg_sw_entity_select('product', 'p') : '');
    $_ov_entity_ctx = array(
        'currency_symbol' => $currency_symbol,
        'order_symbol'    => $order_symbol,
        'format_stamp'    => function ($ts) use ($fmt_gc_date) { return $fmt_gc_date(date('Y-m-d', $ts)); },
    );
    $_ov_line_preorder = pg_order_item_preorder_ready();
    $item_rows = db_items(
        "SELECT oi.id AS item_id, oi.product_name,
                oi.quantity, oi.price, oi.discounted_by_offer, oi.ship_to_id,
                p.price AS product_price, p.id AS product_id, p.address_name, p.enabled AS product_enabled, p.image_name,
                " . pg_order_line_title_sql('oi', 'p') . " AS short_description, p.full_description,
                p.form AS product_has_form, p.form_name, p.form_quantity_type,
                p.gift_card AS product_is_gift_card,
                p.inventory, " . pg_stock_web_sql('p', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('p', pg_product_preorder_ready()) . pg_preorder_line_select_sql('oi', $_ov_line_preorder) . $_ov_entity_sql . ",
                st.first_name AS st_first_name, st.last_name AS st_last_name,
                st.address_1 AS st_address_1, st.city AS st_city,
                st.state AS st_state, st.zip_code AS st_zip, st.country AS st_country" . (pg_ship_to_district_ready() ? ", st.district AS st_district" : "") . "
         FROM order_items oi
         LEFT JOIN products p ON oi.product_id = p.id
         LEFT JOIN ship_tos st ON oi.ship_to_id = st.id
         WHERE oi.order_id = '$oid_esc'
         ORDER BY oi.id ASC"
    );

    $items = array();
    $_ov_today = pg_preorder_today();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
    $_ov_gone = pg_order_lines_not_coming($order_id);
    // The price before an offer is looked up only for a design that shows it.
    $_ov_was_named = strpos($tree_json, '__item_original_price') !== false;
    // The page a line's product opens on, as the cart links it.
    $_ov_detail_page = pg_sw_catalog_detail_page_name(0);
    if (is_array($item_rows)) {
        // No picture whose file was deleted, asked once for the order.
        $item_rows = pg_shop_rows_pictures($item_rows, 'product_id');
        foreach ($item_rows as $r) {
            $qty        = (int)$r['quantity'];
            $unit_cents = (int)$r['price'];
            $line_cents = $unit_cents * $qty;
            $was_cents  = $_ov_was_named
                ? pg_sw_order_item_was_minor($order, $r, $order_charged['charged_currency'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')
                : null;

            $image_url = pg_product_picture_url($r['image_name'] ?? '', $output_base);

            // The product's detail page link (pg_sw_order_item_url()).
            $item_url = pg_sw_order_item_url($r['address_name'] ?? '', !empty($r['product_enabled']), $_ov_detail_page, $output_base);

            // Per-item shipping summary (compact one-liner for the loop row),
            // its city line and country as the recipient's address writes them.
            $r['st_country_label'] = pg_geo_country_label_site($r['st_country'] ?? '');
            $item_ship_to = pg_sw_list_order_item_ship_to($r);

            // Raw: the loop escapes them, the items list's pass does too.
            $item_entity = array();
            if ($_ov_line_want) $item_entity += pg_sw_entity_values('order_line', pg_sw_entity_order_line_event($r), $_ov_entity_ctx);
            if ($_ov_prod_want) $item_entity += pg_sw_entity_values('product', !empty($r['product_id']) ? $r : null, $_ov_entity_ctx);

            $items[] = array(
                'id'                => (int)$r['item_id'],
                'product_id'        => (int)($r['product_id'] ?? 0),
                'name'              => (string)$r['product_name'],
                // What the visitor typed into the product's order form at
                // checkout, and a gift card's recipient details: read only
                // when the layout lists them (order.item_forms,
                // order.item_gift_cards), drawn as printed values.
                'has_form'          => !empty($r['product_has_form']),
                'form_name'         => trim((string)($r['form_name'] ?? '')),
                'form_quantity_type' => (string)($r['form_quantity_type'] ?? ''),
                'is_gift_card'      => !empty($r['product_is_gift_card']),
                'has_form_data'     => false,
                'has_gift_card'     => false,
                'item_number'       => (string)$r['product_name'],  // Product ID / SKU
                'short_description' => pg_product_store_name($r['short_description'], $r['product_name']),
                'full_description'  => (string)($r['full_description'] ?? ''),
                'qty'               => $qty,
                'unit_cents'        => $unit_cents,
                'line_cents'        => $line_cents,
                'unit_price'        => $fmt_money($unit_cents),
                'original_price'    => $was_cents !== null ? $fmt_money($was_cents) : '',
                'line_total'        => $fmt_money($line_cents),
                'image'             => $image_url,
                'url'               => $item_url,
                'ship_to'           => $item_ship_to,
                'ship_to_id'        => (int)$r['ship_to_id'],
                // "Pre-order, ships from <date>" when the line was sold on
                // pre-order (its stored date, includes/fn/preorder.php) and
                // still to come, else ''.
                'preorder_label'    => pg_order_gift_card_label_with(
                    isset($_ov_gone[(int) $r['item_id']]) ? '' : pg_preorder_order_line_label($r, $_ov_today, $_ov_line_preorder),
                    $_ov_cards_waiting = $_ov_cards_waiting ?? pg_order_gift_card_waiting_labels((int) $order_id),
                    $r['item_id']),
                'entity'            => $item_entity,
            );
        }
    }

    // Payment method — translate common machine keys to friendly labels.
    // Computed here (rather than later, with $static_values) so it can
    // feed the visibility-binding context below.
    // An order with nothing to pay names none.
    $payment_method_raw = pg_order_payment_method_shown($order);
    $payment_method_pretty = $payment_method_raw;
    $pm_pretty_map = array(
        'Credit/Debit Card' => lang('Credit/Debit Card'),
        'PayPal Express'    => 'PayPal',
        'Offline'           => lang('Bank Transfer / Wire'),
        // The value checkout stores; shown with the label the checkout
        // offered it under (lang() of the method name).
        'Offline Payment'   => lang('Offline Payment'),
    );
    if (isset($pm_pretty_map[$payment_method_raw])) {
        $payment_method_pretty = $pm_pretty_map[$payment_method_raw];
    }
    // "Bank transfer" when the buyer is told the shop's account.
    $payment_method_pretty = pg_transfer_order_name($payment_method_pretty, (int)$order['id']);
    // An order put on the customer's account (ERP, 10.60) is stored as an
    // offline payment and says what it was.
    if (($payment_method_raw === 'Offline Payment')
        && function_exists('waf_table_has_column') && waf_table_has_column('orders', 'erp_on_account')
        && ((int)db_value("SELECT erp_on_account FROM orders WHERE id = '$oid_esc' LIMIT 1") === 1)) {
        $payment_method_pretty = lang('Put on account');
    }

    // Masked card number — shown under the payment method so the customer can
    // tell WHICH card they paid with when they hold several. Resolution rules
    // (already-masked / encrypted / plaintext) live in the shared helper so
    // this widget behaves identically to the legacy receipt. Empty string when
    // nothing can be safely displayed — the surrounding block should be wired
    // to the `has_card_number` visibility flag rather than rendering a label
    // with no value after it.
    $card_number_masked = _pg_mask_order_card_number((string)$order['card_number']);
    $card_type_str      = trim((string)$order['card_type']);

    // Arrival date / shipping method from ship_to (when present) — also
    // hoisted up here so visibility binding can know about it.
    $arrival_date_str = '';
    if (!empty($ship_to['arrival_date']) && $ship_to['arrival_date'] !== '0000-00-00') {
        $ad_ts = strtotime((string)$ship_to['arrival_date']);
        if ($ad_ts > 0) $arrival_date_str = $use_long_month
            ? date('d', $ad_ts) . ' ' . pg_widget_month_name(date('n', $ad_ts)) . ' ' . date('Y', $ad_ts)
            : date($date_format, $ad_ts);
    }

    // ── Tracking numbers ──────────────────────────────────────────────
    // The parcel numbers, from shipping_tracking_numbers - the table the
    // order screen, the printed order and the account screen all read, one
    // row per parcel, hanging off the ship_to. An order can go to several
    // addresses and an address can take several parcels, so this is a list.
    //
    // It used to be orders.tracking_code, which is the campaign code the
    // visitor arrived with (the ?t= parameter, stored beside the utm_*
    // fields) and never a carrier's number. The customer was shown their
    // campaign code as a parcel number, under a link to a courier that had
    // never heard of it.
    //
    // Since 11.0.20 the row holds the carrier and the link the panel, the API
    // or a marketplace saved; they win, as on the order screen. Without them
    // the carrier comes from the shipping method the customer chose (its
    // carrier, else its code: pg_shipment_methods()), failing
    // that from the carrier the site names for the whole shop
    // (ECOMMERCE_DEFAULT_TRACKING_PROVIDER), and failing that from the number's
    // own shape (pg_sw_order_parcels(), pg_shipment_view()).
    $tracking_columns = pg_shipment_rows_ready()
        ? ', shipping_tracking_numbers.carrier, shipping_tracking_numbers.tracking_url, shipping_tracking_numbers.status, shipping_tracking_numbers.status_at, shipping_tracking_numbers.shipped_at, shipping_tracking_numbers.delivered_at, shipping_tracking_numbers.source'
        : '';

    $tracking_rows = db_items("SELECT shipping_tracking_numbers.number,
            shipping_tracking_numbers.ship_to_id" . $tracking_columns . "
        FROM shipping_tracking_numbers
        WHERE (shipping_tracking_numbers.order_id = '$oid_esc')
            AND (TRIM(shipping_tracking_numbers.number) != '')
        ORDER BY shipping_tracking_numbers.id ASC");

    $tracking_rows = is_array($tracking_rows) ? $tracking_rows : array();
    $tracking_parcels = pg_sw_order_parcels($tracking_rows, pg_shipping_default_carrier(), pg_shipment_methods(array_column($tracking_rows, 'ship_to_id')));

    // The first parcel answers the singular tokens, which is what a one-parcel
    // order - nearly all of them - needs; __tracking_codes carries the rest.
    $tracking_code_str      = isset($tracking_parcels[0]) ? $tracking_parcels[0]['number'] : '';
    $tracking_link          = isset($tracking_parcels[0]) ? $tracking_parcels[0]['url'] : '';
    $tracking_company_label = isset($tracking_parcels[0]) ? $tracking_parcels[0]['carrier'] : '';

    // Every parcel as one block: the number, linked when the carrier is known.
    $tracking_codes_html = '';

    foreach ($tracking_parcels as $parcel) {
        $shown = h($parcel['number']);
        if ($parcel['carrier'] !== '') {
            $shown .= ' <span class="text-muted">(' . h($parcel['carrier']) . ')</span>';
        }
        if ($parcel['url'] !== '') {
            $shown = '<a href="' . h($parcel['url']) . '" target="_blank" rel="noopener">' . $shown . '</a>';
        }
        $tracking_codes_html .= ($tracking_codes_html === '' ? '' : '<br>') . $shown;
    }

    // ── Timeline events ───────────────────────────────────────────────
    static $_order_view_has_cancelled_at_col = null;
    if ($_order_view_has_cancelled_at_col === null) {
        $_order_view_has_cancelled_at_col = pg_schema_has('orders', 'cancelled_at');
    }
    $cancelled_at_ts = 0;
    $cancellation_reason = '';
    if ($_order_view_has_cancelled_at_col) {
        // cancellation_reason arrived in the same upgrade as cancelled_at, so
        // one probe covers both.
        $_cancel_row = db_item("SELECT cancelled_at, cancellation_reason FROM orders WHERE id = '$oid_esc' LIMIT 1");
        if (is_array($_cancel_row)) {
            $cancelled_at_ts     = (int)$_cancel_row['cancelled_at'];
            $cancellation_reason = trim((string)($_cancel_row['cancellation_reason'] ?? ''));
        }
    }
    // A step says Shipped or Delivered only when a record backs it: a
    // numbered parcel that left the shop (pg_shipment_left_shop(): a bought
    // label alone did not) or a shipped quantity for Shipped, every parcel's
    // delivered_at for Delivered (pg_shipment_timeline_steps()). Without one
    // the checkout estimate stays an estimate, even after its day has passed.
    // A multi-recipient order is shipped when the first address goes out and
    // delivered when the last parcel arrives with nothing left to ship.
    // An address announced as delivered stays so, whatever is sent on it since
    // (pg_delivery_told()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
    $st_dates = db_items(
        "SELECT id, first_name, last_name, ship_date, delivery_date, " . pg_delivery_told_column() . " FROM ship_tos
         WHERE order_id = '$oid_esc'
           AND complete = 1
         ORDER BY id ASC"
    );
    $st_line_rows = db_items(
        "SELECT ship_to_id, quantity, shipped_quantity, show_shipped_quantity
         FROM order_items
         WHERE order_id = '$oid_esc' AND ship_to_id > 0"
    );
    $st_lines = array();
    foreach ((is_array($st_line_rows) ? $st_line_rows : array()) as $_sq) {
        $st_lines[(int)$_sq['ship_to_id']][] = $_sq;
    }
    $st_parcels = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    foreach ((is_array($tracking_rows) ? $tracking_rows : array()) as $_tr) {
        $st_parcels[(int)$_tr['ship_to_id']][] = array(
            'shipped_at'   => isset($_tr['shipped_at']) ? (int)$_tr['shipped_at'] : 0,
            'delivered_at' => isset($_tr['delivered_at']) ? (int)$_tr['delivered_at'] : 0,
            'status'       => isset($_tr['status']) ? (string)$_tr['status'] : '',
            'status_at'    => isset($_tr['status_at']) ? (int)$_tr['status_at'] : 0,
            'left'         => pg_shipment_left_shop($_tr),
        );
    }
    $st_addresses = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $st_back_orders = pg_pack_back_order_addresses(array_column(is_array($st_dates) ? $st_dates : array(), 'id'));
    $st_waits = pg_sw_order_addresses_wait(array_column(is_array($st_dates) ? $st_dates : array(), 'id'));
    foreach ((is_array($st_dates) ? $st_dates : array()) as $_d) {
        $_st_id = (int)$_d['id'];
        $st_addresses[$_st_id] = ($st_waits[$_st_id] ?? array()) + array(
            'name'             => trim($_d['first_name'] . ' ' . $_d['last_name']),
            'ship_date'        => (string)$_d['ship_date'],
            'delivery_date'    => (string)$_d['delivery_date'],
            'told'             => pg_delivery_told($_d),
            'back_order'       => isset($st_back_orders[$_st_id]),
            'shipped_quantity' => isset($st_lines[$_st_id]) ? array_sum(array_column($st_lines[$_st_id], 'shipped_quantity')) : 0,
            'parcels'          => isset($st_parcels[$_st_id]) ? $st_parcels[$_st_id] : array(),
            'lines'            => isset($st_lines[$_st_id]) ? $st_lines[$_st_id] : array(),
        );
    }
    $shipment_steps = pg_shipment_timeline_steps($st_addresses);
    // The first recipient's own dates; $ship_to is the first of $st_addresses.
    $_st_first = reset($st_addresses);
    if (is_array($_st_first)) {
        $ship_to = pg_sw_order_recipient_days($ship_to, $_st_first);
        if (empty($ship_to['arrival_date'])) $arrival_date_str = '';
    }
    // Format helper — same date logic as $order_date above, plus HH:MM
    // for events that have a real time component (cancellation, order
    // creation). Pure-date columns (ship_date, delivery_date) skip the
    // time suffix since the DB only stores YYYY-MM-DD.
    $_fmt_ts = function ($ts, $with_time) use ($use_long_month, $date_format, $datetime_format, $time_format) {
        $ts = (int)$ts;
        if ($ts <= 0) return '';
        if (!$use_long_month) {
            return date($with_time ? $datetime_format : $date_format, $ts);
        }
        $s = date('d', $ts) . ' ' . pg_widget_month_name(date('n', $ts)) . ' ' . date('Y', $ts);
        if ($with_time) $s .= date($time_format, $ts);
        return $s;
    };
    $timeline_events = array();
    // Created — always present (order_date is required to fetch the row)
    if ($order_date_ts > 0) {
        $timeline_events[] = array(
            'label' => lang('Order Created'),
            'ts'    => $_fmt_ts($order_date_ts, true),
            'kind'  => 'created',
        );
    }
    // Paid — paid_at is stamped when the money is confirmed: by the gateway
    // at checkout, by the operator for a bank transfer, or by an ERP receipt
    // that settles the invoice. Orders from before the column existed carry
    // paid_at = 0, so a transaction reference still stands in for it there,
    // proxied to order_date because a gateway-completed order sets both at
    // the same instant (submit_order.php). An unpaid bank transfer has
    // neither and gets no event, nor does a payment the service has not
    // settled yet (a PayPal review, a Stripe debit still processing), whose
    // order carries its reference already.
    // A cancelled order whose payment never settled gets none either
    // (pg_sw_order_paid_step_ts()).
    $_ov_paid_ts = pg_sw_order_paid_step_ts($order, $_order_view_has_paid_at_col);
    if ($_ov_paid_ts > 0) {
        $timeline_events[] = array(
            'label' => lang('Payment Received'),
            'ts'    => $_fmt_ts($_ov_paid_ts, true),
            'kind'  => 'paid',
        );
    }
    if ($shipment_steps['shipped']['ts'] > 0) {
        $_ov_part = !$shipment_steps['shipped']['estimate'] && pg_orders_part_shipped(array($order['id']));
        $timeline_events[] = array(
            'label'    => $shipment_steps['shipped']['estimate'] ? lang('Estimated shipping') : ($_ov_part ? lang('Partially shipped') : lang('Shipped')),
            'ts'       => $_fmt_ts($shipment_steps['shipped']['ts'], false),
            'kind'     => 'shipped',
            'estimate' => $shipment_steps['shipped']['estimate'],
        );
    }
    $timeline_events = array_merge($timeline_events, pg_sw_order_back_order_steps($st_addresses));
    $_ov_arrivals = array();
    if ($shipment_steps['delivered']['ts'] > 0) {
        $_ov_arrivals[] = array(
            'label'    => $shipment_steps['delivered']['estimate'] ? lang('Estimated delivery') : lang('Delivered'),
            'ts'       => $_fmt_ts($shipment_steps['delivered']['ts'], false),
            'kind'     => 'delivered',
            'estimate' => $shipment_steps['delivered']['estimate'],
            'note'     => pg_shipment_delivered_note($shipment_steps['delivered']),
        );
    }
    $_ov_returns = array();
    foreach ($shipment_steps['returned'] as $_returned) {
        $_ov_returns[] = pg_sw_order_returned_step($_returned['name'], $_fmt_ts($_returned['ts'], false));
    }
    // What has come back stands before a day still to come.
    $timeline_events = $shipment_steps['delivered']['estimate']
        ? array_merge($timeline_events, $_ov_returns, $_ov_arrivals)
        : array_merge($timeline_events, $_ov_arrivals, $_ov_returns);
    if ($cancelled_at_ts > 0) {
        // The reason is part of the event: a customer whose transfer order
        // was cancelled by the timer should read why without asking.
        $timeline_events[] = array(
            'label' => lang('Cancelled') . ($cancellation_reason !== '' ? ' — ' . $cancellation_reason : ''),
            'ts'    => $_fmt_ts($cancelled_at_ts, true),
            // A list of the steps shows the reason in an element of its own.
            'kind'       => 'cancelled',
            'step_label' => lang('Cancelled'),
            'note'       => $cancellation_reason,
        );
    }
    $timeline_events = pg_sw_order_steps_settled($timeline_events);
    // Refunded: in the currency the money went back in, as the refund's
    // e-mail names it.
    if (pg_schema_has('order_refunds')) {
        $_ov_refunded_at = pg_schema_has('orders', 'refunded_at');
        $timeline_events = pg_sw_order_steps_with_refunds($timeline_events, pg_sw_order_refund_steps(
            db_items("SELECT amount_cents, UNIX_TIMESTAMP(created_at) AS at FROM order_refunds
                WHERE order_id = '" . (int)$order['id'] . "' ORDER BY id"),
            $_ov_refunded_at ? (array)db_item("SELECT refund_status, refunded_at FROM orders WHERE id = '" . (int)$order['id'] . "'") : array(),
            function ($ts) use ($_fmt_ts) { return $_fmt_ts($ts, true); },
            $fmt_money
        ));
    }
    // Drawn by the order.steps list of the timeline part (widgets_parts.php):
    // a step without a date is never listed.
    $has_timeline = false;
    foreach ($timeline_events as $_ov_ev) {
        if (!empty($_ov_ev['ts'])) { $has_timeline = true; break; }
    }

    // ── Order summary URL ─────────────────────────────────────────────
    // The buyer's printable order summary. URL is built only once
    // here so the property panel doesn't need to know the file name. The
    // visitor must already be logged in as the order owner (the endpoint
    // re-checks ownership server-side). For guest orders the URL still
    // surfaces but the endpoint will refuse access.
    $invoice_print_url = '';
    if ($shop_orders && defined('OUTPUT_PATH') && (int)$order['id'] > 0) {
        $invoice_print_url = OUTPUT_PATH . SOFTWARE_DIRECTORY . '/order_invoice_print.php?order_id=' . (int)$order['id'];
    }
    $can_print_invoice = ($shop_orders && $current_user_id > 0 && $current_user_id === (int)$order['user_id']);

    // ── Legal documents ───────────────────────────────────────────────
    // The pre-information form, the distance sales contract and the KVKK
    // copy as they were kept with the order at checkout
    // (includes/fn/legal_documents.php).
    // legal_document.php shows a copy to the visitors this widget lets in:
    // the signed-in owner and the guest who has just placed the order. The
    // receipt e-mail carries the copies as attachments and its reader may
    // have no session to open a link with, so it gets none. A kept copy
    // stays readable after the store switches the documents off.
    $legal_urls = pg_legal_document_copy_urls(
        empty($sw_ctx['email']) ? pg_legal_documents_of_order((int)$order['id']) : array(),
        (int)$order['id']
    );
    // The last day of the right of withdrawal: 14 days from the last
    // delivery, an estimate while the deliveries carry only planned dates.
    // The receipt e-mail goes out before anything is shipped, so it gets none.
    $withdrawal = empty($sw_ctx['email']) ? pg_legal_withdrawal_of_order((int)$order['id']) : null;
    $withdrawal_date = is_array($withdrawal) ? $fmt_gc_date($withdrawal['deadline']) : '';
    // A layout made before the links existed binds none of them: it is
    // given the legal documents card, with the withdrawal line under the
    // links unless the layout places that itself; one made before the KVKK
    // copy had a link is given that line in a card of its own
    // (widgets_parts.php).

    // ── Apply visibility bindings BEFORE tree split + render ──────────
    // Reuses _eo_apply_visibility_bindings (defined in this same file for
    // express_order). The walker is widget-agnostic — it drops any node
    // whose `_bindings.eo_visible_if` resolves to a falsy context flag.
    // Flags reflect the live order data so the Shipping Address /
    // Order Notes cards (etc.) vanish on orders that don\'t have
    // shipping or notes, instead of rendering as empty stubs.
    // ── Cancellation policy resolution ─────────────────────────────────
    // These gates control whether the cancel UI surfaces on this order:
    //   0. Reader: the signed-in owner on the site, as cancel_order.php
    //      refuses anybody else (not a guest who has just ordered, not
    //      the receipt e-mail).
    //   1. Site setting: pg_customer_cancel_on()
    //   2. Order status: must not already be cancelled, and must be one
    //      process_order_cancellation() may cancel (a basket, incomplete,
    //      is refused through pg_order_status_move()).
    //   3. Nothing of it was handed over, used or begun
    //      (pg_customer_order_cancel_answer()).
    // Designer wires the cancel button under `eo_visible_if='can_cancel'`
    // so when the gate is closed the button + form vanish from the DOM
    // instead of being rendered then disabled.
    $_ov_cancel_allowed = !$shop_off && pg_customer_cancel_on();
    $_ov_already_cancelled = ($order['status'] === 'cancelled');
    $_ov_can_cancel = pg_sw_order_view_can_cancel($_ov_cancel_allowed, $order['status'], $is_owner, !empty($sw_ctx['email']));
    // This widget is the CUSTOMER's view, so it asks what the cancellation
    // asks: the page never offers what the post would refuse, and says why.
    $_ov_cancel_closed = '';
    $_ov_cancel_refund = false;
    $_ov_cancel_cards = '';
    if ($_ov_can_cancel) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
        $_ov_cancel_answer = pg_customer_order_cancel_answer($order_id);
        $_ov_can_cancel = $_ov_cancel_answer['can'];
        $_ov_cancel_closed = pg_customer_order_cancel_block($_ov_cancel_answer, $_ov_can_cancel ? '' : pg_withdrawal_order_url($order_id));
        $_ov_cancel_refund = $_ov_can_cancel && pg_order_cancel_leaves_refund($order_id, $_ov_cancel_answer['unread']);
        // What gift cards and store credit paid, in the e-mail's words.
        if ($_ov_can_cancel) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
            $_ov_cancel_cards = pg_order_cancel_cards_text(pg_order_cancel_parts_of($order));
        }
    }

    // URL query flag set by cancel_order.php redirect — drives the
    // success/failure notice token. Values: '1' (success), 'already',
    // 'shipped', 'closed'. Missing = nothing to show.
    $_ov_cancel_flash = (isset($_GET['cancelled']) && is_scalar($_GET['cancelled'])) ? (string)$_GET['cancelled'] : '';

    // ── Returns (includes/fn/returns.php) ──────────────────────────────
    // Only the signed-in owner reads or asks for returns; a guest who has
    // just ordered and the receipt e-mail see none. The order.returns list
    // (the returns part) lists every request of the order, the rows built
    // here; __return_form shows while one may still be made
    // (pg_customer_returns_on(), the goods sent, the window open).
    // Both post to order_return.php, whose answer comes back through this
    // widget's messages node (liveform 'order_receipt').
    $_ov_returns      = ($shop_orders && $is_owner && empty($sw_ctx['email'])) ? pg_return_customer_view($order_id, $fmt_gc_date) : null;
    $_ov_return_form  = '';
    $_ov_return_rows  = array('order.returns' => array(), 'order.return_lines' => array(),
                              'order.return_deliveries' => array(), 'order.return_delivery_lines' => array());
    if (is_array($_ov_returns) && ($_ov_returns['has_returns'] || $_ov_returns['can_request'])) {
        $_ov_return_cfg = array(
            'action'   => (defined('PATH') ? PATH : '/') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : 'software') . '/order_return.php',
            'send_to'  => pg_sw_order_view_send_to(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : ''),
            'token'    => function_exists('get_token_field') ? get_token_field() : '',
            'order_id' => (int)$order['id'],
        );
        // A refused request's values, read before the messages node uses
        // the liveform up (pg_return_form_sent()).
        $_ov_return_sent  = pg_return_form_sent((new liveform('order_receipt'))->get_field_value('return_request'), (int)$order['id']);
        $_ov_return_form  = $_ov_returns['can_request'] ? pg_return_form_html($_ov_returns['deliveries'], $_ov_return_cfg + array('sent' => $_ov_return_sent)) : '';
        $_ov_return_rows  = pg_sw_list_order_return_rows($_ov_returns['returns'], $_ov_return_cfg)
                          + pg_sw_list_order_return_form_rows($_ov_returns['can_request'] ? $_ov_returns['deliveries'] : array(), $_ov_return_sent);
    }
    $_ov_has_returns = !empty($_ov_return_rows['order.returns']);
    // A layout made before returns existed places neither token: it is
    // given the returns card, shown while the setting is on
    // (show_returns_card, widgets_parts.php).

    // The offers applied to the order, read only for a design that lists them
    // or asks whether there are any.
    $_ov_offer_rows = (strpos($tree_json, 'has_applied_offers') !== false || strpos($tree_json, 'order.offers') !== false)
        ? pg_sw_list_offer_rows(pg_sw_list_order_applied_offers((int)$order['id'])) : array();

    // The proofs of the order's lines (includes/fn/order_proofs_buyer.php),
    // read only for a design that shows them, for the signed-in owner alone.
    $_ov_proof_rows = array('order.proofs' => array());
    if ($is_owner && empty($sw_ctx['email']) && (strpos($tree_json, 'has_proofs') !== false || strpos($tree_json, 'order.proofs') !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');
        $_ov_proof_rows = pg_sw_list_order_proof_rows(pg_order_proof_buyer_rows($order_id, !$shop_off));
    }

    // The withdrawals the customer stated online, for the same reader.
    $_ov_withdrawal_rows = array('order.withdrawals' => array());
    if ($is_owner && empty($sw_ctx['email']) && (strpos($tree_json, 'has_withdrawals') !== false || strpos($tree_json, 'order.withdrawals') !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_told.php');
        $_ov_withdrawal_rows = pg_sw_list_order_withdrawal_rows(pg_withdrawals_told($order_id));
    }

    $_ov_vis_ctx = array(
        'has_shipping'             => (bool)$has_shipping,
        'has_notes'                => trim($order_notes) !== '',
        'has_payment_method'       => $payment_method_raw !== '',
        // Card row surfaces only when a maskable number actually resolved —
        // gateway-less / offline orders and undecryptable blobs stay hidden
        // instead of printing "Kart Numarası" above nothing.
        'has_card_number'          => $card_number_masked !== '',
        'has_card_type'            => $card_type_str !== '',
        'has_transaction_id'       => trim((string)$order['transaction_id']) !== '',
        'has_special_offer_code'   => trim((string)$order['special_offer_code']) !== '',
        'has_shipping_method'      => isset($ship_to['shipping_method']) && (string)$ship_to['shipping_method'] !== '',
        'has_arrival_date'         => $arrival_date_str !== '',
        'has_tracking_code'        => $tracking_code_str !== '',
        // Installment-related flags — true when the Iyzipay 3DS flow stored
        // a plan > 1 month (1 = paid up front / single payment, suppress row).
        'has_installment'          => (int)$order['payment_installment'] > 1,
        'has_installment_charges'  => (int)$order['installment_charges'] > 0,
        // Totals row flags (parallel to express_order)
        'has_discount'             => (int)$order['discount']  > 0,
        'has_applied_offers'       => $_ov_offer_rows !== array(),
        'has_proofs'               => !empty($_ov_proof_rows['order.proofs'][0]),
        'has_withdrawals'          => !empty($_ov_withdrawal_rows['order.withdrawals'][0]),
        'has_tax'                  => (int)$order['tax']       > 0,
        // The starter's tax row: 0 too while the shop charges tax.
        'shows_tax'                => pg_order_view_period_tax_shown(pg_tax_switched_on(), (int)$order['tax']),
        'has_shipping_cost'        => (int)$order['shipping']  > 0,
        'has_surcharge'            => (int)$order['surcharge'] > 0,
        // Cancellation gates
        'can_cancel'               => $_ov_can_cancel,
        // The cancel form's refund warning: the cancel would leave the
        // payment for staff to give back.
        'cancel_needs_refund'      => $_ov_cancel_refund,
        'is_cancelled'             => $_ov_already_cancelled,
        // Flash-style notice from cancel_order.php redirect
        'cancel_flash_success'     => $_ov_cancel_flash === '1',
        'cancel_flash_already'     => $_ov_cancel_flash === 'already',
        'cancel_flash_shipped'     => $_ov_cancel_flash === 'shipped',
        // Returns: the card shows when there is a request to follow or one
        // may be made; the form part only in the second case.
        'show_returns'             => ($_ov_has_returns || $_ov_return_form !== ''),
        'show_returns_card'        => is_array($_ov_returns) && $_ov_returns['enabled']
                                      && ($_ov_has_returns || $_ov_return_form !== ''),
        'can_request_return'       => $_ov_return_form !== '',
        'has_returns'              => $_ov_has_returns,
        // The carrier link surfaces only when a parcel number is recorded AND
        // its carrier could be identified.
        'has_tracking_link'        => $tracking_link !== '',
        // Timeline card hides on orders with no events (impossible in
        // practice — order_date is always set — but kept for symmetry).
        'has_timeline'             => $has_timeline,
        // Print invoice button: logged-in owner only. Guests viewing a
        // retrieved order won't see the action.
        'can_print_invoice'        => $can_print_invoice,
        // Legal documents: the card while the order has a kept copy, each
        // link while its own copy is kept.
        'has_legal_documents'      => implode('', $legal_urls) !== '',
        'has_legal_preinfo'        => $legal_urls['preinfo'] !== '',
        'has_legal_contract'       => $legal_urls['contract'] !== '',
        'has_legal_kvkk'           => $legal_urls['kvkk'] !== '',
        // Right of withdrawal: the line while a deadline is known; then one
        // of three: the deadline is firm and ahead, estimated, or passed.
        'has_withdrawal_deadline'       => $withdrawal_date !== '',
        'withdrawal_deadline_firm'      => $withdrawal_date !== '' && !$withdrawal['estimated'] && $withdrawal['open'],
        'withdrawal_deadline_estimated' => $withdrawal_date !== '' && $withdrawal['estimated'] && $withdrawal['open'],
        'withdrawal_ended'              => $withdrawal_date !== '' && !$withdrawal['open'],
        // A converted classic layout's flags (pg_ov_layout_flags()), set
        // below when the tree names one.
        'billing_has_company'    => false,
        'billing_has_address_2'  => false,
        'billing_has_fax'        => false,
        'has_po_number'          => false,
        'is_tax_exempt'          => false,
        'has_vat_note'           => false,
        'has_gift_card_discount' => false,
        'shows_custom_field_1'   => false,
        'shows_custom_field_2'   => false,
        'shows_shipped_quantity' => false,
        // What the order brought beside its lines (pg_order_view_told_flags()),
        // set below.
        'has_new_account'        => false,
        'has_set_password_link'  => false,
        'has_access_waiting'     => false,
        'has_no_renewal'         => false,
        'has_access_return'      => false,
        'can_withdraw_online'    => false,
    );
    // The account the order opened, access that waits, the membership's line
    // and the way back to the page the buyer came for.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
    $_ov_told = pg_order_view_told($order, $just_completed, !empty($sw_ctx['email']));
    $_ov_vis_ctx = array_merge($_ov_vis_ctx, pg_order_view_told_flags($_ov_told));
    foreach ($items as $_ov_i => $_ov_item) {
        $items[$_ov_i]['booking'] = isset($_ov_told['bookings'][(int)$_ov_item['id']]) ? $_ov_told['bookings'][(int)$_ov_item['id']] : '';
    }
    // What the layout places no token for stands above the order.
    foreach ($items as $_ov_key => $_ov_item) {
        $items[$_ov_key]['contents'] = pg_bundle_contents_line($_ov_told['contents'], $_ov_item['id']);
    }
    $_ov_tree_told = pg_order_view_told_html($_ov_told, json_encode($tree_decoded));
    // The buyer's note, in the order e-mail, whose copy the shop reads, and on
    // the page, which only the buyer opens.
    $_ov_tree_told .= pg_order_note_mail_html($order_notes, json_encode($tree_decoded), '__order_notes', empty($sw_ctx['email']) ? lang('Your note') : '');
    // The orders this one follows or is followed by, for its owner; a return
    // that paid one is told here where the layout's returns do not say it.
    if ($is_owner && empty($sw_ctx['email'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
        $_ov_tree_told .= pg_order_follow_buyer_html(array('id' => $order['id']), $current_user_id,
            pg_return_exchange_unplaced(is_array($_ov_returns) ? $_ov_returns['returns'] : array(), json_encode($tree_decoded)));
    } elseif (!empty($sw_ctx['email'])) {
        // What an exchange left to pay; the page's notice above says it too.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
        $_ov_tree_told .= pg_order_exchange_mail_html((int)$order['id']);
    }
    pg_transfer_html_into_tree($tree_decoded, $_ov_tree_told);
    // Before the gift card's line, which is made from one of these rows.
    if (empty($sw_ctx['email'])) {
        pg_sw_fit_order_totals($tree_decoded);
    }
    // A gift card's line above the total, where the design has none.
    pg_ov_add_gift_card_row($tree_decoded);
    // It names the store credit that paid it; where plain cards paid too,
    // each has a line.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');
    $_ov_gift = array('credit' => 0, 'cards' => 0);
    foreach (((int)$order['gift_card_discount'] > 0) ? pg_credit_order_totals_lines((int)$order['id'], (int)$order['gift_card_discount']) : array() as $_ov_gift_line) {
        $_ov_gift[$_ov_gift_line['key']] = $_ov_gift_line['amount'];
    }
    $_ov_gift_split = pg_credit_name_line($tree_decoded, '__order_gift_card_discount', '__order_store_credit', $_ov_gift['credit'] > 0, $_ov_gift['cards'] > 0);
    $_ov_vis_ctx['has_store_credit_line'] = $_ov_gift['credit'] > 0;
    $_ov_vis_ctx['has_gift_card_line'] = $_ov_gift['cards'] > 0;
    // A converted classic layout's flags: the order's further columns and
    // the shipped quantities read only when the tree names one.
    $_ov_tree_json = json_encode($tree_decoded);
    if (pg_ov_layout_flags_named($_ov_tree_json)) {
        $_ov_more = pg_sw_entity_order_read((int)$order['id']);
        $_ov_shipped = strpos($_ov_tree_json, '"shows_shipped_quantity"') !== false
            && (int)db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . (int)$order['id'] . "' AND show_shipped_quantity = '1'") > 0;
        $_ov_vis_ctx = array_merge($_ov_vis_ctx, pg_ov_layout_flags(array_merge($order, is_array($_ov_more) ? $_ov_more : array()), $_ov_shipped));
    }
    // Before the conditions: the refund warning it follows may be dropped.
    pg_sw_order_cancel_cards_say($tree_decoded, $_ov_cancel_cards);
    // The button says which document it opens: the order's ERP invoice where
    // the buyer can open one, else the summary.
    pg_order_summary_button_stamp($tree_decoded, $can_print_invoice ? pg_order_customer_invoice_url((int)$order['id']) : '');
    pg_ov_stamp_tax_row($tree_decoded);
    pg_ov_stamp_payment_card($tree_decoded);
    pg_ov_stamp_tracking_block($tree_decoded);
    pg_ov_stamp_surcharge_row($tree_decoded);
    _eo_apply_visibility_bindings($tree_decoded, $_ov_vis_ctx);
    // Where the money of a bank transfer still awaited goes.
    pg_transfer_order_into_tree($tree_decoded, (int)$order['id']);

    // The cancel and return request forms' parts (widgets_parts_forms.php):
    // their address, hidden fields and controls' names are the system's.
    $_ov_form_ctx = array(
        'token'    => function_exists('get_token_field') ? get_token_field() : '',
        'order_id' => (int)$order['id'],
        'send_to'  => pg_sw_order_view_send_to(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : (defined('PATH') ? PATH : '/')),
    );
    $_ov_sw_path = (defined('PATH') ? PATH : '/') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : 'software');
    if (!$_ov_can_cancel) pg_sw_order_cancel_drop($tree_decoded);
    pg_sw_order_cancel_wire($tree_decoded, $_ov_form_ctx + array('action' => $_ov_sw_path . '/cancel_order.php'));
    pg_sw_order_return_form_wire($tree_decoded, array_merge($_ov_form_ctx, array(
        'action'  => $_ov_sw_path . '/order_return.php',
        'send_to' => pg_sw_order_view_send_to(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : ''),
    )));

    // ── Now split + render with the visibility-filtered tree ──────────
    $split = _split_widget_tree($tree_decoded);
    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree_decoded, 0, 0));
        $static_html   = '';
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }

    // The order lists' rows (widgets_lists_order.php), filed once the tree
    // is drawn: only a widget that drew such a list keeps them, and only a
    // list of the recipients reads them.
    $_ov_listed = pg_sw_list_wanted('order');
    if ($_ov_listed) {
        $_ov_shipments = array();
        if (isset($_ov_listed['order.shipments'])) {
            $_ov_st_rows = db_items(
                "SELECT ship_tos.id, ship_tos.first_name, ship_tos.last_name, ship_tos.company,
                        ship_tos.phone_number, ship_tos.address_1, ship_tos.address_2,
                        ship_tos.city, ship_tos.state, ship_tos.zip_code, ship_tos.country,
                        ship_tos.arrival_date" . (pg_ship_to_district_ready() ? ", ship_tos.district" : "") . pg_sw_entity_select('ship_to', 'ship_tos') . ",
                        ship_tos.shipping_method_id, shipping_methods.name AS shipping_method
                 FROM ship_tos
                 LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
                 WHERE ship_tos.order_id = '$oid_esc' AND ship_tos.complete = 1
                 ORDER BY ship_tos.id ASC"
            );
            foreach ((array)$_ov_st_rows as $_ov_st) {
                $_ov_st['country_label'] = pg_geo_country_label_site($_ov_st['country']);
                $_ov_st['shipping_method'] = pg_ov_shipping_method_text($_ov_st);
                $_ov_st = pg_sw_order_recipient_days($_ov_st, $st_addresses[(int)$_ov_st['id']] ?? array());
                $_ov_shipments[] = pg_sw_list_order_shipment_row($_ov_st, $fmt_gc_date);
            }
        }
        // First: it marks the items that have form answers or gift cards.
        $_ov_item_rows = pg_sw_list_order_item_parts_read($items, $_ov_listed, $fmt_money, $fmt_gc_date);
        pg_sw_list_publish('order', pg_sw_list_order_rows($_ov_shipments, $items, $tracking_parcels, $timeline_events) + $_ov_item_rows + $_ov_return_rows + $_ov_proof_rows + $_ov_withdrawal_rows
            + array('order.offers' => array(0 => $_ov_offer_rows)));
    }

    // Build loop output
    // A tree with no loop_area has nowhere to put rows: the whole tree is the
    // surround and it renders once. Building the rows anyway meant laying out
    // the entire template per record and then discarding it — every starter
    // tree carries a loop_area, so this only ever happened to a tree from
    // before loop_area existed.
    $loop_rendered = '';
    if ($loop_template !== '' && $static_html !== '' && count($items) > 0) {
        foreach ($items as $idx => $item) {
            $row_values = array(
                // Existing tokens — kept for backward compatibility
                '__item_name'              => h($item['name']),
                '__item_qty'               => h((string)$item['qty']),
                '__item_price'             => h($item['unit_price']),
                '__item_original_price'    => h($item['original_price']),
                '__item_total'             => h($item['line_total']),
                '__item_image'             => h($item['image']),
                // New: identifiers + alternate display names
                '__item_id'                => (string)$item['id'],
                '__item_number'            => h($item['item_number']),
                '__item_short_description' => h($item['short_description']),
                // RAW HTML — rich text, same as the cart and catalog widgets.
                '__item_description'       => pg_defuse_php_tags($item['full_description']),
                '__item_summary'           => h(pg_sw_item_summary($item['full_description'])),
                // The image alt text follows the same precedence as cart:
                // prefer the readable short_description, fall back to name.
                '__item_image_alt'         => h($item['short_description'] !== '' ? $item['short_description'] : $item['name']),
                // Detail link (empty when product has no address_name slug)
                '__item_url'               => h($item['url']),
                // Per-item shipping (one-liner; empty for digital products)
                '__item_ship_to'           => h($item['ship_to']),
                '__item_preorder_label'    => h($item['preorder_label']),
                // HTML: the number and a link (pg_order_receipt_member_words()).
                '__item_member_line'       => isset($_ov_told['members'][(int)$item['id']]) ? $_ov_told['members'][(int)$item['id']] : '',
                '__item_contents'          => h($item['contents']),
                '__item_booking'           => h($item['booking']),
                // Whether the item's product form answers and gift cards
                // have rows (the item form and gift card parts' boxes).
                '__item_has_form_data'     => !empty($item['has_form_data']) ? '1' : '',
                '__item_has_gift_card'     => !empty($item['has_gift_card']) ? '1' : '',
            ) + array_map('h', $item['entity']);
            $row_html = pg_sw_fill_longest($loop_template, $row_values);
            $row_html = pg_sw_sweep_tokens($row_html);

            // Uniquify Bootstrap component IDs per item row
            $row_html = pg_sw_uniquify_row_ids($row_html, $widget_id, $idx);

            $loop_rendered .= $row_html;
        }
    }

    // Number of distinct line items + total units (across all items)
    $item_count = count($items);
    $unit_count = 0;
    foreach ($items as $_it) { $unit_count += (int)$_it['qty']; }

    // (payment_method_pretty + arrival_date_str were computed earlier so
    // they could feed the visibility-binding context. Reuse them here.)

    // Apply static tokens — comprehensive set covering order, billing,
    // shipping, totals, payment, items count, status badge. Designers can
    // freely drop any of these into the tree without code changes.
    $static_values = array(
        // ── Existing (kept for backward compat) ────────────────────────
        '__order_no'         => h((string)$order['order_number']),
        '__order_date'       => h($order_date),
        '__order_status'     => h((string)$order['status']),
        '__order_total'      => h($fmt_money((int)$order['total'])),
        '__shipping_address' => h($shipping_address),
        '__not_found_message'        => '',

        // ── Order identifiers / meta ──────────────────────────────────
        '__order_id'          => (string)(int)$order['id'],
        // The status as the badge part shows it ("Awaiting Payment" for a
        // bank transfer whose money has not arrived) and its stage, which
        // picks the badge (pg_sw_part_order_status_badge()).
        '__order_status_text'  => h($status_text),
        '__order_status_stage' => $status_stage,

        // ── Totals breakdown (raw + formatted) ────────────────────────
        '__order_subtotal'   => h($fmt_money((int)$order['subtotal'])),
        '__order_discount'   => h($fmt_money((int)$order['discount'])),
        '__order_tax'        => h(pg_order_tax_words(pg_order_include_tax($order['id']), (int)$order['tax'], $fmt_money((int)$order['tax']))),
        '__order_shipping'   => h($fmt_money((int)$order['shipping'])),
        '__order_surcharge'  => h($fmt_money((int)$order['surcharge'])),

        // ── Counts ────────────────────────────────────────────────────
        '__order_item_count' => (string)$item_count,
        '__order_unit_count' => (string)$unit_count,

        // ── Cancellation ──────────────────────────────────────────────
        // __cancel_form: pre-built HTML <form> posting to cancel_order.php
        //   with CSRF token, order_id hidden, optional reason textarea,
        //   and the destructive "Siparişi İptal Et" submit. Designer drops
        //   ^^__cancel_form^^ wherever they want the form. Wrapped in
        //   visibility binding (eo_visible_if='can_cancel') so the form
        //   element disappears when policy disallows cancel.
        // __cancel_status: pre-built alert block: why the order may not be
        //   cancelled any more, or the notice after the redirect from
        //   cancel_order.php (?cancelled=1 success / =already info / …).
        // Empty while the order may not be cancelled here, for a token
        // inside a longer text that no can_cancel binding hides.
        '__cancel_form'           => $_ov_can_cancel ? _eo_render_cancel_order_form(
            (int)$order['id'],
            $_ov_cancel_refund,
            $_ov_cancel_cards
        ) : '',
        '__cancel_status'         => _eo_render_cancel_status_alert($_ov_cancel_flash, $_ov_cancel_closed),

        // ── Returns ───────────────────────────────────────────────────
        // __return_form: the request form, one per delivery that still has
        //   something to give back, pre-built HTML, '' when empty. The
        //   requests are the order.returns list's (the returns part).
        '__return_form'           => $_ov_return_form,

        // ── Payment ───────────────────────────────────────────────────
        '__payment_method'        => h($payment_method_raw),
        '__payment_method_pretty' => h($payment_method_pretty),
        // Masked PAN — never the raw number. See _pg_mask_order_card_number.
        '__card_number_masked'    => h($card_number_masked),
        '__card_type'             => h($card_type_str),
        '__transaction_id'        => h((string)$order['transaction_id']),
        '__special_offer_code'    => h((string)$order['special_offer_code']),
        '__reference_code'        => h((string)$order['reference_code']),
        '__tracking_code'         => h($tracking_code_str),
        '__tracking_codes'        => $tracking_codes_html,
        // Installment info (Iyzipay 3DS only; PayPal/Offline always = 1).
        '__installment_count'     => (string)(int)$order['payment_installment'],
        '__installment_charges'   => h($fmt_money((int)$order['installment_charges'])),
        // Per-month amount when paying in installments: total ÷ count (the
        // order total already carries the installment charge).
        // Renders empty for single-payment orders (avoids dividing by 1 noise).
        '__installment_per_month' => ((int)$order['payment_installment'] > 1
            ? h($fmt_money((int)round((int)$order['total'] / (int)$order['payment_installment'])))
            : ''),
        // Notes/member_id resolved separately (legacy schema may lack them).
        '__order_notes'           => pg_order_note_html($order_notes),
        '__member_id'             => h($member_id),

        // ── Billing — individual fields + pre-built composite ─────────
        '__billing_first_name' => h((string)$order['billing_first_name']),
        '__billing_last_name'  => h((string)$order['billing_last_name']),
        '__billing_name'       => h($billing_name),
        '__billing_salutation' => h((string)$order['billing_salutation']),
        '__billing_company'    => h((string)$order['billing_company']),
        '__billing_email'      => h(pg_privacy_shown_address($order['billing_email_address'], 'words')),
        '__billing_phone'      => h((string)$order['billing_phone_number']),
        '__billing_address_1'  => h((string)$order['billing_address_1']),
        '__billing_address_2'  => h((string)$order['billing_address_2']),
        '__billing_city'       => h((string)$order['billing_city']),
        '__billing_state'      => h((string)$order['billing_state']),
        '__billing_zip'        => h((string)$order['billing_zip_code']),
        '__billing_country'    => h((string)$order['billing_country']),
        '__billing_full_address' => h($billing_full_address),
        '__billing_address_html' => $billing_address_html,   // pre-rendered <br>-joined block (NOT h()'d)

        // ── Shipping — same shape as billing, sourced from ship_tos ──
        '__shipping_first_name' => h((string)($ship_to['first_name'] ?? '')),
        '__shipping_last_name'  => h((string)($ship_to['last_name']  ?? '')),
        '__shipping_name'       => h($shipping_name),
        '__shipping_company'    => h((string)($ship_to['company']   ?? '')),
        '__shipping_phone'      => h((string)($ship_to['phone_number'] ?? '')),
        '__shipping_address_1'  => h((string)($ship_to['address_1'] ?? '')),
        '__shipping_address_2'  => h((string)($ship_to['address_2'] ?? '')),
        '__shipping_city'       => h((string)($ship_to['city']      ?? '')),
        '__shipping_state'      => h((string)($ship_to['state']     ?? '')),
        '__shipping_zip'        => h((string)($ship_to['zip_code']  ?? '')),
        '__shipping_country'    => h((string)($ship_to['country']   ?? '')),
        '__shipping_full_address' => h($shipping_full_address),
        '__shipping_address_html' => $shipping_address_html,
        '__shipping_method'     => h((string)($ship_to['shipping_method'] ?? '')),
        '__arrival_date'        => h($arrival_date_str),
        '__has_shipping'        => $has_shipping ? '1' : '0',

        // ── Tracking (carrier link) ────────────────────────────────────
        // The first parcel's carrier page, when the carrier could be worked
        // out from the shipping method or the number's shape. Empty otherwise
        // — designers should wire the surrounding card under
        // eo_visible_if='has_tracking_link'.
        '__tracking_link'           => h($tracking_link),
        '__tracking_company_name'   => h($tracking_company_label),

        // ── Invoice print ──────────────────────────────────────────────
        // URL to the customer-facing printable invoice endpoint. Owner
        // check is enforced server-side; this token only builds the link.
        '__order_invoice_pdf_url'   => h($invoice_print_url),
        // The classic page's buttons: order again (the handler checks the
        // owner and the token) and back to My Account. None in an e-mail.
        '__reorder_url'             => !$shop_off && empty($sw_ctx['email']) && defined('OUTPUT_PATH') && strpos($_ov_tree_json, '__reorder_url') !== false
            ? OUTPUT_PATH . SOFTWARE_DIRECTORY . '/order_history_reorder.php?id=' . (int)$order['id'] . get_token_query_string_field() : '',
        '__my_account_url'          => (empty($sw_ctx['email']) && strpos($_ov_tree_json, '__my_account_url') !== false) ? h(_pg_acct_page_url(0, 'my account')) : '',

        // ── Legal documents ────────────────────────────────────────────
        // The copies kept with the order, the names the checkout's links
        // carry. Empty when the order has no copy of that document.
        '__legal_preinfo_url'       => h($legal_urls['preinfo']),
        '__legal_contract_url'      => h($legal_urls['contract']),
        '__legal_kvkk_url'          => h($legal_urls['kvkk']),
        '__withdrawal_deadline'     => h($withdrawal_date),
        // The whole line, its words in the site's language: "Last day of
        // the right of withdrawal: …", an estimate's note, or that it ended.
        '__withdrawal_text'         => h(pg_legal_withdrawal_text($withdrawal, $withdrawal_date)),
        // The key the order lists read outside a list of recipients: the
        // whole order.
        '__ship_to_key'             => '0',
    ) + pg_order_view_told_values($_ov_told);
    // Where the credit has a line of its own the other is the plain cards'.
    $static_values['__order_store_credit'] = $fmt_money($_ov_gift['credit']);
    if ($_ov_gift_split) $static_values['__order_gift_card_discount'] = $fmt_money($_ov_gift['cards']);
    // The tax by name under its amount, read only where the page prints it.
    if (strpos($_ov_tree_json, '__order_tax') !== false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
        $static_values['__order_tax'] = pg_tax_lines_html(pg_order_tax_lines($order['id'], (int)$order['tax']), $static_values['__order_tax'], function ($cents) use ($fmt_money) {
            // The amount is HTML or plain text by the order's currency.
            return h(html_entity_decode($fmt_money($cents), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        });
    }
    // The order's allow-listed values (pg_sw_entity_fields('order')), read
    // in one more query only when the tree names one; dates as the widget's
    // other dates read.
    if (pg_sw_entity_wanted('order', pg_sw_cond_tree_json($tree_decoded))) {
        $static_values += array_map('h', pg_sw_entity_values('order', pg_sw_entity_order_read((int)$order['id']), array(
            'order_symbol' => $order_symbol,
            'format_stamp' => function ($ts) use ($_fmt_ts) { return $_fmt_ts($ts, false); },
        )));
    }
    // The first recipient's allow-listed values (pg_sw_entity_fields(
    // 'ship_to')), read by the ship_tos query above.
    $static_values += array_map('h', pg_sw_entity_values('ship_to', $ship_to, array(
        'format_stamp' => function ($ts) use ($_fmt_ts) { return $_fmt_ts($ts, false); },
    )));
    // The dates a format can read (^^__order_date^^%%d.m.Y H:i%%).
    $_ov_typed = _pg_sw_order_view_dates(
        $order_date_ts,
        isset($ship_to['arrival_date']) ? $ship_to['arrival_date'] : '',
        is_array($withdrawal) ? $withdrawal['deadline'] : ''
    );

    // The timeline part's look; an e-mail carries it inline (widgets_parts.php).
    $_ov_css = (empty($sw_ctx['email']) && strpos($static_html . $loop_template, 'pg-ov-timeline') !== false)
        ? _pg_widget_layout_css_once() : '';

    // A layout with a cancel form but no place for its notices (a design
    // older than __cancel_status) says why the form is gone above itself.
    if (($_ov_cancel_closed !== '') && strpos(($static_html !== '') ? $static_html : $loop_template, '^^__cancel_status^^') === false
        && (($_ov_cancel_flash !== '') || (preg_match('/can_cancel|__cancel_form|order_cancel_submit/', $_ov_tree_cond) === 1))) {
        $_ov_css .= '<div class="container pt-3">' . $_ov_cancel_closed . '</div>';
    }

    // The order this session just completed carries its purchase's event id
    // for a browser pixel pasted on the site (includes/fn/ad_conversions.php);
    // never in an e-mail.
    if ($just_completed && empty($sw_ctx['email'])) {
        $_ov_css .= pg_ad_conversion_receipt_marker((string) ($order['reference_code'] ?? ''));
    }

    if ($static_html === '') {
        // No loop_area — replace tokens in the single rendered template
        $rendered = pg_sw_fill_longest($loop_template, $static_values, $_ov_typed);
        return $_ov_css . pg_sw_order_long_words(pg_sw_sweep_tokens($rendered));
    }

    $static_html = pg_sw_fill_longest($static_html, $static_values, $_ov_typed);
    $static_html = pg_sw_sweep_tokens($static_html);

    return $_ov_css . pg_sw_order_long_words(str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html));
}

// Render a 'membership' system widget: the membership activation form.
//
// Posts to <software>/membership_entrance.php with register=true - the
// script the legacy entrance page posts to; pg_member_activate() does the
// rest for both. Controls by name: member_id, first_name, last_name,
// username (optional), email / email_verify (the legacy names
// email_address / email_address_verify work too), opt_in,
// register_remember_me. The password is chosen after the link of the e-mail
// (confirm_membership.php), so password controls and their rules are not
// drawn. Any other control whose
// `_cf.contact_field` names an address-book column is written to the
// member's contact (see pg_member_widget_register_opts()).
//
// A Google sign-in that matched no account lands here with a pending record:
// the identity is verified, the membership number is what is missing. The
// form is prefilled from Google.
//
// Tokens: ^^__site_name^^, ^^__member_id_label^^, ^^__login_url^^,
// ^^__google_signup_url^^, ^^__password_rules^^, ^^__opt_in_label^^.
// Sections: password_rules, google_signup (every sign-in button that is
// on), login_link. Visibility: shows_remember_me. Errors and the
// "membership active" notice: liveform
// 'membership_entrance', printed by the Messages node.
//
// cfg: redirect_page_id, login_page_id, contact_group_id (the site setting
// when empty), show_remember_me (default on).
function _render_system_widget_membership($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $software  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
    $page_url  = function_exists('get_request_uri') ? (string)get_request_uri() : '';
    $site_name = _pg_member_site_name();
    $id_label  = defined('MEMBER_ID_LABEL') ? (string)MEMBER_ID_LABEL : '';

    $send_to = '';
    if (!empty($cfg['redirect_page_id']) && (int)$cfg['redirect_page_id'] > 0) {
        $send_to = _pg_member_page_url($cfg['redirect_page_id']);
    }
    // A page that refused this visitor goes before that page.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    $refused_return = pg_order_sign_in_return(_pg_member_query_path('send_to'), $send_to);
    if ($refused_return !== '') $send_to = $refused_return;
    if ($send_to === '') $send_to = _pg_member_query_path('send_to');

    $login_url = _pg_acct_page_url(isset($cfg['login_page_id']) ? $cfg['login_page_id'] : 0, 'login');
    if ($login_url === '') $login_url = $software . '/';
    $login_url = pg_url_with_send_to($login_url, pg_visitor_return_url());

    $lf = new liveform('membership_entrance');

    // Signed in: the form would open a second account. The notice an
    // activation just left prints with it; an editor still sees the form.
    // An account without a running membership links one by member number.
    if ($mode !== 'edit' && _pg_member_session_signed_in()) {
        $link_form = '';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');
        if (!pg_preview_as_viewer()['preview'] && (USER_MEMBER != true) && pg_membership_link_visitor()) {
            $link_form = '<div class="mb-4">' . pg_membership_link_screen($lf, h($software . '/membership_entrance.php'), $send_to, 'custom', $page_url, $widget_id) . '</div>';
        }
        return _pg_member_render_signed_in($tree, $lf, 'membership_entrance', $send_to, $page_url,
            array('password_rules', 'google_signup', 'login_link'),
            array('__login_url', '__google_signup_url'),
            array('__site_name' => h($site_name), '__member_id_label' => h($id_label), '__login_url' => h($login_url),
                  '__opt_in_label' => h(defined('OPT_IN_LABEL') ? (string)OPT_IN_LABEL : '')), $link_form);
    }

    // Back from Google with no account: say what is left to do and prefill
    // what Google told us.
    $google_pending = $_SESSION['software']['google_membership_pending'] ?? null;
    $google_signup  = ($mode !== 'edit' && is_array($google_pending)
        && ((time() - ((int) ($google_pending['time'] ?? 0))) <= 900));

    $submitted = $lf->field_in_session('token');
    if (!$submitted) {
        $remembered = ((isset($_COOKIE['software']['remember_me']) ? (string)$_COOKIE['software']['remember_me'] : '') === 'true');
        _pg_member_fill_control($tree, 'opt_in', '1', true);
        _pg_member_fill_control($tree, 'opt_in_sms', '1', true);
        _pg_member_fill_control($tree, 'register_remember_me', '1', $remembered);
        _pg_member_fill_control($tree, 'remember_me', '1', $remembered);
        if ($google_signup) {
            $g_email = (string)($google_pending['email'] ?? '');
            _pg_member_fill_control($tree, 'first_name', (string)($google_pending['first_name'] ?? ''));
            _pg_member_fill_control($tree, 'last_name', (string)($google_pending['last_name'] ?? ''));
            foreach (array('email', 'email_verify', 'email_address', 'email_address_verify') as $n) {
                _pg_member_fill_control($tree, $n, $g_email);
            }
            _pg_member_fill_control($tree, 'username', get_unique_username((string)strtok($g_email, '@')));
        }
    } else {
        _pg_member_fill_from_form($tree, $lf, array('password', 'password_verify'));
    }
    if ($google_signup) {
        $lf->add_notice(pg_signin_membership_notice($google_pending));
    }

    _pg_member_sms_box($tree, $mode);
    foreach (array('password', 'password_verify', 'password_hint') as $n) {
        _pg_member_drop_control($tree, $n);
    }
    $remember_ok = defined('REMEMBER_ME') && REMEMBER_ME
                && !(isset($cfg['show_remember_me']) && ($cfg['show_remember_me'] === false || $cfg['show_remember_me'] === 0 || $cfg['show_remember_me'] === '0'));
    if (!$remember_ok) {
        _pg_member_drop_control($tree, 'register_remember_me');
        _pg_member_drop_control($tree, 'remember_me');
    }
    // A converted classic layout's remember box (its label holds words of
    // its own) is shown under this flag.
    _eo_apply_visibility_bindings($tree, array('shows_remember_me' => $remember_ok));

    $google_url  = (!$google_signup && function_exists('pg_google_signin_url')) ? pg_google_signin_url($send_to, 'membership') : '';
    $google_html = (!$google_signup && function_exists('pg_signin_buttons')) ? pg_signin_buttons($send_to, 'membership') : '';
    $opt_label   = defined('OPT_IN_LABEL') ? (string)OPT_IN_LABEL : '';

    pg_cf_apply_section_bindings($tree, array(
        'password_rules' => '',
        'google_signup'  => $google_html,
        'login_link'     => '<a href="' . h($login_url) . '" class="pg-member-link pg-login-link">' . h(lang('Already a member? Sign in')) . '</a>',
    ));
    _pg_member_drop_empty_links($tree, array(
        '__login_url'         => $login_url,
        '__google_signup_url' => $google_url,
    ));
    pg_cf_link_labels($tree);
    // What pg_member_activate() refuses empty; it reads the address from
    // email_address where the form has one.
    $asks_email_address = in_array('email_address', array_column(_pg_member_controls($tree), 'name'), true);
    pg_member_mark_required($tree, array('member_id', 'first_name', 'last_name', 'username', $asks_email_address ? 'email_address' : 'email'),
        array('__member_id_label' => $id_label));
    _pg_inject_messages_node($tree, 'membership_entrance');

    $rendered = trim(_render_tree_node($tree, 0, 0));
    $lf->remove();
    $rendered = _pg_member_form_wrap($rendered, $software . '/membership_entrance.php', array(
        'register'        => 'true',
        'send_to'         => $send_to,
        'return_to'       => $page_url,
        'require_cookies' => 'true',
        'pg_widget_id'    => $widget_id,
    ), 'pg-membership-form');

    return _pg_member_apply_tokens($rendered, array(
        '__site_name'         => h($site_name),
        '__member_id_label'   => h($id_label),
        '__login_url'         => h($login_url),
        '__google_signup_url' => h($google_url),
        '__password_rules'    => '',
        '__opt_in_label'      => h($opt_label),
    ));
}

// Render a 'custom_form' system widget.
//
// Two sources, chosen in the widget's settings:
//   form_source = 'page'      — the form belongs to the page the widget is on.
//                               The controls in the tree ARE its fields; the
//                               save wrote them to form_fields and this render
//                               resolves their row ids.
//   form_source = 'existing'  — a form built elsewhere (a legacy custom form
//                               page, or another designed page), shown here.
//                               The editor rebuilt the widget from that form's
//                               fields, so the tree carries its controls too.
//
// Tokens: ^^__form_title^^       — form_name from custom_form_pages
//         ^^__error_message^^    — error from session
//         ^^__success_message^^  — success from session
// Sections (_bindings.section): captcha — the site-wide CAPTCHA block.
//
// $mode is the page render mode; 'edit' with edit access shows the
// office-use-only controls and tells custom_form.php they were on the form.
function _render_system_widget_custom_form($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';

    // Which page owns the form?
    //
    // 'page' (the default for a widget drawn in the editor) means the page the
    // widget is rendering on - the fields were drawn here, so the submissions
    // belong here. That resolution has to happen at render time and not in the
    // config, because the same widget can be placed on more than one page and
    // each of those pages then collects its own submissions.
    $form_source = _pg_cf_widget_owns_page_form($cfg) ? 'page' : 'existing';

    $rendered_page_id = pg_sw_drawn_page_id();
    $form_page_id = 0;
    if ($form_source === 'page') {
        $form_page_id = $rendered_page_id;
    } elseif (!empty($cfg['form_id']) && (int)$cfg['form_id'] > 0) {
        $form_page_id = (int)$cfg['form_id'];
    } elseif (!empty($cfg['custom_form_page_id']) && (int)$cfg['custom_form_page_id'] > 0) {
        $form_page_id = (int)$cfg['custom_form_page_id'];
    }

    // Form title
    $form_title  = '';
    $cf_page_row = array();
    $cf_folder   = 0;
    if ($form_page_id > 0) {
        $cf_page_row = db_item(
            "SELECT form_name, enabled, confirmation_type, confirmation_message, confirmation_page_id,
                return_type, return_message, return_page_id, return_alternative_page,
                return_alternative_page_contact_group_id, return_alternative_page_id
             FROM custom_form_pages WHERE page_id = '" . e($form_page_id) . "' LIMIT 1"
        );
        if (!is_array($cf_page_row)) $cf_page_row = array();
        if (!empty($cf_page_row['form_name'])) {
            $form_title = (string)$cf_page_row['form_name'];
        }
        // The folder the "use folder name as default" option reads from, and
        // the folder whose edit access decides who is staff here.
        $cf_folder = (int)db_value("SELECT page_folder FROM page WHERE page_id = '$form_page_id' LIMIT 1");
    }

    // Just submitted successfully. custom_form.php sends the visitor back here
    // with `<page_id>_confirmation=true`, and the form must NOT be drawn again
    // — a visitor who sees the empty form return assumes nothing happened and
    // submits a second time. Same branch, same query parameter and same
    // wrapper class as the legacy screen, so existing CSS still applies; a
    // next page that was never chosen or no longer exists shows it too.
    // The thanks of the page's other form widget leave this form as it is.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php');
    if ($form_page_id > 0
        && isset($_GET[$form_page_id . '_confirmation'])
        && $_GET[$form_page_id . '_confirmation'] === 'true'
        && (pg_cf_confirmation_shows_message($cf_page_row['confirmation_type'] ?? '', $cf_page_row['confirmation_page_id'] ?? 0)
            || pg_form_account_page_shut((int)($cf_page_row['confirmation_page_id'] ?? 0), $form_page_id))
        && !pg_form_part_other_confirmed($_GET, $form_page_id, $widget_id)) {
        $cf_done = pg_cf_confirmation_message_or_default($cf_page_row['confirmation_message'] ?? '');
        return '<div class="confirmation_message alert alert-success">' . $cf_done . pg_form_account_message_html() . '</div>';
    }

    // Error / success messages from session
    $error_message   = isset($_SESSION['form_error'])   ? (string)$_SESSION['form_error']   : '';
    $success_message = isset($_SESSION['form_success']) ? (string)$_SESSION['form_success'] : '';

    // The form's own liveform: what the visitor typed survives a failed
    // submission in this session, and the CAPTCHA answer is validated against
    // values stored in it. custom_form.php constructs it with the same key.
    $cf_liveform = null;
    if ($form_page_id > 0 && class_exists('liveform')) {
        $cf_liveform = new liveform($form_page_id);
    }

    // A form with a fee (includes/fn/form_payment_step.php): its payment
    // step, or, while this session has the form's payment open, the payment
    // alone. Never in the SEO pass.
    $cf_payment = ($form_page_id > 0 && !pg_seo_rendering()) ? pg_form_payment_render($form_page_id, $cf_liveform) : array('kind' => '', 'html' => '');
    if ($cf_payment['kind'] === 'replace') return $cf_payment['html'];

    // Switched off ("Form Enabled"): custom_form.php refuses whatever is
    // sent, so the visitor is told before filling anything in. The designer
    // still sees the form, in edit mode and in the Preview.
    if (pg_cf_form_closed($cf_page_row, $mode)) {
        return '<div class="alert alert-secondary mb-0" role="status">' . h(lang('This form does not take entries at the moment.')) . '</div>';
    }

    // Sent before by this signed-in visitor ("If User has already submitted
    // form in the past, then show"): the message or the page takes the form's
    // place, by the rule of the classic page and of custom_form.php.
    $cf_answered = pg_cf_answered_screen($form_page_id, $cf_page_row,
        $mode === 'edit' || $mode === 'background' || pg_seo_rendering() || ($_GET['from'] ?? '') === 'control_panel');
    if ($cf_answered['show'] === 'message') {
        return '<div class="return_message alert alert-info">' . $cf_page_row['return_message'] . '</div>';
    }
    if ($cf_answered['show'] === 'page') {
        // The form may stand on that very page as well: nothing in its place.
        if ($cf_answered['page_id'] !== (int)$rendered_page_id) go($cf_answered['url']);
        return '';
    }

    // Outside its application programme's period custom_form.php refuses the
    // entry: the programme's text takes the form's place.
    $cf_outside = pg_cf_form_outside_text($form_page_id, $mode);
    if ($cf_outside !== '') return '<div class="alert alert-secondary mb-0" role="status">' . nl2br(h($cf_outside)) . '</div>';

    // Staff view: the page in edit mode, seen by someone who may edit it. The
    // same gate custom_form.php applies before it reads an office-use-only
    // field from the POST, so what is shown is what will be stored.
    $cf_staff = ($mode === 'edit' && $form_page_id > 0
                 && defined('USER_LOGGED_IN') && USER_LOGGED_IN
                 && function_exists('check_edit_access') && pg_page_edit_access($form_page_id, $cf_folder));

    // Resolve every control to the row custom_form.php will look for, and
    // re-fill what the visitor typed. The map is empty until the page has
    // been saved once - a control whose field does not exist yet renders
    // under its own name and is simply not stored, which is the harmless
    // half of "not saved yet".
    // $cf_part_id: this widget as the post names it, 0 for a form of another
    // page. $cf_typed: the liveform its controls are filled from, null while
    // the page's other form widget is the one sent back.
    $cf_part_id    = 0;
    $cf_part_map   = array();
    $cf_other_sent = false;
    $cf_typed      = $cf_liveform;
    if ($form_page_id > 0 && function_exists('pg_cf_field_map')) {
        $cf_field_map = pg_cf_field_map($form_page_id);
        // The page's own form sends the fields this widget draws and no
        // other, so a rule that names a field of the page's second form
        // widget is skipped here as custom_form.php skips it.
        if ($form_page_id === (int)$rendered_page_id) {
            $cf_drawn = array_flip(pg_form_part_drawn($tree_decoded, $form_page_id, array_values($cf_field_map)));
            if ($cf_drawn) {
                $cf_field_map = array_filter($cf_field_map, function ($row) use ($cf_drawn) { return isset($cf_drawn[(int)$row['id']]); });
                $cf_part_id = $widget_id;
            }
            $cf_other_sent = pg_form_part_other_sent($cf_liveform, $form_page_id, $widget_id);
            if ($cf_other_sent) $cf_typed = null;
        }
        $cf_part_map = $cf_field_map;
        // The Preview's case "Error": as after a submission that left the
        // first required field empty.
        pg_preview_as_custom_form_error($cf_liveform, $cf_field_map);
        // A control set to start from a named address parameter
        // (_cf.url_param) is read here, while the controls still carry the
        // names they were drawn with; the bindings rename them to row ids.
        // pg_sw_filter_request() is empty in an e-mail, the SEO pass, the
        // editor's preview and the search indexer, so nothing is filled
        // there. A form without the setting costs one strpos().
        $cf_url_values = (strpos((string)$tree_json, '"url_param"') !== false)
            ? pg_cf_url_prefill_values(_pg_cf_controls($tree_decoded, $form_page_id), $cf_field_map, pg_sw_filter_request())
            : array();
        // No SMS, no number, no box: outside the editor an SMS question the
        // visitor cannot be asked is dropped as an office-use-only field is.
        if ($mode !== 'edit') {
            $cf_sms_kept = pg_cf_drop_sms_question($cf_field_map, pg_cf_submitter_contact(), $_GET);
            foreach (array_diff_key($cf_field_map, $cf_sms_kept) as $cf_sms_key => $cf_sms_row) {
                $cf_field_map[$cf_sms_key]['_pg_cf_sms_dropped'] = 1;
            }
        }
        $cf_field_map = pg_cf_reference_ask($cf_field_map, $cf_typed, $cf_url_values);
        pg_cf_apply_field_bindings($tree_decoded, $cf_field_map, $cf_typed, $cf_folder, $cf_staff, $cf_url_values);
        // The types and the size beside every file box.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
        pg_file_box_draw_form($tree_decoded, $cf_field_map);
        // A refused submission marks the controls it failed on (the
        // bindings renamed them to the field ids the errors are kept by).
        if ($cf_typed) pg_form_mark_invalid_controls($tree_decoded, $cf_typed->field_error_texts());
    }
    // Ids are final now, including the ones invented above, so a label that
    // names nothing can be pointed at the control beside it.
    pg_cf_link_labels($tree_decoded);
    // A hint under a control is read with it.
    pg_cf_link_hints($tree_decoded);
    // A control set to offer articles (_cf.suggest_folder) asks
    // article_suggest.php as the visitor types; not in an e-mail, the SEO
    // pass or the editor's Preview. A form without one costs one strpos().
    $cf_suggest = 0;
    if ($mode !== 'background' && !pg_seo_rendering() && strpos((string)$tree_json, '"suggest_folder"') !== false) {
        $cf_suggest = pg_cf_mark_article_suggest($tree_decoded,
            (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY . '/' : '') . 'article_suggest.php');
    }

    // Filled in on someone else's behalf: said on the form, as the legacy
    // screen says it. The messages node below prints and consumes it.
    $cf_contact_off = function_exists('pg_cf_connect_to_contact_off') && pg_cf_connect_to_contact_off();
    // A background render (the editor's Preview) writes nothing to the session.
    if ($cf_contact_off && $cf_liveform && $mode !== 'background' && !pg_seo_rendering()) {
        $cf_off_notice = lang('The connect to contact feature has been disabled for this visit to this form, so your contact information will not be prefilled and will not be updated.');
        if (!in_array($cf_off_notice, $cf_liveform->get_notices(), true)) $cf_liveform->add_notice($cf_off_notice);
    }

    // Validation errors come back on the liveform, not in $_SESSION['form_error']
    // - custom_form.php marks the offending field and redirects to send_to. The
    // messages node is what prints them, scoped to THIS form so a second form
    // on the page does not show the first one's errors.
    // Unconditional: a widget whose form is not bound yet still has to be able
    // to show an error, and it was the only renderer that skipped the node
    // entirely in that case. With no form, the scope is simply the session's.
    // Messages of the page's other form widget are left to it: printing them
    // uses them up, and the answers it has to show with them.
    _pg_inject_messages_node($tree_decoded, $cf_other_sent ? 'form_widget_' . $widget_id : ($form_page_id > 0 ? (string)$form_page_id : ''));

    // Section bindings. `captcha` is the site-wide block, honoured only when
    // the CAPTCHA setting is on and the visitor is not staff — the same gate
    // get_captcha_fields() applies, so an empty container disappears
    // rather than leaving a labelled box with nothing in it.
    // The answer box of a form that was not sent is not marked either, so it
    // is drawn from an entry of its own.
    $cf_captcha_form = $cf_other_sent ? new liveform('form_widget_' . $widget_id) : $cf_liveform;
    $cf_sections = array(
        'captcha' => ($cf_captcha_form && defined('CAPTCHA') && CAPTCHA && function_exists('get_captcha_fields'))
            ? (string)get_captcha_fields($cf_captcha_form) : '',
    );
    if ($cf_other_sent) $cf_captcha_form->remove_form();
    // custom_form.php asks every visitor the CAPTCHA while it is on, so a
    // form designed without the block gets one before its submit button.
    if ($cf_sections['captcha'] !== '') pg_cf_ensure_section($tree_decoded, 'captcha');
    pg_cf_apply_section_bindings($tree_decoded, $cf_sections);
    if ($cf_payment['kind'] === 'step') pg_cf_insert_payment_step($tree_decoded, pg_form_payment_ruled($cf_payment['html'], $form_page_id, $cf_part_map), lang('Payment'));

    // "Step" breaks split the controls into fieldsets shown one at a time;
    // a form without one is left exactly as it was.
    // A stepped form keeps its answers in the browser through a reload,
    // except in the editor's Preview and the SEO pass.
    $cf_draft_key = ($mode === 'background' || pg_seo_rendering()) ? '' : pg_cf_draft_key($form_page_id, 'form', $cf_part_id);
    $cf_steps = pg_cf_apply_steps($tree_decoded, $cf_draft_key);

    // Render the full tree (loop_area present but hidden)
    $rendered = trim(_render_tree_node($tree_decoded, 0, 0));

    // Wrap in the <form> custom_form.php expects. The controls are the
    // designer's; nothing is added under them.
    if ($form_page_id > 0) {
        $cf_action  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') .
                      (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY . '/' : '') .
                      'custom_form.php';
        $cf_send_to = function_exists('get_request_uri') ? get_request_uri() : '';

        // A file field needs the multipart envelope.
        $cf_has_file = (bool) db_value(
            "SELECT COUNT(*) FROM form_fields
             WHERE page_id = '" . e($form_page_id) . "' AND type = 'file upload'"
        );
        $cf_enctype = $cf_has_file ? ' enctype="multipart/form-data"' : '';

        // The page cache may keep the form without its token, drawn time and
        // drawing's key: not a form with a payment, nor the staff view.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
        $cf_values = ($cf_payment['kind'] === '' && !$cf_staff) ? pg_form_values_mark('form:' . $form_page_id) : '';

        // Bootstrap's own validation: `novalidate` stops the browser's native
        // bubbles, `needs-validation` + the snippet turn on the styled
        // :invalid feedback on the first submit attempt. Nothing is prevented
        // that the server would have accepted — the same `required` and
        // `pattern` are checked again in custom_form.php, this only moves the
        // first "no" to before the round trip.
        $form_open = '<form action="' . h($cf_action) . '" method="post" novalidate' .
                     ' class="needs-validation pg-cf-form"' . $cf_enctype . $cf_values . '>' .
                     (function_exists('get_token_field') ? get_token_field() : '') .
                     '<input type="hidden" name="page_id" value="' . $form_page_id . '">' .
                     '<input type="hidden" name="send_to" value="' . h($cf_send_to) . '">' .
                     pg_cf_issued_field(!$cf_other_sent) .
                     ($cf_part_id > 0 ? '<input type="hidden" name="pg_form_widget" value="' . $cf_part_id . '">' : '') .
                     // A form of another page: the page drawing it, for its
                     // experiment's form goal (pg_experiment_form_event()).
                     (($rendered_page_id > 0 && $rendered_page_id !== $form_page_id) ? '<input type="hidden" name="drawn_page_id" value="' . (int) $rendered_page_id . '">' : '') .
                     ($cf_contact_off ? '<input type="hidden" name="connect_to_contact" value="false">' : '') .
                     ($cf_staff ? '<input type="hidden" name="office_use_only" value="true">' : '') .
                     pg_form_opt_in_undrawn_field($rendered, pg_cf_field_map($form_page_id));

        $rendered = $form_open . $rendered . pg_cf_validation_script()
                  . (strpos($rendered, 'data-pg-rating=') !== false ? pg_cf_rating_assets() : '')
                  . (strpos($rendered, 'data-pg-scale') !== false ? pg_cf_scale_assets() : '')
                  . (strpos($rendered, 'data-pg-picture') !== false ? pg_cf_picture_assets() : '')
                  . (strpos($rendered, 'data-pg-other') !== false ? pg_cf_other_assets() : '')
                  . (strpos($rendered, 'data-pg-table') !== false ? pg_cf_table_assets() : '')
                  . (strpos($rendered, 'data-pg-ranking') !== false ? pg_cf_ranking_assets() : '')
                  . ($cf_steps > 1 ? pg_cf_steps_script() : '')
                  . ($cf_suggest > 0 ? pg_cf_article_suggest_script() : '') . '</form>';
    }

    $values = array(
        '__form_title'      => h($form_title),
        '__error_message'   => h($error_message),
        '__success_message' => h($success_message),
        // Trees written by earlier editor builds bound the button text to
        // this; the editor drops the binding on load, the page must not go
        // blank in between.
        '__submit_label'    => h(lang('Submit')),
    );

    return _pg_member_apply_tokens($rendered, $values);
}

// Whether a designed form is drawn as closed: its page has a form that is
// switched off, and the page is neither edited nor previewed in the editor
// (mode 'background'). A page whose form was never saved is not closed.
function pg_cf_form_closed($form, $mode)
{
    if (!is_array($form) || !isset($form['enabled']) || $mode === 'edit' || $mode === 'background') return false;
    return (int)$form['enabled'] !== 1;
}

// The application programme's "Text outside the period" where a designed form
// would refuse the entry, '' where the form is drawn; the editor and its
// Preview always draw the form.
function pg_cf_form_outside_text($form_page_id, $mode)
{
    if ((int)$form_page_id <= 0 || $mode === 'edit' || $mode === 'background') return '';
    return pg_application_form_outside_text($form_page_id);
}

// ============================================================================
// calendar_view / calendar_event_view
// ============================================================================

// The calendars a calendar widget shows, [['id', 'name']]: the ones its
// config names, or every calendar when it names none.
function _pg_sw_calendars($cfg)
{
    $ids = array();
    if (!empty($cfg['calendar_ids']) && is_array($cfg['calendar_ids'])) {
        foreach ($cfg['calendar_ids'] as $id) if ((int)$id > 0) $ids[] = (int)$id;
    }
    $rows = db_items(
        "SELECT id, name FROM calendars"
        . ($ids ? " WHERE id IN (" . implode(',', array_unique($ids)) . ")" : "")
        . " ORDER BY name ASC");
    return is_array($rows) ? $rows : array();
}

// Which of day and month a date() format writes first: 'day_month',
// 'month_day', or '' for a format without both or with the year first
// ("Y-m-d"), which says nothing of the order a written date takes. Pure.
function _pg_sw_date_order($format)
{
    $format = preg_replace('/\\\\./s', '', (string)$format);
    $day    = strcspn($format, 'dj');
    $month  = strcspn($format, 'mnMF');
    $year   = strcspn($format, 'yY');
    $length = strlen($format);
    if ($day === $length || $month === $length) return '';
    if ($year < $day && $year < $month) return '';
    return ($day < $month) ? 'day_month' : 'month_day';
}

// The date() pattern of a long date on a visitor's page. $locale is the date
// format of the language a translated page is served in (pg_tr_locale()), ''
// on the site's own: its order wins over the site's $date_format. The
// punctuation is the language's (pg_date_pattern()), so the text matches the
// one the booking widget takes from the browser. Turkish differs from that
// pattern here, day first: it writes the weekday last, without a comma. Pure.
function _pg_sw_long_date_pattern($language, $date_format, $locale = '')
{
    $order = _pg_sw_date_order($locale);
    if ($order === '') $order = ($date_format === 'month_day') ? 'month_day' : 'day_month';
    $language = (string)$language;
    if ($order === 'day_month' && $language === 'tr') return 'j F Y l';
    return pg_date_pattern('long', $order, true, $language);
}

// "27 Aralık 2026 Pazar", "dimanche 27 décembre 2026" — a date the way the
// page's language writes it. date() alone prints English day and month names
// whatever the page speaks.
function _pg_sw_long_date($timestamp)
{
    $timestamp = (int)$timestamp;
    $pattern = _pg_sw_long_date_pattern(
        lang(array('info' => true)),
        defined('DATE_FORMAT') ? DATE_FORMAT : 'day_month',
        function_exists('pg_tr_locale') ? pg_tr_locale('date') : ''
    );
    return strtr(date($pattern, $timestamp), array(
        date('l', $timestamp) => lang(date('l', $timestamp)),
        date('F', $timestamp) => pg_widget_month_name((int)date('n', $timestamp)),
    ));
}

// A time in the site's clock (Site Settings: 12 or 24 hours), as the legacy
// calendar prints it.
function _pg_sw_time($timestamp)
{
    return date((defined('TIME_FORMAT') && TIME_FORMAT === 'twelve_hours') ? 'g:i A' : 'H:i', $timestamp);
}

// "10:00 – 12:00", or "All day". The legacy time_range always prints a
// 12-hour clock; this one follows the site's setting like the rest. A time
// the event hides ($start_shown and $end_shown: its Show Start Time and Show
// End Time) is left out, as pg_calendar_event_date_range() leaves it out.
function _pg_sw_time_range($all_day, $start_ts, $end_ts, $start_shown = true, $end_shown = true)
{
    if ($all_day) return lang('All day');
    if (!$start_shown) {
        return ($end_shown && $end_ts && date('Y-m-d', $end_ts) === date('Y-m-d', $start_ts))
            ? lang(array('string' => 'Ends at {var:1}', 'vars' => _pg_sw_time($end_ts))) : '';
    }
    $range = _pg_sw_time($start_ts);
    if ($end_shown && $end_ts && date('Y-m-d', $end_ts) === date('Y-m-d', $start_ts) && $end_ts > $start_ts) {
        $range .= ' – ' . _pg_sw_time($end_ts);
    }
    return $range;
}

// The whole span of an occurrence in words: "8 Eylül 2026 Salı, 10:00 – 12:00",
// or two dates for one that runs over several days. Read from the start and
// end timestamps: get_calendar_event() moves those to the requested
// recurrence, but its start_date / end_date stay the first occurrence's.
function _pg_sw_date_range($all_day, $start_ts, $end_ts, $start_shown = true, $end_shown = true)
{
    $range = _pg_sw_long_date($start_ts);
    if ($all_day) $start_shown = $end_shown = false;
    if ($end_ts && date('Y-m-d', $end_ts) !== date('Y-m-d', $start_ts)) {
        if ($start_shown && !$end_shown) $range .= ', ' . _pg_sw_time($start_ts);
        $range .= ' – ' . _pg_sw_long_date($end_ts);
        if ($end_shown) $range .= ', ' . ($start_shown ? _pg_sw_time($start_ts) . ' – ' : '') . _pg_sw_time($end_ts);
    } elseif ($start_shown) {
        $range .= ', ' . _pg_sw_time_range(false, $start_ts, $end_ts, true, $end_shown);
    } elseif ($end_shown && $end_ts) {
        $range .= ' (' . lang(array('string' => 'ends at {var:1}', 'vars' => _pg_sw_time($end_ts))) . ')';
    }
    return $range;
}

// The canvas's sample event, 23 September 2026 from 10:00 to 12:00, as a page
// writes it: its day in the site's order, its hours on the site's clock.
function pg_sw_event_date_samples()
{
    pg_widget_load('accessibility');
    $from = strtotime('2026-09-23 10:00:00');
    $to   = strtotime('2026-09-23 12:00:00');
    return array(
        '__event_date'       => pg_a11y_statement_date_text('2026-09-23'),
        '__event_time'       => _pg_sw_time($from),
        '__event_start_time' => _pg_sw_time($from),
        '__event_end_time'   => _pg_sw_time($to),
        '__event_time_range' => _pg_sw_time_range(false, $from, $to),
        '__event_date_range' => _pg_sw_date_range(false, $from, $to),
        '__event_start_date' => _pg_sw_long_date($from),
        '__event_end_date'   => _pg_sw_long_date($to),
    );
}

// A date in the widget's format; 'd M Y' spells the month out through lang().
function _pg_sw_short_date($timestamp, $format)
{
    if ($format === 'd M Y') {
        return date('d', $timestamp) . ' ' . pg_widget_month_name((int)date('n', $timestamp)) . ' ' . date('Y', $timestamp);
    }
    return date($format, $timestamp);
}

// The page a calendar widget's events link to: the configured one, else a
// page carrying a calendar event widget, else the legacy calendar event view
// page outside the Recycle Bin. 0 when there is none.
function _pg_sw_calendar_event_page_id($cfg)
{
    $page_id = isset($cfg['event_page_id']) ? (int)$cfg['event_page_id'] : 0;
    if ($page_id <= 0) {
        $pages = pg_sw_widget_pages('calendar_event_view');
        if ($pages) $page_id = (int)$pages[0]['page_id'];
    }
    if ($page_id <= 0) {
        $legacy = pg_page_type_live_row('calendar event view');
        $page_id = $legacy ? (int)$legacy['page_id'] : 0;
    }
    return max(0, $page_id);
}

// The address of that page. '' when there is none — the rows then print
// without a link.
function _pg_sw_calendar_event_page_url($cfg)
{
    $page_id = _pg_sw_calendar_event_page_id($cfg);
    return ($page_id > 0) ? _pg_member_page_url($page_id) : '';
}

// Is the event one the calendar event widget on this page may show — does it
// belong to one of the widget's calendars (to any calendar, when the widget
// names none)? The widget's answer to calendar_event_views_calendars_xref,
// which only the legacy page type has.
function pg_sw_calendar_event_page_allows($page_id, $event_id)
{
    $widget = pg_sw_page_widget($page_id, 'calendar_event_view');
    if (!$widget) return false;
    return _pg_sw_calendar_event_allowed($widget['cfg'], $event_id);
}

// $event_calendars: the event's calendars when the caller has read them
// already (_pg_sw_calendar_event_calendar_ids()).
function _pg_sw_calendar_event_allowed($cfg, $event_id, $event_calendars = null)
{
    if (!is_array($event_calendars)) $event_calendars = _pg_sw_calendar_event_calendar_ids($event_id);
    if (!$event_calendars) return false;
    $allowed = array();
    foreach (_pg_sw_calendars($cfg) as $c) $allowed[] = (int)$c['id'];
    return count(array_intersect($event_calendars, $allowed)) > 0;
}

// The calendars an event is in.
function _pg_sw_calendar_event_calendar_ids($event_id)
{
    $ids = array();
    foreach ((array)db_items("SELECT calendar_id FROM calendar_events_calendars_xref WHERE calendar_event_id = '" . (int)$event_id . "'") as $r) {
        $ids[] = (int)$r['calendar_id'];
    }
    return $ids;
}

// The edit pencil on one occurrence of an event, for whoever may edit the
// event (pg_sw_can_edit_calendar_event()). The edit screen gets the
// occurrence's number, as the legacy event page's edit button gives it: with
// reservations kept per occurrence, it shows that occurrence's spots.
function _pg_sw_calendar_event_edit_chip($html, $event_id, $recurrence_number, $calendar_ids)
{
    if (!pg_sw_can_edit_calendar_event($calendar_ids)) return $html;
    $params = ((int)$recurrence_number > 0) ? array('recurrence_number' => (int)$recurrence_number) : array();
    return pg_sw_add_edit_chip($html, pg_sw_backend_edit_url('edit_calendar_event.php', $event_id, $params), lang('Edit the event'), 'calendar');
}

// One event occurrence as row values (raw). $event is a get_calendar() row;
// $detail, when given, is get_calendar_event() for it.
function _pg_sw_calendar_event_values($event, $detail, $link_base, $date_format, $calendar_names)
{
    $start_ts = strtotime($event['event_start_date'] . ' ' . $event['event_start_time']);
    $all_day  = ((int)$event['all_day'] === 1);
    $url = '';
    if ($link_base !== '') {
        $url = $link_base . '?id=' . (int)$event['id']
             . (!empty($event['recurrence_number']) ? '&recurrence_number=' . (int)$event['recurrence_number'] : '');
    }
    $names = array();
    foreach ((isset($event['calendars']) ? (array)$event['calendars'] : array()) as $cid) {
        if (isset($calendar_names[(int)$cid])) $names[] = $calendar_names[(int)$cid];
    }
    $start_shown = !isset($event['show_start_time']) || (int)$event['show_start_time'] === 1;
    $end_time = ''; $range = ''; $location = ''; $time_range = _pg_sw_time_range($all_day, $start_ts, null, $start_shown);
    if (is_array($detail)) {
        $end_ts   = strtotime($detail['end_date_and_time']);
        $location = (string)$detail['location'];
        $end_shown = !isset($detail['show_end_time']) || (int)$detail['show_end_time'] === 1;
        if (!$all_day && $end_ts && $end_shown) $end_time = _pg_sw_time($end_ts);
        $time_range = _pg_sw_time_range($all_day, $start_ts, $end_ts, $start_shown, $end_shown);
        $range = _pg_sw_date_range($all_day, $start_ts, $end_ts, $start_shown, $end_shown);
    }
    return array(
        '__event_title'          => (string)$event['name'],
        '__event_url'            => $url,
        '__event_excerpt'        => (string)$event['short_description'],
        '__event_date'           => _pg_sw_short_date($start_ts, $date_format),
        '__event_day'            => date('j', $start_ts),
        '__event_month'          => pg_widget_month_name((int)date('n', $start_ts)),
        '__event_weekday'        => lang(date('l', $start_ts)),
        '__event_time'           => ($all_day || !$start_shown) ? '' : _pg_sw_time($start_ts),
        '__event_end_time'       => $end_time,
        '__event_time_range'     => $time_range,
        '__event_date_range'     => $range,
        '__event_location'       => $location,
        '__event_calendar_names' => implode(', ', $names),
        '__event_is_all_day'     => $all_day ? '1' : '',
        // The event's series as an .ics file, from the event page.
        '__event_ical_url'       => ($link_base !== '') ? $link_base . '?id=' . (int)$event['id'] . '&icalendar=true' : '',
        // The renderer fills these for a layout that asks for them
        // (pg_sw_calendar_place_values()).
        '__event_places_text'    => '',
        '__event_is_full'        => '',
        '__event_is_bookable'    => '',
        '__event_began_earlier'  => '',
    );
}

// The dates of one event occurrence as the typed fill reads them
// (pg_sw_fill_typed()): a date format after one of these tokens formats the
// occurrence itself, as the form views format a date field, not the words
// the widget wrote. A timed event is a date and time, so 'd.m.Y H:i' shows
// when it starts; an all-day event is a date, whose time letters read
// 00:00. The end only when it is known.
function _pg_sw_calendar_event_times($start_ts, $end_ts = null, $all_day = false)
{
    $type   = $all_day ? 'date' : 'date and time';
    $layout = $all_day ? 'Y-m-d' : 'Y-m-d H:i:s';
    $times  = array();
    if ($start_ts) {
        $start = array('type' => $type, 'data' => date($layout, $start_ts));
        $times['__event_date']       = $start;
        $times['__event_start_date'] = $start;
    }
    if ($end_ts) {
        $times['__event_end_date'] = array('type' => $type, 'data' => date($layout, $end_ts));
    }
    return $times;
}

// The order view's date tokens typed for a date format (pg_sw_fill_typed()):
// the order's time (a unix time stamp) as a date and time, the planned
// arrival and the last day of withdrawal ('Y-m-d') as dates. A date left
// out (none, or 0000-00-00) leaves its token to the configured format.
function _pg_sw_order_view_dates($order_ts, $arrival_date, $withdrawal_deadline)
{
    $dates = array();
    if ((int)$order_ts > 0) {
        $dates['__order_date'] = array('type' => 'date and time', 'data' => date('Y-m-d H:i:s', (int)$order_ts));
    }
    foreach (array('__arrival_date' => $arrival_date, '__withdrawal_deadline' => $withdrawal_deadline) as $key => $day) {
        $day = substr(trim((string)$day), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && $day !== '0000-00-00') {
            $dates[$key] = array('type' => 'date', 'data' => $day);
        }
    }
    return $dates;
}

// The month (or week) grid for section=month_grid: a Bootstrap table, one
// cell per day, the day's events listed in it. Days of the neighbouring
// months pad the first and last week, dimmed and without events.
function _pg_sw_calendar_grid_html($range_start, $range_end, $focus_month, $events_by_day, $week_start, $link_base)
{
    $days = ($week_start === 'sunday')
        ? array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')
        : array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
    // Fixed layout: seven equal columns whatever a day holds; a long title
    // is cut (text-truncate) instead of widening its column.
    $html = '<div class="table-responsive"><table class="table table-bordered table-sm mb-0 pg-sw-calendar-grid" style="table-layout:fixed;min-width:42rem"><thead><tr>';
    foreach ($days as $d) {
        // The dictionary's own short names (Pzt, Cmt …): cutting the long
        // name to three letters makes Pazartesi and Pazar, Cuma and
        // Cumartesi the same.
        $html .= '<th scope="col" class="text-center small fw-semibold"><abbr title="' . h(lang($d)) . '" class="text-decoration-none">' . h(lang(substr($d, 0, 3))) . '</abbr></th>';
    }
    $html .= '</tr></thead><tbody>';
    $today = date('Y-m-d');
    foreach (pg_sw_calendar_grid_days($range_start, $range_end, 42) as $i => $ts) {
        if ($i % 7 === 0) $html .= '<tr>';
        $key     = date('Y-m-d', $ts);
        $outside = ($focus_month !== null && (int)date('n', $ts) !== $focus_month);
        $classes = 'align-top p-1' . ($outside ? ' bg-body-tertiary text-body-tertiary' : '') . ($key === $today ? ' table-active' : '');
        $html .= '<td class="' . $classes . '" style="width:14.28%;height:6rem">'
               . '<div class="small fw-semibold mb-1">' . date('j', $ts) . '</div>';
        if (!$outside && !empty($events_by_day[$key])) {
            $html .= '<ul class="list-unstyled small mb-0">';
            foreach ($events_by_day[$key] as $ev) {
                $label = h(($ev['__event_time'] !== '' ? $ev['__event_time'] . ' ' : '') . $ev['__event_title']);
                $html .= '<li class="text-truncate">' . ($ev['__event_url'] !== ''
                    ? '<a href="' . h($ev['__event_url']) . '" class="link-underline link-underline-opacity-0" title="' . h($ev['__event_title']) . '">' . $label . '</a>'
                    : $label) . '</li>';
            }
            $html .= '</ul>';
        }
        $html .= '</td>';
        if ($i % 7 === 6) $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}

// The calendar's empty-state sentence. One setting serves every view the
// visitor can switch to (a month, a week, the upcoming list), so the default
// names no period. The editor wrote "There are no events this month." into
// every new widget's settings, in the panel's language; that stored default
// reads as the default too. The editor's twin is _swCalendarEmptyMessage().
function pg_sw_calendar_empty_message($stored)
{
    $stored = is_string($stored) ? $stored : '';
    if ($stored === '' || in_array($stored, array('There are no events this month.', 'Bu ay etkinlik yok.'), true)) {
        return lang('There are no events to show.');
    }
    return $stored;
}

// Render a 'calendar_view' system widget: the events of the widget's
// calendars, monthly, weekly, of one day or upcoming, one loop row per occurrence —
// recurring events and their exceptions expanded exactly as the legacy
// calendar view does (get_calendar()).
//
// cfg: calendar_ids (empty = every calendar), default_view ('monthly' |
//   'weekly' | 'daily' | 'upcoming'; a visitor switches between the first
//   two, the other two are fixed),
//   number_of_upcoming_events, week_start ('monday' | 'sunday'),
//   event_page_id, date_format, empty_message.
// URL (the legacy calendar's own): date (MM-DD-YYYY), view, calendar_id.
// Static tokens: ^^__period_label^^, ^^__month_name^^, ^^__year^^,
//   ^^__prev_url^^, ^^__next_url^^, ^^__today_url^^, ^^__event_count^^,
//   ^^__view^^, ^^__empty_message^^, ^^__next_entries^^.
// Row tokens: see _pg_sw_calendar_event_values().
// The daily view ("Day with times", widgets_calendar_day.php) shows one day:
// its entries in the loop, the seven days of its week in calendar.days.
// Sections: calendar_picker (calendar + view select), month_grid,
// classic_calendar (the whole calendar as the classic page draws it).
// Visibility (eo_visible_if): has_navigation, has_events, no_events.
function _render_system_widget_calendar_view($tree_json, $widget_id, $cfg = array())
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // Nothing posts to the calendar (the legacy page prints no messages); the
    // name keeps the node from taking the messages of a form beside it.
    _pg_inject_messages_node($tree, 'calendar_view');

    pg_widget_load('calendar');
    $classic = pg_sw_classic_calendar_drawn($tree_json);
    if ($classic === 'alone') {
        pg_cf_apply_section_bindings($tree, array('classic_calendar' => pg_sw_classic_calendar_html($cfg, _pg_sw_calendars($cfg))));
        return trim(_render_tree_node($tree, 0, 0));
    }

    // The event page's "back" link returns here.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');
    $kept = pg_page_cache_calendar_kept($cfg);
    $back_script = pg_sw_keep_calendar_address($kept);

    $calendars = _pg_sw_calendars($cfg);
    $calendar_names = array();
    foreach ($calendars as $c) $calendar_names[(int)$c['id']] = (string)$c['name'];

    $default_view = (isset($cfg['default_view']) && in_array($cfg['default_view'], array('monthly', 'weekly', 'daily', 'upcoming'), true))
        ? $cfg['default_view'] : 'monthly';
    $view = $default_view;
    $daily = ($default_view === 'daily');
    if (!$daily && $default_view !== 'upcoming' && isset($_GET['view']) && in_array($_GET['view'], array('monthly', 'weekly'), true)) {
        $view = $_GET['view'];
    }
    $calendar_id = (isset($_GET['calendar_id']) && isset($calendar_names[(int)$_GET['calendar_id']])) ? (int)$_GET['calendar_id'] : 0;
    $week_start  = (isset($cfg['week_start']) && $cfg['week_start'] === 'sunday') ? 'sunday' : 'monday';
    // One of the widget's formats, or the site's own when none is chosen.
    $date_format = (isset($cfg['date_format']) && in_array($cfg['date_format'], array('d.m.Y', 'Y-m-d', 'd M Y'), true)) ? $cfg['date_format'] : pg_sw_default_date_format('date');
    $limit       = (isset($cfg['number_of_upcoming_events']) && (int)$cfg['number_of_upcoming_events'] > 0) ? min(500, (int)$cfg['number_of_upcoming_events']) : 10;

    // The focus date: ?date=MM-DD-YYYY as the legacy links write it.
    $focus = strtotime(date('Y-m-d'));
    if (isset($_GET['date']) && is_scalar($_GET['date'])
        && preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', (string)$_GET['date'], $m)
        && checkdate((int)$m[1], (int)$m[2], (int)$m[3])) {
        $focus = mktime(0, 0, 0, (int)$m[1], (int)$m[2], (int)$m[3]);
    }

    // The range the view covers.
    if ($daily) {
        // The day asked for, else today or the next day with an entry left;
        // its entries are read with it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');
        $asked = pg_calendar_view_date(isset($_GET['date']) ? $_GET['date'] : '');
        $day   = pg_sw_calendar_day_read($calendar_id ? array($calendar_id) : array_keys($calendar_names),
            ($asked !== '') ? date('Y-m-d', $focus) : '', time());
        $focus = $range_start = $range_end = strtotime($day['day']);
    } elseif ($view === 'weekly') {
        $offset      = ($week_start === 'sunday') ? (int)date('w', $focus) : ((int)date('N', $focus) - 1);
        $range_start = strtotime('-' . $offset . ' days', $focus);
        $range_end   = strtotime('+6 days', $range_start);
    } else {
        $range_start = mktime(0, 0, 0, (int)date('n', $focus), 1, (int)date('Y', $focus));
        $range_end   = mktime(0, 0, 0, (int)date('n', $focus), (int)date('t', $focus), (int)date('Y', $focus));
    }

    // Occurrences. get_calendar() expands recurrences month by month; a week
    // that straddles two months asks for both. An occurrence lasting several
    // days belongs to the range when any of its days does: the months back
    // to the look-back (two months) are read too, and an earlier occurrence
    // joins when it runs into the range (pg_sw_calendar_view_occurrences()).
    $events = array();
    if ($calendars) {
        if ($daily) {
            $events = $day['events'];
        } elseif ($view === 'upcoming') {
            $events = (array)get_calendar($calendar_id ?: '', $calendars, 'upcoming', 'published', '', '', '', $limit, 'array');
        } else {
            // Compared as dates: a week stepped back from a day that starts
            // at 01:00 (clocks forward at midnight) starts at 01:00 too, and
            // its first day's midnight would fall before it.
            $first_day = date('Y-m-d', $range_start);
            $last_day  = date('Y-m-d', $range_end);
            $lookback  = strtotime(pg_sw_calendar_lookback_day($first_day));
            $read      = array();
            $months    = (int)date('Y', $range_end) * 12 + (int)date('n', $range_end) - ((int)date('Y', $lookback) * 12 + (int)date('n', $lookback));
            for ($i = 0; $i <= $months; $i++) {
                $mk = date('m-01-Y', mktime(0, 0, 0, (int)date('n', $lookback) + $i, 1, (int)date('Y', $lookback)));
                foreach ((array)get_calendar($calendar_id ?: '', $calendars, 'monthly', 'published', '', $mk, '', '', 'array') as $ev) {
                    $read[] = $ev;
                }
            }
            // The stored times of the earlier occurrences' events, in one
            // query; an event ending on its start day never runs into the
            // range, so it is not read and its occurrences stay out.
            $event_times = array();
            $earlier_ids = pg_sw_calendar_view_earlier_ids($read, $first_day);
            if ($earlier_ids) {
                foreach ((array)db_items(
                    "SELECT id, start_time, end_time FROM calendar_events
                     WHERE id IN (" . implode(',', array_map('intval', $earlier_ids)) . ")
                     AND DATE(end_time) > DATE(start_time)") as $row) {
                    $event_times[(int)$row['id']] = $row;
                }
            }
            $events = pg_sw_calendar_view_occurrences($read, $first_day, $last_day, $event_times);
        }
    }
    $events = array_slice($events, 0, 500);
    // The Preview's cases "Empty" and "Long".
    $events = pg_preview_as_rows($events);

    // Navigation.
    $path  = _pg_sw_current_path();
    $nav   = function ($ts) use ($path) {
        $params = _pg_sw_query_params();
        if ($ts === null) unset($params['date']); else $params['date'] = date('m-d-Y', $ts);
        $qs = http_build_query($params);
        return $path . ($qs !== '' ? '?' . $qs : '');
    };
    $prev_url = $next_url = $today_url = '';
    if ($view === 'monthly') {
        $prev_url  = $nav(mktime(0, 0, 0, (int)date('n', $range_start) - 1, 1, (int)date('Y', $range_start)));
        $next_url  = $nav(mktime(0, 0, 0, (int)date('n', $range_start) + 1, 1, (int)date('Y', $range_start)));
        $today_url = $nav(null);
        $period    = pg_widget_month_name((int)date('n', $range_start)) . ' ' . date('Y', $range_start);
    } elseif ($view === 'weekly') {
        $prev_url  = $nav(strtotime('-7 days', $range_start));
        $next_url  = $nav(strtotime('+7 days', $range_start));
        $today_url = $nav(null);
        $period    = _pg_sw_short_date($range_start, $date_format) . ' – ' . _pg_sw_short_date($range_end, $date_format);
    } elseif ($daily) {
        // A week back or on, the same day of it.
        $prev_url  = $nav(strtotime(pg_sw_calendar_day_step($day['day'], -7)));
        $next_url  = $nav(strtotime(pg_sw_calendar_day_step($day['day'], 7)));
        $today_url = $nav(null);
        $period    = _pg_sw_long_date($range_start);
    } else {
        $period = lang('Upcoming Events');
    }

    // Split before the sections go in, so the section markup never lands in
    // the per-event template.
    $link_base = _pg_sw_calendar_event_page_url($cfg);

    // Row values; the details (end time, location, the full range) cost a
    // query per event, so they are read only when the layout asks for them —
    // or when the month grid (the section or the grid lists) needs an
    // event's end to show it on every day it spans.
    $probe = json_encode($tree);
    $has_grid = !$daily && ($view !== 'upcoming') && (strpos($probe, '"section":"month_grid"') !== false);
    $has_grid_lists = ($view !== 'upcoming') && (strpos($probe, '"source":"calendar.') !== false);
    // The event's allow-listed values (widgets_entity_fields.php) come from
    // the details too, and two columns the details leave out from one query.
    $entity_wanted = pg_sw_entity_wanted('calendar_event', $probe);
    $needs_detail = $has_grid || $has_grid_lists || $entity_wanted || (bool)preg_match('/__event_(end_time|date_range|location|time_range)/', $probe);
    $entity_extra = array();
    if ($entity_wanted) {
        $entity_ids = array();
        foreach ($events as $ev) $entity_ids[] = (int)$ev['id'];
        $entity_extra = pg_sw_entity_event_read($entity_ids);
    }
    // The places left, and in the daily view every detail, are read for all
    // the rows at once.
    $has_places  = (bool)preg_match('/__event_(places_text|is_full|is_bookable)/', $probe);
    $day_details = array();
    if ($daily || $has_places) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');
        $day_details = pg_sw_calendar_occurrence_details($events);
    }
    if ($kept && ($view === 'upcoming' || $day_details)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');
        pg_page_cache_calendar_ends($day_details ?: pg_sw_calendar_occurrence_details($events));
    }
    if ($needs_detail && !$daily) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
        pg_event_ticket_kinds_prime(array_column($events, 'id'));
    }
    $rows = array();
    $row_events = array();
    $by_day = array();
    foreach ($events as $ev) {
        $day_detail = isset($day_details[(int)$ev['id'] . '-' . (int)$ev['recurrence_number']]) ? $day_details[(int)$ev['id'] . '-' . (int)$ev['recurrence_number']] : null;
        $detail = $daily ? $day_detail : ($needs_detail ? get_calendar_event($ev['id'], $ev['recurrence_number']) : null);
        $vals = _pg_sw_calendar_event_values($ev, $detail, $link_base, $date_format, $calendar_names);
        if ($has_places && $day_detail) $vals = array_merge($vals, pg_sw_calendar_place_values($day_detail, time()));
        if ($view !== 'upcoming' && $ev['event_start_date'] < date('Y-m-d', $range_start)) $vals['__event_began_earlier'] = '1';
        // Main loop rows only: a grid list's event rows keep the loop's own tokens.
        $rows[] = $entity_wanted
            ? $vals + pg_sw_entity_values('calendar_event',
                is_array($detail) ? $detail + (isset($entity_extra[(int)$ev['id']]) ? $entity_extra[(int)$ev['id']] : array()) : null,
                array('date_format' => $date_format))
            : $vals;
        $row_events[] = $ev;
        $end_ts = is_array($detail) ? strtotime($detail['end_date_and_time']) : false;
        $last   = strtotime(pg_sw_calendar_occurrence_last_day($ev['event_start_date'], $end_ts));
        // An occurrence that started before the range is written from the
        // range's first day: the days before it are not drawn.
        $first  = max(strtotime($ev['event_start_date']), strtotime(date('Y-m-d', $range_start)));
        foreach (pg_sw_calendar_grid_days($first, $last, $daily ? 1 : 62) as $d) {
            $by_day[date('Y-m-d', $d)][] = array('__event_began_earlier' => (date('Y-m-d', $d) > $ev['event_start_date']) ? '1' : '') + $vals;
        }
    }

    // Sections.
    $picker = '';
    if ($default_view !== 'upcoming') {
        pg_widget_load('calendar');
        $picker = pg_sw_calendar_picker_html($path, _pg_sw_hidden_query_inputs(array('calendar_id', 'view')), $calendars, $calendar_id, $view);
    }
    // The days the grid draws: a week, or a month padded to whole weeks. The
    // strip of the daily view is the week of its day.
    $grid_start  = $range_start;
    $grid_end    = $range_end;
    if ($daily) {
        $strip      = pg_sw_calendar_day_strip($day['day']);
        $grid_start = strtotime($strip[0]);
        $grid_end   = strtotime($strip[6]);
    }
    $focus_month = null;
    if ($view === 'monthly') {
        $focus_month = (int)date('n', $range_start);
        $lead  = ($week_start === 'sunday') ? (int)date('w', $range_start) : ((int)date('N', $range_start) - 1);
        $trail = ($week_start === 'sunday') ? (6 - (int)date('w', $range_end)) : (7 - (int)date('N', $range_end));
        $grid_start = strtotime('-' . $lead . ' days', $range_start);
        $grid_end   = strtotime('+' . $trail . ' days', $range_end);
    }
    $grid = '';
    if ($view !== 'upcoming' && !$daily) {
        $grid = _pg_sw_calendar_grid_html($grid_start, $grid_end, $focus_month, $by_day, $week_start, $link_base);
    }
    $classic_html = '';
    if ($classic !== '') {
        // It brings the script that remembers the calendar's address.
        $classic_html = pg_sw_classic_calendar_html($cfg, $calendars);
        $back_script = '';
    }
    pg_cf_apply_section_bindings($tree, array('calendar_picker' => $picker, 'month_grid' => $grid, 'classic_calendar' => $classic_html));
    // Each day and week is an address of its own, without an end: robots
    // are not sent along them.
    pg_sw_stamp_nofollow($tree, $daily ? array('__day_url', '__prev_url', '__next_url') : array('__day_url'));
    // Visibility bindings (eo_visible_if): the upcoming view has no period
    // to step through, so its navigation goes.
    _eo_apply_visibility_bindings($tree, array(
        'has_navigation' => $view !== 'upcoming',
        'has_events'     => count($rows) > 0,
        'no_events'      => count($rows) === 0,
    ));

    $split = _split_widget_tree($tree);
    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree, 0, 0));
        $static_html   = '';
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) $loop_template .= _render_tree_node($child, 0, 0);
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }
    // The grid lists' rows (widgets_lists_calendar.php), filed once the
    // tree is drawn: only a widget that drew such a list keeps them.
    if ($has_grid_lists) {
        pg_sw_list_publish('calendar', pg_sw_list_calendar_rows($grid_start, $grid_end, $focus_month, $by_day, $week_start, $date_format, date('Y-m-d'), $nav, $daily ? $day['day'] : ''));
    }

    $loop_rendered = '';
    if ($loop_template !== '' && $static_html !== '') {
        // No page opens an event: its name is text, as in the month grid.
        if ($link_base === '') {
            foreach (pg_sw_calendar_event_addresses() as $name) $loop_template = pg_sw_lists_unlink($loop_template, '^^' . $name . '^^');
        }
        foreach ($rows as $i => $vals) {
            // A date format after the event's date formats the occurrence
            // itself, with its start time unless it lasts all day.
            $row_event = $row_events[$i];
            $times = _pg_sw_calendar_event_times(
                strtotime($row_event['event_start_date'] . ' ' . $row_event['event_start_time']),
                null,
                (int)$row_event['all_day'] === 1
            );
            $row_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($loop_template, pg_sw_escape_token_values($vals), $times));
            $row_html = pg_sw_uniquify_row_ids($row_html, $widget_id, $i);
            // The pencil on every occurrence, for whoever may edit the event.
            // The month grid's one-line entries get none: they link to the
            // event page, which carries it.
            $ev = $row_events[$i];
            $loop_rendered .= _pg_sw_calendar_event_edit_chip($row_html, $ev['id'],
                isset($ev['recurrence_number']) ? $ev['recurrence_number'] : 0,
                isset($ev['calendars']) ? (array)$ev['calendars'] : array());
        }
    }

    $empty_message = pg_sw_calendar_empty_message(isset($cfg['empty_message']) ? $cfg['empty_message'] : '');
    $static_values = pg_sw_escape_token_values(array(
        '__period_label'  => $period,
        '__month_name'    => pg_widget_month_name((int)date('n', $range_start)),
        '__year'          => date('Y', $range_start),
        '__prev_url'      => $prev_url,
        '__next_url'      => $next_url,
        '__today_url'     => $today_url,
        '__event_count'   => (string)count($rows),
        '__view'          => $view,
        '__empty_message' => $rows ? '' : $empty_message,
        '__next_entries'  => ($daily && $day['moved']) ? lang(array('string' => 'Next entries: {var:1}', 'vars' => $period)) : '',
        // The key the grid lists read outside a weeks list: the whole grid.
        '__week_key'      => '0',
    ));
    if ($static_html === '') {
        return pg_sw_sweep_tokens(_pg_sw_fill_tokens($loop_template, $static_values)) . $back_script;
    }
    $static_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($static_html, $static_values));
    return str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html) . $back_script;
}

// Why an event's reservations are closed, for the widget: the sale of the date
// has closed, else the event's own "no places left" message, its product's
// "out of stock" message or both. They are rich text (HTML); their paragraphs go (_pg_rich_text_to_inline()), as
// a design prints them in a paragraph. Pure.
function pg_sw_calendar_event_closed_message($event)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    if (!empty($event['sale_closed'])) return h(pg_event_sale_closed_text());
    $messages = array();
    if (pg_event_date_full($event)) $messages[] = _pg_rich_text_to_inline($event['no_remaining_spots_message']);
    if ((int)$event['inventory'] === 1 && (int)$event['inventory_quantity'] === 0 && (int)$event['backorder'] === 0) $messages[] = _pg_rich_text_to_inline($event['out_of_stock_message']);
    return trim(implode(' ', array_filter($messages, 'strlen')));
}

// Render a 'calendar_event_view' system widget: one event occurrence, read
// from ?id= and ?recurrence_number= as the calendar's links write them — the
// designer's layout filled once, the widget's answer to the legacy
// Calendar Event View page.
//
// An event outside the widget's calendars, unpublished or missing shows the
// not-found message instead of its fields. Reservations post to the legacy
// reserve_calendar_event.php, which accepts a page carrying this widget.
//
// cfg: calendar_ids (empty = every calendar), not_found_message.
// Tokens: ^^__event_title^^, ^^__event_date_range^^, ^^__event_start_date^^,
//   ^^__event_start_time^^, ^^__event_end_date^^, ^^__event_end_time^^,
//   ^^__event_time_range^^, ^^__event_location^^, ^^__event_excerpt^^,
//   ^^__event_description^^ (HTML), ^^__event_notes^^ (HTML),
//   ^^__back_url^^ (the calendar the visitor came from),
//   ^^__reservation_message^^ (inline HTML), ^^__not_found_message^^.
// Section: reserve_form. Visibility (eo_visible_if): event_found,
//   event_not_found, has_location, has_description, has_notes, can_reserve,
//   has_reservation_message, has_back_url.
function _render_system_widget_calendar_event_view($tree_json, $widget_id, $cfg = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    _pg_inject_messages_node($tree, 'reserve_calendar_event');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');

    $event_id   = (isset($_GET['id']) && is_scalar($_GET['id'])) ? (int)$_GET['id'] : 0;
    $recurrence = (isset($_GET['recurrence_number']) && is_scalar($_GET['recurrence_number'])) ? max(0, (int)$_GET['recurrence_number']) : 0;
    $event = ($event_id > 0) ? get_calendar_event($event_id, $recurrence) : false;
    // The event's calendars, read once: for the widget's own calendars and
    // for the pencil's rights.
    $event_calendars = array();
    $shown = false;
    if (is_array($event) && (int)$event['published'] === 1) {
        $event_calendars = _pg_sw_calendar_event_calendar_ids($event_id);
        // A repeat past the last one, or a date removed from the calendar,
        // does not take place: the not-found message instead.
        $shown = _pg_sw_calendar_event_allowed($cfg, $event_id, $event_calendars)
            && pg_calendar_event_occurrence_takes_place($event, $recurrence);
    }

    // The way back is this visit's, and a visit without one gets no link. An
    // event at its own address goes into the page cache without it.
    $back_kept = $shown && pg_page_cache_event_shown($event, $recurrence) && pg_event_back_mark($tree);
    if (!$back_kept) pg_page_cache_personal('calendar_back');

    $values = array(
        '__event_title' => '', '__event_date_range' => '', '__event_start_date' => '', '__event_start_time' => '',
        '__event_end_date' => '', '__event_end_time' => '', '__event_time_range' => '', '__event_location' => '',
        '__event_excerpt' => '', '__event_description' => '', '__event_notes' => '', '__reservation_message' => '',
        '__back_url' => isset($_SESSION['software']['last_calendar_view_url']) ? (string)$_SESSION['software']['last_calendar_view_url'] : '',
        '__not_found_message' => '',
        '__event_ical_url' => '',
    );
    $reserve_form = '';
    $times = array();
    if (!$shown) {
        $values['__not_found_message'] = (!empty($cfg['not_found_message']) && is_string($cfg['not_found_message']))
            ? $cfg['not_found_message'] : lang('The requested calendar event could not be found.');
        // An address that names an event or a date that is not there is a 404,
        // as a record's is; the bare page only stays out of the index, and
        // one converted from the classic type answers 404 as well. Such a
        // page ends in the error page for an event that is not there.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
        if (isset($_GET['id']) && is_scalar($_GET['id']) && trim((string)$_GET['id']) !== '') {
            pg_converted_missing_event_answer($event, $recurrence);
            pg_sw_item_missing(true);
        } else {
            pg_converted_bare_item_answer('calendar_event_view');
            pg_sw_item_view_bare(true);
        }
    } else {
        $start_ts = strtotime($event['start_date_and_time']);
        $end_ts   = strtotime($event['end_date_and_time']);
        $all_day  = ((int)$event['all_day'] === 1);
        $times    = _pg_sw_calendar_event_times($start_ts, $end_ts, $all_day);
        $start_shown = ((int)$event['show_start_time'] === 1);
        $end_shown   = ((int)$event['show_end_time'] === 1);

        $values = array_merge($values, array(
            '__event_title'       => (string)$event['name'],
            '__event_date_range'  => _pg_sw_date_range($all_day, $start_ts, $end_ts, $start_shown, $end_shown),
            '__event_start_date'  => _pg_sw_long_date($start_ts),
            '__event_start_time'  => ($all_day || !$start_shown) ? '' : _pg_sw_time($start_ts),
            '__event_end_date'    => _pg_sw_long_date($end_ts),
            '__event_end_time'    => ($all_day || !$end_shown) ? '' : _pg_sw_time($end_ts),
            '__event_time_range'  => _pg_sw_time_range($all_day, $start_ts, $end_ts, $start_shown, $end_shown),
            '__event_location'    => (string)$event['location'],
            '__event_excerpt'     => (string)$event['short_description'],
            '__event_description' => (string)$event['full_description'],
            '__event_notes'       => (string)$event['notes_content'],
            // The whole series as an .ics file, served by get_page.php for
            // this page (?icalendar=true), as the legacy event page offers it.
            '__event_ical_url'    => _pg_sw_current_path() . '?id=' . $event_id . '&icalendar=true',
        ));

        // Reservation — the same gates the legacy page applies.
        if ((int)$event['reservations'] === 1 && (string)$event['product_id'] !== ''
            && (int)$event['product_enabled'] === 1 && $end_ts >= time()) {
            $has_spots = empty($event['sale_closed']) && !pg_event_date_full($event);
            $in_stock  = ((int)$event['inventory'] === 0 || (int)$event['inventory_quantity'] > 0 || (int)$event['backorder'] === 1);
            if ($has_spots && $in_stock) {
                // Several kinds of ticket: the form lists them.
                $reserve_form = pg_event_ticket_form($event, $recurrence, pg_sw_drawn_page_id(), get_request_uri());
                $label = ((string)$event['reserve_button_label'] !== '') ? (string)$event['reserve_button_label'] : lang('Reserve');
                pg_widget_load('calendar');
                if ($reserve_form === '') $reserve_form = pg_sw_calendar_reserve_form_html(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/reserve_calendar_event.php',
                    get_token_field(), get_request_uri(), pg_sw_drawn_page_id(), $event_id, $recurrence, $label);
            } else {
                $values['__reservation_message'] = pg_sw_calendar_event_closed_message($event);
                // A full date offers its waiting list in the reserve form's place.
                $reserve_form = empty($event['sale_closed']) ? pg_event_ticket_form($event, $recurrence, pg_sw_drawn_page_id(), get_request_uri()) : '';
                if ($reserve_form === '') $reserve_form = pg_stock_notify_event_line($event, (int)$recurrence, pg_sw_drawn_page_id(), get_request_uri());
            }
        }
    }

    // The event's allow-listed values (widgets_entity_fields.php); the two
    // columns get_calendar_event() leaves out are read only when bound.
    $entity_row = null;
    if ($shown) {
        $entity_extra = pg_sw_entity_wanted('calendar_event', $tree_json) ? pg_sw_entity_event_read(array($event_id)) : array();
        $entity_row = $event + (isset($entity_extra[$event_id]) ? $entity_extra[$event_id] : array());
        if (!empty($entity_row['last_modified_timestamp'])) {
            $times['__event_updated_date'] = array('type' => 'date and time', 'data' => date('Y-m-d H:i:s', (int)$entity_row['last_modified_timestamp']));
        }
    }
    $_cev_entity = pg_sw_entity_values('calendar_event', $entity_row, array('date_format' => pg_sw_default_date_format('date')));
    $values += $_cev_entity;
    // The event is the page's record (page_facts.php).
    pg_page_record_publish('calendar_event', $shown ? $_cev_entity : null);

    pg_cf_apply_section_bindings($tree, array('reserve_form' => $reserve_form));
    // Visibility bindings (eo_visible_if): the event's own blocks give way to
    // the not-found notice, and a block whose value is empty goes with it
    // instead of leaving a heading over nothing.
    _eo_apply_visibility_bindings($tree, array(
        'event_found'             => $shown,
        'event_not_found'         => !$shown,
        'has_location'            => $values['__event_location'] !== '',
        'has_description'         => trim(strip_tags($values['__event_description'])) !== '',
        'has_notes'               => trim(strip_tags($values['__event_notes'])) !== '',
        'can_reserve'             => $reserve_form !== '',
        'has_reservation_message' => $values['__reservation_message'] !== '',
        'has_back_url'            => $back_kept || ($values['__back_url'] !== ''),
    ));

    $html = trim(_render_tree_node($tree, 0, 0));
    $values = pg_sw_escape_token_values($values, array('__event_description', '__event_notes', '__reservation_message'));
    $html = str_replace('<!--pg-loop-slot-->', '', pg_sw_sweep_tokens(_pg_sw_fill_tokens($html, $values, $times)));
    if ($back_kept && strpos($html, 'data-pg-calendar-back="') !== false) {
        if ($values['__back_url'] === '') $html = pg_event_back_taken($html) ?? $html;
        $html .= pg_event_back_script();
    }
    // The pencil on the event, for whoever may edit it.
    if ($shown && pg_sw_edit_chips_on()) {
        $html = _pg_sw_calendar_event_edit_chip($html, $event_id, $recurrence, $event_calendars);
    }
    return $html;
}

// ============================================================================
// Edit chips — the pencil an editor sees on what they may edit
// ============================================================================
// The legacy edit mode drew a pencil on every region, product and comment
// once a switch in the toolbar was on. A designed page has no such switch:
// the page itself is edited in the visual editor, and what its widgets show
// - a product, a product group, a submitted form, a comment - is edited in
// the panel. So the pencil is simply there for a user who may edit that
// record, in the record's top-left corner on every page (the comment card
// keeps its share button top right through Bootstrap's physical utilities,
// so a chip that followed a right-to-left page would cover it), and it
// opens the record's edit screen, which brings them back here.

/**
 * Whether a render draws edit chips, from values already read: a signed-in
 * user's own page view only. A page drawn for the search index or the SEO
 * score (the designer's canvas and Preview too) draws none, and so does a
 * page drawn as an e-mail body: a campaign, a form's confirmation or an order
 * receipt goes to other people even when an editor's request builds it.
 *
 * @param bool $signed_in         a user is signed in
 * @param bool $background_render search index or SEO render
 * @param bool $email             the page is an e-mail body
 */
function pg_sw_edit_chips_rule($signed_in, $background_render, $email)
{
    return (bool)$signed_in && !$background_render && !$email;
}

/** Whether this render draws edit chips (pg_sw_edit_chips_rule()). */
function pg_sw_edit_chips_on()
{
    $ctx = pg_sw_render_context();
    return pg_sw_edit_chips_rule(
        defined('USER_LOGGED_IN') && USER_LOGGED_IN === true && defined('USER_ID') && (int)USER_ID > 0,
        (function_exists('pg_seo_rendering') && pg_seo_rendering())
            || (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true),
        !empty($ctx['email'])
    );
}

/** Products and product groups: the rule the legacy catalog pencil used. */
function pg_sw_can_edit_products()
{
    return pg_sw_edit_chips_on()
        && ((defined('USER_ROLE') && (int)USER_ROLE < 3) || (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE === true));
}

/**
 * Submitted forms of one custom form: the rule edit_submitted_form.php lets
 * in without a form item view page - a manager, or a user who manages forms
 * and may edit the form's folder.
 */
function pg_sw_can_edit_submitted_forms($custom_form_page_id)
{
    static $folder_ok = array();
    if (!pg_sw_edit_chips_on()) return false;
    if (defined('USER_ROLE') && (int)USER_ROLE <= 2) return true;
    if (!(defined('USER_MANAGE_FORMS') && USER_MANAGE_FORMS === true)) return false;
    $pid = (int)$custom_form_page_id;
    if (!isset($folder_ok[$pid])) {
        $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . $pid . "' LIMIT 1");
        $folder_ok[$pid] = function_exists('check_edit_access') && (pg_page_edit_access($pid, $folder) === true);
    }
    return $folder_ok[$pid];
}

/**
 * The rule edit_calendar_event.php applies, from values already read: staff
 * (role 0-2) always; a user (role 3) only with the calendars right, one of
 * the event's calendars among their own and, for a published event, the
 * right to publish events.
 *
 * @param int   $role               USER_ROLE
 * @param bool  $manage_calendars   user_manage_calendars
 * @param bool  $publish_events     user_publish_calendar_events
 * @param array $user_calendar_ids  the user's calendars (users_calendars_xref)
 * @param array $event_calendar_ids the event's calendars
 * @param bool  $published          whether the event is published
 */
function pg_sw_calendar_event_edit_rule($role, $manage_calendars, $publish_events, $user_calendar_ids, $event_calendar_ids, $published)
{
    if ((int)$role < 3) return true;
    if (!$manage_calendars || ($published && !$publish_events)) return false;
    $mine = array_map('intval', (array)$user_calendar_ids);
    foreach ((array)$event_calendar_ids as $cid) {
        if (in_array((int)$cid, $mine, true)) return true;
    }
    return false;
}

/**
 * Calendar events: whether the signed-in user may open edit_calendar_event.php
 * for an event in these calendars. A page shows only published events, so a
 * user (role 3) also needs the right to publish events. Their rights and
 * calendars are read once per request.
 */
function pg_sw_can_edit_calendar_event($event_calendar_ids, $published = true)
{
    static $own = null;
    if (!pg_sw_edit_chips_on()) return false;
    $role = defined('USER_ROLE') ? (int)USER_ROLE : 3;
    if ($role < 3) return true;
    if ($own === null) {
        $own = array('manage' => false, 'publish' => false, 'calendars' => array());
        $row = db_item("SELECT user_manage_calendars, user_publish_calendar_events FROM user WHERE user_id = '" . (int)USER_ID . "' LIMIT 1");
        if (is_array($row) && $row['user_manage_calendars'] === 'yes') {
            $own['manage']  = true;
            $own['publish'] = ($row['user_publish_calendar_events'] === 'yes');
            foreach ((array)db_items("SELECT calendar_id FROM users_calendars_xref WHERE user_id = '" . (int)USER_ID . "'") as $r) {
                $own['calendars'][] = (int)$r['calendar_id'];
            }
        }
    }
    return pg_sw_calendar_event_edit_rule($role, $own['manage'], $own['publish'], $own['calendars'], $event_calendar_ids, $published);
}

/**
 * A control-panel edit screen for one record, returning to this page.
 * $params are further query parameters of the screen, before send_to.
 */
function pg_sw_backend_edit_url($script, $id, $params = array())
{
    $back = function_exists('get_request_uri') ? (string)get_request_uri() : '';
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
         . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
         . '/' . $script . '?id=' . (int)$id
         . ($params ? '&' . http_build_query($params, '', '&') : '')
         . ($back !== '' ? '&send_to=' . urlencode($back) : '');
}

/**
 * The chips' stylesheet: only what a style attribute cannot say. The record
 * is the chip's positioning box (zero specificity: a design that positions
 * the record itself wins); the chip fades in on hover and focus and grows
 * under the pointer (!important, over the plain opacity and transform the
 * chip carries); it draws no pseudo-element a design gives links; it is not
 * printed (visibility: its display is pinned); a heading or breadcrumb that
 * hosts the chip or follows it moves its text clear of the chip. The chip's
 * size, shape and colours need none of it. Written once per page by
 * pg_sw_edit_chip_css_inject().
 */
function pg_sw_edit_chip_css()
{
    return '<style id="pg-edit-chip-css">'
        . ':where(.pg-edit-host){position:relative}'
        . '.pg-edit-chip::before,.pg-edit-chip::after{content:none!important;display:none!important}'
        . '.pg-edit-host:hover>.pg-edit-chip,.pg-edit-chip:focus-visible{opacity:1!important}'
        . '.pg-edit-chip:hover{transform:scale(1.08)!important}'
        . ':is(h1,h2,h3,h4,h5,h6,.breadcrumb).pg-edit-host,.pg-edit-chip+:is(h1,h2,h3,h4,h5,h6,nav,.breadcrumb){padding-inline-start:2.4rem}'
        . '.pg-edit-chip:focus-visible{outline:2px solid #fff!important;outline-offset:2px!important}'
        . '@media (hover:none){.pg-edit-chip{opacity:.9!important}}'
        . '@media print{.pg-edit-chip{visibility:hidden!important}}'
        . '</style>';
}

/**
 * The chips' stylesheet in a finished page that shows a chip: once, in its
 * head (in front of a page without one). Asked of the whole page
 * (get_page_content()), not written with the first chip: that chip may
 * belong to output thrown away later - a list hidden by "Show only when"
 * draws its rows before it is cut - and the stylesheet went with it.
 *
 * @param string $html the page
 * @return string
 */
function pg_sw_edit_chip_css_inject($html)
{
    $html = (string)$html;
    if (strpos($html, 'class="pg-edit-chip ') === false || strpos($html, 'id="pg-edit-chip-css"') !== false) {
        return $html;
    }
    $head_end = stripos($html, '</head>');
    if ($head_end === false) return pg_sw_edit_chip_css() . $html;
    return substr($html, 0, $head_end) . pg_sw_edit_chip_css() . substr($html, $head_end);
}

/**
 * Put an edit chip in the first element of a rendered record
 * (pg_sw_insert_edit_chip()). A record that holds a value condition gets it
 * from the widget's finish pass instead, in the first element the record
 * keeps once its conditions are resolved (pg_sw_finish_defer_chip()): put
 * in at once, it went with an element a condition cut.
 *
 * @param string $html  one record's markup
 * @param string $url   the edit screen
 * @param string $title what the chip says to a screen reader and on hover
 * @param string $tone  page | ecommerce | forms | calendar
 */
function pg_sw_add_edit_chip($html, $url, $title, $tone = 'page')
{
    if ($url !== '' && pg_sw_finish_holds_condition($html)) {
        $deferred = pg_sw_finish_defer_chip($html, $url, $title, $tone);
        if ($deferred !== null) return $deferred;
    }
    return pg_sw_insert_edit_chip($html, $url, $title, $tone);
}

/**
 * Put an edit chip in the first element of a rendered record and mark that
 * element as its host. A record whose first element cannot hold one - a
 * void element, a table row, a link or button (a link in a link is not
 * HTML) - is left as it is; its detail page carries the chip instead.
 *
 * The chip's look and place are written on the chip and its icon with
 * !important, because a design's rules for links, svg and pictures
 * ("a {display:block}", ".card svg {width:100%}", ".row > *", ".ratio > *")
 * reach them too and made the pencil as wide as a card's picture, in the
 * flow above it. It sits .5rem inside the record's top-left corner in
 * either direction (right is auto). The record is its positioning box
 * through the page's stylesheet (pg_sw_edit_chip_css()), not a position
 * written on the record, which would override the design's own. Opacity and transform stay plain
 * declarations, which a design's rules cannot reach either; the stylesheet
 * raises them on hover and focus.
 *
 * @param string $html  one record's markup
 * @param string $url   the edit screen
 * @param string $title what the chip says to a screen reader and on hover
 * @param string $tone  page | ecommerce | forms | calendar
 */
function pg_sw_insert_edit_chip($html, $url, $title, $tone = 'page')
{
    if ($url === '' || !preg_match('/^(\s*(?:<!--.*?-->\s*)*)<([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', (string)$html, $m)) {
        return $html;
    }
    $tag = strtolower($m[2]);
    if (in_array($tag, array('a', 'button', 'img', 'input', 'br', 'hr', 'source', 'meta', 'link', 'area', 'col', 'embed',
                             'wbr', 'track', 'param', 'form', 'script', 'style', 'template', 'tr', 'td', 'th',
                             'thead', 'tbody', 'tfoot', 'select', 'textarea', 'svg', 'picture', 'video', 'iframe'), true)) {
        return $html;
    }
    $attrs = $m[3];
    if (preg_match('/\sclass\s*=\s*"[^"]*"/i', $attrs)) {
        $attrs = preg_replace('/(\sclass\s*=\s*")([^"]*)"/i', '$1$2 pg-edit-host"', $attrs, 1);
    } elseif (preg_match("/\\sclass\\s*=\\s*'[^']*'/i", $attrs)) {
        $attrs = preg_replace("/(\\sclass\\s*=\\s*')([^']*)'/i", "\$1\$2 pg-edit-host'", $attrs, 1);
    } else {
        $attrs = rtrim($attrs, " \t\n\r/") . ' class="pg-edit-host"';
    }
    $backgrounds = array(
        'page'      => 'rgba(25,118,210,.92)',
        'ecommerce' => 'rgba(85,139,47,.94)',
        'forms'     => 'rgba(128,95,167,.94)',
        'calendar'  => 'rgba(93,64,55,.94)',
    );
    $tone = isset($backgrounds[$tone]) ? $tone : 'page';
    // justify-self / align-self: the corner, where a browser that aligns
    // positioned boxes would otherwise follow a design's alignment.
    $chip_style = 'position:absolute!important;top:.5rem!important;right:auto!important;bottom:auto!important;left:.5rem!important;'
                . 'z-index:6!important;display:flex!important;align-items:center!important;justify-content:center!important;'
                . 'justify-self:start!important;align-self:start!important;box-sizing:border-box!important;'
                . 'width:1.9rem!important;height:1.9rem!important;min-width:0!important;min-height:0!important;'
                . 'max-width:none!important;max-height:none!important;margin:0!important;padding:0!important;'
                . 'border:0!important;border-radius:50%!important;background:' . $backgrounds[$tone] . '!important;'
                . 'color:#fff!important;box-shadow:0 2px 6px rgba(0,0,0,.28)!important;font-size:1rem!important;'
                . 'line-height:1!important;text-decoration:none!important;float:none!important;pointer-events:auto!important;'
                . 'transition:opacity .15s,transform .15s!important;opacity:.55;transform:none';
    $svg_style  = 'display:block!important;flex:none!important;position:static!important;float:none!important;'
                . 'width:.9rem!important;height:.9rem!important;min-width:0!important;min-height:0!important;'
                . 'max-width:none!important;max-height:none!important;margin:0!important;padding:0!important;'
                . 'border:0!important;transform:none!important;opacity:1!important;color:inherit!important;'
                . 'fill:currentColor!important;pointer-events:none!important';
    $chip = '<a class="pg-edit-chip pg-edit-chip-' . $tone . '" href="' . h($url) . '" title="' . h($title) . '" aria-label="' . h($title) . '" rel="nofollow" style="' . $chip_style . '">'
          . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false" style="' . $svg_style . '">'
          . '<path style="fill:currentColor!important;stroke:none!important" d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/>'
          . '</svg></a>';
    return $m[1] . '<' . $m[2] . $attrs . '>' . $chip . substr((string)$html, strlen($m[0]));
}
