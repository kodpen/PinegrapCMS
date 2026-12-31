<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the job of a "Complete with an assistant" flow box reads
 * besides records: a message's file and picture, the modules, the reports,
 * the site's own lists, posts, flows and their runs, e-mails and messages.
 * The tools are the assistant windows' own; here each is put under the area
 * of the box's Permissions tab that holds what it reads, passes the job's
 * gate and leaves a line in the job record. Loaded where a job's tools are
 * drawn up or run, not with the module.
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
 * The reading tools with what each reads: a tool without kinds is one
 * reading, one with kinds is a reading for each. A reading names its area
 * (ws_assist_area_rows()), or, where no area holds it, "own:" and what it
 * is about: that is read with nothing but the rights of who the flow runs
 * for, and the job record says so. Pure.
 *
 * @return array tool => area, or kind => area
 */
function ws_assist_reading_rows()
{
    $of = function ($groups) {
        $out = array();

        foreach ($groups as $area => $kinds) {
            $out += array_fill_keys($kinds, $area);
        }

        return $out;
    };

    return array(
        'read_file'              => 'files',
        'view_image'             => 'files',
        // The duty "Mend the pages" alone (page_mending.php).
        'read_stuck_pages'       => 'page_design',
        'find_post_homes'        => 'records',
        'read_posts'             => 'records',
        'read_page_as_visitor'   => 'page_info',
        'read_flow'              => 'workspace',
        'read_flow_runs'         => 'workspace',
        'list_mail'              => 'workspace',
        'read_mail_conversation' => 'workspace',
        'search_messages'        => 'workspace',
        'read_module'            => $of(array(
            'translations'   => array('languages', 'translation_progress', 'translation_strings', 'glossary', 'translation_updates'),
            'records'        => array('forms', 'form_fields', 'form_submissions', 'submission_replies', 'submission_revisions', 'form_record_view', 'application_programmes', 'application_entries'),
            'workspace'      => array('calendars', 'calendar_events', 'calendar_locations', 'plan_items', 'task_parts', 'task_bin', 'board_parts', 'board_file', 'memory',
                'my_day', 'time_entries', 'decisions', 'plan_board', 'departments', 'commands', 'meeting_link'),
            'own:accounting' => array('accounts', 'account_transactions', 'invoices', 'invoice_recurrences', 'waybills', 'quotes', 'purchase_orders', 'expenses', 'expense_categories',
                'stock_levels', 'stock_moves', 'stock_plan', 'makes', 'stock_counts', 'order_profit', 'quote_templates', 'profitability', 'receipts', 'cash_accounts', 'cheques'),
            'own:bookings'   => array('event_reservations', 'bookings', 'booking_times', 'booking_rooms', 'booking_room_day', 'booking_services'),
            'own:volunteers' => array('volunteer_programmes', 'volunteer_shifts', 'volunteer_hours'),
            'own:campaigns'  => array('campaigns', 'campaign_recipients', 'sms_campaigns', 'campaign_profiles'),
        )),
        'read_site'              => $of(array(
            'page_info'      => array('pages', 'site_content', 'folders', 'menus'),
            'redirects'      => array('short_links'),
            'comments'       => array('comments'),
            'files'          => array('files', 'artifacts'),
            'products'       => array('products', 'products_picture_no_text', 'product_groups', 'product_attributes', 'inventory', 'inventory_moves', 'inventory_locations', 'supplier_feeds', 'offers'),
            'own:orders'     => array('orders', 'returns', 'withdrawals', 'order_proofs', 'pick_waves', 'shipment_problems', 'cart_quotes', 'commissions', 'recurring_commissions', 'gift_cards'),
            'own:store'      => array('shipping_methods', 'zones', 'tax_zones', 'countries', 'currencies', 'markets', 'arrival_dates', 'ship_date_adjustments', 'referral_sources', 'verified_addresses'),
        )),
        'read_report'            => $of(array(
            'page_info'      => array('visitors', 'traffic', 'search', 'top_content', 'page_clicks', 'page', 'vitals', 'seo_issues'),
            'redirects'      => array('not_found'),
            'own:orders'     => array('sales', 'products_sold', 'cart_recovery', 'customer_value', 'delivery', 'lead_sources'),
            'own:accounting' => array('aging', 'vat', 'profit', 'cash_flow', 'erp_dashboard', 'cash_forecast'),
        )),
        // Only the kinds the box names (watch_reads.php).
        'read_watch'             => $of(array(
            'own:watch'      => array('site_alerts', 'firewall_counts', 'backup_state', 'missing_pages', 'scheduled_jobs', 'sign_in_counts', 'file_integrity', 'update_state', 'orders_waiting'),
        )),
    );
}

