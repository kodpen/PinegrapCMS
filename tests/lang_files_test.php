<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language file helpers (includes/fn/lang_files.php) and the
 * readers in includes/fn/lang.php (pg_lang_read_folder(), pg_lang_source(),
 * pg_lang_map()): the shard a key belongs to, the exact text of a language
 * file, splitting, adding keys, the three-way merge tools/tr_resolve.php
 * uses, the checks tools/check_lang.php runs on a shard, the Turkish shards
 * as shipped, and reading a language from its folder or its single file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

// Letters of either case go to their own shard, digits to 0, the rest to _.
function test_lang_files_shard_of()
{
	$cases = array(
		'Save' => 's',
		'save changes' => 's',
		'Zip code' => 'z',
		'404 page' => '0',
		'10001' => '0',
		'{var:1} items' => '_',
		'"Quoted"' => '_',
		'Ürün' => '_',
		' leading space' => '_',
		'' => '_',
	);

	foreach ($cases as $key => $shard) {
		pg_assert_same($shard, pg_lang_shard_of($key), 'shard of "' . $key . '"');
	}
}

// Sorted in strcmp order (capitals before small letters), four-space indent,
// raw Unicode and slashes, an object even for a numeric key, a final newline.
function test_lang_files_encode_sorted()
{
	$text = pg_lang_file_encode(array('save' => 'kaydet', 'Save' => 'Kaydet', 'Path a/b' => 'Yol ı/ğ', 'Bold' => 'Kalın'));

	pg_assert_same("{\n    \"Bold\": \"Kalın\",\n    \"Path a/b\": \"Yol ı/ğ\",\n    \"Save\": \"Kaydet\",\n    \"save\": \"kaydet\"\n}\n", $text);

	pg_assert_same("{\n    \"10001\": \"10001\"\n}\n", pg_lang_file_encode(array(10001 => '10001')), 'a numeric key stays an object');
	pg_assert_same("{}\n", pg_lang_file_encode(array()), 'an empty shard');
	pg_assert_same("{\n    \"Say \\\"hi\\\"\": \"Selam \\\\ de\"\n}\n", pg_lang_file_encode(array('Say "hi"' => 'Selam \\ de')), 'quotes and backslashes escaped');
}

// Not sorted: the map's own order, which keeps the single file's lines.
function test_lang_files_encode_keeps_order()
{
	pg_assert_same("{\n    \"Save\": \"Kaydet\",\n    \"Bold\": \"Kalın\"\n}\n", pg_lang_file_encode(array('Save' => 'Kaydet', 'Bold' => 'Kalın'), false));
}

// Text that is not UTF-8 (a value typed in a Latin-1 console) has no JSON
// form: the encoder answers false and the writer refuses it, instead of
// writing an empty shard that drops every other key of that letter.
function test_lang_files_encode_refuses_invalid_utf8()
{
	pg_assert_same(false, pg_lang_file_encode(array('Apple' => 'Elma', 'Avocado' => "caf\xe9")), 'a value');
	pg_assert_same(false, pg_lang_file_encode(array("caf\xe9" => 'x'), false), 'a key');

	$path = sys_get_temp_dir() . '/pg_lang_write_' . getmypid() . '.json';
	file_put_contents($path, "{\n    \"Apple\": \"Elma\"\n}\n");

	pg_assert_false(pg_lang_write_file($path, false), 'nothing to write');
	pg_assert_same("{\n    \"Apple\": \"Elma\"\n}\n", (string) file_get_contents($path), 'the file is kept');
	pg_assert_same(array(), glob($path . '.tmp-*'), 'no temporary file left');

	@unlink($path);
}

