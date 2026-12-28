<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI's post tools: where the site keeps its posts
 * (find_post_homes), the newest live posts of one home (read_posts) and a
 * new post written there as a draft (draft_post).
 *
 * A home is a form whose records the site shows on a public record page (a
 * designed record view of the Page Design Studio or a classic form item
 * view page), and the site's blog form even before a page shows it. Its
 * kind: blog, collection or form. A folder of article pages is a home of
 * kind page (ai_post_pages.php), drafted through the new page change.
 *
 * The posts are read and written through the Site API's own form routes
 * (forms.submissions, forms.submission_create), run in this request as the
 * person who asked, with Pinegrap AI's key narrowed to what that person may
 * delegate: the same checks, rich text cleaning and answer Claude gets over
 * MCP. A draft is always saved for later and, where the home has a Status
 * field, holds the option that does not publish: it is never live, and
 * publishing is the person's on the record's screen.
 *
 * The same writer serves a document card's "Save as a draft post": the
 * document's title and Markdown body written in one of the reader's homes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_pages.php');

/** Homes find_post_homes lists at most. */
define('WS_AI_POSTS_HOMES_MAX', 12);

/** Posts read_posts reads at most. */
define('WS_AI_POSTS_READ_MAX', 5);

/** Options of a choice field find_post_homes names at most. */
define('WS_AI_POSTS_OPTIONS_MAX', 25);

/** Characters of a plain value read_posts gives at most. */
define('WS_AI_POSTS_VALUE_MAX', 300);

/**
 * The tools of this file. Pure.
 *
 * @return string[]
 */
function ws_ai_posts_tool_names()
{
    return array('find_post_homes', 'read_posts', 'draft_post');
}

/**
 * Whether a form is a home of posts, and of which kind: blog (the site's
 * blog form), collection (a collection with a record page) or form (a plain
 * form with a record page); '' when no page shows its records and it is not
 * the blog form. Pure.
 *
 * @param int  $page_id       the form's page id
 * @param int  $blog_id       pg_blog_form_page_id()
 * @param bool $is_collection custom_form_pages.collection
 * @param bool $record_page   a public page shows its records
 * @return string
 */
function ws_ai_posts_home_kind($page_id, $blog_id, $is_collection, $record_page)
{
    if (((int) $page_id > 0) && ((int) $page_id === (int) $blog_id)) {
        return 'blog';
    }

    if (!$record_page) {
        return '';
    }

    return $is_collection ? 'collection' : 'form';
}

/**
 * A home as the model reads it: its id, name, kind, the page that shows a
 * record (studio: a designed record view; classic: a form item view page;
 * none), how many live posts it holds, its fields (an information field,
 * which takes no answer, left out; a label and a long option list cut) and
 * whether it holds a Status field and a date. Pure.
 *
 * @param array   $form   page_id, name, posts
 * @param string  $kind   ws_ai_posts_home_kind()
 * @param string  $page   studio, classic or none
 * @param array[] $fields api_form_fields_present()
 * @return array
 */
function ws_ai_posts_home_present($form, $kind, $page, $fields)
{
    $out = array();
    $status = false;
    $date = false;

    foreach ((array) $fields as $field) {
        // Words the form shows between its fields: nothing is answered there.
        if ((string) $field['type'] === 'information') {
            continue;
        }

        $one = array('name' => (string) $field['name'], 'label' => mb_substr((string) $field['label'], 0, 80), 'type' => (string) $field['type']);

        if ((string) ($field['role'] ?? '') !== '') {
            $one['role'] = (string) $field['role'];
        }

        if (!empty($field['rich_text'])) {
            $one['rich_text'] = true;
        }

        if (!empty($field['required'])) {
            $one['required'] = true;
        }

        if (!empty($field['kind_target'])) {
            $one['takes'] = 'the name or the code of one record, product or page it points at';
        }

        if (!empty($field['options'])) {
            $one['options'] = array();

            foreach (array_slice((array) $field['options'], 0, WS_AI_POSTS_OPTIONS_MAX) as $option) {
                $one['options'][] = (string) $option['value'];
            }

            if (count((array) $field['options']) > WS_AI_POSTS_OPTIONS_MAX) {
                $one['more_options'] = count((array) $field['options']) - WS_AI_POSTS_OPTIONS_MAX;
            }
        }

        $status = $status || ((string) ($field['role'] ?? '') === 'status');
        $date = $date || in_array((string) $field['type'], array('date', 'date and time'), true);
        $out[] = $one;
    }

    return array(
        'home'       => (int) $form['page_id'],
        'name'       => (string) $form['name'],
        'kind'       => (string) $kind,
        'page'       => (string) $page,
        'posts'      => (int) ($form['posts'] ?? 0),
        'has_status' => $status,
        'has_date'   => $date,
        'fields'     => $out,
    );
}

/**
 * What the model is told to do with the homes found. Pure.
 *
 * @param int $count
 * @return string
 */
function ws_ai_posts_homes_note($count)
{
    if ((int) $count === 0) {
        return 'The site keeps no posts where the person who asked may write. Say so, and that a blog is made in the Page Design Studio (a blog, a collection with a record page, or a folder of article pages made with one design) or with a form shown by a form item view page. Make none yourself.';
    }

    if ((int) $count === 1) {
        return 'Read the earlier posts of this home with read_posts, then write a new one in their shape with draft_post. A post that is there already is changed in place: read_posts says how.';
    }

    return 'The site keeps posts in more than one place. Unless the request names one, name them in your answer and ask which one to write in; do not draft before you know. A post that is there already is changed in place: read_posts says how.';
}

/**
 * A body's shape, never its text: the headings in order, its length in
 * characters and words, its paragraphs, pictures and links. Pure.
 *
 * @param string $html
 * @return array
 */
function ws_ai_posts_body_shape($html)
{
    $html = (string) $html;
    $headings = array();

    if (preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is', $html, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($match[2]), ENT_QUOTES, 'UTF-8')));

            if ($text !== '') {
                $headings[] = 'h' . $match[1] . ': ' . mb_substr($text, 0, 120);
            }
        }
    }

    $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h[1-6]|\/li|\/div)\b[^>]*>/i', ' $0', $html)), ENT_QUOTES, 'UTF-8')));

    return array(
        'headings'   => array_slice($headings, 0, 30),
        'characters' => mb_strlen($plain),
        'words'      => pg_text_word_count($plain),
        'paragraphs' => preg_match_all('/<p\b/i', $html),
        'pictures'   => preg_match_all('/<img\b/i', $html),
        'links'      => preg_match_all('/<a\b/i', $html),
        'lists'      => preg_match_all('/<(ul|ol)\b/i', $html),
        'opening'    => mb_substr($plain, 0, 200),
    );
}

