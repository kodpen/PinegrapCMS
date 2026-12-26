<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping methods of the classic Express Order page,
 * software.init_shipping() of frontend.src.js and of its twin frontend.min.js,
 * run under Node against a small stand-in for jQuery: after a failed request
 * the page says so and the same address is asked for again, and an answer that
 * belongs to an older address is not drawn; the method the visitor chose is
 * never replaced by the page.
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

// The function's own text, "function(...) {...}"; '' when it is not found.
function express_order_methods_retry_test_function($suffix)
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/frontend.' . $suffix . '.js');

	return preg_match('/init_shipping: ?(function\(\w+\) ?\{.*?\}),\s*tab_count:/s', $source, $found) ? $found[1] : '';
}

function express_order_methods_retry_test_harness()
{
	return <<<'JS'
var vm = require('vm');

// steps, in turn: ["set", field, value], ["fire", field, event], ["window", event],
// ["wait", ms], ["pick", method], ["answer", request, method name, the server's choice], ["refuse", request, text],
// ["fail", request, status], ["hold"] and ["release"] (a fade that has not ended yet).
function report(script, steps) {
    var values = { address_1: '1 Main St', state: 'TX', zip_code: '78701', country: 'US' };
    var picked = 0, onPick = null, listeners = [], requests = [], timers = [], clock = 0, held = null, drawn = [], errors = [];

    function box(shown) {
        var set = { shown: shown, text: '', hide: function () { set.shown = false; return set; },
            fadeIn: function () { set.shown = true; return set; },
            fadeOut: function (done) {
                function end() { set.shown = false; if (done) { done.call(set); } }
                if (held && done) { held.push(end); } else { end(); }
                return set;
            },
            html: function (text) { set.text = text; return set; },
            is: function () { return false; },
            empty: function () { drawn = []; return set; },
            append: function (row) { drawn.push(row); return set; } };
        return set;
    }

    var message = box(true), heading = box(true), methods = box(true);

    function nothing() {
        var set = { length: 0, prop: function () { return set; }, val: function () {}, html: function () { return set; }, hide: function () { return set; },
            fadeIn: function () { return set; }, fadeOut: function () { return set; }, change: function () { return set; }, on: function () { return set; } };
        return set;
    }

    var win = { window: true };

    function $(selector, scope) {
        if (selector === win) {
            return { on: function (names, fn) { listeners.push({ target: 'window', names: names.split(' '), fn: fn }); } };
        }
        if (selector === '#p_message') { return message; }
        if (selector === '#p_method_heading') { return heading; }
        if (selector === '#p_methods') { return methods; }
        if (selector === '.method_row') { return { prop: function () { return '<row>'; } }; }
        if (selector === '<row>') { return { row: true, name: '' }; }
        if (scope && scope.row) {
            var part = nothing();
            if (selector === 'input') { part.prop = function (name, value) { if (name === 'value') { scope.id = value; } if (name === 'checked') { scope.ticked = value; } return part; }; }
            if (selector === '.name') { part.html = function (text) { scope.name = text; return part; }; }
            return part;
        }
        if (selector === '[name=p_method]') { return { on: function (events, fn) { onPick = fn; } }; }
        if (selector === '[name=p_method]:checked') { return { val: function () { return String(picked); } }; }
        var field = /^\[name=p_(\w+)\]$/.exec(selector);
        if (field && values[field[1]] !== undefined) {
            return { length: 1, val: function () { return values[field[1]]; }, prop: function () { return true; } };
        }
        if (selector.indexOf(',') !== -1) {
            var set = {
                change: function (fn) { return set.on('change', fn); },
                on: function (names, fn) { listeners.push({ target: selector, names: names.split(' '), fn: fn }); return set; }
            };
            return set;
        }
        return nothing();
    }

    $.each = function (list, fn) { (list || []).forEach(function (item, index) { fn(index, item); }); };
    $.ajax = function (options) {
        var done = [], fail = [], request = { data: JSON.parse(options.data) };
        requests.push(request);
        request.answer = function (response) { done.forEach(function (fn) { fn(response); }); };
        request.refuse = function (status) { fail.forEach(function (fn) { fn({ status: status }, 'error', ''); }); };
        var promise = { done: function (fn) { done.push(fn); return promise; }, fail: function (fn) { fail.push(fn); return promise; } };
        return promise;
    };

    var world = vm.createContext({
        software_$: $, window: win, software_path: '/', software_directory: 'software', JSON: JSON,
        lang: function (text) { return 'tr:' + text; },
        software: { h: function (text) { return text; }, find: function (list, key, value) { return list.filter(function (one) { return one[key] == value; })[0]; } },
        setTimeout: function (fn, ms) { timers.push({ at: clock + ms, fn: fn }); return timers.length; },
        clearTimeout: function (id) { if (timers[id - 1]) { timers[id - 1].fn = null; } }
    });

    function fire(target, name) {
        listeners.forEach(function (one) {
            var hit = (target === 'window') ? one.target === 'window' : one.target.indexOf('p_' + target + ']') !== -1;
            if (hit && one.names.indexOf(name) !== -1) { one.fn({}); }
        });
    }

    function run(step) {
        var i;
        switch (step[0]) {
            case 'set': values[step[1]] = step[2]; break;
            case 'fire': fire(step[1], step[2]); break;
            case 'window': fire('window', step[1]); break;
            case 'wait':
                clock += step[1];
                for (i = 0; i < timers.length; i++) { if (timers[i].fn && timers[i].at <= clock) { var due = timers[i].fn; timers[i].fn = null; due(); } }
                break;
            case 'answer': requests[step[1]].answer({ status: 'success', arrival_date: '', shipping_methods: [{ id: 1, name: step[2], cost: 5 }, { id: 2, name: step[2] + ' 2', cost: 9 }],
                choice: step[3] || { chosen: '', default: '1', state: '', notice: '' } }); break;
            case 'pick': picked = step[1]; drawn.forEach(function (row) { row.ticked = row.id == picked; }); onPick(); break;
            case 'refuse': requests[step[1]].answer({ status: 'error', message: step[2] }); break;
            case 'fail': requests[step[1]].refuse(step[2]); break;
            case 'hold': held = []; break;
            case 'release': var ends = held; held = null; ends.forEach(function (end) { end(); }); break;
        }
    }

    try {
        vm.runInContext('(' + script + ')', world)({ ship_to_id: 5, prefix: 'p_', selected_method_id: 0 });
        steps.forEach(run);
    } catch (e) { errors.push(String(e.stack || e)); }

    return {
        errors: errors,
        asked: requests.map(function (request) { return request.data.zip_code; }),
        own: requests.map(function (request) { return request.data.chosen_method_id; }),
        ticked: drawn.filter(function (row) { return row.ticked; }).map(function (row) { return row.id; }),
        cost: world.software.recipients ? world.software.recipients[5].shipping_cost : null,
        message: message.shown ? message.text : '',
        methods: methods.shown ? drawn.map(function (row) { return row.name; }) : [],
        left: drawn.length
    };
}

var out = {};
Object.keys(SCRIPTS).forEach(function (suffix) { out[suffix] = report(SCRIPTS[suffix], STEPS); });
process.stdout.write(JSON.stringify(out));
JS;
}