// The Turkish wording ships as shards only: every shard in its exact form
// with each key in its own shard, and no single tr.json beside the folder.
function test_lang_files_turkish_shards()
{
	$folder = PG_FUNCTIONS_DIR . '/includes/local/tr';
	$shards = glob($folder . '/*.json');

	pg_assert_true(is_array($shards) && (count($shards) > 20), 'the Turkish shards are there');
	pg_assert_false(is_file(PG_FUNCTIONS_DIR . '/includes/local/tr.json'), 'no single tr.json beside the folder');

	foreach (is_array($shards) ? $shards : array() as $shard) {
		pg_assert_same(array(), pg_lang_shard_problems(basename($shard, '.json'), (string) file_get_contents($shard)), basename($shard));
	}

	pg_assert_same($folder, pg_lang_source('tr'), 'lang() reads the folder');
	pg_assert_same('Kaydet', pg_test_language_map('tr')['Save'] ?? null, 'a key read through the map');
}

function test_lang_files_split()
{
	$shards = pg_lang_split(array('save' => 'b', 'Apple' => 'a', '{x}' => 'c', 'Save' => 'B', '7 days' => 'd'));

	pg_assert_same(array('0', '_', 'a', 's'), array_map('strval', array_keys($shards)), 'shards in name order (PHP keeps the name 0 as an integer key)');
	pg_assert_same(array('Save' => 'B', 'save' => 'b'), $shards['s'], 'keys sorted inside a shard');
	pg_assert_same(array('7 days' => 'd'), $shards['0']);
}

function test_lang_files_add()
{
	$result = pg_lang_add(array('Save' => 'Kaydet', 'Bold' => 'Kalın'), array('Cancel' => 'İptal', 'Save' => 'Kaydet', 'Bold' => 'Koyu'));

	pg_assert_same(array('Save' => 'Kaydet', 'Bold' => 'Kalın', 'Cancel' => 'İptal'), $result['map'], 'a new key at the end; a different value refused');
	pg_assert_same(array('Cancel'), $result['added']);
	pg_assert_same(array('Save'), $result['skipped']);
	pg_assert_same(array('Bold'), $result['refused']);
	pg_assert_same(array(), $result['replaced']);

	$replaced = pg_lang_add(array('Bold' => 'Kalın'), array('Bold' => 'Koyu'), true);

	pg_assert_same(array('Bold' => 'Koyu'), $replaced['map'], '--replace changes the value');
	pg_assert_same(array('Bold'), $replaced['replaced']);
}

function test_lang_files_remove()
{
	$result = pg_lang_remove(array('Save' => 'Kaydet', 'Bold' => 'Kalın', 'Cancel' => 'İptal'), array('Bold', 'Italic'));

	pg_assert_same(array('Save' => 'Kaydet', 'Cancel' => 'İptal'), $result['map'], 'the key is gone, the others keep their order');
	pg_assert_same(array('Bold'), $result['removed']);
	pg_assert_same(array('Italic'), $result['missing']);
}

// Development's file plus the branch's own edits.
function test_lang_files_merge3()
{
	$base = array('A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd');
	$dev = array('A' => 'a', 'B' => 'b2', 'C' => 'c', 'D' => 'd', 'E' => 'e');
	$branch = array('A' => 'a1', 'B' => 'b3', 'D' => 'd', 'F' => 'f');

	$merged = pg_lang_merge3($base, $branch, $dev);

	pg_assert_same(array('A' => 'a1', 'B' => 'b3', 'D' => 'd', 'E' => 'e', 'F' => 'f'), $merged);
	pg_assert_same(array('A', 'B', 'D', 'E', 'F'), array_keys($merged), "development's order, the branch's new keys at the end");

	pg_assert_same(array('C' => 'c2'), pg_lang_merge3(array('C' => 'c'), array(), array('C' => 'c2')), 'a key the branch removed but development changed stays');
	pg_assert_same(array('X' => 'x'), pg_lang_merge3(array(), array('X' => 'x'), array('X' => 'x')), 'both added the same key once');
	pg_assert_same(array('X' => 'branch'), pg_lang_merge3(array(), array('X' => 'branch'), array('X' => 'dev')), 'both added one key: the branch value wins');
	pg_assert_same(array('Y' => 'y'), pg_lang_merge3(array(), array(), array('Y' => 'y')), 'development alone added a key');
}

