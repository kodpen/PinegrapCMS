<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Xero's page of Connections (connections.php?service=xero): what its
 * Status card adds (the organisation), its "Connection details" (the
 * application, the organisation, the four accounts the site's sales
 * will be booked to and the tax rates matched to Xero's) and what those
 * forms save. The state is
 * includes/fn/xero.php's; the page is gated by Site Settings › Accounting
 * (connections_accounting_may_manage()).
 *
 * The chart of accounts and the tax rates are read from Xero while the page
 * is drawn with an organisation chosen, and again when they are saved, so
 * only an active account that fits its role, and an active sales tax rate,
 * is kept. A matched tax rate is a pairing of the accounting sync
 * (pg_accounting_sync_pair_save()), keyed by the organisation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero.php');

/**
 * Each account role's label and what the account holds.
 *
 * @return array role => label, help
 */
function pg_xero_page_roles()
{
    return array(
        'income'   => array(
            'label' => lang('Income account'),
            'help'  => lang('Sales lines are booked to this revenue account.'),
        ),
        'clearing' => array(
            'label' => lang('Clearing account'),
            'help'  => lang('Payments taken online, by card or a payment service, are recorded in this account until the payout reaches the bank.'),
        ),
        'bank'     => array(
            'label' => lang('Bank account'),
            'help'  => lang('Payments by bank transfer, cash or on delivery are recorded in this account.'),
        ),
        'gift_card' => array(
            'label' => lang('Gift cards account'),
            'help'  => lang('Gift cards sold, and the part of an order paid by gift card, go to this liability account. Until one is chosen only orders with a gift card wait; store credit stays on the customer.'),
        ),
        'on_behalf' => array(
            'label' => lang('Paid on the customer\'s behalf'),
            'help'  => lang('Lines marked "Paid on the customer\'s behalf" go to this current liability or current asset account, apart from the sales. Until one is chosen only documents with such a line wait.'),
        ),
    );
}

/**
 * Whether a posted form of "Connection details" was drawn for the
 * organisation kept now. Xero's tax types (OUTPUT2, TAX001) are the same
 * words in every organisation, so a page opened before the organisation
 * changed would otherwise save its matches against the new one. Pure.
 *
 * @param array $input the posted values (xero_tenant_form)
 * @param array $state xero_state_parse()
 * @return bool
 */
function pg_xero_page_form_tenant_matches($input, $state)
{
    $posted = (is_array($input) && isset($input['xero_tenant_form']) && is_string($input['xero_tenant_form'])) ? strtolower(trim($input['xero_tenant_form'])) : '';
    $tenant = is_array($state) ? (string) ($state['tenant_id'] ?? '') : '';

    return xero_uuid_valid($tenant) && ($posted === $tenant);
}

/**
 * Whether QuickBooks keeps the site's books while Xero has no organisation
 * chosen: one accounting service at a time, so none may be chosen until
 * QuickBooks is disconnected (pg_accounting_sync_target() would otherwise
 * move the books to Xero with QuickBooks still connected). Pure.
 *
 * @param array      $state xero_state_parse()
 * @param array|null $books quickbooks_state_parse(), null when not stored
 * @return bool
 */
function pg_xero_page_books_elsewhere($state, $books)
{
    return is_array($state) && ((string) ($state['tenant_id'] ?? '') === '')
        && is_array($books) && ((string) ($books['realm_id'] ?? '') !== '');
}

// QuickBooks' stored state, null when connections cannot be stored.
function pg_xero_page_quickbooks_state()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks.php');

    return quickbooks_ready() ? quickbooks_state() : null;
}

/**
 * Xero's page: the organisation under Status and, for who may open Site
 * Settings › Accounting, "Connection details".
 *
 * @param array  $page       connections.php's page parts
 * @param bool   $may_manage may change the accounting settings
 * @param string $app_html   the application's hint and form
 *                           (connections_app_form())
 * @return array $page
 */
