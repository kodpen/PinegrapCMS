<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI's own tools in the external API and MCP: one
 * search over records of every kind (search_records), a screen found by
 * words (find_screen), where the site keeps its posts (find_post_homes) and
 * a drafted post (draft_post). Each route runs the function the tool runs,
 * for the owner of the application and with the application's permissions in
 * place of Pinegrap AI's (ws_ai_tool_caller()).
 *
 * Here too: which messages an application may change, delete or pin, those
 * it wrote itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Records one search answers at most, whatever the kind (WS_AI_CONTENT_MAX). */
if (!defined('WS_API_RECORDS_MAX')) {
    define('WS_API_RECORDS_MAX', 25);
}

/**
 * The routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_assistant_tool_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.records.search',
            'method'      => 'GET',
            'path'        => '/workspace/records',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_records_search',
            'returns'     => array('list' => 'WorkspaceRecordHit'),
            'summary'     => 'Search records of every kind at once',
            'description' => 'Finds the site\'s records by a word, a name or a number: orders, products, customers (contact), tasks, pages, files, bookings, notes, table rows, comments and more. Only kinds whose own read permission the caller holds are looked in. type names one kind; all, the default, looks in the main ones and needs two characters. With a type and no q: tasks, orders, products, contacts, events and plan items by the filters, other kinds the newest. details holds what the record says now. has_more true: there may be more, narrow it.',
            'details'     => 'page.has_more true: the search stopped at its most and there may be more; it has no next page, so narrow it by type, words or filters. Kinds beside those the search box finds (GET /workspace/search): note, table_row, comment, campaign, return, subscription, menu_item, short_link, folder, calendar, contact_group, gift_card, commission, product_attribute, the store\'s settings, ads and regions; user finds people of the team. A kind the caller may not read answers 403 insufficient_scope, an unknown one 422 with the kinds it may read. The words are tried as sent, then one by one and by their stems. A field of details that names a record of another kind is left out without the permission that reads that kind. What stands in a channel closed to the assistants is left out.',
            'params'      => array(
                array('name' => 'q', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'description' => 'A word, a name or a number.'),
                array('name' => 'type', 'in' => 'query', 'type' => 'string', 'max_length' => 40, 'default' => 'all', 'description' => 'One kind (order, product, contact, task, page, note…) or all.'),
                array('name' => 'assignee', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'description' => 'Tasks: me, a user id or a name.'),
                array('name' => 'status', 'in' => 'query', 'type' => 'string', 'max_length' => 20, 'description' => 'Tasks: open or a task status. Orders: an order status.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'string', 'max_length' => 10, 'description' => 'YYYY-MM-DD: due, held or placed on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'string', 'max_length' => 10, 'description' => 'YYYY-MM-DD: on or before this day.'),
                array('name' => 'min_total', 'in' => 'query', 'type' => 'decimal', 'description' => 'Orders: a total of at least this, in the shop\'s currency (150.50).'),
                array('name' => 'max_total', 'in' => 'query', 'type' => 'decimal', 'description' => 'Orders: a total of at most this.'),
                array('name' => 'stock_below', 'in' => 'query', 'type' => 'int', 'description' => 'Products whose counted stock is below this.'),
                array('name' => 'enabled', 'in' => 'query', 'type' => 'bool', 'description' => 'Products: on sale or not.'),
                array('name' => 'sort', 'in' => 'query', 'type' => 'string', 'max_length' => 20, 'description' => 'Orders: newest, oldest, total_desc, total_asc. Products: name, stock_asc, stock_desc, price_asc, price_desc. Contacts: spent_desc, orders_desc.'),
            ),
        ),

        array(
            'id'          => 'workspace.screens.find',
            'method'      => 'GET',
            'path'        => '/workspace/screens',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_screens_find',
            'returns'     => array('list' => array('label' => 'string', 'address' => 'string')),
            'summary'     => 'Find a panel screen by words',
            'description' => 'Finds a screen of the panel or the Workspace by its name or what it is for, in any language (orders, notes, page speed), and gives its address, to name it as a link in an answer. Only screens the owner of the application may open are found: name none that is not here. At most 8, the best match first; has_more true when others match.',
            'params'      => array(
                array('name' => 'q', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'required' => true, 'description' => 'The screen\'s name or what it is for.'),
            ),
        ),

        array(
            'id'          => 'workspace.post_homes.list',
            'method'      => 'GET',
            'path'        => '/workspace/post-homes',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_post_homes_list',
            'returns'     => array('list' => 'WorkspacePostHome'),
            'summary'     => 'Find where the site keeps its posts',
            'description' => 'The places a new post can be written in: the blog, a collection whose records a page shows, a form with a record page, or a folder of article pages made with one design (kind page). Each with its fields, how many live posts it holds and whether it has a status and a date. Forms need forms:read, article pages pages:read; what neither opens is not named. At most 12, has_more true when there are others. With more than one home, ask the person which one before you write. None: the site keeps no posts; say so and make none.',
            'details'     => 'Read earlier posts of a form\'s home with GET /forms/{id}/submissions and write the new one in their shape.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.post_drafts.create',
            'method'      => 'POST',
            'path'        => '/workspace/post-drafts',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_post_drafts_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => 'WorkspacePostDraft',
            'summary'     => 'Write a new post as a draft',
            'description' => 'Writes a new post in one home of GET /workspace/post-homes as a draft: saved for later, never live; the person publishes it on its own screen (url). A form\'s home needs forms:write, a home of article pages pages:write. Rich text keeps only clean HTML (no class, no h1, pictures only from this site); removed lists what was taken out: tell the person. similar_content names an article the site already has on the subject: always name it to the person.',
            'details'     => 'A Status field is set to its draft choice whatever is sent. A home of kind page takes title, body (HTML) and description and makes a draft page, a copy of the folder\'s newest article: its other texts (a date, an author, a lead) are still that article\'s. A file field takes the id of a file on the site. 404 for a home the caller may not write in, 422 for values the home does not take. A dry run makes every check and writes nothing.',
            'params'      => array(
                array('name' => 'home', 'in' => 'body', 'type' => 'int', 'required' => true, 'description' => 'home of GET /workspace/post-homes, as given: one of article pages is below 0.'),
                array('name' => 'values', 'in' => 'body', 'type' => 'object', 'required' => true, 'description' => 'Field name => value, by the names of the home\'s fields: text, HTML for a rich text field, a list for a multiple choice.'),
            ),
        ),
    );
}

// What GET /workspace/records lists.
function ws_api_record_hit_schema()
{
    return array(
        'type'    => 'string',
        'id'      => 'integer',
        'tag'     => 'string?',
        'name'    => 'string',
        'about'   => 'string',
        'details' => 'object',
    );
}

// What GET /workspace/post-homes lists.
function ws_api_post_home_schema()
{
    return array(
        'home'       => 'integer',
        'name'       => 'string',
        'kind'       => 'string',
        'page'       => 'string',
        'posts'      => 'integer',
        'has_status' => 'boolean',
        'has_date'   => 'boolean',
        'fields'     => 'object[]',
    );
}

// What POST /workspace/post-drafts returns.
function ws_api_post_draft_schema()
{
    return array(
        'id'      => 'integer',
        'kind'    => 'string',
        'title'   => 'string',
        'home'    => 'string',
        'visible' => 'boolean',
        'removed' => 'object[]',
        'url'     => 'string',
        'similar_content' => 'object?',
    );
}

/**
 * Runs a tool of Pinegrap AI for the caller of this request: the owner of
 * the application, with the scopes the request holds.
 *
 * @param array    $viewer ws_api_viewer()
 * @param callable $call
 * @return mixed what $call returns
 */
