<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the video and the update time of a record: which addresses name a
 * YouTube or Vimeo video, the player drawn from one, a field's refusal, when
 * an update time counts, and what the values of a record print.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_video_address_youtube_forms()
{
	$id = 'aqz-KE-bpKQ';
	$player = 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0';

	foreach (array(
		'https://www.youtube.com/watch?v=' . $id,
		'http://youtube.com/watch?v=' . $id,
		'www.youtube.com/watch?v=' . $id,
		'youtube.com/watch?feature=share&v=' . $id . '&list=PL123&index=2',
		'https://m.youtube.com/watch?v=' . $id,
		'https://music.youtube.com/watch?v=' . $id,
		'https://youtu.be/' . $id . '?si=AbCdEf',
		'youtu.be/' . $id,
		'//youtu.be/' . $id,
		'https://www.youtube.com/shorts/' . $id,
		'https://www.youtube.com/live/' . $id . '?feature=share',
		'https://www.youtube.com/embed/' . $id,
		'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1',
		'https://www.youtube.com/v/' . $id,
		'  HTTPS://WWW.YouTube.com/watch?v=' . $id . '  ',
	) as $address) {
		$video = pg_video_address($address);
		pg_assert_same('YouTube', isset($video['service']) ? $video['service'] : null, $address);
		pg_assert_same($player, $video['player'], $address . ' player');
	}

	foreach (array('?t=90', '?t=90s', '?t=1m30s', '?start=90', '#t=1m30s') as $time) {
		pg_assert_same($player . '&start=90', pg_video_address('https://youtu.be/' . $id . $time)['player'], $time);
	}
	pg_assert_same($player, pg_video_address('https://youtu.be/' . $id . '?t=soon')['player'], 'a time that is none is left out');
}

function test_video_address_vimeo_forms()
{
	$player = 'https://player.vimeo.com/video/1084537?dnt=1';

	foreach (array(
		'https://vimeo.com/1084537',
		'vimeo.com/1084537?share=copy',
		'https://www.vimeo.com/1084537/',
		'https://player.vimeo.com/video/1084537?autoplay=1',
		'https://vimeo.com/channels/staffpicks/1084537',
		'https://vimeo.com/groups/shortfilms/videos/1084537',
		'https://vimeo.com/showcase/12345/video/1084537',
		'https://vimeo.com/album/12345/video/1084537',
		'https://vimeo.com/ondemand/film/1084537',
		'https://vimeo.com/manage/videos/1084537',
	) as $address) {
		$video = pg_video_address($address);
		pg_assert_same('Vimeo', isset($video['service']) ? $video['service'] : null, $address);
		pg_assert_same($player, $video['player'], $address . ' player');
	}

	$unlisted = 'https://player.vimeo.com/video/1084537?h=0a1b2c3d4e&dnt=1';
	pg_assert_same($unlisted, pg_video_address('https://vimeo.com/1084537/0a1b2c3d4e')['player'], 'an unlisted video keeps its key');
	pg_assert_same($unlisted, pg_video_address('https://player.vimeo.com/video/1084537?h=0a1b2c3d4e')['player'], 'the key of a player\'s address');
	pg_assert_same($player . '#t=90s', pg_video_address('https://vimeo.com/1084537#t=1m30s')['player'], 'the start time');
}

function test_video_address_refuses_everything_else()
{
	foreach (array(
		'', '   ', null, array('https://youtu.be/aqz-KE-bpKQ'), 'aqz-KE-bpKQ', '1084537', 'a video',
		'https://www.youtube.com/', 'https://www.youtube.com/@Blender', 'https://www.youtube.com/playlist?list=PL123',
		'https://www.youtube.com/embed/videoseries?list=PL123', 'https://www.youtube.com/watch?v=short',
		'https://www.youtube.com/watch?v=aqz-KE-bpKQextra', 'https://www.youtube.com/watch?v[]=aqz-KE-bpKQ',
		'https://vimeo.com/', 'https://vimeo.com/blender', 'https://vimeo.com/channels/staffpicks', 'https://vimeo.com/showcase/12345',
		'https://youtube.com.example.com/watch?v=aqz-KE-bpKQ', 'https://notyoutube.com/watch?v=aqz-KE-bpKQ',
		'https://example.com/?u=https://youtu.be/aqz-KE-bpKQ', 'https://youtube.com@example.com/watch?v=aqz-KE-bpKQ',
		'https://user:word@youtu.be/aqz-KE-bpKQ', 'https://youtu.be:8080/aqz-KE-bpKQ', 'ftp://youtu.be/aqz-KE-bpKQ',
		'javascript:alert(1)//youtu.be/aqz-KE-bpKQ', 'data:text/html,youtu.be/aqz-KE-bpKQ',
		'<iframe src="https://www.youtube.com/embed/aqz-KE-bpKQ"></iframe>', 'https://youtu.be/aqz-KE-bpKQ"onload="x',
		'https://www.dailymotion.com/video/x8abcd', 'https://example.com/film.mp4', '/film.mp4',
	) as $i => $address) {
		pg_assert_same(null, pg_video_address($address), 'refused ' . $i . ' ' . json_encode($address));
		pg_assert_same('', pg_video_player_html($address, 'Title'), 'draws nothing ' . $i);
	}
}

