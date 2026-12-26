<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MCP server's skills (the Skills extension, io.modelcontextprotocol/
 * skills): written workflows an AI application loads when a task needs one,
 * each a SKILL.md served as a resource at skill://<name>/SKILL.md.
 *
 * A skill names the routes it works through. It is listed, looked up and
 * read only while every one of them is one of the caller's tools
 * (pg_mcp_routes()), as a resource is (resources.php): a skill never sends a
 * model to a tool the connection lacks. Not served on the compact address,
 * whose list hides the tools a skill names behind tools_find.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_MCP_ENTRY')) {
	exit;
}

// The extension's identifier in the capabilities.
function pg_mcp_skills_extension() {

	return 'io.modelcontextprotocol/skills';

}

// The skills, by name: the route ids each needs. The name is the folder of
// its SKILL.md under includes/mcp/skills/ and the file's own name field.
// A route listed here is one the skill cannot do its job without - the guide,
// its main reads and the write it exists for; a tool it only mentions in
// passing is not, and the text says what to do without it.
function pg_mcp_skill_kinds() {

	return array(
		'site-tour'          => array('needs' => array('guide.read', 'meta.read')),
		'pages'              => array('needs' => array('guide.read', 'pages.list', 'pages.get')),
		'products'           => array('needs' => array('guide.read', 'products.list', 'products.get')),
		'orders'             => array('needs' => array('guide.read', 'orders.list', 'orders.get')),
		'blog-post'          => array('needs' => array('guide.read', 'forms.list', 'forms.get', 'forms.fields', 'forms.submission_create')),
		'form-records'       => array('needs' => array('guide.read', 'forms.list', 'forms.submissions', 'forms.submission_get')),
		'workspace-channels' => array('needs' => array('guide.read', 'workspace.channels.list', 'workspace.channels.context', 'workspace.messages.list')),
		'workspace-tasks'    => array('needs' => array('guide.read', 'workspace.changes.propose', 'workspace.tasks.list')),
		'workspace-mail'     => array('needs' => array('guide.read', 'workspace.mail_conversations.list', 'workspace.mail_conversations.get', 'workspace.mail_drafts.create')),
		'my-day'             => array('needs' => array('guide.read', 'workspace.my_day.get'))
	);

}

// Whether this address serves skills: the full list only.
function pg_mcp_skills_served() {

	return !(function_exists('pg_mcp_is_compact') && pg_mcp_is_compact());

}

// The capability entry: an empty object, as no directory read is answered
// (each skill is one file, listed in full in its entry).
function pg_mcp_skills_capability() {

	return new stdClass();

}

function pg_mcp_skill_uri($name) {

	return 'skill://' . $name . '/SKILL.md';

}

// The skill a uri names, or null. Scheme and host (the skill's name) in any
// case, the path exactly as written.
function pg_mcp_skill_parse_uri($uri) {

	if (!is_string($uri) || ($uri === '') || (strlen($uri) > 512)) {

		return null;

	}

	$uri = pg_mcp_resource_normalise($uri);

	if (($uri === null) || (preg_match('#^skill://([a-z][a-z0-9\-]{0,63})/SKILL\.md\z#', $uri, $found) !== 1)) {

		return null;

	}

	$kinds = pg_mcp_skill_kinds();

	return isset($kinds[$found[1]]) ? $found[1] : null;

}

// A SKILL.md's text with LF line ends, or null when it cannot be read. The
// digest is taken of these bytes, so a checkout with CRLF line ends serves
// what its entry describes.
function pg_mcp_skill_text($name) {

	static $texts = array();

	if (!array_key_exists($name, $texts)) {

		$kinds = pg_mcp_skill_kinds();

		$text = isset($kinds[$name]) ? @file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/skills/' . $name . '/SKILL.md') : false;

		$texts[$name] = is_string($text) ? str_replace("\r\n", "\n", $text) : null;

	}

	return $texts[$name];

}

// The frontmatter of a SKILL.md: its "key: value" lines between the opening
// and closing ---, values as written, or null when the text does not open
// with one or it lacks name or description. The skills' frontmatter is
// plain lines, so no further YAML is read.
function pg_mcp_skill_frontmatter($text) {

	if (!is_string($text) || (preg_match('#\A---\n(.*?)\n---\n#s', $text, $found) !== 1)) {

		return null;

	}

	$fields = array();

	foreach (explode("\n", $found[1]) as $line) {

		if (preg_match('#^([A-Za-z][A-Za-z0-9_\-]*):[ ]*(.*)$#', $line, $pair) !== 1) {

			return null;

		}

		$fields[$pair[1]] = $pair[2];

	}

	if (!isset($fields['name'], $fields['description']) || ($fields['name'] === '') || ($fields['description'] === '')) {

		return null;

	}

	return $fields;

}

