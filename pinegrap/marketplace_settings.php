<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Marketplaces: where else this shop's products are sold, and keeping them in step.
//
// A separate screen from Application Access, and the split is by direction
// rather than by subject. That screen is about systems reaching in - keys the
// operator hands out, and what a holder may see. This one is about the software
// reaching out: accounts the shop holds somewhere else, and work it does on a
// schedule without anybody watching.
//
// The screen answers three questions, in the order they are asked:
//
//   Is the connection alive - the account list, with when it last worked.
//   Which products go over there - the mapping, which is where the shop's
//     product meets the code the marketplace knows it by. Counted here, kept
//     on marketplace_products.php.
//   Did it land - the queue, which is the only honest answer, because these
//     marketplaces accept a batch and refuse it line by line minutes later.

include('init.php');
include_once('liveform.class.php');

// The Settings drawer folds its connection fields with Site Settings' fold
// helper, whose file holds only functions behind this gate.
if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');

// A rejected return's documents can pass post_max_size, and then PHP hands
// over an empty post that would only draw the screen again.
if (pg_post_body_discarded()) {
	output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_area_access($user, 'manager');
validate_ecommerce_access($user);

require_once(dirname(__FILE__) . '/includes/api/outbound/connectors/base.php');
require_once(dirname(__FILE__) . '/includes/api/outbound/listings.php');
require_once(dirname(__FILE__) . '/includes/api/outbound/product_matches.php');
require_once(dirname(__FILE__) . '/includes/api/outbound/webhook_receiver.php');
require_once(dirname(__FILE__) . '/includes/api/outbound/labels.php');
require_once(dirname(__FILE__) . '/includes/api/outbound/invoice_push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');

// The public address of an order's invoice (includes/erp/invoice_public_link.php),
// which the invoice link form offers.
if (defined('ERP_ENABLED') && ERP_ENABLED) {

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

}

$liveform = new liveform('marketplace_settings');

$screen_url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/marketplace_settings.php';

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

if ($_POST) {

	validate_token_field();

	// Every field here holds one value, except the category attributes
	// (attribute[id]) and the return units ticked for a rejection (unit_ids[]);
	// a rejection's documents (claim_files[]) arrive in $_FILES, and are
	// named only because the form draws them as a list. One posted as a list
	// (provider[]=x) stopped the request in trim(), and account_id[]=x or
	// group_id[]=x was read as record 1.
	// Nothing is written, so every account and match stays as it was.
	$mp_settings_lists = pg_request_unexpected_lists($_POST, array('attribute' => 1, 'unit_ids' => 1, 'claim_files' => 1,
		'pr_rule_scope' => 1, 'pr_rule_percent' => 1, 'pr_rule_fixed' => 1, 'pr_rule_rounding' => 1));

	if ($mp_settings_lists) {

		$liveform->add_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $mp_settings_lists)))));

		header('Location: ' . $screen_url . ((is_scalar($_POST['account_id'] ?? null) && ((int)$_POST['account_id'] > 0)) ? '?account=' . (int)$_POST['account_id'] : ''));

		exit();

	}

	$action = isset($_POST['mp_action']) ? $_POST['mp_action'] : '';

	$account_id = isset($_POST['account_id']) ? (int)$_POST['account_id'] : 0;

	$account = $account_id ? mp_account($account_id) : null;

	if ($account_id && !$account) {

		$liveform->add_error(lang('That marketplace account no longer exists.'));

		$action = '';

	}

	if ($action === 'create') {

		$provider = isset($_POST['provider']) ? trim($_POST['provider']) : '';

		$name = isset($_POST['name']) ? trim($_POST['name']) : '';

		// A managed provider's account is written by its own card, never here.
		if (!mp_provider_is_valid($provider) || mp_provider_is_managed($provider)) {

			$liveform->mark_error('provider', lang('Choose a marketplace.'));

		}

		if ($name === '') {

			$liveform->mark_error('name', lang(array('string' => '{var:1} is required', 'vars' => array(lang('Name')))));

		} elseif (mb_strlen($name) > 100) {

			// The column holds 100 characters; MySQL would cut a longer name
			// without a word.
			$liveform->mark_error('name', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Name'), 100))));

		}

		$credentials = mp_settings_credentials_from_post($provider);

		$provider_meta = mp_providers();

		foreach ($credentials as $field => $value) {

			// A select always answers one of its options; only a text box can
			// be left empty.
			if (mp_provider_field_is_select($provider_meta[$provider]['fields'][$field])) {

				continue;

			}

			if (trim((string)$value) === '') {

				$liveform->mark_error($field, lang(array(
					'string' => '{var:1} is required',
					'vars'   => array(lang($provider_meta[$provider]['fields'][$field]['label']))
				)));

			}

		}

		if ($liveform->check_form_errors() == false) {

			$credentials = mp_account_delivery_stamp(array(), $credentials, time());

			// pull_orders is written, not left to the column's default of 1: a
			// marketplace whose connector cannot bring orders in would start
			// with the switch on and the job skipping it without a word.
			db("INSERT INTO marketplace_accounts
				(provider, name, credentials, status, push_stock, push_price, pull_orders,
				 created_user_id, created_timestamp, updated_timestamp)
				VALUES (
					'" . e($provider) . "',
					'" . e($name) . "',
					'" . e(mp_credentials_encode($credentials)) . "',
					'paused',
					'1',
					'" . (empty($_POST['push_price']) ? '0' : '1') . "',
					'" . (mp_can($provider, 'pull_orders') ? '1' : '0') . "',
					'" . e((int)$user['id']) . "',
					UNIX_TIMESTAMP(),
					UNIX_TIMESTAMP())");

			$new_id = (int) mysqli_insert_id(db::$con);

			log_activity(lang(array(
				'string' => 'Marketplace account added: {var:1} ({var:2}).',
				'vars'   => array($name, mp_provider_name($provider))
			)), $user['username']);

			// Paused on purpose. The credentials have not been tried yet, and an
			// account that starts sending the moment it is typed sends whatever
			// the first mapping mistake produces.
			$liveform->add_notice(lang('Marketplace added. Test the connection, match some products, then switch it on.'));

			// The flag draws the Connect window's last step on the account,
			// which offers to switch it on when it can bring orders in.
			header('Location: ' . $screen_url . '?account=' . $new_id . '&connected=1');

			exit();

		}

	}

	if ($action === 'update' && $account) {

		$name = isset($_POST['name']) ? trim($_POST['name']) : '';

		if ($name === '') {

			$liveform->mark_error('name', lang(array('string' => '{var:1} is required', 'vars' => array(lang('Name')))));

		} elseif (mb_strlen($name) > 100) {

			$liveform->mark_error('name', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Name'), 100))));

		}

		$shipment_template = isset($_POST['shipment_template']) ? trim((string)$_POST['shipment_template']) : '';

		if (mb_strlen($shipment_template) > 100) {

			$liveform->mark_error('shipment_template', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Cargo template'), 100))));

		}

		// Days to prepare is 1 to 30; an emptied box keeps the stored value
		// instead of becoming 1.
		$preparing_day = (isset($_POST['preparing_day']) && is_scalar($_POST['preparing_day']) && trim((string)$_POST['preparing_day']) !== '')
			? (int)$_POST['preparing_day'] : (int)$account['preparing_day'];

		$preparing_day = max(1, min(30, $preparing_day));

		// The Pricing tab, read with the rest of the drawer so a refused
		// figure keeps the whole save back. A drawer drawn before the tables
		// were there posts no pr_step and leaves the rules alone.
		$mp_pricing = null;

		if (isset($_POST['pr_step']) && mp_pricing_ready()) {

			$mp_pricing = mp_pricing_settings_parse($_POST, array_keys(mp_pricing_settings_categories()));

			foreach ($mp_pricing['errors'] as $field => $message) {

				$liveform->mark_error($field, h($message));

			}

		}

		if ($liveform->check_form_errors() == false) {

			$credentials = mp_settings_credentials_from_post($account['provider'],
				isset($account['credentials']['choices']) ? (array)$account['credentials']['choices'] : array());

			// An empty credential field means "leave it alone". The screen
			// cannot show a secret back, so a blank box is the absence of a new
			// value rather than an instruction to clear the old one.
			foreach ($credentials as $field => $value) {

				if (trim((string)$value) === '') {

					$credentials[$field] = isset($account['credentials'][$field]) ? $account['credentials'][$field] : '';

				}

			}

			// What the blob holds besides the form's fields - the webhook's key
			// and id - is kept. The form never carries those, and writing the
			// fields alone would leave a registered webhook delivering with a
			// key nothing here knows any more.
			$credentials = mp_account_delivery_stamp($account['credentials'],
				array_merge((array)$account['credentials'], $credentials), time());

			// A registered webhook belongs to the seller and environment it was
			// registered for, and keeps delivering their packages whatever the
			// account is changed to. Nothing is saved until it is removed, nor
			// while one is being registered (its lock is held).
			if ((!empty($account['credentials']['webhook_id'])
					|| ((int)db_value("SELECT IFNULL(IS_USED_LOCK('" . e(mp_webhook_lock_name($account_id)) . "'), 0)") > 0))
				&& mp_webhook_owner_changed($account['provider'], $account['credentials'], $credentials)) {

				$liveform->add_warning(h(lang('Remove the webhook before changing the environment or the seller ID: the webhook was registered for the current ones and would keep delivering their packages.')));

				header('Location: ' . $screen_url . '?account=' . $account_id);

				exit();

			}

			$status = (isset($_POST['status']) && $_POST['status'] === 'active') ? 'active' : 'paused';

			db("UPDATE marketplace_accounts SET
					name = '" . e($name) . "',
					credentials = '" . e(mp_credentials_encode($credentials)) . "',
					status = '" . e($status) . "',
					push_stock = '" . (empty($_POST['push_stock']) ? '0' : '1') . "',
					push_price = '" . (empty($_POST['push_price']) ? '0' : '1') . "',
					pull_orders = '" . (empty($_POST['pull_orders']) ? '0' : '1') . "',
					auto_approve = '" . (empty($_POST['auto_approve']) ? '0' : '1') . "',
					shipment_template = '" . e($shipment_template) . "',
					preparing_day = '" . (int)$preparing_day . "',
					updated_timestamp = UNIX_TIMESTAMP()
				WHERE id = '" . e($account_id) . "'");

			log_activity(lang(array(
				'string' => 'Marketplace account changed: {var:1}.',
				'vars'   => array($name)
			)), $user['username']);

			$liveform->add_notice(lang('Saved.'));

			$queued_again = mp_matches_send_again($account, array(
				'status'     => $status,
				'push_stock' => !empty($_POST['push_stock']),
				'push_price' => !empty($_POST['push_price'])
			) + $account);

			if ($queued_again) {

				$liveform->add_notice(lang(array('string' => '{var:1} product(s) queued. They go out on the next run.', 'vars' => array(pg_format_number($queued_again, 0)))));

			}

			if ($mp_pricing !== null) {

				// Left at its defaults with no rule, the tab keeps no row: the
				// account sends the site price, as before any rule.
				$stored_rules = mp_pricing_account_rules($account_id);

				$new_rules = mp_pricing_settings_is_default($mp_pricing['rules']) ? array() : $mp_pricing['rules'];

				if ($stored_rules || $new_rules) {

					if (!mp_pricing_settings_save($account_id, $new_rules, (int)$user['id'])) {

						$liveform->add_warning(h(lang('The pricing could not be saved. Try again.')));

					} elseif (mp_pricing_settings_changed($stored_rules, $new_rules)
						&& ($status === 'active') && !empty($_POST['push_price']) && mp_pricing_requeue_request($account_id)) {

						$liveform->add_notice(lang('Prices are sent again in the background.'));

					}

				}

			}

			if (!empty($credentials['webhook_id']) && ($status !== 'active' || empty($_POST['pull_orders']))) {

				$liveform->add_warning(h(lang(array(
					'string' => 'While this account is paused or does not bring orders in, the orders {var:1} sends are refused, and after repeated refusals {var:1} switches the webhook off. Remove the webhook if this lasts.',
					'vars'   => array(mp_provider_name($account['provider']))
				))));

			}

			header('Location: ' . $screen_url . '?account=' . $account_id);

			exit();

		}

	}

	if ($action === 'test' && $account) {

		// The browser's other requests do not wait for the marketplace.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

		$mp_session = pg_session_release();

		$result = mp_call($account['provider'], 'test_credentials', array($account));

		// Read again: a save of this account may have gone on meanwhile, and
		// the credentials are written back whole.
		$account_now = mp_account($account_id);

		if ($result['ok']) {

			// The options of the remote selects (eBay's business policies and
			// inventory locations), kept with the account for its form.
			if ($account_now && isset($result['data']['choices']) && is_array($result['data']['choices'])) {

				db("UPDATE marketplace_accounts SET
						credentials = '" . e(mp_credentials_encode(mp_account_choices_merge($account_now['provider'], $account_now['credentials'], $result['data']['choices']))) . "',
						updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($account_id) . "'");

			}

			mp_account_outcome($account_id, true);

			$liveform->add_notice(lang(array(
				'string' => 'Connected to {var:1}.',
				'vars'   => array(mp_provider_name($account['provider']))
			)));

		} else {

			mp_account_outcome($account_id, false, $result['error']);

			$liveform->add_warning(lang(array(
				'string' => 'Could not connect: {var:1}',
				'vars'   => array(h($result['error']))
			)));

		}

		pg_session_settle($mp_session);

		header('Location: ' . $screen_url . '?account=' . $account_id);

			exit();

	}

	// A managed account goes when its page clears it (Merchant Center: its
	// page of Connections); removed here, the page would still show it chosen.
	if ($action === 'delete' && $account && mp_provider_is_managed($account['provider'])) {

		$liveform->add_warning(h(mp_settings_managed_note($account['provider'])));

		header('Location: ' . $screen_url . '?account=' . $account_id);

		exit();

	}

	if ($action === 'delete' && $account) {

		// A registered webhook is removed from the marketplace first. Left
		// behind, it would deliver to an address that answers 404 for ever:
		// Trendyol mails the seller about the failures and counts it against
		// their fifteen webhooks per seller. When the removal fails the account
		// stays, so that it can be tried again; a webhook already removed in
		// their panel answers 404, which the connector reads as removed. An
		// account whose credentials no longer work (a closed store, a revoked
		// key) can never remove it, so the operator may tick the box to delete
		// the account anyway and remove the webhook in the seller panel.
		// A registration still running would write its webhook to an account
		// that is gone, so it is waited out.
		$lock = mp_webhook_lock_name($account_id);

		if ((int)db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {

			$liveform->add_warning(h(lang('The webhook of this account is being changed right now. Look again in a moment.')));

			header('Location: ' . $screen_url . '?account=' . $account_id);

			exit();

		}

		$account = mp_account($account_id) ?: $account;

		$webhook_id = isset($account['credentials']['webhook_id']) ? (string)$account['credentials']['webhook_id'] : '';

		$webhook_left = false;

		if ($webhook_id !== '' && mp_can($account['provider'], 'remove_webhook')) {

			$removed = mp_settings_ask($account['provider'], 'remove_webhook', array($account));

			if (!$removed['ok']) {

				if (!empty($_POST['webhook_force'])) {

					log_activity(lang(array(
						'string' => 'Marketplace account {var:1} was removed with its webhook {var:2} still registered on {var:3}; remove it in the seller panel.',
						'vars'   => array($account['name'], $webhook_id, mp_provider_name($account['provider']))
					)), $user['username']);

					$webhook_left = true;

				} else {

					$liveform->add_warning(lang(array(
						'string' => 'The marketplace was not removed, because its webhook could not be removed from {var:1}: {var:2} Try again, remove the webhook in your {var:1} seller panel first, or tick the box below the button to remove the marketplace anyway.',
						'vars'   => array(h(mp_provider_name($account['provider'])), h($removed['error']))
					)));

					header('Location: ' . $screen_url . '?account=' . $account_id);

					exit();

				}

			}

		}

		db("DELETE FROM marketplace_sync_queue WHERE account_id = '" . e($account_id) . "'");

		db("DELETE FROM marketplace_product_map WHERE account_id = '" . e($account_id) . "'");

		// Its category matches and its last read of the marketplace's
		// catalogue belong to no other account; left behind, the catalogue
		// read's rows (thousands for a large shop) stayed for good.
		db("DELETE FROM marketplace_category_map WHERE account_id = '" . e($account_id) . "'");

		if (pg_schema_has('marketplace_remote_products', 'account_id')) {

			db("DELETE FROM marketplace_remote_products WHERE account_id = '" . e($account_id) . "'");

		}

		mp_pricing_account_forget($account_id);

		db("DELETE FROM marketplace_accounts WHERE id = '" . e($account_id) . "'");

		log_activity(lang(array(
			'string' => 'Marketplace account removed: {var:1}.',
			'vars'   => array($account['name'])
		)), $user['username']);

		$liveform->add_notice(lang('Marketplace removed. The products themselves are untouched.'));

		db("SELECT RELEASE_LOCK('" . e($lock) . "')");

		if ($webhook_left) {

			$liveform->add_warning(h(lang(array(
				'string' => 'Its webhook is still registered on {var:1}. Remove it in your {var:1} seller panel.',
				'vars'   => array(mp_provider_name($account['provider']))
			))));

		}

		header('Location: ' . $screen_url);

			exit();

	}

	// Matches of products deleted since, or in the Recycle Bin: no view lists
	// them, and while they stand they hold their codes.
	if ($action === 'clear_stale_matches' && $account) {

		$cleared = mp_matches_clear_stale($account_id);

		$liveform->add_notice(lang(array('string' => '{var:1} match(es) removed. Nothing was changed on the marketplace.', 'vars' => array(pg_format_number($cleared, 0)))));

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-map');

		exit();

	}

	if ($action === 'push_all' && $account) {

		// This account only, as the shop view's "Send all now": mp_enqueue()
		// queues every account a product is matched on, so the count named
		// other accounts' rows and a paused account still queued theirs.
		$queued = mp_matches_send($account, null);

		if ($account['status'] !== 'active') {

			$liveform->add_warning(lang('This account is paused. Nothing is sent while it is, and changes made in the meantime are not queued.'));

		} else {

			$liveform->add_notice($queued
				? lang(array('string' => '{var:1} product(s) queued. They go out on the next run.', 'vars' => array(pg_format_number($queued, 0))))
				: lang('Nothing to send: no product is matched and active on this account.'));

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-queue');

			exit();

	}

	if ($action === 'retry' && $account) {

		// Failed rows go back to the front of the queue with their attempt
		// count cleared. The operator has usually just fixed the thing that
		// made them fail, and making them wait out the old backoff is punishing
		// them for having fixed it.
		db("UPDATE marketplace_sync_queue
			SET status = 'waiting', attempts = 0, run_after = 0, remote_task_id = '',
				last_error = '', updated_timestamp = UNIX_TIMESTAMP()
			WHERE (account_id = '" . e($account_id) . "') AND (status = 'failed')");

		$liveform->add_notice(lang('The failed ones will be tried again on the next run.'));

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-queue');

			exit();

	}

	if ($action === 'retry_orders' && $account) {

		// A refused order is taken again only when the feed hands its package
		// back, and a package nobody has touched on the marketplace since is no
		// longer in the window. So the cursor goes back to the oldest refused
		// one: the next run reads on from there, imports what was refused and
		// passes over what is already here, because the importer is keyed on
		// the package. remote_timestamp is on the same scale as the pull's own
		// cursor (read_to is the last package's placed_at), and the pull
		// already starts a few minutes before its cursor, so it is used as it
		// is. Only the imported_timestamp fallback, this server's clock, goes
		// back 3 h. Going back further would read packages from before the
		// first pull and import them as new orders.
		$oldest = (int) db_value("SELECT MIN(IF(remote_timestamp > 0, remote_timestamp, imported_timestamp - 10800))
			FROM marketplace_order_map
			WHERE (account_id = '" . e($account_id) . "') AND (status = 'failed') AND (order_id = 0)");

		if ($oldest > 0) {

			$from = max(1, $oldest);

			db("UPDATE marketplace_accounts
				SET last_order_pull = '" . e($from) . "', updated_timestamp = UNIX_TIMESTAMP()
				WHERE (id = '" . e($account_id) . "') AND (last_order_pull > '" . e($from) . "')");

		}

		$liveform->add_notice(lang('The orders that failed will be read from the marketplace again on the next run.'));

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-orders');

		exit();

	}

	// The link of an imported package's invoice: the public address of the
	// order's issued invoice (erp_invoice.php, made anew on each send), or an
	// address the operator types (an e-Archive portal, a shared PDF). Also the
	// retry of a link the automatic send could not hand over
	// (includes/api/outbound/invoice_push.php). A refusal is shown here and not
	// kept in last_error, which takes the package out of the own-carrier
	// shipping pass.
	if ($action === 'invoice_link' && $account) {

		$map_id = isset($_POST['map_id']) ? (int)$_POST['map_id'] : 0;

		$invoice_url = isset($_POST['invoice_url']) ? trim((string)$_POST['invoice_url']) : '';

		// The browser's other requests do not wait for the marketplace. One
		// send a package at a time, and the package read under the lock: a
		// second press finds the link sent and never sends it again.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

		$mp_session = pg_session_release();

		$lock = mp_invoice_lock_name($map_id);

		$locked = ((int)db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") === 1);

		$package = $map_id ? db_item("SELECT * FROM marketplace_order_map
			WHERE (id = '" . e($map_id) . "') AND (account_id = '" . e($account_id) . "')
			  AND (status = 'imported') AND (order_id > 0)") : null;

		if (!mp_can($account['provider'], 'send_invoice_link')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} elseif (!mp_invoice_sent_ready()) {

			$liveform->add_warning(lang('The database has not been upgraded yet. Run the software update first.'));

		} elseif (!$locked) {

			$liveform->add_warning(lang('The invoice link of this order is being sent right now. Look again in a moment.'));

		} elseif (!$package) {

			$liveform->add_warning(lang('That order is no longer in the imported orders.'));

		} elseif (!empty($package['invoice_sent'])) {

			$liveform->add_notice(lang(array(
				'string' => 'The invoice link of order {var:1} was sent already.',
				'vars'   => array(h((string)$package['remote_order_id']))
			)));

		} else {

			$invoice = !empty($_POST['use_public']) ? mp_invoice_push_invoice((int)$package['order_id']) : null;

			if ($invoice && function_exists('erp_invoice_public_link_issue')) {

				$sent = mp_invoice_push_link($account, $package, $invoice, false);

			} else {

				$invoice = null;

				$sent = mp_call($account['provider'], 'send_invoice_link', array($account, $package, $invoice_url));

			}

			if ($sent['ok'] && $invoice) {

				$liveform->add_notice(lang(array(
					'string' => 'The invoice link of order {var:1} was sent to {var:2}.',
					'vars'   => array(h((string)$package['remote_order_id']), h(mp_provider_name($account['provider'])))
				)));

			} elseif ($sent['ok']) {

				db("UPDATE marketplace_order_map
					SET invoice_sent = UNIX_TIMESTAMP(), updated_timestamp = UNIX_TIMESTAMP()
					WHERE (id = '" . e($map_id) . "') AND (invoice_sent = 0)");

				log_activity(lang(array(
					'string' => 'The invoice link of order {var:1} was sent to {var:2}: {var:3}',
					'vars'   => array((string)$package['remote_order_id'], mp_provider_name($account['provider']), $invoice_url)
				)), 'system');

				$liveform->add_notice(lang(array(
					'string' => 'The invoice link of order {var:1} was sent to {var:2}.',
					'vars'   => array(h((string)$package['remote_order_id']), h(mp_provider_name($account['provider'])))
				)));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The invoice link of order {var:1} was not sent: {var:2}',
					'vars'   => array(h((string)$package['remote_order_id']), h($sent['error']))
				)));

			}

		}

		if ($locked) {

			db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

		}

		pg_session_settle($mp_session);

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-orders');

		exit();

	}

	// Mark an imported package Invoiced with the number of the invoice the
	// operator cut. The marketplace wants Picking first, so a package nobody
	// accepted yet is accepted in the same step, as the label request does.
	// Success is kept as the package's status, which the next order read
	// overwrites with theirs; a refusal is shown here and not kept in
	// last_error, as with the invoice link.
	if ($action === 'mark_invoiced' && $account) {

		$map_id = isset($_POST['map_id']) ? (int)$_POST['map_id'] : 0;

		$invoice_number = isset($_POST['invoice_number']) ? trim((string)$_POST['invoice_number']) : '';

		// One send a package at a time, under the lock its label is asked for
		// with, as both accept the package first. The package is read inside:
		// a second press finds it marked.
		$lock = mp_label_lock_name($map_id);

		$locked = ((int)db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") === 1);

		$map = $map_id ? db_item("SELECT * FROM marketplace_order_map
			WHERE (id = '" . e($map_id) . "') AND (account_id = '" . e($account_id) . "')") : null;

		if (!mp_can($account['provider'], 'mark_invoiced')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} elseif (!$locked) {

			$liveform->add_warning(lang('This is being sent to the marketplace right now. Look again in a moment.'));

		} elseif (!$map || !mp_invoiced_offer($map, mp_order_stage($account, $map))) {

			$liveform->add_warning(lang('That order can no longer be marked invoiced.'));

		} else {

			$package = mp_sync_package_from_row($map);

			$order_number = (string)$map['remote_order_id'];

			$name = mp_provider_name($account['provider']);

			// The number is checked before anything goes out: a refused number
			// must not leave the package accepted (a commitment to ship) on the
			// marketplace.
			$problem = mp_invoiced_number_problem($account['provider'], $invoice_number);

			if (($problem === '') && ($package['remote_status'] === 'Created') && empty($map['approved']) && mp_can($account['provider'], 'approve_lines')) {

				$line_ids = array();

				foreach ($package['lines'] as $line) {

					if (isset($line['remote_line_id']) && ((string)$line['remote_line_id'] !== '')) {

						$line_ids[] = (string)$line['remote_line_id'];

					}

				}

				$accepted = mp_settings_ask($account['provider'], 'approve_lines', array($account, $line_ids, $package));

				if ($accepted['ok']) {

					db("UPDATE marketplace_order_map
						SET remote_status = 'Picking', approved = 1, updated_timestamp = UNIX_TIMESTAMP()
						WHERE id = '" . e($map_id) . "'");

				} else {

					$problem = $accepted['error'];

				}

			}

			$invoiced = ($problem === '')
				? mp_settings_ask($account['provider'], 'mark_invoiced', array($account, $package, $invoice_number))
				: mp_error($problem);

			if ($invoiced['ok']) {

				db("UPDATE marketplace_order_map
					SET remote_status = 'Invoiced', approved = 1, updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($map_id) . "'");

				log_activity(lang(array(
					'string' => 'Order {var:1} was marked invoiced on {var:2} with invoice number {var:3}',
					'vars'   => array($order_number, $name, $invoice_number)
				)), 'system');

				$liveform->add_notice(lang(array(
					'string' => 'Order {var:1} was marked invoiced on {var:2}.',
					'vars'   => array(h($order_number), h($name))
				)));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'Order {var:1} was not marked invoiced: {var:2}',
					'vars'   => array(h($order_number), h($invoiced['error']))
				)));

			}

		}

		if ($locked) {

			db("SELECT RELEASE_LOCK('" . e($lock) . "')");

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-orders');

		exit();

	}

	// The shipping label the marketplace makes for its own carrier's parcel
	// (Trendyol's common label), asked for by the operator for one imported
	// package and kept with the order's labels (includes/api/outbound/labels.php).
	// A refusal is shown here and not kept in last_error, which would take the
	// package out of the acceptance pass.
	if ($action === 'common_label' && $account) {

		$map_id = isset($_POST['map_id']) ? (int)$_POST['map_id'] : 0;

		// The browser's other requests do not wait for the marketplace; the
		// package's lock keeps a second press from asking again.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

		$mp_session = pg_session_release();

		$made = mp_label_create($account, $map_id, mp_label_boxes(isset($_POST['boxes']) ? $_POST['boxes'] : ''), (int)$user['id']);

		$order_number = (string)db_value("SELECT remote_order_id FROM marketplace_order_map
			WHERE (id = '" . e($map_id) . "') AND (account_id = '" . e($account_id) . "')");

		if ($made['ok'] && $made['existing']) {

			$liveform->add_notice(h(lang(array(
				'string' => 'Order {var:1} has its shipping label already. Print it below or on the order screen.',
				'vars'   => array($order_number)
			))));

		} elseif ($made['ok']) {

			$liveform->add_notice(h(lang(array(
				'string' => 'The shipping label of order {var:1} is kept with the order. Print it below or on the order screen.',
				'vars'   => array($order_number)
			))));

		} elseif ($made['pending']) {

			$liveform->add_notice(h($made['error']));

		} else {

			$liveform->add_warning(h($made['error']));

		}

		pg_session_settle($mp_session);

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-orders');

		exit();

	}

	// The webhook: the marketplace posts each order package to this site as it
	// changes, instead of waiting for the next pull. The key is made here, kept
	// in the account's encrypted credentials and never shown; the marketplace
	// sends it back with every delivery (includes/api/outbound/webhook_receiver.php).
	if ($action === 'webhook_register' && $account) {

		$provider_name = mp_provider_name($account['provider']);

		// One registration or removal per account at a time
		// (mp_webhook_lock_name()), and the account read again under the lock:
		// a registration that finished after this request first read it is
		// seen, and refused as already there. A press while another is still
		// running is refused rather than queued.
		$lock = mp_webhook_lock_name($account_id);

		if ((int)db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {

			$problem = lang('The webhook of this account is being changed right now. Look again in a moment.');

		} else {

			$account = mp_account($account_id);

			$problem = !$account
				? lang('That marketplace account no longer exists.')
				: (mp_can($account['provider'], 'register_webhook')
					? mp_webhook_register_problem($account)
					: lang(array('string' => '{var:1} cannot do this.', 'vars' => array($provider_name))));

			if ($problem !== '') {

				db("SELECT RELEASE_LOCK('" . e($lock) . "')");

			}

		}

		if ($problem !== '') {

			$liveform->add_warning(h($problem));

		} else {

			// A new key for every registration, 32 random bytes written URL-safe,
			// so a webhook from an earlier registration that is still alive over
			// there presents a key the receiver no longer accepts.
			$key = pg_short_link_new_token();

			$result = mp_settings_ask($account['provider'], 'register_webhook', array($account, mp_webhook_url($account_id), $key));

			if ($result['ok']) {

				// Read again: the account may have been saved meanwhile.
				$credentials = (array)(mp_account($account_id) ?: $account)['credentials'];

				$credentials['webhook_key'] = $key;
				$credentials['webhook_id'] = (string)$result['data']['webhook_id'];

				db("UPDATE marketplace_accounts
					SET credentials = '" . e(mp_credentials_encode($credentials)) . "', updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($account_id) . "'");

				log_activity(lang(array(
					'string' => 'Marketplace webhook registered: {var:1}.',
					'vars'   => array($account['name'])
				)), $user['username']);

				$liveform->add_notice(h(lang(array(
					'string' => 'Webhook registered. {var:1} now sends new orders to this site as they happen.',
					'vars'   => array($provider_name)
				))));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'Could not register the webhook: {var:1}',
					'vars'   => array(h($result['error']))
				)));

			}

			db("SELECT RELEASE_LOCK('" . e($lock) . "')");

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-webhook');

		exit();

	}

	if ($action === 'webhook_remove' && $account) {

		// Under the registration's lock, with the account read again, for the
		// same reason: credentials read before a registration finished would
		// write its webhook's id away.
		$lock = mp_webhook_lock_name($account_id);

		$locked = ((int)db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") === 1);

		$account = $locked ? mp_account($account_id) : null;

		if (!$locked) {

			$liveform->add_warning(h(lang('The webhook of this account is being changed right now. Look again in a moment.')));

		} elseif (!$account) {

			$liveform->add_error(lang('That marketplace account no longer exists.'));

		} elseif (!mp_can($account['provider'], 'remove_webhook')) {

			$liveform->add_warning(h(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(mp_provider_name($account['provider']))
			))));

		} else {

			$result = mp_settings_ask($account['provider'], 'remove_webhook', array($account));

			if ($result['ok']) {

				// The key goes with the id; a later registration makes a new one.
				// The old key is remembered, so a webhook still alive over there
				// is refused as removed rather than counted as a wrong key.
				$credentials = mp_webhook_dropped((array)(mp_account($account_id) ?: $account)['credentials']);

				db("UPDATE marketplace_accounts
					SET credentials = '" . e(mp_credentials_encode($credentials)) . "', updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($account_id) . "'");

				log_activity(lang(array(
					'string' => 'Marketplace webhook removed: {var:1}.',
					'vars'   => array($account['name'])
				)), $user['username']);

				$liveform->add_notice(lang('Webhook removed. Orders are read every five minutes again.'));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'Could not remove the webhook: {var:1}',
					'vars'   => array(h($result['error']))
				)));

			}

		}

		if ($locked) {

			db("SELECT RELEASE_LOCK('" . e($lock) . "')");

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-webhook');

		exit();

	}

	// The buyers' returns of the last two weeks, read on the operator's
	// button. The list is kept in the session for this screen and never in a
	// table: the marketplace holds the returns, and a stored copy would only
	// go stale. A failed read leaves the last good one in place.
	if ($action === 'claims_read' && $account) {

		if (!mp_can($account['provider'], 'claims')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} else {

			$started = time();

			$read = mp_settings_ask($account['provider'], 'claims', array($account));

			if ($read['ok']) {

				$_SESSION['software']['marketplace_read'][$account_id]['claims'] = array(
					'read'   => time(),
					'claims' => mp_settings_read_marks_kept($read['data']['claims'], mp_settings_marketplace_read($account_id, 'claims')['claims'], 'claim_id', array('approved', 'rejected'), $started),
					'more'   => !empty($read['data']['more'])
				);

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The returns could not be read: {var:1}',
					'vars'   => array(h($read['error']))
				)));

			}

			// The reasons a return can be rejected with, for the reject
			// form, read with the returns so the form never asks for them.
			if ($read['ok'] && mp_can($account['provider'], 'reject_claim') && mp_can($account['provider'], 'claim_issue_reasons')) {

				$reasons = mp_settings_ask($account['provider'], 'claim_issue_reasons', array($account));

				if ($reasons['ok']) {

					$_SESSION['software']['marketplace_read'][$account_id]['claim_reasons'] = array(
						'read'          => time(),
						'claim_reasons' => $reasons['data']['reasons'],
						'more'          => false
					);

				} else {

					$liveform->add_warning(lang(array(
						'string' => 'The reasons for rejecting a return could not be read: {var:1}',
						'vars'   => array(h($reasons['error']))
					)));

				}

			}

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-claims');

		exit();

	}

	// Approve the waiting units of one return from the last read: the buyer
	// is refunded. Which units is taken from that read, not from the form, so
	// a posted id the marketplace never named for this return cannot be sent.
	// The read is not changed beyond noting the approval: what the
	// marketplace made of it is seen on the next read.
	if ($action === 'claim_approve' && $account) {

		$claim_id = isset($_POST['claim_id']) ? trim((string)$_POST['claim_id']) : '';

		$claim = null;

		foreach (mp_settings_marketplace_read($account_id, 'claims')['claims'] as $row) {

			if (isset($row['claim_id']) && ($row['claim_id'] === $claim_id)) {

				$claim = $row;

				break;

			}

		}

		$waiting = $claim ? mp_claim_waiting($claim) : array();

		if (!mp_can($account['provider'], 'approve_claim')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} elseif (!$claim) {

			$liveform->add_warning(lang('That return is no longer in the list. Read the returns again.'));

		} elseif (!empty($claim['approved']) || !empty($claim['rejected']) || !$waiting) {

			$liveform->add_notice(lang(array(
				'string' => 'The return of order {var:1} has no units waiting for approval.',
				'vars'   => array(h((string)$claim['order_number']))
			)));

		} elseif (!mp_settings_answer_lock($account_id, $claim_id)) {

			$liveform->add_warning(lang('This is being sent to the marketplace right now. Look again in a moment.'));

		} else {

			$sent = mp_settings_ask($account['provider'], 'approve_claim', array($account, $claim_id, $waiting));

			if ($sent['ok']) {

				mp_settings_read_mark($account_id, 'claims', 'claim_id', $claim_id, array('approved' => time()));

				log_activity(lang(array(
					'string' => 'The return of order {var:1} was approved on {var:2} ({var:3} units).',
					'vars'   => array((string)$claim['order_number'], mp_provider_name($account['provider']), count($waiting))
				)), 'system');

				$liveform->add_notice(lang(array(
					'string' => 'The return of order {var:1} was approved on {var:2}.',
					'vars'   => array(h((string)$claim['order_number']), h(mp_provider_name($account['provider'])))
				)));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The return of order {var:1} was not approved: {var:2}',
					'vars'   => array(h((string)$claim['order_number']), h($sent['error']))
				)));

			}

		}

		// The mark is stored with the session before the lock goes, so a
		// second press meets the one or the other.
		mp_settings_answer_lock($account_id, $claim_id, false);

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-claims');

		exit();

	}

	// Reject units of one return from the last read, with one of the
	// marketplace's reasons, an explanation and the documents that show it.
	// The units are those ticked in the form that the read names as waiting
	// for this return, and the reason one the read of reasons named, so
	// nothing the marketplace never named is sent.
	if ($action === 'claim_reject' && $account) {

		$claim_id = isset($_POST['claim_id']) ? trim((string)$_POST['claim_id']) : '';

		$claim = null;

		foreach (mp_settings_marketplace_read($account_id, 'claims')['claims'] as $row) {

			if (isset($row['claim_id']) && ($row['claim_id'] === $claim_id)) {

				$claim = $row;

				break;

			}

		}

		$waiting = $claim ? mp_claim_waiting($claim) : array();

		$ticked = (isset($_POST['unit_ids']) && is_array($_POST['unit_ids'])) ? array_map('strval', $_POST['unit_ids']) : array();

		$units = array_values(array_intersect($waiting, $ticked));

		$reason_id = isset($_POST['reason_id']) ? trim((string)$_POST['reason_id']) : '';

		$reason = null;

		foreach (mp_settings_marketplace_read($account_id, 'claim_reasons')['claim_reasons'] as $row) {

			if (isset($row['id']) && ((string)$row['id'] === $reason_id)) {

				$reason = $row;

				break;

			}

		}

		$files = mp_settings_claim_files('claim_files');

		if (!mp_can($account['provider'], 'reject_claim')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} elseif (!$claim) {

			$liveform->add_warning(lang('That return is no longer in the list. Read the returns again.'));

		} elseif (!empty($claim['approved']) || !empty($claim['rejected']) || !$waiting) {

			$liveform->add_notice(lang(array(
				'string' => 'The return of order {var:1} has no units waiting for you.',
				'vars'   => array(h((string)$claim['order_number']))
			)));

		} elseif (!$units) {

			$liveform->add_warning(lang('Choose the units to reject.'));

		} elseif (!$reason) {

			$liveform->add_warning(lang('Choose why the return is rejected.'));

		} elseif ($files['error'] !== '') {

			$liveform->add_warning(h($files['error']));

		} elseif (!mp_settings_answer_lock($account_id, $claim_id)) {

			$liveform->add_warning(lang('This is being sent to the marketplace right now. Look again in a moment.'));

		} else {

			$sent = mp_settings_ask($account['provider'], 'reject_claim', array($account, $claim_id, $units,
				$reason_id, isset($_POST['description']) ? (string)$_POST['description'] : '', $files['files']));

			if ($sent['ok']) {

				mp_settings_read_mark($account_id, 'claims', 'claim_id', $claim_id, array('rejected' => time()));

				log_activity(lang(array(
					'string' => 'A rejection of the return of order {var:1} was sent to {var:2} ({var:3} units, reason: {var:4}).',
					'vars'   => array((string)$claim['order_number'], mp_provider_name($account['provider']), count($units), (string)$reason['name'])
				)), 'system');

				$liveform->add_notice(lang(array(
					'string' => 'The rejection of the return of order {var:1} was sent to {var:2}. The marketplace decides on it; the next read of the returns shows its answer.',
					'vars'   => array(h((string)$claim['order_number']), h(mp_provider_name($account['provider'])))
				)));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The rejection of the return of order {var:1} was not sent: {var:2}',
					'vars'   => array(h((string)$claim['order_number']), h($sent['error']))
				)));

			}

		}

		// The mark is stored with the session before the lock goes, so a
		// second press meets the one or the other.
		mp_settings_answer_lock($account_id, $claim_id, false);

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-claims');

		exit();

	}

	// The buyers' questions of the last two weeks, read on the operator's
	// button and kept in the session like the returns (claims_read).
	if ($action === 'questions_read' && $account) {

		if (!mp_can($account['provider'], 'questions')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} else {

			$started = time();

			$read = mp_settings_ask($account['provider'], 'questions', array($account));

			if ($read['ok']) {

				$_SESSION['software']['marketplace_read'][$account_id]['questions'] = array(
					'read'      => time(),
					'questions' => mp_settings_read_marks_kept($read['data']['questions'], mp_settings_marketplace_read($account_id, 'questions')['questions'], 'id', array('sent', 'answer'), $started),
					'more'      => !empty($read['data']['more'])
				);

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The questions could not be read: {var:1}',
					'vars'   => array(h($read['error']))
				)));

			}

		}

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-questions');

		exit();

	}

	// Answer one waiting question of the last read. The question has to be in
	// that read and waiting, so an id the marketplace never listed is not
	// sent. A sent answer is noted on the read; whether the marketplace
	// published it is seen on the next read.
	if ($action === 'question_answer' && $account) {

		$question_id = isset($_POST['question_id']) ? trim((string)$_POST['question_id']) : '';

		$answer = isset($_POST['answer']) ? trim((string)$_POST['answer']) : '';

		$question = null;

		foreach (mp_settings_marketplace_read($account_id, 'questions')['questions'] as $row) {

			if (isset($row['id']) && ((string)$row['id'] === $question_id)) {

				$question = $row;

				break;

			}

		}

		if (!mp_can($account['provider'], 'answer_question')) {

			$liveform->add_warning(lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(h(mp_provider_name($account['provider'])))
			)));

		} elseif (!$question) {

			$liveform->add_warning(lang('That question is no longer in the list. Read the questions again.'));

		} elseif (!empty($question['sent']) || empty($question['waiting'])) {

			$liveform->add_notice(lang('That question is not waiting for an answer.'));

		} elseif (!mp_settings_answer_lock($account_id, $question_id)) {

			$liveform->add_warning(lang('This is being sent to the marketplace right now. Look again in a moment.'));

		} else {

			$sent = mp_settings_ask($account['provider'], 'answer_question', array($account, $question_id, $answer));

			if ($sent['ok']) {

				mp_settings_read_mark($account_id, 'questions', 'id', $question_id, array('sent' => time(), 'answer' => $answer));

				log_activity(lang(array(
					'string' => 'A buyer question about {var:1} was answered on {var:2}.',
					'vars'   => array((string)$question['product'], mp_provider_name($account['provider']))
				)), 'system');

				$liveform->add_notice(lang(array(
					'string' => 'The answer was sent to {var:1}. It is published after their review.',
					'vars'   => array(h(mp_provider_name($account['provider'])))
				)));

			} else {

				$liveform->add_warning(lang(array(
					'string' => 'The answer was not sent: {var:1}',
					'vars'   => array(h($sent['error']))
				)));

			}

		}

		// The mark is stored with the session before the lock goes, so a
		// second press meets the one or the other.
		mp_settings_answer_lock($account_id, $question_id, false);

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-questions');

		exit();

	}

	if ($action === 'clear_queue' && $account) {

		db("DELETE FROM marketplace_sync_queue
			WHERE (account_id = '" . e($account_id) . "') AND (status = 'failed')");

		$liveform->add_notice(lang('Cleared.'));

		header('Location: ' . $screen_url . '?account=' . $account_id . '#mp-queue');

			exit();

	}

}

