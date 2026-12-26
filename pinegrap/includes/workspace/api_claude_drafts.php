<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - GET /workspace/claude/requests/{id}/drafts: Claude's half of
 * the word "drafts" on Pinegrap AI's read_posts, read_site and read_module
 * (ai_draft_reads.php), read as the person who asked and only in their own
 * talk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The route row (ws_claude_api_routes()).
 *
 * @return array[]
 */
function ws_claude_drafts_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.claude.requests.drafts',
            'method'      => 'GET',
            'path'        => '/workspace/claude/requests/{id}/drafts',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_claude_drafts',
            'mcp'         => false,
            'returns'     => 'WorkspaceClaudeDrafts',
            'summary'     => 'The drafts the person who asked may open',
            'description' => 'For the application chosen for Claude only, on an open request asked in a person\'s own talk with Claude: what is drafted, scheduled or waiting for approval, read as that person and inside the application\'s permissions. posts are the posts of one home that are not on the site (of_id: the home; without it, homes lists them), form_submissions a form\'s submissions saved for later (of_id: the form), invoices the draft invoices, content_changes the page changes that wait for approval, for their editor and for who decides them (of_id: a page, or all). Each row has a mark: Draft, Scheduled or Waiting for approval; never tell one as live. An empty drafts means none the person may open. 404 for a request not asked in its asker\'s own talk; 409 once the request is closed.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'kind', 'in' => 'query', 'type' => 'enum', 'values' => array('posts', 'form_submissions', 'invoices', 'content_changes'), 'required' => true),
                array('name' => 'of_id', 'in' => 'query', 'type' => 'int', 'description' => 'The home, form or page the drafts are of.'),
            ),
        ),
    );
}

/**
 * GET /workspace/claude/requests/{id}/drafts.
 */
function ws_api_claude_drafts($params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');

    $viewer = ws_api_claude_guard('workspace.claude.requests.drafts');
    $row = ws_api_claude_request_for_caller($viewer, $params['id']);
    list($channel, $refused) = ws_ai_card_talk_of($row);

    if (in_array($refused, array('not_talk', 'not_asker', 'not_remembered'), true) || !ws_ai_draft_reads_window($row)) {
        api_fail_not_found(lang('Request'));
    }

    $asker = ws_api_reader(ws_ai_viewer((int) $row['requested_by']));

    if (($refused === 'closed') || !ws_talk_asker_reads($asker, $channel)) {
        api_fail(409, 'closed', lang('The request can no longer read the talk it was asked in.'));
    }

    $kind = (string) $params['kind'];
    $of = (int) ($params['of_id'] ?? 0);
    $read = ($kind === 'content_changes')
        ? array('drafts' => ws_ai_draft_reads_fit(ws_ai_draft_reads_changes($asker, $of)))
        : ws_api_claude_drafts_read($asker, $kind, $of);

    api_ok(array('request_id' => (int) $row['id'], 'kind' => $kind) + $read + array('homes' => array(), 'note' => empty($read['drafts']) ? WS_AI_DRAFT_READS_NONE : ''));
}

/**
 * The drafts of a kind one of the Site API's routes reads, through this
 * application with the asker as its owner: its permissions and theirs.
 *
 * @param array  $asker
 * @param string $kind posts, form_submissions or invoices
 * @param int    $of
 * @return array drafts, homes for posts without of_id
 */
function ws_api_claude_drafts_read($asker, $kind, $of)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    $owner = api_load_owner((int) $asker['id']);
    $scopes = ($owner === null) ? array() : api_effective_scopes((array) api_current_scopes(), $owner);
    $caller = array('owner' => $owner, 'scopes' => $scopes, 'app' => api_current_app());
    $holds = function ($scope) use ($owner, $scopes) {
        return ($owner !== null) && api_has_scope($scopes, $scope);
    };

    if ($kind === 'posts') {
        $homes = $holds('forms:read') ? ws_ai_posts_homes($caller) : array();
        $homes += $holds('pages:read') ? ws_ai_post_pages_homes($asker, max(0, WS_AI_POSTS_HOMES_MAX - count($homes))) : array();

        if ($of === 0) {
            return array('drafts' => array(), 'homes' => array_map(function ($home) {
                return array('home' => (int) $home['home'], 'name' => (string) $home['name'], 'kind' => (string) $home['kind']);
            }, array_values($homes)));
        }

        return array('drafts' => isset($homes[$of]) ? ws_ai_draft_reads_fit(ws_ai_draft_reads_posts($asker, $caller, $homes[$of], WS_AI_DRAFT_READS_MAX)) : array());
    }

    list($route, $scope, $path) = ($kind === 'invoices')
        ? array('erp.invoices.list', 'erp:read', array())
        : array('forms.submissions', 'forms:read', array('id' => $of));

    if (!$holds($scope)) {
        return array('drafts' => array());
    }

    return ws_ai_draft_reads_extra($kind, array('of_id' => $of), $asker, function ($query) use ($route, $path, $caller) {
        return ws_ai_posts_route_run($route, $path, $query, $caller);
    }, array());
}

// What ws_api_claude_drafts() returns.
function ws_api_claude_drafts_schema()
{
    return array(
        'request_id'  => 'integer',
        'kind'        => 'string',
        'drafts'      => 'object[]',
        'drafts_more' => 'string',
        'homes'       => array(array('home' => 'integer', 'name' => 'string', 'kind' => 'string')),
        'note'        => 'string',
    );
}