/**
 * A post as read_posts gives it: the date it stands by, its id, when it was
 * written, its address, and every field's value, a rich text field as its
 * shape, a picture as its address, a long value cut. Pure.
 *
 * @param array   $post   a FormSubmission (api_form_submission_present())
 * @param array[] $fields api_form_fields_present()
 * @return array
 */
function ws_ai_posts_post_present($post, $fields)
{
    $rich = array();

    foreach ((array) $fields as $field) {
        if (!empty($field['rich_text'])) {
            $rich[(string) $field['name']] = true;
        }
    }

    $values = array();

    foreach ((array) ($post['values'] ?? array()) as $value) {
        $name = (string) ($value['name'] ?? '');

        if ($name === '') {
            continue;
        }

        if (!empty($value['url'])) {
            $one = array('picture' => (string) $value['url']);
        } elseif (isset($rich[$name])) {
            $one = ws_ai_posts_body_shape((string) ($value['value'] ?? ''));
        } else {
            $text = (string) ($value['value'] ?? '');
            $one = (mb_strlen($text) > WS_AI_POSTS_VALUE_MAX) ? mb_substr($text, 0, WS_AI_POSTS_VALUE_MAX) . '…' : $text;
        }

        // A check box group gives one item a choice: kept as a list.
        if (array_key_exists($name, $values)) {
            $values[$name] = array_merge((array) $values[$name], array($one));
        } else {
            $values[$name] = $one;
        }
    }

    return ((($post['post_date'] ?? '') !== '') ? array('date' => (string) $post['post_date']) : array()) + array(
        'id'      => (int) ($post['id'] ?? 0),
        'written' => (string) ($post['submitted_at'] ?? ''),
        'url'     => (string) ($post['url'] ?? ''),
        'values'  => $values,
    );
}

/**
 * The value of the Status field a draft holds: the first option that does
 * not publish, '' when the home has no Status field or no such option; with
 * $live the first option that publishes. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @param bool    $live
 * @return array name, value; both '' when none
 */
function ws_ai_posts_draft_status($fields, $live = false)
{
    foreach ((array) $fields as $field) {
        if ((string) ($field['role'] ?? '') !== 'status') {
            continue;
        }

        foreach ((array) ($field['options'] ?? array()) as $option) {
            if (($option['publishes'] ?? null) === (bool) $live) {
                return array('name' => (string) $field['name'], 'value' => (string) $option['value']);
            }
        }
    }

    return array('name' => '', 'value' => '');
}

/**
 * The input of forms.submission_create for a draft: the values as the API
 * takes them ({name, value}, a choice repeated per value, an upload field's
 * file by file_id), the Status field set to the option that does not
 * publish whatever was sent, and complete false, so the record is saved
 * for later and never live. With $live, which only a flow box's own switch
 * passes (flow_post_box.php), the record is complete and the Status field
 * holds the option that publishes, again whatever was sent. A field left
 * out holds its starting value, as "New post" gives it. A sentence for
 * the model when the values are not a set of field names. Pure.
 *
 * @param int     $home
 * @param mixed   $values name => value (text, a list of choices, or a file id)
 * @param array[] $fields api_form_fields_present()
 * @param bool    $live
 * @return array|string
 */
function ws_ai_posts_draft_input($home, $values, $fields, $live = false)
{
    if (!is_array($values) || empty($values)) {
        return 'values must be an object of field name => value, with at least the title and the body.';
    }

    $by_name = array();

    foreach ((array) $fields as $field) {
        $by_name[(string) $field['name']] = $field;
    }

    $status = ws_ai_posts_draft_status($fields, $live);
    $items = array();

    foreach ($values as $name => $value) {
        $name = (string) $name;

        if (!isset($by_name[$name])) {
            return 'values: "' . $name . '" is not a field of this home. Its fields: ' . implode(', ', array_keys($by_name)) . '.';
        }

        // The Status field is written below, never as sent.
        if (($status['name'] !== '') && ($name === $status['name'])) {
            continue;
        }

        if ((string) $by_name[$name]['type'] === 'file upload') {
            $file = (is_array($value) && (count($value) < 2)) ? reset($value) : $value;

            if (($file === null) || ($file === false) || ($file === '')) {
                continue;
            }

            // Left out in silence, the answer would speak of a picture the
            // draft does not hold.
            if (!is_scalar($file) || !preg_match('/^[1-9][0-9]{0,9}$/', trim((string) $file))) {
                return 'values: "' . $name . '" takes the id of a file already on the site, not an address or a name. Leave it out when you have no id, and say that the post has no picture there.';
            }

            $items[] = array('name' => $name, 'value' => '', 'file_id' => (int) $file);

            continue;
        }

        foreach (is_array($value) ? array_values($value) : array($value) as $one) {
            if (is_scalar($one)) {
                $items[] = array('name' => $name, 'value' => (string) $one);
            }
        }
    }

    // A field nothing was sent for starts as "New post" starts it. One held to
    // a format (a date, a number) does not: its start is written the way the
    // site writes it, which the API refuses with the whole draft.
    foreach ($by_name as $name => $field) {
        if (array_key_exists($name, $values) || ($name === $status['name']) || !empty($field['format']) || in_array((string) $field['type'], array('information', 'file upload', 'signature'), true)) {
            continue;
        }

        $starts = ((string) ($field['default_value'] ?? '') !== '') ? array((string) $field['default_value'])
            : array_column(array_filter((array) ($field['options'] ?? array()), function ($option) {
                return !empty($option['selected']);
            }), 'value');

        foreach ($starts as $start) {
            $items[] = array('name' => $name, 'value' => (string) $start);
        }
    }

    if ($status['name'] !== '') {
        $items[] = array('name' => $status['name'], 'value' => $status['value']);
    }

    return array('id' => (int) $home, 'values' => $items, 'complete' => (bool) $live);
}

/**
 * A post's title: the value of the field whose role is title, else of a
 * field named title or subject, else the first short value. Pure.
 *
 * @param array   $values name => value as draft_post was given them
 * @param array[] $fields api_form_fields_present()
 * @return string
 */
