<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for filling a flow box's texts in one pass: a {{node.*}} value
 * (ws_step_fill_nodes()) or a scheduled placeholder's value
 * (ws_scheduled_fill()) is never read again as a placeholder, so a value a
 * form visitor typed or a webhook returned cannot pull in other data.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(__DIR__ . '/helpers/clock_turn.php');

// Both fillers in the order a box runs them.
function ws_flow_fill_test_both($text, $values, $context)
{
	return ws_scheduled_fill(ws_step_fill_nodes($text, $values), $context);
}

// A box's value holding placeholders stays as written.
function test_workspace_flow_fill_node_value_stays_literal()
{
	$values = array('form' => array('text' => 'Hi {{customer}} {{form_fields}} {{date}} {{node.form.secret}} {{count:tasks_open}}', 'secret' => 'hidden'));
	$filled = ws_flow_fill_test_both('Said: {{node.form.text}}', $values, array('row' => array('name' => 'Flow')));

	pg_assert_true(strpos($filled, 'hidden') === false, 'a node value does not pull in another node value');
	pg_assert_true(strpos($filled, pg_short_time_text(time(), 'date')) === false, 'a node value does not pull in the date');
	$j = "\u{2060}";
	pg_assert_same("Said: Hi {{$j}{{$j}customer}} {{$j}{{$j}form_fields}} {{$j}{{$j}date}} {{$j}{{$j}node.form.secret}} {{$j}{{$j}count:tasks_open}}", $filled, 'each brace of a value is followed by a word joiner');

	// A brace at either end of a value cannot meet one of the text.
	$values = array('a' => array('text' => '{', 'end' => 'x{'));
	pg_assert_same(0, preg_match('/\{\{date\}\}/', ws_step_fill_nodes('{{node.a.end}}{date}}', $values)), 'a trailing brace');
	pg_assert_same(0, preg_match('/\{\{date\}\}/', ws_step_fill_nodes('{{{node.a.text}}date}}', $values)), 'a lone brace');
}

// A scheduled placeholder's value holding placeholders stays as written.
function test_workspace_flow_fill_scheduled_value_stays_literal()
{
	$context = array('row' => array('name' => '{{date}}'), 'result' => '{{count:tasks_open}} {{node.x.y}}', 'source' => '{{run}}');

	pg_assert_same('{{date}} / {{count:tasks_open}} {{node.x.y}} / {{run}}', ws_scheduled_fill('{{name}} / {{result}} / {{source}}', $context));
	pg_assert_same('{{count:tasks_open}} {{node.x.y}}', ws_flow_fill_test_both('{{result}}', array('x' => array('y' => 'leak')), $context));
}

// Values without braces fill as before.
function test_workspace_flow_fill_normal_values_unchanged()
{
	$values = array('say' => array('text' => 'written in #sales', 'message_id' => '42'));
	$context = array('row' => array('name' => 'Daily', 'run_count' => 4), 'result' => 'ok');

	list($day, $filled) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($values, $context) {
		return array(pg_short_time_text(time(), 'date'), ws_flow_fill_test_both('{{node.say.text}} ({{node.say.message_id}}) {{name}} {{run}} {{result}} {{date}} {{count:tasks_open}}', $values, $context));
	});
	pg_assert_same('written in #sales (42) Daily 5 ok ' . $day . ' ', $filled);
	pg_assert_same('a } b { c', ws_step_fill_nodes('{{node.say.x}}a } b { c', $values));
}

// One value with markup, an ampersand, quotes, a line break and a control
// character, as a form visitor or a webhook may give it.
function ws_flow_fill_test_value()
{
	return array('form' => array('text' => "a<b & \"c\" 'd'\nnext\x07end <@user:5> <#order:7> <!channel> @everyone"));
}

// A message (post, task, report, check-in, approval): the value's tags are
// text, not a mention or a record tag; the renderer escapes the HTML.
function test_workspace_flow_fill_message_value_tags_are_text()
{
	$j = "\u{2060}";
	$values = ws_flow_fill_test_value();
	$action = ws_step_fill_action('post', array('type' => 'post', 'channel_id' => 4, 'body' => '<@user:2> said: {{node.form.text}}'), $values);

	// The value's typed @names stay text too: only the builder's words mention.
	pg_assert_same("<@user:2> said: a<{$j}b & \"c\" 'd'\nnext\x07end <{$j}@{$j}user:5> <{$j}#order:7> <{$j}!channel> @{$j}everyone", $action['body']);
	pg_assert_same(array(array('sigil' => '@', 'type' => 'user', 'id' => 2)), ws_tokens($action['body']), 'only the tag the builder wrote');

	$action = ws_step_fill_action('task_open', array('type' => 'task', 'title' => 'T {{node.form.text}}', 'description' => '{{node.form.text}}'), $values);

	pg_assert_same("T a<{$j}b & \"c\" 'd' next end <{$j}@{$j}user:5> <{$j}#order:7> <{$j}!channel> @{$j}everyone", $action['title'], 'a title on one line');
	pg_assert_same(array(), ws_tokens($action['description']));

	foreach (array('report' => array('title'), 'checkin' => array('question'), 'approval' => array('title', 'text')) as $kind => $keys) {
		$action = array('type' => $kind);

		foreach ($keys as $key) {
			$action[$key] = '{{node.form.text}}';
		}

		$action = ws_step_fill_action($kind, $action, $values);

		foreach ($keys as $key) {
			pg_assert_same(array(), ws_tokens($action[$key]), $kind . ' ' . $key);
		}
	}
}

