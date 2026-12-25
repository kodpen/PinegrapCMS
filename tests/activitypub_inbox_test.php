<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ActivityPub inbox (includes/fn/activitypub_inbox.php): each
 * activity Mastodon delivers (tests/fixtures/activitypub/) read into its
 * actions, a replayed delivery planning the same idempotent actions, the
 * key-to-actor check, blocks by actor and domain, and the follower row read
 * from Mastodon's actor document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_inbox.php');

function ap_inbox_test_fixture($name)
{
	return json_decode(file_get_contents(dirname(__FILE__) . '/fixtures/activitypub/' . $name), true);
}

function ap_inbox_test_site()
{
	return array(
		'base'               => 'https://blog.example/',
		'host'               => 'blog.example',
		'handle'             => 'news',
		'name'               => 'Example News',
		'summary'            => '',
		'type'               => 'Organization',
		'icon'               => '',
		'public_key'         => '',
		'software_directory' => 'pinegrap',
		'version'            => '2026.11.0',
		'followers'          => 0,
	);
}

function ap_inbox_test_mastodon_key($key_id, $fresh)
{
	return pg_ap_key_from_document(ap_inbox_test_fixture('mastodon_actor.json'), $key_id);
}

function test_ap_inbox_follow_is_accepted()
{
	$follow = ap_inbox_test_fixture('follow.json');
	$plan = pg_ap_inbox_plan($follow, ap_inbox_test_site());

	pg_assert_same(1, count($plan));
	pg_assert_same('follow', $plan[0]['do']);
	pg_assert_same('https://mastodon.example/users/alice', $plan[0]['actor']);

	$accept = $plan[0]['accept'];
	pg_assert_same('Accept', $accept['type']);
	pg_assert_same('https://blog.example/@news', $accept['actor']);
	pg_assert_same($follow['id'], $accept['object']['id']);
	pg_assert_same('Follow', $accept['object']['type']);
	pg_assert_same('https://mastodon.example/users/alice', $accept['object']['actor']);
	pg_assert_same('https://blog.example/@news', $accept['object']['object']);
	pg_assert_same(0, strpos($accept['id'], 'https://blog.example/@news#accepts/'));
}

function test_ap_inbox_replayed_follow_plans_the_same_accept()
{
	$follow = ap_inbox_test_fixture('follow.json');

	pg_assert_same(pg_ap_inbox_plan($follow, ap_inbox_test_site()), pg_ap_inbox_plan($follow, ap_inbox_test_site()));
}

function test_ap_inbox_follow_of_another_actor_is_ignored()
{
	$follow = ap_inbox_test_fixture('follow.json');
	$follow['object'] = 'https://blog.example/@someone';
	$plan = pg_ap_inbox_plan($follow, ap_inbox_test_site());

	pg_assert_same('ignore', $plan[0]['do']);
}

function test_ap_inbox_undo_follow()
{
	$plan = pg_ap_inbox_plan(ap_inbox_test_fixture('undo_follow.json'), ap_inbox_test_site());

	pg_assert_same(array(array('do' => 'unfollow', 'actor' => 'https://mastodon.example/users/alice')), $plan);
}

function test_ap_inbox_undo_of_another_actors_follow_is_ignored()
{
	$undo = ap_inbox_test_fixture('undo_follow.json');
	$undo['object']['actor'] = 'https://mastodon.example/users/bob';
	$plan = pg_ap_inbox_plan($undo, ap_inbox_test_site());

	pg_assert_same('ignore', $plan[0]['do']);
}

function test_ap_inbox_undo_of_a_follow_of_another_account_is_ignored()
{
	// Alice's server sends this to the account she stops following; signed,
	// it may be passed on to this inbox, where she still follows the site.
	$undo = ap_inbox_test_fixture('undo_follow.json');
	$undo['object']['object'] = 'https://mastodon.example/users/bob';

	pg_assert_same('ignore', pg_ap_inbox_plan($undo, ap_inbox_test_site())[0]['do']);

	// One that names the Follow by its id alone is still taken.
	$undo = ap_inbox_test_fixture('undo_follow.json');
	unset($undo['object']['object']);
	pg_assert_same('unfollow', pg_ap_inbox_plan($undo, ap_inbox_test_site())[0]['do']);
}