// Ask the marketplace while the browser's other requests go on: the session
// is let go for the call and open again after it, holding what is stored
// then, so the caller finds its row in the last read again. After a sign-out
// meanwhile nothing this request leaves is stored.
function mp_settings_ask($provider, $capability, $arguments) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

	$session = pg_session_release();

	$result = mp_call($provider, $capability, $arguments);

	pg_session_settle($session);

	pg_session_reopen($session);

	return $result;

}

// One answer to a return or a question at a time: taken without waiting while
// the session is still held, let go with $take false.
function mp_settings_answer_lock($account_id, $id, $take = true) {

	$name = 'pg_mp_answer_' . md5((defined('DB_DATABASE') ? DB_DATABASE . '@' . DB_HOST : '') . '|' . (int)$account_id . '|' . $id);

	return (int)db_value("SELECT " . ($take ? "GET_LOCK('" . e($name) . "', 0)" : "RELEASE_LOCK('" . e($name) . "')")) === 1;

}

// Note on a row of the last read what was sent about it.
function mp_settings_read_mark($account_id, $kind, $key, $id, $marks) {

	foreach (mp_settings_marketplace_read($account_id, $kind)[$kind] as $index => $row) {

		if (isset($row[$key]) && ((string)$row[$key] === (string)$id)) {

			$_SESSION['software']['marketplace_read'][(int)$account_id][$kind][$kind][$index] = $marks + $row;

		}

	}

}