// An e-mail: the subject on one line, the plain text body as given, no
// escaping in the fill (the task e-mail escapes its HTML where it writes it).
function test_workspace_flow_fill_email_value_is_plain_text()
{
	$values = ws_flow_fill_test_value();
	$action = ws_step_fill_action('email', array('type' => 'email', 'to' => array('{{node.form.text}}'), 'subject' => 'Re: {{node.form.text}}', 'body' => '{{node.form.text}}'), $values);

	pg_assert_same(array('{{node.form.text}}'), $action['to'], 'an address is never filled');
	pg_assert_same("Re: a<b & \"c\" 'd' next end <@user:5> <#order:7> <!channel> @everyone", $action['subject']);
	pg_assert_same($values['form']['text'], $action['body']);

	$action = ws_step_fill_action('task_digest', array('type' => 'task_digest', 'subject' => '{{node.form.text}}', 'intro' => '{{node.form.text}}'), $values);

	pg_assert_same($values['form']['text'], $action['intro']);
	pg_assert_same(0, strpos(nl2br(h($action['intro']), false), 'a&lt;b &amp; &quot;c&quot; &#039;d&#039;<br>'), 'escaped once, where the HTML is written');
}

// A notice: one line, as the inbox shows it as text.
function test_workspace_flow_fill_notify_value_is_one_line()
{
	$action = ws_step_fill_action('notify', array('type' => 'notify', 'text' => '{{node.form.text}}'), ws_flow_fill_test_value());

	pg_assert_same("a<b & \"c\" 'd' next end <@user:5> <#order:7> <!channel> @everyone", $action['text']);
}

// A webhook's body as ws_scheduled_webhook() encodes it, read back.
function ws_flow_fill_test_body($action)
{
	$key = (($action['format'] ?? '') === 'discord') ? 'content' : 'text';

	return json_decode((string) json_encode(array($key => $action['text']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
}

// A webhook: a JSON string in the generic body; a chat service's mention
// and link markup stays text.
function test_workspace_flow_fill_webhook_value_by_format()
{
	$j = "\u{2060}";
	$values = ws_flow_fill_test_value();

	$action = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'generic', 'url' => 'https://example.com/{{node.form.text}}', 'text' => 'Got: {{node.form.text}}'), $values);
	$body = ws_flow_fill_test_body($action);

	pg_assert_same('https://example.com/', $action['url'], 'a text is never filled into the address');
	pg_assert_same('Got: ' . $values['form']['text'], $body['text'], 'the value as one JSON string');

	$action = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'text', 'text' => '<!here> {{node.form.text}}'), $values);
	$body = ws_flow_fill_test_body($action);

	pg_assert_same("<!here> a<{$j}b & \"c\" 'd'\nnext\x07end <{$j}@user:5> <{$j}#order:7> <{$j}!channel> @everyone", $body['text']);

	$action = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'discord', 'text' => '@here {{node.form.text}}'), $values);
	$body = ws_flow_fill_test_body($action);

	pg_assert_same("@here a<{$j}b & \"c\" 'd'\nnext\x07end <{$j}@user:5> <{$j}#order:7> <{$j}!channel> @{$j}everyone", $body['content']);
}

// The delay box's waited_until reaches a message, a chat post and an e-mail
// in the site's date and time, a webhook's body as the machine value.
function test_workspace_flow_fill_waited_until_local()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	pg_assert_same('30.10.2026 03:50', ws_step_local_time('2026-10-30T00:50:44Z', 'day_month', 'twenty_four_hours'));
	pg_assert_same('10/30/2026 3:50 AM', ws_step_local_time('2026-10-30T00:50:44Z', 'month_day', 'twelve_hours'));
	pg_assert_same('soon', ws_step_local_time('soon', 'day_month', ''), 'anything else stays');

	$values = array('delay_1' => array('waited_until' => '2026-10-30T00:50:44Z', 'text' => 'Waited'));
	$local = ws_step_local_time('2026-10-30T00:50:44Z', defined('DATE_FORMAT') ? DATE_FORMAT : '', defined('TIME_FORMAT') ? TIME_FORMAT : '');

	$post = ws_step_fill_action('post', array('type' => 'post', 'body' => 'Until {{node.delay_1.waited_until}}'), $values);
	$email = ws_step_fill_action('email', array('type' => 'email', 'subject' => '{{node.delay_1.waited_until}}', 'body' => '{{node.delay_1.waited_until}}'), $values);
	$chat = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'text', 'text' => '{{node.delay_1.waited_until}}'), $values);
	$hook = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'generic', 'text' => '{{node.delay_1.waited_until}}'), $values);
	$row = ws_step_fill_action('row_add', array('type' => 'row_add', 'cells' => '{{node.delay_1.waited_until}}'), $values);

	date_default_timezone_set($zone);

	pg_assert_same('Until ' . $local, $post['body']);
	pg_assert_same($local, $email['subject']);
	pg_assert_same($local, $email['body']);
	pg_assert_same($local, $chat['text']);
	pg_assert_same('2026-10-30T00:50:44Z', $hook['text'], 'a webhook body keeps the machine value');
	pg_assert_same('2026-10-30T00:50:44Z', $row['cells'], 'a table cell keeps the machine value');
	pg_assert_same('2026-10-30T00:50:44Z', $values['delay_1']['waited_until'], 'the run values themselves are unchanged');
}