/**
 * What a reading reads: its area, or '' with what it is about where no
 * area holds it. A kind without a row is in no area. Null for a tool that
 * is no reading tool. Pure.
 *
 * @param string $tool
 * @param string $kind the tool's kind, '' for a tool without kinds
 * @return array|null area, about
 */
function ws_assist_reading_of($tool, $kind = '')
{
    $rows = ws_assist_reading_rows();

    if (!isset($rows[(string) $tool])) {
        return null;
    }

    $area = is_array($rows[$tool]) ? (string) ($rows[$tool][(string) $kind] ?? 'own:') : (string) $rows[$tool];

    return (strpos($area, 'own:') === 0) ? array('area' => '', 'about' => substr($area, 4)) : array('area' => $area, 'about' => '');
}

/**
 * What the gate is told of a reading in no area beside its empty area: the
 * kind, where a permission names it by itself (what the site watches,
 * "own:watch"); nothing for any other, which holds more than one name says.
 * Pure.
 *
 * @param array|null $of   ws_assist_reading_of()
 * @param string     $kind
 * @return string[]
 */
function ws_assist_reading_watched($of, $kind)
{
    return ($of && ($of['about'] === 'watch') && ((string) $kind !== '')) ? array((string) $kind) : array();
}

/**
 * The name of the argument a reading tool's kind is given in, '' for a tool
 * without kinds. Pure.
 *
 * @param string $tool
 * @return string
 */
function ws_assist_reading_argument($tool)
{
    $names = array('read_module' => 'kind', 'read_site' => 'kind', 'read_report' => 'report', 'read_watch' => 'kind');

    return $names[(string) $tool] ?? '';
}

/**
 * The groups load_tools and an instruction's words call the reading tools
 * in (named: the tools load_tools tells of, where not all). The words are
 * narrower than the windows' (ws_ai_tool_groups()): most
 * instructions speak of pages, posts, products or forms as the records the
 * job already reads with its own tools, and only what those cannot read is
 * called for. Every other tool of a job is always given. Pure.
 *
 * @return array key => tools, words, about
 */