// The rows of a new read with the marks set on the last one while it ran: the
// marketplace may have been read before the answer reached it. The first of
// $marks is the time or empty. Pure.
function mp_settings_read_marks_kept($rows, $last, $key, $marks, $started) {

	foreach ($last as $old) {

		$sent = max(array_map(function ($mark) use ($old) {
			return (isset($old[$mark]) && is_int($old[$mark])) ? $old[$mark] : 0;
		}, $marks));

		foreach ($rows as $index => $row) {

			if (($sent >= $started) && isset($row[$key], $old[$key]) && ($row[$key] === $old[$key])) {

				$rows[$index] = array_intersect_key($old, array_flip($marks)) + $row;

			}

		}

	}

	return $rows;

}

// The last read of an account's returns or questions in this session (see
// the claims_read and questions_read actions): {read, <kind>, more}, read 0
// when nothing was read yet.
function mp_settings_marketplace_read($account_id, $kind) {

	$read = $_SESSION['software']['marketplace_read'][(int)$account_id][$kind] ?? null;

	if (!is_array($read) || !isset($read[$kind]) || !is_array($read[$kind])) {

		return array('read' => 0, $kind => array(), 'more' => false);

	}

	return array(
		'read'   => (int)($read['read'] ?? 0),
		$kind    => $read[$kind],
		'more'   => !empty($read['more'])
	);

}

// The files posted in one multi-file input as {files: [{name, data}], error}.
// No file chosen is no files; a file the server did not take in whole is an
// error naming it, so a rejection never goes without a document the operator
// attached.
function mp_settings_claim_files($field) {

	$posted = isset($_FILES[$field]['name']) && is_array($_FILES[$field]['name']) ? $_FILES[$field] : null;

	$files = array();

	if (!$posted) {

		return array('files' => $files, 'error' => '');

	}

	foreach ($posted['name'] as $index => $name) {

		$error = isset($posted['error'][$index]) ? (int)$posted['error'][$index] : UPLOAD_ERR_NO_FILE;

		if ($error === UPLOAD_ERR_NO_FILE) {

			continue;

		}

		$name = pg_basename((string)$name);

		$tmp = isset($posted['tmp_name'][$index]) ? (string)$posted['tmp_name'][$index] : '';

		$data = (($error === UPLOAD_ERR_OK) && ($tmp !== '') && is_uploaded_file($tmp)) ? file_get_contents($tmp) : false;

		if (!is_string($data)) {

			return array('files' => array(), 'error' => lang(array(
				'string' => '{var:1} could not be uploaded. It may be larger than this server takes.',
				'vars'   => array($name)
			)));

		}

		$files[] = array('name' => $name, 'data' => $data);

	}

	return array('files' => $files, 'error' => '');

}

// A return unit's status as a pill. Their status names are shown in words
// the operator knows; one this screen does not know is shown as it came.
function mp_settings_claim_status($status) {

	$labels = array(
		'Created'           => array(lang('On its way back'), 'gray'),
		'WaitingInAction'   => array(lang('Waiting for you'), 'rose'),
		'WaitingFraudCheck' => array(lang('Fraud check'), 'gray'),
		'InAnalysis'        => array(lang('In analysis'), 'gray'),
		'Accepted'          => array(lang('Accepted'), 'teal'),
		'Rejected'          => array(lang('Rejected'), 'gray'),
		'Cancelled'         => array(lang('Cancelled'), 'gray'),
		'Unresolved'        => array(lang('Unresolved'), 'gray')
	);

	if ($status === '') {

		return '';

	}

	$label = isset($labels[$status]) ? $labels[$status] : array(h($status), 'gray');

	return '<span class="pg-pill pg-tone-' . $label[1] . '">' . $label[0] . '</span>';

}

// A question's status as a pill: an answer sent from here first, else their
// status in words the operator knows, else as it came.
function mp_settings_question_status($question) {

	if (!empty($question['sent'])) {

		return '<span class="pg-pill pg-tone-teal" title="' . h(mp_settings_ago((int)$question['sent'])) . '">'
			. lang('Answer sent') . '</span>';

	}

	$labels = array(
		'WAITING_FOR_ANSWER'  => array(lang('Waiting for you'), 'rose'),
		'WAITING_FOR_APPROVE' => array(lang('Answer in review'), 'gray'),
		'ANSWERED'            => array(lang('Answered'), 'teal'),
		'REJECTED'            => array(lang('Answer rejected'), 'rose'),
		'REPORTED'            => array(lang('Reported'), 'gray'),
		'UNANSWERED'          => array(lang('Time ran out'), 'gray')
	);

	$status = isset($question['status']) ? (string)$question['status'] : '';

	if ($status === '') {

		return '';

	}

	$label = isset($labels[$status]) ? $labels[$status] : array(h($status), 'gray');

	return '<span class="pg-pill pg-tone-' . $label[1] . '">' . $label[0] . '</span>';

}

// The "Reject" form under one return with units waiting for the seller,
// folded until opened: the waiting units to tick, the marketplace's reason,
// an explanation and the documents. Without a read of the reasons there is
// nothing to choose, and the form says to read the returns again.
function mp_settings_claim_reject_form($account_id, $claim, $reasons) {

	$key = substr(md5((string)$claim['claim_id']), 0, 12);

	$out = '
				<details class="pg-text-2 mp-span">
					<summary class="pg-link-secondary">' . lang('Reject') . '</summary>';

	if (!$reasons) {

		return $out . '
					<p class="mt-3 mb-0 pg-text-meta">' . lang('The reasons for rejecting a return were not read. Read the returns again.') . '</p>
				</details>';

	}

	$units = '';

	foreach ($claim['units'] as $unit) {

		if (empty($unit['waiting'])) {

			continue;

		}

		$units .= '
						<div class="form-field">
							<input class="check" type="checkbox" name="unit_ids[]" value="' . h((string)$unit['id']) . '"
								id="claim_unit_' . h((string)$unit['id']) . '" checked>
							<label class="" for="claim_unit_' . h((string)$unit['id']) . '">'
								. h((string)$unit['product'])
								. (((string)$unit['barcode'] !== '') ? ' <code>' . h((string)$unit['barcode']) . '</code>' : '') . '</label>
						</div>';

	}

	$options = '<option value="">' . lang('Choose a reason') . '</option>';

	foreach ($reasons as $reason) {

		$options .= '<option value="' . h((string)$reason['id']) . '">' . h((string)$reason['name'])
			. (empty($reason['file']) ? '' : ' ' . h(lang('(document needed)'))) . '</option>';

	}

	return $out . '
					<form method="post" action="marketplace_settings.php" enctype="multipart/form-data" class="mt-3" style="max-width:640px"
						onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="claim_reject">
						<input type="hidden" name="account_id" value="' . (int)$account_id . '">
						<input type="hidden" name="claim_id" value="' . h((string)$claim['claim_id']) . '">
						<div class="mb-3">' . $units . '
						</div>
						<label class="form-label" for="claim_reason_' . $key . '">' . lang('Reason') . '</label>
						<select class="form-control form-control-sm mb-3" id="claim_reason_' . $key . '" name="reason_id" required>'
							. $options . '</select>
						<label class="form-label" for="claim_description_' . $key . '">' . lang('Explanation') . '</label>
						<textarea class="form-control form-control-sm mb-3" id="claim_description_' . $key . '" name="description"
							maxlength="500" rows="3" required></textarea>
						<label class="form-label" for="claim_files_' . $key . '">' . lang('Documents') . '</label>
						<input type="file" class="form-control form-control-sm" id="claim_files_' . $key . '" name="claim_files[]" multiple
							accept="image/*,video/*,.pdf,.doc,.docx">
						<div class="form-text mb-3">'
							. lang('Photos, videos, PDF or Word files of what came back: at most five, 5 MB each.') . '</div>
						<button type="submit" class="pg-button pg-button-danger pg-button-sm">' . lang('Send rejection') . '</button>
					</form>
				</details>';

}