function pg_xero_page($page, $may_manage, $app_html)
{
    $state = xero_state();
    $connection = xero_connection($state);

    $page['status_extra'] = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Xero organisation')) . '</div>
				<div class="pg-text-2 text-break">' . h(($state['tenant_id'] !== '') ? $state['tenant_name'] : lang('None chosen')) . '</div>
			</div>';

    if (!$may_manage || !in_array('details', $page['cards'], true)) {
        return $page;
    }

    $page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The Xero application the site connects through, the organisation its sales go to and the accounts they are booked to.')) . '</p>
			<h3 class="pg-field-label mb-1">' . h(lang('Application')) . '</h3>
			<p class="pg-field-help mt-0 mb-3">' . h(lang('A free Web app of the site\'s own, registered on Xero\'s developer portal.')) . '</p>
			' . $app_html . '
			<h3 class="pg-field-label mt-6 mb-1">' . h(lang('Xero organisation')) . '</h3>
			<p class="pg-field-help mt-0 mb-3">' . h(lang('The organisation whose books the site\'s sales, customers and payments go to.')) . '</p>
			' . pg_xero_page_organisation($state, $connection) . '
			<h3 class="pg-field-label mt-6 mb-1">' . h(lang('Ledger accounts')) . '</h3>
			<p class="pg-field-help mt-0 mb-3">' . h(lang('Only active accounts of the organisation\'s chart of accounts that fit each role are offered.')) . '</p>
			' . pg_xero_page_accounts($state, $connection) . '
			<h3 class="pg-field-label mt-6 mb-1">' . h(lang('Tax rates')) . '</h3>
			<p class="pg-field-help mt-0 mb-3">' . h(lang('Each rate the site charges is matched once to one of the organisation\'s sales tax rates. A sale with a rate not matched waits until it is.')) . '</p>
			' . pg_xero_page_tax_rates($state, $connection) . '
		</section>';

    return $page;
}

/**
 * The organisation part of "Connection details".
 *
 * @param array      $state      xero_state()
 * @param array|null $connection xero_connection()
 * @return string HTML
 */
function pg_xero_page_organisation($state, $connection)
{
    if (!is_array($connection)) {
        return '<p class="pg-text-2 mb-0">' . h(lang('Connect Xero under Status, then choose the organisation and the accounts here.')) . '</p>';
    }

    if (pg_xero_page_books_elsewhere($state, pg_xero_page_quickbooks_state())) {
        return '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang('QuickBooks keeps the site\'s books. Disconnect QuickBooks first, then choose the Xero organisation here.')) . '</div>';
    }

    if (!$state['tenants']) {
        return '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang('No Xero organisation was read. Connect Xero again under Status and allow the organisation the site\'s sales go to.')) . '</div>';
    }

    if ((count($state['tenants']) === 1) && ($state['tenant_id'] !== '')) {
        return '<dl class="pg-kv mb-0"><dt>' . h(lang('Xero organisation')) . '</dt><dd class="text-break">' . h($state['tenant_name']) . '</dd></dl>';
    }

    $options = '';

    foreach ($state['tenants'] as $tenant_id => $tenant_name) {
        $options .= '<option value="' . h($tenant_id) . '"' . (($tenant_id === $state['tenant_id']) ? ' selected' : '') . '>' . h($tenant_name) . '</option>';
    }

    return '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="xero_organisation">
				<input type="hidden" name="connections_return" value="xero">
				<div>
					<label class="pg-field-label" for="xero_tenant">' . h(lang('Xero organisation')) . '</label>
					<select class="pg-input" id="xero_tenant" name="xero_tenant">' . (($state['tenant_id'] === '') ? '<option value="">' . h(lang('Choose')) . '</option>' : '') . $options . '</select>
					<div class="pg-field-help">' . h(lang('Another organisation leaves no account chosen.')) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>';
}

/**
 * The accounts part of "Connection details": the chart of accounts is read
 * from Xero for it.
 *
 * @param array      $state      xero_state()
 * @param array|null $connection xero_connection()
 * @return string HTML
 */