function ws_ai_posts_title($values, $fields)
{
    $values = (array) $values;
    $pick = '';

    foreach ((array) $fields as $field) {
        if (((string) ($field['role'] ?? '') === 'title') && isset($values[(string) $field['name']])) {
            $pick = (string) $field['name'];
        }
    }

    foreach (array('title', 'Title', 'subject', 'Subject') as $name) {
        if (($pick === '') && isset($values[$name])) {
            $pick = $name;
        }
    }

    foreach ($values as $name => $value) {
        if (($pick === '') && is_scalar($value) && (trim((string) $value) !== '') && (mb_strlen((string) $value) <= 200) && (strpos((string) $value, '<') === false)) {
            $pick = (string) $name;
        }
    }

    $title = ($pick !== '') && is_scalar($values[$pick]) ? trim((string) $values[$pick]) : '';

    return mb_substr($title, 0, 200);
}

/**
 * Why a post tool cannot run for want of a permission, in words for the
 * model: the app lacks the scope (the person who may grant it, and where,
 * as Claude's insufficient_scope hint says), or the person who asked lacks
 * the right. Pure.
 *
 * @param string $scope    forms:read or forms:write
 * @param bool   $app_has  Pinegrap AI's key holds it
 * @return string
 */
function ws_ai_posts_scope_refusal($scope, $app_has)
{
    if (!$app_has) {
        return 'Pinegrap AI\'s application lacks the permission ' . $scope . '. Ask the person to grant it to the application on its row in Site Settings > Assistants and agents, or do the job with a tool you hold. Nothing was ' . (($scope === 'forms:write') ? 'written' : 'read') . '.';
    }

    return 'The person who asked may not ' . (($scope === 'forms:write') ? 'add records to' : 'read the records of') . ' this form in the panel, so it is not done for them. Say so.';
}

/**
 * The card under the answer of a drafted post: "Draft · Post: <title>",
 * the home's name and Open, the record's own screen. Drawn as a proposal
 * card already decided (pg_assistant_cards.js), with nothing to apply:
 * publishing is the person's on that screen. A reader who may not open
 * the record gets no Open and a line saying where the draft is kept. Pure
 * but for lang().
 *
 * @param array $post  id, title, home, url, near (the article the site had on its subject)
 * @param bool  $opens whether the reader may open the post's address
 * @return array
 */
function ws_ai_posts_card($post, $opens = true)
{
    $url = $opens ? ws_ai_posts_open_url((string) ($post['url'] ?? '')) : '';
    $line = (!$opens && (ws_ai_posts_record_id((string) ($post['url'] ?? '')) > 0))
        ? lang('Saved as a draft in Submitted Forms. It is opened there by someone who manages this form\'s records.')
        : lang('Saved as a draft. It is published only from its own screen.');
    $rows = array(array('label' => lang('Where'), 'from' => '', 'to' => (string) ($post['home'] ?? ''), 'html' => ''));

    if (preg_match('~^https?://~i', (string) ($post['near']['url'] ?? ''))) {
        $rows[] = array('label' => lang('Already on the site'), 'from' => '', 'to' => (string) $post['near']['title'],
            'html' => '<a href="' . h($post['near']['url']) . '" target="_blank" rel="noopener">' . h($post['near']['title']) . '</a>');
    }

    return array(
        'id'          => 0,
        // Nothing is asked: the draft is there.
        'ask'         => '',
        'icon'        => 'bi-journal-text',
        'kind'        => lang('Post'),
        'action'      => lang('Draft'),
        'name'        => ((string) ($post['title'] ?? '') !== '') ? (string) $post['title'] : lang('Untitled'),
        'record_html' => '',
        'rows'        => $rows,
        'more'        => 0,
        'hidden'      => false,
        'warning'     => '',
        'note'        => '',
        'alone'       => true,
        'status'      => 'applied',
        'line'        => $line,
        'can_apply'   => false,
        'can_dismiss' => false,
        'can_undo'    => false,
        'can_open'    => false,
        'open_flow'   => '',
        'flow_url'    => $url,
        'flow_link'   => ($url !== '') ? lang('Open the post') : '',
        'no_right'    => '',
        'elsewhere'   => '',
        'compare'     => array(),
    );
}

/**
 * The cards of the posts a request drafted, from its work file, each with
 * Open only where the reader may open it (ws_ai_posts_reader_opens()); no
 * reader given, every card has it.
 *
 * @param array      $file   ws_talk_work_file()
 * @param array|null $viewer ws_viewer() of the reader
 * @return array[]
 */
function ws_ai_posts_cards($file, $viewer = null)
{
    $cards = array();

    foreach ((array) ($file['posts'] ?? array()) as $post) {
        if (is_array($post)) {
            $cards[] = ws_ai_posts_card($post, ($viewer === null) || ws_ai_posts_reader_opens($viewer, (string) ($post['url'] ?? '')));
        }
    }

    return $cards;
}

/**
 * The submitted form behind a post's address, the panel's record screen;
 * 0 for any other address (a draft article page, a public record page).
 * Pure.
 *
 * @param string $url
 * @return int
 */
function ws_ai_posts_record_id($url)
{
    return preg_match('~(?:^|/)(?:edit|view)_submitted_form\.php\?id=(\d+)$~', (string) $url, $match) ? (int) $match[1] : 0;
}

/**
 * The address a post's card opens. A draft kept as a submitted form opens
 * the panel's record screen, edit_submitted_form.php; a card kept before
 * that address was right still names view_submitted_form.php, a file the
 * panel never had, so it is turned to the record screen here. Pure.
 *
 * @param string $url
 * @return string
 */
function ws_ai_posts_open_url($url)
{
    $url = (string) $url;

    return (ws_ai_posts_record_id($url) > 0) ? (string) preg_replace('~view_submitted_form\.php\?id=(\d+)$~', 'edit_submitted_form.php?id=$1', $url) : $url;
}

/**
 * Whether the reader may open a post's address. A submitted form opens on
 * the record screen as edit_submitted_form.php lets it: from the manager
 * role up, else with the forms right and edit access to the folder of the
 * form's page. Any other address is the page editor or a public page, whose
 * own screen decides.
 *
 * @param array  $viewer ws_viewer()
 * @param string $url
 * @return bool
 */
function ws_ai_posts_reader_opens($viewer, $url)
{
    $id = ws_ai_posts_record_id($url);

    if ($id <= 0) {
        return true;
    }

    if ((int) ($viewer['role'] ?? 3) < 3) {
        return true;
    }

    if (empty($viewer['forms']) || !function_exists('pg_folder_edit_access')) {
        return false;
    }

    $page = db_item("SELECT forms.page_id, page.page_folder FROM forms LEFT JOIN page ON forms.page_id = page.page_id WHERE forms.id = '" . $id . "'");

    return !empty($page['page_folder']) && pg_page_person_edit_access($page['page_id'], $page['page_folder'], (int) ($viewer['id'] ?? 0), (int) ($viewer['role'] ?? 3));
}

