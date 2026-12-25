<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Adds the states of a country to the States list of a running site: a pick
 * list of the countries whose list the site lacks, those it ships to first,
 * what the press does, and the button. The parts are in
 * includes/fn/country_states_add.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states_add.php');
$user = validate_user();
validate_ecommerce_access($user);

$offers = pg_country_states_offers();
$asked = $_POST['country'] ?? ($_GET['country'] ?? '');
$offer = is_scalar($asked) ? pg_country_states_offer((int) $asked) : null;

if ($_POST) {
    validate_token_field();

    // Read again here: another person may have added them meanwhile.
    if ($offer !== null) {
        pg_country_states_add($offer, pg_country_states_zones($offer['id']), (int) $user['id']) or output_error('Query failed.');
        log_activity(lang(array('string' => '{var:1} states of {var:2} were added from the ready list', 'vars' => array(count($offer['states']), $offer['label']))), $_SESSION['sessionusername']);

        $liveform = new liveform('view_states');
        $liveform->add_notice(lang(array('string' => '{var:1} states of {var:2} were added.', 'vars' => array(count($offer['states']), h($offer['label'])))));
    }

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_states.php');
    exit;
}

$offer = $offer ?? ($offers[0] ?? null);
$title = lang('Add the States of a Country');

if ($offer === null) {
    $body = pg_empty_state('bi-geo-alt', lang('Every ready list is on the site'), lang('The States list holds the states of every country that has a ready list.'), lang('All States'), 'view_states.php');
} else {
    $groups = array(lang('You ship there') => '', lang('Other countries') => '');

    foreach ($offers as $row) {
        $groups[$row['ships'] ? lang('You ship there') : lang('Other countries')] .= '<option value="' . $row['id'] . '"' . (($row['id'] === $offer['id']) ? ' selected' : '') . '>' . h($row['label']) . ' (' . count($row['states']) . ')</option>';
    }

    $options = '';

    foreach ($groups as $label => $rows) {
        $options .= ($rows !== '') ? '<optgroup label="' . h($label) . '">' . $rows . '</optgroup>' : '';
    }

    $body = '
        <div class="card mb-7">
            <div class="card-body">
                <form action="add_country_states.php" method="get">
                    <label for="country" class="form-label">' . lang('Country') . '</label>
                    <select name="country" id="country" class="form-control" onchange="this.form.submit()">' . $options . '</select>
                    <noscript><button type="submit" class="pg-button pg-button-ghost mt-3">' . lang('Show') . '</button></noscript>
                </form>
                <ul class="mt-5 mb-5">
                    <li>' . implode('</li>
                    <li>', array_map('h', pg_country_states_sentences($offer, pg_country_states_zones($offer['id'])))) . '</li>
                </ul>
                <form action="add_country_states.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="country" value="' . $offer['id'] . '" />
                    <button type="submit" name="submit_add" value="1" class="pg-button pg-button-fill"><i class="bi bi-plus-circle" aria-hidden="true"></i>' . h(lang(array('string' => 'Add the states of {var:1}', 'vars' => $offer['label']))) . '</button>
                </form>
            </div>
        </div>';
}

print
pg_page_shell([
        'title' => $title,
        'extra classes' => 'products pg-measure-edit',
        'icon' => 'store',
        'heading' => $title,
        'heading_description' => lang('Buyers there pick their state from a list instead of typing it.'),
        'cancel' => array('enable' => 'true', 'url' => 'view_states.php'),
        'breadcrumb' => array(array('label' => lang('All States'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_states.php'), array('label' => $title)),
    ]) . '
<main id="content" class="container-fluid">' . $body . '
</main>' .
output_footer();