function ws_assist_reading_groups()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_live.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');

    return array(
        'module' => array(
            'tools' => array('read_module'),
            'about' => 'accounting, calendars, bookings, submissions, translations, campaigns',
            'words' => array('cari hesap', 'fatura', 'invoice', 'muhasebe', 'accounting', 'gider', 'expense', 'takvim', 'calendar', 'randevu', 'booking', 'appointment',
                'kampanya', 'campaign', 'gönüllü', 'volunteer', 'sözlük', 'glossary'),
        ),
        'report' => array(
            'tools' => array('read_report'),
            'about' => 'figures',
            'words' => array('rapor', 'report', 'ziyaretçi', 'visitor', 'trafik', 'traffic', 'satışlar', 'sales', 'ciro', 'revenue', 'kâr', 'profit', 'istatistik', 'statistic', 'analiz', 'analytic',
                'performans', 'performance', 'dönüşüm oran', 'conversion', 'arama terim', 'search term', 'vitals'),
        ),
        // With read_page_as_visitor (ai_drawn_page.php): a job is about pages
        // often, so its words name the visitor, not the page.
        'site' => array(
            'tools' => array('read_site', 'read_page_as_visitor'),
            'named' => array('read_site'),
            'about' => 'store, content, visitor view',
            'words' => array('ziyaretçi gözüyle', 'ziyaretçi olarak', 'ziyaretçinin gördüğü', 'as a visitor', 'visitors see', 'visitor sees',
                'envanter', 'inventory', 'hediye kart', 'gift card', 'komisyon', 'commission', 'kısa link', 'short link', 'kargo yöntem', 'shipping method'),
        ),
        'web' => array(
            'tools' => array('search_web', 'read_web_page'),
            'named' => array('search_web'),
            'about' => 'the web',
            'words' => array('internet', 'web\'de', 'webde', 'araştır', 'search the web', 'on the web', 'research', 'haberler', 'the news', 'güncel', 'latest'),
        ),
        'watch' => array(
            'tools' => array('read_watch'),
            'about' => 'the site\'s health',
            'words' => array('uyarı', 'alert', 'güvenlik duvar', 'firewall', 'yedek', 'backup', 'bulunamayan sayfa', 'missing page', 'zamanlanmış', 'scheduled', 'siteyi izle', 'watch the site',
                // Only a job that may read who waits (orders_waiting) is offered the tool.
                'sipariş', 'orders'),
        ),
        'stuck' => array(
            'tools' => array('read_stuck_pages'),
            'about' => 'where visitors get stuck',
            'words' => array('takıldı', 'takılı', 'get stuck', 'sayfaları onar', 'mend the pages'),
        ),
        'mail' => array(
            'tools' => array('list_mail', 'read_mail_conversation'),
            'named' => array('list_mail'),
            'about' => 'e-mails',
            'words' => ws_ai_mail_words(true),
        ),
        'messages' => array(
            'tools' => array('search_messages'),
            'about' => 'channels',
            'words' => array('mesajlar', 'messages', 'kanalda', 'kanalın', 'in the channel'),
        ),
        'post' => array(
            'tools' => array('find_post_homes', 'read_posts', 'draft_post'),
            'named' => array('draft_post'),
            'about' => 'posts',
            'words' => array('taslak yaz', 'taslağını yaz', 'draft post', 'draft of a post', 'koleksiyon', 'collection', 'diğer yazı', 'other posts', 'önceki yazı', 'earlier posts', 'son yazı', 'latest posts'),
        ),
        'flow' => array(
            'tools' => array('read_flow', 'read_flow_runs'),
            'named' => array('read_flow'),
            'about' => 'flows',
            'words' => array('akışın', 'akışlar', 'this flow', 'flow run', 'flows', 'otomasyon', 'automation'),
        ),
        'file' => array(
            'tools' => array('read_file', 'view_image'),
            'named' => array('read_file'),
            'about' => 'of a message',
            'words' => array('dosyayı', 'dosyası', 'dosyada', ' ekli ', ' ekte', 'pdf', 'excel', 'attach', 'spreadsheet', 'ekran görüntü', 'screenshot'),
        ),
        // assist_making.php
        'make' => array(
            'tools' => array('find_photos', 'draw_picture', 'draw_canvas', 'read_canvas', 'edit_canvas'),
            // Nothing is there to read or edit before one is drawn.
            'named' => array('find_photos', 'draw_picture', 'draw_canvas'),
            'about' => 'pictures and designs',
            // Words of making one: a job that writes pictures' descriptions
            // does not pay for the drawing tools.
            'words' => array('fotoğraf seç', 'fotoğraf bul', 'görsel çiz', 'görsel hazırla', 'görsel oluştur', 'görseli hazırla', 'görseli oluştur', 'resim çiz', 'resmi çiz',
                'tasarla', 'tasarım hazırla', 'tasarım yap', 'afiş', 'kapak görsel', 'banner', 'poster', 'draw a', 'choose a photo', 'pick a photo', 'find a photo', 'free photo',
                'make a picture', 'create an image', 'make a design', 'create a design', 'cover image', 'cover picture', 'canvas'),
        ),
        'document' => array(
            'tools' => array('write_document'),
            'about' => '',
            'words' => array('belge yaz', 'belge hazırla', 'doküman', 'rapor yaz', 'raporu yaz', 'rapor hazırla', 'bir mektup', 'a document', 'write a report', 'a letter'),
        ),
        // assist_work.php
        'task' => array(
            'tools' => array('propose_task', 'add_task_note'),
            'named' => array('propose_task'),
            'about' => '',
            'words' => array('görev aç', 'görev oluştur', 'görev ekle', 'görev ver', 'göreve not', 'open a task', 'create a task', 'add a task', 'a task for', 'tasks for', 'note on the task'),
        ),
        // assist_bulk.php
        'bulk' => array(
            'tools' => array('propose_bulk_change'),
            'about' => '',
            'words' => array('toplu', 'hepsinin', 'hepsini', 'tüm ürün', 'bütün ürün', 'tüm görev', 'tüm sayfa', 'in bulk', 'all products', 'every product', 'all tasks', 'all pages', 'all of them'),
        ),
        'schedule' => array(
            'tools' => array('propose_scheduled_action'),
            'about' => '',
            'words' => array('zamanlanmış', 'zamanlı işlem', 'scheduled action', 'hatırlatma kur', 'set a reminder'),
        ),
        // assist_design.php. Its words name a page's design: a job on a page's
        // words or details has tools of its own.
        'design' => array(
            'tools' => array_keys(ws_assist_design_tool_kinds()),
            // One name brings them all, so the first step stays small.
            'named' => array('read_page'),
            'about' => 'a page\'s design',
            'words' => array('sayfa tasarım', 'sayfanın tasarım', 'sayfanın düzen', 'sayfa düzen', 'sayfanın görünüm', 'sayfayı yeniden tasarla', 'sayfaya bölüm', 'bölüm ekle', 'görsel tasarımcı',
                'page design', 'page\'s design', 'design of the page', 'page layout', 'layout of the page', 'look of the page', 'redesign the page', 'a section', 'visual design'),
        ),
        // assist_live.php
        'live_page' => array(
            'tools' => ws_assist_live_names(),
            'named' => array('make_live_page'),
            'about' => '',
            'words' => array('canlı sayfa', 'live page', 'interaktif', 'interactive', 'hesaplayıcı', 'calculator', 'dashboard'),
        ),
        // assist_drawing.php, given only where the site draws in 3D.
        'drawing3d' => array(
            'tools' => array('read_3d_guide', 'draw_3d'),
            'about' => '3D for a design',
            'words' => array('3d', '3-d', '3 d ', '3 boyut', '3-boyut', 'üç boyut', 'uc boyut', 'three-dimension', 'three dimension', 'dreidimension'),
        ),
    );
}

