<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for input and output helpers in includes/fn/core.php and the tax
 * rate parser in includes/fn/ecommerce.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A javascript: URL is not one of the accepted forms and is refused.
function test_core_escape_url_refuses_javascript()
{
	pg_assert_false(escape_url('javascript:alert(1)'));
}

// An absolute https URL is accepted and returned unchanged.
function test_core_escape_url_keeps_https()
{
	pg_assert_same('https://example.com/a', escape_url('https://example.com/a'));
}

// Anything other than asc/desc in an ORDER BY direction falls back to asc.
function test_core_sql_order_direction_whitelists()
{
	pg_assert_same('asc', sql_order_direction('DROP'));
}

// A comma decimal separator is read and the rate is stored with three places.
function test_core_parse_tax_rate_reads_comma()
{
	pg_assert_same('18.500', parse_tax_rate('18,5'));
}

// A parameter that arrived as an array is carried over in bracket form
// instead of stopping the page; a plain parameter is written as before.
function test_core_build_url_carries_array_parameter()
{
	pg_assert_same(
		'/members?a=1&q%5B0%5D=x&summary=most_recent',
		build_url(array('url' => '/members?a=1&q[]=x', 'parameters' => array('summary' => 'most_recent'))));
	pg_assert_same('/members?a=1&summary=x', build_url(array('url' => '/members?a=1&summary=y', 'parameters' => array('summary' => 'x'))));
}

// A NULL column or an unset value prints and escapes as nothing, without the
// PHP 8.1 "Passing null" deprecation (the runner turns it into an error).
function test_core_h_and_escape_take_null()
{
	pg_assert_same('', h(null));
	pg_assert_same('', escape(null));
	pg_assert_same('a &amp; &quot;b&quot;', h('a & "b"'));
	pg_assert_same('0', h(0));
}

// The JavaScript, CSV and URL path helpers do the same for null; other values
// are encoded as before.
function test_core_other_escape_helpers_take_null()
{
	pg_assert_same('', escape_javascript(null));
	pg_assert_same('', escape_csv(null));
	pg_assert_same('', encode_url_path(null));
	pg_assert_same("it\\'s", escape_javascript("it's"));
	pg_assert_same('a""b', escape_csv('a"b'));
	pg_assert_same('a%20b/c', encode_url_path('a b/c'));
}

// A closing script tag in any spelling the HTML parser accepts (a space,
// a slash or a line break before the ">", or none at all yet) and a comment
// opener cannot end the <script> block the escaped string sits in.
function test_core_escape_javascript_cannot_close_the_script_block()
{
	foreach (array('</script >', '</SCRIPT/>', "</script\n>", '</script', '<!--<script>') as $input) {
		$escaped = escape_javascript($input);
		pg_assert_false(stripos($escaped, '</script') !== false, $input);
		pg_assert_false(strpos($escaped, '<!--') !== false, $input);
	}

	pg_assert_same('a<\\/b', escape_javascript('a</b'));
}

// The short version in titles and the logo badge. The installer's VERSION is
// true, which names no version: '' then, and the title goes without one.
function test_core_short_version()
{
	pg_assert_same('26.11', pg_short_version('2026.11.0'), 'year and month');
	pg_assert_same('26.4', pg_short_version('2026.4.10'), 'a one-digit month');
	pg_assert_same('26', pg_short_version('2026'), 'the year alone');
	pg_assert_same('26', pg_short_version(2026), 'a number');
	pg_assert_same('26.11', pg_short_version('v2026.11.0'), 'a leading v');
	pg_assert_same('', pg_short_version(true), 'the installer\'s marker');
	pg_assert_same('', pg_short_version(null), 'nothing');
	pg_assert_same('', pg_short_version(array('2026')), 'not a version');
}