function test_lang_files_shard_problems()
{
	$good = pg_lang_file_encode(array('Save' => 'Kaydet', 'save' => 'kaydet'));

	pg_assert_same(array(), pg_lang_shard_problems('s', $good), 'a shard in its exact form');

	$wrong = pg_lang_shard_problems('a', $good);
	pg_assert_true(count($wrong) === 2, 'both keys belong in s.json');
	pg_assert_true(strpos($wrong[0], 'key belongs in s.json: Save') === 0);

	$unsorted = "{\n    \"save\": \"kaydet\",\n    \"Save\": \"Kaydet\"\n}\n";
	pg_assert_same(1, count(pg_lang_shard_problems('s', $unsorted)), 'out of order');

	$twice = "{\n    \"Save\": \"Kaydet\",\n    \"Save\": \"Kaydet\"\n}\n";
	pg_assert_same(1, count(pg_lang_shard_problems('s', $twice)), 'a key written twice');

	pg_assert_same(1, count(pg_lang_shard_problems('s', rtrim($good))), 'no final newline');
	pg_assert_same(1, count(pg_lang_shard_problems('s', '{"Save": ')), 'not valid JSON');
	pg_assert_same(1, count(pg_lang_shard_problems('s', "[]\n")), 'a list, not an object');

	$number = pg_lang_shard_problems('s', "{\n    \"Save\": 5\n}\n");
	pg_assert_true(in_array('value is not a string: Save', $number, true), 'a value that is not a string');
}

function test_lang_files_read_folder()
{
	$dir = sys_get_temp_dir() . '/pg_lang_folder_' . getmypid();
	@mkdir($dir);

	pg_assert_same(null, pg_lang_read_folder($dir), 'a folder with no shard');
	pg_assert_same(null, pg_lang_read_folder($dir . '/missing'), 'no folder');

	file_put_contents($dir . '/s.json', pg_lang_file_encode(array('Save' => 'Kaydet')));
	file_put_contents($dir . '/a.json', pg_lang_file_encode(array('Apple' => 'Elma')));
	file_put_contents($dir . '/b.json', '{broken');
	file_put_contents($dir . '/notes.txt', 'not a shard');

	pg_assert_same(array('Apple' => 'Elma', 'Save' => 'Kaydet'), pg_lang_read_folder($dir), 'shards in name order; a broken shard skipped');
	pg_assert_same(array('Apple' => 'Elma', 'Save' => 'Kaydet'), pg_lang_read_folder($dir . '/'), 'a trailing slash');

	foreach (array('s.json', 'a.json', 'b.json', 'notes.txt') as $name) {
		@unlink($dir . '/' . $name);
	}
	@rmdir($dir);
}

// A language's folder of shards wins over its single file, also when an
// update left the old file beside it; an empty folder does not count.
function test_lang_files_source_and_map()
{
	$local = sys_get_temp_dir() . '/pg_lang_local_' . getmypid();
	@mkdir($local);
	@mkdir($local . '/xx');

	pg_assert_same(null, pg_lang_source('xx', $local), 'neither a shard nor a file');
	pg_assert_same(array(), pg_lang_map('xx', $local), 'no language: an empty map');

	file_put_contents($local . '/xx.json', '{"Save": "Old"}');

	pg_assert_same($local . '/xx.json', pg_lang_source('xx', $local), 'an empty folder: the single file');
	pg_assert_same(array('Save' => 'Old'), pg_lang_map('xx', $local));

	file_put_contents($local . '/xx/s.json', pg_lang_file_encode(array('Save' => 'Kaydet')));

	pg_assert_same($local . '/xx', pg_lang_source('xx', $local), 'the folder wins');
	pg_assert_same(array('Save' => 'Kaydet'), pg_lang_map('xx', $local), 'the stale single file is not read');

	pg_assert_same(null, pg_lang_source('../xx', $local), 'no path from the code');
	pg_assert_same(null, pg_lang_source('', $local), 'no empty code');

	file_put_contents($local . '/yy.json', '{broken');
	pg_assert_same(array(), pg_lang_map('yy', $local), 'a single file that does not decode');

	@unlink($local . '/xx/s.json');
	@rmdir($local . '/xx');
	@unlink($local . '/xx.json');
	@unlink($local . '/yy.json');
	@rmdir($local);
}