// The "Send invoice link" form under one imported order, folded until opened.
// The operator types the address the buyer can open; the screen cannot offer
// one of its own (see the invoice_link action).
//
// With the order's issued invoice ($invoice) the form comes filled in: its
// public address is sent, made at the moment of sending, and the address
// field is only for sending another one instead.
function mp_settings_invoice_form($account_id, $row, $invoice = null) {

	$map_id = (int)$row['id'];

	$public = is_array($invoice) && function_exists('erp_invoice_public_link_issue') && erp_invoice_public_link_ready();

	return '
				<details class="pg-text-2 mp-span">
					<summary class="pg-link-secondary">' . lang('Send invoice link') . '</summary>' . ($public ? '
					<div class="form-text">' . h(lang(array('string' => 'The public address of invoice {var:1} is sent, unless you untick it and type another address.', 'vars' => (string)$invoice['full_number']))) . '</div>' : '') . '
					<form method="post" action="marketplace_settings.php" class="d-flex gap-3 flex-wrap mt-3"
						onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="invoice_link">
						<input type="hidden" name="account_id" value="' . (int)$account_id . '">
						<input type="hidden" name="map_id" value="' . $map_id . '">' . ($public ? '
						<div class="form-field align-self-center mb-0">
							<input class="check" type="checkbox" name="use_public" value="1" id="use_public_' . $map_id . '" checked
								onchange="document.getElementById(\'invoice_url_' . $map_id . '\').required = !this.checked;">
							<label class="" for="use_public_' . $map_id . '">' . h(lang(array('string' => 'Invoice {var:1}', 'vars' => (string)$invoice['full_number']))) . '</label>
						</div>' : '') . '
						<label class="visually-hidden" for="invoice_url_' . $map_id . '">' . lang('Invoice link') . '</label>
						<input type="url" class="form-control form-control-sm" id="invoice_url_' . $map_id . '"
							name="invoice_url" maxlength="2048"' . ($public ? '' : ' required') . ' style="max-width:520px"
							placeholder="https://">
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . lang('Send') . '</button>
					</form>
					<div class="form-text">'
						. lang('The address of the e-Archive or e-Invoice PDF that the buyer can open without signing in. The marketplace keeps it with the order and it has to stay reachable for ten years. A link once sent cannot be changed from here.') . '</div>
				</details>';

}

// The "Mark invoiced" form under one imported order, folded until opened: the
// number of the invoice cut for it (see the mark_invoiced action).
// With the order's issued invoice ($invoice) its number is filled in.
function mp_settings_invoiced_form($account_id, $row, $invoice = null) {

	$map_id = (int)$row['id'];

	return '
				<details class="pg-text-2 mp-span">
					<summary class="pg-link-secondary">' . lang('Mark invoiced') . '</summary>
					<form method="post" action="marketplace_settings.php" class="d-flex gap-3 flex-wrap mt-3"
						onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="mark_invoiced">
						<input type="hidden" name="account_id" value="' . (int)$account_id . '">
						<input type="hidden" name="map_id" value="' . $map_id . '">
						<label class="visually-hidden" for="invoice_number_' . $map_id . '">' . lang('Invoice number') . '</label>
						<input type="text" class="form-control form-control-sm" id="invoice_number_' . $map_id . '"
							name="invoice_number" maxlength="50" required pattern="[A-Za-z0-9][A-Za-z0-9\-]*" style="max-width:260px"
							autocomplete="off"' . (is_array($invoice) ? ' value="' . h((string)$invoice['full_number']) . '"' : '') . '>
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . lang('Send') . '</button>
					</form>
					<div class="form-text">'
						. lang('The number of the invoice you cut for this order. The marketplace sets the package to Invoiced; an order not accepted yet is accepted first.') . '</div>
				</details>';

}

// The marketplace's shipping label under one imported order
// (mp_label_offer()): the link to the label kept, a ZPL file saved for the
// thermal printer through shipment_label.php, or the folded form that asks for
// it with the number of boxes, one label each.
function mp_settings_label_line($account_id, $row, $offer, $provider_name) {

	if ($offer['offer'] === 'print') {

		return '
				<div class="pg-text-2 mp-span">
					<a class="pg-link-secondary" href="shipment_label.php?id=' . (int)$offer['label_id'] . '">
						<i class="bi bi-printer me-1" aria-hidden="true"></i>' . lang('Print Label') . '</a>
					<span class="pg-text-meta ms-1">' . lang('ZPL file for a thermal label printer') . '</span>
				</div>';

	}

	if ($offer['offer'] !== 'create') {

		return '';

	}

	$map_id = (int)$row['id'];

	return '
				<details class="pg-text-2 mp-span">
					<summary class="pg-link-secondary">' . h(lang(array('string' => '{var:1} shipping label', 'vars' => array($provider_name)))) . '</summary>
					<form method="post" action="marketplace_settings.php" class="d-flex gap-3 flex-wrap align-items-center mt-3"
						onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="common_label">
						<input type="hidden" name="account_id" value="' . (int)$account_id . '">
						<input type="hidden" name="map_id" value="' . $map_id . '">
						<label class="form-label mb-0" for="label_boxes_' . $map_id . '">' . lang('Boxes') . '</label>
						<input type="number" class="form-control form-control-sm" id="label_boxes_' . $map_id . '"
							name="boxes" value="1" min="1" max="' . mp_label_max_boxes() . '" step="1" required style="max-width:90px">
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm"
							data-confirm-content="' . h(lang(array(
								'string' => '{var:1} makes the shipping label of this package for its carrier, one per box. A package not accepted yet is accepted first, which starts its dispatch time. Continue?',
								'vars'   => array($provider_name)
							))) . '">' . lang('Get label') . '</button>
					</form>
					<div class="form-text">' . h(lang(array(
						'string' => 'The label {var:1} makes for its own carrier, as a file for a thermal label printer (ZPL). It is kept with the order and listed on the order screen.',
						'vars'   => array($provider_name)
					))) . '</div>
				</details>';

}

// When something last happened, in words.
//
// The same shape the application screen uses. get_relative_time() is the
// site-wide one and returns markup with a tooltip, which is right in a table
// cell and wrong inside an anchor and a pill, where this is used.
function mp_settings_ago($timestamp) {

	return pg_marketplace_ago($timestamp);

}

// An imported order's total, as markup. The import keeps the marketplace's
// currency in orders.currency_code with the totals unconverted, so a total in
// another currency is written with its code; one in the base currency under
// the base symbol, as the order screen prints it. Never converted to the
// currency the operator's browser picked for the shop.
function mp_settings_order_total($row) {

	$total = ((int) $row['total']) / 100;
	$code = strtoupper(trim((string) ($row['currency_code'] ?? '')));

	if (($code !== '') && ($code !== strtoupper(trim((string) BASE_CURRENCY_CODE)))) {

		return pg_format_money($total, '', ' ' . h($code));

	}

	return pg_format_money($total, BASE_CURRENCY_SYMBOL);

}

// Where a managed account is looked after, for the account drawer and a
// refused removal.
function mp_settings_managed_note($provider) {

	return lang(array(
		'string' => 'The {var:1} account is set up on its page of Connections; choose or clear the account there.',
		'vars'   => array(mp_provider_name($provider))
	));

}

// One line saying where a marketplace's credentials come from, drawn above
// its fields; the provider's full help stays behind "How does this work?".
// '' for a marketplace with no help.
function mp_settings_provider_hint($provider) {

	$hints = array(
		'trendyol'    => 'Copy these from your Trendyol seller panel: Account Information › Integration Information.',
		'ebay'        => 'Connect your eBay seller account on Connections first.',
		'etsy'        => 'Connect your Etsy shop on Connections first.',
		'amazon'      => 'Connect your Amazon seller account on Connections first.',
		'tiktok_shop' => 'Connect your TikTok Shop seller account on Connections first.'
	);

	return isset($hints[$provider]) ? lang($hints[$provider]) : '';

}