// A time is drawn in the signed-in person's own zone unless the caller asks for
// the site's. None of the callers of get_relative_time() names timezone_type,
// and the rule used to read the missing key as "site", so a person's zone was
// never applied to a relative time.
function test_core_time_in_user_zone_is_the_default()
{
	pg_assert_true(pg_time_in_user_zone(array('timestamp' => 1), true, 'America/Los_Angeles'), 'nothing asked: the person\'s zone');
	pg_assert_true(pg_time_in_user_zone(array('timezone_type' => 'user'), true, 'America/Los_Angeles'), 'asked for the person\'s zone');
	pg_assert_false(pg_time_in_user_zone(array('timezone_type' => 'site'), true, 'America/Los_Angeles'), 'asked for the site\'s zone');
	pg_assert_false(pg_time_in_user_zone(array(), false, 'America/Los_Angeles'), 'nobody signed in');
	pg_assert_false(pg_time_in_user_zone(array(), true, ''), 'a person who keeps the site\'s zone');
	pg_assert_false(pg_time_in_user_zone(null, false, ''), 'no properties at all');
}

// The runner signs nobody in and defines no USER_* constants: a relative time
// is then drawn in the site's zone, without an undefined constant error.
function test_core_relative_time_without_a_signed_in_person()
{
	pg_assert_false(pg_time_uses_user_zone(array()), 'nobody signed in');
}

// Every zone the pick lists offer is one this PHP can use, by the current name
// in its time zone database: a PHP that reads the system's database without
// its legacy links (Debian and Ubuntu's tzdata-legacy) knows no old name, and
// a database older than tzdata 2020a (the one every PHP 7.1 and 7.2 release
// embeds) has America/Godthab, not America/Nuuk. Etc/Greenwich is the one
// fixed GMT zone and has no current name of its own in the list of
// identifiers.
function test_core_timezone_list_offers_current_names()
{
	$current = timezone_identifiers_list();
	$offered = get_timezones();

	foreach ($offered as $label => $zone) {
		pg_assert_true(pg_timezone_known($zone), $label . ' (' . $zone . ') is a zone this PHP knows');

		if ($zone !== 'Etc/Greenwich') {
			pg_assert_true(in_array($zone, $current, true), $label . ' (' . $zone . ') is a current zone name');
		}
	}

	// Each entry of the list is offered here by one of its names. The list
	// leaves out an entry this PHP knows by neither name, so a misspelt name
	// would otherwise drop out of the pick lists without a failing test.
	$all = function ($zone) {
		return true;
	};

	foreach (get_timezones($all) as $label => $zone) {
		pg_assert_true(isset($offered[$label]), $label . ' (' . $zone . ') is offered');
	}

	foreach (pg_timezone_legacy_names() as $old => $new) {
		$name = pg_timezone_known($new) ? $new : $old;

		pg_assert_same($name, pg_timezone_canonical($old), $old . ' is read as ' . $name);
		pg_assert_true(in_array($name, $current, true), $old . ' becomes the current name ' . $name . ' of this database');

		if ($name === $new) {
			pg_assert_false(in_array($old, $offered, true), $old . ' is no longer offered');
		}
	}
}