function test_ap_inbox_like_and_announce_are_reactions()
{
	$like = pg_ap_inbox_plan(ap_inbox_test_fixture('like.json'), ap_inbox_test_site());
	pg_assert_same(array(array(
		'do'       => 'react',
		'kind'     => 'like',
		'actor'    => 'https://mastodon.example/users/alice',
		'object'   => 'https://blog.example/news/first-post',
		'activity' => 'https://mastodon.example/users/alice#likes/5678',
	)), $like);

	$announce = pg_ap_inbox_plan(ap_inbox_test_fixture('announce.json'), ap_inbox_test_site());
	pg_assert_same('react', $announce[0]['do']);
	pg_assert_same('announce', $announce[0]['kind']);
	pg_assert_same('https://blog.example/news/first-post', $announce[0]['object']);
}

function test_ap_inbox_reaction_to_another_object_is_ignored()
{
	$like = ap_inbox_test_fixture('like.json');
	$like['object'] = 'https://elsewhere.example/post/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do']);

	// A look-alike host that only starts with the site's name.
	$like['object'] = 'https://blog.example.evil/news/first-post';
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do']);

	$like['object'] = 'https://blog.example/@news';
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do']);
}

function test_ap_inbox_reaction_key_is_one_per_actor_kind_and_object()
{
	$actor = 'https://mastodon.example/users/alice';
	$object = 'https://blog.example/news/first-post';

	pg_assert_same(pg_ap_reaction_key('like', $actor, $object), pg_ap_reaction_key('like', $actor, $object));
	pg_assert_true(pg_ap_reaction_key('like', $actor, $object) !== pg_ap_reaction_key('announce', $actor, $object));
	pg_assert_same(40, strlen(pg_ap_reaction_key('like', $actor, $object)));
}

function test_ap_inbox_undo_like()
{
	$plan = pg_ap_inbox_plan(ap_inbox_test_fixture('undo_like.json'), ap_inbox_test_site());

	pg_assert_same(array(array(
		'do'       => 'unreact',
		'kind'     => 'like',
		'actor'    => 'https://mastodon.example/users/alice',
		'object'   => 'https://blog.example/news/first-post',
		'activity' => 'https://mastodon.example/users/alice#likes/5678',
	)), $plan);

	// An Undo that names the activity by its id alone still finds it.
	$undo = ap_inbox_test_fixture('undo_like.json');
	$undo['object'] = 'https://mastodon.example/users/alice#likes/5678';
	$plan = pg_ap_inbox_plan($undo, ap_inbox_test_site());
	pg_assert_same('unreact', $plan[0]['do']);
	pg_assert_same('', $plan[0]['kind']);
	pg_assert_same('https://mastodon.example/users/alice#likes/5678', $plan[0]['activity']);
}

function test_ap_inbox_undo_that_names_no_activity_is_ignored()
{
	// Without the undone activity's id, or its kind and object, nothing
	// names one reaction: the sender's reactions stored without an id would
	// all match an empty id.
	$undo = ap_inbox_test_fixture('undo_like.json');
	unset($undo['object']);
	pg_assert_same('ignore', pg_ap_inbox_plan($undo, ap_inbox_test_site())[0]['do'], 'no object');

	$undo = ap_inbox_test_fixture('undo_like.json');
	$undo['object'] = array('type' => 'Like');
	pg_assert_same('ignore', pg_ap_inbox_plan($undo, ap_inbox_test_site())[0]['do'], 'a Like with neither id nor object');

	// A Like without an id but with its object is found by its key.
	$undo = ap_inbox_test_fixture('undo_like.json');
	unset($undo['object']['id']);
	$plan = pg_ap_inbox_plan($undo, ap_inbox_test_site());
	pg_assert_same('unreact', $plan[0]['do']);
	pg_assert_same('', $plan[0]['activity']);
}

