<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Contact groups: the lists a campaign is sent to, and who is on them.
//
// Read, made, changed and removed as on the contact group screens, and members
// put in or taken out as on the contact screen. An account with the contacts
// right but the user role reaches only the groups given to it, as on those
// screens: it may change or remove one of them, but not make a new one.
//
// Being on a list and agreeing to its e-mail are two records. A group with
// e-mail subscription switched on keeps a contact's choice in opt_in, one row
// per contact and group, and a contact with no row counts as opted in, as the
// campaign screen reads it. A member is never opted back in by being added
// again: only opt_in=true sent with it writes that choice.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The groups an owner may reach: all of them from the manager role up, below
// that the ones given to it.
function api_contact_group_owner_filter($owner) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return "contact_groups.id IN (SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = '" . (int)$owner['id'] . "')";

}

function api_contact_group_select() {

	return "SELECT contact_groups.*, created_user.user_username AS created_username,
			last_modified_user.user_username AS last_modified_username
		FROM contact_groups
		LEFT JOIN user AS created_user ON created_user.user_id = contact_groups.created_user_id
		LEFT JOIN user AS last_modified_user ON last_modified_user.user_id = contact_groups.last_modified_user_id";

}

// How many contacts each group holds, for many groups in one query. A link left
// behind by a contact that no longer exists is not a member.
function api_contact_group_member_counts($ids) {

	$counts = array();

	foreach ($ids as $id) {

		$counts[(int)$id] = 0;

	}

	if (empty($counts)) {

		return $counts;

	}

	foreach (api_rows("SELECT contacts_contact_groups_xref.contact_group_id, COUNT(DISTINCT contacts.id) AS members
		FROM contacts_contact_groups_xref
		INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
		WHERE contacts_contact_groups_xref.contact_group_id IN (" . implode(',', array_map('intval', array_keys($counts))) . ")
		GROUP BY contacts_contact_groups_xref.contact_group_id") as $row) {

		$counts[(int)$row['contact_group_id']] = (int)$row['members'];

	}

	return $counts;

}

// The rules of a group are read and written from the manager role up, as on its
// screen: they tell of orders, consents and visits, which an account with the
// user role does not see elsewhere.
function api_contact_group_may_rules($owner) {

	return ((int)$owner['role'] < 3);

}

// $may_rules: whether the reader is told the rules, api_contact_group_may_rules().
function api_contact_group_present($row, $members, $may_rules = false) {

	$subscription = ((int)$row['email_subscription'] === 1);

	// The kind column comes with the database update that adds rules; before
	// it every group is filled by hand.
	$by_rule = (isset($row['kind']) && ((string)$row['kind'] === 'dynamic'));

	$rules = ($may_rules && isset($row['rules'])) ? pg_audience_rules_clean((string)$row['rules']) : array();

	return array(
		'id'                => (int)$row['id'],
		'name'              => (string)$row['name'],
		// Shown to the contact on the e-mail preferences page when the group
		// takes subscriptions.
		'description'       => (string)$row['description'],
		// Campaigns may be sent to it, and its members choose whether they get
		// them (opt_in on each member).
		'email_subscription' => $subscription,
		// open: offered to every contact on the e-mail preferences page;
		// closed: shown there only to its members.
		'subscription_type' => $subscription ? (string)$row['email_subscription_type'] : null,
		'members'           => (int)$members,
		// Filled by its rules alone: members change only through them (a
		// members change is refused), and POST /contact-groups/{id}/refresh
		// runs them now.
		'by_rule'           => $by_rule,
		// The rules as the screen saves them; a hand group may keep the ones it
		// had. Null for none, and for an account with the user role.
		'rules'             => empty($rules['conditions']) ? null : $rules,
		// When the rules last ran to the end; null for a hand group or one
		// whose first pass has not finished.
		'computed_at'       => ($by_rule && isset($row['computed_at'])) ? api_time((int)$row['computed_at']) : null,
		'created_by'        => ((string)$row['created_username'] !== '') ? (string)$row['created_username'] : null,
		'created_at'        => api_time($row['created_timestamp']),
		'updated_by'        => ((string)$row['last_modified_username'] !== '') ? (string)$row['last_modified_username'] : null,
		'updated_at'        => api_time($row['last_modified_timestamp']),
		'updated_at_unix'   => (int)$row['last_modified_timestamp']
	);

}

function api_contact_group_schema() {

	return array(
		'id'                 => 'integer',
		'name'               => 'string',
		'description'        => 'string',
		'email_subscription' => 'boolean',
		'subscription_type'  => 'string?',
		'members'            => 'integer',
		'by_rule'            => 'boolean',
		'rules'              => 'object?',
		'computed_at'        => 'datetime?',
		'created_by'         => 'string?',
		'created_at'         => 'datetime?',
		'updated_by'         => 'string?',
		'updated_at'         => 'datetime?',
		'updated_at_unix'    => 'integer',
		// Only in the answer to a members change: how many contacts were put
		// in, taken out, and had their choice for this group's e-mail written.
		'added'              => 'integer',
		'removed'            => 'integer',
		'opt_in_updated'     => 'integer'
	);

}

function api_contact_group_load_or_fail($id) {

	$where = array("contact_groups.id = '" . (int)$id . "'");

	$app = api_current_app();

	$owner = api_contact_group_owner_filter($app['owner']);

	if ($owner !== '') {

		$where[] = $owner;

	}

	$row = api_row(api_contact_group_select() . " WHERE " . implode(' AND ', $where) . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Contact group'));

	}

	return $row;

}

// A group filled by rules is changed only by its rules: no member is added or
// taken out through the API (or MCP, which runs the same handler).
function api_contact_group_hand_or_fail($id) {

	if (pg_audience_group_is_dynamic($id)) {

		api_fail(409, 'contact_group_by_rule', pg_audience_door_message());

	}

}

// Seconds of one refresh call, as the screen's Refresh now takes.
if (!defined('API_CONTACT_GROUP_REFRESH_SECONDS')) {
	define('API_CONTACT_GROUP_REFRESH_SECONDS', 5);
}

// What one refresh call answers, as the screen's action answers it: a pass
// that is not done goes on from where it stopped on the next call.
function api_contact_group_refresh_answer($id, $run, $members) {

	return array(
		'id'      => (int)$id,
		'done'    => (bool)$run['done'],
		'added'   => (int)$run['added'],
		'removed' => (int)$run['removed'],
		'members' => (int)$members
	);

}

// Refresh now on the group's screen: its rules run for a few seconds, and the
// members they no longer select are taken out, the new ones put in. A large
// group takes several calls; each answers done once the pass has reached the
// last contact, and the whole change is announced once then, as the hourly
// job does.
function api_contact_groups_refresh($params) {

	$app = api_current_app();

	$row = api_contact_group_load_or_fail($params['id']);

	$id = (int)$row['id'];

	if (!pg_audience_group_is_dynamic($id)) {

		api_fail(409, 'contact_group_not_by_rule', lang('This contact group is not filled by rules, or it could not be refreshed.'));

	}

	api_dry_run_stop('refreshed', 'contact_group', array('id' => $id, 'name' => (string)$row['name']));

	$run = pg_audience_recompute($id, API_CONTACT_GROUP_REFRESH_SECONDS);

	if ($run === null) {

		// Switched to a hand group while the pass ran, or a query failed.
		if (pg_audience_still_dynamic($id) === false) {

			api_fail(409, 'contact_group_not_by_rule', lang('This contact group is not filled by rules, or it could not be refreshed.'));

		}

		api_fail_server();

	}

	if ($run['done']) {

		log_activity(lang(array(
			'string' => 'Contact group ({var:1}) was refreshed through the API by the application {var:2} (key {var:3}).',
			'vars'   => array((string)$row['name'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

	}

	$counts = api_contact_group_member_counts(array($id));

	api_ok(api_contact_group_refresh_answer($id, $run, $counts[$id]));

}

// The add screen opens from the manager role up only. Below that an account
// works inside the groups given to it, and a group it made would be given to
// nobody.
function api_contact_group_may_create($owner) {

	return ((int)$owner['role'] < 3);

}

// The group as a create or a change writes it: what it holds now, with what was
// sent laid over it. The subscription type is kept while the subscription is
// off, as the group screens keep it, so switching it back on brings back the
// type it had.
function api_contact_group_fields($params, $row = null) {

	$data = array(
		'name'                    => ($row === null) ? '' : (string)$row['name'],
		'description'             => ($row === null) ? '' : (string)$row['description'],
		'email_subscription'      => (($row !== null) && ((int)$row['email_subscription'] === 1)) ? 1 : 0,
		'email_subscription_type' => (($row !== null) && ((string)$row['email_subscription_type'] === 'closed')) ? 'closed' : 'open'
	);

	if (isset($params['name'])) {

		$data['name'] = trim((string)$params['name']);

	}

	if (isset($params['description'])) {

		$data['description'] = (string)$params['description'];

	}

	if (isset($params['email_subscription'])) {

		$data['email_subscription'] = $params['email_subscription'] ? 1 : 0;

	}

	if (isset($params['subscription_type'])) {

		$data['email_subscription_type'] = ((string)$params['subscription_type'] === 'closed') ? 'closed' : 'open';

	}

	return $data;

}

// The rules part of a create or a change, null when neither by_rule nor rules
// was sent: what the group has with what was sent laid over it, in the shape
// the screen posts, so by_rule false keeps the rules for a later switch.
function api_contact_group_rules_posted($params, $row = null) {

	if (!isset($params['by_rule']) && !isset($params['rules'])) {

		return null;

	}

	$by_rule = isset($params['by_rule']) ? (bool)$params['by_rule'] : (isset($row['kind']) && ((string)$row['kind'] === 'dynamic'));

	return pg_audience_editor_posted(array(
		'kind'  => $by_rule ? 'dynamic' : 'static',
		'rules' => isset($params['rules']) ? (string)json_encode($params['rules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string)($row['rules'] ?? '')
	));

}

// api_contact_group_rules_posted() once the group's screen would save it. A
// condition the screen's cleaning would drop is refused here instead: the
// editor never sends one, and without it the rule would select other contacts.
function api_contact_group_rules_or_fail($params, $owner, $row = null) {

	$posted = api_contact_group_rules_posted($params, $row);

	if ($posted === null) {

		return null;

	}

	if (!api_contact_group_may_rules($owner)) {

		api_fail(403, 'forbidden', lang('The rules of a contact group are changed from the manager role up, as on the contact group screen.'));

	}

	if (!pg_audience_ready()) {

		api_fail(503, 'service_unavailable', lang('Rules for contact groups wait for the database update.'));

	}

	$field = isset($params['rules']) ? 'rules' : 'by_rule';

	$lost = isset($params['rules']) ? pg_audience_rules_lost($params['rules']) : '';

	if ($lost !== '') {

		api_fail_validation(lang(array(
			'string' => 'This part of the rules cannot be used: {var:1}. Check its key, operator and value; a level takes at most {var:2} conditions, and a group of conditions holds no other group.',
			'vars'   => array($lost, PG_AUDIENCE_MAX_CONDITIONS)
		)), 'rules');

	}

	$groups = pg_audience_dynamic_rules();

	if ($groups === null) {

		api_fail_server();

	}

	$refusals = pg_audience_save_refusals(($row === null) ? 0 : (int)$row['id'], $posted, ($row === null) ? '' : (string)$row['rules'], $groups);

	if (!empty($refusals)) {

		api_fail_validation($refusals[0], $field);

	}

	return $posted;

}

// What a dry run tells of a group: with rules in it, how many contacts they
// select now, the figure of "Contacts that match" on the screen.
function api_contact_group_dry_run_detail($detail, $rules) {

	if ($rules !== null) {

		$detail['by_rule'] = ($rules['kind'] === 'dynamic');

		$detail['matching_contacts'] = pg_audience_count($rules['rules']);

	}

	return $detail;

}

// The contact, campaign and form screens tell groups apart by name, so the
// group screens refuse a second group of the same name. The column compares
// without regard to case, and so does this.
function api_contact_group_name_or_fail($name, $except_id = 0) {

	$name = trim((string)$name);

	if ($name === '') {

		api_fail_validation(lang(array('string' => '{var:1} is required.', 'vars' => array('name'))), 'name');

	}

	$taken = api_value("SELECT id FROM contact_groups WHERE name = '" . escape($name) . "' AND id <> '" . (int)$except_id . "' LIMIT 1");

	if ($taken) {

		api_fail(409, 'name_taken', lang(array(
			'string' => 'A contact group with the name {var:1} already exists (id {var:2}).',
			'vars'   => array($name, (int)$taken)
		)), 'name');

	}

	return $name;

}

// By id, so a page boundary never moves when a group is renamed.
function api_contact_groups_list($params) {

	$where = array();

	$app = api_current_app();

	$owner = api_contact_group_owner_filter($app['owner']);

	if ($owner !== '') {

		$where[] = $owner;

	}

	if (isset($params['email_subscription'])) {

		$where[] = "contact_groups.email_subscription = '" . ($params['email_subscription'] ? '1' : '0') . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$like = escape(escape_like($params['q']));

		$where[] = "(contact_groups.name LIKE '%" . $like . "%' OR contact_groups.description LIKE '%" . $like . "%')";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "contact_groups.id > '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_contact_group_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY contact_groups.id ASC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['id'];

	}

	$counts = api_contact_group_member_counts($ids);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_contact_group_present($row, $counts[(int)$row['id']], api_contact_group_may_rules($app['owner']));

	}

	api_ok_list($out, $limit, $next);

}

function api_contact_groups_get($params) {

	$app = api_current_app();

	$row = api_contact_group_load_or_fail($params['id']);

	$counts = api_contact_group_member_counts(array($row['id']));

	api_ok(api_contact_group_present($row, $counts[(int)$row['id']], api_contact_group_may_rules($app['owner'])));

}

// As on the add screen: an empty group, recorded under the account that owns
// the application. With rules it is what the group's own screen makes of it
// next, and they fill it on their next run.
function api_contact_groups_create($params) {

	$app = api_current_app();

	if (!api_contact_group_may_create($app['owner'])) {

		api_fail(403, 'forbidden', lang('Contact groups are created from the manager role up, as on the contact group screens. This account works inside the groups given to it.'));

	}

	$data = api_contact_group_fields($params);

	$data['name'] = api_contact_group_name_or_fail($data['name']);

	$rules = api_contact_group_rules_or_fail($params, $app['owner']);

	api_dry_run_stop('created', 'contact_group', api_contact_group_dry_run_detail(array('name' => $data['name']), $rules));

	$owner_id = (int)$app['owner']['id'];

	api_exec("INSERT INTO contact_groups (name, description, email_subscription, email_subscription_type,
			created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
		VALUES (
			'" . escape($data['name']) . "',
			'" . escape($data['description']) . "',
			'" . $data['email_subscription'] . "',
			'" . $data['email_subscription_type'] . "',
			'" . $owner_id . "', UNIX_TIMESTAMP(), '" . $owner_id . "', UNIX_TIMESTAMP())");

	$id = api_insert_id();

	if (($id <= 0) || (($rules !== null) && !pg_audience_save($id, $rules, array('kind' => 'static', 'rules' => '')))) {

		api_fail_server();

	}

	// Translate on save: a mailing list's name and description go to the
	// engine.
	if (function_exists('pg_tr_owner_auto_saved')) {
		pg_tr_owner_auto_saved('contact_group', $id, $owner_id);
	}

	log_activity(lang(array(
		'string' => 'Contact group ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($data['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(api_contact_group_present(api_contact_group_load_or_fail($id), 0, true), 201);

}

// Only what is sent is changed. Switching the subscription off keeps the
// members' choices, as the group screen does, so switching it back on finds
// them again.
function api_contact_groups_update($params) {

	$app = api_current_app();

	$row = api_contact_group_load_or_fail($params['id']);

	$id = (int)$row['id'];

	$sent = false;

	foreach (array('name', 'description', 'email_subscription', 'subscription_type', 'by_rule', 'rules') as $key) {

		if (isset($params[$key])) {

			$sent = true;

		}

	}

	if (!$sent) {

		api_fail_validation(lang('Send at least one of name, description, email_subscription, subscription_type, by_rule or rules.'));

	}

	$data = api_contact_group_fields($params, $row);

	if ($data['name'] !== (string)$row['name']) {

		$data['name'] = api_contact_group_name_or_fail($data['name'], $id);

	}

	$rules = api_contact_group_rules_or_fail($params, $app['owner'], $row);

	api_dry_run_stop('updated', 'contact_group', api_contact_group_dry_run_detail(array('id' => $id, 'name' => $data['name']), $rules));

	api_exec("UPDATE contact_groups SET
			name = '" . escape($data['name']) . "',
			description = '" . escape($data['description']) . "',
			email_subscription = '" . $data['email_subscription'] . "',
			email_subscription_type = '" . $data['email_subscription_type'] . "',
			last_modified_user_id = '" . (int)$app['owner']['id'] . "',
			last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "'");

	if (($rules !== null) && !pg_audience_save($id, $rules, $row, pg_audience_switch_action(array('switch_rows' => $params['existing_members'] ?? 'keep')))) {

		api_fail_server();

	}

	// Translate on save: a mailing list's name and description go to the
	// engine.
	if (function_exists('pg_tr_owner_auto_saved')) {
		pg_tr_owner_auto_saved('contact_group', $id, (int)$app['owner']['id']);
	}

	log_activity(lang(array(
		'string' => 'Contact group ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($data['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$counts = api_contact_group_member_counts(array($id));

	api_ok(api_contact_group_present(api_contact_group_load_or_fail($id), $counts[$id], api_contact_group_may_rules($app['owner'])));

}

// The members that hold a group's delete back. A link left behind by a contact
// that no longer exists does not. In a group filled by rules a member its rules
// put in does not either, as on the group's screen: no hand can take it out,
// so counting it would keep the group for good.
function api_contact_group_holding_members_sql($id, $by_rule) {

	return "SELECT COUNT(DISTINCT contacts.id) FROM contacts_contact_groups_xref"
		. " INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id"
		. " WHERE contacts_contact_groups_xref.contact_group_id = '" . (int)$id . "'"
		. ($by_rule ? " AND contacts_contact_groups_xref.source <> 'rule'" : '');

}

// As on the group's own screen: only a group with no contacts in it is
// removed, and with it its members' links, the accounts it was given to, the
// members' choices kept for it and the campaigns' record of having been sent
// to it.
function api_contact_groups_delete($params) {

	$app = api_current_app();

	$row = api_contact_group_load_or_fail($params['id']);

	$id = (int)$row['id'];

	$holding = (int)api_value(api_contact_group_holding_members_sql($id, pg_audience_group_is_dynamic($id)));

	if ($holding > 0) {

		api_fail(409, 'contact_group_has_members', lang(array(
			'string' => 'This contact group holds {var:1} contacts. Take them out first (POST /contact-groups/{var:2}/members with remove), as the contact group screen asks.',
			'vars'   => array($holding, $id)
		)));

	}

	api_dry_run_stop('deleted', 'contact_group', array('id' => $id, 'name' => (string)$row['name']));

	// The group with its links, choices, campaign rows and references, as the
	// Workspace's change does it (includes/fn/contacts.php).
	if (!pg_contact_group_delete($id)) {

		api_fail_server();

	}

	log_activity(lang(array(
		'string' => 'Contact group ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($row['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true));

}

// A member's choice for this group's e-mail: null where the group takes no
// subscriptions, and no row at all is opted in, as the campaign screen picks
// its recipients.
function api_contact_group_member_opt_in($value, $subscription) {

	if (!$subscription) {

		return null;

	}

	return ($value === null) || ((string)$value === '') || ((int)$value === 1);

}

function api_contact_group_member_present($row, $subscription) {

	return array(
		'contact_id'   => (int)$row['id'],
		'first_name'   => (string)$row['first_name'],
		'last_name'    => (string)$row['last_name'],
		'email'        => (string)$row['email_address'],
		'company'      => (string)$row['company'],
		// The contact's own switch for all e-mail campaigns; off, no campaign
		// reaches it whatever the group says.
		'email_opt_in' => ((int)$row['contact_opt_in'] === 1),
		'opt_in'       => api_contact_group_member_opt_in(array_key_exists('group_opt_in', $row) ? $row['group_opt_in'] : null, $subscription)
	);

}

function api_contact_group_member_schema() {

	return array(
		'contact_id'   => 'integer',
		'first_name'   => 'string',
		'last_name'    => 'string',
		'email'        => 'string',
		'company'      => 'string',
		'email_opt_in' => 'boolean',
		'opt_in'       => 'boolean?'
	);

}

// By contact id, the order a sync resumes in.
function api_contact_groups_members($params) {

	$group = api_contact_group_load_or_fail($params['id']);

	$id = (int)$group['id'];

	$where = array("contacts_contact_groups_xref.contact_group_id = '" . $id . "'");

	if (isset($params['email']) && $params['email'] !== '') {

		$where[] = pg_email_address_sql('contacts.email_address', pg_email_address_from_query($params['email']));

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "contacts.id > '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT DISTINCT contacts.id, contacts.first_name, contacts.last_name, contacts.email_address,
			contacts.company, contacts.opt_in AS contact_opt_in, opt_in.opt_in AS group_opt_in
		FROM contacts_contact_groups_xref
		INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
		LEFT JOIN opt_in ON opt_in.contact_id = contacts_contact_groups_xref.contact_id
			AND opt_in.contact_group_id = contacts_contact_groups_xref.contact_group_id
		WHERE " . implode(' AND ', $where) . "
		ORDER BY contacts.id ASC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$subscription = ((int)$group['email_subscription'] === 1);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_contact_group_member_present($row, $subscription);

	}

	api_ok_list($out, $limit, $next);

}

// The positive, distinct ids out of a list as it arrived.
function api_contact_group_ids_from($raw) {

	$ids = array();

	foreach ((array)$raw as $value) {

		$value = (int)$value;

		if (($value > 0) && !in_array($value, $ids, true)) {

			$ids[] = $value;

		}

	}

	return $ids;

}

// Members in and out, as the contact screen ticks a group. Taking a contact
// out keeps its opt-in row, as that screen does, so a contact who opted out
// and is put back stays opted out unless opt_in=true is sent. Who actually
// moved is announced as contact_group.members_changed; a choice written for a
// member already there is not a move. The check and the write are the ones a
// change proposed in the Workspace makes (includes/fn/contacts.php).
function api_contact_groups_members_update($params) {

	$app = api_current_app();

	$group = api_contact_group_load_or_fail($params['id']);

	$id = (int)$group['id'];

	api_contact_group_hand_or_fail($id);

	$add = api_contact_group_ids_from(array_key_exists('add', $params) ? $params['add'] : array());

	$remove = api_contact_group_ids_from(array_key_exists('remove', $params) ? $params['remove'] : array());

	$checked = pg_contact_group_members_check($app['owner'], $id, $add, $remove);

	if ($checked['error'] !== '') {

		api_fail_validation($checked['error'], $checked['field']);

	}

	$changes = $checked['changes'];

	$opt_in = pg_contact_group_opt_in_choice(isset($params['opt_in']) ? $params['opt_in'] : null, $group['email_subscription'], $add);

	$opt_in_updated = ($opt_in === null) ? 0 : count($add);

	api_dry_run_stop('updated', 'contact_group', array(
		'id'             => $id,
		'added'          => count($changes['add']),
		'removed'        => count($changes['remove']),
		'opt_in_updated' => $opt_in_updated
	));

	if (!pg_contact_group_members_write($group, $changes, $add, $opt_in)) {

		api_fail_server();

	}

	if (!empty($changes['add']) || !empty($changes['remove']) || ($opt_in !== null)) {

		log_activity(lang(array(
			'string' => 'Members of contact group ({var:1}) were changed through the API by the application {var:2} (key {var:3}).',
			'vars'   => array($group['name'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

	}

	$counts = api_contact_group_member_counts(array($id));

	$out = api_contact_group_present($group, $counts[$id], api_contact_group_may_rules($app['owner']));

	$out['added'] = count($changes['add']);

	$out['removed'] = count($changes['remove']);

	$out['opt_in_updated'] = $opt_in_updated;

	api_ok($out);

}