// The pick lists on both kinds of database, whatever this PHP has: a zone is
// offered, and a stored name selected, by the name the database knows, so a
// save never writes back a name this PHP cannot use.
function test_core_timezone_list_follows_the_database()
{
	// A database older than tzdata 2020a.
	$old_database = function ($zone) {
		return $zone !== 'America/Nuuk';
	};

	// A system database without the legacy links.
	$no_links = function ($zone) {
		return !array_key_exists($zone, pg_timezone_legacy_names());
	};

	$zones = get_timezones($old_database);
	pg_assert_same('America/Godthab', pg_test_timezone_by_place($zones, 'Greenland'), 'an old database: Greenland by the name it has');
	pg_assert_false(in_array('America/Nuuk', $zones, true), 'and never by the name it lacks');
	pg_assert_same('America/New_York', $zones['(UTC-05:00) Eastern Time (US & Canada)'], 'every other zone by its current name');

	$zones = get_timezones($no_links);
	pg_assert_same('America/Nuuk', pg_test_timezone_by_place($zones, 'Greenland'), 'no legacy links: Greenland by its current name');
	pg_assert_same(array(), array_values(array_intersect($zones, array_keys(pg_timezone_legacy_names()))), 'and no old name at all');

	$neither = function ($zone) {
		return ($zone !== 'America/Nuuk') && ($zone !== 'America/Godthab');
	};

	pg_assert_same(null, pg_test_timezone_by_place(get_timezones($neither), 'Greenland'), 'a zone known by neither name is not offered');

	pg_assert_same('America/Godthab', pg_timezone_list_value('America/Godthab', $old_database), 'an old database keeps a stored old name selected');
	pg_assert_same('America/Godthab', pg_timezone_list_value('America/Nuuk', $old_database), 'and selects it for the current name');
	pg_assert_same('America/Nuuk', pg_timezone_list_value('America/Godthab', $no_links), 'no legacy links: the current option');
	pg_assert_same('Nowhere/Atlantis', pg_timezone_list_value(' Nowhere/Atlantis '), 'an unknown name stays as it is, a custom option');

	$databases = array('this PHP' => null, 'an old database' => $old_database, 'no legacy links' => $no_links);

	foreach ($databases as $database => $known) {
		$offered = get_timezones($known);

		foreach (pg_timezone_legacy_names() as $old => $new) {
			pg_assert_true(in_array(pg_timezone_list_value($old, $known), $offered, true), $old . ' stays selected (' . $database . ')');
			pg_assert_true(in_array(pg_timezone_list_value($new, $known), $offered, true), $new . ' stays selected (' . $database . ')');
		}
	}
}

// Chrome names these zones by their old names; a site or a person that takes
// the browser's zone gets the one the pick lists offer, not "Custom: …".
function test_core_timezone_browser_names_are_in_the_list()
{
	foreach (array('Asia/Calcutta' => 'Asia/Kolkata', 'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires', 'America/Indianapolis' => 'America/Indiana/Indianapolis') as $old => $new) {
		pg_assert_same($new, pg_timezone_canonical($old), $old . ' is read as ' . $new);
		pg_assert_true(in_array($new, get_timezones(), true), $new . ' is offered');
	}
}

// A label's offset is the zone's standard one in this PHP's database, with
// its minutes, and none for a zone this PHP cannot build.
function test_core_timezone_offset_label()
{
	pg_assert_same('(UTC+00:00)', pg_timezone_offset_label('UTC'), 'UTC');
	pg_assert_same('(UTC+03:00)', pg_timezone_offset_label('Europe/Moscow', 2026), 'Moscow since 2014');
	pg_assert_same('(UTC+04:00)', pg_timezone_offset_label('Europe/Moscow', 2012), 'Moscow in 2012');
	pg_assert_same('(UTC-04:00)', pg_timezone_offset_label('America/Caracas', 2026), 'Caracas since 2016');
	pg_assert_same('(UTC+01:00)', pg_timezone_offset_label('Europe/Berlin'), 'summer time left out (northern)');
	pg_assert_same('(UTC+10:00)', pg_timezone_offset_label('Australia/Sydney'), 'summer time left out (southern)');
	pg_assert_same('(UTC+05:30)', pg_timezone_offset_label('Asia/Kolkata'), 'half an hour');
	pg_assert_same('(UTC+05:45)', pg_timezone_offset_label('Asia/Kathmandu'), 'three quarters');
	pg_assert_same('(UTC-03:30)', pg_timezone_offset_label('America/St_Johns'), 'negative with minutes');
	pg_assert_same('(UTC-10:00)', pg_timezone_offset_label('Pacific/Honolulu'), 'negative');
	pg_assert_same('', pg_timezone_offset_label('Nowhere/Atlantis'), 'an unknown zone has none');
	pg_assert_same('', pg_timezone_offset_label("UTC\0"), 'nor a name with a NUL byte');
}

// The zone a pick list offers for a place, whatever offset its label shows:
// Nuuk is -02:00 on current time zone data and -03:00 on PHP 7.1's.
function pg_test_timezone_by_place($zones, $place)
{
	foreach ($zones as $label => $zone) {
		if (substr($label, -strlen(' ' . $place)) === ' ' . $place) {
			return $zone;
		}
	}

	return null;
}