function pg_xero_page_accounts($state, $connection)
{
    if (!is_array($connection) || ($state['tenant_id'] === '')) {
        return '<p class="pg-text-2 mb-0">' . h(lang('The accounts are chosen once the organisation is.')) . '</p>';
    }

    $read = xero_accounts_read($connection['id'], $state['tenant_id']);

    if (!$read['ok']) {
        return '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang(array('string' => 'The Xero accounts could not be read: {var:1}', 'vars' => $read['error']))) . '</div>';
    }

    $fields = '';

    foreach (pg_xero_page_roles() as $role => $words) {

        $kept = $state['accounts'][$role];
        $offered = xero_accounts_for_role($read['accounts'], $role);
        $options = '<option value="">' . h(lang('None chosen')) . '</option>';

        foreach ($offered as $account_id => $label) {
            $options .= '<option value="' . h($account_id) . '"' . (($account_id === $kept['id']) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        // An account archived or changed in Xero since it was chosen.
        $gone = (($kept['id'] !== '') && !isset($offered[$kept['id']]))
            ? '<div class="pg-field-help text-break">' . h(lang(array('string' => 'The account chosen before, {var:1}, is no longer offered: choose another.', 'vars' => xero_account_label($kept)))) . '</div>'
            : '';

        // Xero takes a payment only into an account opened for payments, so
        // a liability account is offered for gift cards only once it is.
        if (($role === 'gift_card') && !$offered) {
            $gone .= '<div class="pg-field-help text-break">' . h(lang('No liability account takes payments. In Xero, edit a current liability account under Accounting › Chart of accounts, tick "Enable payments to this account", save and reload this page.')) . '</div>';
        }

        $fields .= '
				<div>
					<label class="pg-field-label" for="xero_account_' . $role . '">' . h($words['label']) . '</label>
					<select class="pg-input" id="xero_account_' . $role . '" name="xero_account_' . $role . '">' . $options . '</select>
					<div class="pg-field-help">' . h($words['help']) . '</div>
					' . $gone . '
				</div>';

    }

    return '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="xero_accounts">
				<input type="hidden" name="connections_return" value="xero">
				<input type="hidden" name="xero_tenant_form" value="' . h($state['tenant_id']) . '">
				' . $fields . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>';
}

/**
 * The tax rates part of "Connection details": each rate the site charges
 * (pg_accounting_sync_site_tax_rates()) with Xero's sales tax rates to
 * match it to. Xero's rates are read for it.
 *
 * @param array      $state      xero_state()
 * @param array|null $connection xero_connection()
 * @return string HTML
 */
function pg_xero_page_tax_rates($state, $connection)
{
    if (!is_array($connection) || ($state['tenant_id'] === '')) {
        return '<p class="pg-text-2 mb-0">' . h(lang('The tax rates are matched once the organisation is chosen.')) . '</p>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');

    $target = pg_accounting_sync_target();

    if (!is_array($target)) {
        return '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang('The tax rates can be matched once the site\'s update has run.')) . '</div>';
    }

    $read = xero_tax_rates_read($connection['id'], $state['tenant_id']);

    if (!$read['ok']) {
        return '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang(array('string' => 'The Xero tax rates could not be read: {var:1}', 'vars' => $read['error']))) . '</div>';
    }

    $offered = xero_tax_rates_for_sales($read['rates']);
    $fields = '';

    foreach (pg_accounting_sync_site_tax_rates($target) as $local_id) {

        $pair = pg_accounting_sync_pair($target, 'tax', 'tax_rate', $local_id);
        $kept = is_array($pair) ? (string) $pair['remote_id'] : '';
        $options = '<option value="">' . h(lang('Not matched')) . '</option>';

        foreach ($offered as $type => $label) {
            $options .= '<option value="' . h($type) . '"' . (($type === $kept) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        // A rate archived or deleted in Xero since it was matched.
        $gone = (($kept !== '') && !isset($offered[$kept]))
            ? '<div class="pg-field-help text-break">' . h(lang(array('string' => 'The rate matched before, {var:1}, is no longer offered: choose another.',
                'vars' => isset($read['rates'][$kept]) ? xero_tax_rate_label($read['rates'][$kept]) : $kept))) . '</div>'
            : '';

        $fields .= '
				<div>
					<label class="pg-field-label" for="xero_tax_rate_' . $local_id . '">' . h(lang(array('string' => 'Site rate {var:1}', 'vars' => pg_accounting_sync_tax_label($local_id)))) . '</label>
					<select class="pg-input" id="xero_tax_rate_' . $local_id . '" name="xero_tax_rate_' . $local_id . '">' . $options . '</select>
					' . $gone . '
				</div>';

    }

    return '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="xero_tax_rates">
				<input type="hidden" name="connections_return" value="xero">
				<input type="hidden" name="xero_tenant_form" value="' . h($state['tenant_id']) . '">
				' . $fields . '
				<div class="pg-field-help">' . h(lang('The rates of the tax zones, the products\' own rates, 0% for an untaxed sale, the rates of the sales and refunds waiting to be sent and, with Rates by the buyer\'s country on, each EU state\'s standard and reduced rates.')) . '</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>';
}