// The compiled cache of a language sits in data/temp as lang_<code>.php; a
// code that is not a plain name builds no path.
function test_lang_files_cache_path()
{
	pg_assert_same('/x/temp/lang_tr.php', pg_lang_cache_path('tr', '/x/temp'));
	pg_assert_same('/x/temp/lang_pt-BR.php', pg_lang_cache_path('pt-BR', '/x/temp/'), 'a trailing slash');
	pg_assert_same(pg_lang_cache_useful() ? PG_FUNCTIONS_DIR . '/data/temp/lang_en.php' : null, pg_lang_cache_path('en'), 'data/temp by default, where the cache is of use');

	foreach (array('', '../tr', 'tr/x', 'tr.php', "tr\0", str_repeat('a', 33)) as $code) {
		pg_assert_same(null, pg_lang_cache_path($code, '/x/temp'), 'no path from "' . $code . '"');
	}
}

// Without OPcache no compiled cache is read or written: compiling it takes
// more memory than the JSON files it stands for.
function test_lang_files_cache_only_with_opcache()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); require PG_FUNCTIONS_DIR . "/includes/fn/lang_files.php"; echo json_encode(array(pg_lang_cache_useful(), pg_lang_cache_path("tr") !== null, pg_lang_cache_path("tr", "/x") !== null, extension_loaded("Zend OPcache")));';

	foreach (array('0' => false, '1' => true) as $value => $wanted) {
		$answer = json_decode((string) exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable=1 -d opcache.file_cache_only=0 -d opcache.enable_cli=' . $value . ' -r ' . escapeshellarg($code)), true);

		pg_assert_true(is_array($answer), 'the process answers');
		pg_assert_same($wanted && $answer[3], $answer[0], 'opcache.enable_cli=' . $value);
		pg_assert_same($answer[0], $answer[1], 'the default folder follows it');
		pg_assert_true($answer[2], 'a folder named by the caller is kept');
	}
}

// The words are the same read from the compiled cache and from the shards.
function test_lang_files_cache_gives_the_shards_words()
{
	$temp = sys_get_temp_dir() . '/pg_lang_same_temp_' . getmypid();
	@mkdir($temp);

	$shards = pg_lang_read_folder(PG_FUNCTIONS_DIR . '/includes/local/tr');

	pg_assert_true(count($shards) > 10000, 'the shipped Turkish is read');
	pg_assert_true($shards === pg_lang_map('tr', null, $temp), 'the map that writes the cache');
	pg_assert_true(is_file($temp . '/lang_tr.php'), 'the cache is written');
	pg_assert_true($shards === pg_lang_map('tr', null, $temp), 'the map read from the cache');
	pg_assert_true($shards === pg_lang_map('tr'), 'the map lang() reads');

	@unlink($temp . '/lang_tr.php');
	@rmdir($temp);
}

// The signature changes with any source file's name, time or size, and with
// a file added or gone; the order the files are listed in does not matter.
function test_lang_files_cache_signature()
{
	$stats = array('a.json' => array(1000, 10), 's.json' => array(2000, 20));
	$signature = pg_lang_cache_signature($stats);

	pg_assert_same($signature, pg_lang_cache_signature(array('s.json' => array(2000, 20), 'a.json' => array(1000, 10))), 'order does not count');
	pg_assert_true($signature !== pg_lang_cache_signature(array('a.json' => array(1000, 10), 's.json' => array(2001, 20))), 'a newer shard');
	pg_assert_true($signature !== pg_lang_cache_signature(array('a.json' => array(999, 10), 's.json' => array(2000, 20))), 'an older shard (a copy keeping old times)');
	pg_assert_true($signature !== pg_lang_cache_signature(array('a.json' => array(1000, 11), 's.json' => array(2000, 20))), 'another size');
	pg_assert_true($signature !== pg_lang_cache_signature(array('a.json' => array(1000, 10))), 'a shard gone');
	pg_assert_true($signature !== pg_lang_cache_signature($stats + array('b.json' => array(1000, 10))), 'a shard added');
	pg_assert_true($signature !== pg_lang_cache_signature(array('b.json' => array(1000, 10), 's.json' => array(2000, 20))), 'a shard renamed');
}