/**
 * Whether a request is given the post tools: a person asked, outside an
 * MCP server's alias, a flow's assistant job and the Studio's own page
 * request. The channel is asked when a tool runs (ws_ai_posts_tool_run()).
 *
 * @param array      $row   ws_ai_requests row
 * @param array|null $asker
 * @return bool
 */
function ws_ai_posts_offered($row, $asker)
{
    if (!$asker || ((int) ($row['mcp_server_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0)) {
        return false;
    }

    if (((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row)) {
        return false;
    }

    return true;
}

/**
 * The tools, in the chat API's function format.
 *
 * @param callable   $tool  ws_ai_tools()'s maker
 * @param array      $row
 * @param array|null $asker
 * @return array[]
 */
function ws_ai_posts_tools($tool, $row, $asker)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
    $tool = ws_content_look_tool($tool);

    if (!ws_ai_posts_offered($row, $asker)) {
        return array();
    }

    return array(
        $tool('find_post_homes', 'Find where the site keeps its posts (blog articles, news, collection records shown on a page, or article pages: a folder of pages made with one design): each home\'s id, name, kind, its fields and whether it holds a status and a date. Use it before writing a post.', array(), array()),
        $tool('read_posts', 'Read the newest live posts of one home: every field\'s value, a body as its shape (headings, length, pictures), the record each post is, and how one that is there is changed. Write a new post in the same shape and language.', array(
            'home'  => array('type' => 'integer', 'description' => 'The home\'s id, from find_post_homes.'),
            'count' => array('type' => 'integer', 'description' => 'How many, 1 to ' . WS_AI_POSTS_READ_MAX . '. ' . WS_AI_POSTS_READ_MAX . ' when left out.'),
        ), array('home')),
        $tool('draft_post', 'Write a new post in one home as a draft: saved for later, never live; the person publishes it on its own screen. Rich text keeps only clean HTML (no class, no h1, pictures only from this site); what was removed is told back.', array(
            'home'   => array('type' => 'integer', 'description' => 'The home\'s id, from find_post_homes.'),
            'values' => array('type' => 'object', 'description' => 'Field name => value, by the names find_post_homes gives: text, HTML for a rich text field, a list of option values for a multiple choice, a file id for a picture field. A Status field is set to the draft option for you. A home of kind page takes title, body (HTML) and description, and is made as a draft page copying its newest article.'),
        ), array('home', 'values')),
    );
}

/**
 * The person who asked as the API's owner, and the scopes the routes run
 * with; an error sentence when a scope is not held, and who lacks it.
 *
 * @param array  $asker ws_ai_viewer()
 * @param string $scope
 * @return array owner, scopes, app; or error, lacks (app | person)
 */
function ws_ai_posts_caller($asker, $scope)
{
    ws_report_ai_api_load();

    $app = ws_ai_tool_app();

    if (!$app || !api_has_scope((array) ($app['scopes'] ?? array()), $scope)) {
        return array('error' => ws_ai_posts_scope_refusal($scope, false), 'lacks' => 'app');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $owner = ws_ai_asker_owner($asker);

    if ($owner === null) {
        return array('error' => 'The person who asked is no longer an active user.', 'lacks' => 'person');
    }

    $scopes = ws_report_ai_scopes($owner);

    if (!api_has_scope($scopes, $scope)) {
        return array('error' => ws_ai_posts_scope_refusal($scope, true), 'lacks' => 'person');
    }

    return array('owner' => $owner, 'scopes' => $scopes, 'app' => $app);
}

/**
 * Runs one form route in this request as the person who asked: the
 * request's application is Pinegrap AI's key with the asker as its owner,
 * its answer is caught before api_send() sends it, and the request's own
 * state is put back.
 *
 * @param string $id     the route id
 * @param array  $path   path values
 * @param array  $input  query or body
 * @param array  $caller ws_ai_posts_caller()
 * @return array status, body
 */
function ws_ai_posts_route_run($id, $path, $input, $caller)
{
    $route = ws_report_ai_route($id);

    if (!$route) {
        return array('status' => 404, 'body' => null);
    }

    $route['path_values'] = $path;

    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = array();
    }

    $saved = array(
        'method'    => api_request_method(),
        'path'      => api_request_path(),
        'input'     => api_request_input(),
        'body_keys' => api_request_body_keys(),
        'route'     => api_current_route(),
        'scopes'    => api_current_scopes(),
        'app'       => api_current_app(),
        'capture'   => api_send_capture(),
        'dry_run'   => api_header('X-Dry-Run'),
        'user'      => array_key_exists('sessionusername', $_SESSION) ? $_SESSION['sessionusername'] : null,
    );

    $status = 500;
    $body = null;

    api_request_method((string) $route['method']);
    api_request_path((string) $route['path']);
    api_request_input($input);
    api_request_body_keys(($route['method'] === 'GET') ? array() : array_keys($input));
    api_current_route($route);
    api_current_scopes($caller['scopes']);
    api_current_app(array(
        'id'      => (int) $caller['app']['id'],
        'name'    => (string) $caller['app']['name'],
        'api_key' => (string) $caller['app']['api_key'],
        'scopes'  => $caller['scopes'],
        'owner'   => $caller['owner'],
    ));
    api_header('X-Dry-Run', '');
    api_send_capture(true);
    // A screen's writer that logs reads the name from the session.
    $_SESSION['sessionusername'] = (string) ($caller['owner']['username'] ?? '');

    try {
        api_route_load($route);
        call_user_func($route['handler'], api_validate_input($route, $input));
        api_fail_server();
    } catch (ApiAnswerCaptured $answer) {
        $status = $answer->status;
        $body = $answer->body;
    } catch (Exception $fault) {
        $body = null;
    } catch (Error $fault) {
        $body = null;
    } finally {
        api_send_capture($saved['capture']);
        api_request_method($saved['method']);
        api_request_path($saved['path']);
        api_request_input($saved['input']);
        api_request_body_keys($saved['body_keys']);
        api_current_scopes($saved['scopes']);
        api_header('X-Dry-Run', (string) $saved['dry_run']);
        // A panel request has no application: left as Pinegrap AI's, the rest
        // of it would read as an API call, which a talk refuses.
        api_current_app(($saved['app'] === null) ? false : $saved['app']);

        if ($saved['route'] !== null) {
            api_current_route($saved['route']);
        }

        if ($saved['user'] === null) {
            unset($_SESSION['sessionusername']);
        } else {
            $_SESSION['sessionusername'] = $saved['user'];
        }
    }

    return array('status' => (int) $status, 'body' => $body);
}

/**
 * A route's refusal in words for the model.
 *
 * @param array  $done ws_ai_posts_route_run()
 * @param string $what
 * @return string
 */
function ws_ai_posts_refusal($done, $what)
{
    $error = is_array($done['body']) ? (array) ($done['body']['error'] ?? array()) : array();
    $message = (string) ($error['message'] ?? '');
    $field = (string) ($error['field'] ?? '');

    if ($done['status'] === 404) {
        return 'That home is not one the person who asked may open.';
    }

    return $what . (($message !== '') ? ': ' . $message . (($field !== '') ? ' (' . $field . ')' : '') : '.');
}

/**
 * The homes the person who asked may write in, the blog form first.
 *
 * @param array $caller ws_ai_posts_caller()
 * @param int   $max
 * @param int   $only   a form's page id to read that one alone, 0 for all
 * @return array[] ws_ai_posts_home_present(), with the fields kept as read
 */
function ws_ai_posts_homes($caller, $max = WS_AI_POSTS_HOMES_MAX, $only = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    $blog = (int) pg_blog_form_page_id();
    $reach = api_form_owner_filter($caller['owner'], 'page.page_id');
    $binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';
    $collections = function_exists('pg_coll_ready') && pg_coll_ready();

    $rows = db_items("SELECT page.page_id, page.page_name, custom_form_pages.form_name"
        . ($collections ? ', custom_form_pages.collection' : '') . ",
            (SELECT COUNT(*) FROM forms WHERE forms.page_id = page.page_id AND forms.complete = '1') AS posts
        FROM page
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
        WHERE " . pg_form_page_sql('page') . $binned . (($reach !== '') ? ' AND ' . $reach : '') . (($only > 0) ? " AND page.page_id = '" . (int) $only . "'" : '') . "
        ORDER BY (page.page_id = '" . $blog . "') DESC, page.page_id ASC");

    $homes = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['page_id'];
        $designed = (pg_ap_record_page($id) !== null);
        $page = $designed ? 'studio' : ((api_form_classic_record_page($id) !== null) ? 'classic' : 'none');
        $kind = ws_ai_posts_home_kind($id, $blog, !empty($row['collection']), $page !== 'none');

        if ($kind === '') {
            continue;
        }

        $name = ((string) $row['form_name'] !== '') ? (string) $row['form_name'] : (string) $row['page_name'];
        // A question no longer asked is no part of a new post.
        $fields = array_values(array_filter(api_form_fields_present($id), function ($field) {
            return $field['asked'];
        }));
        $home = ws_ai_posts_home_present(array('page_id' => $id, 'name' => $name, 'posts' => (int) $row['posts']), $kind, $page, $fields);
        $home['__fields'] = $fields;
        $homes[$id] = $home;

        if (count($homes) >= (int) $max) {
            break;
        }
    }

    return $homes;
}

/**
 * Every home the person who asked may read (or, with $write, write) posts
 * in: the forms through Pinegrap AI's forms scope, then the folders of
 * article pages through its pages scope, up to $max. A list longer than
 * WS_AI_POSTS_HOMES_MAX keeps room for every folder read, however many forms
 * stand before them.
 *
 * @param array $asker ws_viewer()
 * @param bool  $write
 * @param int   $max
 * @param int   $only  a home's id to read that one alone, 0 for all
 * @return array homes (id => home), caller (the forms', or null), error ('' when one kind was reachable),
 *               lacks (who lacks the forms permission: app, person or '')
 */
function ws_ai_posts_all_homes($asker, $write, $max = WS_AI_POSTS_HOMES_MAX, $only = 0)
{
    $caller = ws_ai_posts_caller($asker, $write ? 'forms:write' : 'forms:read');
    $pages = ws_ai_posts_caller($asker, $write ? 'pages:write' : 'pages:read');
    $homes = (empty($caller['error']) && ($only >= 0)) ? ws_ai_posts_homes($caller, $max, $only) : array();
    $room = max($max - count($homes), ($max > WS_AI_POSTS_HOMES_MAX) ? WS_AI_POST_PAGES_FOLDERS_MAX : 0);

    if (empty($pages['error']) && ($room > 0) && ($only <= 0)) {
        $homes += ws_ai_post_pages_homes($asker, $room, -$only);
    }

    return array(
        'homes'  => $homes,
        'caller' => empty($caller['error']) ? $caller : null,
        'error'  => (!empty($caller['error']) && !empty($pages['error'])) ? (string) $caller['error'] : '',
        'lacks'  => (string) ($caller['lacks'] ?? ''),
    );
}

/**
 * Keeps a drafted post in the request's work file, for the card under the
 * answer.
 *
 * @param array $row
 * @param array $post id, title, home, url
 * @return void
 */
function ws_ai_posts_keep($row, $post)
{
    if (!function_exists('ws_talk_work_file_change') || ((int) ($row['id'] ?? 0) <= 0)) {
        return;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($post) {
        $file['posts'] = array_slice(array_merge((array) ($file['posts'] ?? array()), array($post)), -10);

        return $file;
    });
}

/**
 * ws_ai_posts_draft_input() with the records, products and pages the fields
 * point at turned from their names into the codes the form keeps.
 *
 * @param array $caller ws_ai_posts_caller()
 * @param array $home   home, __fields
 * @param mixed $values name => value
 * @param bool  $live
 * @return array|string the request, or why there is none
 */
function ws_ai_posts_input($caller, $home, $values, $live = false)
{
    if (is_array($values) && array_intersect_key($values, array_filter(array_column((array) $home['__fields'], 'kind_target', 'name')))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
        $pointed = ws_answers_pointed($caller['owner'], $values, (int) $home['home']);

        if ($pointed['error'] !== '') {
            return 'values: ' . $pointed['error'];
        }

        $values = $pointed['answers'];
    }

    return ws_ai_posts_draft_input((int) $home['home'], $values, $home['__fields'], $live);
}

/**
 * Writes a new post in one home as a draft, through forms.submission_create
 * as the caller: the one writer of every home that is a form
 * (ws_ai_posts_save()). With $live the record is complete and published.
 *
 * @param array $caller ws_ai_posts_caller()
 * @param array $home   ws_ai_posts_homes() entry, with __fields
 * @param mixed $values name => value
 * @param bool  $live
 * @return array post (id, title, home, url), visible, removed, panel (its panel screen), address (its public one, '' while not shown); or error, why, unsure (the record may have been written)
 */
function ws_ai_posts_write($caller, $home, $values, $live = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    $input = ws_ai_posts_input($caller, $home, $values, $live);

    if (is_string($input)) {
        return array('error' => $input, 'why' => $input, 'unsure' => false);
    }

    unset($input['id']);
    $done = ws_ai_posts_route_run('forms.submission_create', array('id' => (int) $home['home']), $input, $caller);

    if ($done['status'] !== 201) {
        // A refusal (4xx) comes before the write; anything else may have
        // come after the record was made.
        return array(
            'error'  => ws_ai_posts_refusal($done, 'The draft was not written'),
            'why'    => is_array($done['body']) ? (string) ($done['body']['error']['message'] ?? '') : '',
            'unsure' => ($done['status'] < 400) || ($done['status'] >= 500),
        );
    }

    $made = (array) $done['body'];

    return array(
        'post'    => array(
            'id'    => (int) ($made['id'] ?? 0),
            'title' => ws_ai_posts_title($values, $home['__fields']),
            'home'  => (string) $home['name'],
            'url'   => (string) ($made['preview_url'] ?? ''),
        ),
        'visible' => !empty($made['visible']),
        'removed' => (array) ($made['removed'] ?? array()),
        'panel'   => (string) api_form_submission_preview(null, false, (int) ($made['id'] ?? 0))['url'],
        'address' => !empty($made['visible']) ? (string) ($made['url'] ?? '') : '',
    );
}

/**
 * Whether a new post may be written in a home, for a request that is a dry
 * run: the checks of ws_ai_posts_save(), without the write. The form route
 * run inside such a request stops above its own write, as whether a request
 * is one is read once (api_dry_run_requested()); in any other request it
 * would write, so nothing is asked there.
 *
 * @param array $viewer
 * @param array $caller ws_ai_posts_all_homes() caller, unused for article pages
 * @param array $home   ws_ai_posts_all_homes() home
 * @param mixed $values name => value
 * @return string '' or the refusal
 */
function ws_ai_posts_check($viewer, $caller, $home, $values)
{
    if ($home['kind'] === 'page') {
        return ws_ai_post_pages_check($viewer, $home, $values)['error'];
    }

    if (!api_dry_run_requested()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    $input = ws_ai_posts_input($caller, $home, $values);

    if (is_string($input)) {
        return $input;
    }

    unset($input['id']);
    $done = ws_ai_posts_route_run('forms.submission_create', array('id' => (int) $home['home']), $input, $caller);

    return ($done['status'] === 200) ? '' : ws_ai_posts_refusal($done, 'The draft was not written');
}

/**
 * Why an assistant may not write these values: it ticks a check box with one
 * option, which is a person's own statement or consent. Left out, the box
 * stays empty in the draft. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @param mixed   $values name => value
 * @return string why not, or ''
 */
function ws_ai_posts_box_refusal($fields, $values)
{
    foreach ((array) $fields as $field) {
        $given = is_array($values) ? ($values[(string) ($field['name'] ?? '')] ?? '') : '';

        if ((($field['type'] ?? '') === 'check box') && (count((array) ($field['options'] ?? array())) === 1) && (trim(implode('', array_filter((array) $given, 'is_scalar'))) !== '')) {
            return 'values: "' . $field['name'] . '" is a statement only a person ticks for themselves. Leave it out: the draft is written with it empty. Say in your answer that it is left empty.';
        }
    }

    return '';
}

/**
 * Writes a new post in a home of any kind, as the viewer: the one writer
 * of draft_post, of a document card's "Save as a draft post" and of a
 * flow's "Write a post" box, which alone may pass $live.
 *
 * @param array $viewer ws_viewer()
 * @param array $caller ws_ai_posts_all_homes() caller, unused for article pages
 * @param array $home   ws_ai_posts_all_homes() home
 * @param mixed $values name => value
 * @param bool  $live
 * @return array ws_ai_posts_write()
 */
function ws_ai_posts_save($viewer, $caller, $home, $values, $live = false)
{
    return ($home['kind'] === 'page')
        ? ws_ai_post_pages_write($viewer, $home, $values, $live)
        : ws_ai_posts_write($caller, $home, $values, $live);
}

/**
 * The newest live posts of one home, newest first by the date the site's own
 * list is ordered by (ai_post_dates.php), as read_posts gives them.
 *
 * @param array $caller ws_ai_posts_caller(), unused for article pages
 * @param array $home   ws_ai_posts_all_homes() home
 * @param int   $count
 * @return array posts, by (the date field they stand by, '' for none); or error
 */
function ws_ai_posts_read($caller, $home, $count)
{
    if ($home['kind'] === 'page') {
        return array('posts' => ws_ai_post_pages_read($home, $count), 'by' => '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_dates.php');

    $read = ws_ai_pd_read($caller, $home, $count);

    if (!empty($read['error'])) {
        return array('error' => $read['error']);
    }

    $posts = array();

    foreach ($read['posts'] as $post) {
        $posts[] = ws_ai_posts_post_present($post, $home['__fields']);
    }

    return array('posts' => $posts, 'by' => $read['by']);
}

/**
 * Runs a post tool.
 *
 * @param array      $row
 * @param array      $state by reference
 * @param string     $name
 * @param array      $args
 * @param array|null $asker
 * @return array
 */
function ws_ai_posts_tool_run($row, &$state, $name, $args, $asker)
{
    if (!ws_ai_posts_offered($row, $asker)) {
        return array('error' => 'Posts cannot be read or written here.');
    }

    if (!ws_report_ai_channel_passes(ws_report_ai_request_channel($row))) {
        return array('error' => 'Posts are not read or written for a channel closed to the assistant.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');

    $all = ws_ai_posts_all_homes($asker, $name === 'draft_post');

    if ($all['error'] !== '') {
        return array('error' => $all['error']);
    }

    $caller = $all['caller'];
    $homes = $all['homes'];

    if ($name === 'find_post_homes') {
        $list = array();

        foreach ($homes as $home) {
            $list[] = array_filter($home, function ($key) {
                return (strpos((string) $key, '__') !== 0) && !in_array($key, array('ids', 'template', 'folder'), true);
            }, ARRAY_FILTER_USE_KEY);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
        $cover = ws_change_cover_homes_told($homes);

        return array('homes' => $list, 'note' => ws_ai_posts_homes_note(count($list))) + (($cover !== '') ? array('cover' => $cover) : array());
    }

    $id = is_scalar($args['home'] ?? null) ? (int) $args['home'] : 0;

    if (!isset($homes[$id])) {
        return array('error' => 'home must be the id of a home find_post_homes gave.');
    }

    $home = $homes[$id];

    if ($name === 'read_posts') {
        $count = is_scalar($args['count'] ?? null) ? (int) $args['count'] : WS_AI_POSTS_READ_MAX;
        $count = max(1, min(WS_AI_POSTS_READ_MAX, $count));

        $read = ws_ai_posts_read($caller, $home, $count);

        if (!empty($read['error'])) {
            return array('error' => $read['error']);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_dates.php');
        $posts = array();

        foreach (ws_ai_rt_posts($asker, $home['kind'], $read['posts']) as $post) {
            $posts[] = array('mark' => 'Live') + $post;
        }

        $unsent = array();
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
        $beside = empty($args['drafts']) ? array() : array('drafts_note' => WS_AI_DRAFT_READS_ELSEWHERE);

        if (ws_ai_draft_reads_asked($row, $args)) {
            $unsent = ws_ai_draft_reads_fit(ws_ai_rt_posts($asker, $home['kind'], ws_ai_draft_reads_posts($asker, $caller, $home, $count)));
            $beside = array('drafts' => $unsent, 'drafts_note' => $unsent ? 'These are not on the site: never tell one as live.' : WS_AI_DRAFT_READS_NONE);
        }

        // Whose words these are is asked by who may read them (ws_keeper_posts_inside()).
        $state['posts_read'] = array('kind' => (string) $home['kind'], 'ids' => array_merge(array_column($posts, 'id'), array_column($unsent, 'id')));
        $beside += array('order' => ws_ai_pd_told($home['kind'], $read['by'] ?? ''), 'to_change' => ws_ai_rt_posts_told($home['kind'], array_merge($posts, $unsent)));

        if ($home['kind'] === 'page') {
            return ws_ai_rt_seen($state, $beside + array(
                'home'  => $home['name'],
                'posts' => $posts,
                'note'  => 'Each post is a page of this folder. Write the new one in the same shape: its headings, its length, its language.',
            ));
        }

        return ws_ai_rt_seen($state, $beside + array(
            'home'  => $home['name'],
            'posts' => $posts,
            'note'  => empty($posts) ? 'No live post yet: write the new one by the fields alone.' : 'Write the new post in the same shape: its headings, its length, the fields it fills, its language.',
        ));
    }

    $values = is_array($args['values'] ?? null) ? $args['values'] : null;
    $apart = null;

    // A picture the form does not take is proposed for the draft below.
    if ($home['kind'] !== 'page') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
        $apart = ws_change_cover_apart($asker, $caller, $home, $values);
        $values = $apart['values'];
    }

    $refusal = ws_ai_posts_box_refusal($home['__fields'] ?? array(), $values);
    $written = ($refusal !== '') ? array('error' => $refusal) : ws_ai_posts_save($asker, $caller, $home, $values);

    if (!empty($written['error'])) {
        return array('error' => $written['error']);
    }

    $post = $written['post'] + (empty($state['content_look_near']) ? array() : array('near' => $state['content_look_near'][0]));

    ws_ai_posts_keep($row, $post);
    $state['post_drafted'] = (int) ($state['post_drafted'] ?? 0) + 1;

    $record = ws_ai_rt_posts($asker, $home['kind'], array(array('id' => $post['id'])))[0];
    ws_ai_rt_seen($state, $record);
    $cover = '';

    if ($apart && isset($record['change'])) {
        $cover = ws_change_cover_drafted($row, $state, $home['__fields'], $apart, (int) $post['id']);
    } elseif ($apart && ($apart['pictures'] || $apart['lost'])) {
        $cover = 'The draft was saved without its picture, and the person may not change it here: say so, and that whoever may sets the picture on the draft\'s screen.';
    }

    return array('drafted' => true) + $record + array(
        'visible' => $written['visible'],
        'open'    => $post['url'],
        'removed' => $written['removed'],
        'note'    => ($home['kind'] === 'page')
            ? 'Made as a draft page, a copy of the folder\'s newest article with its title and body written; nothing is live. Say so in one or two sentences, that its other texts (a date, an author, a lead) are still that article\'s to look over, that the person publishes it from the page editor, and name what removed lists, if anything.'
            : 'Saved as a draft for later; nothing is live. Say so in one or two sentences, that the person publishes it from its screen, and name what removed lists, if anything.',
    ) + (isset($record['change']) ? array('to_change' => ws_ai_rt_posts_told($home['kind'], array($record))) : array()) + (($cover !== '') ? array('cover' => $cover) : array());
}

/* ---------------------------------------------------------------------------
   A document card's "Save as a draft post"
   ------------------------------------------------------------------------ */

/**
 * The fields a document fills in a home: its title (the field whose role is
 * title, else one named title or subject, else the first one-line text box)
 * and its body (the first rich text field, else the first text area); ''
 * where none. A home with no body field takes no document. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @return array title, body
 */
function ws_ai_posts_document_fields($fields)
{
    $title = '';
    $named = '';
    $box = '';
    $rich = '';
    $area = '';

    foreach ((array) $fields as $field) {
        $name = (string) $field['name'];
        $type = (string) $field['type'];

        if (($title === '') && ((string) ($field['role'] ?? '') === 'title')) {
            $title = $name;
        }

        if (($named === '') && in_array(strtolower($name), array('title', 'subject'), true)) {
            $named = $name;
        }

        if (($box === '') && ($type === 'text box')) {
            $box = $name;
        }

        if (($rich === '') && !empty($field['rich_text'])) {
            $rich = $name;
        }

        if (($area === '') && ($type === 'text area')) {
            $area = $name;
        }
    }

    $title = ($title !== '') ? $title : (($named !== '') ? $named : $box);
    $body = ($rich !== '') ? $rich : $area;

    return array('title' => ($title !== $body) ? $title : '', 'body' => $body);
}

/**
 * A document's text as a post's body: its Markdown drawn as HTML by the
 * designer's Markdown reader, without a first heading that only repeats
 * the title (the title has its own field). Pure.
 *
 * @param string $text
 * @param string $title
 * @return string
 */
function ws_ai_posts_document_body($text, $title)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');

    $lines = preg_split('/\r\n|\r|\n/', (string) $text);

    foreach ($lines as $index => $line) {
        if (trim($line) === '') {
            continue;
        }

        if (preg_match('/^#{1,6}\s+(.*?)\s*#*\s*$/u', trim($line), $match) && (trim($match[1]) === trim((string) $title))) {
            unset($lines[$index]);
        }

        break;
    }

    return pg_markdown_html(trim(implode("\n", $lines)));
}

/**
 * A document's body as plain text, for a text area that is not rich text and
 * shows tags as they are written: a blank line between blocks, a list's items
 * with a dash or their number, a link's address after its words, a picture as
 * its description. Pure.
 *
 * @param string $html ws_ai_posts_document_body()
 * @return string
 */
function ws_ai_posts_document_plain($html)
{
    $text = preg_replace_callback('~<ol\b[^>]*>((?:(?!<[ou]l\b).)*?)</ol>~is', function ($match) {
        $number = 0;

        return '<ol>' . preg_replace_callback('~<li\b[^>]*>~i', function () use (&$number) {
            return '<p-item>' . (++$number) . '. ';
        }, $match[1]) . '</ol>';
    }, (string) $html);

    $text = preg_replace_callback('~<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)</a>~is', function ($match) {
        return ($match[1] === strip_tags($match[2])) ? $match[2] : $match[2] . ' (' . $match[1] . ')';
    }, $text);
    $text = preg_replace('~<img\b[^>]*\balt="([^"]*)"[^>]*>~i', '$1', $text);
    $text = preg_replace(array('~<li\b[^>]*>~i', '~<br\b[^>]*>\n?~i', '~</t[hd]>\s*<t[hd]\b[^>]*>~i', '~</tr>~i'), array('- ', "\n", ' | ', "\n"), $text);
    $text = preg_replace('~</(p|h[1-6]|ul|ol|blockquote|pre|div)>~i', "$0\n\n", $text);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim(preg_replace(array('/[ \t]+\n/', '/\n{3,}/'), array("\n", "\n\n"), $text));
}

/**
 * The values a document writes in a home: its title and body by
 * ws_ai_posts_document_fields(), the body as HTML for a rich text field and
 * as plain text for any other; null when the home has no body field.
 * Pure but for the Markdown reader.
 *
 * @param array[] $fields api_form_fields_present()
 * @param string  $title
 * @param string  $text   the document's Markdown
 * @return array|null name => value
 */
function ws_ai_posts_document_values($fields, $title, $text)
{
    $places = ws_ai_posts_document_fields($fields);

    if ($places['body'] === '') {
        return null;
    }

    $values = array();
    $title = mb_substr(trim((string) $title), 0, 200);

    if (($places['title'] !== '') && ($title !== '')) {
        $values[$places['title']] = $title;
    }

    $body = ws_ai_posts_document_body($text, $title);
    $rich = false;

    foreach ((array) $fields as $field) {
        $rich = $rich || (((string) $field['name'] === $places['body']) && !empty($field['rich_text']));
    }

    $values[$places['body']] = $rich ? $body : ws_ai_posts_document_plain($body);

    return $values;
}

/**
 * ws_ai_posts_all_homes() for writing, read once a request: what a screen
 * offers. A write reads its own, as the rights may have changed since.
 *
 * @param array $viewer ws_viewer()
 * @param int   $max
 * @return array ws_ai_posts_all_homes()
 */
function ws_ai_posts_writable($viewer, $max = WS_AI_POSTS_HOMES_MAX)
{
    static $read = array();

    $user = (int) ($viewer['id'] ?? 0);

    if (!isset($read[$user][$max])) {
        $read[$user][$max] = (($user > 0) && function_exists('ws_ai_app') && ws_ai_app())
            ? ws_ai_posts_all_homes($viewer, true, $max)
            : array('homes' => array(), 'caller' => null, 'error' => '', 'lacks' => ($user > 0) ? 'app' : 'person');
    }

    return $read[$user][$max];
}

/**
 * Those of the homes that have a field for a post's text. Pure.
 *
 * @param array[] $homes ws_ai_posts_all_homes() homes
 * @return array[] with their keys
 */
function ws_ai_posts_with_body($homes)
{
    return array_filter((array) $homes, function ($home) {
        return ws_ai_posts_document_fields($home['__fields'])['body'] !== '';
    });
}

/**
 * The homes a reader may save a document in as a draft post: those of
 * find_post_homes with a body field, as {id, name}, a folder of article
 * pages among them; none when Pinegrap AI's key or the reader lacks
 * forms:write and pages:write.
 *
 * @param array $viewer ws_viewer()
 * @return array[]
 */
function ws_ai_posts_card_homes($viewer)
{
    return array_values(array_map(function ($home) {
        return array('id' => (int) $home['home'], 'name' => (string) $home['name']);
    }, ws_ai_posts_with_body(ws_ai_posts_writable($viewer)['homes'])));
}

/**
 * What a document card carries for "Save as a draft post": the homes (one:
 * a button; more: a menu of them) and the window's words; null when the
 * reader has no home. Pure but for lang().
 *
 * @param array[] $homes ws_ai_posts_card_homes()
 * @return array|null homes, words
 */
function ws_ai_posts_document_offer($homes)
{
    if (empty($homes)) {
        return null;
    }

    return array(
        'homes' => array_values($homes),
        'words' => array(
            'save'  => lang('Save as a draft post'),
            'where' => lang('Where'),
            'title' => lang('Title'),
            'line'  => lang('The post is saved as a draft: nothing goes live. It is published only from its own screen.'),
            'go'    => lang('Save as a draft'),
            'done'  => lang('Saved as a draft post.'),
            'open'  => lang('Open the post'),
        ),
    );
}

/**
 * "Save as a draft post" of a document card: the document written in one
 * of the reader's homes by draft_post's writer, as the reader, never live.
 *
 * @param array  $viewer  ws_viewer()
 * @param int    $home_id
 * @param string $title
 * @param string $text    the document's Markdown
 * @return array ok, post (id, title, home, url), removed; or ok false, error
 */
function ws_ai_posts_document_draft($viewer, $home_id, $title, $text)
{
    if (trim((string) $text) === '') {
        return array('ok' => false, 'error' => lang('The document is empty.'));
    }

    if (!function_exists('ws_ai_app') || !ws_ai_app()) {
        return array('ok' => false, 'error' => lang('Pinegrap AI is not set up on this site.'));
    }

    $all = ws_ai_posts_all_homes($viewer, true);

    if ($all['error'] !== '') {
        return array('ok' => false, 'error' => lang('You may not add posts there.'));
    }

    $home = $all['homes'][(int) $home_id] ?? null;
    $values = $home ? ws_ai_posts_document_values($home['__fields'], $title, $text) : null;

    if ($values === null) {
        return array('ok' => false, 'error' => lang('That place for posts is not one you may write in.'));
    }

    $written = ws_ai_posts_save($viewer, $all['caller'], $home, $values);

    if (!empty($written['error'])) {
        return array('ok' => false, 'error' => lang('The draft was not saved.'));
    }

    return array('ok' => true, 'post' => $written['post'], 'removed' => $written['removed']);
}