// The answers for each twin, "frontend.<suffix>.js" => answer; empty without Node.
function express_order_methods_retry_test_run($steps)
{
	if (!function_exists('exec')) {
		return array();
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgship') : false;

	if ($file === false) {
		return array();
	}

	file_put_contents($file, 'var SCRIPTS = ' . json_encode(array(
		'src' => express_order_methods_retry_test_function('src'),
		'min' => express_order_methods_retry_test_function('min'),
	)) . ', STEPS = ' . json_encode($steps) . ";\n" . express_order_methods_retry_test_harness());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'the script ran: ' . implode("\n", $out));

	if (!is_array($answer)) {
		return array();
	}

	pg_assert_same(array(), $answer['src']['errors'], 'frontend.src.js: no script error');
	pg_assert_same(array(), $answer['min']['errors'], 'frontend.min.js: no script error');

	return array('frontend.src.js' => $answer['src'], 'frontend.min.js' => $answer['min']);
}

function express_order_methods_retry_test_message()
{
	return 'tr:The shipping methods cannot be read now. They will be asked for again when there is a connection.';
}

function test_express_order_methods_script_is_found_in_both_twins()
{
	pg_assert_true(express_order_methods_retry_test_function('src') !== '', 'frontend.src.js');
	pg_assert_true(express_order_methods_retry_test_function('min') !== '', 'frontend.min.js');
}

