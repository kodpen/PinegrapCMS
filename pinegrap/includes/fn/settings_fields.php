<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site settings fields that may be changed one by one: the catalogue (field,
 * where it is kept, its label as the Site Settings screen shows it, its card
 * and its limit), the check and normalisation each one gets, and the write of
 * one or more of them with what a card's save does after it writes.
 *
 * The cards' saves (includes/settings/<pane>.save.php) pass these fields'
 * posted values through pg_settings_field_value() before their own UPDATE, so
 * a value written from a Workspace proposal (kind setting,
 * includes/workspace/changes.php) is checked exactly as the screen checks
 * it. A field not in the catalogue does not exist for this module: it is
 * neither read nor written here.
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
 * The fields, in the order the screen shows them. Per field: pane (the Site
 * Settings category), card (its section id), store (config: a column of the
 * config row; config_text: a row of config_text), key (the column or the
 * config_text name), kind (text, long, enum, bool), limit (characters for
 * text and long, the values for enum, 0 for bool) and label. Pure but for
 * lang().
 *
 * Text limits are the screen's own (an input's maxlength, or what the save
 * cuts at) or, where the screen sets none, the narrowest column a site has
 * (a TEXT column on an upgraded site, VARCHAR in the setup SQL).
 *
 * @return array field => entry
 */
function pg_settings_field_catalogue()
{
    $organization = function ($key, $label, $limit) {
        return array('pane' => 'general', 'card' => 'pgset-organization', 'store' => 'config', 'key' => $key, 'kind' => 'text', 'limit' => $limit, 'label' => $label);
    };

    return array(
        'organization_name'      => $organization('organization_name', lang('Organization Name'), 100),
        'organization_address_1' => $organization('organization_address_1', lang('Organization Address') . ' 1', 100),
        'organization_address_2' => $organization('organization_address_2', lang('Organization Address') . ' 2', 100),
        'organization_city'      => $organization('organization_city', lang('Organization City'), 100),
        'organization_state'     => $organization('organization_state', lang('Organization State'), 100),
        'organization_zip_code'  => $organization('organization_zip_code', lang('Organization Zip Code'), 10),
        'organization_country'   => $organization('organization_country', lang('Organization Country'), 100),
        'organization_phone'     => array('store' => 'config_text') + $organization('organization_phone', lang('Organization Phone'), 100),
        'date_format' => array('pane' => 'general', 'card' => 'pgset-datetime', 'store' => 'config', 'key' => 'date_format', 'kind' => 'enum',
            'limit' => array('month_day', 'day_month'), 'label' => lang('Date Format')),
        'time_format' => array('pane' => 'general', 'card' => 'pgset-datetime', 'store' => 'config', 'key' => 'time_format', 'kind' => 'enum',
            'limit' => array('twelve_hours', 'twenty_four_hours'), 'label' => lang('Time Format')),
        'title' => array('pane' => 'seo', 'card' => 'pgset-seo', 'store' => 'config', 'key' => 'title', 'kind' => 'text',
            'limit' => 255, 'label' => lang('Web Browser Title')),
        'meta_description' => array('pane' => 'seo', 'card' => 'pgset-seo', 'store' => 'config', 'key' => 'meta_description', 'kind' => 'text',
            'limit' => 255, 'label' => lang('Web Browser Description')),
        'max_image_preview_large' => array('pane' => 'seo', 'card' => 'pgset-seo', 'store' => 'config', 'key' => 'max_image_preview_large', 'kind' => 'bool',
            'limit' => 0, 'label' => lang('Allow large image previews in search results')),
        'share_card' => array('pane' => 'seo', 'card' => 'pgset-social', 'store' => 'config_text', 'key' => 'share_card', 'kind' => 'bool',
            'limit' => 0, 'label' => lang('Share card')),
        'strutured_data' => array('pane' => 'seo', 'card' => 'pgset-structured', 'store' => 'config', 'key' => 'strutured_data', 'kind' => 'bool',
            'limit' => 0, 'label' => lang('Describe pages to search engines with structured data')),
        'llms_txt' => array('pane' => 'seo', 'card' => 'pgset-ai', 'store' => 'config', 'key' => 'llms_txt', 'kind' => 'bool',
            'limit' => 0, 'label' => lang('Publish llms.txt')),
        'chat_widget_title' => array('pane' => 'contact', 'card' => 'pgset-chat-site', 'store' => 'config', 'key' => 'chat_widget_title', 'kind' => 'text',
            'limit' => 100, 'label' => lang('Bubble label')),
        'chat_welcome_message' => array('pane' => 'contact', 'card' => 'pgset-chat-site', 'store' => 'config', 'key' => 'chat_welcome_message', 'kind' => 'long',
            'limit' => 500, 'label' => lang('Welcome message')),
    );
}