function ws_api_as_tool_caller($viewer, $call)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

    $scopes = array_values((array) api_current_scopes());

    ws_ai_tool_caller(array(
        'viewer'   => $viewer,
        'app'      => array('scopes' => $scopes) + (array) api_current_app(),
        'left_out' => array_values(array_filter(array_keys(ws_ref_types($viewer)), function ($kind) use ($scopes) {
            return !api_has_scope($scopes, ws_api_records_scope($kind, $scopes));
        })),
    ));

    try {
        return call_user_func($call);
    } finally {
        ws_ai_tool_caller(null);
    }
}

/* ---------------------------------------------------------------------------
   One search over records
   --------------------------------------------------------------------------- */

/**
 * The permission a kind asks beside the one Pinegrap AI reads it with: its
 * lines name, or are found by, records another permission reads (a
 * subscription its product, a cart quote its customer). A gift card is
 * read there with the permission that writes it. Pure.
 *
 * @return string[] kind => scope
 */
function ws_api_records_beside_scopes()
{
    return array(
        'subscription'   => 'products:read',
        'commission'     => 'orders:read',
        'cart_quote'     => 'customers:read',
        'receipt'        => 'erp:read',
        'gift_card'      => 'gift_cards:read',
        'page_restore'   => 'pages:read',
        'design'         => 'pages:read',
        'bundle_publish' => 'pages:read',
    );
}