// The cache file: the Pinegrap header, a gate so it cannot run as a page,
// and an array that gives back every key and text exactly.
function test_lang_files_cache_text()
{
	$map = array(
		'Save' => 'Kaydet',
		"It's" => 'Bu \' ve \\ ve "',
		'End ?> <?php' => '?>',
		'10001' => '10001',
		"Line\nbreak" => "Satır\r\nsonu\0",
		'Ürün' => 'Ürün ı ğ ş',
	);

	$text = pg_lang_cache_text('sig1', $map);

	pg_assert_same(0, strpos($text, "<?php\n/**\n * Pinegrap - Enterprise Website Platform\n"), 'the Pinegrap header');
	pg_assert_true(strpos($text, "if (!defined('PG_FUNCTIONS_DIR')) {\n    exit;\n}\n") !== false, 'the gate');

	$file = sys_get_temp_dir() . '/pg_lang_cache_text_' . getmypid() . '.php';
	file_put_contents($file, $text);
	$data = include $file;
	@unlink($file);

	pg_assert_same(array('signature' => 'sig1', 'map' => $map), $data, 'every key and text back');
}

// pg_lang_map() with a cache folder: the first read writes the compiled
// file, the next reads it, a changed shard rebuilds it, a folder it cannot
// write to only costs the cache.
function test_lang_files_map_cache()
{
	$local = sys_get_temp_dir() . '/pg_lang_cache_local_' . getmypid();
	$temp = sys_get_temp_dir() . '/pg_lang_cache_temp_' . getmypid();
	@mkdir($local);
	@mkdir($local . '/xx');
	@mkdir($temp);

	file_put_contents($local . '/xx/s.json', pg_lang_file_encode(array('Save' => 'Kaydet')));
	touch($local . '/xx/s.json', 1000000000);

	$cache = $temp . '/lang_xx.php';

	pg_assert_same(array('Save' => 'Kaydet'), pg_lang_map('xx', $local, $temp), 'read from the shards');
	pg_assert_true(is_file($cache), 'the cache is written');
	pg_assert_same(array(), glob($temp . '/*.tmp-*'), 'no temporary file left');

	// A cache whose signature matches is read instead of the shards.
	$data = include $cache;
	file_put_contents($cache, pg_lang_cache_text($data['signature'], array('Save' => 'From cache')));
	pg_assert_same(array('Save' => 'From cache'), pg_lang_map('xx', $local, $temp), 'read from the cache');

	// A shard edited, even to an older time, rebuilds it.
	file_put_contents($local . '/xx/s.json', pg_lang_file_encode(array('Save' => 'Kaydet!')));
	touch($local . '/xx/s.json', 999999999);
	pg_assert_same(array('Save' => 'Kaydet!'), pg_lang_map('xx', $local, $temp), 'a changed shard');
	$data = include $cache;
	pg_assert_same(array('Save' => 'Kaydet!'), $data['map'], 'the cache rebuilt');

	// A shard added.
	file_put_contents($local . '/xx/a.json', pg_lang_file_encode(array('Apple' => 'Elma')));
	pg_assert_same(array('Apple' => 'Elma', 'Save' => 'Kaydet!'), pg_lang_map('xx', $local, $temp), 'a new shard');

	// A cache that does not parse is rebuilt.
	file_put_contents($cache, "<?php\nreturn array(");
	pg_assert_same(array('Apple' => 'Elma', 'Save' => 'Kaydet!'), pg_lang_map('xx', $local, $temp), 'a broken cache');
	$data = include $cache;
	pg_assert_same(array('Apple' => 'Elma', 'Save' => 'Kaydet!'), $data['map'], 'the broken cache rewritten');

	// The single file is cached the same way.
	file_put_contents($local . '/yy.json', '{"Save": "Tek"}');
	pg_assert_same(array('Save' => 'Tek'), pg_lang_map('yy', $local, $temp), 'a single file');
	pg_assert_true(is_file($temp . '/lang_yy.php'), 'a single file cached');

	// No language, or a folder the cache cannot be written to.
	pg_assert_same(array(), pg_lang_map('zz', $local, $temp), 'no language');
	pg_assert_true(!is_file($temp . '/lang_zz.php'), 'nothing cached for no language');
	pg_assert_same(array('Save' => 'Tek'), pg_lang_map('yy', $local, $temp . '/missing'), 'no cache folder');

	foreach (array($local . '/xx/s.json', $local . '/xx/a.json', $local . '/yy.json', $cache, $temp . '/lang_yy.php') as $file) {
		@unlink($file);
	}
	@rmdir($local . '/xx');
	@rmdir($local);
	@rmdir($temp);
}

