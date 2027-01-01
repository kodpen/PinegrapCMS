<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Contacts › Privacy centre › Requests: the request box (P11). The list of
 * a person's requests about their personal data with their 30 days, a
 * request's drawer (Request, Answer, History) and "Prepare the answer" as
 * numbered steps; a request typed in by staff. Drawn by privacy_centre.php
 * after its gate (manager and up); the work is in
 * includes/fn/privacy_requests.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The list table driver is not loaded with every screen.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

// What is left of an erasure stands on the row of its request.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

$requests_labels = pg_privacy_request_labels();
$requests_operator = array('role' => (int) $user['role'], 'id' => (int) $user['id']);
$requests_now = time();
$requests_ready = pg_privacy_requests_ready();

// The public request form's switch (includes/fn/privacy_request_form.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');

// A change: checked, done, and the screen again on the same request.
if ($requests_ready && ($_SERVER['REQUEST_METHOD'] === 'POST')) {
    validate_token_field();

    $requests_action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $requests_request = pg_privacy_request_get((int) ($_POST['request'] ?? 0));
    $requests_back = 'privacy_centre.php?view=requests';

    if ($requests_action === 'public_form') {
        $requests_switched = pg_privacy_request_form_switch(!empty($_POST['public_form']), $requests_operator);

        if ($requests_switched === 'ok') {
            $liveform->add_notice(!empty($_POST['public_form']) ? lang('The public request form is on.') : lang('The public request form is off.'));
        } else {
            $liveform->add_error(($requests_switched === 'refused') ? lang('You may not switch the public request form.') : lang('The setting could not be saved.'));
        }
    } elseif ($requests_action === 'add') {
        $requests_added = pg_privacy_request_add($_POST, $requests_operator);

        if ($requests_added['errors']) {
            $liveform->add_error(isset($requests_added['errors']['email']) ? lang('Enter the address of the person who asks.') : (isset($requests_added['errors']['received_on']) ? lang('Enter the day the request came: today or earlier.') : lang('The request could not be added.')));
        } else {
            $liveform->add_notice(lang('The request was added.'));
            $requests_back .= '&request=' . $requests_added['id'];
        }
    } elseif ($requests_request !== null) {
        // A send or a refusal that fails brings the drawer back with the
        // text staff wrote, kept for that one drawing.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
        $requests_draft = pg_privacy_request_draft((int) $requests_request['id'], $_POST) + array('gift_recipients' => pg_privacy_gift_ticked($_POST), 'order_places' => pg_privacy_place_ticked($_POST));
        $requests_ticks = array_intersect_key($requests_draft, array('gift_recipients' => 1, 'order_places' => 1));
        $requests_back .= '&request=' . (int) $requests_request['id'] . ((($_POST['tab'] ?? '') === 'answer') ? '&tab=answer' : '');

        if ($requests_action === 'save') {
            pg_privacy_request_save($requests_request, array('assigned_user_id' => (int) ($_POST['assigned_user_id'] ?? 0), 'verified' => !empty($_POST['verified'])));
            $liveform->add_notice(lang('The request was saved.'));
        } elseif ($requests_action === 'people') {
            // Who is meant, for the gather; sending takes the same ticks.
            // The tick of a number alone may stay off.
            if (!pg_privacy_request_people_keep((int) $requests_request['id'], pg_privacy_people_input($_POST)) && (($_POST['number_shown'] ?? '') !== '1')) {
                $liveform->add_error(pg_privacy_people_none_text());
            }

            $_SESSION['pg_privacy_request_draft'] = $requests_draft;
        } elseif (($requests_action === 'send') && !pg_privacy_request_people_same((int) $requests_request['id'], pg_privacy_people_input($_POST), pg_privacy_erase_left_of_request((int) $requests_request['id']) !== null)) {
            // The ticks were changed after the records were shown: those of
            // the people ticked now are shown first.
            pg_privacy_request_people_keep((int) $requests_request['id'], pg_privacy_people_input($_POST));
            $_SESSION['pg_privacy_request_draft'] = $requests_draft;
            $liveform->add_error(lang('The people ticked have changed. Look at their records, then send.'));
        } elseif (($requests_action === 'send') && !pg_privacy_places_same($_POST)) {
            // The answer names what is ticked: it is made again first.
            $_SESSION['pg_privacy_request_draft'] = $requests_draft;
            $liveform->add_error(lang('The places ticked have changed. Look at the records and the answer, then send.'));
        } elseif ($requests_action === 'send') {
            $requests_left_out = 0;
            $requests_sent = pg_privacy_request_send($requests_request, is_string($_POST['answer'] ?? null) ? $_POST['answer'] : '', $requests_operator, false, pg_privacy_people_input($_POST) + $requests_ticks, false, $requests_left_out);
            $requests_errors = array(
                'open'       => lang('This request is already closed.'),
                'empty'      => lang('Write the answer.'),
                'unverified' => lang('Check who asks first.'),
                'mail'       => lang('The e-mail could not be sent; try again.'),
                'refused'    => lang('Your role may not see this person\'s data: someone with a higher role answers this request.'),
                'request'    => lang('This person has another open privacy request. Answer or refuse it first, then erase.'),
                'link'       => lang('The person has not downloaded the copy of their data sent to them yet. Erasing waits until it is downloaded, the link ends or the link is withdrawn.'),
                'invoice'    => lang('An order of this person has no invoice yet, so nothing was erased. The Answer tab names the order and what to do first.'),
                'file'       => lang('The export file could not be written. Nothing was sent; try again.'),
                'busy'       => lang('Another erasure is running now. Try again in a minute.'),
                'unfinished' => lang('The erasure is not finished: the Answer tab says what is left.'),
                'answer'     => lang('The person\'s data was erased, but the answer could not be sent. Send it again from the Answer tab.'),
                'choose'     => pg_privacy_people_none_text(),
                'gifts'      => lang('The orders sent to this person have changed. Nothing was erased; look at the list and tick again.'),
                'places'     => pg_privacy_places_refused_text($requests_request['kind'] === 'erasure'),
            );

            if ($requests_sent !== 'ok') {
                $_SESSION['pg_privacy_request_draft'] = $requests_draft;
            }

            if ($requests_sent === 'ok') {
                unset($_SESSION['pg_privacy_request_people']);
                $liveform->add_notice(pg_privacy_request_sent_text((string) $requests_request['kind'], $requests_left_out));
            } else {
                $liveform->add_error($requests_errors[$requests_sent] ?? lang('The request could not be saved.'));
            }
        } elseif ($requests_action === 'finish_unsent') {
            $requests_sent = pg_privacy_request_send($requests_request, '', $requests_operator, false, pg_privacy_people_input($_POST), true);
            $requests_errors = array(
                'open'       => lang('This request is already closed.'),
                'busy'       => lang('Another erasure is running now. Try again in a minute.'),
                'refused'    => lang('Your role may not see this person\'s data: someone with a higher role answers this request.'),
                'request'    => lang('This person has another open privacy request. Answer or refuse it first, then erase.'),
                'unfinished' => lang('The erasure is not finished: the Answer tab says what is left.'),
            );

            if ($requests_sent === 'ok') {
                unset($_SESSION['pg_privacy_request_people']);
                $liveform->add_notice(lang('The request was closed without an answer; the address is no longer kept.'));
            } else {
                $liveform->add_error($requests_errors[$requests_sent] ?? lang('The request could not be saved.'));
            }
        } elseif ($requests_action === 'link_new') {
            $requests_sent = pg_privacy_link_resend($requests_request, $requests_operator, pg_privacy_people_input($_POST) + $requests_ticks);
            $requests_errors = array(
                'closed'   => lang('This request has no download link.'),
                'refused'  => lang('Your role may not see this person\'s data: someone with a higher role answers this request.'),
                'erased'   => lang('This request no longer keeps the person\'s address, so no link can be sent.'),
                'empty'    => lang('Nothing of this person was found.'),
                'accounts' => lang('Nothing was found that is surely this person\'s. Some current accounts were not included because it is not sure they are this person\'s. If one is theirs, link it to their contact, then send the link again.'),
                'address'  => lang('Nothing was found that is surely this person\'s. Some records carry only the address and were not included. If they are theirs, tick them under "Who is meant?", then send the link again.'),
                'unticked' => lang('Nothing is ticked, so there is no file to make.'),
                'file'     => lang('The export file could not be written. Nothing was sent; try again.'),
                'mail'     => lang('The e-mail could not be sent; try again.'),
                'choose'   => pg_privacy_people_none_text(),
                'places'   => pg_privacy_places_refused_text(false),
            );

            if ($requests_sent === 'ok') {
                $liveform->add_notice(lang('A new link was sent. The earlier link no longer works.'));
            } else {
                $liveform->add_error($requests_errors[$requests_sent] ?? lang('The request could not be saved.'));
            }
        } elseif ($requests_action === 'link_withdraw') {
            $requests_sent = pg_privacy_link_withdraw($requests_request);

            if ($requests_sent === 'ok') {
                $liveform->add_notice(lang('The link was withdrawn and the file deleted.'));
            } else {
                $liveform->add_error(lang('This request has no working link.'));
            }
        } elseif ($requests_action === 'refuse') {
            $requests_sent = pg_privacy_request_send($requests_request, is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '', $requests_operator, true);
            $requests_errors = array(
                'open'  => lang('This request is already closed.'),
                'empty' => lang('Write why the request is refused.'),
                'begun' => lang('The erasure of this person has begun: finish it on the Answer tab.'),
                'busy'  => lang('Another erasure is running now. Try again in a minute.'),
                'mail'  => lang('The e-mail could not be sent; try again.'),
            );

            if ($requests_sent !== 'ok') {
                $_SESSION['pg_privacy_request_draft'] = $requests_draft;
            }

            if ($requests_sent === 'ok') {
                $liveform->add_notice(lang('The request was refused and the reason sent.'));
            } else {
                $liveform->add_error($requests_errors[$requests_sent] ?? lang('The request could not be saved.'));
            }
        }
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $requests_back);
    exit();
}