// A marketplace's help: its one line, and the provider's full text folded
// under "How does this work?". $id makes the fold's ids unique.
function mp_settings_provider_help($provider, $help, $id) {

	$hint = mp_settings_provider_hint($provider);

	if ($help === '' && $hint === '') {

		return '';

	}

	if ($hint === '') {

		return '
				<p class="pg-field-help mb-5">' . h(lang($help)) . '</p>';

	}

	return '
				<p class="pg-field-help mb-2" id="' . h($id) . '_hint">' . h($hint) . '</p>'
		. ($help !== '' ? '
				<details class="mb-5">
					<summary class="pg-field-help">' . h(lang('How does this work?')) . '</summary>
					<p class="pg-field-help mt-2 mb-0">' . h(lang($help)) . '</p>
				</details>' : '');

}

// The credential fields this provider asks for, read out of the form; a
// remote select's answer must be among the account's $choices.
function mp_settings_credentials_from_post($provider, $choices = array()) {

	return mp_provider_credentials($provider, $_POST, $choices);

}

// One credential field of the create or edit form.
//
// $current is the stored value when editing. A text field never shows it back
// - a blank box keeps it, the placeholder hints at it - while a select shows
// the stored choice, because it is not a secret and has no blank state.
// On create, $current is the value of a refused Connect: drawn back into a
// select or a plain text box, never into a secret one. A text box is
// required on create only.
// $disabled keeps the field of a marketplace that is not chosen out of the
// submitted form. $invalid marks a field a refused post was refused for.
function mp_settings_credential_field($prefix, $field, $meta, $current, $editing, $disabled = false, $invalid = false) {

	$id = $prefix . '_' . $field;

	$out = '
			<div class="form-field mb-5">
				<label class="form-label" for="' . h($id) . '">' . h(lang($meta['label'])) . '</label>';

	if (mp_provider_field_is_select($meta)) {

		// A remote select's options are names the seller gave on the
		// marketplace: drawn as they are, after an empty first option.
		$remote = mp_provider_field_is_remote($meta);

		$selected = ($current !== '' && isset($meta['options'][$current]))
			? $current
			: (isset($meta['default']) ? (string)$meta['default'] : '');

		$out .= '
				<select class="form-control' . ($invalid ? ' is-invalid" aria-invalid="true' : '') . '" id="' . h($id) . '" name="' . h($field) . '"' . ($disabled ? ' disabled' : '') . '>';

		if ($remote) {

			$out .= '<option value="">' . h($meta['options'] ? lang('Choose one') : lang('Test the connection to read the choices')) . '</option>';

		}

		foreach ((array)$meta['options'] as $value => $label) {

			$out .= '<option value="' . h((string)$value) . '"' . (((string)$value === $selected) ? ' selected' : '') . '>'
				. h($remote ? $label : lang($label)) . '</option>';

		}

		$out .= '
				</select>
			</div>';

		return $out;

	}

	$out .= '
				<input type="' . (!empty($meta['secret']) ? 'password' : 'text') . '" class="form-control' . ($invalid ? ' is-invalid" aria-invalid="true' : '') . '"
					id="' . h($id) . '" name="' . h($field) . '" autocomplete="' . (!empty($meta['secret']) ? 'new-password' : 'off') . '"'
					. ($editing ? ' placeholder="' . h(mp_credential_hint($current)) . '"' : '')
					. ((!$editing && empty($meta['secret']) && $current !== '') ? ' value="' . h($current) . '"' : '')
					. (!$editing ? ' required' : '')
					. ($disabled ? ' disabled' : '') . '>'
				. ($editing ? '
				<div class="form-text">' . lang('Leave empty to keep what is stored.') . '</div>' : '') . '
			</div>';

	return $out;

}

// A stored figure in hundredths for a box: 1250 reads 12,5. Zero is an
// empty box when $blank_zero, so its placeholder shows.
function mp_settings_pr_figure($hundredths, $blank_zero = false) {

	$hundredths = (int) $hundredths;

	if ($blank_zero && ($hundredths === 0)) {

		return '';

	}

	$decimals = ($hundredths % 100 === 0) ? 0 : (($hundredths % 10 === 0) ? 1 : 2);

	return pg_format_number($hundredths / 100, $decimals);

}

// The rounding endings as a segmented control of radios.
function mp_settings_pr_rounding_seg($name, $current) {

	$labels = array('none' => lang('None'), 'whole' => lang('Whole'), '90' => ',90', '99' => ',99');

	$out = '<span class="pg-seg" role="radiogroup" aria-label="' . h(lang('Rounding')) . '">';

	// PHP turns the keys '90' and '99' into integers: compared as strings.
	foreach ($labels as $value => $label) {

		$out .= '<label class="pg-seg-item"><input type="radio" class="visually-hidden" name="' . h($name) . '" value="' . h($value) . '"'
			. ((mp_pricing_rounding($current) === (string) $value) ? ' checked' : '') . '>' . h($label) . '</label>';

	}

	return $out . '</span>';

}

// One rule line of the Pricing tab: what it covers, its percent, fixed
// amount and rounding, and its Remove. $index is the line's place in the
// posted lists ('' in the template the Add a rule button copies).
function mp_settings_pr_rule_row($index, $rule, $categories, $brands, $error = '') {

	$id = 'pr_rule_' . ($index === '' ? '__' : (int) $index);

	$scope = '';

	if ($rule) {

		$scope = ((int) $rule['scope'] === MP_PRICING_SCOPE_CATEGORY)
			? 'c:' . (int) $rule['scope_id'] : 'b:' . (string) $rule['scope_key'];

	}

	$options = '<option value="">' . h(lang('Choose a category or brand')) . '</option>';

	// A rule whose category was removed shows as such, so the line is not
	// read as an empty one; the save asks for it to be removed.
	if ((strpos($scope, 'c:') === 0) && !isset($categories[(int) substr($scope, 2)])) {

		$options .= '<option value="' . h($scope) . '" selected>' . h(lang('Removed category')) . '</option>';

	}

	if ($categories) {

		$options .= '<optgroup label="' . h(lang('Categories')) . '">';

		foreach ($categories as $category_id => $category_name) {

			$value = 'c:' . (int) $category_id;

			$options .= '<option value="' . h($value) . '"' . (($value === $scope) ? ' selected' : '') . '>' . h($category_name) . '</option>';

		}

		$options .= '</optgroup>';

	}

	// A stored brand no product carries any more stays choosable.
	if (($scope !== '') && (strpos($scope, 'b:') === 0) && !in_array(substr($scope, 2), $brands, true)) {

		$brands[] = substr($scope, 2);

	}

	if ($brands) {

		$options .= '<optgroup label="' . h(lang('Brands')) . '">';

		foreach ($brands as $brand) {

			$value = 'b:' . $brand;

			$options .= '<option value="' . h($value) . '"' . (($value === $scope) ? ' selected' : '') . '>' . h($brand) . '</option>';

		}

		$options .= '</optgroup>';

	}

	$roundings = '';

	foreach (array('none' => lang('None'), 'whole' => lang('Whole'), '90' => ',90', '99' => ',99') as $value => $label) {

		$roundings .= '<option value="' . h($value) . '"' . (($rule && (mp_pricing_rounding($rule['rounding']) === (string) $value)) ? ' selected' : '') . '>' . h($label) . '</option>';

	}

	return '
				<div class="pg-list-row mp-pr-rule" data-mp-rule>
					<div class="pg-list-row-main">
						<div class="pg-list-row-head">
							<label class="visually-hidden" for="' . $id . '_scope">' . h(lang('Category or brand')) . '</label>
							<select class="pg-input mp-pr-grow" id="' . $id . '_scope" name="pr_rule_scope[]"'
								. (($error !== '') ? ' aria-invalid="true" aria-describedby="' . $id . '_error"' : '') . '>' . $options . '</select>
							<button type="button" class="pg-button pg-button-danger pg-button-sm" data-mp-rule-remove>' . h(lang('Remove')) . '</button>
						</div>
						<div class="mp-pr-line">
							<div><label class="pg-field-label" for="' . $id . '_percent">' . h(lang('Percent')) . '</label>
								<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="' . $id . '_percent" name="pr_rule_percent[]" placeholder="0" value="'
									. h($rule ? mp_settings_pr_figure($rule['percent'], true) : '') . '"><span class="pg-input-end">%</span></span></div>
							<div><label class="pg-field-label" for="' . $id . '_fixed">' . h(lang('Fixed amount')) . '</label>
								<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="' . $id . '_fixed" name="pr_rule_fixed[]" placeholder="0" value="'
									. h($rule ? mp_settings_pr_figure($rule['fixed'], true) : '') . '"><span class="pg-input-end">' . BASE_CURRENCY_SYMBOL . '</span></span></div>
							<div><label class="pg-field-label" for="' . $id . '_rounding">' . h(lang('Rounding')) . '</label>
								<select class="pg-input" id="' . $id . '_rounding" name="pr_rule_rounding[]">' . $roundings . '</select></div>
						</div>'
						. (($error !== '') ? '<div class="pg-field-help pg-field-error" id="' . $id . '_error">' . h($error) . '</div>' : '') . '
					</div>
				</div>';

}

// The Settings drawer's Pricing tab: the channel price, the rules by
// category or brand and the robot's settings (2026.11.0). $rules are the
// account's rows (or the posted ones of a refused save), $errors the
// refused fields.
function mp_settings_pricing_pane($account, $rules, $errors) {

	$own = mp_pricing_account_row($rules);

	$own = is_array($own) ? $own : mp_pricing_settings_parse(array(), array())['rules'][0];

	$categories = mp_pricing_settings_categories();

	$brands = mp_pricing_settings_brands();

	$field_error = function ($field) use ($errors) {

		return isset($errors[$field])
			? array(' aria-invalid="true" aria-describedby="' . $field . '_error"',
				'<div class="pg-field-help pg-field-error" id="' . $field . '_error">' . h($errors[$field]) . '</div>')
			: array('', '');

	};

	$rows = '';

	$index = 0;

	foreach ((array) $rules as $rule) {

		if ((int) $rule['scope'] === MP_PRICING_SCOPE_ACCOUNT) {

			continue;

		}

		$rows .= mp_settings_pr_rule_row($index, $rule, $categories, $brands, isset($errors['pr_rule_' . $index]) ? $errors['pr_rule_' . $index] : '');

		$index++;

	}

	// The step's unit, once its column is there (11.0.259): Amount or Percent
	// as segments over the one field, whose end follows the choice.
	$percent_step = mp_pricing_step_unit_ready() && ((int) ($own['step_unit'] ?? 0) === MP_PRICING_STEP_PERCENT);

	$unit_seg = '';

	if (mp_pricing_step_unit_ready()) {

		$unit_seg = '<span class="pg-seg mb-2" role="radiogroup" aria-label="' . h(lang('Step')) . '">';

		foreach (array('amount' => lang('Amount'), 'percent' => lang('Percent')) as $value => $label) {

			$unit_seg .= '<label class="pg-seg-item"><input type="radio" class="visually-hidden" name="pr_step_unit" value="' . $value . '" data-mp-step-unit'
				. ((($value === 'percent') === $percent_step) ? ' checked' : '') . '>' . h($label) . '</label>';

		}

		$unit_seg .= '</span>';

	}

	// Advanced opens by itself when its field holds other than its default
	// or was refused.
	$advanced_open = isset($errors['pr_grow']) || ((int) $own['grow_cap'] !== 1000);

	$percent = $field_error('pr_percent');
	$fixed = $field_error('pr_fixed');
	$step = $field_error('pr_step');
	$margin = $field_error('pr_margin');
	$grow = $field_error('pr_grow');

	return '
			<div class="mp-pr" id="mp_pane_pricing" data-mp-pane="pricing" role="tabpanel" aria-labelledby="mp_tab_pricing" hidden>'
			. (empty($account['push_price']) ? '
			<p class="pg-text-2">' . h(lang('This account sends no prices. Switch on Send prices on the Account tab for these to go out.')) . '</p>' : '') . '
			<fieldset class="mb-7">
				<legend class="pg-title-status mb-2">' . h(lang('Channel price')) . '</legend>
				<p class="pg-field-help mb-4">' . h(lang('The site price with VAT, changed by these.')) . '</p>
				<div class="mp-pr-line mb-4">
					<div><label class="pg-field-label" for="pr_percent">' . h(lang('Percent')) . '</label>
						<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="pr_percent" name="pr_percent" placeholder="0" value="'
							. h(mp_settings_pr_figure($own['percent'], true)) . '"' . $percent[0] . '><span class="pg-input-end">%</span></span>' . $percent[1] . '</div>
					<div><label class="pg-field-label" for="pr_fixed">' . h(lang('Fixed amount')) . '</label>
						<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="pr_fixed" name="pr_fixed" placeholder="0" value="'
							. h(mp_settings_pr_figure($own['fixed'], true)) . '"' . $fixed[0] . '><span class="pg-input-end">' . BASE_CURRENCY_SYMBOL . '</span></span>' . $fixed[1] . '</div>
				</div>
				<div class="pg-field-label">' . h(lang('Rounding')) . '</div>
				' . mp_settings_pr_rounding_seg('pr_rounding', $own['rounding']) . '
			</fieldset>
			<fieldset class="mb-7">
				<legend class="pg-title-status mb-2">' . h(lang('Rules by category or brand')) . '</legend>
				<p class="pg-field-help mb-4">' . h(lang('A product takes the most specific rule: its category first, then its brand, then the channel price above.')) . '</p>
				<div class="mp-pr-rules" data-mp-rules>' . $rows . '</div>
				<button type="button" class="pg-button pg-button-quiet pg-button-sm mt-3" data-mp-rule-add>
					<i class="bi bi-plus-lg" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Add a rule')) . '</span></button>
				<template id="mp_pr_rule_template">' . mp_settings_pr_rule_row('', null, $categories, $brands) . '</template>
			</fieldset>
			<fieldset>
				<legend class="pg-title-status mb-4">' . h(lang('Robot')) . '</legend>
				<div class="mp-pr-switch mb-5">
					<input type="checkbox" class="pg-switch" id="pr_try" name="pr_try" value="1" aria-describedby="pr_try_help"'
						. (((int) $own['robot'] !== MP_PRICING_ROBOT_ON) ? ' checked' : '') . '>
					<div><label class="pg-text-2" for="pr_try">' . h(lang('Try first')) . '</label>
						<div class="pg-field-help" id="pr_try_help">' . h(lang('Writes what it would send to the log and sends nothing')) . '</div></div>
				</div>
				<div class="mp-pr-line mb-4">
					<div><label class="pg-field-label" for="pr_step">' . h(lang('Step')) . '</label>'
						. $unit_seg . '
						<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="pr_step" name="pr_step" value="'
							. h(mp_settings_pr_figure($own['step'])) . '"' . $step[0] . '><span class="pg-input-end" data-mp-step-end data-mp-amount="'
							. h(html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8')) . '">' . ($percent_step ? '%' : BASE_CURRENCY_SYMBOL) . '</span></span>' . $step[1] . '</div>
					<div><label class="pg-field-label" for="pr_margin">' . h(lang('Minimum margin')) . '</label>
						<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="pr_margin" name="pr_margin" value="'
							. h(mp_settings_pr_figure($own['min_margin'])) . '"' . $margin[0] . '><span class="pg-input-end">%</span></span>' . $margin[1] . '</div>
				</div>
				<button type="button" class="pg-gather-toggle" aria-expanded="' . ($advanced_open ? 'true' : 'false') . '" aria-controls="mp_pr_advanced" data-mp-fold>'
					. h(lang('Advanced')) . '<span class="bi ' . ($advanced_open ? 'bi-chevron-up' : 'bi-chevron-down') . '" aria-hidden="true"></span></button>
				<div id="mp_pr_advanced" class="mt-3"' . ($advanced_open ? '' : ' hidden') . '>
					<label class="pg-field-label" for="pr_grow">' . h(lang('Grow while winning: at most over the channel price')) . '</label>
					<span class="pg-input mp-pr-narrow"><input type="text" inputmode="decimal" id="pr_grow" name="pr_grow" value="'
						. h(mp_settings_pr_figure($own['grow_cap'])) . '"' . $grow[0] . '><span class="pg-input-end">%</span></span>' . $grow[1] . '
				</div>
			</fieldset>
			</div>';

}

/* ---------------------------------------------------------------------------
   Reads
   --------------------------------------------------------------------------- */

$accounts = mp_accounts();

// A refused Connect or Save does not redirect: the screen is drawn in this
// same request, so its form is drawn again from what was posted and opened.
$mp_refused = '';

if ($_POST && isset($action)) {

	if ($action === 'create') {

		$mp_refused = 'create';

	} elseif (($action === 'update') && $account) {

		$mp_refused = 'update';

	}

}

$selected_id = isset($_GET['account']) ? (int)$_GET['account'] : 0;

// The post goes to the bare screen address, so the refused account comes
// from the form, not from the address.
if ($mp_refused === 'update') {

	$selected_id = $account_id;

}

// A link to an account removed since shows the first one instead.
$selected_id = pg_marketplace_selected_id($selected_id, array_column((array) $accounts, 'id'));

$selected = $selected_id ? mp_account($selected_id) : null;

// Right after Connect, the Connect window opens again on its last step: the
// account was created paused, and where its marketplace brings orders in the
// step offers to switch it on, which starts its orders and its stock and
// price sending. Elsewhere the notice says what to do next.
$mp_connected = ($mp_refused === '') && $selected && !empty($_GET['connected'])
	&& pg_marketplace_offers_switch_on($selected, mp_can($selected['provider'], 'pull_orders'));

$map_counts = array('all' => 0, 'errors' => 0, 'stale' => 0);

$orders = array();

$order_labels = array();

$failed_orders = 0;

$queue_counts = array('waiting' => 0, 'sent' => 0, 'done' => 0, 'failed' => 0);

$failures = array();

if ($selected) {

	// How many products are matched, how many of them a send was refused
	// for, and how many matches belong to products deleted or binned since;
	// the same counts as the shop view of marketplace_products.php.
	$shop_counts = mp_matches_counts($selected_id);

	$map_counts = array(
		'all'    => $shop_counts['matched'],
		'errors' => $shop_counts['errors'],
		'stale'  => mp_matches_stale_count($selected_id)
	);

	$queue_counts = pg_marketplace_queue_counts($selected_id);

	$failed_orders = (int) db_value("SELECT COUNT(*) FROM marketplace_order_map
		WHERE (account_id = '" . e($selected_id) . "') AND (status = 'failed') AND (order_id = 0)");

	$orders = (array) db_items("SELECT marketplace_order_map.*, orders.order_number, orders.total, orders.currency_code,
			orders.billing_first_name, orders.billing_last_name, orders.status AS order_status
		FROM marketplace_order_map
		LEFT JOIN orders ON orders.id = marketplace_order_map.order_id
		WHERE marketplace_order_map.account_id = '" . e($selected_id) . "'
		ORDER BY marketplace_order_map.imported_timestamp DESC
		LIMIT 40");

	// What each package offers for the marketplace's shipping label: the
	// request, or the print of the label kept (mp_label_offer()).
	$order_labels = mp_label_card($selected, $orders);

	$failures = (array) db_items("SELECT marketplace_sync_queue.*, products.name AS product_name
		FROM marketplace_sync_queue
		LEFT JOIN products ON products.id = marketplace_sync_queue.product_id
		WHERE (marketplace_sync_queue.account_id = '" . e($selected_id) . "')
		  AND (marketplace_sync_queue.status = 'failed')
		ORDER BY marketplace_sync_queue.updated_timestamp DESC
		LIMIT 50");

}

$last_run = pg_marketplace_last_run();

$providers = mp_providers();

$app_data = array(
	'accounts'  => array(),
	'providers' => array()
);

foreach ($accounts as $row) {

	$app_data['accounts'][] = array(
		'id'         => (int)$row['id'],
		'provider'   => $row['provider'],
		'name'       => $row['name'],
		'status'     => $row['status'],
		'push_stock' => !empty($row['push_stock']),
		'push_price' => !empty($row['push_price'])
	);

}

foreach ($providers as $key => $meta) {

	$app_data['providers'][$key] = array(
		'name'   => $meta['name'],
		'fields' => array_map(function ($field) { return $field['label']; }, $meta['fields'])
	);

}

/* ---------------------------------------------------------------------------
   The screen
   --------------------------------------------------------------------------- */

// A refused Connect or Save shows its messages inside the dialog or drawer it
// opens again: at the top of the page they would sit under the backdrop. The
// fields it was refused for are marked there too.
$mp_form_errors = $mp_refused ? (string)$liveform->output_errors() : '';
$mp_invalid = $mp_refused ? $liveform->field_error_texts() : array();

echo pg_page_shell(array(
	'title'                => lang('Marketplaces'),
	'extra classes'        => 'mp-screen pg-measure-edit',
	'icon'                 => 'shop',
	'heading'              => lang('Marketplaces'),
	'heading_description'  => lang('Keep the products you sell elsewhere in step with the ones you keep here.'),
)) . '

<style>@layer custom {
/* Same reasoning as the application list: six columns of real content do not
   fit a phone, so the block scrolls sideways rather than stacking every row
   into a paragraph nobody can scan. Type and colours are the tokens of look A:
   the column heads as the head of a report table, the rows at the base size. */
/* The screen reads at the base size of look A (14 px), not the 16 px body. */
.mp-screen main#content { font-size: var(--pg-text-base); }
.mp-scroll { overflow-x: auto; overflow-y: hidden; }
.mp-head, .mp-row { display: grid; grid-template-columns: 2fr 1.4fr 1fr .9fr .9fr 40px;
	gap: 12px; align-items: center; min-width: 760px; }
.mp-grid-orders { grid-template-columns: 1.4fr 1.4fr 1fr .9fr .9fr 40px; }
.mp-grid-claims { grid-template-columns: 1.2fr 1.2fr 2.6fr .9fr 110px; }
.mp-head { padding: 0 14px 8px; font-size: var(--pg-text-meta); font-weight: var(--pg-weight-strong); color: var(--pg-fg-3); }
.mp-row { padding: 11px 14px; border-top: 1px solid var(--pg-border-color-translucent); }
.mp-row b { display: block; }
.mp-row b, .mp-tab b, .mp-fail-name b { font-weight: var(--pg-weight-strong); }
.mp-row code { font-size: var(--pg-text-meta); color: var(--pg-fg-3); }
/* A folded form or a label line under an order or a return takes the whole
   width of the row. */
.mp-span { grid-column: 1 / -1; }
.mp-tab { border: 1px solid var(--pg-border-color-translucent); border-radius: var(--pg-radius-card); padding: 10px 14px;
	text-decoration: none; color: inherit; display: block;
	background: linear-gradient(180deg, var(--pg-surface-1), var(--pg-surface-2)); box-shadow: var(--pg-shadow-card); }
.mp-tab.sel { border-color: var(--pg-accent); }
/* An account name is free text of up to 100 characters, possibly one long
   word: it breaks inside the tile, the account card header and the drawer
   title instead of pushing the page (and the close button of the drawer) sideways. */
.mp-name { min-width: 0; overflow-wrap: anywhere; }
#mp_drawer .drawer-header .btn-close { flex: 0 0 auto; }
.mp-err { font-size: var(--pg-text-meta); color: var(--pg-danger-fg-emphasis); word-break: break-word; }
/* Lines cancelled on the marketplace after the import, across an imported
   order\'s row: still on the order (warning) or taken off it (information). */
.mp-line-note { font-size: var(--pg-text-meta); word-break: break-word; }
.mp-line-note-title { font-weight: var(--pg-weight-strong); }
.mp-line-note-warning { color: var(--pg-warning-fg-emphasis); }
.mp-line-note-info { color: var(--pg-info-fg-emphasis); }
/* Questions and failures are free text, not columns: they sit outside the
   sideways-scrolling block, so they wrap to the width of the card instead;
   a question and its answer keep the line breaks of the buyer. */
.mp-question { padding: 11px 14px; border-top: 1px solid var(--pg-border-color-translucent); }
.mp-pre { white-space: pre-wrap; }
/* The webhook sentence keeps its icon on its first line; the button wraps below. */
.mp-webhook-text { flex: 1 1 12rem; min-width: 0; }
.mp-fail-name { flex: 1 1 150px; min-width: 0; }
/* The Settings drawer\'s Pricing tab: fields side by side that wrap on a
   phone, a rule line\'s category or brand taking the room its Remove leaves. */
.mp-pr-line { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-start; }
.mp-pr-narrow { width: 140px; }
.mp-pr-grow { flex: 1 1 auto; min-width: 0; }
.mp-pr-rule .pg-list-row-head { gap: 8px; }
.mp-pr-rule .mp-pr-line { margin-top: 8px; }
.mp-pr-switch { display: flex; gap: 10px; align-items: flex-start; }
.mp-fail .mp-err { flex: 1 1 100%; }
@media (min-width: 768px) { .mp-fail .mp-err { flex: 1 1 0; min-width: 0; } }
}</style>

<main id="content" class="container-fluid">
	' . pg_screen_toolbar(array(
		'primary' => '<button type="button" class="pg-button pg-button-fill" data-bs-toggle="dialog" data-bs-target="#mp_new">'
			. '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('Connect a Marketplace') . '</button>',
		'grow'    => $accounts
			? '<span class="pg-text-2"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>'
				. ($last_run
					? lang(array('string' => 'Last run {var:1}', 'vars' => array(mp_settings_ago($last_run))))
					: lang('The scheduled job has not run yet.')) . '</span>'
			: '',
	)) . '
	<div class="row"><div class="col-12">
		' . ($mp_refused ? '' : $liveform->output_errors()) . $liveform->output_notices() . $liveform->get_warnings() . '
	</div></div>
';

// Rendered, so cleared. get_warnings() and output_notices() only read the
// session - nothing empties it - so a warning shown once would be shown on
// every visit to this screen from then on.
$liveform->remove_form();

if (!$accounts) {

	echo '
	<div class="card">
		<div class="card-body text-center py-12">
			<i class="bi bi-shop" style="font-size:2.125rem;opacity:.35"></i>
			<p class="mt-5 mb-1 fw-medium">' . lang('No marketplace is connected yet.') . '</p>
			<p class="pg-text-2 mb-0 mx-auto" style="max-width:520px">'
				. lang('Connect a marketplace account and match your products to the codes it knows them by. Stock and price changes here are then sent over there on a schedule.') . '</p>
		</div>
	</div>';

} else {

	echo '
	<div class="row g-5 mb-5">';

	foreach ($accounts as $row) {

		$is_selected = ((int)$row['id'] === $selected_id);

		$state = ($row['status'] === 'active')
			? '<span class="pg-pill pg-tone-teal">' . lang('Active') . '</span>'
			: '<span class="pg-pill pg-tone-gray">' . lang('Paused') . '</span>';

		echo '
		<div class="col-12 md:col-6 xl:col-4">
			<a class="mp-tab' . ($is_selected ? ' sel" aria-current="page' : '') . '" href="marketplace_settings.php?account=' . (int)$row['id'] . '">
				<div class="d-flex align-items-center gap-3">
					<i class="bi bi-shop"></i>
					<b class="mp-name">' . h($row['name']) . '</b>
					<span class="ms-auto">' . $state . '</span>
				</div>
				<span class="pg-text-2">' . h(mp_provider_name($row['provider']))
					. ($row['last_error'] !== ''
						? ' &middot; <span class="fg-danger">' . h(mb_substr($row['last_error'], 0, 60)) . '</span>'
						: ($row['last_success']
							? ' &middot; ' . lang(array('string' => 'worked {var:1}', 'vars' => array(mp_settings_ago((int)$row['last_success']))))
							: ' &middot; ' . lang('not tried yet'))) . '</span>
			</a>
		</div>';

	}

	echo '
	</div>';

}

if ($selected) {

	// Articles are filed under the marketplace's categories on the listings
	// view of marketplace_products.php, where the connector reads them.
	$can_listings = mp_can($selected['provider'], 'category_tree');

	// Orders come in only from a marketplace whose connector reads them, and
	// are accepted only by one that can accept them. The job skips the rest
	// without a word, so their switches and the orders card are not drawn: a
	// switch shown on would promise orders that never come, while the stock
	// they sell there is still sold here.
	$can_orders = mp_can($selected['provider'], 'pull_orders');

	$can_approve = $can_orders && mp_can($selected['provider'], 'approve_lines');

	// The invoice link form needs the column its success is written to; a site
	// whose files are newer than its database draws no form.
	$can_invoice = $can_orders && mp_can($selected['provider'], 'send_invoice_link') && mp_invoice_sent_ready();

	// The "Mark invoiced" form, for a connector that can set a package's status
	// to Invoiced (mp_invoiced_offer() picks the rows).
	$can_mark_invoiced = $can_orders && mp_can($selected['provider'], 'mark_invoiced');

	// The returns card, for a connector that reads returns; its approve
	// button only where the connector can approve them.
	$can_claims = mp_can($selected['provider'], 'claims');

	$can_approve_claims = $can_claims && mp_can($selected['provider'], 'approve_claim');

	$can_reject_claims = $can_claims && mp_can($selected['provider'], 'reject_claim');

	// The questions card, for a connector that reads questions; its answer
	// forms only where the connector can answer them.
	$can_questions = mp_can($selected['provider'], 'questions');

	$can_answer_questions = $can_questions && mp_can($selected['provider'], 'answer_question');

	// A marketplace whose connector lists the store's products there gets the
	// bulk matching screen (marketplace_products.php).
	$can_read_products = mp_can($selected['provider'], 'remote_products');

	$provider_fields = isset($providers[$selected['provider']]['fields'])
		? $providers[$selected['provider']]['fields']
		: array();

	/* ------------------------------------------------------------ account */

	// The selected account is what the operator reads: its name, its counts
	// and its state, with the two account actions. It sits in the sticky
	// status column, written after the form column so that on a narrow screen
	// the work cards come first; the account tiles above stay full width as
	// the switcher between accounts.
	$mp_status = '
		<div class="card mb-5" id="mp-account">
			<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
				<h2 class="pg-title-status mp-name mb-0">' . h($selected['name']) . '</h2>'
				. (pg_marketplace_test_environment($selected['credentials'])
					? ' <span class="pg-pill pg-tone-gray">' . lang('Test environment') . '</span>' : '') . '
				<div class="pg-text-2 w-100">' . h(mp_provider_name($selected['provider'])) . '</div>
			</div>
			<div class="card-body pt-0">
				<dl class="pg-kv">
					<dt>' . h(lang('Matched products')) . '</dt>
					<dd class="pg-tabular">' . pg_format_number($map_counts['all'], 0) . '</dd>
					<dt>' . h(lang('Waiting')) . '</dt>
					<dd class="pg-tabular">' . pg_format_number($queue_counts['waiting'], 0) . '</dd>
					<dt>' . h(lang('With the marketplace')) . '</dt>
					<dd class="pg-tabular">' . pg_format_number($queue_counts['sent'], 0) . '</dd>
					<dt>' . h(lang('Failed')) . '</dt>
					<dd class="pg-tabular' . ($queue_counts['failed'] ? ' fg-danger' : '') . '">' . pg_format_number($queue_counts['failed'], 0) . '</dd>
				</dl>';

	if ($selected['status'] !== 'active') {

		$mp_status .= '
				<div class="alert theme-warning mt-5 mb-0">
					<i class="bi bi-pause-circle me-1"></i>'
					. lang('This marketplace is off: nothing is sent, changes made meanwhile are not queued, and no orders come in.') . '
					<div class="mt-3"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#mp_drawer" data-mp-focus="edit_status">'
						. h(lang('Switch it on')) . '</button></div>
				</div>';

	}

	// Prices sent without tax until now go out with the shop's own rate.
	$tax_note = mp_pricing_tax_notes()[(int) $selected['id']] ?? null;

	if ($tax_note !== null) {

		$mp_status .= '
				<div class="alert theme-info mt-5 mb-0" id="mp-tax-note">
					<i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h($tax_note['text'])
					. (($tax_note['marked'] > 0) ? ' <a href="marketplace_settings.php?account=' . (int) $selected['id'] . '&amp;settings=pricing">' . h(lang('Pricing')) . '</a>' : '')
					. (($tax_note['own'] > 0) ? ' <a href="marketplace_products.php?account=' . (int) $selected['id'] . '&amp;mode=repricing">' . h(lang('Repricing')) . '</a>' : '') . '
				</div>';

	}

	if ($selected['last_error'] !== '') {

		$mp_status .= '
				<div class="alert theme-danger mt-5 mb-0 mp-name">
					<i class="bi bi-exclamation-triangle me-1"></i>' . h($selected['last_error']) . '
				</div>';

	}

	$mp_status .= '
				<div class="d-grid gap-3 mt-5">
					<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#mp_drawer">
						<i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Settings')) . '</span></button>
					<form method="post" action="marketplace_settings.php" class="d-grid">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="test">
						<input type="hidden" name="account_id" value="' . $selected_id . '">
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm">
							<i class="bi bi-plug" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Test connection')) . '</span></button>
					</form>
				</div>
			</div>
		</div>';

	echo '
	<div class="row g-5">
		<div class="col-12 lg:col-8 2xl:col-9 order-1">';

	/* ------------------------------------------------------------ mapping */

	// Which products are sent, and under which codes, is looked after on
	// marketplace_products.php: the shop's products with their pictures, and
	// the marketplace's catalogue where the connector reads it. This card
	// says how many and leads there.
	// The links to Marketplace Products are quiet buttons from 576 px and the
	// "More actions" menu under it, so on a phone the header keeps one row:
	// the title, Send all now and the menu.
	$map_links = pg_marketplace_map_links($selected_id, $can_read_products, $can_listings, mp_pricing_ready());

	$map_buttons = '';

	$map_menu = '';

	foreach ($map_links as $map_link) {

		$map_buttons .= '
					<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($map_link['href']) . '">
						<i class="bi ' . $map_link['icon'] . '" aria-hidden="true"></i><span class="pg-btn-label">' . h($map_link['label']) . '</span></a>';

		$map_menu .= '
						<li><a class="menu-item" href="' . h($map_link['href']) . '"><i class="bi ' . $map_link['icon'] . ' me-3" aria-hidden="true"></i>' . h($map_link['label']) . '</a></li>';

	}

	echo '
	<div class="card mb-5" id="mp-map">
		<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
			<h2 class="pg-title-section mb-0">' . h(lang('Matched products')) . '</h2>
			<div class="ms-auto d-flex flex-wrap justify-content-end align-items-center gap-3">
				<form method="post" action="marketplace_settings.php" class="d-inline">
					' . get_token_field() . '
					<input type="hidden" name="mp_action" value="push_all">
					<input type="hidden" name="account_id" value="' . $selected_id . '">
					<button type="submit" class="pg-button pg-button-quiet pg-button-sm"' . ($map_counts['all'] ? '' : ' disabled') . '>
						<i class="bi bi-arrow-repeat" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Send all now')) . '</span></button>
				</form>
				<div class="d-none sm:d-contents">' . $map_buttons . '
				</div>
				<span class="pg-menu-wrap sm:d-none"><button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="menu" aria-expanded="false" aria-label="' . h(lang('More actions')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
					<ul class="menu pg-menu-end">' . $map_menu . '
					</ul>
				</span>
			</div>
		</div>
		<div class="card-body">'
			. ($map_counts['all']
				? h(lang(array('string' => '{var:1} products are matched and sent to {var:2}.',
					'vars' => array(pg_format_number($map_counts['all'], 0), mp_provider_name($selected['provider'])))))
					. ($map_counts['errors']
						? ' <a class="fg-danger" href="marketplace_products.php?account=' . $selected_id . '&amp;mode=shop&amp;view=errors">'
							. h(lang(array('string' => '{var:1} of them were not sent.', 'vars' => array(pg_format_number($map_counts['errors'], 0))))) . '</a>'
						: '')
				: h(lang('No product is matched yet. Nothing is sent until at least one is.')))
			. ($map_counts['stale'] ? '
			<form method="post" action="marketplace_settings.php" class="d-flex flex-wrap align-items-center gap-3 mt-3 disable_shortcut">
				' . get_token_field() . '
				<input type="hidden" name="mp_action" value="clear_stale_matches">
				<input type="hidden" name="account_id" value="' . $selected_id . '">
				<span class="fg-warning">' . h(lang(array('string' => '{var:1} match(es) belong to products deleted since or in the Recycle Bin. They hold their codes, and no list shows them.',
					'vars' => array(pg_format_number($map_counts['stale'], 0))))) . '</span>
				<button type="submit" id="mp_clear_stale" class="pg-button pg-button-danger pg-button-sm" data-confirm-content="' . h(lang(array('string' => 'Remove {var:1} stale match(es) of {var:2}? Their codes are freed; a product restored from the Recycle Bin afterwards comes back unmatched.',
					'vars' => array(pg_format_number($map_counts['stale'], 0), $selected['name'])))) . '"><i class="bi bi-trash"></i>' . h(lang('Remove them')) . '</button>
			</form>' : '') . '
		</div>
	</div>';

	/* ------------------------------------------------------------ webhook */

	// The marketplace's webhook, for a connector that registers one. It sits at
	// the top of the orders card. While one is registered and import is off,
	// the card is not drawn but the webhook keeps delivering (and being
	// refused), so it is drawn on its own, where it can still be removed. The
	// key is never printed.
	$webhook_block = '';

	$webhook_id = isset($selected['credentials']['webhook_id']) ? (string)$selected['credentials']['webhook_id'] : '';

	if ($can_orders && mp_can($selected['provider'], 'register_webhook')
		&& (($webhook_id !== '') || !empty($selected['pull_orders']))) {

		$provider_name = mp_provider_name($selected['provider']);

		if ($webhook_id !== '') {

			$webhook_text = h(lang(array(
				'string' => '{var:1} sends new orders to this site as they happen.',
				'vars'   => array($provider_name)
			)));

			if ($selected['status'] !== 'active' || empty($selected['pull_orders'])) {

				$webhook_text .= '<div class="fg-danger mt-1">' . h(lang(array(
					'string' => 'While this account is paused or does not bring orders in, the orders {var:1} sends are refused, and after repeated refusals {var:1} switches the webhook off. Remove the webhook if this lasts.',
					'vars'   => array($provider_name)
				))) . '</div>';

			}

			$webhook_action = 'webhook_remove';

			$webhook_onsubmit = '';

			$webhook_button = '<button type="submit" class="pg-button pg-button-danger pg-button-sm"
						onclick="return confirm(' . h(json_encode(lang('Remove the webhook?'))) . ')">
						<i class="bi bi-x-lg"></i>' . lang('Remove webhook') . '</button>';

		} else {

			$webhook_text = h(lang(array(
				'string' => 'Orders are read every five minutes. Register a webhook so {var:1} sends them as they happen.',
				'vars'   => array($provider_name)
			)));

			$webhook_action = 'webhook_register';

			// Registering waits on the marketplace, longer than the panel's
			// three-second guard against a second submit, so the button stays
			// disabled until the answer reloads the screen. Its label stays as
			// it is; it has no name, so nothing is dropped from the request.
			$webhook_onsubmit = ' onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;"';

			$webhook_button = '<button type="submit" class="pg-button pg-button-quiet pg-button-sm">
						<i class="bi bi-broadcast"></i>' . lang('Register webhook') . '</button>';

		}

		$webhook_block = '
			<div class="d-flex align-items-center flex-wrap gap-3 px-3 pb-5 mb-5 border-bottom" id="mp-webhook">
				<i class="bi bi-broadcast align-self-start"></i>
				<div class="mp-webhook-text">' . $webhook_text . '</div>
				<form method="post" action="marketplace_settings.php" class="d-inline"' . $webhook_onsubmit . '>
					' . get_token_field() . '
					<input type="hidden" name="mp_action" value="' . $webhook_action . '">
					<input type="hidden" name="account_id" value="' . $selected_id . '">
					' . $webhook_button . '
				</form>
			</div>';

	}

	/* ------------------------------------------------------------- orders */

	if ($webhook_block !== '' && empty($selected['pull_orders'])) {

		echo '
	<div class="card mb-5">
		<div class="card-body px-3 pt-5 pb-0">' . $webhook_block . '
		</div>
	</div>';

	}

	if ($can_orders && !empty($selected['pull_orders'])) {

		echo '
	<div class="card mb-5" id="mp-orders">
		<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
			<h2 class="pg-title-section mb-0">' . lang('Imported orders') . '</h2>
			<span class="pg-text-meta ms-auto">'
				. ((int)$selected['last_order_pull']
					? h(lang(array('string' => 'Orders read up to {var:1}',
						'vars' => array(mp_settings_ago((int)$selected['last_order_pull'])))))
					: lang('Never pulled')) . '</span>'
			. ($failed_orders ? '
			<form method="post" action="marketplace_settings.php" class="d-inline">
				' . get_token_field() . '
				<input type="hidden" name="mp_action" value="retry_orders">
				<input type="hidden" name="account_id" value="' . $selected_id . '">
				<button type="submit" class="pg-button pg-button-quiet pg-button-sm"
					title="' . h(lang('Match the products first. The next run reads the failed orders again.')) . '">
					<i class="bi bi-arrow-clockwise"></i>' . lang('Try again') . '</button>
			</form>' : '') . '
		</div>
		<div class="card-body px-3 py-5">' . $webhook_block;

		if (!$orders) {

			echo '
			<p class="pg-text-2 text-center my-7 mb-0">'
			. (($selected['status'] === 'active')
				? lang('No order has come in from this marketplace yet.')
				: lang('Orders come in once this marketplace is switched on in Settings.')) . '</p>';

		} else {

			echo '
			<div class="mp-scroll">
			<div class="mp-head mp-grid-orders">
				<span>' . lang('Order') . '</span><span>' . lang('Customer') . '</span>
				<span>' . lang('Total') . '</span><span>' . lang('Status') . '</span>
				<span>' . lang('Imported') . '</span><span></span>
			</div>';

			$order_invoices = mp_invoice_push_invoices(array_column($orders, 'order_id'));

			$push_on = mp_invoice_push_switch_on();

			foreach ($orders as $row) {

				$name = trim((string)$row['billing_first_name'] . ' ' . (string)$row['billing_last_name']);

				$invoice = isset($order_invoices[(int)$row['order_id']]) ? $order_invoices[(int)$row['order_id']] : null;

				$stage = mp_order_stage($selected, $row);

				// The lines the marketplace cancelled after the import, in
				// the order screen's words: one line across the row for each
				// note, its explanation on hover.
				$line_notes = '';
				foreach (mp_line_cancel_notes(isset($row['lines_json']) ? (string)$row['lines_json'] : '',
					(string)$row['currency_code']) as $note) {
					$line_notes .= '
				<div class="mp-span mp-line-note mp-line-note-' . $note['tone'] . '" title="' . h($note['text']) . '">
					<i class="bi ' . $note['icon'] . ' me-1" aria-hidden="true"></i><span class="mp-line-note-title">'
					. h($note['title']) . '</span>: ' . h(implode('; ', $note['lines'])) . '
				</div>';
				}

				echo '
			<div class="mp-row mp-grid-orders">
				<span>
					<b>' . h((string)$row['remote_order_id']) . '</b>
					<code>' . h((string)$row['remote_package_id']) . '</code>
				</span>
				<span>' . (($name !== '') ? h($name) : '&mdash;') . '</span>
				<span>' . (($row['order_id'] && $row['total'] !== null)
					? mp_settings_order_total($row) : '&mdash;') . '</span>
				<span>' . (($row['status'] === 'imported')
						? '<span class="pg-pill pg-tone-teal">' . h((string)$row['remote_status']) . '</span>'
						: '<span class="pg-pill pg-tone-rose">' . h(lang('Failed')) . '</span>')
					. (!empty($row['approved'])
						? ' <span class="pg-pill pg-tone-teal">' . lang('Accepted') . '</span>' : '')
					. (!empty($row['invoice_sent'])
						? ' <span class="pg-pill pg-tone-teal" title="' . h(mp_settings_ago((int)$row['invoice_sent'])) . '">'
							. lang('Invoice sent') . '</span>' : '')
					. (mp_invoice_push_pending($push_on, $row, $invoice, $can_invoice, $stage)
						? ' <span class="pg-pill pg-tone-rose" title="' . h(lang('The invoice was issued but its link has not reached the marketplace. The reason is in the activity log; send it again with Send invoice link.')) . '">'
							. lang('Invoice link not sent') . '</span>' : '') . '
					' . ($row['last_error'] !== ''
						? '<div class="mp-err">' . h(mb_substr((string)$row['last_error'], 0, 120)) . '</div>' : '')
					. '</span>
				<span class="pg-text-meta">' . h(mp_settings_ago((int)$row['imported_timestamp'])) . '</span>
				<span>' . ($row['order_id']
					? '<a class="btn btn-sm btn-link p-0" href="view_order.php?id=' . (int)$row['order_id'] . '" title="'
						. lang('View Order') . '"><i class="bi bi-box-arrow-up-right"></i></a>'
					: '') . '</span>'
				. (($can_invoice && ($row['status'] === 'imported') && $row['order_id'] && empty($row['invoice_sent'])
					&& ($stage !== 'cancelled'))
					? mp_settings_invoice_form($selected_id, $row, $invoice) : '')
				. (($can_mark_invoiced && mp_invoiced_offer($row, $stage))
					? mp_settings_invoiced_form($selected_id, $row, $invoice) : '')
				. (isset($order_labels[(int)$row['order_id']])
					? mp_settings_label_line($selected_id, $row, $order_labels[(int)$row['order_id']], mp_provider_name($selected['provider'])) : '')
				. $line_notes . '
			</div>';

			}

			echo '
			</div>';

		}

		echo '
		</div>
	</div>';

	}

	/* ------------------------------------------------------------ returns */

	// The buyers' returns, read on a button and kept in the session (see the
	// claims_read action). A return with units waiting for the seller can be
	// approved after a confirm, or rejected with one of the marketplace's
	// reasons and the documents that show it (claim_reject).
	if ($can_claims) {

		$claims_read = mp_settings_marketplace_read($selected_id, 'claims');

		$claim_reasons = mp_settings_marketplace_read($selected_id, 'claim_reasons')['claim_reasons'];

		echo '
	<div class="card mb-5" id="mp-claims">
		<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
			<h2 class="pg-title-section mb-0">' . h(lang(array(
				'string' => 'Returns from {var:1}',
				'vars'   => array(mp_provider_name($selected['provider']))
			))) . '</h2>
			<span class="pg-text-meta ms-auto">'
				. ($claims_read['read']
					? h(lang(array('string' => 'Read {var:1}', 'vars' => array(mp_settings_ago($claims_read['read'])))))
					: lang('Not read yet')) . '</span>
			<form method="post" action="marketplace_settings.php" class="d-inline"
				onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
				' . get_token_field() . '
				<input type="hidden" name="mp_action" value="claims_read">
				<input type="hidden" name="account_id" value="' . $selected_id . '">
				<button type="submit" class="pg-button pg-button-quiet pg-button-sm">
					<i class="bi bi-arrow-clockwise"></i>' . lang('Read returns') . '</button>
			</form>
		</div>
		<div class="card-body px-3 py-5">';

		if (!$claims_read['read']) {

			echo '
			<p class="pg-text-2 text-center my-7 mb-0">'
			. lang('Returns are read from the marketplace when you ask: the last two weeks, every status.') . '</p>';

		} elseif (!$claims_read['claims']) {

			echo '
			<p class="pg-text-2 text-center my-7 mb-0">'
			. lang('No return in the last two weeks.') . '</p>';

		} else {

			echo '
			<div class="mp-scroll">
			<div class="mp-head mp-grid-claims">
				<span>' . lang('Order') . '</span><span>' . lang('Customer') . '</span>
				<span>' . lang('Products') . '</span><span>' . lang('Date') . '</span><span></span>
			</div>';

			foreach ($claims_read['claims'] as $claim) {

				$waiting = mp_claim_waiting($claim);

				$units = '';

				foreach ($claim['units'] as $unit) {

					$units .= '
					<div class="pg-text-2">' . h((string)$unit['product'])
						. (((string)$unit['barcode'] !== '') ? ' <code>' . h((string)$unit['barcode']) . '</code>' : '')
						. ' ' . mp_settings_claim_status((string)$unit['status'])
						. (((string)$unit['reason'] !== '') ? '<div class="pg-text-meta">' . h((string)$unit['reason'])
							. (((string)$unit['note'] !== '') ? ' &mdash; &ldquo;' . h((string)$unit['note']) . '&rdquo;' : '')
							. '</div>' : '') . '
					</div>';

				}

				echo '
			<div class="mp-row mp-grid-claims">
				<span>
					<b>' . h((string)$claim['order_number']) . '</b>
					' . (((string)$claim['carrier'] !== '')
						? '<div class="pg-text-2">' . h((string)$claim['carrier'])
							. (((string)$claim['tracking'] !== '') ? ' <code>' . h((string)$claim['tracking']) . '</code>' : '') . '</div>'
						: '') . '
				</span>
				<span>' . (((string)$claim['customer'] !== '') ? h((string)$claim['customer']) : '&mdash;') . '</span>
				<span>' . $units . '
				</span>
				<span class="pg-text-meta">' . ($claim['claimed'] ? h(mp_settings_ago((int)$claim['claimed'])) : '&mdash;') . '</span>
				<span>';

				if (!empty($claim['approved'])) {

					echo '<span class="pg-pill pg-tone-teal" title="' . h(mp_settings_ago((int)$claim['approved'])) . '">'
						. lang('Approval sent') . '</span>';

				} elseif (!empty($claim['rejected'])) {

					echo '<span class="pg-pill pg-tone-gray" title="' . h(mp_settings_ago((int)$claim['rejected'])) . '">'
						. lang('Rejection sent') . '</span>';

				} elseif ($waiting && $can_approve_claims) {

					echo '
					<form method="post" action="marketplace_settings.php" class="d-inline"
						onsubmit="if (!confirm(' . h(json_encode(lang(array(
							'string' => 'Approve the return of order {var:1}? The buyer is refunded for {var:2} units, and this cannot be undone from here.',
							'vars'   => array((string)$claim['order_number'], count($waiting))
						)))) . ')) return false; this.querySelector(\'button[type=submit]\').disabled = true;">
						' . get_token_field() . '
						<input type="hidden" name="mp_action" value="claim_approve">
						<input type="hidden" name="account_id" value="' . $selected_id . '">
						<input type="hidden" name="claim_id" value="' . h((string)$claim['claim_id']) . '">
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . lang('Approve') . '</button>
					</form>';

				}

				echo '</span>';

				if ($waiting && $can_reject_claims && empty($claim['approved']) && empty($claim['rejected'])) {

					echo mp_settings_claim_reject_form($selected_id, $claim, $claim_reasons);

				}

				echo '
			</div>';

			}

			echo '
			</div>';

			if ($claims_read['more']) {

				echo '
			<p class="pg-text-2 mt-5 mb-0 px-3">'
				. lang('Only the first 200 returns are shown. The rest are in your seller panel.') . '</p>';

			}

		}

		echo '
		</div>
	</div>';

	}

	/* ---------------------------------------------------------- questions */

	// The buyers' questions, read on a button and kept in the session (see
	// the questions_read action). A waiting question has its answer form.
	if ($can_questions) {

		$questions_read = mp_settings_marketplace_read($selected_id, 'questions');

		echo '
	<div class="card mb-5" id="mp-questions">
		<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
			<h2 class="pg-title-section mb-0">' . h(lang(array(
				'string' => 'Questions from {var:1}',
				'vars'   => array(mp_provider_name($selected['provider']))
			))) . '</h2>
			<span class="pg-text-meta ms-auto">'
				. ($questions_read['read']
					? h(lang(array('string' => 'Read {var:1}', 'vars' => array(mp_settings_ago($questions_read['read'])))))
					: lang('Not read yet')) . '</span>
			<form method="post" action="marketplace_settings.php" class="d-inline"
				onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
				' . get_token_field() . '
				<input type="hidden" name="mp_action" value="questions_read">
				<input type="hidden" name="account_id" value="' . $selected_id . '">
				<button type="submit" class="pg-button pg-button-quiet pg-button-sm">
					<i class="bi bi-arrow-clockwise"></i>' . lang('Read questions') . '</button>
			</form>
		</div>
		<div class="card-body px-3 py-5">';

		if (!$questions_read['read']) {

			echo '
			<p class="pg-text-2 text-center my-7 mb-0">'
			. lang('Questions are read from the marketplace when you ask: the last two weeks, every status.') . '</p>';

		} elseif (!$questions_read['questions']) {

			echo '
			<p class="pg-text-2 text-center my-7 mb-0">'
			. lang('No question in the last two weeks.') . '</p>';

		} else {

			foreach ($questions_read['questions'] as $question) {

				$question_id = h((string)$question['id']);

				echo '
			<div class="mp-question">
				<div class="d-flex flex-wrap gap-3 align-items-center pg-text-2">
					' . (((string)$question['product_url'] !== '')
						? '<a href="' . h((string)$question['product_url']) . '" target="_blank" rel="noopener noreferrer">'
							. h((string)$question['product']) . '</a>'
						: h((string)$question['product'])) . '
					' . mp_settings_question_status($question) . '
					<span class="pg-text-meta ms-auto">'
						. (((string)$question['user'] !== '') ? h((string)$question['user']) . ' &middot; ' : '')
						. ($question['asked'] ? h(mp_settings_ago((int)$question['asked'])) : '') . '</span>
				</div>
				<div class="my-1 mp-pre">' . h((string)$question['text']) . '</div>'
				. (((string)$question['answer'] !== '')
					? '
				<div class="pg-text-2 border-start ps-3 mp-pre">' . h((string)$question['answer']) . '</div>'
					: '')
				. (((string)$question['reason'] !== '')
					? '
				<div class="mp-err">' . h((string)$question['reason']) . '</div>'
					: '');

				if (!empty($question['waiting']) && empty($question['sent']) && $can_answer_questions) {

					echo '
				<form method="post" action="marketplace_settings.php" class="mt-3"
					onsubmit="this.querySelector(\'button[type=submit]\').disabled = true;">
					' . get_token_field() . '
					<input type="hidden" name="mp_action" value="question_answer">
					<input type="hidden" name="account_id" value="' . $selected_id . '">
					<input type="hidden" name="question_id" value="' . $question_id . '">
					<label class="visually-hidden" for="mp_answer_' . $question_id . '">' . lang('Answer') . '</label>
					<textarea class="form-control form-control-sm" id="mp_answer_' . $question_id . '" name="answer"
						rows="2" minlength="10" maxlength="2000" required></textarea>
					<div class="d-flex align-items-center gap-3 mt-1">
						<span class="form-text m-0">' . lang('10 to 2000 characters. The marketplace reviews the answer before the buyer sees it.') . '</span>
						<button type="submit" class="pg-button pg-button-quiet pg-button-sm ms-auto">' . (lang(array('string' => 'Answer (button)', 'if_known' => true)) ?? lang('Answer')) . '</button>
					</div>
				</form>';

				}

				echo '
			</div>';

			}

			if ($questions_read['more']) {

				echo '
			<p class="pg-text-2 mt-5 mb-0 px-3">'
				. lang('Only the newest 200 questions are shown. The rest are in your seller panel.') . '</p>';

			}

		}

		echo '
		</div>
	</div>';

	}

	/* -------------------------------------------------------------- queue */

	echo '
	<div class="card mb-5" id="mp-queue">
		<div class="card-header bg-reset border-0 d-flex align-items-center flex-wrap gap-3">
			<h2 class="pg-title-section mb-0">' . lang('What did not go through') . '</h2>
			<div class="ms-auto d-flex flex-wrap justify-content-end gap-3">';

	if ($failures) {

		echo '
				<form method="post" action="marketplace_settings.php" class="d-inline">
					' . get_token_field() . '
					<input type="hidden" name="mp_action" value="retry">
					<input type="hidden" name="account_id" value="' . $selected_id . '">
					<button type="submit" class="pg-button pg-button-quiet pg-button-sm">
						<i class="bi bi-arrow-clockwise"></i>' . lang('Try again') . '</button>
				</form>
				<form method="post" action="marketplace_settings.php" class="d-inline disable_shortcut">
					' . get_token_field() . '
					<input type="hidden" name="mp_action" value="clear_queue">
					<input type="hidden" name="account_id" value="' . $selected_id . '">
					<button type="submit" id="mp_clear_failed" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h(lang(array('string' => 'Delete the failed updates of {var:1}? The stock and price changes in them are not sent again.', 'vars' => $selected['name']))) . '">
						<i class="bi bi-trash"></i>' . lang('Clear') . '</button>
				</form>';

	}

	echo '
			</div>
		</div>
		<div class="card-body py-5">';

	if (!$failures) {

		echo '
			<p class="pg-text-2 text-center my-5 mb-0">'
			. lang('Nothing has failed. Sent items disappear from here once the marketplace confirms them.') . '</p>';

	} else {

		foreach ($failures as $row) {

			echo '
			<div class="mp-fail d-flex flex-wrap gap-5 py-3 border-top align-items-start">
				<div class="mp-fail-name"><b>' . h((string)$row['product_name']) . '</b>'
					. (((string)$row['operation'] === 'listing_update')
						? '<div class="pg-text-2">' . lang('Listing changes') . '</div>' : '') . '</div>
				<div class="mp-err">' . h((string)$row['last_error']) . '</div>
				<div class="pg-text-meta text-nowrap">' . h(mp_settings_ago((int)$row['updated_timestamp'])) . '</div>
			</div>';

		}

	}

	echo '
		</div>
	</div>
		</div>
		<div class="col-12 lg:col-4 2xl:col-3 order-2">
			<div class="position-sticky" style="top:3.3rem;">' . $mp_status . '
			</div>
		</div>
	</div>';

}

