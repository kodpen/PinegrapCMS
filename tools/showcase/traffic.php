<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Showcase seed (tools/showcase/seed.php): visits and their summaries,
 * comments, form submissions, chats, site searches, missing addresses, the
 * firewall log, and the section "fresh" that fills the last hours.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How busy a day is against the busiest: a slow climb over the window,
// quieter weekends, a mild wave from month to month.
function sc_day_weight($days_back, $window)
{
    $time = strtotime('today') - ($days_back * 86400);
    $trend = 0.5 + 0.5 * (($window - $days_back) / $window);
    $weekend = ((int) date('N', $time) >= 6) ? 0.66 : 1.0;
    $wave = 1 + 0.15 * sin(($days_back / 30.0) * M_PI);

    return $trend * $weekend * $wave;
}

// The share of a day's visits that falls into an hour.
function sc_hour_shape($hour)
{
    return 0.16 + 0.9 * exp(-pow($hour - 13, 2) / 18) + 0.8 * exp(-pow($hour - 21, 2) / 10);
}

/**
 * Writes one raw visit.
 *
 * @param int  $start  when it began
 * @param bool $online true for a visit that is still on the site
 * @return void
 */
function sc_visit_write($start, $online = false)
{
    static $countries = null, $pairs = array(), $pages = null, $sources = null;

    if ($countries === null) {
        $countries = sc_data_countries();

        foreach ($countries as $code => $country) {
            $pairs[] = array($code, $country[0]);
        }

        $pages = sc_data_pages();
        $sources = array_map(function ($row) {
            return array($row, $row[6]);
        }, sc_data_sources());
    }

    $code = sc_weighted($pairs);
    $place = sc_pick($countries[$code][2]);
    $source = sc_weighted($sources);
    $views = sc_weighted(array(array(1, 34), array(2, 20), array(3, 14), array(4, 10), array(5, 8), array(7, 8), array(11, 6)));

    $agent = sc_weighted(array(
        array('Mozilla/5.0 (iPhone; CPU iPhone OS 19_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Mobile/15E148 Safari/604.1', 38),
        array('Mozilla/5.0 (Linux; Android 16; Pixel 10) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36', 18),
        array('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36', 24),
        array('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Safari/605.1.15', 14),
        array('Mozilla/5.0 (iPad; CPU OS 19_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Mobile/15E148 Safari/604.1', 6),
    ));

    // Of a hundred visits about six fill a cart, four reach checkout and
    // two or three pay.
    $roll = mt_rand(1, 1000);
    $created = ($roll <= 62);
    $checked = ($roll <= 38);
    $completed = ($roll <= 24);

    sc_insert('visitors', array(
        'http_referer'            => $source[0],
        'referring_host_name'     => $source[1],
        'referring_search_engine' => $source[2],
        'utm_source'              => $source[3],
        'utm_medium'              => $source[4],
        'utm_campaign'            => $source[5],
        'first_visit'             => sc_chance(64) ? 1 : 0,
        'landing_page_name'       => sc_weighted($pages),
        'page_views'              => $views,
        'custom_form_submitted'   => (mt_rand(1, 1000) <= 14) ? 1 : 0,
        'order_created'           => $created ? 1 : 0,
        'order_checked_out'       => $checked ? 1 : 0,
        'order_completed'         => $completed ? 1 : 0,
        'order_total'             => $completed ? sc_rand(1900, 26000) : 0,
        'city'                    => $place[0],
        'state'                   => $place[1],
        'country'                 => $code,
        'start_timestamp'         => $start,
        'stop_timestamp'          => $online ? (time() - sc_rand(5, 120)) : ($start + ($views - 1) * sc_rand(20, 140) + sc_rand(8, 60)),
        'ip_address'              => sc_rand(184549376, 3221225471),
        'currency_code'           => $countries[$code][1],
        'user_agent'              => $agent,
    ));
}

/**
 * Adds an hour's figures to the hourly rollups: the visits and views, and
 * the pages that were read.
 *
 * @param string $date
 * @param int    $hour
 * @param int    $visits
 * @return void
 */
