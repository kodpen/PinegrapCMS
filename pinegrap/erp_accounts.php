<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - accounts: who owes the shop and who the shop owes.
 *
 * One list for customers and suppliers. A party is often both, and a shop that
 * keeps two lists reconciles them by hand forever.
 *
 * This screen only lists. Creating is add_erp_account.php and editing is
 * edit_erp_account.php, which is also where an account's statement is read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_accounts');
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

// Open an account for every contact that has ordered and has none yet - the
// same reading of the card the order bridge makes, one card per contact.
// The action is one value; one posted as an array is no action.
pg_request_single_values(array('erp_action'));

// ?view=openings is the Opening balances screen, for who may write.
if (!$readonly && (($_GET['view'] ?? '') === 'openings')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php');

    if (isset($_REQUEST['lines_of'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines_form.php');
        erp_opening_lines_screen($user);
        exit();
    }

    if (erp_opening_change_asked()) {
        erp_opening_change_screen($user);
        exit();
    }

    erp_openings_screen($user);
    exit();
}

if ($_POST && (($_POST['erp_action'] ?? '') === 'sync_contacts')) {
    validate_token_field();

    $synced = erp_accounts_sync_contacts((int) $user['id']);

    log_activity(lang(array('string' => 'erp accounts were opened for {var:1} contact(s) with orders', 'vars' => (int) $synced['created'])), $_SESSION['sessionusername']);

    if ((int) $synced['created'] > 0) {
        $liveform->add_notice(lang(array('string' => '{var:1} account(s) opened from contacts with orders.', 'vars' => (int) $synced['created'])) . ' ' . lang('An account opens with nothing owed; what was owed before you started here goes in under Opening balances.'));
    } elseif (empty($synced['long_address'])) {
        $liveform->add_notice(lang('Every contact with an order already has an account.'));
    }

    if ((int) $synced['skipped'] > 0) {
        $liveform->add_notice(lang(array('string' => '{var:1} contact(s) could not be given an account: the card carries no name or company.', 'vars' => (int) $synced['skipped'])));
    }

    if (!empty($synced['long_address'])) {
        // Ten names; a store's whole list would bury the sentence.
        $named = array_slice($synced['long_address'], 0, 10);

        $liveform->add_warning(lang(array(
            'string' => '{var:1} contact(s) could not be given an account, as the address is longer than {var:2} characters: {var:3}. Open the account from the contact, with a shorter address.',
            'vars' => array(count($synced['long_address']), erp_account_address_max(), h(implode(', ', $named)) . ((count($synced['long_address']) > count($named)) ? ' …' : '')),
        )));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php');
}

// Contacts that have ordered but have no account yet; the button says how many.
$unlinked_contacts = (int) db_value(erp_accounts_unlinked_contacts_sql('COUNT(DISTINCT orders.contact_id)'));

// The list with its first rows; the next ones come as it scrolls
// (includes/fn/erp_account_list.php).
$list_source = pg_erp_account_list_source($user, array('filter' => $_GET['filter'] ?? ''));

if ($list_source === null) {
    exit();
}

$filter = $list_source['params_out']['filter'];
$list_page = pg_list_table_page($list_source, array());

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

// Counted on every load so the toolbar can say how many cards an e-document
// would be refused for and how many accounts are past their credit limit:
// figures of every account, whatever the list shows.
$filter_counts = pg_erp_account_list_counts();

// The narrowing switches only show while there is something to narrow to,
// or while one of them is on; one filter, each choice with how many cards
// it holds.
$show_edoc = (($filter_counts['edoc'] > 0) || ($filter === 'edoc'));
$show_over_limit = (($filter_counts['over_limit'] > 0) || ($filter === 'over_limit'));
$show_address = (($filter_counts['address'] > 0) || ($filter === 'address'));
$show_postal = (($filter_counts['postal'] > 0) || ($filter === 'postal'));
$output_filter = '';

if ($show_edoc || $show_over_limit || $show_address || $show_postal) {
    $account_filter_options = array('' => lang('All'));
    if ($show_edoc) {
        $account_filter_options['edoc'] = lang('Not ready for e-documents') . ' (' . $filter_counts['edoc'] . ')';
    }
    if ($show_over_limit) {
        $account_filter_options['over_limit'] = lang('Over their credit limit') . ' (' . $filter_counts['over_limit'] . ')';
    }
    if ($show_address) {
        $account_filter_options['address'] = lang('E-mail address is not the contact\'s') . ' (' . $filter_counts['address'] . ')';
    }
    if ($show_postal) {
        $account_filter_options['postal'] = lang('Postal address is not the contact\'s') . ' (' . $filter_counts['postal'] . ')';
    }
    $output_filter = pg_filter_select('filter', $account_filter_options, $filter,
        array('label' => lang('Show'), 'icon' => 'funnel', 'action' => 'erp_accounts.php'));
}

// The list named to the assistant, with what it shows.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Accounts'), array(
    lang('Show') => array(
        'edoc' => lang('Not ready for e-documents'),
        'over_limit' => lang('Over their credit limit'),
        'address' => lang('E-mail address is not the contact\'s'),
        'postal' => lang('Postal address is not the contact\'s'),
    )[$filter] ?? '',
));

echo
pg_page_shell([
        'title' => lang('Accounts'),
        'extra classes' => 'erp erp_accounts pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Accounts'),
        'heading_description' => lang('Customers and suppliers, their balances and their statements.'),
        'cancel' => false,
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (!$readonly ? '<a class="pg-button pg-button-fill" href="add_erp_account.php"><i class="bi bi-plus-circle" aria-hidden="true"></i>' . lang(array('string' => 'Create')) . '</a>' : '') . '
                ' . (!$readonly ? '<a class="pg-button pg-button-quiet" href="erp_accounts_import.php"><i class="bi bi-upload" aria-hidden="true"></i>' . lang('Import CSV') . '</a>' : '') . '
                ' . (!$readonly ? '<a class="pg-button pg-button-quiet" href="erp_accounts.php?view=openings"><i class="bi bi-journal-plus" aria-hidden="true"></i>' . lang('Opening balances') . '</a>' : '') . '
                ' . ((!$readonly && ($unlinked_contacts > 0)) ? '
                <form method="post" action="erp_accounts.php" class="d-inline">
                    ' . get_token_field() . '
                    <input type="hidden" name="erp_action" value="sync_contacts" />
                    <button type="submit" class="pg-button pg-button-quiet" data-confirm-content="' . h(lang(array('string' => '{var:1} contact(s) have placed orders but have no account. Open an account for each of them from their contact card?', 'vars' => $unlinked_contacts))) . '"><i class="bi bi-person-plus" aria-hidden="true"></i>' . h(lang(array('string' => 'Open accounts for {var:1} contact(s) with orders', 'vars' => $unlinked_contacts))) . '</button>
                </form>' : '') . '
                <div class="pg-toolbar-grow"></div>
                ' . pg_list_table_search_box('erp_accounts') . '
                ' . pg_list_sort_menu('erp_accounts.php', pg_list_table_sort_columns($list_source['columns']), $list_source['levels'], pg_erp_account_list_default_sort(), ($filter !== '') ? array('filter' => $filter) : array()) . '
                ' . $output_filter . '
            </nav>
            <div class="card my-7">
                ' . pg_list_table_html($list_source, $list_page, lang('Accounts')) . '
            </div>
        </div>
    </div>
</main>
' . erp_drawer_markup('account') . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