/**
 * The permission a kind of the search needs, '' for an unknown kind.
 *
 * @param string   $type
 * @param string[] $scopes the caller's
 * @return string the one that is missing, or the kind's own
 */
function ws_api_records_scope($type, $scopes)
{
    $beside = ws_api_records_beside_scopes()[$type] ?? '';

    if (isset(ws_record_site_kind_info()[$type])) {
        $own = (string) ws_record_site_kind_info()[$type]['scope'];
    } elseif (isset(ws_record_ai_kind_labels()[$type]) || ($type === 'user')) {
        $own = 'workspace:read';
    } elseif (isset(ws_change_named_kinds()[$type])) {
        $own = (string) ws_change_named_kinds()[$type]['scope'];
    } else {
        return '';
    }

    return (api_has_scope($scopes, $own) && ($beside !== '')) ? $beside : $own;
}

/**
 * Whether a record found is given to the caller: a task or a channel closed
 * to the assistants is not, and to Claude's own application only what
 * reaches it through a channel Claude may be asked in.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return bool
 */
function ws_api_record_reached($viewer, $type, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $claude = ws_api_is_claude();

    if ($type === 'task') {
        $task = ws_task($id);

        return $task && ws_search_ai_task_reached($viewer, $task)
            && (!$claude || ((int) $task['channel_id'] <= 0) || ws_claude_channel_allowed(ws_channel((int) $task['channel_id'])));
    }

    if ($type === 'channel') {
        $channel = ws_channel($id);

        return ws_search_ai_channel_reached($viewer, $channel) && (!$claude || ws_claude_channel_allowed($channel));
    }

    if ((ws_api_asked_key() !== '') && ($type === 'note')) {
        $note = ws_note_for($viewer, $id, 'view');

        return $note && ws_api_note_reachable($viewer, $note);
    }

    if ((ws_api_asked_key() !== '') && ($type === 'table_row')) {
        $table = ws_wtable_for($viewer, (int) db_value("SELECT table_id FROM ws_wtable_rows WHERE id = '" . (int) $id . "'"), 'view');

        return $table && ws_api_wtable_reachable($viewer, $table);
    }

    return true;
}

/**
 * A line of search_records as the API gives it: its kind, id, name and what
 * it says of itself, the rest under details. A field that names a record of
 * a kind the caller does not read is left out. Pure but for the kinds' own
 * lists.
 *
 * @param array    $line
 * @param string[] $scopes the caller's
 * @return array
 */
function ws_api_record_hit_present($line, $scopes)
{
    $tag = (string) ($line['tag'] ?? '');

    if (preg_match('/^<[#@]([a-z_]+):([0-9]+)>$/', $tag, $found)) {
        $line['type'] = $found[1];
        $line['id'] = (int) $found[2];
    }

    $type = (string) ($line['type'] ?? '');
    $details = (array) ($line['details'] ?? array()) + array_diff_key($line, array_flip(array('type', 'id', 'tag', 'name', 'about', 'details')));
    $kinds = (ws_change_named_fields()[$type] ?? array()) + (($type === 'comment') ? array('page' => 'page') : array())
        + (($type === 'cart_quote') ? array('lines' => 'product') : array());

    foreach ($kinds as $field => $kind) {
        if (!ws_change_kind_read($kind, $scopes)) {
            unset($details[$field], $details[$field . '_shown']);
        }
    }

    $name = (string) ($line['name'] ?? '');

    foreach (array('subject', 'title', 'label', 'term', 'code', 'reference_code', 'product_name', 'page') as $field) {
        if (($name === '') && is_scalar($details[$field] ?? null)) {
            $name = (string) $details[$field];
        }
    }

    return array(
        'type'    => $type,
        'id'      => (int) ($line['id'] ?? 0),
        'tag'     => ($tag !== '') ? $tag : null,
        'name'    => $name,
        'about'   => (string) ($line['about'] ?? ''),
        'details' => (object) $details,
    );
}