function test_ap_inbox_delete_of_the_actor()
{
	$plan = pg_ap_inbox_plan(ap_inbox_test_fixture('delete_actor.json'), ap_inbox_test_site());

	pg_assert_same(array(array('do' => 'actor_gone', 'actor' => 'https://mastodon.example/users/alice')), $plan);
}

function test_ap_inbox_delete_of_a_note()
{
	$plan = pg_ap_inbox_plan(ap_inbox_test_fixture('delete_note.json'), ap_inbox_test_site());

	pg_assert_same('note_deleted', $plan[0]['do']);
	pg_assert_same('https://mastodon.example/users/alice/statuses/113000000000000001', $plan[0]['object']);

	// Another server's object cannot be deleted by this actor.
	$delete = ap_inbox_test_fixture('delete_note.json');
	$delete['object']['id'] = 'https://other.example/notes/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($delete, ap_inbox_test_site())[0]['do']);
}

function test_ap_inbox_reply_is_handed_on()
{
	$create = ap_inbox_test_fixture('create_note.json');
	$plan = pg_ap_inbox_plan($create, ap_inbox_test_site());

	pg_assert_same('reply', $plan[0]['do']);
	pg_assert_same('https://mastodon.example/users/alice', $plan[0]['actor']);
	pg_assert_same($create['object']['id'], $plan[0]['note']['id']);
}

function test_ap_inbox_reply_whose_note_lives_on_another_server_is_ignored()
{
	// A Delete is taken only from the note's own server, so a note stored
	// under another server's address could never be removed by its writer.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['id'] = 'https://other.example/notes/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do']);

	$create = ap_inbox_test_fixture('create_note.json');
	unset($create['object']['id']);
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'no id');
}

function test_ap_inbox_reply_not_addressed_to_the_public_is_ignored()
{
	// A direct message ("mentioned people only") to the site: only the
	// site's actor is addressed. Stored, it would be shown on the page.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['to'] = $create['object']['to'] = array('https://blog.example/@news');
	$create['cc'] = $create['object']['cc'] = array();
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'direct');

	// Followers only: the followers collection and the mention, no Public.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['to'] = $create['object']['to'] = array('https://mastodon.example/users/alice/followers');
	$create['cc'] = $create['object']['cc'] = array('https://blog.example/@news');
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'followers only');

	// The note's own addressing decides, not the wrapping activity's.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['to'] = array('https://blog.example/@news');
	$create['object']['cc'] = array();
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'note not public');

	// Unlisted keeps Public in cc; the short forms name the same collection.
	foreach (array('https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public') as $public) {
		$create = ap_inbox_test_fixture('create_note.json');
		$create['to'] = $create['object']['to'] = array('https://mastodon.example/users/alice/followers');
		$create['cc'] = $create['object']['cc'] = array($public, 'https://blog.example/@news');
		pg_assert_same('reply', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'unlisted ' . $public);
	}

	// A single address instead of a list.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['to'] = 'https://www.w3.org/ns/activitystreams#Public';
	pg_assert_same('reply', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do'], 'string to');
}

function test_ap_inbox_note_that_answers_none_of_ours_is_ignored()
{
	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['inReplyTo'] = 'https://mastodon.example/users/bob/statuses/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do']);

	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['inReplyTo'] = null;
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do']);

	// A note attributed to someone other than the sender.
	$create = ap_inbox_test_fixture('create_note.json');
	$create['object']['attributedTo'] = 'https://mastodon.example/users/bob';
	pg_assert_same('ignore', pg_ap_inbox_plan($create, ap_inbox_test_site())[0]['do']);
}

function ap_inbox_test_update_note()
{
	$update = ap_inbox_test_fixture('create_note.json');
	$update['type'] = 'Update';
	$update['id'] = 'https://mastodon.example/users/alice/statuses/113000000000000001#updates/1';
	$update['object']['content'] = '<p>Great post, thanks! Fixed a typo.</p>';

	return $update;
}