/* ------------------------------------------------------------------ modals */

$new_provider = key($providers);

if (($mp_refused === 'create') && isset($_POST['provider']) && is_string($_POST['provider'])
	&& isset($providers[trim($_POST['provider'])])) {

	$new_provider = trim($_POST['provider']);

}

$new_name = (($mp_refused === 'create') && isset($_POST['name'])) ? trim((string)$_POST['name']) : '';

$new_push_price = ($mp_refused === 'create') ? !empty($_POST['push_price']) : true;

$provider_options = '';

foreach ($providers as $key => $meta) {

	if (!empty($meta['managed'])) {

		continue;

	}

	$provider_options .= '<option value="' . h($key) . '"' . (($key === $new_provider) ? ' selected' : '') . '>' . h($meta['name']) . '</option>';

}

// Every marketplace's fields are drawn, one block each; the script below shows
// the chosen one's. The others are disabled as well as hidden so that only the
// chosen marketplace's credentials are posted, and so that their required
// boxes do not stop the form.
$new_fields = '';

foreach ($providers as $key => $meta) {

	if (!empty($meta['managed'])) {

		continue;

	}

	$is_chosen = ($key === $new_provider);

	$new_fields .= '
				<div data-mp-fields="' . h($key) . '"' . ($is_chosen ? '' : ' class="d-none"') . '>'
		. mp_settings_provider_help($key, isset($meta['help']) ? (string)$meta['help'] : '', 'new_' . $key . '_help');

	foreach ((isset($meta['fields']) ? $meta['fields'] : array()) as $field => $field_meta) {

		if (mp_provider_field_is_remote($field_meta)) {

			continue;

		}

		$posted = ($is_chosen && ($mp_refused === 'create') && isset($_POST[$field]) && is_scalar($_POST[$field]))
			? trim((string)$_POST[$field]) : '';

		$new_fields .= mp_settings_credential_field('new_' . $key, $field, $field_meta, $posted, false, !$is_chosen,
			$is_chosen && ($mp_refused === 'create') && isset($mp_invalid[$field]));

	}

	$new_fields .= '
				</div>';

}