// A stream wrapper over a real folder whose folder stat has no write bit for
// anyone (mode 0555), as PHP on Windows reports a folder with the read-only
// attribute OneDrive and Explorer set; files in it are read and written
// through to the real folder. pglangro://<real folder path>.
class pg_lang_files_test_readonly_folder
{
	public $context;

	private $handle;

	private static function real($path)
	{
		return substr((string) $path, strlen('pglangro://'));
	}

	public function url_stat($path, $flags)
	{
		$real = self::real($path);

		if (is_dir($real)) {
			return array('mode' => 040555, 'nlink' => 2);
		}

		$stat = @stat($real);

		return is_array($stat) ? $stat : false;
	}

	public function stream_open($path, $mode, $options, &$opened)
	{
		$this->handle = @fopen(self::real($path), $mode);

		return $this->handle !== false;
	}

	public function stream_write($data)
	{
		return fwrite($this->handle, $data);
	}

	public function stream_read($count)
	{
		return fread($this->handle, $count);
	}

	public function stream_eof()
	{
		return feof($this->handle);
	}

	public function stream_stat()
	{
		return fstat($this->handle);
	}

	// PHP 8.6 makes file_put_contents(), fclose() and copy() answer false when
	// the flush fails, and a wrapper without stream_flush() fails every flush.
	public function stream_flush()
	{
		return fflush($this->handle);
	}

	public function stream_close()
	{
		fclose($this->handle);
	}

	public function stream_set_option($option, $arg1, $arg2)
	{
		return false;
	}

	public function stream_lock($operation)
	{
		return flock($this->handle, $operation);
	}

	public function rename($from, $to)
	{
		return rename(self::real($from), self::real($to));
	}

	public function unlink($path)
	{
		return unlink(self::real($path));
	}
}

// A folder is_writable() calls closed but that takes a file still gets the
// compiled cache: the write answers, not is_writable().
function test_lang_files_cache_write_readonly_attribute_folder()
{
	$dir = sys_get_temp_dir() . '/pg_lang_cache_ro_' . getmypid();
	@mkdir($dir);
	stream_wrapper_register('pglangro', 'pg_lang_files_test_readonly_folder');

	try {
		pg_assert_false(is_writable('pglangro://' . $dir), 'the folder reads as closed');
		pg_assert_true(pg_lang_cache_write('pglangro://' . $dir . '/lang_xx.php', 'sig', array('Save' => 'Kaydet')), 'written');
	} finally {
		stream_wrapper_unregister('pglangro');
	}

	$data = include $dir . '/lang_xx.php';
	pg_assert_same(array('signature' => 'sig', 'map' => array('Save' => 'Kaydet')), $data, 'the cache file');

	@unlink($dir . '/lang_xx.php');
	@rmdir($dir);
}