function test_ap_inbox_edited_reply_is_handed_on()
{
	$update = ap_inbox_test_update_note();
	$plan = pg_ap_inbox_plan($update, ap_inbox_test_site());

	pg_assert_same('reply_updated', $plan[0]['do']);
	pg_assert_same('https://mastodon.example/users/alice', $plan[0]['actor']);
	pg_assert_same($update['object']['id'], $plan[0]['note']['id']);

	$inbox = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_inbox.php');
	pg_assert_contains('pg_ap_reply_updated($action[\'note\'], $action[\'actor\'], $site)', $inbox);
}

function test_ap_inbox_edited_reply_passes_the_checks_of_a_new_one()
{
	// Another writer's note, passed on by the sender.
	$update = ap_inbox_test_update_note();
	$update['object']['attributedTo'] = 'https://mastodon.example/users/bob';
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do'], 'another writer');

	$update = ap_inbox_test_update_note();
	$update['object']['id'] = 'https://other.example/notes/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do'], 'another server');

	$update = ap_inbox_test_update_note();
	$update['object']['to'] = array('https://blog.example/@news');
	$update['object']['cc'] = array();
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do'], 'not public');

	$update = ap_inbox_test_update_note();
	$update['object']['inReplyTo'] = 'https://mastodon.example/users/bob/statuses/1';
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do'], 'answers none of ours');

	$update = ap_inbox_test_update_note();
	$update['object']['type'] = 'Question';
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do'], 'not a note');
}

function test_ap_inbox_other_types_are_ignored()
{
	// A profile change is no edit of a reply.
	$update = array('id' => 'https://mastodon.example/users/alice#updates/1', 'type' => 'Update', 'actor' => 'https://mastodon.example/users/alice', 'object' => array('id' => 'https://mastodon.example/users/alice', 'type' => 'Person'));
	pg_assert_same('ignore', pg_ap_inbox_plan($update, ap_inbox_test_site())[0]['do']);

	pg_assert_same('ignore', pg_ap_inbox_plan(array('type' => 'Follow'), ap_inbox_test_site())[0]['do']);
}

function test_ap_inbox_signed_delivery_speaks_for_its_actor()
{
	$request = ap_inbox_test_fixture('signed_request.json');
	$verified = pg_ap_verify($request, array('now' => strtotime('2026-11-03 10:05:00 UTC'), 'key' => 'ap_inbox_test_mastodon_key'));
	$activity = json_decode($request['body'], true);

	pg_assert_true($verified['ok']);
	pg_assert_true(pg_ap_inbox_authorized($activity, $verified));

	$activity['actor'] = 'https://mastodon.example/users/bob';
	pg_assert_false(pg_ap_inbox_authorized($activity, $verified), 'a key of another actor');

	pg_assert_false(pg_ap_inbox_authorized(json_decode($request['body'], true), array('ok' => false, 'owner' => '', 'key_id' => '')), 'not verified');

	// No owner in the key document: the key id without its fragment.
	pg_assert_true(pg_ap_inbox_authorized(json_decode($request['body'], true), array('ok' => true, 'owner' => '', 'key_id' => 'https://mastodon.example/users/alice#main-key')));
}

function test_ap_inbox_replayed_request_outside_the_window_is_refused()
{
	$request = ap_inbox_test_fixture('signed_request.json');
	$verified = pg_ap_verify($request, array('now' => strtotime('2026-11-03 12:00:00 UTC'), 'key' => 'ap_inbox_test_mastodon_key'));

	pg_assert_false($verified['ok']);
}

function test_ap_inbox_blocks()
{
	$blocks = array(
		array('kind' => 'actor', 'value' => 'https://mastodon.example/users/bob'),
		array('kind' => 'domain', 'value' => 'spam.example'),
	);

	pg_assert_true(pg_ap_blocked('https://mastodon.example/users/bob', $blocks));
	pg_assert_true(pg_ap_blocked('https://mastodon.example/users/bob#main-key', $blocks), 'by the key id');
	pg_assert_false(pg_ap_blocked('https://mastodon.example/users/alice', $blocks));
	pg_assert_true(pg_ap_blocked('https://spam.example/users/x', $blocks));
	pg_assert_true(pg_ap_blocked('https://social.SPAM.example/users/x', $blocks), 'a subdomain');
	pg_assert_false(pg_ap_blocked('https://notspam.example/users/x', $blocks), 'not a suffix without a dot');
	pg_assert_false(pg_ap_blocked('', $blocks));

	// A host written with the root's trailing dot is the same host.
	pg_assert_true(pg_ap_blocked('https://spam.example./users/x', $blocks), 'a trailing dot');
	pg_assert_true(pg_ap_blocked('https://social.spam.example./users/x#main-key', $blocks), 'a subdomain with a trailing dot');
	pg_assert_same('spam.example', pg_ap_host('https://Spam.Example.:443/x'));
}

