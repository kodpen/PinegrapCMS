<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Replies to a form submission over the API: the Edit Submitted Form
 * screen's Reply card as two routes. POST …/reply e-mails the person who
 * sent the submission at once, through the card's own pg_form_reply_send(),
 * in the name of the person whose connection calls; GET …/replies lists what
 * the card lists.
 *
 * Sending is a scope of its own (forms:reply), never part of forms:write,
 * and only a person's connection (a devices session or an OAuth connection)
 * sends: an application key acts for its owner and never writes to someone
 * outside in their name. The person must also be one the card shows to: the
 * forms right and the form's folder, as the screen checks them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

require_once(dirname(__FILE__) . '/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

// Whether the owner is one the Reply card shows to: a role below User, or
// the forms right. The form's folder is the 404 of
// api_form_submission_owned(). Pure.
function api_form_reply_card_right($owner) {

	return is_array($owner)
		&& (((int)($owner['role'] ?? 3) < 3) || (($owner['manage_forms'] ?? false) == true));

}

// The refusal a key meets: the reply goes out in a person's name, so only
// that person's own connection sends it (the rule of ws_api_person_only()).
function api_form_reply_person_refusal() {

	return lang('Only the person, signed in on a device or through a connection, can send a reply; an application key cannot send it for them.');

}

// The answer to a refusal of pg_form_reply_check() or pg_form_reply_send(),
// by its code: array(status, error code, field). Pure.
function api_form_reply_failure($code) {

	switch ((string)$code) {

		case 'message':

			return array(422, 'validation_failed', 'message');

		case 'no_address':

			return array(409, 'no_address', null);

		case 'conversation':

			return array(409, 'conversation_on_site', null);

		case 'not_found':

			return array(404, 'not_found', null);

		case 'not_sent':

			return array(502, 'mail_not_sent', null);

	}

	// not_kept: the e-mail went; the row under the submission did not.
	return array(500, 'server_error', null);

}

// One reply as the card lists it: who wrote it is the account's name now,
// else the name kept on the row, else null. Pure.
function api_form_reply_present($row, $submission_id) {

	$name = (string)($row['created_username'] ?? '');

	if ($name === '') {

		$name = (string)($row['name'] ?? '');

	}

	return array(
		'id'            => (int)($row['id'] ?? 0),
		'submission_id' => (int)$submission_id,
		'message'       => (string)($row['message'] ?? ''),
		'user_id'       => ((int)($row['created_user_id'] ?? 0) > 0) ? (int)$row['created_user_id'] : null,
		'name'          => ($name !== '') ? $name : null,
		'sent_at'       => api_time($row['created_timestamp'] ?? 0)
	);

}

function api_form_reply_schema() {

	return array(
		'id'            => 'integer',
		'submission_id' => 'integer',
		'message'       => 'string',
		'user_id'       => 'integer?',
		'name'          => 'string?',
		'sent_at'       => 'datetime?'
	);

}

// GET /forms/{id}/submissions/{submission_id}/replies: newest first, one page.
function api_form_submission_replies($params) {

	api_form_submission_replies_for(api_current_app()['owner'], $params);

}

// api_form_submission_replies() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_submission_replies_for($owner, $params) {

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $owner);

	$out = array();

	foreach (pg_form_reply_rows($row['id']) as $reply) {

		$out[] = api_form_reply_present($reply, $row['id']);

	}

	api_ok_list($out, max(1, count($out)), null);

}

// POST /forms/{id}/submissions/{submission_id}/reply.
function api_form_submission_reply($params) {

	$app = api_current_app();

	if (!function_exists('api_current_device') || (api_current_device() === null)) {

		api_fail(403, 'forbidden', api_form_reply_person_refusal());

	}

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $app['owner']);

	if (!api_form_reply_card_right($app['owner'])) {

		api_fail(403, 'forbidden', lang('Only staff who manage this form\'s submissions can reply to one.'));

	}

	$message = pg_form_reply_message(isset($params['message']) ? $params['message'] : '');

	$check = pg_form_reply_check($row['id'], $message);

	if ($check['code'] !== '') {

		$failure = api_form_reply_failure($check['code']);

		api_fail($failure[0], $failure[1], $check['text'], $failure[2]);

	}

	api_dry_run_stop('send', 'form_reply', array(
		'to'      => pg_comments_mask_email($check['to']),
		'subject' => $check['subject']
	));

	$text = pg_form_reply_send($row['id'], (int)$app['owner']['id'], $message, $outcome);

	if ($text !== '') {

		$failure = api_form_reply_failure($outcome['code']);

		api_fail($failure[0], $failure[1], $text, $failure[2]);

	}

	$written = null;

	foreach (pg_form_reply_rows($row['id']) as $reply) {

		if ((int)$reply['id'] === (int)$outcome['id']) {

			$written = $reply;

			break;

		}

	}

	api_ok(api_form_reply_present(is_array($written) ? $written : array('id' => $outcome['id'], 'message' => $message, 'created_user_id' => $app['owner']['id'], 'created_timestamp' => time()), $row['id']), 201);

}