$requests_filter = is_string($_GET['filter'] ?? null) && in_array($_GET['filter'], array('open', 'ending', 'answered', 'all'), true) ? $_GET['filter'] : 'open';
$requests_counts = pg_privacy_requests_counts($requests_now);

// The list.
$requests_rows = array();
$requests_works = pg_privacy_erase_left_works();

foreach (pg_privacy_requests_list($requests_filter) as $requests_row) {
    $requests_rows[] = array('id' => (int) $requests_row['id'], 'cells' => pg_privacy_request_list_cells($requests_row, $requests_labels, $requests_now, $requests_works));
}

$requests_list = pg_list_table_printed(array(
    'list'    => 'privacy_requests',
    'columns' => pg_privacy_request_list_columns(),
    'levels'  => array(),
    'rows'    => $requests_rows,
));

$requests_filters = pg_privacy_request_filters($requests_filter);

$requests_ending = ($requests_counts['ending'] > 0)
    ? '<p class="pg-text-2"><a href="privacy_centre.php?view=requests&amp;filter=ending">' . h(lang(array('string' => '{var:1} requests end within 7 days', 'vars' => array(pg_format_number($requests_counts['ending'], 0))))) . '</a></p>'
    : '';

// The drawer of the request the address names, and the drawer that adds
// one. A drawer that opens with the screen covers its messages: they are
// printed inside it instead.
$requests_open = $requests_ready ? pg_privacy_request_get((int) ($_GET['request'] ?? 0)) : null;
$requests_messages = $liveform->output_errors() . $liveform->output_notices();
$requests_in_drawer = ($requests_open !== null) || isset($_GET['add']);
$requests_drawers = pg_privacy_request_add_drawer(isset($_GET['add']), ($requests_open === null) ? $requests_messages : '');
$requests_draft = $_SESSION['pg_privacy_request_draft'] ?? null;
unset($_SESSION['pg_privacy_request_draft']);