function test_ap_inbox_follower_from_mastodon_actor()
{
	$row = pg_ap_follower_from_document(ap_inbox_test_fixture('mastodon_actor.json'));

	pg_assert_same(array(
		'inbox'        => 'https://mastodon.example/users/alice/inbox',
		'shared_inbox' => 'https://mastodon.example/inbox',
		'name'         => 'Alice',
		'avatar'       => 'https://files.mastodon.example/accounts/avatars/alice.png',
	), $row);

	pg_assert_false(pg_ap_follower_from_document(array('id' => 'x', 'inbox' => 'http://plain.example/inbox')), 'no https inbox');
}

function test_ap_inbox_request_headers()
{
	$headers = pg_ap_request_headers(array(
		'HTTP_HOST'      => 'blog.example',
		'HTTP_SIGNATURE' => 'keyId="k"',
		'CONTENT_TYPE'   => 'application/activity+json',
		'REQUEST_URI'    => '/pinegrap/ap_inbox.php',
	));

	pg_assert_same(array('host' => 'blog.example', 'signature' => 'keyId="k"', 'content-type' => 'application/activity+json'), $headers);
}

function test_ap_inbox_unsigned_delete_needs_the_exact_stored_actor()
{
	$stored = array('https://mastodon.example/users/Alice', 'https://mastodon.example/users/bob');

	pg_assert_same(true, pg_ap_inbox_gone_actor_matches('https://mastodon.example/users/bob', $stored));
	pg_assert_same(false, pg_ap_inbox_gone_actor_matches('https://mastodon.example/users/alice', $stored));
	pg_assert_same(true, pg_ap_inbox_gone_actor_matches('https://MASTODON.example/users/bob', $stored), 'a host has no letter case');
	pg_assert_same(false, pg_ap_inbox_gone_actor_matches('https://mastodon.example/users/bob ', $stored));
	pg_assert_same(false, pg_ap_inbox_gone_actor_matches('', array('')));
	pg_assert_same(false, pg_ap_inbox_gone_actor_matches('https://mastodon.example/users/bob', array()));
}

function test_ap_inbox_exact_actor_condition_compares_bytes()
{
	pg_assert_same(
		array('actor_id = ?', array('https://mastodon.example/users/bob')),
		pg_ap_actor_condition('actor_id', 'https://mastodon.example/users/bob', false)
	);
	pg_assert_same(
		array('actor_id = ? AND CAST(actor_id AS BINARY) = CAST(? AS BINARY)', array('https://mastodon.example/users/bob', 'https://mastodon.example/users/bob')),
		pg_ap_actor_condition('actor_id', 'https://mastodon.example/users/bob', true)
	);
}

// Collects the PHP warnings and notices a call raises.
function ap_inbox_test_warnings($call)
{
	$warnings = array();
	set_error_handler(function ($level, $message) use (&$warnings) {
		$warnings[] = $message;

		return true;
	});

	try {
		$result = $call();
	} finally {
		restore_error_handler();
	}

	return array($result, $warnings);
}