/**
 * The request as the windows' readers take it. They are offered to no job,
 * as a job's reading passes its own gate first; once it has, the reader
 * asks the rights of who the flow runs for, as in a window.
 *
 * @param array $row ws_ai_requests, with assist_job_id
 * @return array
 */
function ws_assist_reading_row($row)
{
    return array('assist_job_id' => 0) + (array) $row;
}

/**
 * What of a tool's kinds the job may read now: those the reader offers
 * whose area is not off. Each area is asked once.
 *
 * @param array    $job
 * @param string   $tool
 * @param string[] $kinds
 * @return string[]
 */
function ws_assist_reading_kinds($job, $tool, $kinds)
{
    $open = array();
    $out = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    foreach ((array) $kinds as $kind) {
        if (ws_keeper_job_is($job) && ws_keeper_reading_not($tool, $kind)) {
            continue;
        }

        $of = ws_assist_reading_of($tool, $kind);
        $watched = ws_assist_reading_watched($of, $kind);
        $asked = $of['area'] . ':' . implode('', $watched);
        $open[$asked] = $open[$asked] ?? (ws_assist_gate($job, '', 'read', 0, $watched, $of['area']) !== 'off');

        if ($open[$asked]) {
            $out[] = $kind;
        }
    }

    return $out;
}

/**
 * The reading tools of a job, each past the job's gate and the reader's own
 * conditions; a tool whose every kind is off is not given.
 *
 * @param array $row   the request
 * @param array $job
 * @param array $actor who the flow runs for, ws_ai_viewer()
 * @return array[]
 */