function sc_hour_write($date, $hour, $visits)
{
    if ($visits <= 0) {
        return;
    }

    $views = (int) round($visits * (mt_rand(210, 380) / 100));

    sc_sql("INSERT INTO visitor_stats_hourly (stat_date, stat_hour, new_visitors, page_views)
        VALUES ('" . $date . "', " . (int) $hour . ", " . (int) $visits . ", " . $views . ")
        ON DUPLICATE KEY UPDATE new_visitors = new_visitors + " . (int) $visits . ", page_views = page_views + " . $views);

    $slices = min(5, max(1, (int) floor($views / 5)));
    $left = $views;

    for ($slice = 0; $slice < $slices; $slice++) {
        $name = sc_weighted(sc_data_pages());
        $share = ($slice === $slices - 1) ? $left : (int) max(1, round($views / $slices));
        $left -= $share;

        if ($share <= 0) {
            continue;
        }

        sc_sql("INSERT INTO visitor_content_hourly (bucket_key, stat_date, stat_hour, page_id, page_name, item_type, item_id, views)
            VALUES ('" . sha1($date . '|' . $hour . '|0|' . $name . '|0') . "', '" . $date . "', " . (int) $hour . ", 0, '" . e($name) . "', '', 0, " . $share . ")
            ON DUPLICATE KEY UPDATE views = views + " . $share);
    }
}

function sc_section_visitors()
{
    $window = 425;
    $raw_days = 90;
    $busiest = 310;
    $raw = 0;

    for ($back = $window; $back >= 1; $back--) {
        $date = date('Y-m-d', strtotime('today') - ($back * 86400));
        $day_visits = $busiest * sc_day_weight($back, $window);
        $shape_sum = 0;

        for ($hour = 0; $hour < 24; $hour++) {
            $shape_sum += sc_hour_shape($hour);
        }

        for ($hour = 0; $hour < 24; $hour++) {
            $visits = (int) max(0, round($day_visits * sc_hour_shape($hour) / $shape_sum + mt_rand(-1, 2)));

            sc_hour_write($date, $hour, $visits);

            // The daily summary is built from raw visits, so the days the
            // dashboard's periods reach get one row per visit.
            if ($back <= $raw_days) {
                for ($visit = 0; $visit < $visits; $visit++) {
                    sc_visit_write(strtotime($date) + ($hour * 3600) + mt_rand(0, 3599));
                    $raw++;
                }
            }
        }

        if (($back <= $raw_days) && function_exists('pg_visitor_summarize_day')) {
            pg_visitor_summarize_day($date);
        }
    }

    sc_say('  ' . $window . ' days of hourly figures, ' . $raw . ' visits over the last ' . $raw_days . ' days');

    return true;
}

function sc_section_site()
{
    $now = time();

    // Comments on the pages that take them; three still wait for approval,
    // without a publish date: the scheduled job publishes a waiting comment
    // whose date has come.
    $pages = db_values("SELECT page_id FROM page WHERE (comments = 1) AND (page_name NOT LIKE 'pgbin\\_%') ORDER BY page_id LIMIT 3");
    $comments = array(
        array('Hannah S.', 'Arrived in four days, packed with real care. The lamp looks even better than in the photos.', 5, 1),
        array('Marcus R.', 'Second order from the studio. Same quality, same quick delivery. Thank you.', 5, 1),
        array('Giulia B.', 'The colour is a shade lighter than on my screen, but I ended up liking it more.', 4, 1),
        array('Oliver C.', 'Good value. I would love to see this in a larger size.', 4, 1),
        array('Yuki T.', 'Bought it as a gift and it was a hit. The handwritten note was a lovely touch.', 5, 1),
        array('Camille L.', 'Do you ship to Canada as well? I could not find it in the shipping list.', 0, 0),
        array('Arjun M.', 'Great write-up. The part about customs forms saved me an afternoon.', 5, 0),
        array('Emma P.', 'Is the yearly membership refundable in the first month?', 0, 0),
    );

    if ($pages) {
        foreach ($comments as $position => $comment) {
            $time = $comment[3] ? ($now - sc_rand(3, 70) * 86400) : ($now - sc_rand(1, 40) * 3600);

            sc_insert('comments', array(
                'page_id' => (int) $pages[$position % count($pages)], 'item_id' => 0, 'item_type' => '', 'name' => $comment[0], 'message' => $comment[1],
                'published' => $comment[3], 'created_timestamp' => $time, 'last_modified_timestamp' => $time,
                'publish_date_and_time' => $comment[3] ? date('Y-m-d H:i:s', $time) : '0000-00-00 00:00:00', 'rating' => $comment[2],
            ));
        }
    }

    // Answers to the contact form: the form whose fields are named email
    // and message.
    $form_page = (int) db_value("SELECT a.page_id FROM form_fields a INNER JOIN form_fields b ON b.page_id = a.page_id
        INNER JOIN custom_form_pages c ON c.page_id = a.page_id
        WHERE (a.name = 'email') AND (b.name = 'message') AND (c.enabled = 1) ORDER BY a.page_id LIMIT 1");
    $forms = 0;

    if ($form_page) {
        $fields = db_items("SELECT id, name FROM form_fields WHERE page_id = '" . $form_page . "' ORDER BY sort_order");
        $asks = array(
            array('Wholesale pricing', 'We run two shops in the city and would like to stock the stationery line. Do you have a wholesale price list?'),
            array('Delivery time', 'How long does delivery to Australia usually take, and is tracking included?'),
            array('Invoice request', 'Could you send an invoice with our company details for last week\'s order?'),
            array('Workshop for a team of twelve', 'We would like to book the onboarding workshop for twelve people in January. Is a remote session possible?'),
            array('Return of a gift', 'I received the sweater as a gift and need one size up. How do I exchange it?'),
            array('Press enquiry', 'I am writing a gift guide for independent studios and would like to include two of your products.'),
            array('Custom order', 'Can the serving board be engraved with a short line of text?'),
            array('Membership question', 'Does the yearly plan include the online masterclass seats?'),
        );
        $companies = array('', '', 'Lumen Books', 'Harbor Coffee', 'Atlas Travel', 'Fieldnote Press', 'Kite & Co.', '');

        for ($i = 0; $i < 26; $i++) {
            $time = sc_moment(sc_rand(0, 55));
            $country = sc_pick(array('US', 'US', 'GB', 'DE', 'FR', 'CA', 'AU', 'IT', 'JP', 'IN'));
            $first = sc_pick(sc_data_first_names($country));
            $last = sc_pick(sc_data_last_names($country));
            $ask = sc_pick($asks);
            $reference = strtoupper(substr(md5('showcase-form-' . $i . mt_rand()), 0, 10));

            $form_id = sc_insert('forms', array(
                'page_id' => $form_page, 'reference_code' => $reference, 'submitted_timestamp' => $time,
                'last_modified_timestamp' => $time, 'complete' => 1, 'address_name' => strtolower($reference),
            ));

            $answers = array(
                'first_name' => $first, 'last_name' => $last, 'name' => $first . ' ' . $last, 'email' => sc_data_email($first, $last),
                'phone' => '+' . sc_rand(1, 90) . ' 555 01' . sc_rand(10, 99), 'company' => sc_pick($companies), 'subject' => $ask[0], 'message' => $ask[1],
            );

            foreach ($fields as $field) {
                if (isset($answers[$field['name']])) {
                    sc_insert('form_data', array('form_id' => $form_id, 'form_field_id' => (int) $field['id'], 'data' => $answers[$field['name']], 'name' => $field['name'], 'type' => 'standard'));
                }
            }

            $forms++;
        }
    }

    // Site chats: three still open, one closed.
    $chats = array(
        array('Noah Bennett', 'Hi, is the Wool Area Rug coming back in stock before the holidays?', 1, 6),
        array('Léa Moreau', 'My order shows as shipped but the tracking page is empty. Could you check?', 1, 19),
        array('Rohan Mehta', 'Can I move my masterclass seat to the January session?', 1, 47),
        array('Freya Hughes', 'Perfect, that answers it. Thank you for the quick reply!', 0, 190),
    );

    if (sc_table_exists('chat_conversations')) {
        foreach ($chats as $chat) {
            list($name, $text, $open, $minutes) = $chat;

            $time = $now - ($minutes * 60);
            $parts = explode(' ', $name);

            $conversation = sc_insert('chat_conversations', array(
                'channel' => 'site', 'status' => $open ? 'open' : 'closed', 'party_name' => $name, 'party_email' => sc_data_email($parts[0], $parts[1]),
                'ip_address' => '203.0.113.' . sc_rand(2, 250), 'page_url' => '/shop', 'last_message_at' => $time,
                'last_message_preview' => mb_substr($text, 0, 110, 'UTF-8'), 'created_at' => $time - sc_rand(60, 600), 'closed_at' => $open ? 0 : ($time + 300),
            ));

            $message = sc_insert('chat_messages', array('conversation_id' => $conversation, 'sender_kind' => 'visitor', 'body' => $text, 'created_at' => $time));

            sc_sql("UPDATE chat_conversations SET last_message_id = " . $message . " WHERE id = " . $conversation);
        }
    }

    // What visitors searched for on the site over the last four weeks.
    if (sc_table_exists('site_search_daily')) {
        $terms = array(
            array('gift card', 9, 0), array('laptop stand', 8, 0), array('shipping', 7, 0), array('returns', 6, 0), array('notebook', 6, 0),
            array('rug', 5, 0), array('candle', 5, 0), array('membership', 4, 0), array('workshop', 4, 0), array('planner 2027', 4, 0),
            array('standing desk', 3, 1), array('phone case', 3, 1), array('wrapping paper', 2, 1), array('discount code', 3, 0), array('size guide', 2, 1),
        );

        for ($back = 27; $back >= 0; $back--) {
            $day = date('Y-m-d', strtotime('today') - ($back * 86400));

            foreach ($terms as $term) {
                if (!sc_chance(20 + $term[1] * 7)) {
                    continue;
                }

                $searches = sc_rand(1, max(1, (int) round($term[1] / 2)));

                sc_sql("INSERT INTO site_search_daily (id, day, term, searches, zero_results, clicks)
                    VALUES ('" . sha1($day . '|' . $term[0]) . "', '" . $day . "', '" . e($term[0]) . "', " . $searches . ", " . ($term[2] ? $searches : 0) . ", " . ($term[2] ? 0 : sc_rand(0, $searches)) . ")
                    ON DUPLICATE KEY UPDATE searches = searches + VALUES(searches), zero_results = zero_results + VALUES(zero_results), clicks = clicks + VALUES(clicks)");
            }
        }
    }

    // Addresses that were asked for and are not there.
    if (sc_table_exists('not_found_log')) {
        $missing = array(
            array('summer-sale', 'https://www.instagram.com/', 84, 3), array('blog/packaging-guide', 'https://www.google.com/', 51, 9),
            array('products/desk-lamp-oak', 'https://news.example.org/gift-guide', 37, 2), array('careers', '', 22, 6),
            array('wp-login.php', '', 190, 188), array('catalog-2025.pdf', 'https://www.google.com/', 16, 1),
            array('events/autumn-meetup', 'https://www.linkedin.com/', 12, 0), array('shop/sale', '', 9, 1),
        );

        foreach ($missing as $row) {
            $last = $now - sc_rand(600, 5 * 86400);

            sc_sql("INSERT INTO not_found_log (path_key, path, referrer, hit_count, crawler_hits, first_seen, last_seen)
                VALUES ('" . sha1($row[0]) . "', '" . e($row[0]) . "', '" . e($row[1]) . "', " . $row[2] . ", " . $row[3] . ", " . ($last - sc_rand(6, 40) * 86400) . ", " . $last . ")
                ON DUPLICATE KEY UPDATE hit_count = hit_count + VALUES(hit_count), last_seen = VALUES(last_seen)");
        }
    }

    sc_firewall_write(14 * 86400, 260);

    sc_say('  ' . count($comments) . ' comments, ' . $forms . ' form answers, ' . count($chats) . ' chats, searches, missing addresses, firewall log');

    return true;
}

/**
 * Writes blocked requests into the firewall log, spread over a span that
 * ends now. The addresses are from the ranges kept for documentation.
 *
 * @param int $span  seconds back from now
 * @param int $count rows
 * @return void
 */
function sc_firewall_write($span, $count)
{
    if (!sc_table_exists('waf_log')) {
        return;
    }

    $kinds = array(
        array(array('bot-generic', 'bot', 6, 'GET', '/wp-login.php', 'USER_AGENT', 'python-requests/', 'python-requests/2.32'), 30),
        array(array('scanner-path', 'scanner', 8, 'GET', '/.env', 'REQUEST_URI', '/.env', 'Mozilla/5.0 zgrab/0.x'), 24),
        array(array('sqli-union', 'sqli', 10, 'GET', '/shop?id=1%20UNION%20SELECT', 'ARGS:id', 'UNION SELECT', 'sqlmap/1.9'), 12),
        array(array('xss-script-tag', 'xss', 9, 'POST', '/contact', 'ARGS:message', '<script', 'Mozilla/5.0 (X11; Linux x86_64)'), 8),
        array(array('rate-login', 'rate', 7, 'POST', '/login', 'IP', '12 attempts in 60 s', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'), 14),
        array(array('lfi-traversal', 'lfi', 10, 'GET', '/download?file=../../etc/passwd', 'ARGS:file', '../', 'curl/8.23.0'), 6),
        array(array('scanner-path', 'scanner', 8, 'GET', '/phpmyadmin/', 'REQUEST_URI', '/phpmyadmin', 'Mozilla/5.0 zgrab/0.x'), 12),
    );

    $now = time();

    for ($i = 0; $i < $count; $i++) {
        $kind = sc_weighted($kinds);
        $time = $now - (int) floor($span * pow(mt_rand(0, 10000) / 10000, 1.3));
        $ip = sc_pick(array('203.0.113.', '198.51.100.', '192.0.2.')) . sc_rand(2, 250);
        $window = $time - ($time % 300);

        sc_sql("INSERT INTO waf_log (event_key, window_start, hit_count, ip_address, action, rule_id, category, score, method, request_url, target, matched, user_agent, user_id, reference, log_timestamp, last_seen)
            VALUES ('" . sha1($ip . '|' . $kind[0] . '|' . $window . '|' . $i) . "', " . $window . ", " . sc_weighted(array(array(1, 60), array(3, 25), array(11, 15))) . ", '" . $ip . "', 'block', '"
            . e($kind[0]) . "', '" . e($kind[1]) . "', " . $kind[2] . ", '" . $kind[3] . "', '" . e($kind[4]) . "', '" . e($kind[5]) . "', '" . e($kind[6]) . "', '" . e($kind[7]) . "', 0, '"
            . strtoupper(substr(md5($ip . $time . $i), 0, 12)) . "', " . $time . ", " . $time . ")");
    }
}

/**
 * The last hours, added on every run: today's and yesterday's orders with
 * parcels still to send, today's visits up to this hour, a few people on the
 * site right now, fresh firewall hits and panel activity in English.
 */
function sc_section_fresh()
{
    $products = sc_seeded_products();

    if (!$products) {
        sc_say('  no seeded products: run the catalogue section first');
        return false;
    }

    $now = time();
    $today = strtotime('today');
    $last = (int) sc_state_get('fresh_at', 0);

    // Orders since the last run, or over the last two days on the first.
    $from = ($last > 0) ? $last : ($today - 86400);
    $hours = max(1, (int) floor(($now - $from) / 3600));
    $wanted = min(26, max(2, (int) round($hours * 0.42)));
    $number = sc_next_order_number();
    $first_number = $number;

    $earlier = db_items("SELECT billing_first_name AS first, billing_last_name AS last, billing_email_address AS email, billing_country AS country,
            billing_city AS city, billing_state AS state, billing_zip_code AS zip, billing_address_1 AS street, billing_phone_number AS phone, contact_id
        FROM orders WHERE custom_field_1 = '" . SC_TAG . "' ORDER BY RAND() LIMIT 12");

    for ($i = 0; $i < $wanted; $i++) {
        $time = sc_rand($from + 60, $now - 30);
        $customer = ($earlier && sc_chance(45)) ? sc_pick($earlier) : sc_customer_new();

        sc_order_write($customer, $time, 'complete', sc_chance(15), $products, $number++);
    }

    sc_next_order_number($number - $first_number);

    // Today's visits, hour by hour up to now; earlier days since the last
    // run are closed with their summary.
    $window = 425;
    $visits = 0;

    for ($day = ($last > 0) ? strtotime('today', $last) : $today; $day <= $today; $day += 86400) {
        $date = date('Y-m-d', $day);
        $back = (int) round(($today - $day) / 86400);
        $shape_sum = 0;

        for ($hour = 0; $hour < 24; $hour++) {
            $shape_sum += sc_hour_shape($hour);
        }

        for ($hour = 0; $hour < 24; $hour++) {
            $start = $day + ($hour * 3600);

            if (($start + 3600 <= $last) || ($start > $now)) {
                continue;
            }

            // Only the part of the hour that has passed and was not written.
            $part = (min($now, $start + 3600) - max($start, $last)) / 3600;
            $count = (int) round(310 * sc_day_weight($back, $window) * sc_hour_shape($hour) / $shape_sum * $part);

            sc_hour_write($date, $hour, $count);

            for ($visit = 0; $visit < $count; $visit++) {
                sc_visit_write(sc_rand(max($start, $last), min($now, $start + 3600) - 1));
                $visits++;
            }
        }

        if (($day < $today) && function_exists('pg_visitor_summarize_day')) {
            pg_visitor_summarize_day($date);
        }
    }

    // People on the site at this moment.
    for ($i = 0; $i < 9; $i++) {
        sc_visit_write($now - sc_rand(40, 900), true);
    }

    sc_firewall_write(6 * 3600, 18);

    // What the team did in the panel, in English.
    $admin = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . sc_admin_id() . "'");
    $lines = array(
        array('maya.chen', 'order #' . ($number - 1) . ' was marked as shipped'),
        array('daniel.okafor', 'page (home) was modified'),
        array('sofia.rossi', 'comment on page (blog) was published'),
        array('lucas.meyer', 'product (Oak Desk Lamp) was modified'),
        array('priya.nair', 'e-mail campaign (December letter) was scheduled'),
        array($admin, 'shipping settings were modified'),
        array('daniel.okafor', 'file (spring-launch-hero.webp) was uploaded'),
        array('maya.chen', 'offer (WELCOME10) was modified'),
    );

    foreach ($lines as $position => $line) {
        sc_insert('log', array('log_description' => $line[1], 'log_ip' => '203.0.113.' . (10 + $position), 'log_user' => $line[0], 'log_timestamp' => $now - (($position + 1) * sc_rand(400, 1500))));
    }

    // The team was in the panel a moment ago, one after the other.
    $seen = 35;

    foreach (sc_state_get('team', array()) as $id) {
        sc_sql("UPDATE user SET user_online_timestamp = " . ($now - $seen) . " WHERE user_id = '" . (int) $id . "'");
        $seen *= 3;
    }

    // The Customers figures are rebuilt by the general job once a day; when
    // a rebuild is due it is run here to its end.
    if (!function_exists('pg_customer_value_job_run') && is_file(PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php')) {
        require_once PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php';
    }

    if (function_exists('pg_customer_value_job_run')) {
        for ($run = 0; $run < 30; $run++) {
            $result = pg_customer_value_job_run(20);

            if (!is_array($result) || !empty($result['done'])) {
                break;
            }
        }
    }

    sc_state_set('fresh_at', $now);
    sc_say('  ' . $wanted . ' orders, ' . $visits . ' visits, 9 people on the site');

    return true;
}
