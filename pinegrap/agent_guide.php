<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The guide for AI agents (includes/fn/agent_guide.php) through the panel's
// own session, for an agent that drives a browser rather than the API or MCP.
// It answers Markdown: the topic list, or a topic with ?topic= (and one of its
// sections with &section=). Without a session it answers as any panel page:
// validate_user() sends the browser to the sign-in page.
//
// llms.txt in the software folder is routed here by router.php with
// PG_AGENT_GUIDE_LIST defined, and always answers the topic list.
//
// The topics listed are the ones a connection owned by the signed-in user
// could reach (pg_agent_guide_panel_listed()).
// The panel topic reads the same user's screens.

include(dirname(__FILE__) . '/init.php');

$user = validate_user();

require_once(dirname(__FILE__) . '/includes/fn/agent_guide.php');

$agent_guide_refuse = function ($status, $message) {
	http_response_code($status);
	header('Content-Type: text/plain; charset=utf-8');
	header('Cache-Control: private, no-store');
	print $message . "\n";
	exit();
};

$agent_guide_param = function ($name) {
	return (isset($_GET[$name]) && is_string($_GET[$name])) ? trim($_GET[$name]) : '';
};

$agent_guide_topic = defined('PG_AGENT_GUIDE_LIST') ? '' : $agent_guide_param('topic');
$agent_guide_section = defined('PG_AGENT_GUIDE_LIST') ? '' : $agent_guide_param('section');

$agent_guide_registry = pg_agent_guide_registry();
$agent_guide_listed = pg_agent_guide_panel_listed($user);
$agent_guide_modules = pg_agent_guide_modules_on();

// What this reader can ask for instead, after a refusal's own sentence.
$agent_guide_choices = function () use ($agent_guide_registry, $agent_guide_listed, $agent_guide_modules, $agent_guide_topic, $agent_guide_section) {
	return ' ' . pg_agent_guide_choices_text(pg_agent_guide_choices($agent_guide_registry, $agent_guide_listed, $agent_guide_modules, $agent_guide_topic, $agent_guide_section));
};

if ((($agent_guide_topic !== '') && !pg_agent_guide_id_valid($agent_guide_topic))
	|| (($agent_guide_section !== '') && !preg_match('/^[a-z_]{1,64}$/', $agent_guide_section))
) {
	$agent_guide_refuse(400, lang('The topic or section name is not valid.') . $agent_guide_choices());
}

if (($agent_guide_section !== '') && ($agent_guide_topic === '')) {
	$agent_guide_refuse(400, lang('A section is read within a topic: send topic as well.'));
}

$agent_guide_answer = pg_agent_guide_answer(
	$agent_guide_registry,
	$agent_guide_listed,
	$agent_guide_modules,
	$agent_guide_topic,
	$agent_guide_section
);

if ($agent_guide_answer['status'] === 404) {
	$agent_guide_refuse(404, lang(array(
		'string' => '{var:1} not found.',
		'vars'   => ($agent_guide_answer['what'] === 'section') ? lang('Guide section') : lang('Guide topic')
	)) . $agent_guide_choices());
}

$agent_guide_text = $agent_guide_answer['body']['text'];

// The list names topic ids; say where a browser reads one.
if ($agent_guide_topic === '') {
	$agent_guide_text .= "\nRead a topic at " . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . "/agent_guide.php?topic=<id>\n";
}

// The text differs per user, so no shared cache may keep it; the digest lets
// a reader that kept it ask whether it changed.
header('Content-Type: text/markdown; charset=utf-8');
header('Cache-Control: private, no-cache');
header('ETag: "' . $agent_guide_answer['body']['digest'] . '"');
header('X-Robots-Tag: noindex');

$agent_guide_match = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) : '';

if ($agent_guide_match === '"' . $agent_guide_answer['body']['digest'] . '"') {
	http_response_code(304);
	exit();
}

print $agent_guide_text;
