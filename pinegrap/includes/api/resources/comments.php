<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Comments: what visitors wrote under pages, form records, products and
// events, and the moderation the comments screen does with it.
//
// A comment is published, held for moderation (pending) or scheduled to be
// published at a time. Moderation here is the comments screen's: publish or
// hold it, feature it, remove it. The words are the visitor's and are not
// rewritten through the API.
//
// Publishing one does what the screen does when it publishes: the people
// watching the page, and the person who submitted the form record the comment
// is about (unless they wrote it), get their e-mail. Publishing, holding or
// removing a comment about a form record brings the record's comment count
// up to date for the form lists. This is the same on a form item view page
// and on a page built in the visual designer that shows the record: the
// comment's own item decides, not the page type (includes/fn/comments.php).
//
// A reply names the comment it answers in parent_id: null for a comment that
// answers none, and for a reply whose comment was removed, which then reads
// as a comment of its own. Removing a comment never removes its replies. The
// list can be narrowed to the comments that answer none, or to the replies
// to one comment.
//
// verified says the comment is a product review from a verified purchase
// (comments.verified_order_id, includes/fn/reviews.php); store_reply is the
// store's answer under it, written on the moderation screen. Both columns
// arrive with 11.0.14 and read as none before it.
//
// like_count is how many signed-in members like the comment
// (includes/fn/comment_likes.php): read only, never written here, 0 before
// 11.0.330.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