function ws_assist_reading_tools($row, $job, $actor)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');

    $tool = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => $description,
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required),
        ));
    };
    $asked = ws_assist_reading_row($row);
    $tools = array(ws_ai_file_tool($tool));

    if (ws_ai_vision()) {
        $tools[] = ws_ai_view_image_tool($tool);
    }

    $tools = array_merge(
        $tools,
        ws_ai_module_reads_tools($tool, ws_assist_reading_kinds($job, 'read_module', ws_ai_module_reads_offered($asked, $actor))),
        ws_report_ai_tools($tool, ws_assist_reading_kinds($job, 'read_report', ws_report_ai_offered($asked, $actor))),
        ws_ai_reads_tools($tool, ws_assist_reading_kinds($job, 'read_site', ws_ai_reads_offered($asked, $actor))),
        ws_watch_tools($tool, ws_assist_reading_kinds($job, 'read_watch', ws_watch_offered($job, ws_assist_job_settings($job)['reads'] ?? array(), $actor))),
        ws_mend_tools($tool, ws_mend_job_duty($job)),
        ws_ai_posts_tools($tool, $asked, $actor),
        array(ws_ai_drawn_page_tool($tool)),
        ws_mail_ai_offered($asked, $actor) ? ws_mail_ai_tools($tool) : array(),
        ws_search_ai_offered($asked, $actor) ? ws_search_ai_tools($tool) : array(),
        ws_runs_ai_tools($tool, ws_runs_ai_flows_offered($asked, $actor), false)
    );

    if (ws_flows_ready() && ws_can_schedule($actor)) {
        $tools[] = ws_runs_ai_flow_tool($tool);
    }

    // draft_post comes with the posts' tools and is no reading; a tool with
    // kinds had each of them asked above.
    $tools = array_values(array_filter($tools, function ($one) use ($job) {
        $name = (string) $one['function']['name'];
        $of = ws_assist_reading_of($name);

        return ($of !== null) && ((ws_assist_reading_argument($name) !== '') || (ws_assist_gate($job, '', 'read', 0, array(), $of['area']) !== 'off'));
    }));

    // The memory is the box's own choice, no area's (assistant_memory.php). A
    // job reads it and writes none of it: no person stands behind the turn.
    return array_merge($tools, array_values(array_filter(ws_assistant_memory_tools($tool, $row, $actor), function ($one) {
        return $one['function']['name'] === 'read_memory';
    })));
}

/**
 * The tools a step of a job is sent: its own always, the reading tools when
 * the instruction's words or load_tools called for them, and load_tools
 * naming the rest. Pure.
 *
 * @param array[] $tools ws_assist_job_tools()
 * @param array   $state request, tools_loaded
 * @return array[]
 */
function ws_assist_reading_pick($tools, $state)
{
    $groups = ws_assist_reading_groups();
    $called = ws_ai_tool_groups_called((string) ($state['request'] ?? ''), false, (array) ($state['tools_loaded'] ?? array()), $groups);
    $group_of = array();

    foreach ($groups as $key => $group) {
        $group_of += array_fill_keys($group['tools'], $key);
    }

    $offered = array();
    $left = array();

    foreach ((array) $tools as $tool) {
        $name = (string) ($tool['function']['name'] ?? '');

        if (!isset($group_of[$name]) || in_array($group_of[$name], $called, true)) {
            $offered[] = $tool;
        } else {
            $left[$group_of[$name]][] = $name;
        }
    }

    // A group's short list, but for a tool this job is not given.
    foreach ($left as $key => $names) {
        $left[$key] = array_values(array_intersect($groups[$key]['named'] ?? $names, $names)) ?: $names;
    }

    if (!empty($left)) {
        $offered[] = ws_ai_load_tools_tool($left, $groups);
    }

    return $offered;
}

/**
 * Runs a reading tool of a job: its gate first, then the windows' reader
 * with the rights of who the flow runs for. A refusal answers the model and
 * keeps a refused line, as any other of the job's; what is not theirs to
 * open the reader answers as if it were not there.
 *
 * @param array  $row   the request
 * @param array  $state by reference
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @param bool   $missing it reads a record that does not exist (ws_outside_words_missing()):
 *                        answered so, never read, as the job is not marked for it
 * @return array what the model is told
 */