function ws_api_records_search($params)
{
    $viewer = ws_api_viewer();
    $scopes = (array) api_current_scopes();
    $type = strtolower(trim((string) ($params['type'] ?? 'all')));

    $found = ws_api_as_tool_caller($viewer, function () use ($viewer, $scopes, $type, $params) {
        $row = array('id' => 0, 'requested_by' => (int) $viewer['id'], 'channel_id' => 0);
        $readable = array_keys(ws_ai_readable_types($viewer) + ws_record_ai_kinds($row, $viewer));

        if (($type !== 'all') && ($type !== 'user')) {
            $needed = ws_api_records_scope($type, $scopes);

            if (($needed !== '') && !api_has_scope($scopes, $needed)) {
                api_fail_scope($needed);
            }

            if (!in_array($type, $readable, true)) {
                api_fail_validation(lang(array('string' => 'There is no such kind of record to search. The kinds you may read: {var:1}.', 'vars' => implode(', ', array_filter($readable, function ($kind) use ($scopes) {
                    return api_has_scope($scopes, ws_api_records_scope($kind, $scopes));
                })))), 'type');
            }
        }

        $args = array('type' => $type, 'query' => (string) ($params['q'] ?? ''));

        foreach (array('assignee', 'status', 'from', 'to', 'min_total', 'max_total', 'stock_below', 'enabled', 'sort') as $key) {
            if (isset($params[$key]) && ($params[$key] !== '')) {
                $args[$key] = $params[$key];
            }
        }

        // A customer's orders and what they spent are the orders'.
        if (($type === 'contact') && ws_search_ai_filters_given($args) && !api_has_scope($scopes, 'orders:read')) {
            api_fail_scope('orders:read');
        }

        $state = array();

        return ws_ai_tool_run($row, $state, 'search_records', $args);
    });

    if (isset($found['error'])) {
        api_fail_validation((string) $found['error'], 'q');
    }

    $out = array();

    foreach ((array) ($found['results'] ?? array()) as $line) {
        $hit = ws_api_record_hit_present($line, $scopes);

        if (ws_api_record_reached($viewer, $hit['type'], $hit['id'])) {
            $out[] = $hit;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
    // The search says in more that it stopped at its most.
    api_ok_list(ws_contact_values_api_rows($viewer, $out), WS_API_RECORDS_MAX, null, null, array(), isset($found['more']));
}

/* ---------------------------------------------------------------------------
   A screen found by words
   --------------------------------------------------------------------------- */

function ws_api_screens_find($params)
{
    $found = ws_talk_find_screen_run(ws_api_viewer(), array('words' => (string) $params['q']));

    if (isset($found['error'])) {
        api_fail_validation($found['error'], 'q');
    }

    api_ok_list($found['screens'], WS_TALK_FIND_SCREENS, null, null, array(), !empty($found['more']));
}

/* ---------------------------------------------------------------------------
   A post's homes and a drafted post
   --------------------------------------------------------------------------- */

/**
 * The homes the caller may read, or write in (ws_ai_posts_all_homes()), run
 * under ws_api_as_tool_caller(); refused when neither kind's permission is
 * held.
 *
 * @param array $viewer
 * @param bool  $write
 * @param int   $max
 * @return array homes, caller
 */
function ws_api_post_homes($viewer, $write, $max = WS_AI_POSTS_HOMES_MAX)
{
    $scopes = $write ? array('forms:write', 'pages:write') : array('forms:read', 'pages:read');

    if (!api_has_scope(api_current_scopes(), $scopes[0]) && !api_has_scope(api_current_scopes(), $scopes[1])) {
        api_fail_scope($scopes[0]);
    }

    return ws_ai_posts_all_homes($viewer, $write, $max);
}

function ws_api_post_homes_list($params)
{
    $viewer = ws_api_viewer();
    $all = ws_api_as_tool_caller($viewer, function () use ($viewer) {
        return ws_api_post_homes($viewer, false, WS_AI_POSTS_HOMES_MAX + 1);
    });

    $keys = array_flip(array_keys(ws_api_post_home_schema()));

    api_ok_list(array_map(function ($home) use ($keys) {
        return array_intersect_key($home, $keys);
    }, array_slice($all['homes'], 0, WS_AI_POSTS_HOMES_MAX)), WS_AI_POSTS_HOMES_MAX, null, null, array(), count($all['homes']) > WS_AI_POSTS_HOMES_MAX);
}

function ws_api_post_drafts_create($params)
{
    $viewer = ws_api_viewer();

    $near = null;
    $made = ws_api_as_tool_caller($viewer, function () use ($viewer, $params, &$near) {
        $all = ws_api_post_homes($viewer, true);
        $home = $all['homes'][(int) $params['home']] ?? null;

        if ($home === null) {
            api_fail(404, 'not_found', lang('There is no such place for posts, or you may not write in it. GET /workspace/post-homes lists them.'), 'home');
        }

        // The checks the write makes itself, so that a dry run meets the same
        // refusals.
        $refusal = ws_ai_posts_box_refusal($home['__fields'] ?? array(), $params['values']);
        $refusal = ($refusal !== '') ? $refusal : ws_ai_posts_check($viewer, $all['caller'], $home, $params['values']);

        if ($refusal !== '') {
            api_fail_validation($refusal, 'values');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
        $look = ws_content_look_post($params['values'], $home['__fields'] ?? array());
        $near = $look ? $look[0] + array('what_to_do' => WS_CONTENT_LOOK_TOLD) : null;

        api_dry_run_stop('created', 'post_draft', array('home' => (int) $home['home'], 'name' => (string) $home['name'], 'visible' => false, 'similar_content' => $near));

        // A page made is written to the Site Log under the owner's name.
        return ws_api_as_owner(function () use ($viewer, $all, $home, $params) {
            return ws_ai_posts_save($viewer, $all['caller'], $home, $params['values']) + array('kind' => (string) $home['kind']);
        });
    });

    if (!empty($made['error'])) {
        if (!empty($made['unsure'])) {
            api_fail_server();
        }

        api_fail_validation((string) $made['error'], 'values');
    }

    // An article page has one rich text, its body.
    $removed = (array) $made['removed'];

    if (($made['kind'] === 'page') && !empty($removed)) {
        $removed = array(array('field' => 'body') + $removed);
    }

    api_ok(array(
        'id'      => (int) $made['post']['id'],
        'kind'    => ($made['kind'] === 'page') ? 'page' : 'form',
        'title'   => (string) $made['post']['title'],
        'home'    => (string) $made['post']['home'],
        'visible' => !empty($made['visible']),
        'removed' => array_values($removed),
        'url'     => (string) $made['panel'],
        'similar_content' => $near,
    ), 201);
}

/* ---------------------------------------------------------------------------
   An application's own messages
   --------------------------------------------------------------------------- */

/**
 * The application whose key alone made this call and which may change what
 * it wrote: an active agent's, or any other application's but the two
 * assistants', whose words are changed through the request that asked
 * (ws_ai_channel_act()).
 *
 * @return int its id; 0 for a device session, a connection and an assistant
 */
function ws_api_key_own_app()
{
    if (api_current_device() !== null) {
        return 0;
    }

    $agent = function_exists('ws_api_agent_own_app') ? ws_api_agent_own_app() : 0;

    return ($agent > 0) ? $agent : (ws_api_is_assistant() ? 0 : ws_api_app_id());
}

/**
 * Whether the caller wrote a message: an application key its application's,
 * an OAuth connection what the same application wrote for the same person,
 * never what the person wrote themselves. Pure.
 *
 * @param array $message   ws_messages row
 * @param int   $client_id the connection's application (oauth_clients), 0 for a key
 * @param int   $user_id   the connection's person
 * @param int   $app_id    ws_api_key_own_app()
 * @return bool
 */
function ws_api_message_written_by($message, $client_id, $user_id, $app_id)
{
    if ((int) $client_id > 0) {
        return ws_message_is_own($message, (int) $user_id) && ((int) ($message['via_client_id'] ?? 0) === (int) $client_id);
    }

    return ((int) $app_id > 0) && ws_message_is_own($message, 0, (int) $app_id);
}

/**
 * Lets a message be changed, deleted or pinned: by the person from their
 * team devices session, whose own rules follow, or by the application that
 * wrote it; anybody else gets 403.
 *
 * @param array $viewer
 * @param array $message
 * @param bool  $delete a decision that records a change is then refused
 * @return int the application the change is made as, 0 for the person
 */
function ws_api_message_own_writer($viewer, $message, $delete = false)
{
    $device = api_current_device();

    if (ws_api_device_writes_as_person($device)) {
        return 0;
    }

    $app_id = ws_api_key_own_app();

    if (!ws_api_message_written_by($message, (int) ($device['oauth_client_id'] ?? 0), (int) $viewer['id'], $app_id) || ($delete && !empty($message['locked']))) {
        api_fail(403, 'forbidden', lang('An application changes, deletes or pins only the messages it wrote itself; the person does the rest from their own team devices session (POST /auth/login) or in the panel, not through an OAuth connection.'));
    }

    return $app_id;
}

/**
 * Who a line of the channel says did it: nobody beside the person for their
 * team devices session, else the application by name, asked by the person
 * when it is their connection.
 *
 * @return array name, asked
 */
function ws_api_writer_shown()
{
    $device = api_current_device();

    if (ws_api_device_writes_as_person($device)) {
        return array('name' => '', 'asked' => false);
    }

    $client = (int) ($device['oauth_client_id'] ?? 0);

    return ($client > 0)
        ? array('name' => ws_canvas_binding_agent_name(0, array(), ws_message_via_names(array(array('via_client_id' => $client)))[$client] ?? ''), 'asked' => true)
        : array('name' => ws_canvas_binding_app_name(ws_api_app_id()), 'asked' => false);
}