// A language file already there is replaced, and no temporary file is left.
function test_lang_files_write_file_replaces_existing()
{
	$file = sys_get_temp_dir() . '/pg_lang_write_' . getmypid() . '.json';
	file_put_contents($file, 'old');

	pg_assert_true(pg_lang_write_file($file, 'new'), 'written');
	pg_assert_same('new', file_get_contents($file), 'replaced');
	pg_assert_same(array(), glob($file . '.tmp-*'), 'no temporary file left');

	@unlink($file);
}

// A Turkish value that says "sen" to its reader is a problem; the pronoun only
// counts as a whole word, and a key on the allow-list is let through.
function test_lang_files_tone_problems()
{
	$refused = array('sen', 'seni', 'sana', 'senin', 'sende', 'senden', 'Seni', 'SENİ', 'SENİN');

	foreach ($refused as $word) {
		$problems = pg_lang_tone_problems(array('Some key' => 'Bu iş ' . $word . ', bekliyor.'));
		pg_assert_same(1, count($problems), $word . ' is refused');
		pg_assert_true(strpos($problems[0], 'Some key') !== false, $word . ': the line names the key');
	}

	$allowed = array(
		'One' => 'Sizi bekleyen bir iş var, siz seçin.',
		'Two' => 'Seksen senet, bir desen ve sanat; esenlik, sendeleme.',
		'Three' => 'Kaydet',
		'Four' => '',
	);
	pg_assert_same(array(), pg_lang_tone_problems($allowed), 'the pronoun inside another word');

	$listed = pg_lang_tone_allowed();
	pg_assert_same(array(), pg_lang_tone_problems(array($listed[0] => 'Seni özledik.')), 'a key on the allow-list');
}

// The shipped Turkish says "siz" to its reader, and the allow-list holds no
// key that no longer needs it.
function test_lang_files_shipped_turkish_says_siz()
{
	$map = pg_test_language_map('tr');
	pg_assert_same(array(), pg_lang_tone_problems($map), 'the shipped values');

	foreach (pg_lang_tone_allowed() as $key) {
		pg_assert_true(isset($map[$key]), 'the allowed key exists: ' . $key);
		pg_assert_same(1, count(pg_lang_tone_problems(array('x' => $map[$key]))), 'the allowed key still needs its place: ' . $key);
	}
}

// Without OPcache lang() reads a word from the language's index: every key of
// the shipped languages gives the text its shards give, a changed shard
// rebuilds the index, and a folder that takes no file means the map.
function test_lang_files_index_gives_every_word_of_the_map()
{
	$temp = sys_get_temp_dir() . '/pg_lang_index_temp_' . getmypid();
	$local = PG_FUNCTIONS_DIR . '/includes/local';
	@mkdir($temp);

	foreach (array('tr', 'de') as $code) {
		$index = pg_lang_index_open($code, $local, $temp);

		pg_assert_true(is_object($index), $code . ': the index is written and opened');

		$wrong = array();

		foreach (pg_lang_read_folder($local . '/' . $code) as $key => $text) {
			if (pg_lang_index_word($index, (string) $key) !== $text) {
				$wrong[] = $key;
			}

			$index->words = array();
		}

		pg_assert_same(array(), array_slice($wrong, 0, 3), $code . ': every word reads as in the shards');
		pg_assert_same(null, pg_lang_index_word($index, 'No such text ' . $code), $code . ': a text the language does not know');
		pg_assert_same(null, pg_lang_index_word($index, 'No such text ' . $code), $code . ': asked again');
		fclose($index->handle);
		@unlink($temp . '/lang_' . $code . '.idx');
	}

	pg_assert_same(array(), glob($temp . '/*'), 'no temporary file left');
	@rmdir($temp);
}

