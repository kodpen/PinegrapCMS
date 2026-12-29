<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends: every message the site sends in one list, the
 * e-mail, SMS and WhatsApp queues' single messages and the campaigns
 * (includes/fn/messages_sends.php), with the tiles, the channel, source,
 * state and period filters, Run now, and each row's Retry and Delete under
 * its own queue's rules. The queue rows are for role <= 2 (they hold
 * password resets and receipts); a role 3 campaign maker sees their own
 * campaigns. ?view=calendar draws what waits to be sent by day and hour
 * instead (includes/fn/messages_calendar.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends_message.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php');

$user = validate_user();
validate_email_access($user);

include_once('liveform.class.php');
$liveform = new liveform('messages_sends');

$sends_manager = ((int) $user['role'] <= 2);
// One e-mail by its id, as the bell's failed e-mail notice opens it: only
// for whom may read the queue.
$sends_filters = pg_messages_sends_filters($sends_manager ? $_GET : array_diff_key($_GET, array('message' => 0)));
$sends_self = PATH . SOFTWARE_DIRECTORY . '/' . pg_messages_sends_url($sends_filters);

// A campaign row's fold asks for its recipients.
if (isset($_GET['recipients'])) {
    $sends_fold = pg_messages_sends_recipients_html($user, $_GET['recipients']);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(($sends_fold === null) ? array('status' => 'error') : array('status' => 'success', 'html' => $sends_fold));
    exit;
}

if ($_POST) {

    validate_token_field();

    $sends_action = (isset($_POST['sends_action']) && is_string($_POST['sends_action'])) ? $_POST['sends_action'] : '';

    if (($sends_action === 'run_now') && $sends_manager) {

        // Each text or WhatsApp message is a paid call to the provider, so a
        // press sends no more than the general job does in one run; the same
        // for e-mail.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

        // The three bounded runs take up to 55 seconds, past a common
        // max_execution_time; a run cut off mid-send would leave a message
        // whose outcome is unknown.
        if (function_exists('set_time_limit')) {
            pg_time_limit(90);
        }

        $sends_totals = pg_messages_sends_run_totals(array(
            pg_mail_queue_ready() ? pg_mail_queue_run(10, 20) : null,
            pg_sms_queue_ready() ? pg_sms_queue_run(20) : null,
            pg_whatsapp_queue_ready() ? pg_whatsapp_queue_run(10, 15) : null,
        ));

        $liveform->add_notice(lang(array(
            'string' => 'Queues worked: {var:1} sent, {var:2} not sent.',
            'vars'   => array($sends_totals['sent'], $sends_totals['failed']),
        )));

    } else {

        $sends_outcome = pg_messages_sends_action($user, $sends_action);

        // E-mail is worked by the general job or mail_job.php, text
        // messages by the general job only.
        if ($sends_outcome === 'queued') {
            $liveform->add_notice(lang('The message will be sent on the next run of the general job or mail_job.php.'));
        } elseif ($sends_outcome === 'queued_sms') {
            $liveform->add_notice(lang('The message will be sent on the next run of the general job.'));
        } elseif ($sends_outcome === 'sent') {
            $liveform->add_notice(lang('The message was sent.'));
        } elseif ($sends_outcome === 'unsent') {
            $liveform->add_warning(lang('The message could not be sent; its last error is in the list. While the queue is inactive it waits until Run now is pressed.'));
        } elseif ($sends_outcome === 'given_up') {
            $liveform->add_warning(lang('The message could not be sent and will not be tried again; its reason is in the list.'));
        } elseif ($sends_outcome === 'blocked') {
            $liveform->add_warning(lang('Not sent: the address bounced or complained.'));
        } elseif ($sends_outcome === 'offer_key') {
            $liveform->add_warning(lang('This WhatsApp message carried a single-use offer code that was switched off when it failed, so it is not sent again. Send the template anew.'));
        } elseif ($sends_outcome === 'deleted') {
            $liveform->add_notice(lang('Deleted.'));
        }
    }

    go($sends_self);
}

$sends_now = time();

// The calendar view: what waits to be sent, by day and hour. It only reads.
if (isset($_GET['view']) && ($_GET['view'] === 'calendar')) {
    echo
    pg_page_shell(array(
            'title'               => lang('Sending calendar'),
            'extra classes'       => 'campaign messages-area',
            'icon'                => 'campaign',
            'heading'             => lang('Communication'),
            'heading_description' => lang('What waits to be sent, by day and hour.'),
        )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . pg_messages_tab_strip_for('sends', $user) . '
            ' . pg_messages_calendar_body($user, $_GET, $sends_now) . '
        </div>
    </div>
</main>
' .
    output_footer();
    exit();
}

$sends_message_note = '';

if (isset($sends_filters['message'])) {
    $sends_message_state = pg_messages_sends_message_state($sends_filters['message']);

    if ($sends_message_state !== false) {
        $sends_message_note = pg_messages_sends_message_note($sends_message_state);
    }

    // No longer kept: the failed ones that are stand in its place.
    if ($sends_message_state === '') {
        $sends_filters = pg_messages_sends_failed_filters();
        $sends_self = PATH . SOFTWARE_DIRECTORY . '/' . pg_messages_sends_url($sends_filters);
    }
}

$sends_source = pg_messages_sends_list_source($user, array('filters' => $sends_filters), $sends_now);

if ($sends_source === null) {
    output_error(lang('Access denied'));
}

$sends_page = pg_list_table_page($sends_source, array(), null);

if ($sends_manager && ($sends_message_note === '') && ($sends_page !== false)) {
    $sends_message_note = pg_messages_sends_none_failed_note($sends_filters, $sends_page['total']);
}

$sends_counts = pg_messages_sends_tiles($user, $sends_now);
$sends_figures = array();
$sends_unread = ($sends_page === false);

foreach (
    array(
        array(lang('Queued'), 'queued', 'bi-hourglass-split', 'blue'),
        array(lang('Sending'), 'sending', 'bi-arrow-repeat', 'violet'),
        array(lang('Sent in the last 24 hours'), 'sent', 'bi-check2-all', 'teal'),
        array(lang('Failed'), 'failed', 'bi-x-octagon', 'rose'),
        array(lang('Outcome unknown'), 'uncertain', 'bi-question-circle', 'amber'),
    ) as $sends_tile
) {
    // A campaign maker's figures count their campaigns' waiting recipients
    // only; the queue figures are not theirs to see.
    if (!$sends_manager && ($sends_tile[1] !== 'queued')) {
        continue;
    }

    $sends_count = $sends_counts[$sends_tile[1]];
    $sends_unread = $sends_unread || ($sends_count === null);
    $sends_figure = pg_report_view_figure($sends_tile[0], ($sends_count === null) ? '—' : pg_format_number($sends_count, 0), $sends_tile[2], $sends_tile[3],
        // The queues keep when a message left, a campaign's e-mails do not.
        ($sends_tile[1] === 'sent') ? lang('Campaign e-mails are not counted') : '');

    // These two count every message kept, the list opens on seven days: a
    // mail server that refused for weeks left "Failed 93" over an empty list.
    if (((int) $sends_count > 0) && in_array($sends_tile[1], array('failed', 'uncertain'), true)) {
        $sends_figure['url'] = pg_messages_sends_url(array('state' => $sends_tile[1], 'period' => '90') + pg_messages_sends_defaults());
    }

    $sends_figures[] = $sends_figure;
}

// The toolbar as the drawing has it: search, the channel as a segmented
// control, then the source, state and period, Run now at the right.
$sends_keep = array_keys(pg_messages_sends_defaults());
$sends_keep_values = pg_log_filters_set($sends_filters, pg_messages_sends_defaults());

// One message is held to no filter, so the filters, which would name a
// period and states it is not read by, are left out beside it.
$sends_filters_html = isset($sends_filters['message']) ? '' : '<div class="pg-messages-filters">'
    . pg_messages_calendar_switch_html(false)
    . pg_messages_seg_filter('channel', array('' => lang('All')) + pg_messages_sends_channels(), $sends_filters['channel'], '', 'messages_sends.php', $sends_keep_values, lang('Channel'))
    . pg_filter_select('source', array('' => lang('All sources')) + pg_messages_sends_sources(), $sends_filters['source'], array('keep' => $sends_keep, 'label' => lang('Source')))
    . pg_filter_select('state', array('' => lang('All states')) + pg_mail_queue_list_status_labels(pg_messages_sends_states()), $sends_filters['state'], array('keep' => $sends_keep, 'label' => lang('Status')))
    . pg_filter_select('period', pg_messages_sends_periods(), $sends_filters['period'], array('keep' => $sends_keep, 'label' => lang('Period'), 'icon' => 'calendar3'))
    . '</div>';
$sends_run_form = '';

$sends_state_line = '';
$sends_transport_warning = '';

if ($sends_manager) {
    $sends_run_form = '
            <form action="' . h($sends_self) . '" method="post" class="disable_shortcut">
                ' . get_token_field() . '
                <button type="submit" name="sends_action" value="run_now" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-play" aria-hidden="true"></i>' . lang('Run now') . '</button>
            </form>';

    if (!pg_mail_job_alive()) {
        $sends_state_line = '<span class="pg-pill pg-tone-gray">' . lang('Queue inactive') . '</span> ' . lang('Neither the general job nor mail_job.php has run in the last 15 minutes, so e-mail is sent immediately.');
    } elseif (!pg_mail_job_soon()) {
        $sends_state_line = '<span class="pg-pill pg-tone-gray">' . lang('Queue for bulk e-mail only') . '</span> ' . lang('The scheduled job comes less often than every 15 minutes, or its last runs are not known yet, so e-mail is sent immediately; many e-mails at once wait for its next run.');
    } else {
        $sends_state_line = '<span class="pg-pill pg-tone-teal">' . lang('Queue active') . '</span> ' . lang('E-mail is handed to the scheduled job (the general job or mail_job.php).');
    }

    $sends_runs = pg_cron_last_runs();
    $sends_run = (is_array($sends_runs) && isset($sends_runs['mail_job'])) ? (int) $sends_runs['mail_job'] : 0;

    // The newest message the queue tried: while it failed because PHP mail()
    // cannot send and the site has no other way, nothing goes out until an
    // SMTP server is set up.
    if (pg_mail_queue_ready() && pg_mail_transport_warning_shown(db_item(
        "SELECT status, last_error
        FROM mail_outbox
        WHERE (status = 'sent') OR (attempts > 0)
        ORDER BY id DESC
        LIMIT 1"), pg_mail_way_read('system')['way'])) {
        $sends_transport_warning = pg_messages_note(pg_mail_transport_failure_sentence(), lang('Open E-mail sending'), PATH . SOFTWARE_DIRECTORY . '/' . pg_settings_link('mail_sending', 'pgset-mail-system'), 'amber', 'alert');
    }

    $sends_state_line = $sends_transport_warning . '<p class="pg-text-meta pg-messages-state">' . $sends_state_line . ' · ' . lang('Last run of the mail queue') . ': '
        . (($sends_run > 0) ? prepare_form_data_for_output(date('Y-m-d H:i:s', $sends_run), 'date and time') : lang('Never')) . '</p>';
}

echo
pg_page_shell(array(
        'title'               => lang('Sends'),
        'extra classes'       => 'campaign messages-area pg-measure-list',
        'icon'                => 'campaign',
        'heading'             => lang('Communication'),
        'heading_description' => lang('Every message the site sends, with its state.'),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . pg_messages_tab_strip_for('sends', $user) . '
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . pg_log_unread_notice($sends_unread) . '
            ' . pg_screen_toolbar(array(
                'grow'     => $sends_filters_html,
                'search'   => isset($sends_filters['message']) ? '' : pg_list_table_search_box('messages_sends'),
                'overflow' => $sends_run_form,
            ), array('class' => 'pg-messages-toolbar')) . '
            ' . $sends_message_note . '
            <div class="pg-messages-figs">' . pg_report_figures_html($sends_figures) . '</div>
            ' . $sends_state_line . '
            <form action="' . h($sends_self) . '" method="post" class="disable_shortcut" data-pg-sends-loading="' . h(lang('Loading…')) . '" data-pg-sends-failed="' . h(lang('The recipients could not be read.')) . '">
                ' . get_token_field() . '
                ' . (($sends_page === false) ? pg_log_unread_list() : pg_list_table_html($sends_source, $sends_page, lang('Sends'))) . '
            </form>
        </div>
    </div>
</main>
<script>
    // A campaign row\'s recipients are read when its fold first opens. The
    // toggle event does not bubble, so it is caught on the way down; rows
    // drawn later are found the same way.
    document.addEventListener("toggle", function (event) {
        var fold = event.target;

        if (!fold || !fold.matches || !fold.matches("details[data-pg-sends-fold]") || !fold.open || fold.hasAttribute("data-pg-sends-read")) {
            return;
        }

        fold.setAttribute("data-pg-sends-read", "1");

        var body = fold.querySelector(".pg-sends-fold-body");
        var texts = fold.closest("[data-pg-sends-failed]");

        body.textContent = (texts && texts.getAttribute("data-pg-sends-loading")) || "";

        window.fetch("messages_sends.php?recipients=" + encodeURIComponent(fold.getAttribute("data-pg-sends-fold")), { credentials: "same-origin" })
            .then(function (response) { return response.json(); })
            .then(function (answer) {
                if (answer && (answer.status === "success")) {
                    body.innerHTML = answer.html;
                } else {
                    throw new Error("refused");
                }
            })
            .catch(function () {
                body.textContent = (texts && texts.getAttribute("data-pg-sends-failed")) || "";
                fold.removeAttribute("data-pg-sends-read");
            });
    }, true);
</script>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' .
output_footer();

$liveform->remove_form();