function ws_assist_reading_run($row, &$state, $job, $name, $args, $missing = false)
{
    // The second pair of eyes looks at the proposals' records alone.
    if (ws_assist_second_is($row)) {
        return array('error' => 'There is no tool named ' . $name . ' in this job.');
    }

    $args = (array) $args;
    $argument = ws_assist_reading_argument($name);
    $kind = (($argument !== '') && is_scalar($args[$argument] ?? null)) ? strtolower(trim((string) $args[$argument])) : '';
    $of = ws_assist_reading_of($name, $kind);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    if ((ws_keeper_job_is($job) && ws_keeper_reading_not($name, $kind)) || (ws_assist_gate($job, '', 'read', 0, ws_assist_reading_watched($of, $kind), $of['area']) === 'off')) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'reading' => $kind, 'action' => 'read'));

        return array('error' => 'Outside the job\'s permission: this cannot be read in this job. Leave it and go on.');
    }

    if ($missing) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

        return array('error' => ws_outside_words_missing_said($job, $name, $args));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');

    // Read again: a person who left the team after the gate reads nothing.
    $actor = ws_ai_asker($row, ws_ai_viewer((int) $job['actor_id']));
    $asked = ws_assist_reading_row($row);

    if (!$actor) {
        return array('error' => 'The person the flow runs for is no longer a member of the workspace.');
    }

    switch ($name) {
        case 'read_file':
            $read = ws_ai_file_tool_run($asked, $state, $actor, $args);
            break;

        case 'view_image':
            $read = ws_ai_view_image_run($actor, $state, $args);
            break;

        case 'read_module':
            $read = ws_ai_rt_seen($state, ws_ai_pk_seen($state, ws_ai_module_reads_read($asked, $actor, $args)));
            break;

        case 'read_report':
            $read = ws_report_ai_read($asked, $actor, $state, $args);
            break;

        case 'read_site':
            $read = ws_ai_rt_seen($state, ws_ai_reads_read($asked, $actor, $args));
            break;

        case 'read_watch':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
            $read = ws_watch_read($actor, ws_watch_offered($job, ws_assist_job_settings($job)['reads'] ?? array(), $actor), $args);
            break;

        case 'read_stuck_pages':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
            $read = (ws_mend_job_duty($job) !== null) ? ws_mend_tool_read($job, date('Y-m-d')) : array('error' => 'There is no tool named ' . $name . ' in this job.');
            break;

        case 'find_post_homes':
        case 'read_posts':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
            $read = ws_content_look_tool_run($asked, $state, $name, $args, $actor);
            break;

        // The request itself, as its job tells who reads the answer.
        case 'read_page_as_visitor':
            $read = ws_ai_drawn_page_tool_run($row, $actor, $args, function ($page) use ($job) {
                return ws_assist_reading_page_held($job, $page);
            });
            break;

        case 'list_mail':
        case 'read_mail_conversation':
            $read = !ws_mail_ai_offered($asked, $actor) ? array('error' => 'E-mails cannot be read here.')
                : (($name === 'list_mail') ? ws_mail_ai_list($actor, $state, $args) : ws_mail_ai_read($actor, $state, $args));
            break;

        case 'search_messages':
            $read = ws_search_ai_offered($asked, $actor) ? ws_search_ai_messages($actor, $state, $args) : array('error' => 'Messages cannot be searched here.');
            break;

        case 'read_flow_runs':
            $read = ws_runs_ai_flows_offered($asked, $actor) ? ws_runs_ai_read_flow_runs($actor, $state, $args) : array('error' => 'Flow runs cannot be read here.');
            break;

        case 'read_flow':
            $read = ws_flow_ai_read($actor, $args, $state);
            break;

        default:
            $read = array('error' => 'There is no tool named ' . $name . ' in this job.');
    }

    if (empty($read['error'])) {
        ws_assist_reading_log($job, $name, $kind);
    }

    return $read;
}

/**
 * Why a job does not read a page as a visitor meets it, '' when it may: the
 * page has to be the job's to read as a record, and a draft or a page in the
 * Recycle Bin is met by no visitor. Its own draft neither: a drawn page holds
 * other people's words, after which the job publishes nothing. Who else reads the answer is asked by the
 * reader itself (ws_ai_drawn_page_refused()).
 *
 * @param array $job
 * @param array $page ws_ai_drawn_page_row()
 * @return string
 */
function ws_assist_reading_page_held($job, $page)
{
    $folder = (int) $page['page_folder'];

    if (pg_page_is_draft($folder) || pg_folder_binned($folder)) {
        return WS_AI_DRAWN_PAGE_NONE;
    }

    return (ws_assist_gate($job, 'page', 'read', (int) $page['page_id']) === 'off') ? 'Outside the job\'s permission: this page cannot be read in this job. Leave it and go on.' : '';
}