/**
 * The names of the cards the fields sit on, as the screen's section list
 * (includes/settings/registry.php) names them. Pure but for lang().
 *
 * @return array card => label
 */
function pg_settings_field_cards()
{
    return array(
        'pgset-organization' => lang('Organization'),
        'pgset-datetime'     => lang('Date and time'),
        'pgset-seo'          => lang('Search engines'),
        'pgset-social'       => lang('Social sharing'),
        'pgset-structured'   => lang('Structured data'),
        'pgset-ai'           => lang('AI crawlers'),
        'pgset-chat-site'    => lang('Chat on the site'),
    );
}

/**
 * The catalogue's fields this site keeps: a field whose column or table an
 * upgrade has not made yet is left out, as its card leaves it out.
 *
 * @return array field => entry
 */
function pg_settings_fields_offered()
{
    $out = array();

    foreach (pg_settings_field_catalogue() as $name => $field) {
        $kept = ($field['store'] === 'config_text') ? pg_schema_has('config_text') : pg_schema_has('config', $field['key']);

        if ($kept) {
            $out[$name] = $field;
        }
    }

    return $out;
}

/**
 * A field's value as the card's save writes it, from what was posted (null
 * when the field was not posted). Each line is the card's own rule, moved
 * here so the screen and a proposal share it. Pure.
 *
 * @param string $name  a field of pg_settings_field_catalogue()
 * @param mixed  $value
 * @return string|int
 */
function pg_settings_field_value($name, $value)
{
    switch ((string) $name) {
        // The Organization card writes what was typed; a TEXT column takes it.
        case 'organization_name':
        case 'organization_address_1':
        case 'organization_address_2':
        case 'organization_city':
        case 'organization_state':
        case 'organization_zip_code':
        case 'organization_country':
        case 'title':
        case 'meta_description':
            return is_scalar($value) ? (string) $value : '';

        case 'organization_phone':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

            return pg_organization_phone_clean($value);

        // An ENUM column; a value it does not list is stored as '' by the
        // non-strict session, so '' is what such a value is.
        case 'date_format':
        case 'time_format':
            $field = pg_settings_field_catalogue()[$name];

            return in_array($value, $field['limit'], true) ? (string) $value : '';

        // A switch: on only when its box was ticked.
        case 'max_image_preview_large':
        case 'strutured_data':
        case 'llms_txt':
            return (is_scalar($value) && ((string) $value === '1')) ? 1 : 0;

        // config_text keeps an off switch as no row.
        case 'share_card':
            return (is_scalar($value) && ((string) $value === '1')) ? '1' : '';

        // Empty means the language file's own label.
        case 'chat_widget_title':
            return mb_substr(trim(is_scalar($value) ? (string) $value : ''), 0, 100);

        case 'chat_welcome_message':
            return mb_substr(is_scalar($value) ? (string) $value : '', 0, 500);
    }

    return '';
}

/**
 * The fields' current values, read from where each is kept, for the fields
 * named only.
 *
 * @param string[] $names fields of pg_settings_fields_offered()
 * @return array field => value as pg_settings_field_value() gives it
 */
function pg_settings_fields_read(array $names)
{
    $fields = pg_settings_fields_offered();
    $columns = array();
    $out = array();

    foreach ($names as $name) {
        if (isset($fields[$name]) && ($fields[$name]['store'] === 'config')) {
            $columns[] = '`' . $fields[$name]['key'] . '`';
        }
    }

    $row = $columns ? db_item("SELECT " . implode(', ', array_unique($columns)) . " FROM config LIMIT 1") : array();
    $row = is_array($row) ? $row : array();

    foreach ($names as $name) {
        if (!isset($fields[$name])) {
            continue;
        }

        $raw = ($fields[$name]['store'] === 'config_text') ? pg_config_text($fields[$name]['key']) : ($row[$fields[$name]['key']] ?? '');

        // A switch reads back as the box it would tick.
        if ($fields[$name]['kind'] === 'bool') {
            $raw = ((int) $raw === 1) ? '1' : '';
        }

        $out[$name] = pg_settings_field_value($name, $raw);
    }

    return $out;
}