if ($requests_open !== null) {
    // The gather step runs once who asks has been checked: the export's
    // counts or the erase dry run, nothing written.
    $requests_gathered = (($requests_open['status'] === 'open') && ((int) $requests_open['verified_at'] > 0)) ? pg_privacy_request_gather($requests_open, $requests_operator, pg_privacy_request_people_kept((int) $requests_open['id']) + array('gift_recipients' => $requests_draft['gift_recipients'] ?? array(), 'order_places' => $requests_draft['order_places'] ?? array())) : null;
    $requests_tab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'request';
    $requests_drawers .= pg_privacy_request_drawer($requests_open, $requests_labels, $requests_now, $requests_tab, $requests_gathered, $requests_draft, $requests_messages);
}

echo
pg_page_shell(array(
        'title'               => lang('Privacy centre'),
        'extra classes'       => 'contact pg-measure-list',
        'icon'                => 'contact',
        'heading'             => lang('Privacy centre'),
        'heading_description' => lang('The personal data the site keeps, why and for how long, and the outside services it goes to, for your KVKK or GDPR records.'),
        'cancel'              => true,
    )) . '
<main id="content" class="container-fluid">
    ' . ($requests_in_drawer ? '' : $requests_messages) . '
    ' . pg_privacy_centre_views('requests', $requests_counts['open']) . '
    ' . pg_screen_toolbar(array(
        'primary' => $requests_ready ? '<button type="button" class="pg-button pg-button-fill" data-privacy-drawer="privacy_request_add"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add a request')) . '</button>' : '',
        'search'  => $requests_filters,
    )) . '
    ' . ($requests_ready ? pg_privacy_request_form_card(pg_privacy_request_form_on(), pg_privacy_rules_may_change($requests_operator)) . $requests_ending . pg_list_table_html($requests_list['source'], $requests_list['page'], lang('Data requests')) : '<p class="pg-text-2">' . h(lang('The request box comes with the software update that adds its table.')) . '</p>') . '
    ' . $requests_drawers . '