function test_lang_files_index_follows_the_files()
{
	$local = sys_get_temp_dir() . '/pg_lang_index_local_' . getmypid();
	$temp = sys_get_temp_dir() . '/pg_lang_index_built_' . getmypid();
	@mkdir($local);
	@mkdir($local . '/xx');
	@mkdir($temp);

	$long = str_repeat('Uzun metin. ', 400);
	file_put_contents($local . '/xx/a.json', pg_lang_file_encode(array('Both' => 'ilk', 'Long' => $long, 'Empty' => '')));
	file_put_contents($local . '/xx/b.json', '{"Both": "sonraki", "10001": "sayı", "Broken": ["no text"]}');
	file_put_contents($local . '/xx/c.json', '{"Broken":');

	$index = pg_lang_index_open('xx', $local, $temp);
	$read = array();

	foreach (array('Both', 'Long', 'Empty', '10001', 'Broken') as $key) {
		$read[] = pg_lang_index_word($index, $key);
	}

	pg_assert_same(array('sonraki', $long, '', 'sayı', null), $read, 'the later shard wins, a long text whole, an empty one, a number, no text');

	// The request that holds the old index open keeps reading it.
	file_put_contents($local . '/xx/b.json', '{"Both": "yeni metin"}');
	$new = pg_lang_index_open('xx', $local, $temp);
	$index->words = array();

	pg_assert_same('yeni metin', pg_lang_index_word($new, 'Both'), 'a changed shard rebuilds it');
	pg_assert_same('sonraki', pg_lang_index_word($index, 'Both'), 'a request already reading is not disturbed');

	// A file cut short is not read; it is written again.
	fclose($index->handle);
	fclose($new->handle);
	file_put_contents($temp . '/lang_xx.idx', substr((string) file_get_contents($temp . '/lang_xx.idx'), 0, -5));
	$again = pg_lang_index_open('xx', $local, $temp);
	pg_assert_same('yeni metin', pg_lang_index_word($again, 'Both'), 'an index cut short is written again');
	fclose($again->handle);

	pg_assert_same(null, pg_lang_index_open('xx', $local, $temp . '/missing'), 'no folder to write in: the map');
	pg_assert_same(null, pg_lang_index_open('xx', $local), 'a caller\'s own files without a folder of its own: the map');
	pg_assert_same(null, pg_lang_index_open('en'), 'a language in a single file: the map');
	pg_assert_same(null, pg_lang_index_path('../tr', $temp), 'no path from the code');

	array_map('unlink', array_merge(glob($local . '/xx/*'), glob($temp . '/*')));
	@rmdir($local . '/xx');
	@rmdir($local);
	@rmdir($temp);
}

// lang() itself, in a process without OPcache and in one with it: the same
// words, filled in the same way.
function test_lang_files_lang_speaks_the_same_with_and_without_opcache()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("SOFTWARE_LANGUAGE", "tr"); require PG_FUNCTIONS_DIR . "/includes/fn/lang_files.php"; require PG_FUNCTIONS_DIR . "/includes/fn/lang.php";
$out = array(lang("Save"), lang("no such text here"), lang(array("string" => "{var:1} views", "vars" => 5)), lang(array("string" => "Save", "language" => "de")), lang(array("string" => "no such", "if_known" => true)));
$words = array_slice(array_keys(pg_lang_read_folder(PG_FUNCTIONS_DIR . "/includes/local/tr")), 0, 5000);
$out[] = md5(implode("|", array_map(function ($word) { return lang(array("string" => (string) $word, "vars" => array("a", "b"), "suffix" => "s")); }, $words)));
echo json_encode($out);';
	$answers = array();

	foreach (array('0', '1') as $value) {
		$answers[] = json_decode((string) exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable=1 -d opcache.file_cache_only=0 -d opcache.enable_cli=' . $value . ' -r ' . escapeshellarg($code)), true);
	}

	pg_assert_same('Kaydet', $answers[0][0] ?? null, 'read without OPcache');
	pg_assert_same($answers[1], $answers[0], 'the same with it');
}
