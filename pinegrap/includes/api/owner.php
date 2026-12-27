<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The person an application acts for, as the scope rules read them
// (api_owner_scopes()). Kept apart from auth.php because the event
// subscriptions ask the same person's rights wherever something is announced,
// where no API call is running and api_row() is not loaded.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
	exit;
}

// One row, or null. An API call reads it with api_row(), which answers a
// failed query as the API answers it; every other request with db_item().
function api_owner_row($sql) {

	if (function_exists('api_row')) {

		return api_row($sql);

	}

	$row = db_item($sql);

	return (is_array($row) && !empty($row)) ? $row : null;

}

// The owner, in the shape the scope rules expect. Signed-out, suspended,
// disabled or deleted accounts answer null.
function api_load_owner($user_id) {

	if ($user_id <= 0) {

		return null;

	}

	// Every other right on the account is read in the same query (the
	// loop below): one column a query cost fourteen round trips on every
	// API call.
	$extra = api_owner_permission_columns();

	$row = api_owner_row("SELECT user_id, user_username, user_role,
			user_manage_ecommerce, user_manage_contacts, user_manage_forms"
			. (empty($extra) ? '' : ', ' . implode(', ', $extra)) . "
		FROM user
		WHERE user_id = '" . (int)$user_id . "'" . pg_user_enabled_sql() . "
		LIMIT 1");

	if ($row === null) {

		return null;

	}

	// The three rights are 'yes' or 'no' in the table, and every reader of the
	// owner compares them loosely, the way the panel compares its own booleans.
	// A non-empty string is true under that comparison - 'no' included - so the
	// raw column would grant every one of them to every account. They are
	// turned into booleans here, once, the way validate_user() turns them for
	// the panel; '1' is accepted as well because some releases wrote that.
	$flag = function ($value) {

		return in_array(strtolower(trim((string)$value)), array('yes', '1', 'true'), true);

	};

	$owner = array(
		'id'               => (int)$row['user_id'],
		'username'         => $row['user_username'],
		'role'             => (int)$row['user_role'],
		'manage_ecommerce' => $flag($row['user_manage_ecommerce']),
		'manage_contacts'  => $flag($row['user_manage_contacts']),
		'manage_forms'     => $flag($row['user_manage_forms'])
	);

	// Every other right on the account, whoever defined it.
	//
	// A module caps its own scopes at what the owner holds (see
	// includes/api/modules.php), and the right it looks at is one this file has
	// never heard of - manage_erp, manage_erp_cash, whatever comes next. Read
	// by shape rather than by name so the API does not have to learn a column
	// every time a module ships one, and probed rather than assumed because
	// those columns arrive with the upgrade that adds them.
	foreach ($extra as $column) {

		$owner[preg_replace('/^user_/', '', $column)] = array_key_exists($column, $row) ? $row[$column] : null;

	}

	return $owner;

}

// Is this the row of an account whose rights can be asked? A missing role
// must never be read as 0, which is a role of its own. Pure.
function api_owner_known($owner) {

	return is_array($owner) && ((int)($owner['id'] ?? 0) > 0) && is_numeric($owner['role'] ?? null);

}

// Whose rights a read has: the person it is given (the one an assistant
// answers, in a request of the panel, which has no calling application), else
// the owner of the calling application. With neither known, a person who holds
// no right.
function api_reads_for($owner = null) {

	if (($owner === null) && function_exists('api_current_app')) {

		$owner = api_current_app()['owner'] ?? null;

	}

	return api_owner_known($owner) ? $owner : array(
		'id'               => 0,
		'username'         => '',
		'role'             => 3,
		'manage_ecommerce' => false,
		'manage_contacts'  => false,
		'manage_forms'     => false
	);

}

// The account's permission columns beyond the three read by name. The
// column list comes from the schema cache (pg_schema_columns()), so a call
// asks no query for it once the cache knows the table; SHOW COLUMNS is the
// fallback where the cache cannot answer.
function api_owner_permission_columns() {

	static $columns = null;

	if ($columns !== null) {

		return $columns;

	}

	$names = function_exists('pg_schema_columns') ? pg_schema_columns('user') : null;

	if (!is_array($names)) {

		$names = array();

		foreach ((array)db_items("SHOW COLUMNS FROM user LIKE '%manage\\_%'") as $row) {

			$names[] = isset($row['Field']) ? (string)$row['Field'] : '';

		}

	}

	$columns = api_owner_permission_columns_pick($names);

	return $columns;

}

// The permission columns among a table's column names (pure): a name holding
// "manage_", other than the three api_load_owner() reads by name, and only a
// plain name, since each is written into the SELECT as it is.
function api_owner_permission_columns_pick($names) {

	$known = array('user_manage_ecommerce', 'user_manage_contacts', 'user_manage_forms');

	$picked = array();

	foreach ((array)$names as $name) {

		$name = (string)$name;

		if ((strpos($name, 'manage_') === false) || in_array($name, $known, true)
			|| (preg_match('/^[a-z0-9_]+$/', $name) !== 1) || in_array($name, $picked, true)) {

			continue;

		}

		$picked[] = $name;

	}

	return $picked;

}
