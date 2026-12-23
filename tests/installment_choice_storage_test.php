<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The instalment choice of a custom checkout layout where the browser refuses
 * storage: the .installment_box click handler of frontend.src.js and of its
 * twin frontend.min.js runs under Node against fake boxes and localStorage.
 * Reading window.localStorage itself throws where storage is blocked, and a
 * full one throws on writing; the clicked choice is then still the one
 * selected and no script fails.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The statement that binds the boxes' click handler; '' when it is not found.
function installment_choice_storage_test_script($suffix)
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/frontend.' . $suffix . '.js');

	if (!preg_match('/software_\$\([\'"]\.installment_box[\'"]\)\.click\(/', $source, $found, PREG_OFFSET_CAPTURE)) {
		return '';
	}

	$start = $found[0][1];

	if (!preg_match('/software_\$\([\'"]#card_number[\'"]\)\.on\(/', $source, $found, PREG_OFFSET_CAPTURE, $start)) {
		return '';
	}

	return rtrim(substr($source, $start, $found[0][1] - $start), ", \n");
}

function installment_choice_storage_test_harness()
{
	return <<<'JS'
var vm = require('vm');

// mode: 'ok' keeps values, 'blocked' throws on window.localStorage itself,
// 'full' reads but refuses every write, 'broken' holds a value that is not JSON.
function report(script, mode) {
    var store = mode === 'broken' ? { radio_installment_: '{' } : {}, errors = [], handler = null;

    // The layouts' radios carry no id.
    var radios = ['1', '2', '3'].map(function (value) {
        return { id: '', value: value, checked: value === '1' };
    });

    function choose(radio) {
        radios.forEach(function (other) { other.checked = (other === radio); });
    }

    var world = vm.createContext({
        software_$: function (target) {
            return {
                click: function (fn) { handler = fn; },
                find: function () {
                    return {
                        prop: function (name, on) { if (on) { choose(target.radio); } },
                        each: function (fn) { fn.call(target.radio); }
                    };
                }
            };
        }
    });
    world.window = world;
    Object.defineProperty(world, 'localStorage', {
        get: function () {
            if (mode === 'blocked') { throw new Error('SecurityError'); }
            return {
                getItem: function (k) { return (k in store) ? store[k] : null; },
                setItem: function (k, v) { if (mode === 'full') { throw new Error('QuotaExceededError'); } store[k] = String(v); }
            };
        }
    });

    vm.runInContext(script, world);

    return {
        chosen: [1, 2, 1, 0].map(function (index) {
            try { handler.call({ radio: radios[index] }); } catch (e) { errors.push(String(e.message || e)); }
            return radios.filter(function (radio) { return radio.checked; }).map(function (radio) { return radio.value; }).join(',');
        }),
        kept: store.radio_installment_ || null,
        errors: errors
    };
}

var out = {};
Object.keys(SCRIPTS).forEach(function (suffix) {
    out[suffix] = {};
    ['ok', 'blocked', 'full', 'broken'].forEach(function (mode) { out[suffix][mode] = report(SCRIPTS[suffix], mode); });
});
process.stdout.write(JSON.stringify(out));
JS;
}

// The scenarios' answers; null without Node.
function installment_choice_storage_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pginst') : false;

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var SCRIPTS = ' . json_encode(array(
		'src' => installment_choice_storage_test_script('src'),
		'min' => installment_choice_storage_test_script('min'),
	)) . ";\n" . installment_choice_storage_test_harness());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);

	return $result = is_array($answer) ? $answer : array('error' => implode("\n", $out));
}

function installment_choice_storage_test_check($modes, $kept)
{
	$run = installment_choice_storage_test_run();

	if ($run === null) {
		return;
	}

	foreach (array('src', 'min') as $suffix) {
		foreach ($modes as $mode) {
			$name = 'frontend.' . $suffix . '.js, ' . $mode;
			pg_assert_true(isset($run[$suffix][$mode]), $name . ' ran: ' . ($run['error'] ?? ''));
			pg_assert_same(array(), $run[$suffix][$mode]['errors'], $name . ': no script fails');
			pg_assert_same(array('2', '3', '2', '1'), $run[$suffix][$mode]['chosen'], $name . ': the clicked choice is the one selected');
			pg_assert_same($kept, $run[$suffix][$mode]['kept'], $name . ': what is kept');
		}
	}
}

function test_installment_choice_handler_is_found_in_both_twins()
{
	pg_assert_true(installment_choice_storage_test_script('src') !== '', 'frontend.src.js');
	pg_assert_true(installment_choice_storage_test_script('min') !== '', 'frontend.min.js');
}

function test_installment_choice_works_where_storage_is_refused()
{
	installment_choice_storage_test_check(array('blocked', 'full'), null);
}

function test_installment_choice_is_kept_where_storage_works()
{
	installment_choice_storage_test_check(array('ok', 'broken'), '{"checked":true}');
}