// The labels show the offsets of this PHP's database, ordered by them, and
// the zone values stay the ones stored data and validation were built on.
function test_core_timezone_list_labels_follow_the_offsets()
{
	$zones = get_timezones();

	pg_assert_same('Europe/Moscow', isset($zones['(UTC+03:00) Moscow']) ? $zones['(UTC+03:00) Moscow'] : null, 'Moscow at +03:00');
	pg_assert_same('America/Caracas', isset($zones['(UTC-04:00) Caracas']) ? $zones['(UTC-04:00) Caracas'] : null, 'Caracas at -04:00');
	pg_assert_same('America/Noronha', pg_test_timezone_by_place($zones, 'Fernando de Noronha'), 'Noronha by its name');
	pg_assert_same('Pacific/Kwajalein', pg_test_timezone_by_place($zones, 'Marshall Islands'), 'Kwajalein by its country');
	pg_assert_same('Pacific/Pago_Pago', pg_test_timezone_by_place($zones, 'American Samoa'), 'Pago Pago by its territory');

	$previous = null;

	foreach ($zones as $label => $zone) {
		$prefix = pg_timezone_offset_label($zone);

		pg_assert_same($prefix, substr($label, 0, strlen($prefix)), $label . ' shows the offset of ' . $zone);

		$minutes = pg_timezone_label_minutes($label);

		if ($previous !== null) {
			pg_assert_true($minutes >= $previous, $label . ' is ordered by its offset');
		}

		$previous = $minutes;
	}

	pg_assert_same($zones, get_timezones(), 'the cached list is the same');

	$all = function ($zone) {
		return true;
	};

	$values = array(
		'Pacific/Midway', 'Pacific/Pago_Pago', 'Pacific/Honolulu',
		'America/Anchorage', 'America/Los_Angeles', 'America/Tijuana',
		'America/Phoenix', 'America/Chihuahua', 'America/Mazatlan',
		'America/Denver', 'America/Managua', 'America/Chicago',
		'America/Mexico_City', 'America/Monterrey', 'America/Regina',
		'America/Bogota', 'America/New_York', 'America/Indiana/Indianapolis',
		'America/Lima', 'America/Guayaquil', 'America/Halifax',
		'America/Caracas', 'America/La_Paz', 'America/Santiago',
		'America/St_Johns', 'America/Sao_Paulo',
		'America/Argentina/Buenos_Aires', 'America/Nuuk', 'America/Noronha',
		'Atlantic/Azores', 'Atlantic/Cape_Verde', 'Africa/Casablanca',
		'Etc/Greenwich', 'Europe/Lisbon', 'Europe/London', 'Africa/Monrovia',
		'UTC', 'Europe/Amsterdam', 'Europe/Belgrade', 'Europe/Berlin',
		'Europe/Bratislava', 'Europe/Brussels', 'Europe/Budapest',
		'Europe/Copenhagen', 'Europe/Ljubljana', 'Europe/Madrid',
		'Europe/Paris', 'Europe/Prague', 'Europe/Rome', 'Europe/Sarajevo',
		'Europe/Skopje', 'Europe/Stockholm', 'Europe/Vienna', 'Europe/Warsaw',
		'Africa/Lagos', 'Europe/Zagreb', 'Europe/Athens', 'Europe/Bucharest',
		'Africa/Cairo', 'Africa/Harare', 'Europe/Helsinki', 'Asia/Jerusalem',
		'Europe/Kyiv', 'Africa/Johannesburg', 'Europe/Riga', 'Europe/Sofia',
		'Europe/Tallinn', 'Europe/Vilnius', 'Europe/Istanbul', 'Asia/Baghdad',
		'Asia/Kuwait', 'Europe/Minsk', 'Africa/Nairobi', 'Asia/Riyadh',
		'Europe/Volgograd', 'Asia/Tehran', 'Asia/Baku', 'Europe/Moscow',
		'Asia/Muscat', 'Asia/Tbilisi', 'Asia/Yerevan', 'Asia/Kabul',
		'Asia/Karachi', 'Asia/Tashkent', 'Asia/Kolkata', 'Asia/Kathmandu',
		'Asia/Almaty', 'Asia/Dhaka', 'Asia/Yekaterinburg', 'Asia/Yangon',
		'Asia/Bangkok', 'Asia/Jakarta', 'Asia/Novosibirsk', 'Asia/Shanghai',
		'Asia/Hong_Kong', 'Asia/Krasnoyarsk', 'Asia/Kuala_Lumpur',
		'Australia/Perth', 'Asia/Singapore', 'Asia/Taipei', 'Asia/Ulaanbaatar',
		'Asia/Urumqi', 'Asia/Irkutsk', 'Asia/Seoul', 'Asia/Tokyo',
		'Australia/Adelaide', 'Australia/Darwin', 'Australia/Brisbane',
		'Australia/Sydney', 'Pacific/Guam', 'Australia/Hobart',
		'Australia/Melbourne', 'Pacific/Port_Moresby',
		'Asia/Yakutsk', 'Asia/Vladivostok', 'Pacific/Noumea',
		'Pacific/Auckland', 'Pacific/Fiji', 'Pacific/Kwajalein',
		'Asia/Kamchatka', 'Asia/Magadan', 'Pacific/Tongatapu'
	);
	$offered = array_values(get_timezones($all));

	sort($values);
	sort($offered);
	pg_assert_same($values, $offered, 'the zone values are unchanged, and no label is lost to a duplicate');
	pg_assert_same(count($offered), count(array_unique($offered)), 'no two labels share a zone: a single select shows only one of them as chosen');
}

