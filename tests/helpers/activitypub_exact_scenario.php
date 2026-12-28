<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What activitypub_exact_run.php does with the four tables, printed as one
 * JSON object: each list holds a table's addresses after a step.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$site = array('base' => 'https://blog.test/', 'handle' => 'blog', 'software_directory' => 'pinegrap');
$object = 'https://blog.test/post';
$accounts = array('https://a.test/u/bob', 'https://a.test/u/Bob', 'https://a.test/u/jose', 'https://a.test/u/josé');
$capitals = 'https://A.Test/u/Bob';
$rows = function ($table, $column) {
	$found = array();

	for ($result = db_q("SELECT $column AS a FROM $table ORDER BY id"); $row = (function_exists('test_fetch') ? test_fetch($result) : mysqli_fetch_assoc($result));) {
		$found[] = str_replace('https://a.test/u/', '', $row['a']);
	}

	return $found;
};
$act = function ($do, $actor, $more = array()) use ($site) {
	pg_ap_inbox_apply(array(array('do' => $do, 'actor' => $actor, 'accept' => array('id' => 'accept')) + $more), $site);
};
$out = array();

foreach ($accounts as $actor) {
	$act('follow', $actor);
	$act('react', $actor, array('kind' => 'like', 'object' => $object, 'activity' => 'like'));
}

// The same account again, its host in capitals.
$act('follow', $capitals);
$act('react', $capitals, array('kind' => 'like', 'object' => $object, 'activity' => 'like'));

$out['followers'] = $rows('ap_followers', 'actor_id');
$out['reactions'] = $rows('ap_reactions', 'actor_id');
$out['outbox'] = $rows('ap_outbox', 'inbox');

$act('unfollow', $capitals);
$act('unfollow', 'https://a.test/u/jose');
$act('unreact', $capitals, array('kind' => '', 'object' => '', 'activity' => 'like'));
$act('unreact', 'https://a.test/u/jose', array('kind' => '', 'object' => '', 'activity' => 'like'));
$out['followers_left'] = $rows('ap_followers', 'actor_id');
$out['reactions_left'] = $rows('ap_reactions', 'actor_id');

$act('follow', 'https://a.test/u/Bob');
$act('follow', 'https://a.test/u/jose');
db_q("UPDATE ap_outbox SET state = 'failed'");

foreach (array('https://A.TEST/u/bob', 'https://a.test/u/Bob', 'https://a.test/u/Bob', 'https://a.test/u/jose') as $value) {
	$blocked = pg_ap_block_add('actor', $value);
	$out['blocked'][] = array($blocked['ok'], $blocked['written']);
}

$out['blocks'] = $rows('ap_blocks', 'value');
$out['followers_unblocked'] = $rows('ap_followers', 'actor_id');
$out['reactions_unblocked'] = $rows('ap_reactions', 'actor_id');
$out['outbox_unblocked'] = $rows('ap_outbox', 'inbox');
$out['refused'] = array(pg_ap_blocked($capitals, pg_ap_blocks()), pg_ap_blocked('https://a.test/u/josé', pg_ap_blocks()));

// Each account's own comment, one on a note whose address differs from
// another's in a letter's case alone.
$fill = function () {
	db_q('DELETE FROM comments');
	db_q('DELETE FROM ap_blocks');

	foreach (array('bob' => 'Note', 'Bob' => 'note', 'jose' => 'j1', 'josé' => 'j2') as $name => $note) {
		db_q("INSERT INTO comments (page_id, item_type, item_id, message, published, remote_actor, remote_id) VALUES ('1', '', '0', 'first', '1', ?, ?)", array('https://a.test/u/' . $name, 'https://a.test/n/' . $note));
	}
};
$sent = function ($do, $name, $note) use ($act) {
	$note = 'https://A.test/n/' . $note;
	$act($do, 'https://A.test/u/' . $name, array('object' => $note, 'note' => array('id' => $note, 'content' => '<p>changed</p>')));
};
$left = function () {
	$result = db_q("SELECT remote_actor AS a, message FROM comments ORDER BY id");
	$found = array();

	while ($row = (function_exists('test_fetch') ? test_fetch($result) : mysqli_fetch_assoc($result))) {
		$found[] = str_replace('https://a.test/u/', '', $row['a']) . ' ' . $row['message'];
	}

	return $found;
};

$fill();
// Another account's note, then the same address in another case.
$sent('reply_updated', 'Bob', 'Note');
$sent('reply_updated', 'josé', 'j1');
$out['edit_of_another'] = $left();
$sent('reply_updated', 'Bob', 'note');
$sent('reply_updated', 'jose', 'j1');
$out['edit'] = $left();

$sent('note_deleted', 'Bob', 'Note');
$sent('note_deleted', 'josé', 'j1');
$out['delete_of_another'] = count($left());
$sent('note_deleted', 'Bob', 'note');
$sent('note_deleted', 'jose', 'j1');
$out['delete'] = $left();

$fill();
pg_ap_block_add('actor', 'https://A.test/u/Bob');
pg_ap_block_add('actor', 'https://a.test/u/jose');
$out['block'] = $left();

$fill();
$asked = pg_privacy_normalize_actor('https://A.test/u/josé');
$found = db_q('SELECT remote_actor AS a FROM comments WHERE ' . _pg_privacy_export_in('remote_actor', array($asked)));
$out['export'] = array();

while ($row = (function_exists('test_fetch') ? test_fetch($found) : mysqli_fetch_assoc($found))) {
	$out['export'][] = $row['a'];
}

$ids = pg_privacy_fediverse_ids(array($asked, 'https://a.test/u/bob'))['remote_comment_ids'];
_pg_privacy_erase_apply_remote_comments(_pg_privacy_export_in('id', $ids), array(), array('remote_comment_ids' => $ids), 'comments');
$out['erasure'] = $left();
$act('actor_gone', 'https://A.test/u/jose');
$out['actor_gone'] = $left();

echo json_encode($out);