// A skill's entry in skills/list and skills/get, from its text: the uri, the
// frontmatter unchanged, and the manifest - the one file, with the SHA-256
// digest and size of the bytes a read serves. null when the text is missing
// or its name is not the skill's.
function pg_mcp_skill_entry($name, $text) {

	$frontmatter = pg_mcp_skill_frontmatter($text);

	if (($frontmatter === null) || ($frontmatter['name'] !== $name)) {

		return null;

	}

	return array(
		'uri'         => pg_mcp_skill_uri($name),
		'frontmatter' => $frontmatter,
		'resources'   => array(array(
			'uri'    => pg_mcp_skill_uri($name),
			'digest' => 'sha256:' . hash('sha256', $text),
			'size'   => strlen($text)
		))
	);

}

// Whether a skill is open to a caller whose tools are $routes
// (pg_mcp_routes(), by tool name): every route it needs is one of them.
function pg_mcp_skill_is_offered($name, $routes) {

	$kinds = pg_mcp_skill_kinds();

	if (!isset($kinds[$name])) {

		return false;

	}

	foreach ($kinds[$name]['needs'] as $route_id) {

		$tool = pg_mcp_tool_name($route_id);

		if (!isset($routes[$tool]['id']) || ($routes[$tool]['id'] !== $route_id)) {

			return false;

		}

	}

	return true;

}

// skills/list: the entries of the skills open to the caller.
function pg_mcp_skills_list($routes) {

	$list = array();

	foreach (array_keys(pg_mcp_skill_kinds()) as $name) {

		if (pg_mcp_skill_is_offered($name, $routes)) {

			$entry = pg_mcp_skill_entry($name, pg_mcp_skill_text($name));

			if ($entry !== null) {

				$list[] = $entry;

			}

		}

	}

	return $list;

}

// The fields the extension asks of every list, get and read result, in both
// protocol generations: it names them for its own methods, and an earlier
// client ignores what it does not know. The list follows the caller, so it is
// the caller's own to cache.
function pg_mcp_skills_result($result) {

	$result['resultType'] = 'complete';

	$result['ttlMs'] = 300000;

	$result['cacheScope'] = 'private';

	return $result;

}

// The answer to skills/list or skills/get for a caller whose tools are
// $routes, or null for any other method or on an address that serves no
// skills (the request is then a method not found). Nothing is paged, so a
// cursor is one never handed out. An unknown skill, or one the caller may not
// use, is invalid params, as the extension asks.
function pg_mcp_skills_answer($method, $params, $routes) {

	if (!pg_mcp_skills_served() || !in_array($method, array('skills/list', 'skills/get'), true)) {

		return null;

	}

	if ($method === 'skills/list') {

		if (isset($params['cursor']) && ($params['cursor'] !== '')) {

			return array('error' => array('code' => -32602, 'message' => 'Invalid params: unknown cursor.'));

		}

		return array('result' => pg_mcp_skills_result(array('skills' => pg_mcp_skills_list($routes))));

	}

	if (!isset($params['uri']) || !is_string($params['uri'])) {

		return array('error' => array('code' => -32602, 'message' => 'Invalid params: uri must be a string.'));

	}

	$name = pg_mcp_skill_parse_uri($params['uri']);

	$entry = (($name !== null) && pg_mcp_skill_is_offered($name, $routes)) ? pg_mcp_skill_entry($name, pg_mcp_skill_text($name)) : null;

	if ($entry === null) {

		return array('error' => array('code' => -32602, 'message' => 'Invalid params: unknown skill.', 'data' => array('uri' => mb_substr($params['uri'], 0, 512))));

	}

	return array('result' => pg_mcp_skills_result(array('skill' => $entry)));

}

// What resources/read answers for a skill:// uri the caller may read: the
// SKILL.md as Markdown, under the uri as sent. null for any other uri, a
// skill the caller may not use or an address that serves none, which
// resources/read then answers as a resource not found.
function pg_mcp_skill_resource_answer($params, $routes) {

	if (!pg_mcp_skills_served() || !isset($params['uri']) || !is_string($params['uri'])) {

		return null;

	}

	$name = pg_mcp_skill_parse_uri($params['uri']);

	if (($name === null) || !pg_mcp_skill_is_offered($name, $routes)) {

		return null;

	}

	$text = pg_mcp_skill_text($name);

	if (pg_mcp_skill_entry($name, $text) === null) {

		return null;

	}

	return array('result' => pg_mcp_skills_result(array('contents' => array(array(
		'uri'      => $params['uri'],
		'mimeType' => 'text/markdown',
		'text'     => $text
	)))));

}