// A stored name is read as this PHP knows it: an old name as its current one,
// a current name as its old one where an older database lacks it, an unknown
// name as none (the site's zone).
function test_core_timezone_canonical_maps_old_names()
{
	pg_assert_same('America/New_York', pg_timezone_canonical('US/Eastern'), 'an old name becomes its current one');
	pg_assert_same('Asia/Kathmandu', pg_timezone_canonical(' Asia/Katmandu '), 'trimmed');
	pg_assert_same('Europe/Istanbul', pg_timezone_canonical('Europe/Istanbul'), 'a current name stays');
	pg_assert_same('UTC', pg_timezone_canonical('UTC'), 'UTC stays');
	pg_assert_same('', pg_timezone_canonical(''), 'none is none');
	pg_assert_same('', pg_timezone_canonical('Nowhere/Atlantis'), 'an unknown name is none');

	// A database older than tzdata 2020a has America/Godthab, not America/Nuuk.
	$old_database = function ($zone) {
		return $zone !== 'America/Nuuk';
	};

	pg_assert_same('America/Godthab', pg_timezone_canonical('America/Godthab', $old_database), 'the old name where the current one is missing');
	pg_assert_same('America/Godthab', pg_timezone_canonical('America/Nuuk', $old_database), 'and the current name falls back to it');

	// A system database without the legacy links.
	$no_links = function ($zone) {
		return !array_key_exists($zone, pg_timezone_legacy_names());
	};

	pg_assert_same('America/Chicago', pg_timezone_canonical('US/Central', $no_links), 'the current name where the old one is missing');

	pg_assert_same('America/New_York', pg_timezone_list_value('US/Eastern'), 'the pick list shows an old name as its current option');
	pg_assert_same('Europe/Istanbul', pg_timezone_list_value('Europe/Istanbul'), 'a current name as it is');
}

// A zone that cannot be built never stops the request: the site's zone,
// then UTC.
function test_core_timezone_object_never_throws()
{
	pg_assert_same('America/New_York', pg_timezone_object('US/Eastern')->getName(), 'an old name');
	pg_assert_same(date_default_timezone_get(), pg_timezone_object('Nowhere/Atlantis')->getName(), 'an unknown name: the default zone');
	pg_assert_same(date_default_timezone_get(), pg_timezone_object('')->getName(), 'none: the default zone');
}

// Draws a relative time and the absolute time of the same moment in a PHP
// process of its own with the panel in Turkish (the runner's lang() speaks
// English). Null when PHP cannot be started again.
function core_test_turkish_relative_time()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgreltime');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', 'tr');
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');
date_default_timezone_set('Europe/Istanbul');
require $pg_dir . '/functions.php';