echo '
<dialog class="dialog" id="mp_new" aria-labelledby="' . ($mp_connected ? 'mp_new_done_title' : 'mp_new_title') . '">'
	. ($mp_connected ? '
		<div class="d-contents" data-mp-done>
			<div class="dialog-header">
				<h5 class="dialog-title mp-name" id="mp_new_done_title"><i class="bi bi-check-circle me-3"></i>' . h(lang(array(
					'string' => '{var:1} is connected',
					'vars'   => array($selected['name'])
				))) . '</h5>
				<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
			</div>
			<div class="dialog-body">
				<p class="mb-0">' . h(lang('While it is off, nothing is sent to it and no orders come in from it.')) . '</p>
			</div>
			<div class="dialog-footer">
				<button type="button" class="pg-button pg-button-ghost" data-bs-dismiss="dialog">' . h(lang('Later')) . '</button>
				<button type="button" class="pg-button pg-button-fill" data-mp-switch-on>' . h(lang('Switch this marketplace on')) . '</button>
			</div>
		</div>' : '') . '
		<form method="post" action="marketplace_settings.php" autocomplete="off" class="' . ($mp_connected ? 'd-none' : 'd-contents') . ' disable_shortcut" data-mp-connect>
			' . get_token_field() . '
			<input type="hidden" name="mp_action" value="create">
			<div class="dialog-header">
				<h5 class="dialog-title" id="mp_new_title"><i class="bi bi-shop me-3"></i>' . lang('Connect a Marketplace') . '</h5>
				<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
			</div>
			<div class="dialog-body">
				' . (($mp_refused === 'create') ? $mp_form_errors : '') . '
				<div class="form-field mb-5">
					<label class="form-label" for="new_provider">' . lang('Marketplace') . '</label>
					<select class="form-control' . ((($mp_refused === 'create') && isset($mp_invalid['provider'])) ? ' is-invalid" aria-invalid="true' : '') . '" id="new_provider" name="provider">' . $provider_options . '</select>
				</div>
				<div class="form-field mb-5">
					<label class="form-label" for="new_name">' . lang('Name') . '</label>
					<input type="text" class="form-control' . ((($mp_refused === 'create') && isset($mp_invalid['name'])) ? ' is-invalid" aria-invalid="true' : '') . '" id="new_name" name="name" value="' . h($new_name) . '" required maxlength="100"
						placeholder="' . lang('The name you will recognise this store by') . '">
				</div>
				' . $new_fields . '
				<div class="form-field">
					<div class="switch"><input class="" type="checkbox" role="switch" id="new_push_price" name="push_price" value="1"' . ($new_push_price ? ' checked' : '') . '></div>
					<label class="" for="new_push_price">' . lang('Send prices as well as stock') . '</label>
					<div class="form-text">'
						. lang('Many shops price differently on a marketplace because of its commission. Leave this off to send only quantities.') . '</div>
				</div>
			</div>
			<div class="dialog-footer">
				<button type="button" class="pg-button pg-button-ghost" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
				<button type="submit" class="pg-button pg-button-fill">' . lang('Connect') . '</button>
			</div>
		</form>
</dialog>';