function test_express_order_methods_are_drawn()
{
	foreach (express_order_methods_retry_test_run(array(array('answer', 0, 'Ground'), array('fire', 'zip_code', 'change'), array('fire', 'zip_code', 'blur'), array('window', 'online'), array('wait', 60000))) as $file => $answer) {
		pg_assert_same(array('Ground', 'Ground 2'), $answer['methods'], $file);
		pg_assert_same('', $answer['message'], $file);
		pg_assert_same(array('78701'), $answer['asked'], $file . ': an address that was answered is not asked for again');
	}
}

function test_express_order_methods_failure_is_said()
{
	foreach (array(0, 500) as $status) {
		foreach (express_order_methods_retry_test_run(array(array('fail', 0, $status))) as $file => $answer) {
			pg_assert_same(express_order_methods_retry_test_message(), $answer['message'], $file);
		}
	}
}

// A site page's scripts know only the texts of the page's own map.
function test_express_order_methods_sentence_is_translated_on_the_page()
{
	$key = substr(express_order_methods_retry_test_message(), 3);
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('"' . $key . '":"\' . escape_javascript(lang(\'' . $key . '\')) . \'"', $source);
}

function test_express_order_methods_failure_takes_the_earlier_address_off()
{
	$steps = array(array('answer', 0, 'Ground'), array('set', 'zip_code', '10001'), array('fire', 'zip_code', 'change'), array('fail', 1, 0));

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(array(), $answer['methods'], $file);
		pg_assert_same(0, $answer['left'], $file . ': no hidden method is left to be sent');
	}
}

function test_express_order_methods_are_asked_for_again()
{
	$ways = array(
		'the connection is back' => array('window', 'online'),
		'a field is left unchanged' => array('fire', 'zip_code', 'blur'),
		'the clock' => array('wait', 10000),
	);

	foreach ($ways as $name => $way) {
		foreach (express_order_methods_retry_test_run(array(array('fail', 0, 0), $way, array('answer', 1, 'Ground'))) as $file => $answer) {
			pg_assert_same(array('78701', '78701'), $answer['asked'], $file . ', ' . $name);
			pg_assert_same(array('Ground', 'Ground 2'), $answer['methods'], $file . ', ' . $name);
			pg_assert_same('', $answer['message'], $file . ', ' . $name . ': the sentence is gone');
		}
	}
}

function test_express_order_methods_clock_leaves_an_error_of_the_server_alone()
{
	foreach (express_order_methods_retry_test_run(array(array('fail', 0, 500), array('wait', 60000))) as $file => $answer) {
		pg_assert_same(array('78701'), $answer['asked'], $file);
	}
}

function test_express_order_methods_older_answer_is_not_drawn()
{
	$change = array(array('set', 'zip_code', '10001'), array('fire', 'zip_code', 'change'));

	foreach (express_order_methods_retry_test_run(array_merge($change, array(array('answer', 1, 'New'), array('answer', 0, 'Old')))) as $file => $answer) {
		pg_assert_same(array('New', 'New 2'), $answer['methods'], $file . ': the older answer lands last');
	}

	foreach (express_order_methods_retry_test_run(array_merge($change, array(array('answer', 1, 'New'), array('fail', 0, 0)))) as $file => $answer) {
		pg_assert_same(array('New', 'New 2'), $answer['methods'], $file . ': the older request fails last');
		pg_assert_same('', $answer['message'], $file);
	}

	foreach (express_order_methods_retry_test_run(array_merge($change, array(array('refuse', 1, 'Not there.'), array('answer', 0, 'Old')))) as $file => $answer) {
		pg_assert_same(array(), $answer['methods'], $file . ': the newer address is refused');
		pg_assert_same('Not there.', $answer['message'], $file);
	}
}