// Thursday 15 October 2026, 22:11 in Istanbul.
$timestamp = 1792091501;
$out = array();

foreach (array('date_and_time', 'date') as $type) {
	$out[$type] = array(
		'relative' => get_relative_time(array('timestamp' => $timestamp, 'type' => $type)),
		'absolute' => get_absolute_time(array('timestamp' => $timestamp, 'type' => $type, 'format' => 'plain_text')),
	);
}

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['date_and_time'], $result['date'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// The tooltip of a relative time is the plain-text absolute time of the same
// moment, so a Turkish panel shows "Per 15 Eki 2026 22:11 +03", not
// "Thu 15 Oct 2026 22:11 +03" (#3606).
function test_core_relative_time_tooltip_follows_the_panel_language()
{
	$result = core_test_turkish_relative_time();

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('Per 15 Eki 2026 22:11 +03', $result['date_and_time']['absolute'], 'absolute date and time');
	pg_assert_same('Per 15 Eki 2026', $result['date']['absolute'], 'absolute date');

	foreach ($result as $type => $pair) {
		pg_assert_true(preg_match('/ title="([^"]*)"/', $pair['relative'], $match) === 1, $type . ' has a title');
		pg_assert_same(h($pair['absolute']), $match[1] ?? null, $type . ' title is the absolute time');
		pg_assert_same(0, preg_match('/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b/', $match[1] ?? ''), $type . ' title has no English name');
	}
}

// escape_like() escapes the backslash before the wildcards: a typed
// backslash is a plain character in the pattern, not MySQL's escape for the
// next one ('C:\temp' looked for 'C:temp', '\_' matched any character).
function test_core_escape_like_escapes_backslash()
{
	pg_assert_same('C:\\\\temp', escape_like('C:\\temp'));
	pg_assert_same('a\\\\\\_b', escape_like('a\\_b'));
	pg_assert_same('50\\% off\\_now', escape_like('50% off_now'));
	pg_assert_same('', escape_like(''));
}

// files.type keeps the extension as uploaded, so "JPG" is a JPEG too.
function test_core_get_mime_type_ignores_case()
{
	pg_assert_same('image/jpeg', get_mime_type('JPG'));
	pg_assert_same('video/mp4', get_mime_type(' .Mp4 '));
	pg_assert_same('application/octet-stream', get_mime_type('exe'));
}

// The feed's enclosure and a file's own answer name the same type: a podcast
// app skips an episode whose type is application/octet-stream.
function test_core_get_mime_type_of_sounds_and_videos()
{
	// What get_file.php answered from its own list, entry for entry.
	$served = array();
	foreach (array(
		'audio/basic' => 'au snd',
		'audio/midi' => 'mid midi kar',
		'audio/mpeg' => 'mpga mp2 mp3',
		'audio/x-aiff' => 'aif aiff aifc',
		'audio/x-mpegurl' => 'm3u',
		'audio/x-pn-realaudio' => 'ram rm',
		'audio/x-pn-realaudio-plugin' => 'rpm',
		'audio/x-realaudio' => 'ra',
		'audio/x-wav' => 'wav',
		'audio/mp4' => 'mp4a',
		'audio/x-m4a' => 'm4a',
		'video/mpeg' => 'mpeg mpg mpe',
		'video/quicktime' => 'qt mov',
		'video/vnd.mpegurl' => 'mxu',
		'video/x-msvideo' => 'avi',
		'video/x-sgi-movie' => 'movie',
		'video/x-ms-asf' => 'asf asx',
		'video/x-ms-wmv' => 'wmv',
		'video/mp4' => 'mp4 mp4v mpg4',
		'video/x-m4v' => 'm4v',
		'audio/webm' => 'weba',
		'video/webm' => 'webm',
		'audio/ogg' => 'ogg oga opus',
		'audio/aac' => 'aac',
	) as $type => $extensions) {
		foreach (explode(' ', $extensions) as $extension) {
			$served[$extension] = $type;
		}
	}

	foreach ($served as $extension => $type) {
		pg_assert_same($type, get_mime_type($extension), $extension);
	}

	// Two differences are meant: get_mime_type() alone knew .mp2a, and it
	// called .mpeg audio/mpeg where the file itself is sent as video/mpeg.
	pg_assert_same('audio/mpeg', get_mime_type('mp2a'));
	pg_assert_same('video/mpeg', get_mime_type('mpeg'));

	$listed = pg_media_types();
	$served['mp2a'] = 'audio/mpeg';
	ksort($listed);
	ksort($served);
	pg_assert_same($served, $listed, 'the shared list');

	// One list: get_file.php writes no sound or video type of its own.
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');
	pg_assert_contains('$mimetype = pg_media_types() + array(', $src, 'get_file.php reads the shared list');
	pg_assert_same(0, preg_match("~=>\\s*'(audio|video)/~", $src), 'no second list in get_file.php');
}

// A list that holds "·" or "–" takes whole letters: trim() took the last
// byte of a letter that ends in one of theirs, or the first of "£" and "€".
function test_core_trim_letters_takes_whole_letters()
{
	$dots = ' ·';
	$dashes = " \t-–—:,";

	foreach (array(
		array('Заказ', $dots), array('£50.00', $dots), array('«Nord»', $dots), array('Bordeaux 🍷', $dots),
		array('купить сахар', $dashes), array('ЗАВОД', $dashes), array('€500 fatura', $dashes), array('りんごさん', $dashes),
		array('roket 🚀', $dashes), array('çığ', $dashes),
	) as $case) {
		list($text, $letters) = $case;

		pg_assert_same($text, pg_trim_letters($text, $letters), $text);
	}

	pg_assert_same('£50.00', pg_trim_letters(' · £50.00', $dots));
	pg_assert_same('Заказ', pg_trim_letters('Заказ · ', $dots));
	pg_assert_same('сахар', pg_trim_letters('– сахар —,', $dashes));
	pg_assert_same('’a', pg_trim_letters('’a’', '’', 'end'));
	pg_assert_same('a’', pg_trim_letters('’a’', '’', 'start'));
	pg_assert_same("\xD1", pg_trim_letters("\xD1", $dots));
	pg_assert_same('', pg_trim_letters(' · ', $dots));
}

// No other call may hand trim() a list with a letter of more than one byte.
function test_core_trim_lists_hold_single_bytes()
{
	$root = dirname(__DIR__) . '/pinegrap';
	$files = array_merge(
		glob($root . '/*.php'), glob($root . '/includes/*.php'), glob($root . '/includes/fn/*.php'), glob($root . '/includes/workspace/*.php'),
		glob($root . '/includes/erp/*.php'), glob($root . '/includes/api/*.php'), glob($root . '/includes/api/resources/*.php'));
	$found = array();

	foreach ($files as $file) {
		$code = (string) file_get_contents($file);

		// A list as the last argument of a call: , ' ·')
		if (!preg_match_all('/,\s*(\'[^\'\n]{0,40}[\x80-\xFF][^\'\n]{0,40}\'|"[^"\n]{0,40}[\x80-\xFF][^"\n]{0,40}")\)/', $code, $lists, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($lists[0] as $list) {
			for ($at = $list[1] - 1, $open = 0; ($at >= 0) && ($code[$at] !== ';'); $at--) {
				if ($code[$at] === ')') {
					$open++;
				} elseif (($code[$at] === '(') && ($open-- === 0)) {
					break;
				}
			}

			if (($at > 0) && (preg_match('/(?<![\w>:])[lr]?trim$/D', substr($code, max(0, $at - 12), min(12, $at))) === 1)) {
				$found[] = basename($file) . ':' . (substr_count($code, "\n", 0, $list[1]) + 1);
			}
		}
	}

	// A path of an address, and a value that is only asked whether it is empty.
	pg_assert_same(array(), array_values(array_filter($found, function ($place) {
		return strpos($place, 'site_keeper_proof.php:') !== 0;
	})), 'trim() with a letter of more than one byte in its list: pg_trim_letters()');
}