if ($selected) {

	// A refused Save draws the drawer's fields as posted. Its text
	// credentials stay blank, as on any opening: a blank box keeps what is
	// stored, and a secret is never drawn back.
	$edit = $selected;

	if ($mp_refused === 'update') {

		foreach (array('push_stock', 'push_price', 'pull_orders', 'auto_approve') as $switch) {

			$edit[$switch] = empty($_POST[$switch]) ? 0 : 1;

		}

		$edit['status'] = (isset($_POST['status']) && $_POST['status'] === 'active') ? 'active' : 'paused';

		$edit['shipment_template'] = isset($_POST['shipment_template']) ? trim((string)$_POST['shipment_template']) : '';

		$edit['preparing_day'] = max(1, min(30, (isset($_POST['preparing_day']) && is_scalar($_POST['preparing_day']) && trim((string)$_POST['preparing_day']) !== '')
			? (int)$_POST['preparing_day'] : (int)$selected['preparing_day']));

	}

	$edit_name = ($mp_refused === 'update') ? (isset($_POST['name']) ? trim((string)$_POST['name']) : '') : (string)$selected['name'];

	$edit_fields = '';

	foreach ($provider_fields as $field => $meta) {

		if (mp_provider_field_is_remote($meta)) {

			$meta['options'] = isset($selected['credentials']['choices'][$field]) ? (array)$selected['credentials']['choices'][$field] : array();

		}

		$current = isset($selected['credentials'][$field]) ? (string)$selected['credentials'][$field] : '';

		if (($mp_refused === 'update') && mp_provider_field_is_select($meta) && isset($_POST[$field]) && is_scalar($_POST[$field])) {

			$current = (string)$_POST[$field];

		}

		$edit_fields .= mp_settings_credential_field('edit', $field, $meta, $current, true, false,
			($mp_refused === 'update') && isset($mp_invalid[$field]));

	}

	$selected_managed = mp_provider_is_managed($selected['provider']);

	if ($selected_managed) {

		$edit_fields .= '
			<div class="alert theme-info mb-5"><i class="bi bi-info-circle me-1"></i>' . h(mp_settings_managed_note($selected['provider']))
				. ' <a href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/connections.php?service=' . rawurlencode($selected['provider'])) . '">' . lang('Manage in Connections') . '</a></div>';

	}

	$edit_help = mp_settings_provider_help($selected['provider'],
		isset($providers[$selected['provider']]['help']) ? (string)$providers[$selected['provider']]['help'] : '', 'edit_provider_help');

	// The connection fields are set once and rarely changed, so they fold
	// under one row below the switches; a refused name or credential opens it.
	$connection_open = false;

	if ($mp_refused === 'update') {

		foreach (array_merge(array('name'), array_keys($provider_fields)) as $field) {

			if (isset($mp_invalid[$field])) {

				$connection_open = true;

			}

		}

	}

	$connection_fold = pg_settings_fold_row(array(
		'key'  => 'mp-connection',
		'name' => lang('Connection'),
		'icon' => 'bi-plug',
		'tone' => 'pg-tone-gray',
		'line' => lang(array(
			'string' => 'Name and {var:1} access details',
			'vars'   => array(mp_provider_name($selected['provider']))
		)),
		'pill' => null,
		'html' => '
			<div class="form-field mb-5">
				<label class="form-label" for="edit_name">' . lang('Name') . '</label>
				<input type="text" class="form-control' . ((($mp_refused === 'update') && isset($mp_invalid['name'])) ? ' is-invalid" aria-invalid="true' : '') . '" id="edit_name" name="name" value="' . h($edit_name) . '" required maxlength="100">
			</div>' . $edit_help . $edit_fields,
	), $connection_open);

	// The Pricing tab, once the repricer's tables are there. A refused save
	// draws what was posted and opens on the tab holding the refused field.
	$pricing_tabs = '';

	$pricing_pane = '';

	$pricing_open = false;

	$mp_open_pricing = isset($_GET['settings']) && ($_GET['settings'] === 'pricing') && mp_pricing_ready();

	if (mp_pricing_ready()) {

		$pricing_refused = ($mp_refused === 'update') && isset($mp_pricing) && is_array($mp_pricing);

		$pricing_errors = $pricing_refused ? $mp_pricing['errors'] : array();

		// The Repricing view's "Try first" line opens the drawer on this tab.
		$pricing_open = (bool) $pricing_errors || $mp_open_pricing;

		$pricing_pane = mp_settings_pricing_pane($edit,
			$pricing_refused ? $mp_pricing['rules'] : mp_pricing_account_rules($selected_id), $pricing_errors);

		$pricing_tabs = '
			<div class="pg-seg mb-6" role="tablist" aria-label="' . h(lang('Settings')) . '">
				<button type="button" class="pg-seg-item" role="tab" id="mp_tab_connection" aria-controls="mp_pane_connection" data-mp-tab="connection" aria-selected="' . ($pricing_open ? 'false' : 'true') . '">' . h(lang('Account')) . '</button>
				<button type="button" class="pg-seg-item" role="tab" id="mp_tab_pricing" aria-controls="mp_pane_pricing" data-mp-tab="pricing" aria-selected="' . ($pricing_open ? 'true' : 'false') . '">' . h(lang('Pricing')) . '</button>
			</div>';

	}

	echo '
<dialog class="drawer drawer-end" id="mp_drawer" aria-labelledby="mp_drawer_title" style="width:min(480px,100%)">
	<form method="post" action="marketplace_settings.php" autocomplete="off" class="disable_shortcut d-flex flex-column h-100">
		<!-- Return in a text field presses the first submit button of the form.
		     This one stands first and has no name, so Return posts the hidden
		     mp_action=update and saves instead of pressing Remove marketplace. -->
		<button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
		' . get_token_field() . '
		<input type="hidden" name="mp_action" value="update">
		<input type="hidden" name="account_id" value="' . $selected_id . '">
		<div class="drawer-header">
			<h5 class="drawer-title mp-name" id="mp_drawer_title"><i class="bi bi-sliders me-3"></i>' . h($selected['name']) . '</h5>
			<button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
		</div>
		<div class="drawer-body">
			' . (($mp_refused === 'update') ? $mp_form_errors : '') . $pricing_tabs . '
			<div data-mp-pane="connection"' . ($pricing_tabs !== '' ? ' id="mp_pane_connection" role="tabpanel" aria-labelledby="mp_tab_connection"' : '') . '>
			<div class="pg-card-inner mb-6">
				<div class="pg-card-inner-row">
					<div class="flex-grow-1 min-w-0">
						<label class="pg-list-row-title d-block" for="edit_status">' . h(lang('Switch this marketplace on')) . '</label>
						<div class="pg-text-meta" id="edit_status_help">' . h(lang('While it is off, nothing is sent to it and no orders come in from it.')) . '</div>
					</div>
					<input type="checkbox" class="pg-switch" role="switch" id="edit_status" name="status" value="active" aria-describedby="edit_status_help"'
						. ($edit['status'] === 'active' ? ' checked' : '') . '>
				</div>
			</div>
			<div class="pg-text-meta mb-2">' . h(lang('Orders')) . '</div>
			<div class="pg-card-inner mb-6">'
			. ($can_orders ? '
				<div class="pg-card-inner-row">
					<div class="flex-grow-1 min-w-0">
						<label class="pg-list-row-title d-block" for="edit_pull_orders">' . h(lang('Bring orders in from this marketplace')) . '</label>
						<div class="pg-text-meta" id="edit_pull_orders_help">' . h(lang('New orders are read every five minutes while the marketplace is on.')) . '</div>
					</div>
					<input type="checkbox" class="pg-switch" role="switch" id="edit_pull_orders" name="pull_orders" value="1" aria-describedby="edit_pull_orders_help"'
						. (!empty($edit['pull_orders']) ? ' checked' : '') . '>
				</div>'
			. ($can_approve ? '
				<div class="pg-card-inner-row">
					<div class="flex-grow-1 min-w-0">
						<label class="pg-list-row-title d-block" for="edit_auto_approve">' . h(lang('Accept new orders automatically')) . '</label>
						<div class="pg-text-meta" id="edit_auto_approve_help">'
							. h(lang('Accepting an order tells the marketplace you are preparing it, and their dispatch clock starts. Leave this off to accept them yourself.')) . '</div>
					</div>
					<input type="checkbox" class="pg-switch" role="switch" id="edit_auto_approve" name="auto_approve" value="1" aria-describedby="edit_auto_approve_help"'
						. (!empty($edit['auto_approve']) ? ' checked' : '') . '>
				</div>' : '') : '
				<div class="pg-card-inner-row">
					<p class="pg-text-2 mb-0">' . h(lang(array(
						'string' => 'Orders are not brought in from {var:1} yet.',
						'vars'   => array(mp_provider_name($selected['provider']))
					))) . '</p>
				</div>') . '
			</div>
			<div class="pg-text-meta mb-2">' . h(lang('Stock and prices')) . '</div>
			<div class="pg-card-inner mb-6">
				<div class="pg-card-inner-row">
					<label class="pg-list-row-title flex-grow-1 min-w-0" for="edit_push_stock">' . h(lang('Send stock')) . '</label>
					<input type="checkbox" class="pg-switch" role="switch" id="edit_push_stock" name="push_stock" value="1"'
						. (!empty($edit['push_stock']) ? ' checked' : '') . '>
				</div>
				<div class="pg-card-inner-row">
					<label class="pg-list-row-title flex-grow-1 min-w-0" for="edit_push_price">' . h(lang('Send prices')) . '</label>
					<input type="checkbox" class="pg-switch" role="switch" id="edit_push_price" name="push_price" value="1"'
						. (!empty($edit['push_price']) ? ' checked' : '') . '>
				</div>
			</div>
			<div class="pg-text-meta mb-2">' . h(lang('Shipping')) . '</div>'
			. (!empty($providers[$selected['provider']]['shipment_template']) ? '
			<div class="form-field mb-5">
				<label class="form-label" for="edit_shipment_template">' . lang('Cargo template') . '</label>
				<input type="text" class="form-control' . ((($mp_refused === 'update') && isset($mp_invalid['shipment_template'])) ? ' is-invalid" aria-invalid="true' : '') . '" id="edit_shipment_template" name="shipment_template" maxlength="100"
					value="' . h((string)$edit['shipment_template']) . '">
				<div class="form-text">'
					. lang('The name of the cargo agreement in your marketplace store settings, copied exactly. A new listing is refused without it.') . '</div>
			</div>' : '') . '
			<div class="form-field mb-6">
				<label class="form-label" for="edit_preparing_day">' . lang('Days to prepare') . '</label>
				<input type="number" class="form-control" id="edit_preparing_day" name="preparing_day" min="1" max="30" step="1" required
					value="' . (int)$edit['preparing_day'] . '" style="max-width:110px">
				<div class="form-text">' . lang('How long you take to hand a parcel over. It is shown to the buyer.') . '</div>
			</div>
			<div class="pg-set-fold mb-6">' . $connection_fold . '
			</div>'
			. ($selected_managed ? '' : '
			<div class="pg-text-meta fg-danger mb-2">' . h(lang('Danger')) . '</div>
			<div class="pg-card-inner">
				<div class="pg-card-inner-row flex-wrap">
					<p class="pg-text-meta flex-grow-1 min-w-0 mb-0">'
				. (!empty($selected['credentials']['webhook_id'])
					? h(lang(array(
						'string' => 'Removing a marketplace deletes its product matches and its queue. Your products are not touched. Its webhook is removed from {var:1} first; nothing else is removed from the marketplace itself.',
						'vars'   => array(mp_provider_name($selected['provider']))
					)))
					: lang('Removing a marketplace deletes its product matches and its queue. Your products are not touched, and nothing is removed from the marketplace itself.')) . '</p>
					<button type="submit" class="pg-button pg-button-danger pg-button-sm" name="mp_action" value="delete"
						formnovalidate onclick="return confirm(' . h(json_encode(lang('Remove this marketplace?'))) . ')">
						<i class="bi bi-trash"></i>' . lang('Remove marketplace') . '</button>
				</div>')
			. (!empty($selected['credentials']['webhook_id']) ? '
				<div class="form-field pg-text-2 pg-card-inner-row">
					<input class="check" type="checkbox" id="edit_webhook_force" name="webhook_force" value="1">
					<label class="" for="edit_webhook_force">' . h(lang(array(
						'string' => 'Remove the marketplace even if its webhook cannot be removed from {var:1} (then remove the webhook in the seller panel)',
						'vars'   => array(mp_provider_name($selected['provider']))
					))) . '</label>
				</div>' : '')
			. ($selected_managed ? '' : '
			</div>') . '
			</div>' . $pricing_pane . '
		</div>
		<div class="drawer-footer d-flex gap-3">
			<button type="button" class="pg-button pg-button-ghost" data-bs-dismiss="drawer">' . lang('Cancel') . '</button>
			<button type="submit" class="pg-button pg-button-fill">' . lang('Save') . '</button>
		</div>
	</form>
</dialog>';

}

echo '
<script>
(function () {

	// The new-account form shows the chosen marketplace\'s fields only. The
	// others are disabled too, so they are not posted.
	var provider = document.getElementById(\'new_provider\');

	if (provider) {

		var showFields = function () {

			var blocks = document.querySelectorAll(\'[data-mp-fields]\');

			for (var i = 0; i < blocks.length; i++) {

				var chosen = (blocks[i].getAttribute(\'data-mp-fields\') === provider.value);

				blocks[i].classList.toggle(\'d-none\', !chosen);

				var inputs = blocks[i].querySelectorAll(\'input, select\');

				for (var j = 0; j < inputs.length; j++) {

					inputs[j].disabled = !chosen;

				}

			}

		};

		provider.addEventListener(\'change\', showFields);

		showFields();

	}

	// The Settings drawer: its tabs show one pane at a time under the one
	// Save; Add a rule copies the template line, a line\'s Remove takes it
	// away until the next Save; Advanced folds open and shut.
	var drawer = document.getElementById("mp_drawer");

	if (drawer) {

		var tabs = drawer.querySelectorAll("[data-mp-tab]");

		var showTab = function (name) {

			for (var i = 0; i < tabs.length; i++) {

				tabs[i].setAttribute("aria-selected", (tabs[i].getAttribute("data-mp-tab") === name) ? "true" : "false");

			}

			var panes = drawer.querySelectorAll("[data-mp-pane]");

			for (var j = 0; j < panes.length; j++) {

				panes[j].hidden = (panes[j].getAttribute("data-mp-pane") !== name);

			}

		};

		if (tabs.length) {

			var chosen = drawer.querySelector("[data-mp-tab][aria-selected=\"true\"]");

			showTab(chosen ? chosen.getAttribute("data-mp-tab") : "connection");

		}

		var added = 0;

		drawer.addEventListener("click", function (event) {

			var target = event.target.closest ? event.target : null;

			if (!target) {

				return;

			}

			var tab = target.closest("[data-mp-tab]");

			if (tab) {

				showTab(tab.getAttribute("data-mp-tab"));

				return;

			}

			var add = target.closest("[data-mp-rule-add]");

			var rules = drawer.querySelector("[data-mp-rules]");

			var template = document.getElementById("mp_pr_rule_template");

			if (add && rules && template) {

				var line = template.content.firstElementChild.cloneNode(true);

				var prefix = "pr_rule_n" + (++added);

				var named = line.querySelectorAll("[id], [for]");

				for (var k = 0; k < named.length; k++) {

					if (named[k].id) {

						named[k].id = named[k].id.replace("pr_rule___", prefix);

					}

					if (named[k].htmlFor) {

						named[k].htmlFor = named[k].htmlFor.replace("pr_rule___", prefix);

					}

				}

				rules.appendChild(line);

				line.querySelector("select").focus();

				return;

			}

			var remove = target.closest("[data-mp-rule-remove]");

			if (remove) {

				var row = remove.closest("[data-mp-rule]");

				if (row) {

					row.parentNode.removeChild(row);

				}

				var again = drawer.querySelector("[data-mp-rule-add]");

				if (again) {

					again.focus();

				}

				return;

			}

			var fold = target.closest("[data-mp-fold]");

			if (fold) {

				var box = document.getElementById(fold.getAttribute("aria-controls"));

				var open = (fold.getAttribute("aria-expanded") !== "true");

				fold.setAttribute("aria-expanded", open ? "true" : "false");

				if (box) {

					box.hidden = !open;

				}

				var chevron = fold.querySelector(".bi");

				if (chevron) {

					chevron.className = "bi " + (open ? "bi-chevron-up" : "bi-chevron-down");

				}

			}

		});

		// "Switch it on" in the status column opens the drawer on the account
		// tab with the on switch focused.
		document.addEventListener("click", function (event) {

			var lead = event.target.closest ? event.target.closest("[data-mp-focus]") : null;

			if (!lead) {

				return;

			}

			var focus = document.getElementById(lead.getAttribute("data-mp-focus"));

			if (tabs.length) {

				showTab("connection");

			}

			pgUI.ready(function () {

				pgUI.on(drawer, "drawer", "shown", function () {

					if (focus) {

						focus.focus();

					}

				}, { once: true });

			});

		});

		// The browser cannot point at a refused box in a shut fold, so Save
		// did nothing: the fold opens first and the box is shown.
		drawer.addEventListener("invalid", function (event) {

			var item = event.target.closest ? event.target.closest(".pg-set-fold-item") : null;

			if (item && !item.classList.contains("is-open") && window.pgSettingsFoldOpen) {

				window.pgSettingsFoldOpen(item);

			}

			var pane = event.target.closest ? event.target.closest("[data-mp-pane]") : null;

			if (pane && pane.hidden) {

				showTab(pane.getAttribute("data-mp-pane"));

			}

		}, true);

		// The step box ends in the currency or % as its unit is chosen.
		drawer.addEventListener("change", function (event) {

			if (!event.target.matches || !event.target.matches("[data-mp-step-unit]")) {

				return;

			}

			var end = drawer.querySelector("[data-mp-step-end]");

			if (end) {

				end.textContent = (event.target.value === "percent") ? "%" : end.getAttribute("data-mp-amount");

			}

		});

	}

	// The Connect window\'s last step, drawn right after Connect. Switch
	// this marketplace on turns on the drawer\'s own switch and saves the
	// drawer, the one path that switches an account on: orders then come in
	// and the stock and prices switched on for it are sent. Later writes
	// nothing; once the window has closed it shows the Connect form again.
	var done = document.querySelector("[data-mp-done]");

	if (done) {

		var connectDialog = document.getElementById("mp_new");

		// A reload shows the account, not this step again.
		if (window.URL && window.history && history.replaceState) {

			var address = new URL(location.href);

			address.searchParams.delete("connected");

			history.replaceState(null, "", address.toString());

		}

		pgUI.ready(function () {

			pgUI.on(connectDialog, "dialog", "hidden", function () {

				var form = connectDialog.querySelector("[data-mp-connect]");

				done.remove();

				form.classList.remove("d-none");
				form.classList.add("d-contents");

				connectDialog.setAttribute("aria-labelledby", "mp_new_title");

			}, { once: true });

		});

		done.querySelector("[data-mp-switch-on]").addEventListener("click", function () {

			var on = document.getElementById("edit_status");

			if (!on || !on.form) {

				return;

			}

			on.checked = true;

			if (on.form.checkValidity()) {

				this.disabled = true;

				on.form.submit();

				return;

			}

			// A box the browser refuses is shown in the drawer, with the
			// switch already on.
			pgUI.dialog.hide(connectDialog).then(function () {

				pgUI.drawer.show(drawer);

				on.form.reportValidity();

			});

		});

	}

	// A refused Connect or Save opens its form again, as it was posted; a
	// link to the Pricing tab opens the drawer on it; a new account opens
	// the Connect window on its last step.
	var refused = ' . json_encode(($mp_refused === 'create') || $mp_connected ? array('dialog', 'mp_new') : ((($mp_refused === 'update') || !empty($mp_open_pricing)) ? array('drawer', 'mp_drawer') : null)) . ';

	if (refused) {

		var kind = refused[0];

		var el = document.getElementById(refused[1]);

		// Waits for Bootstrap too: Bootstrap 6 loads as a deferred module.
		var open = function () { pgUI.ready(function () { pgUI[kind].show(el); }); };

		if (el) {

			if (document.readyState === \'loading\') {

				document.addEventListener(\'DOMContentLoaded\', open);

			} else {

				open();

			}

		}

	}

})();
</script>' . output_footer();