/**
 * Why these fields cannot be written together, '' when they can: each a
 * field this site keeps, all of one card. Pure.
 *
 * @param string[] $names
 * @param array    $fields pg_settings_fields_offered()
 * @return string
 */
function pg_settings_fields_refusal(array $names, array $fields)
{
    if (empty($names)) {
        return lang('Name at least one setting.');
    }

    $card = '';

    foreach ($names as $name) {
        if (!isset($fields[$name])) {
            return lang(array('string' => '{var:1} is not a setting that can be changed from here.', 'vars' => (string) $name));
        }

        if (($card !== '') && ($fields[$name]['card'] !== $card)) {
            return lang('One change holds the settings of one card of Site Settings.');
        }

        $card = $fields[$name]['card'];
    }

    return '';
}

/**
 * Writes fields of one card as its save does: the config columns in one
 * UPDATE that stamps who changed the row and when, a config_text row with
 * pg_config_text_save(); then the System Status tiles forgotten, as the
 * screen does after a save. The Site Log's line, the audit trail's line on
 * the config row and the stored pages made old are the caller's
 * (ws_change_write(), pg_page_cache_ws_change_dirties()).
 *
 * @param array $values  field => value; each passes pg_settings_field_value()
 * @param int   $user_id who applies it
 * @return array ok, error, said (plain sentences on what followed a new name
 *               or address of the company, and where the old one still stands)
 */
function pg_settings_fields_write(array $values, $user_id)
{
    $fields = pg_settings_fields_offered();
    $refusal = pg_settings_fields_refusal(array_keys($values), $fields);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'said' => array());
    }

    $sets = array();
    $texts = array();

    foreach ($values as $name => $value) {
        $value = pg_settings_field_value($name, ($fields[$name]['kind'] === 'bool') ? (empty($value) ? '' : '1') : $value);

        if ($fields[$name]['store'] === 'config_text') {
            $texts[$fields[$name]['key']] = (string) $value;
        } else {
            $sets[] = '`' . $fields[$name]['key'] . "` = '" . e((string) $value) . "'";
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
    $company_before = pg_company_identity();
    $mail_senders_before = pg_mail_queue_senders();
    $saved = true;

    if ($sets) {
        $sets[] = "last_modified_user_id = '" . (int) $user_id . "'";
        $sets[] = 'last_modified_timestamp = UNIX_TIMESTAMP()';

        if (db("UPDATE config SET " . implode(', ', $sets)) === false) {
            return array('ok' => false, 'error' => lang('The setting could not be saved.'), 'said' => array());
        }
    }

    foreach ($texts as $key => $value) {
        $saved = pg_config_text_save($key, $value) && $saved;
    }

    // What the software stored with the old name and address follows, as
    // after the General screen's save.
    $said = pg_company_renamed($company_before);
    pg_mail_queue_senders_follow($mail_senders_before);

    if (!$saved) {
        return array('ok' => false, 'error' => lang('The setting could not be saved.'), 'said' => array());
    }

    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    return array('ok' => true, 'error' => '', 'said' => array_merge($said['notices'], $said['warnings']));
}

/**
 * Refusals of a pane's number boxes. The save writes a figure held to its
 * limits, so one past them would be stored as the limit nobody typed and
 * reported as saved. A box left empty or not posted is the save's to decide.
 * Pure.
 *
 * @param array $post  $_POST
 * @param array $rules field => (label, least, most[, true for an amount,
 *                     whose fraction the save rounds])
 * @return array field => refusal
 */
function pg_settings_figure_refusals($post, $rules)
{
    $refused = array();

    foreach ($rules as $field => $rule) {
        $typed = (isset($post[$field]) && is_scalar($post[$field])) ? trim((string) $post[$field]) : '';

        if ($typed === '') {
            continue;
        }

        if (!empty($rule[3])) {
            $figure = str_replace(',', '.', $typed);
            $fits = preg_match('/^[0-9]+(\.[0-9]+)?$/D', $figure) && ((float) $figure >= $rule[1]) && ((float) $figure <= $rule[2]);
        } else {
            $fits = preg_match('/^[0-9]+$/D', $typed) && ((float) $typed >= $rule[1]) && ((float) $typed <= $rule[2]);
        }

        if (!$fits) {
            $refused[$field] = lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($rule[0], $rule[1], $rule[2])));
        }
    }

    return $refused;
}