/**
 * The Xero tax types posted for the site's rates. A rate whose field was not
 * posted is left out, so its match stays as it is: the list of rates is read
 * again on save and takes in the rates of rows that began waiting after the
 * page was drawn. '' is "Not matched". Pure.
 *
 * @param int[] $local_ids the site's rate ids (pg_accounting_sync_site_tax_rates())
 * @param array $input     the posted values
 * @param array $offered   TaxType => label (xero_tax_rates_for_sales())
 * @return array chosen (local id => TaxType or ''), refused (the first
 *               local id posted with a type not offered, or null)
 */
function pg_xero_page_tax_rate_choices(array $local_ids, array $input, array $offered)
{
    $chosen = array();

    foreach ($local_ids as $local_id) {

        $type = pg_accounting_sync_posted_choice($input, 'xero_tax_rate_' . $local_id);

        if ($type === null) {
            continue;
        }

        if (($type !== '') && !isset($offered[$type])) {
            return array('chosen' => array(), 'refused' => $local_id);
        }

        $chosen[$local_id] = $type;
    }

    return array('chosen' => $chosen, 'refused' => null);
}

/**
 * Saves the tax rates matched under "Connection details": Xero's rates are
 * read again and only an active sales rate is kept; a rate left "Not
 * matched" forgets its pairing, a rate the form did not post keeps it.
 *
 * @param array $state xero_state()
 * @param array $input the posted values
 * @return array messages, log (as pg_xero_page_save())
 */
function pg_xero_page_save_tax_rates($state, $input)
{
    $answer = array('messages' => array(), 'log' => '');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');

    $target = pg_accounting_sync_target();

    if (!is_array($target)) {
        $answer['messages'][] = array('error', lang('The tax rates can be matched once the site\'s update has run.'));

        return $answer;
    }

    $read = xero_tax_rates_read(xero_connection($state)['id'], $state['tenant_id']);

    if (!$read['ok']) {
        $answer['messages'][] = array('error', lang(array('string' => 'The Xero tax rates could not be read: {var:1}', 'vars' => $read['error'])));

        return $answer;
    }

    $choices = pg_xero_page_tax_rate_choices(pg_accounting_sync_site_tax_rates($target), $input, xero_tax_rates_for_sales($read['rates']));

    if ($choices['refused'] !== null) {
        $answer['messages'][] = array('error', lang(array('string' => '{var:1}: choose a tax rate from the list.',
            'vars' => lang(array('string' => 'Site rate {var:1}', 'vars' => pg_accounting_sync_tax_label($choices['refused']))))));

        return $answer;
    }

    $chosen = $choices['chosen'];

    foreach ($chosen as $local_id => $type) {

        $saved = ($type === '')
            ? pg_accounting_sync_pair_drop($target, 'tax', 'tax_rate', $local_id)
            : pg_accounting_sync_pair_save($target, 'tax', 'tax_rate', $local_id, $type);

        if (!$saved) {
            $answer['messages'][] = array('error', lang('The Xero settings could not be saved.'));

            return $answer;
        }
    }

    $answer['messages'][] = array('notice', lang('The Xero tax rates were saved.'));
    $answer['log'] = lang(array('string' => 'changed the Xero tax rates of {var:1}', 'vars' => $state['tenant_name']));

    return $answer;
}