// A moment of what started the run (an event's start_at) is read by people in
// the site's date and time too; a field that is not named for a moment is not
// touched, and a machine keeps the ISO value.
function test_workspace_flow_fill_trigger_moments_local()
{
	$iso = '2026-10-30T00:50:44Z';
	$values = array(WS_STEP_TRIGGER => array('start_at' => $iso, 'note' => $iso, 'expires_at' => null));
	$local = ws_step_local_time($iso, defined('DATE_FORMAT') ? DATE_FORMAT : '', defined('TIME_FORMAT') ? TIME_FORMAT : '');
	$email = ws_step_fill_action('email', array('type' => 'email', 'subject' => 'x', 'body' => '{{trigger.start_at}} / {{trigger.note}}'), $values);
	$post = ws_step_fill_action('post', array('type' => 'post', 'body' => '{{trigger.start_at}}'), $values);
	$hook = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'generic', 'text' => '{{trigger.start_at}}'), $values);

	pg_assert_same($local . ' / ' . $iso, $email['body']);
	pg_assert_same($local, $post['body']);
	pg_assert_same($iso, $hook['text'], 'a webhook body keeps the machine value');
}

// A value's fallback stands in when its box gave nothing (skipped, not run)
// and never when it ran; it is made safe as the value would be.
function test_workspace_flow_fill_empty_fallback()
{
	$token = ws_step_value_token('post_1', 'message_id', 'none yet');

	pg_assert_same('{{node.post_1.message_id|none yet}}', $token);
	pg_assert_same('Id: none yet', ws_step_fill_nodes('Id: ' . $token, array()), 'the box was skipped');
	pg_assert_same('Id: none yet', ws_step_fill_nodes('Id: ' . $token, array('post_1' => array('message_id' => ''))), 'the box gave an empty value');
	pg_assert_same('Id: 42', ws_step_fill_nodes('Id: ' . $token, array('post_1' => array('message_id' => '42'))), 'the box ran');
	pg_assert_same('Id: ', ws_step_fill_nodes('Id: {{node.post_1.message_id}}', array()), 'no fallback stays empty');

	// "}}", "|", "\" and "{" are escaped in the token and come back as written.
	$odd = ws_step_value_token('post_1', 'text', 'a}} | b \\ {c');

	pg_assert_same('{{node.post_1.text|a\\}\\} \\| b \\\\ \\{c}}', $odd);
	pg_assert_same('a}} | b \\ {c', (preg_match(WS_STEP_VALUE_PATTERN, $odd, $match) ? ws_step_value_fallback($match) : ''));
	pg_assert_same('[' . ws_step_fill_value('a}} | b \\ {c', 'text') . ']', ws_step_fill_nodes('[' . $odd . ']', array()), 'filled as a value is');
	pg_assert_same(array(), ws_step_fill_missing('x ' . $odd, array()), 'a value with a fallback is not missing');
	pg_assert_same(array('{{node.post_1.text}}'), ws_step_fill_missing('{{node.post_1.text}}', array()));

	// Escaped like a value: tags in a message are text, placeholders stay literal.
	$message = ws_step_fill_nodes(ws_step_value_token('a', 'text', '<@user:5> {{date}}'), array(), 'message');

	pg_assert_true(strpos($message, '<@user:5>') === false, 'a tag in a fallback is no mention: ' . $message);
	pg_assert_true(strpos(ws_flow_fill_test_both(ws_step_value_token('a', 'text', '{{date}}'), array(), array()), pg_short_time_text(time(), 'date')) === false, 'a fallback does not pull in the date');

	// One line, cut to its length; an empty one is none.
	pg_assert_same('{{trigger.count|a b}}', ws_step_value_token('', 'count', "a\nb"));
	pg_assert_same('{{node.a.b}}', ws_step_value_token('a', 'b', '  '));
	pg_assert_same(WS_STEP_FALLBACK_LENGTH, mb_strlen(ws_step_fill_nodes(ws_step_value_token('a', 'b', str_repeat('ş', 150)), array())));
}

// A derived value box's input takes the fallback as it is.
function test_workspace_flow_fill_derived_input_fallback()
{
	pg_assert_same('n/a!', ws_flow_derived_fill(ws_step_value_token('a', 'b', 'n/a') . '!', array()));
	pg_assert_same('7!', ws_flow_derived_fill(ws_step_value_token('a', 'b', 'n/a') . '!', array('a' => array('b' => '7'))));
}