</main>
' . get_date_picker_format() . pg_fields_script() . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
<script>
(function () {
    var phone = window.matchMedia("(max-width: 575.98px)");

    // The switch of the public form saves as it is flipped.
    document.addEventListener("change", function (event) {
        if (event.target.matches("[data-privacy-submit]")) { event.target.form.submit(); }
    });

    // A drawer opens through pgUI, from the right or, on a phone, as a
    // sheet from the bottom; one carrying data-open opens with the screen.
    var open = function (drawer) {
        if (!drawer || !window.pgUI) { return; }
        drawer.classList.toggle("drawer-end", !phone.matches);
        drawer.classList.toggle("drawer-bottom", phone.matches);
        pgUI.drawer.show(drawer);
    };

    var select = function (tab) {
        tab.closest("[role=tablist]").querySelectorAll("[role=tab]").forEach(function (item) {
            var on = (item === tab);
            item.setAttribute("aria-selected", on ? "true" : "false");
            item.tabIndex = on ? 0 : -1;
            document.getElementById(item.getAttribute("aria-controls")).hidden = !on;
        });
        // The foot follows the tab: Send on Answer, Save
        // and Refuse elsewhere; the tab comes back after a save.
        var drawer = tab.closest("dialog");
        var answer = (tab.getAttribute("aria-controls") === "privacy_request_pane_answer");
        drawer.querySelectorAll("[data-privacy-foot]").forEach(function (button) {
            button.hidden = ((button.getAttribute("data-privacy-foot") === "answer") !== answer);
        });
        drawer.querySelector("input[name=tab]").value = answer ? "answer" : "request";
        tab.focus();
    };

    document.addEventListener("click", function (event) {
        var opener = event.target.closest("[data-privacy-drawer]");
        var tab = event.target.closest("#privacy_request [role=tab]");

        if (opener) { open(document.getElementById(opener.getAttribute("data-privacy-drawer"))); }
        if (tab) { select(tab); }
    });

    // Left and Right move between the tabs.
    document.addEventListener("keydown", function (event) {
        var tab = event.target.closest ? event.target.closest("#privacy_request [role=tab]") : null;
        if (!tab || ((event.key !== "ArrowLeft") && (event.key !== "ArrowRight"))) { return; }
        var tabs = Array.prototype.slice.call(tab.parentNode.querySelectorAll("[role=tab]"));
        var next = tabs.indexOf(tab) + ((event.key === "ArrowRight") ? 1 : -1);
        select(tabs[(next + tabs.length) % tabs.length]);
        event.preventDefault();
    });

    // Bootstrap 6 is a module that runs after this script: the drawer that
    // opens with the screen waits for it.
    if (window.pgUI) {
        pgUI.ready(function () { document.querySelectorAll("dialog[data-open]").forEach(open); });
    }
})();
</script>
' .
output_footer();

$liveform->remove_form();