function test_video_player_html()
{
	$html = pg_video_player_html('https://youtu.be/aqz-KE-bpKQ?t=5', 'Bob\'s "film" <b> ^^status^^');
	pg_assert_true(strpos($html, 'src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?rel=0&amp;start=5"') !== false, 'the privacy-friendly player');
	pg_assert_same(1, preg_match('/ title="([^"]*)"/', $html, $m), 'the frame has a title');
	pg_assert_same('Bob\'s "film" <b> ^^status^^', html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'the title is the record\'s');
	pg_assert_false(strpos($html, '^^'), 'a title forms no token');
	pg_assert_false(strpos($html, 'autoplay'), 'nothing starts by itself');
	pg_assert_true(strpos($html, 'loading="lazy"') !== false, 'it waits until it is near');
	pg_assert_true(strpos($html, 'referrerpolicy="strict-origin-when-cross-origin"') !== false, 'the service is told the site');
	pg_assert_false(strpos($html, 'data-pg-consent'), 'no mark, as the starter blog\'s players');
	pg_assert_true(strpos(pg_video_player_html('https://vimeo.com/1084537'), ' title="Vimeo"') !== false, 'without a title the service names it');
}

function test_video_and_update_field_kinds()
{
	pg_assert_same(array('is' => 'video'), pg_cf_kind_clean(array('is' => 'video', 'x' => 1), 'text box'), 'video on a text box');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'video'), 'text area'), 'video on nothing else');
	pg_assert_same(array('is' => 'updated', 'after' => 'publish_date'), pg_cf_kind_clean(array('is' => 'updated', 'after' => 'publish_date'), 'date and time'), 'updated on a date and time');
	pg_assert_same(array('is' => 'updated', 'after' => ''), pg_cf_kind_clean(array('is' => 'updated', 'after' => array('x')), 'date and time'), 'no field to compare with');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'updated'), 'date'), 'updated needs a time');
	pg_assert_same(array('kind' => array('is' => 'video')), pg_cf_rules_clean('{"kind":{"is":"video"}}', 'text box'), 'the rules keep the kind');

	$field = array('id' => 1, 'type' => 'text box', 'label' => 'Film <1>', 'rules' => '{"kind":{"is":"video"}}');
	pg_assert_same(null, pg_cf_video_error($field, ''), 'an empty answer passes');
	pg_assert_same(null, pg_cf_video_error($field, 'https://youtu.be/aqz-KE-bpKQ'), 'a video passes');
	$error = pg_cf_video_error($field, 'https://example.com/film');
	pg_assert_true(is_string($error) && strpos($error, 'Film &lt;1&gt;') !== false, 'another address is refused by the field\'s name');
	pg_assert_same(null, pg_cf_video_error(array('rules' => '') + $field, 'any text'), 'a text box without the kind takes any text');
	pg_assert_same(null, pg_cf_video_error(array('type' => 'text area') + $field, 'any text'), 'another type takes any text');
}

function test_update_time_counts_when_it_is_later()
{
	$now = strtotime('2026-05-10 12:00:00');
	$at = strtotime('2026-05-10 11:30:00');
	pg_assert_same($at, pg_record_update_stamp('2026-05-10 11:30:00', '2026-05-10 09:00:00', $now), 'later than the publication');
	pg_assert_same($at, pg_record_update_stamp('2026-05-10 11:30', '', $now), 'nothing to compare with');
	pg_assert_same($now, pg_record_update_stamp('2026-05-10 12:00:00', '2026-05-10 09:00:00', $now), 'this minute counts');
	foreach (array(
		array('', '2026-05-10 09:00:00'), array(null, ''), array('0000-00-00 00:00:00', ''), array('soon', ''),
		array('2026-05-10 09:00:00', '2026-05-10 09:00:00'), array('2026-05-09 11:30:00', '2026-05-10 09:00:00'),
		array('2026-05-10 12:01:00', '2026-05-10 09:00:00'),
	) as $pair) {
		pg_assert_same(0, pg_record_update_stamp($pair[0], $pair[1], $now), 'does not count: ' . json_encode($pair));
	}
}

// One form_data row as the list and the record view read it.
function _test_rvu_row($form, $name, $data, $type, $rules = '', $rss = '')
{
	return array('form_id' => $form, 'data' => $data, 'data_name' => $name, 'field_name' => $name, 'field_label' => ucfirst($name),
		'field_type' => $type, 'field_wysiwyg' => 0, 'field_rules' => $rules, 'field_rss' => $rss, 'file_name' => null);
}

function test_update_rows_are_emptied_per_record()
{
	$rule = '{"kind":{"is":"updated","after":"Publish_Date"}}';
	$now = strtotime('2026-05-10 12:00:00');
	$rows = array(
		_test_rvu_row(1, 'updated_at', '2026-05-10 11:00:00', 'date and time', $rule),
		_test_rvu_row(1, 'publish_date', '2026-05-10 09:00:00', 'date and time'),
		_test_rvu_row(2, 'publish_date', '2026-05-10 11:30:00', 'date and time'),
		_test_rvu_row(2, 'updated_at', '2026-05-10 11:00:00', 'date and time', $rule),
		_test_rvu_row(3, 'updated_at', '2026-05-10 13:00:00', 'date and time'),
	);
	$out = pg_record_update_rows($rows, $now);
	pg_assert_same('2026-05-10 11:00:00', $out[0]['data'], 'compared with its own record');
	pg_assert_same('', $out[3]['data'], 'earlier than its publication');
	pg_assert_same('2026-05-10 13:00:00', $out[4]['data'], 'a field without the kind is left alone');
	pg_assert_same($rows[1], $out[1], 'the publication stays');
}