/**
 * Saves what a form of "Connection details" posts.
 *
 * @param string $action xero_organisation, xero_accounts or xero_tax_rates
 * @param array  $input  the posted values
 * @return array messages (list of [notice|warning|error, text]; the texts
 *               carry Xero's words, unescaped), log ('' when nothing was
 *               saved)
 */
function pg_xero_page_save($action, $input)
{
    $answer = array('messages' => array(), 'log' => '');
    $state = xero_state();

    if (!is_array(xero_connection($state))) {
        $answer['messages'][] = array('error', lang('Connect Xero under Status first.'));

        return $answer;
    }

    if ($action === 'xero_organisation') {

        $tenant = (isset($input['xero_tenant']) && is_string($input['xero_tenant'])) ? strtolower(trim($input['xero_tenant'])) : '';

        if (pg_xero_page_books_elsewhere($state, pg_xero_page_quickbooks_state())) {
            $answer['messages'][] = array('error', lang('QuickBooks keeps the site\'s books. Disconnect QuickBooks first, then choose the Xero organisation here.'));

            return $answer;
        }

        if (!isset($state['tenants'][$tenant])) {
            $answer['messages'][] = array('error', lang('Choose one of the organisations Xero allowed.'));

            return $answer;
        }

        $changed = ($tenant !== $state['tenant_id']);

        if ($changed) {
            $state['accounts'] = array();
        }

        $state['tenant_id'] = $tenant;
        $state['tenant_name'] = $state['tenants'][$tenant];

        if (!xero_state_save($state)) {
            $answer['messages'][] = array('error', lang('The Xero settings could not be saved.'));

            return $answer;
        }

        $answer['messages'][] = array('notice', $changed
            ? lang(array('string' => 'The site uses the Xero organisation {var:1}. Choose its accounts.', 'vars' => $state['tenant_name']))
            : lang(array('string' => 'The site uses the Xero organisation {var:1}.', 'vars' => $state['tenant_name'])));
        $answer['log'] = lang(array('string' => 'chose the Xero organisation {var:1}', 'vars' => $state['tenant_name']));

        return $answer;

    }

    if (!in_array($action, array('xero_accounts', 'xero_tax_rates'), true)) {
        return $answer;
    }

    if ($state['tenant_id'] === '') {
        $answer['messages'][] = array('error', lang('Choose the Xero organisation first.'));

        return $answer;
    }

    // A page opened before another organisation was chosen.
    if (!pg_xero_page_form_tenant_matches($input, $state)) {
        $answer['messages'][] = array('error', lang('The Xero organisation was changed since this page was opened. Check the choices again and save.'));

        return $answer;
    }

    if ($action === 'xero_tax_rates') {
        return pg_xero_page_save_tax_rates($state, $input);
    }

    $read = xero_accounts_read(xero_connection($state)['id'], $state['tenant_id']);

    if (!$read['ok']) {
        $answer['messages'][] = array('error', lang(array('string' => 'The Xero accounts could not be read: {var:1}', 'vars' => $read['error'])));

        return $answer;
    }

    $chosen = array();

    foreach (pg_xero_page_roles() as $role => $words) {

        $id = (isset($input['xero_account_' . $role]) && is_string($input['xero_account_' . $role])) ? strtolower(trim($input['xero_account_' . $role])) : '';

        if ($id === '') {
            $chosen[$role] = array();
            continue;
        }

        if (!isset($read['accounts'][$id]) || !xero_account_fits($role, $read['accounts'][$id])) {
            $answer['messages'][] = array('error', lang(array('string' => '{var:1}: choose an account from the list.', 'vars' => $words['label'])));

            return $answer;
        }

        $chosen[$role] = $read['accounts'][$id];
    }

    $state['accounts'] = $chosen;

    if (!xero_state_save($state)) {
        $answer['messages'][] = array('error', lang('The Xero settings could not be saved.'));

        return $answer;
    }

    $answer['messages'][] = array('notice', lang('The Xero accounts were saved.'));
    $answer['log'] = lang(array('string' => 'changed the Xero accounts of {var:1}', 'vars' => $state['tenant_name']));

    return $answer;
}
