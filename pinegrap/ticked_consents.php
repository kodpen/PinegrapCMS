<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Submitted Forms › the people who ticked a lone e-mail consent box on a
 * designed form and were never subscribed. Staff choose whom to subscribe, or
 * whom to set aside (and put back); where the form asks for a confirmation the
 * person gets its e-mail instead. For whoever manages forms and contacts, with
 * the forms and contacts they may open. The work is in
 * includes/fn/lone_box_people.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$user = validate_user();
validate_forms_access($user);
validate_contacts_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people_screen.php');

include_once('liveform.class.php');
$liveform = new liveform('ticked_consents');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $ticked_press = is_string($_POST['press'] ?? null) ? $_POST['press'] : '';
    $ticked_ids = array_map('intval', array_filter((array) ($_POST['people'] ?? array()), 'is_scalar'));

    if (!$ticked_ids || !in_array($ticked_press, array('subscribe', 'aside', 'back'), true)) {
        $liveform->add_error(h(lang('Choose at least one person.')));
    } else {
        $ticked_texts = pg_lone_box_result_texts(pg_lone_box_press($user, $ticked_ids, $ticked_press));

        foreach ($ticked_texts['notices'] as $ticked_text) {
            $liveform->add_notice(h($ticked_text));
        }

        foreach ($ticked_texts['errors'] as $ticked_text) {
            $liveform->add_error(h($ticked_text));
        }
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/ticked_consents.php' . (($ticked_press === 'back') ? '?view=aside' : ''));
    exit();
}

$ticked_after = is_scalar($_GET['after'] ?? null) ? max(0, (int) $_GET['after']) : 0;
$ticked_fields = pg_lone_box_fields($user);
$ticked_aside_people = pg_lone_box_aside($user, $ticked_fields);
$ticked_aside = (($_GET['view'] ?? '') === 'aside');
$ticked_read = $ticked_aside
    ? array('people' => $ticked_aside_people, 'left' => array(), 'next' => 0)
    : pg_lone_box_read($user, $ticked_fields, $ticked_after);
$ticked_asking = array();

foreach ($ticked_read['people'] as $ticked_person) {
    if ($ticked_person['group_id'] > 0) {
        $ticked_asking[(string) $ticked_person['form_id']] = 1;
    }
}

$ticked_rows = array();

foreach ($ticked_read['people'] as $ticked_person) {
    $ticked_rows[] = pg_lone_box_row($ticked_person, (bool) $ticked_asking);
}

$ticked_list = pg_list_table_printed(array(
    'list'      => 'ticked_consents',
    'columns'   => pg_lone_box_columns((bool) $ticked_asking),
    'levels'    => array(),
    'rows'      => $ticked_rows,
    'ids_field' => 'people[]',
));

if ($ticked_rows) {
    $ticked_body = '<form method="post" action="ticked_consents.php" class="disable_shortcut">'
        . get_token_field()
        . pg_list_table_html($ticked_list['source'], $ticked_list['page'], lang('Ticked, never subscribed'), pg_lone_box_buttons($ticked_aside))
        . '</form>';
} else {
    $ticked_body = '<div class="pg-card-inner"><div class="ws-empty py-5"><i class="bi bi-envelope-check" aria-hidden="true"></i><strong class="d-block">'
        . h(($ticked_read['next'] > 0) ? lang('Nobody among the submissions read so far') : lang('Nobody is on this list')) . '</strong>'
        . '<span class="pg-text-2">' . h(lang('People who ticked an e-mail consent box on a form and were not subscribed are listed here.')) . '</span></div></div>';
}

// Where İYS is on, it is told the day of the tick.
$ticked_iys = '';

if ($ticked_rows && !$ticked_aside && is_file(PG_FUNCTIONS_DIR . '/includes/iys/client.php')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

    if (pg_iys_email_on()) {
        $ticked_iys = '<div class="alert theme-warning py-3 px-5 small mb-4"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>'
            . h(lang('İYS takes a consent only within three business days of its day and will turn down the older ones. The people are subscribed here all the same; the Site Log names each submission İYS turned down.')) . '</div>';
    }
}

print
pg_page_shell(array(
    'title'               => lang('Ticked, never subscribed'),
    'extra classes'       => 'form pg-measure-list',
    'icon'                => 'form',
    'heading'             => lang('Ticked, never subscribed'),
    'heading_description' => lang('People who ticked an e-mail consent box on a form but were not subscribed. Choose whom to subscribe; nobody is subscribed by itself.'),
    'cancel'              => true,
)) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . $ticked_iys . '
    ' . pg_lone_box_views_html($ticked_aside, count($ticked_aside_people)) . '
    ' . $ticked_body . '
    ' . pg_lone_box_left_html($ticked_read['left']) . '
    ' . (($ticked_read['next'] > 0) ? '<p class="mt-4 mb-0"><a class="pg-button pg-button-quiet" href="ticked_consents.php?after=' . (int) $ticked_read['next'] . '">' . h(lang('Newer submissions')) . '</a></p>' : '') . '
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
<script>
// The first button says how many people it subscribes and how many it writes to.
(function () {
    var root = document.querySelector(\'[data-pg-list-table="ticked_consents"]\');
    var button = root && root.querySelector("[data-lone-box-press]");
    var asking = ' . json_encode((object) $ticked_asking) . ';
    var texts = ' . json_encode(pg_lone_box_button_texts(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';

    if (!button) {
        return;
    }

    root.addEventListener("pg-list-table:selection", function (event) {
        var ids = (event.detail.payload && event.detail.payload.ids) || [];
        var asked = ids.filter(function (id) { return asking[id]; }).length;
        var subscribed = ids.length - asked;
        var number = function (value) { return value.toLocaleString(document.documentElement.lang || undefined); };

        if (!ids.length) {
            return;
        }

        if (asked && subscribed) {
            button.textContent = texts.both.replace("%a", number(subscribed)).replace("%b", number(asked));
        } else if (asked) {
            button.textContent = (asked === 1) ? texts.ask_one : texts.ask.replace("%a", number(asked));
        } else {
            button.textContent = (subscribed === 1) ? texts.subscribe_one : texts.subscribe.replace("%a", number(subscribed));
        }
    });
}());
</script>
' . output_footer();

$liveform->remove_form();
