<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready instructions of the flow box "Complete with an
 * assistant" (the menu "Ready instructions" over its instruction) and the
 * nine flow templates built on the box, the gallery's group "Ready flows
 * with an assistant". Each template hands one job to the assistant the
 * person may use, at "Proposes" in the areas the job needs and "Reads" in
 * the rest, and reports to the channel the setup asks for.
 *
 * A template is offered only while its job can be done on the site: the
 * box is there, an assistant may do the job, each area it proposes in is
 * ready (ws_assist_area_rows()), and the records it goes through are a
 * source the person may walk (ws_assist_sources()).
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
 * The ready instructions, in the menu's order: a sign, the words of the
 * menu row, the text written into the instruction, and what the text needs.
 * General texts that name no site. A text that speaks of one record ("the
 * post", "the comment") needs a job "Over a list" whose records hand it
 * over: `records` says so and `suits` names the source that fits it, shown
 * under its row ("Over a list: …"). Pure but for the words.
 *
 * @return array[] key, icon, label, text, records (bool), suits ('' when
 *                 the text needs no list)
 */
function ws_assist_ready_instructions()
{
    $item = function ($key, $icon, $label, $text, $suits = '') {
        return array('key' => $key, 'icon' => $icon, 'label' => $label, 'text' => $text, 'records' => ($suits !== ''), 'suits' => $suits);
    };

    return array(
        $item('post', 'bi-journal-text', lang('Update a blog post'),
            lang('Read the post. Where its information is out of date, update it from its sources and write the date of the source at its end. Where you are not sure, change nothing and ask a question.'),
            lang('a blog or a collection')),
        $item('translation', 'bi-translate', lang('Write the missing translation'),
            lang('Write the translation of each text that has none in the chosen languages. Keep the meaning, the tone and the names as they are; leave a text you cannot translate well with a question.')),
        $item('seo', 'bi-search', lang('Correct the SEO title and description'),
            lang('Correct the page\'s search title and description: a title of at most 60 characters and a description of at most 160 that say what the page is about. Change nothing else.'),
            lang('Pages with SEO problems')),
        $item('reply', 'bi-chat-left-text', lang('Draft a reply to a comment'),
            lang('Read the comment and draft a short, polite reply that answers it. Promise nothing you cannot keep; a person approves the reply before it is published.'),
            lang('Comments')),
        $item('redirect', 'bi-signpost', lang('Propose a redirect for an address not found'),
            lang('Find the page of the site closest to the address not found and propose a redirect to it. When no page fits, propose nothing and say why.'),
            lang('Addresses not found')),
    );
}

/**
 * Whether an instruction is still a ready text as written that needs the
 * records of a list (ws_assist_ready_instructions()). Pure.
 *
 * @param string  $instruction
 * @param array[] $ready ws_assist_ready_instructions()
 * @return bool
 */
function ws_assist_ready_needs_records($instruction, $ready)
{
    $text = trim((string) $instruction);

    foreach ((array) $ready as $item) {
        if (!empty($item['records']) && ($text !== '') && (trim((string) $item['text']) === $text)) {
            return true;
        }
    }

    return false;
}

/**
 * The first source of the list that has what a job needs. Pure.
 *
 * @param array $sources key => collection, review, translation (bool each)
 * @param array $needs   the parts that must be true, and a form only: form
 * @return string the source's key, '' for none
 */
function ws_assist_ready_source($sources, $needs)
{
    foreach ((array) $sources as $key => $source) {
        if (in_array('form', $needs, true) && (strpos((string) $key, 'form:') !== 0)) {
            continue;
        }

        foreach ($needs as $need) {
            if (($need !== 'form') && empty($source[$need])) {
                continue 2;
            }
        }

        return (string) $key;
    }

    return '';
}

/**
 * The templates with the box, as ws_flow_templates() builds its own
 * (ws_flow_template_build()). Pure: what it knows comes in $fill.
 *
 * @param array $fill ws_flow_templates()'s, with assist: null while the box
 *                    is not offered, else assistant (the request key of the
 *                    assistant the job goes to), areas (keys of the ready
 *                    areas), sources (key => collection, review,
 *                    translation: what the person may walk), products (the
 *                    person reads products)
 * @param array $days today, tomorrow, monday, month (the first of next
 *                    month), each YYYY-MM-DD
 * @return array[] the templates' specs
 */
function ws_flow_templates_assist($fill, $days)
{
    $assist = $fill['assist'] ?? null;

    if (!is_array($assist) || ((string) ($assist['assistant'] ?? '') === '') || !function_exists('ws_step_assist_normalize')) {
        return array();
    }

    $me = (int) ($fill['me'] ?? 0);
    $channel = (int) ($fill['channel'] ?? 0);
    $email = (string) ($fill['email'] ?? '');
    $events = (array) ($fill['events'] ?? array());
    $ready = (array) ($assist['areas'] ?? array());
    $sources = (array) ($assist['sources'] ?? array());
    $text = array_column(ws_assist_ready_instructions(), 'text', 'key');

    // The box: the areas it proposes in at "Proposes", every other area
    // "Reads"; a list goes through its source with its filters.
    $box = function ($instruction, $proposes, $source = '', $filters = array()) use ($assist, $channel) {
        $areas = array();

        foreach (array_keys(ws_assist_area_rows()) as $key) {
            $areas[$key] = in_array($key, $proposes, true) ? 'propose' : 'read';
        }

        return array('kind' => 'assist', 'config' => ws_step_assist_normalize(array(
            'assistant'     => (string) $assist['assistant'],
            'mode'          => ($source !== '') ? 'list' : 'single',
            'instruction'   => $instruction,
            'channel_id'    => $channel,
            'source'        => $source,
            'filters'       => $filters,
            'areas'         => $areas,
            'quiet_nothing' => true,
        )), 'setting' => array('channel', 'channel_id'));
    };

    // Ready while each area it proposes in is ready on the site.
    $areas_ready = function ($keys) use ($ready) {
        return array_diff($keys, $ready) === array();
    };

    // A picture goes on where the box may make things (assist_making.php).
    $pictures = in_array('makes', $ready, true) ? array('makes') : array();
    $with = function ($instruction, $sentence) use ($pictures) {
        return $pictures ? $instruction . ' ' . $sentence : $instruction;
    };

    $start = function ($date, $time, $repeat, $days = array()) {
        return array('kind' => 'schedule', 'config' => array('date' => $date, 'time' => $time, 'repeat' => $repeat, 'every' => 1, 'days' => $days, 'until' => ''),
            'setting' => array('time', 'time'));
    };

    // The summary of what the job did: by e-mail to the person, else a word.
    $summary = function ($subject) use ($email, $me) {
        return ($email !== '')
            ? array('kind' => 'email', 'config' => array('to' => $email, 'subject' => $subject, 'body' => '{{node.job.summary}}'), 'setting' => array('address', 'to'))
            : array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => '{{node.job.summary}}'), 'setting' => array('person', 'user_ids'));
    };

    $blog = ws_assist_ready_source($sources, array('form', 'collection', 'review'));
    $blog_translated = ws_assist_ready_source($sources, array('form', 'collection', 'translation'));
    $pages_translated = !empty($sources['page']['translation']) ? 'page' : '';
    $out = array();

    // Every working morning the posts of a blog whose review date has come.
    if (($blog !== '') && $areas_ready(array('records'))) {
        $out[] = array('key' => 'assist_blog_upkeep', 'category' => 'assist', 'icon' => 'bi-journal-check',
            'title' => lang('Daily blog upkeep'),
            'help' => lang('Updates the posts whose review date has come and sends a summary.'),
            'boxes' => array(
                'start' => $start($days['tomorrow'], '09:00', 'workdays'),
                'job'   => $box($with($text['post'], lang('Where the post has no picture, choose a free photo that fits it and put it on the post.')), array_merge(array('records'), $pictures), $blog, array(array('kind' => 'review_due'))),
                'sum'   => $summary(lang('Daily blog upkeep')),
            ),
            'edges' => array(array('start', 'job', 'next'), array('job', 'sum', 'changed')));
    }

    // Once a week the texts of pages with no translation in a language.
    if (($pages_translated !== '') && $areas_ready(array('translations'))) {
        $out[] = array('key' => 'assist_translations', 'category' => 'assist', 'icon' => 'bi-translate',
            'title' => lang('Complete missing translations'),
            'help' => lang('Writes the missing texts in the chosen languages.'),
            'boxes' => array(
                'start' => $start($days['monday'], '09:00', 'weekly', array(1)),
                'job'   => $box($text['translation'], array('translations'), $pages_translated, array(array('kind' => 'translation_missing'))),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    // Each day the posts that came on the site since the flow was published
    // are translated, and their titles go to the channel. The catalogue has no event for a
    // published record, so the start is a time of day.
    if (($blog_translated !== '') && $areas_ready(array('translations'))) {
        $out[] = array('key' => 'assist_translate_announce', 'category' => 'assist', 'icon' => 'bi-megaphone',
            'title' => lang('Translate and announce a new post'),
            'help' => lang('Translates each new post and writes its title to the channel.'),
            'boxes' => array(
                'start' => $start($days['tomorrow'], '10:00', 'daily'),
                'job'   => $box($text['translation'], array('translations'), $blog_translated,
                    array(array('kind' => 'new'), array('kind' => 'translation_missing'))),
                'tell'  => array('kind' => 'post', 'config' => array('channel_id' => $channel, 'body' => lang('New on the blog: {{node.job.titles}}')),
                    'setting' => array('channel', 'channel_id')),
            ),
            'edges' => array(array('start', 'job', 'next'), array('job', 'tell', 'changed')));
    }

    // Once a week the pages whose search title or description is missing
    // or too long.
    if (isset($sources['seo']) && $areas_ready(array('page_info'))) {
        $out[] = array('key' => 'assist_seo_weekly', 'category' => 'assist', 'icon' => 'bi-search',
            'title' => lang('Weekly SEO correction'),
            'help' => lang('Corrects missing or long titles and descriptions.'),
            'boxes' => array(
                'start' => $start($days['monday'], '10:00', 'weekly', array(1)),
                'job'   => $box($text['seo'], array('page_info'), 'seo'),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    // Every hour the comments nobody answered: a reply proposed, published
    // once a person approves it. The catalogue has no event for a new
    // comment, so the start is a time.
    if (isset($sources['comments']) && $areas_ready(array('comments'))) {
        $out[] = array('key' => 'assist_comment_replies', 'category' => 'assist', 'icon' => 'bi-chat-dots',
            'title' => lang('Reply drafts for comments'),
            'help' => lang('Proposes a reply to new comments; it is published once approved.'),
            'boxes' => array(
                'start' => $start($days['today'], '09:00', 'hourly'),
                'job'   => $box($text['reply'], array('comments'), 'comments', array(array('kind' => 'unanswered'))),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    // Once a week the addresses visitors asked for and did not find.
    if (isset($sources['not_found']) && $areas_ready(array('redirects'))) {
        $out[] = array('key' => 'assist_not_found', 'category' => 'assist', 'icon' => 'bi-signpost',
            'title' => lang('Addresses not found'),
            'help' => lang('Proposes redirects from the list of addresses not found.'),
            'boxes' => array(
                'start' => $start($days['monday'], '11:00', 'weekly', array(1)),
                'job'   => $box($text['redirect'], array('redirects'), 'not_found', array(array('kind' => 'asked'))),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    // Started by hand with an event's details in the instruction: a
    // registration form, then a draft page from the box's template page
    // showing it (assist_page_new.php).
    if ($areas_ready(array('form_new', 'page_new'))) {
        $out[] = array('key' => 'assist_event_page', 'category' => 'assist', 'icon' => 'bi-ui-checks',
            'title' => lang('Event form and page'),
            'help' => lang('Prepares a form and a draft page from the information given.'),
            'boxes' => array(
                'start' => array('kind' => 'manual', 'config' => array('subject' => '')),
                'job'   => $box($with(lang('The event: write its name, date, place and programme here before you start the flow. Propose a registration form for it with the fields it needs, and a new page from the template page with the event\'s words in its text places. Where the event\'s form is made already, the page shows it.'),
                    lang('Where the template page has a picture, choose a free photo that fits the event and put it there.')), array_merge(array('form_new', 'page_new'), $pictures)),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    // Once a month one job finds the products with a missing or short
    // description and writes one.
    if (!empty($assist['products']) && $areas_ready(array('products'))) {
        $out[] = array('key' => 'assist_product_texts', 'category' => 'assist', 'icon' => 'bi-bag',
            'title' => lang('Refresh product descriptions'),
            'help' => lang('Writes a description for products whose description is missing or short.'),
            'boxes' => array(
                'start' => $start($days['month'], '09:00', 'monthly'),
                'job'   => $box(lang('Find the products whose description is missing or shorter than two sentences, at most 20 of them. For each, write a description of two or three sentences from its name, its details and its group. Invent no feature it does not have.'),
                    array('products')),
                'sum'   => $summary(lang('Refresh product descriptions')),
            ),
            'edges' => array(array('start', 'job', 'next'), array('job', 'sum', 'changed')));
    }

    // A page or a collection record whose review date has come (the event
    // is announced for both): its words looked at, its next review date
    // set. A record's words are in the area of records, a page's in page
    // text.
    if (in_array('content.review_due', $events, true) && $areas_ready(array('page_text', 'records', 'review_dates'))) {
        $out[] = array('key' => 'assist_page_review', 'category' => 'assist', 'icon' => 'bi-calendar-check',
            'title' => lang('Page review day'),
            'help' => lang('Looks at the page whose date has come and sets the next date.'),
            'boxes' => array(
                'start' => array('kind' => 'event', 'config' => array('event' => 'content.review_due', 'page_id' => 0, 'status' => '', 'channel_id' => 0)),
                'job'   => $box(lang('Read {{trigger.name}}, whose review date has come. Where its words are out of date, propose the corrected words. Then propose its next review date, six months from today.'),
                    array('page_text', 'records', 'review_dates')),
            ),
            'edges' => array(array('start', 'job', 'next')));
    }

    return $out;
}

/**
 * What the templates with the box need to know of the site and the
 * person: null while the box is not offered to them (no jobs' tables, the
 * site's jobs off or "Reads" at most, a role the site leaves out), else
 * the assistant the job goes to (Pinegrap AI first, else the first the
 * person may use; '' for none), the ready areas, the sources the person
 * may walk and whether they read products.
 *
 * @param array $viewer
 * @return array|null see ws_flow_templates_assist()
 */
function ws_flow_templates_assist_fill($viewer)
{
    if (!function_exists('ws_step_assist_form') || !function_exists('ws_assist_ready') || !ws_assist_ready() || !ws_assist_site_builder($viewer)) {
        return null;
    }

    $site = ws_assist_site_settings();

    if (empty($site['on']) || ((string) $site['ceiling'] === 'read')) {
        return null;
    }

    $assistant = '';

    foreach (ws_step_assist_assistants($viewer) as $key => $item) {
        if ((string) $item['off'] === '' && (($assistant === '') || ($key === 'ai'))) {
            $assistant = (string) $key;
        }
    }

    $sources = array();
    // Records are translated only where a page's list includes them.
    $translated = array();

    if (ws_assist_tr_languages() !== array()) {
        pg_tr_load();
        $translated = array_map('intval', pg_tr_record_forms());
    }

    foreach (ws_assist_sources($viewer) as $key => $source) {
        $sources[$key] = array(
            'collection'  => !empty($source['collection']),
            'review'      => (string) ($source['review'] ?? '') !== '',
            'translation' => ((string) ($source['translation'] ?? '') !== '') && (empty($source['form']) || in_array((int) $source['form'], $translated, true)),
        );
    }

    return array(
        'assistant' => $assistant,
        'areas'     => array_keys(array_filter(ws_assist_area_rows(), function ($row) { return !empty($row['ready']); })),
        'sources'   => $sources,
        'products'  => isset(ws_ref_types($viewer)['product']),
    );
}
