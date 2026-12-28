<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Templates: e-mail designs, SMS texts and WhatsApp
 * templates in one tab, in look A's cards and rows. The SMS texts are
 * listed with their state and text (includes/fn/messages_templates.php)
 * and still edited on the SMS Messages card. The WhatsApp templates are
 * listed as read from Meta, with their type, language, approval state and
 * a rejection's reason; Refresh reads them again, New template and each
 * row open the template designer (whatsapp_template.php). The E-mail designs card
 * shows the ready designs, the site's own and the pages to copy from. The settings' texts, Refresh and the
 * WhatsApp card are for role <= 2 only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
include_once('liveform.class.php');

$user = validate_user();
validate_email_access($user);

// A ready e-mail design's preview, drawn as it is sent in the site's
// colours and with its logo (a new design starts with them), for the frames
// of the E-mail designs card (sandboxed there: no script runs).
if (isset($_GET['preview']) && is_string($_GET['preview'])) {
    if (!pg_email_ready_design_valid($_GET['preview'])) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo pg_email_ready_design_html($_GET['preview'], pg_email_palette_vars(pg_email_site_palette()), pg_email_site_logo());
    exit;
}

$liveform = new liveform('messages_templates');
$templates_manager = ((int) $user['role'] <= 2);
$templates_self = PATH . SOFTWARE_DIRECTORY . '/messages_templates.php';

if ($_POST) {

    validate_token_field();

    $templates_action = (isset($_POST['templates_action']) && is_string($_POST['templates_action'])) ? $_POST['templates_action'] : '';

    if (($templates_action === 'whatsapp_refresh') && $templates_manager) {

        // A refresh reads up to ten pages from Meta, so a site gets a
        // ceiling per hour in the firewall's rate buckets (fails open when
        // they are not there); the general job reads on its own anyway.
        if (function_exists('waf_rate_exceeded') && isset(db::$con) && db::$con
            && waf_rate_exceeded('site', 'whatsapp-templates', 30, 3600)) {
            $liveform->add_warning(lang('The templates were not read: the limit of thirty reads an hour was reached. Try again in the next hour.'));
        } else {
            // The browser's other requests do not wait for Meta.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
            $templates_session = pg_session_release();
            $templates_read = pg_whatsapp_templates_refresh();

            if ($templates_read['ok']) {
                $liveform->add_notice(lang(array(
                    'string' => 'The templates were read from Meta: {var:1} added, {var:2} updated, {var:3} removed.',
                    'vars'   => array($templates_read['added'], $templates_read['changed'], $templates_read['removed']),
                )));
            } else {
                $liveform->add_warning($templates_read['error']);
            }

            pg_session_settle($templates_session);
        }
    }

    go($templates_self);
}

$body = $liveform->output_errors() . $liveform->get_warnings() . $liveform->output_notices();

// The SMS texts and the WhatsApp card sit in the settings, so they are for
// role <= 2, who may open them.
if ($user['role'] < 3) {
    $body .= pg_messages_template_sms_card(
        pg_messages_template_sms_rows(
            pg_sms_message_events(),
            pg_sms_message_settings(),
            defined('ERP_ENABLED') && ERP_ENABLED,
            function_exists('pg_booking_ready') && pg_booking_ready(),
            pg_sms_queue_list_kinds()
        ),
        pg_settings_link('contact', 'pgset-sms-messages')
    );
}

// The WhatsApp templates: what was read from Meta, for everyone who may
// open the tab; Refresh and the way to the card for role <= 2.
$templates_settings = $templates_manager ? pg_settings_link('contact', 'pgset-whatsapp') : '';
$templates_upgraded = pg_whatsapp_templates_ready();
$templates_set_up = pg_whatsapp_ready();
$templates_sync = $templates_upgraded ? pg_whatsapp_templates_sync() : array('checked' => 0, 'ok' => false, 'error' => '');
$templates_demo = function_exists('pg_demo') && pg_demo();

if (!$templates_upgraded) {
    $templates_sub = lang('The WhatsApp templates are not available yet; run the upgrade.');
} elseif ($templates_demo) {
    $templates_sub = lang('A demonstration site does not read WhatsApp templates.');
} elseif (!$templates_set_up) {
    $templates_sub = lang('Connect WhatsApp to read the account\'s message templates from Meta.');
} elseif ($templates_sync['checked'] > 0) {
    $templates_sub = lang(array(
        'string' => 'Read from Meta every six hours, last {var:1}.',
        'vars'   => array(get_relative_time(array('timestamp' => $templates_sync['checked'], 'format' => 'plain_text', 'mid_sentence' => true))),
    ));
} else {
    $templates_sub = lang('Read from Meta every six hours; not read yet.');
}

$body .= pg_messages_template_whatsapp_card(
    pg_messages_template_whatsapp_rows($templates_upgraded ? pg_whatsapp_templates_list() : array()),
    array(
        'sub' => $templates_sub,
        'error' => ($templates_upgraded && $templates_set_up && !$templates_sync['ok'] && ($templates_sync['checked'] > 0)) ? $templates_sync['error'] : '',
        'refresh' => ($templates_manager && $templates_upgraded && $templates_set_up && !$templates_demo) ? $templates_self : '',
        'token' => get_token_field(),
        'settings' => $templates_settings,
        'empty' => ($templates_upgraded && $templates_set_up) ? lang('No templates on the account yet. Templates made in WhatsApp Manager show here once Meta lists them.') : '',
        // The designer is a manager's, as the WhatsApp settings card is
        // (whatsapp_template.php); it needs the templates' table only.
        'designer' => ($templates_manager && $templates_upgraded) ? 'whatsapp_template.php' : '',
    )
);

// The ready e-mail designs, then the site's own: the pages in the
// e-mail designs folder (none read before the folder exists).
$templates_email_folder = pg_email_designs_folder_id(false);
$templates_email_pages = array();

if ($templates_email_folder > 0) {
    $templates_email_pages = db_items(
        "SELECT page_id, page_name, page_style, page_timestamp FROM page
        WHERE page_folder = '" . (int) $templates_email_folder . "' AND page_style > 0
        ORDER BY page_timestamp DESC LIMIT 50"
    );
}

// A designer also gets the template's e-mail pages and earlier campaigns'
// pages to copy from.
$templates_designer = ((int) $user['role'] <= 1);

$body .= pg_messages_template_email_card(
    pg_messages_template_email_rows(is_array($templates_email_pages) ? $templates_email_pages : array()),
    $templates_designer,
    $templates_self,
    $templates_designer ? pg_email_design_copy_list() : array()
);

echo pg_messages_tab_page('templates', $user, lang('E-mail designs and message texts to start a send from.'), $body);

$liveform->remove_form();
