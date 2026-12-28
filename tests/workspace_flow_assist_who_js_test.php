<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Who should do it" in the settings of the flow box "Complete
 * with an assistant" (assistFields() of assets/js/workspace_flow.js): the
 * field holds the assistant's name alone, what the assistant tells of
 * itself stands in lines under it.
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

// Runs assistFields() in node over a small stand-in of the page and gives
// the first field it draws: [tag, class, text, id, described by] of each
// part. Null where there is no node.
function workspace_flow_assist_who_js_test_field($who)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$start = strpos($source, "\n    function assistFields(");
	$end = strpos($source, "\n    }\n", (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), 'assistFields() is found');

	$script = <<<'JS'
function Node(tag, cls, text) {
    this.tag = tag; this.className = cls || ''; this.text = text || ''; this.kids = []; this.attrs = {}; this.id = '';
}
Node.prototype = {
    appendChild: function (kid) {
        if (kid.parentNode) { kid.parentNode.kids.splice(kid.parentNode.kids.indexOf(kid), 1); }
        kid.parentNode = this; this.kids.push(kid); return kid;
    },
    replaceChild: function (fresh, old) {
        this.kids[this.kids.indexOf(old)] = fresh; fresh.parentNode = this; old.parentNode = null;
    },
    setAttribute: function (name, value) { this.attrs[name] = value; },
    getAttribute: function (name) { return this.attrs[name] || null; },
    addEventListener: function () {},
    querySelector: function () { return null; }
};
function el(tag, cls, text) { return new Node(tag, cls, text); }
function t(key) { return key; }
var state = { edit: true };
var K = { select: function () { return el('select', 'pg-input pg-input-sm'); } };
var who = WHO;
function assistLists() { return { assistants: [who] }; }
function assistOf() { return who; }
function field(label, control) {
    var wrap = el('div', 'mb-5');
    control.id = 'f1';
    wrap.appendChild(el('label', 'pg-field-label', label));
    wrap.appendChild(control);
    return wrap;
}
function valueField() { return el('div'); }
function nothing() {}
var assistSecond = nothing, assistKindField = nothing, assistReady = nothing, assistMemoryField = nothing,
    assistOutside = nothing, assistChecksNote = nothing, refreshNode = nothing, drawSettings = nothing;
FUNCTION
var box = el('div');
assistFields(box, { id: 'n1', config: { assistant: who.key, mode: 'one' } });
process.stdout.write(JSON.stringify(box.kids[0].kids.map(function (kid) {
    return [kid.tag, kid.className, kid.text, kid.id, kid.attrs['aria-describedby'] || ''];
})));
JS;
	$script = str_replace(array('WHO', 'FUNCTION'), array(json_encode($who), substr($source, $start, $end - $start + 6)), $script);
	$file = tempnam(sys_get_temp_dir(), 'pgwho') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	@unlink(substr($file, 0, -3));

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The day's count is a line under the field: beside the select, which alone
// gives way, a long count left the assistant's name a few pixels.
function test_workspace_flow_assist_who_js_count_under_the_field()
{
	$parts = workspace_flow_assist_who_js_test_field(array('key' => 'ai', 'name' => 'Pinegrap AI', 'meta' => '2,804,924 / 100,000,000 tokens today'));

	if ($parts === null) {
		return;
	}

	pg_assert_same(array(
		array('label', 'pg-field-label', 'fl_assist_who', '', ''),
		array('select', 'pg-input pg-input-sm', '', 'f1', 'f1-meta'),
		array('div', 'pg-field-help', '2,804,924 / 100,000,000 tokens today', 'f1-meta', ''),
	), $parts);
}

// An agent that sleeps: its tier and state first, then why.
function test_workspace_flow_assist_who_js_state_before_its_reason()
{
	$parts = workspace_flow_assist_who_js_test_field(array('key' => 'agent:4', 'name' => '@seo', 'meta' => 'tier 1 · asleep', 'why' => 'It waits.'));

	if ($parts === null) {
		return;
	}

	pg_assert_same(array('tier 1 · asleep', 'It waits.'), array_column(array_slice($parts, 2), 2));
	pg_assert_same(array('f1-meta f1-why'), array_values(array_filter(array_column($parts, 4))));
}

// One that tells nothing of itself has no line and names none.
function test_workspace_flow_assist_who_js_no_line_without_a_count()
{
	$parts = workspace_flow_assist_who_js_test_field(array('key' => 'model:3', 'name' => 'Studio GPT', 'meta' => ''));

	if ($parts === null) {
		return;
	}

	pg_assert_same(2, count($parts));
	pg_assert_same('', $parts[1][4]);
}