function test_express_order_methods_older_answer_is_dropped_while_it_fades()
{
	$steps = array(array('hold'), array('answer', 0, 'Old'), array('set', 'zip_code', '10001'), array('fire', 'zip_code', 'change'), array('release'));

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(array(), $answer['methods'], $file);
	}
}

function test_express_order_methods_of_an_address_taken_back_are_not_drawn()
{
	$steps = array(array('set', 'zip_code', ''), array('fire', 'zip_code', 'change'), array('answer', 0, 'Old'));

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(array(), $answer['methods'], $file . ': no address is on the page');
	}

	$steps = array_merge($steps, array(array('set', 'zip_code', '78701'), array('fire', 'zip_code', 'change'), array('answer', 1, 'Ground')));

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(array('Ground', 'Ground 2'), $answer['methods'], $file . ': the same address, typed again');
	}
}

function test_express_order_methods_a_chosen_one_that_goes_is_asked_for_again()
{
	$change = array(array('set', 'zip_code', '10001'), array('fire', 'zip_code', 'change'));
	$first = array(array('answer', 0, 'Ground'), array('pick', 2));
	$gone = array_merge($first, $change, array(array('answer', 1, 'Ground', array('chosen' => '', 'default' => '', 'state' => 'gone', 'notice' => 'Not for this date.'))));

	foreach (express_order_methods_retry_test_run(array_merge($first, array(array('fire', 'zip_code', 'blur')))) as $file => $answer) {
		pg_assert_same(array(2), $answer['ticked'], $file);
		pg_assert_same(9, $answer['cost'], $file);
		pg_assert_same(array('78701'), $answer['asked'], $file . ': a pick alone asks for nothing');
	}

	foreach (express_order_methods_retry_test_run($gone) as $file => $answer) {
		pg_assert_same(array(0, '2'), $answer['own'], $file . ': the visitor\'s own method is sent');
		pg_assert_same(array(), $answer['ticked'], $file . ': nothing is chosen for them');
		pg_assert_same(0, $answer['cost'], $file . ': no shipping in the totals');
		pg_assert_same('Not for this date.', $answer['message'], $file);
	}

	$back = array(array('set', 'zip_code', '78701'), array('fire', 'zip_code', 'change'), array('answer', 2, 'Ground', array('chosen' => '2', 'default' => '', 'state' => '', 'notice' => '')));

	foreach (express_order_methods_retry_test_run(array_merge($gone, $back)) as $file => $answer) {
		pg_assert_same('2', $answer['own'][2], $file . ': asked for with the first choice');
		pg_assert_same(array(2), $answer['ticked'], $file . ': and it is back');
		pg_assert_same(9, $answer['cost'], $file);
		pg_assert_same('', $answer['message'], $file);
	}
}

// A method the page ticked, not the visitor, leaves the totals with its list.
function test_express_order_methods_the_pages_own_tick_leaves_no_cost()
{
	$steps = array(array('answer', 0, 'Ground', array('chosen' => '1', 'default' => '1', 'state' => '', 'notice' => '')),
		array('set', 'zip_code', '10001'), array('fire', 'zip_code', 'change'), array('answer', 1, 'Ground'));

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(array(), $answer['ticked'], $file);
		pg_assert_same(0, $answer['cost'], $file);
		pg_assert_same(array(0, 0), $answer['own'], $file);
	}

	$steps[3] = array('refuse', 1, 'Not there.');

	foreach (express_order_methods_retry_test_run($steps) as $file => $answer) {
		pg_assert_same(0, $answer['cost'], $file . ': no method at all');
	}
}
