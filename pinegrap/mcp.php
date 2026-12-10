<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The MCP server (includes/mcp/). An AI application - Claude, ChatGPT, an
// editor's assistant - is given this address, signs a person in through the
// site's OAuth server (oauth.php) and then works with the site through tools
// that are the external API's own endpoints, reads context as resources
// answered by their GET routes, and offers ready-made prompts built on them:
//
//   POST mcp.php   {"jsonrpc":"2.0","id":1,"method":"tools/list"}
//
// The site gives it out at its own address, site.com/mcp.php, which the
// router hands over to this file; it answers at its own place in the software
// directory too. One address and no path after it, so the site's usual
// rewrite rule is all it needs.

define('PG_MCP_ENTRY', true);

// The external API's code runs every tool, with its credentials, scopes, rate
// limit and request log.
define('PG_API_ENTRY', true);

// The resource OAuth tokens must have been issued for (RFC 8707): a token for
// integration.php is refused here, and one for here is refused there.
define('PG_OAUTH_RESOURCE', 'mcp');

$GLOBALS['pg_api_started_at'] = microtime(true);

// No session, for the reason integration.php gives: credentials travel with
// every request, and a panel cookie in the same browser must never decide what
// a call may do.
define('PG_NO_SESSION', true);

$_SESSION = array();

// Whatever the shared code prints on the way through would break the JSON.
ob_start();

include('init.php');

require_once(dirname(__FILE__) . '/includes/api/bootstrap.php');
require_once(dirname(__FILE__) . '/includes/mcp/protocol.php');
require_once(dirname(__FILE__) . '/includes/mcp/tools.php');
require_once(dirname(__FILE__) . '/includes/mcp/resources.php');
require_once(dirname(__FILE__) . '/includes/mcp/prompts.php');
require_once(dirname(__FILE__) . '/includes/mcp/skills.php');

// A fault that escapes a handler answers the API's 500 envelope with its
// request id rather than the site's HTML error text (includes/api/fault.php).
api_fault_guard('pg_mcp_run');
