<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design examples: every recipe of the panel's look drawn live in both
 * themes, then the patterns put together from them (a settings pane, a
 * connect row, a list's empty state), with the classes that draw each and
 * what the look does not cover yet. A screen copies its markup from here
 * (includes/fn/look_examples.php). With ?phone=1 it draws only the phone
 * pane, the page the screen shows in its 390 px frame. The pattern "Theme
 * picker" mounts the theme picker's script on its hosts, and the pattern
 * "Assistant talk" the talk's own script on its samples, and the pattern
 * "Reach scale" the Site access tab's script, which moves its knobs.
 * For the Designer role and above.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'designer');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');

if (isset($_GET['phone'])) {
    echo
    pg_page_shell(array(
            'title'         => lang('Design examples'),
            'extra classes' => 'pg-look-examples',
            'icon'          => 'setting',
            'heading'       => lang('Phone'),
            'hide_menu'     => true,
        )) . '
<main id="content" class="container-fluid">
    ' . pg_look_examples_phone_pane() . '
</main>
' . pg_doc_head_includes() .
    output_footer();
    exit;
}

$not_done = '';

foreach (pg_look_examples_not_done() as $group) {
    $not_done .= '<div class="pg-look-grow"><h3 class="pg-title-status">' . h($group['title']) . '</h3><ul class="pg-text-2 pg-look-list">';

    foreach ($group['items'] as $item) {
        $not_done .= '<li>' . h($item) . '</li>';
    }

    $not_done .= '</ul></div>';
}

// The words of the sample "Watching this screen" are the assistant's own.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_outside.php');

echo
pg_page_shell(array(
        'title'               => lang('Design examples'),
        'extra classes'       => 'pg-look-examples',
        'icon'                => 'setting',
        'heading'             => lang('Design examples'),
        'heading_description' => lang('Every part of the panel\'s look, live in both themes, with the classes that draw it.'),
        'breadcrumb'          => array(
            array('label' => lang('System tools'), 'url' => 'system_tools.php'),
            array('label' => lang('Design examples')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <div class="pg-card pg-look-pad pg-look-intro">
        <p class="pg-text-2">' . h(lang('A screen is built from these parts; its own classes only place them. A part that is missing here is drawn first and asked about before it is built.')) . '</p>
        <div class="pg-look-columns">' . $not_done . '</div>
    </div>
    <div class="pg-look-panes">
        ' . pg_look_examples_pane('light') . '
        ' . pg_look_examples_pane('dark') . '
    </div>
    ' . pg_look_examples_phone_frame() . '
</main>
' . pg_look_examples_theme_picker_data() . '
' . pg_look_examples_talk_data() . '
' . pg_css_bundle_tags('assets/css/pg_theme_picker.min.css') . '
' . pg_js_bundle_tags('assets/js/pg_theme_picker.min.js') . '
' . pg_js_bundle_tags_once('assets/js/pg_assistant.min.js') . '
' . pg_data_site_tab_script() . '
<script>
    // The pattern "Assistant talk": each holder mounted by the talk\'s own
    // script on its sample; every request is answered here, so a button
    // reaches no talk, and the paused talk reads nothing.
    document.addEventListener("DOMContentLoaded", function () {
        var data = document.getElementById("pg_look_talk_data");
        if (!window.pgAssistantTalk || !window.jQuery || !data) return;
        var text = data.textContent;
        data = JSON.parse(text);
        var watched = ' . json_encode(array(
            'words'  => array('on' => lang('Watching this screen'), 'stop' => lang('Stop')),
            'looked' => ws_ai_outside_looked_line('', 'Claude', ws_ai_outside_looked_time(time(), time())),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';
        var sample = function () {
            return jQuery.Deferred().resolve({status: "error", message: data.said}).promise();
        };
        document.querySelectorAll("[data-pg-look-talk]").forEach(function (host) {
            // A permission card is kept by its id: each pane\'s is its own.
            var own = JSON.parse(text)[host.getAttribute("data-pg-look-talk")];
            own.lines.forEach(function (line) {
                if (line.permission) line.permission.id += "-" + host.getAttribute("data-pg-look-talk-id");
            });
            var talk = window.pgAssistantTalk.mount(host, own, {id: host.getAttribute("data-pg-look-talk-id"), here: "panel", send: sample});
            if (talk) talk.pause();
            // The card of an assistant that is not set up, above the box.
            var form = host.querySelector("form");
            if (form && window.pgAssistantSetup && host.getAttribute("data-pg-look-talk") === "rest") {
                var place = document.createElement("div");
                place.className = "pg-assistant-setup";
                place.appendChild(window.pgAssistantSetup.card(data.setup.row, data.setup.words, function () {}));
                form.parentNode.insertBefore(place, form);
            }
            // The talk at rest, watched: the two rows above its Context row.
            var context = host.querySelector(".pg-assistant-context");
            if (context && window.pgAssistantWatching && host.getAttribute("data-pg-look-talk") === "rest") {
                context.insertBefore(window.pgAssistantWatching(watched.words, watched.looked, function () {}), context.firstChild);
                context.hidden = false;
            }
        });
    });
</script>
<script>
    // The pattern "Theme picker": each host mounted with the shared data
    // and its own width; a pick is worn by the picker alone here.
    document.addEventListener("DOMContentLoaded", function () {
        var data = document.getElementById("pg_look_theme_picker_data");
        if (!window.PGThemePicker || !data) return;
        data = JSON.parse(data.textContent);
        document.querySelectorAll("[data-pg-theme-picker]").forEach(function (host) {
            var o = JSON.parse(host.getAttribute("data-pg-theme-picker"));
            o.catalog = data.catalog;
            o.texts = data.texts;
            o.templatePairs = data.templatePairs;
            o.look = data.templatePairs.length ? data.templatePairs[0].look : "";
            o.palette = data.templatePairs.length ? data.templatePairs[0].palette : "";
            window.PGThemePicker.mount(host, o);
        });
    });
</script>
' . pg_doc_head_includes() .
output_footer();