/**
 * One line of the job record for what a job read this way, however often it
 * read it: a list of a hundred records that looks at the same report each
 * time says it once, and no record's line is pushed out.
 *
 * @param array  $job
 * @param string $tool
 * @param string $kind
 */
function ws_assist_reading_log($job, $tool, $kind)
{
    foreach (ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")) as $line) {
        if (((string) $line['kind'] === 'looked') && ((string) ($line['values']['tool'] ?? '') === (string) $tool) && ((string) ($line['values']['reading'] ?? '') === (string) $kind)) {
            return;
        }
    }

    ws_assist_log((int) $job['id'], 'looked', array('tool' => (string) $tool, 'reading' => (string) $kind, 'by' => (int) $job['actor_id']));
}

/**
 * What a reading is called in the job record: what it is about and, where
 * an area holds it, that area. Pure but for lang().
 *
 * @param string $tool
 * @param string $kind
 * @return string
 */
function ws_assist_reading_label($tool, $kind)
{
    $of = ws_assist_reading_of($tool, $kind);
    $tools = array(
        'read_file'              => lang('A file in a message'),
        'view_image'             => lang('A picture in a message'),
        'find_post_homes'        => lang('Posts'),
        'read_posts'             => lang('Posts'),
        'read_page_as_visitor'   => lang('A page as a visitor sees it'),
        'read_flow'              => lang('Flows'),
        'read_flow_runs'         => lang('Flow runs'),
        'list_mail'              => lang('E-mails'),
        'read_mail_conversation' => lang('E-mails'),
        'search_messages'        => lang('Messages'),
        'read_live_page'         => lang('Live page'),
    );
    $about = array(
        'accounting' => lang('Accounting'),
        'bookings'   => lang('Bookings'),
        'volunteers' => lang('Volunteers'),
        'campaigns'  => lang('Campaigns'),
        'orders'     => lang('Orders and sales'),
        'store'      => lang('Store settings'),
        'watch'      => lang('The site\'s own watch'),
    );

    if (isset($tools[$tool])) {
        return $tools[$tool];
    }

    if ((string) $tool === 'search_records') {
        $types = ws_ref_types(array_fill_keys(array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars'), true));
        $kinds = array('all' => lang('All kinds'), 'comment' => lang('Comment'));

        return lang(array('string' => 'Search of records: {var:1}', 'vars' => (string) ($kinds[$kind] ?? ($types[$kind]['label'] ?? lang('Other')))));
    }

    if ((string) $tool === 'read_watch') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');

        return $about['watch'] . (isset(ws_watch_labels()[$kind]) ? ': ' . ws_watch_labels()[$kind] : '');
    }

    $name = ($of && ($of['area'] !== '')) ? (string) (ws_assist_areas()[$of['area']]['label'] ?? '') : (string) ($about[$of['about'] ?? ''] ?? '');
    $name = ($name !== '') ? $name : lang('Site records');

    return ((string) $tool === 'read_report') ? lang(array('string' => 'Reports: {var:1}', 'vars' => $name)) : $name;
}

/**
 * A reading's details in the job record: its name and, where no area of the
 * box holds it, with whose rights it was read. A watch reading is one the
 * box names, and the Site keeper's duties have no Permissions tab. Pure but
 * for lang().
 *
 * @param array  $values tool, reading, by
 * @param string $person who the flow runs for, '' when not known
 * @return string[]
 */
function ws_assist_reading_detail($values, $person)
{
    $tool = (string) ($values['tool'] ?? '');
    $kind = (string) ($values['reading'] ?? '');
    $of = ws_assist_reading_of($tool, $kind);
    $detail = array(ws_assist_reading_label($tool, $kind));

    if ($of && ($of['area'] === '') && ($tool !== 'read_watch') && !pg_user_id_is_keeper($values['by'] ?? 0)) {
        $detail[] = ($person !== '')
            ? lang(array('string' => 'in no area of the Permissions tab: read with the rights of {var:1}', 'vars' => $person))
            : lang('in no area of the Permissions tab');
    }

    return $detail;
}
