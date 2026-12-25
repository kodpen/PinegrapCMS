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

$site = array('base' => 'https://blog.test/', 'handle' => 'blog');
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

echo json_encode($out);