function test_ap_inbox_a_type_given_as_a_list_raises_no_warning()
{
	// JSON-LD allows a type as a list; neither the plan nor the log line
	// may turn it into "Array".
	$activity = ap_inbox_test_fixture('undo_like.json');
	$activity['object']['type'] = array('Like', 'Other');

	list($plan, $warnings) = ap_inbox_test_warnings(function () use ($activity) {
		return pg_ap_inbox_plan($activity, ap_inbox_test_site());
	});
	pg_assert_same(array(), $warnings, 'plan of an Undo whose object type is a list');
	pg_assert_same('ignore', $plan[0]['do']);

	$activity = ap_inbox_test_fixture('like.json');
	$activity['type'] = array('Like');

	list($line, $warnings) = ap_inbox_test_warnings(function () use ($activity) {
		return pg_ap_inbox_log_line(202, $activity, 'https://mastodon.example/users/alice', array('ignored: type missing'));
	});
	pg_assert_same(array(), $warnings, 'log line of an activity whose type is a list');
	pg_assert_same('202 ? https://mastodon.example/users/alice: ignored: type missing', $line);
	pg_assert_same('', pg_ap_inbox_type($activity));
	pg_assert_same('Like', pg_ap_inbox_type(ap_inbox_test_fixture('like.json')));
}

function test_ap_inbox_log_line_is_bounded()
{
	$actor = 'https://mastodon.example/users/' . str_repeat('a', 5000);
	$line = pg_ap_inbox_log_line(202, ap_inbox_test_fixture('like.json'), $actor, array('like'));

	pg_assert_true(strlen($line) <= 1000, 'a long actor address is cut in the log');
	pg_assert_same(0, strpos($line, '202 Like https://mastodon.example/users/aaa'));
}

function test_ap_inbox_actor_block_matches_the_same_address_written_otherwise()
{
	$blocks = array(array('kind' => 'actor', 'value' => 'https://mastodon.example/users/bob'));

	pg_assert_true(pg_ap_blocked('https://Mastodon.Example/users/bob', $blocks), 'host case');
	pg_assert_true(pg_ap_blocked('https://mastodon.example./users/bob', $blocks), 'trailing dot');
	pg_assert_true(pg_ap_blocked('https://mastodon.example:443/users/bob#main-key', $blocks), 'default port');
	pg_assert_true(pg_ap_blocked('HTTPS://mastodon.example/users/bob', $blocks), 'scheme case');
	pg_assert_false(pg_ap_blocked('https://mastodon.example/users/Bob', $blocks), 'another letter case of the path is another account');
	pg_assert_false(pg_ap_blocked('https://mastodon.example/users/bobby', $blocks), 'another account');
	pg_assert_false(pg_ap_blocked('https://mastodon.example:8443/users/bob', $blocks), 'another port is another server');

	// A block typed with a capital host covers the address as servers send it.
	$typed = array(array('kind' => 'actor', 'value' => 'https://MASTODON.example:443/users/bob'));
	pg_assert_true(pg_ap_blocked('https://mastodon.example/users/bob', $typed), 'typed with capitals and the default port');
}

function test_ap_inbox_address_too_long_to_store_is_ignored()
{
	// ap_followers.actor_id and the ap_reactions columns hold 255
	// characters: a longer address was stored cut short, so its Undo and
	// the Delete of its actor never found the row again.
	$long = 'https://mastodon.example/users/' . str_repeat('a', 240);

	$follow = ap_inbox_test_fixture('follow.json');
	$follow['actor'] = $long;
	pg_assert_same('ignore', pg_ap_inbox_plan($follow, ap_inbox_test_site())[0]['do'], 'Follow');

	$like = ap_inbox_test_fixture('like.json');
	$like['actor'] = $long;
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do'], 'Like by a long actor');

	$like = ap_inbox_test_fixture('like.json');
	$like['id'] = 'https://mastodon.example/users/alice#likes/' . str_repeat('9', 240);
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do'], 'Like with a long id');

	$like = ap_inbox_test_fixture('like.json');
	$like['object'] = 'https://blog.example/' . str_repeat('p', 250);
	pg_assert_same('ignore', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do'], 'Like of a long object');

	// At the limit it is taken.
	$like = ap_inbox_test_fixture('like.json');
	$like['actor'] = substr($long, 0, 255);
	pg_assert_same('react', pg_ap_inbox_plan($like, ap_inbox_test_site())[0]['do'], 'at 255');
}