function api_comment_select() {

	// comments.parent_id arrives with an upgrade (2026.11.0, 11.0.31), so it
	// is named only when it is there, as api_page_select() does: selecting a
	// column that does not exist is a failed query. The parent is joined so a
	// reply whose comment was removed has no row there and reads as a
	// comment that answers none.
	$replies = pg_comment_replies_ready();

	return "SELECT " . (pg_reviews_ready() ? 'comments.verified_order_id,' : '0 AS verified_order_id,') . "
			" . (pg_review_replies_ready() ? 'comments.seller_reply, comments.seller_reply_at,' : "'' AS seller_reply, 0 AS seller_reply_at,") . "
			comments.id, comments.page_id, comments.item_id, comments.item_type, comments.name,
			comments.message, comments.rating, comments.published, comments.publish_date_and_time,
			comments.publish_cancel, comments.featured, comments.file_id, comments.created_user_id,
			comments.created_timestamp, comments.last_modified_timestamp,
			" . ($replies ? 'COALESCE(parent_comment.id, 0) AS parent_id,' : '0 AS parent_id,') . "
			" . (pg_product_questions_ready() ? 'comments.kind, comments.answer_of,' : "'comment' AS kind, 0 AS answer_of,") . "
			" . (pg_comment_likes_ready() ? 'comments.like_count,' : '0 AS like_count,') . "
			page.page_name, page.page_type, page.comments_submitter_email_page_id,
			page.comments_watcher_email_page_id,
			files.name AS file_name
		FROM comments
		LEFT JOIN page ON page.page_id = comments.page_id
		LEFT JOIN files ON files.id = comments.file_id"
		. ($replies ? "
		LEFT JOIN comments AS parent_comment ON parent_comment.id = comments.parent_id" : '');

}

// The comment a row answers, or null when it answers none (the select gives
// 0 for that, and for a reply whose comment was removed).
function api_comment_parent_value($row) {

	$id = (isset($row['parent_id']) && is_scalar($row['parent_id'])) ? (int)$row['parent_id'] : 0;

	return ($id > 0) ? $id : null;

}

// The condition of the list's parent_id filter: 0 asks for the comments that
// answer none (a reply whose comment was removed counts as one), an id for
// the replies to that comment. Before the column exists every comment
// answers none, so 0 needs no condition and an id matches nothing ('0').
function api_comment_parent_filter($parent_id, $ready) {

	$id = (int)$parent_id;

	if (!$ready) {

		return ($id > 0) ? '0' : '';

	}

	return ($id > 0)
		? "((comments.parent_id = '" . $id . "') AND (parent_comment.id IS NOT NULL))"
		: '(parent_comment.id IS NULL)';

}

// No schedule is written as the zero date.
function api_comment_scheduled_at($row) {

	$value = (string)$row['publish_date_and_time'];

	if (($value === '') || (strpos($value, '0000-00-00') === 0)) {

		return 0;

	}

	$unix = strtotime($value);

	return ($unix > 0) ? $unix : 0;

}

function api_comment_status($row) {

	if ((int)$row['published'] === 1) {

		return 'published';

	}

	return (api_comment_scheduled_at($row) > 0) ? 'scheduled' : 'pending';

}

// The review part of a comment: verified, store_reply, store_reply_at. A
// reply's time means nothing without its words.
function api_comment_review_values($row) {

	$reply = isset($row['seller_reply']) ? (string)$row['seller_reply'] : '';

	return array(
		'verified'       => (isset($row['verified_order_id']) && is_scalar($row['verified_order_id']) && ((int)$row['verified_order_id'] > 0)),
		'store_reply'    => ($reply !== '') ? $reply : null,
		'store_reply_at' => ($reply !== '') ? api_time(isset($row['seller_reply_at']) ? $row['seller_reply_at'] : 0) : null
	);

}

// What a comment is (includes/fn/product_questions.php): 'comment', a
// product 'question' or the staff 'answer' to one. Anything else, and every
// comment before 11.0.148, reads as 'comment'.
function api_comment_kind($row) {

	$kind = (isset($row['kind']) && is_string($row['kind'])) ? $row['kind'] : '';

	return in_array($kind, array('question', 'answer'), true) ? $kind : 'comment';

}

function api_comment_present($row) {

	$scheduled = api_comment_scheduled_at($row);

	$review = api_comment_review_values($row);

	$status = api_comment_status($row);

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	return array(
		'id'              => (int)$row['id'],
		'page_id'         => (int)$row['page_id'],
		'page_name'       => isset($row['page_name']) ? (string)$row['page_name'] : null,
		'item_type'       => ((string)$row['item_type'] !== '') ? (string)$row['item_type'] : null,
		'item_id'         => ((int)$row['item_id'] > 0) ? (int)$row['item_id'] : null,
		'parent_id'       => api_comment_parent_value($row),
		'kind'            => api_comment_kind($row),
		'answer_of'       => ((api_comment_kind($row) === 'answer') && ((int)($row['answer_of'] ?? 0) > 0)) ? (int)$row['answer_of'] : null,
		'name'            => (string)$row['name'],
		'message'         => (string)$row['message'],
		'rating'          => ((int)$row['rating'] > 0) ? (int)$row['rating'] : null,
		'verified'        => $review['verified'],
		'store_reply'     => $review['store_reply'],
		'store_reply_at'  => $review['store_reply_at'],
		'status'          => $status,
		'publish_at'      => ($status === 'scheduled') ? api_time($scheduled) : null,
		'cancel_if_newer' => ($status === 'scheduled') && ((int)$row['publish_cancel'] === 1),
		'featured'        => ((int)$row['featured'] === 1),
		'like_count'      => max(0, (int)($row['like_count'] ?? 0)),
		'file_url'        => ((string)$row['file_name'] !== '') ? $base . encode_url_path($row['file_name']) : null,
		'user_id'         => ((int)$row['created_user_id'] > 0) ? (int)$row['created_user_id'] : null,
		'created_at'      => api_time($row['created_timestamp']),
		'created_at_unix' => (int)$row['created_timestamp'],
		'updated_at'      => api_time($row['last_modified_timestamp']),
		'updated_at_unix' => (int)$row['last_modified_timestamp']
	);

}

function api_comment_schema() {

	return array(
		'id'              => 'integer',
		'page_id'         => 'integer',
		'page_name'       => 'string?',
		'item_type'       => 'string?',
		'item_id'         => 'integer?',
		'parent_id'       => 'integer?',
		'kind'            => 'string',
		'answer_of'       => 'integer?',
		'name'            => 'string',
		'message'         => 'string',
		'rating'          => 'integer?',
		'verified'        => 'boolean',
		'store_reply'     => 'string?',
		'store_reply_at'  => 'datetime?',
		'status'          => 'string',
		'publish_at'      => 'datetime?',
		'cancel_if_newer' => 'boolean',
		'featured'        => 'boolean',
		'like_count'      => 'integer',
		'file_url'        => 'string?',
		'user_id'         => 'integer?',
		'created_at'      => 'datetime?',
		'created_at_unix' => 'integer',
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer'
	);

}

function api_comment_load_or_fail($id) {

	// A reply to a form submission is answered as a comment that does not
	// exist: the API never shows or changes one.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

	$row = api_row(api_comment_select() . " WHERE comments.id = '" . (int)$id . "' AND " . pg_form_reply_out_sql() . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Comment'));

	}

	return $row;

}

// Newest first.
function api_comments_list($params) {

	// A reply to a form submission is never listed.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

	$where = array(pg_form_reply_out_sql());

	if (isset($params['page_id'])) {

		$where[] = "comments.page_id = '" . (int)$params['page_id'] . "'";

	}

	if (isset($params['item_type'])) {

		$where[] = "comments.item_type = '" . escape($params['item_type'] === 'page' ? '' : $params['item_type']) . "'";

	}

	if (isset($params['item_id'])) {

		$where[] = "comments.item_id = '" . (int)$params['item_id'] . "'";

	}

	if (isset($params['parent_id'])) {

		$filter = api_comment_parent_filter($params['parent_id'], pg_comment_replies_ready());

		if ($filter !== '') {

			$where[] = $filter;

		}

	}

	if (isset($params['status']) && ($params['status'] !== 'all')) {

		$zero = "(comments.publish_date_and_time = '0000-00-00 00:00:00' OR comments.publish_date_and_time IS NULL)";

		switch ($params['status']) {

			case 'published':
				$where[] = "comments.published = '1'";
				break;

			case 'pending':
				$where[] = "comments.published = '0' AND " . $zero;
				break;

			case 'scheduled':
				$where[] = "comments.published = '0' AND NOT " . $zero;
				break;

		}

	}

	if (isset($params['featured'])) {

		$where[] = "comments.featured = '" . ($params['featured'] ? '1' : '0') . "'";

	}

	// Before 11.0.148 every comment is kind comment.
	if (isset($params['kind'])) {

		$where[] = pg_product_questions_ready()
			? "comments.kind = '" . escape($params['kind']) . "'"
			: (($params['kind'] === 'comment') ? '1' : '0');

	}

	// Before 11.0.14 no comment is a verified purchase.
	if (isset($params['verified'])) {

		$where[] = pg_reviews_ready()
			? pg_review_verified_filter_sql($params['verified'] ? 'yes' : 'no')
			: ($params['verified'] ? '0' : '1');

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$q = escape(escape_like($params['q']));

		$where[] = "(comments.name LIKE '%" . $q . "%' OR comments.message LIKE '%" . $q . "%')";

	}

	if (isset($params['created_since'])) {

		$where[] = "comments.created_timestamp >= '" . (int)$params['created_since'] . "'";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "comments.id < '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_comment_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY comments.id DESC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_comment_present($row);

	}

	api_ok_list($out, $limit, $next);

}

function api_comments_get($params) {

	api_ok(api_comment_present(api_comment_load_or_fail($params['id'])));

}

function api_comments_update($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$row = api_comment_load_or_fail($id);

	$set = array();

	$was_published = ((int)$row['published'] === 1);

	$publishing = false;

	if (isset($params['published'])) {

		if ($params['published']) {

			$set['published'] = '1';
			$publishing = !$was_published;

		} else {

			$set['published'] = '0';

		}

		// Either way the schedule is over: published now, or held until a
		// person publishes it.
		$set['publish_date_and_time'] = '';
		$set['publish_cancel'] = '0';

	}

	if (isset($params['featured'])) {

		$set['featured'] = $params['featured'] ? '1' : '0';

	}

	if (empty($set)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// The record's submitter is mailed about someone else's comment only
	// (includes/fn/comments.php). A read, so it runs before the dry run stops.
	$record_id = pg_comment_record_id($row['item_type'], $row['item_id']);

	$submitter_user_id = ($record_id > 0) ? (int)api_value("SELECT user_id FROM forms WHERE id = '" . $record_id . "'") : 0;

	$mail_submitter = pg_comment_submitter_mail_due($row['item_type'], $row['item_id'], $row['comments_submitter_email_page_id'], $row['created_user_id'], $submitter_user_id);

	api_dry_run_stop('updated', 'comment', array(
		'id'      => $id,
		'page_id' => (int)$row['page_id'],
		'changes' => array_keys($set),
		'emails'  => $publishing && (((int)$row['comments_watcher_email_page_id'] > 0) || $mail_submitter)
	));

	$sql = array();

	foreach ($set as $column => $value) {

		$sql[] = $column . " = '" . escape($value) . "'";

	}

	api_exec("UPDATE comments SET " . implode(', ', $sql) . ",
			last_modified_user_id = '" . (int)$app['owner']['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "'");

	log_activity(lang(array(
		'string' => 'A comment on page ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['page_name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	if (isset($set['published'])) {

		// A form record's comment count and newest comment, read by the form
		// lists. Rebuilt before the e-mails below, whose subject reads them.
		pg_comment_refresh_record_info((int)$row['page_id'], (string)$row['item_type'], (int)$row['item_id']);

		// A review published or held back moves its product's rating
		// (includes/fn/reviews.php).
		pg_review_comment_changed((string)$row['item_type'], (int)$row['item_id']);

	}

	// What the comments screen sends when it publishes a comment.
	if ($publishing) {

		if ($mail_submitter) {

			send_comment_email_to_custom_form_submitter($id);

		}

		if ((int)$row['comments_watcher_email_page_id'] > 0) {

			send_comment_email_to_watchers($id);

		}

		// A product question or its answer: the asker hears of the answer.
		pg_product_question_published($id);

	}

	api_ok(api_comment_present(api_comment_load_or_fail($id)));

}

// What writing this text as a question's staff answer does: 'added' when
// it has none, 'changed' or 'unchanged' when it has one, 'removed' for an
// empty text over an answer and 'unchanged' for an empty text over none.
// The text is cut as pg_product_question_answer_save() cuts it. Pure.
function api_comment_answer_outcome($current, $text) {

	$text = pg_product_question_answer_text($text);

	$has = is_string($current);

	if ($text === '') {

		return $has ? 'removed' : 'unchanged';

	}

	if (!$has) {

		return 'added';

	}

	return ($current === $text) ? 'unchanged' : 'changed';

}

// What POST /comments/{id}/answer answers.
function api_comment_answer_schema() {

	return array(
		'question_id' => 'integer',
		'result'      => 'string',
		'answer'      => 'Comment?'
	);

}

// The staff answer to a product question, as the Answer box of the comment
// screen writes it: under the key owner's name, published at once, an empty
// text removes it. The asker is mailed when an answer is first written.
// comments:write is held by roles 0 to 2 only, who may edit every folder, so
// the screen's folder check has no row to narrow here.
function api_comments_answer($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	if (!pg_product_questions_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$row = api_comment_load_or_fail($id);

	if (api_comment_kind($row) !== 'question') {

		api_fail(409, 'not_a_question', lang('Only a product question can be answered here.'), 'id');

	}

	$state = pg_product_question_state($id);

	$current = is_array($state['answer']) ? (string)$state['answer']['message'] : null;

	$result = api_comment_answer_outcome($current, $params['text']);

	// Whether the asker would be mailed: pg_product_question_answer_mail()'s
	// rule, read before the dry run stops.
	$asker = (int)$row['created_user_id'];

	$asker_email = ($asker > 0) ? (string)api_value("SELECT user_email FROM user WHERE user_id = '" . $asker . "'") : '';

	api_dry_run_stop($result, 'comment_answer', array(
		'question_id' => $id,
		'page_id'     => (int)$row['page_id'],
		'answer_id'   => is_array($state['answer']) ? (int)$state['answer']['id'] : null,
		'email'       => ($result === 'added') && pg_product_question_answer_mail_due(
			$row, array('published' => '1', 'created_user_id' => (int)$app['owner']['id']), $asker_email)
	));

	if ($result !== 'unchanged') {

		$saved = pg_product_question_answer_save($id, $params['text'], (int)$app['owner']['id'], (string)$app['owner']['username']);

		if ($saved === '') {

			api_fail_server();

		}

		// The asker hears of a new answer once, as from the screen.
		if ($saved === 'added') {

			pg_product_question_answer_mail($id);

		}

		log_activity(lang(array(
			'string' => 'The answer to a product question on page ({var:1}) was saved through the API by the application {var:2} (key {var:3}).',
			'vars'   => array((string)$row['page_name'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

	}

	$after = pg_product_question_state($id);

	api_ok(array(
		'question_id' => $id,
		'result'      => $result,
		'answer'      => is_array($after['answer']) ? api_comment_present(api_comment_load_or_fail((int)$after['answer']['id'])) : null
	));

}

// As on the comments screen: the attachment goes with it unless another
// comment shares the file (duplicated pages copy their comments), and so
// does the panel notification about it.
function api_comments_delete($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$row = api_comment_load_or_fail($id);

	$file_id = (int)$row['file_id'];

	$file_name = (string)$row['file_name'];

	$drop_file = ($file_id > 0) && ($file_name !== '')
		&& ((int)api_value("SELECT COUNT(*) FROM comments WHERE file_id = '" . $file_id . "' AND id <> '" . $id . "'") === 0);

	api_dry_run_stop('deleted', 'comment', array('id' => $id, 'page_id' => (int)$row['page_id'], 'file_deleted' => $drop_file));

	if ($drop_file) {

		api_exec("DELETE FROM files WHERE id = '" . $file_id . "'");

		@unlink(FILE_DIRECTORY_PATH . '/' . $file_name);

	}

	api_exec("DELETE FROM comments WHERE id = '" . $id . "'");

	pg_comment_likes_forget_ids(array($id));

	// Its bell rows and their read marks go with it.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
	pg_notification_delete_for_record('comment_id', $id);

	// A question goes with its staff answers, as on the comments screen.
	if (api_comment_kind($row) === 'question') {

		pg_product_question_delete_answers($id);

	}

	pg_comment_refresh_record_info((int)$row['page_id'], (string)$row['item_type'], (int)$row['item_id']);

	pg_review_comment_changed((string)$row['item_type'], (int)$row['item_id']);

	log_activity(lang(array(
		'string' => 'A comment on page ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['page_name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true));

}
