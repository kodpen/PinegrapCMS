<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page "3D drawings" of Connections (connections.php?service=drawing_3d):
 * whether 3D drawings can be made on this site, what the licence has used of
 * them today, and the switch that takes them off this site. What is known
 * comes from the client's kept state (drawing_3d.php); the page is drawn from
 * it without asking anybody, and its script asks anew once the page is open.
 *
 * The switch is the connect_apps row drawing_3d: no row means on, so one is
 * made when it is first turned off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

/** How old the kept answer may be, in seconds, before the open page asks anew. */
define('PG_DRAWING_3D_PAGE_AGE', 600);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_share.php');

/**
 * Whether a person may see the row and its page, ask anew and turn the
 * switch: whoever connections.php lets in, a manager or above. The Workspace
 * is not asked, as the Artifact Canvas has 3D without it. Pure.
 *
 * @param array $user the row validate_user() returned
 * @return bool
 */
function pg_drawing_3d_page_may_open($user)
{
    return isset($user['role']) && ((int) $user['role'] <= 2);
}

/**
 * What the page and the list's row say. Pure but for lang().
 *
 * @param array $state pg_drawing_3d_state()
 * @param array $site  key (bool: a licence key), demo (bool), on (bool: the
 *                     site's own switch)
 * @param int   $now
 * @return array is (demo, no_key, off, unknown, not_included, away or on),
 *               state (of pg_connections_screen_state_ranks()), tone and text
 *               of the pill, line (one sentence)
 */
function pg_drawing_3d_page_view(array $state, array $site, $now)
{
    $view = function ($is, $row, $tone, $text, $line) {
        return array('is' => $is, 'state' => $row, 'tone' => $tone, 'text' => $text, 'line' => $line);
    };

    if ($site['demo']) {
        return $view('demo', 'off', 'gray', lang('Off'), lang('A demonstration site makes no 3D drawings.'));
    }

    if (!$site['key']) {
        return $view('no_key', 'off', 'gray', lang('No licence key'), lang('3D drawings come with a Pinegrap Premium licence, and this site has no licence key.'));
    }

    if (!$site['on']) {
        return $view('off', 'off', 'gray', lang('Off'), lang('Switched off for this site.'));
    }

    if ($state['asked'] <= 0) {
        return $view('unknown', 'off', 'gray', lang('Not known yet'), ($state['tried'] > 0)
            ? lang('Whether this site\'s licence includes 3D drawings could not be asked. Try again later.')
            : lang('Whether this site\'s licence includes 3D drawings has not been asked yet.'));
    }

    if (!$state['enabled']) {
        return $view('not_included', 'off', 'gray', lang('Not in the licence'), lang('This site\'s licence does not include 3D drawings.'));
    }

    if (!$state['available'] || ($state['away_until'] > $now) || ($state['draw_until'] > $now)) {
        return $view('away', 'connected', 'amber', lang('No drawing now'), lang('On, but drawings cannot be made at the moment.'));
    }

    return $view('on', 'connected', 'teal', lang('On'), lang('3D drawings are on for this site.'));
}

/**
 * The day's numbers, a row each, as Pinegrap AI's counter shows its own
 * (pg_ai_quota_view()): a day that has ended counts 0. A number the address
 * said is used up reads full, whatever was counted when it was last asked.
 * The site's own share stands beside the licence's where the address told
 * one, and what applications have drawn of theirs once they have drawn any. Pure but for lang().
 *
 * @param array $state pg_drawing_3d_state()
 * @param int   $now
 * @param int   $share pg_drawing_3d_share()
 * @return array rows (label, used, most, percent, tone, by: whose number is
 *               used up, pg_drawing_3d_used_by(), site: null or used,
 *               most and tone of the site's share, and applications: null or
 *               used and most) and resets_at (0 when not known)
 */
function pg_drawing_3d_page_today(array $state, $now, $share = PG_DRAWING_3D_SHARE)
{
    $labels = array('draft' => lang('Drafts'), 'final' => lang('Drawings'), 'long' => lang('Turning objects and loops'));
    $today = array('rows' => array(), 'resets_at' => 0);

    foreach ($labels as $group => $label) {
        if (!isset($state['daily'][$group])) {
            continue;
        }

        $count = $state['daily'][$group];
        $by = pg_drawing_3d_used_by($state, $group, $now);
        $read = function ($used, $most, $full) use ($state, $now) {
            $view = pg_ai_quota_view(array('enabled' => true, 'limit' => $most, 'used' => $used, 'resets_at' => $state['resets_at']), $now);

            return ($full && ($most > 0)) ? array('used' => max($view['used'], $most), 'percent' => 100, 'tone' => 'danger') + $view : $view;
        };
        $view = $read($count['used'], $count['most'], $by === 'licence');
        $site = isset($count['site_most']) ? $read($count['site_used'], $count['site_most'], $by === 'site') : null;

        $drawn = pg_drawing_3d_share_used($state, $now)[$group];
        $may = pg_drawing_3d_share_most($state, $group, $share);

        $today['rows'][$group] = array('label' => $label, 'used' => $view['used'], 'most' => $count['most'], 'percent' => $view['percent'], 'tone' => $view['tone'], 'by' => $by,
            'site' => ($site === null) ? null : array('used' => $site['used'], 'most' => $count['site_most'], 'tone' => $site['tone']),
            'applications' => (($drawn > 0) && ($may !== null)) ? array('used' => $drawn, 'most' => $may) : null);
        $today['resets_at'] = $view['resets_at'];
    }

    return $today;
}

/**
 * What the site stands at: its kept state and its own settings.
 *
 * @return array state, site (pg_drawing_3d_page_view()'s) and view
 */
function pg_drawing_3d_page_facts()
{
    $state = pg_drawing_3d_state();
    $site = array(
        'key'  => pg_drawing_3d_key() !== '',
        'demo' => pg_demo(),
        'on'   => (string) db_value("SELECT enabled FROM connect_apps WHERE provider = 'drawing_3d'") !== '0',
    );

    return array('state' => $state, 'site' => $site, 'view' => pg_drawing_3d_page_view($state, $site, time()));
}

/**
 * The state's pill.
 *
 * @param array $view pg_drawing_3d_page_view()
 * @return string HTML
 */
function pg_drawing_3d_page_pill(array $view)
{
    return '<span class="pg-pill pg-tone-' . h($view['tone']) . '">' . h($view['text']) . '</span>';
}

/**
 * What stands under the pill: the sentence, and either the way to the licence
 * key or "Check again" with the time of the last answer.
 *
 * @param array $facts pg_drawing_3d_page_facts()
 * @return string HTML
 */
function pg_drawing_3d_page_status_html(array $facts)
{
    $is = $facts['view']['is'];
    $html = '<p class="pg-text-2 mt-4 mb-0">' . h($facts['view']['line']) . '</p>';

    if ($is === 'no_key') {
        return $html . '
			<a class="pg-button pg-button-sm pg-button-quiet mt-4" href="' . h(pg_settings_link('general', 'pgset-software')) . '">' . h(lang('Enter the licence key')) . ' <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>';
    }

    if (($is === 'demo') || ($is === 'off')) {
        return $html;
    }

    $asked = (int) $facts['state']['asked'];
    $meta = array();

    if ($asked > 0) {
        $meta[] = lang('Last answer') . ': ' . strip_tags(get_relative_time(array('timestamp' => $asked)));

        // Asked since, and nobody answered: what stands above is older.
        if (($facts['state']['tried'] > $asked) && ($facts['state']['refused'] === '')) {
            $meta[] = lang('the last try got no answer');
        }
    }

    // An answer all the same: the address would not take the question.
    if ($facts['state']['refused'] !== '') {
        $meta[] = lang(array('string' => 'the last try was refused: {var:1}', 'vars' => array($facts['state']['refused'])));
    }

    return $html . '
			<div class="d-flex flex-wrap align-items-center gap-3 mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-quiet" data-drawing3d-ask><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . h(lang('Check again')) . '</button>
				' . ($meta ? '<span class="pg-text-meta">' . h(implode(' · ', $meta)) . '</span>' : '') . '
			</div>';
}

/**
 * The card "Today": each number of the day with its bar, and when they start
 * again in the reader's own clock.
 *
 * @param array $facts pg_drawing_3d_page_facts()
 * @return string HTML, '' while 3D drawings are not on or nothing was counted
 */
function pg_drawing_3d_page_today_html(array $facts)
{
    $today = pg_drawing_3d_page_today($facts['state'], time(), pg_drawing_3d_share());

    if (!in_array($facts['view']['is'], array('on', 'away'), true) || !$today['rows']) {
        return '';
    }

    $fills = array('success' => 'bg-success', 'warning' => 'bg-warning', 'danger' => 'bg-danger');
    $rows = '';

    foreach ($today['rows'] as $row) {
        $count = lang(array('string' => '{var:1} of {var:2}', 'vars' => array(pg_ai_quota_number($row['used']), pg_ai_quota_number($row['most']))));
        $below = '';

        if ($row['site'] !== null) {
            $share = h(lang(array('string' => 'This site\'s share: {var:1} of {var:2}', 'vars' => array(pg_ai_quota_number($row['site']['used']), pg_ai_quota_number($row['site']['most'])))));
            $below .= '
					<span class="pg-text-meta pg-tabular d-block mt-2">' . (($row['site']['tone'] === 'success') ? $share : '<strong class="fg-' . $row['site']['tone'] . '">' . $share . '</strong>') . '</span>';
        }

        if ($row['applications'] !== null) {
            $drawn = h(lang(array('string' => 'Applications: {var:1} of {var:2}', 'vars' => array(pg_ai_quota_number($row['applications']['used']), pg_ai_quota_number($row['applications']['most'])))));
            $below .= '
					<span class="pg-text-meta pg-tabular d-block mt-1">' . (($row['applications']['used'] < $row['applications']['most']) ? $drawn : '<strong class="fg-warning">' . $drawn . '</strong>') . '</span>';
        }

        if ($row['by'] !== '') {
            $below .= '
					<span class="pg-text-meta d-block mt-1">' . h(pg_drawing_3d_used_text($row['by'])) . '</span>';
        }

        $rows .= '
				<div class="pg-card-inner-row d-block">
					<div class="d-flex align-items-baseline justify-content-between gap-3">
						<span class="connections-row-name">' . h($row['label']) . '</span>
						<span class="pg-text-2 pg-tabular text-nowrap">' . (($row['tone'] === 'success') ? h($count) : '<strong class="fg-' . $row['tone'] . '">' . h($count) . '</strong>') . '</span>
					</div>
					<div class="progress rounded-pill overflow-hidden mt-2" style="height:3px" role="progressbar" aria-label="' . h($row['label']) . '" aria-valuetext="' . h($count) . '"
						aria-valuenow="' . (int) $row['percent'] . '" aria-valuemin="0" aria-valuemax="100">
						<div class="progress-bar ' . $fills[$row['tone']] . '" style="width:' . (int) $row['percent'] . '%"></div>
					</div>' . $below . '
				</div>';
    }

    $again = ($today['resets_at'] > 0)
        ? lang(array('string' => 'Starts again at {var:1}.', 'vars' => get_absolute_time(array('timestamp' => $today['resets_at'], 'type' => 'time', 'format' => 'plain_text')))) . ' '
        : '';

    return '
		<section class="pg-card p-5 mb-6" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-4" id="connections-page-details">' . h(lang('Today')) . '</h2>
			<div class="pg-card-inner connections-list">' . $rows . '
			</div>
			<p class="pg-text-meta mt-3 mb-0">' . h($again . lang('Shared by every site of this licence.')) . '</p>
		</section>';
}

/**
 * The card under "Today" with the applications' share of the day. It stands
 * outside what the page's script puts in place, which would take back a
 * figure being typed.
 *
 * @param array $facts pg_drawing_3d_page_facts()
 * @param int   $share pg_drawing_3d_share()
 * @return string HTML, '' while 3D drawings are not on
 */
function pg_drawing_3d_page_share_html(array $facts, $share)
{
    if (!in_array($facts['view']['is'], array('on', 'away'), true)) {
        return '';
    }

    return '
		<section class="pg-card p-5 mb-6" aria-labelledby="drawing3d-share-title">
			<h2 class="pg-title-section mb-4" id="drawing3d-share-title">' . h(lang('Applications')) . '</h2>
			<form method="post" action="connections.php" class="connections-app-form disable_shortcut">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="drawing_3d_share">
				<input type="hidden" name="connections_return" value="drawing_3d">
				<div>
					<label class="pg-field-label" for="drawing3d_share">' . h(lang('Share of the day\'s 3D drawings for applications (%)')) . '</label>
					<input type="number" class="pg-input" id="drawing3d_share" name="share" value="' . (int) $share . '" min="0" max="100" step="1" required inputmode="numeric" aria-describedby="drawing3d_share_help">
					<div class="pg-field-help" id="drawing3d_share_help">' . h(lang('The most that all applications connected over the API or MCP may draw in a day, together. People and the assistants still draw after it. 0: applications draw nothing.')) . '</div>
				</div>
				<div>
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>
		</section>';
}

/**
 * What the page's script puts in place after it asked.
 *
 * @return array pill, status and today, HTML
 */
function pg_drawing_3d_page_parts()
{
    $facts = pg_drawing_3d_page_facts();

    return array(
        'pill'   => pg_drawing_3d_page_pill($facts['view']),
        'status' => pg_drawing_3d_page_status_html($facts),
        'today'  => pg_drawing_3d_page_today_html($facts),
    );
}

/**
 * Turns 3D drawings on or off for this site.
 *
 * @param bool $on
 * @param int  $user_id
 * @return bool
 */
function pg_drawing_3d_switch($on, $user_id)
{
    if (pg_demo() || !pg_connect_schema_ready()) {
        return false;
    }

    $columns = "enabled = '" . ($on ? 1 : 0) . "', updated_user_id = '" . (int) $user_id . "', updated_timestamp = UNIX_TIMESTAMP()";

    // Without a row it is on.
    if ($on) {
        return db("UPDATE connect_apps SET " . $columns . " WHERE provider = 'drawing_3d'") !== false;
    }

    return db("INSERT INTO connect_apps SET provider = 'drawing_3d', client_id = '', secret = '', options = '[]', " . $columns . "
        ON DUPLICATE KEY UPDATE " . $columns) !== false;
}

/**
 * The places a drawing is made at, each a link of "Where it is used". The
 * assistants and the API stand there once they can draw and the person may
 * open where the link leads; the Artifact Canvas always. Pure but for lang().
 *
 * @param string[] $tools      names of the tools the assistants are given
 * @param array[]  $routes     the API's routes (method, path)
 * @param string   $agents_url the assistants' settings, '' for who may not
 *                             open them
 * @param string   $api_url    Application Access, '' for who may not open it
 * @return array key => url, icon, tone, name, line
 */
function pg_drawing_3d_page_places(array $tools, array $routes, $agents_url, $api_url)
{
    $places = array(
        'canvas' => array('view_folders.php', 'easel2', 'rose', lang('Artifact Canvas'), lang('A drawing is a layer of the design; opened from a picture in the File Manager.')),
    );

    if (($agents_url !== '') && in_array('draw_3d', $tools, true)) {
        $places['assistants'] = array($agents_url, 'robot', 'violet', lang('Workspace assistants'), lang('Asked for a design, an assistant can have a drawing made for it.'));
    }

    foreach (($api_url !== '') ? $routes : array() as $route) {
        if (($route['method'] === 'POST') && ($route['path'] === '/files/drawings/3d-drafts')) {
            $places['api'] = array($api_url, 'plug', 'gray', lang('API'), lang('An application connected to the site can ask for a drawing.'));
        }
    }

    return $places;
}

/**
 * pg_drawing_3d_page_places() for a person, from the list the assistants'
 * tools are held against (assistant_windows.php) and the one the API's
 * router answers from.
 *
 * @param array $user    the row validate_user() returned
 * @param bool  $may_api the person may open Application Access
 * @return array
 */
function pg_drawing_3d_page_places_for($user, $may_api)
{
    $category = pg_ai_connection_category();

    // Closed to everybody while the Workspace is off.
    $may_agents = pg_settings_may_open($category, $user);
    $tools = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

    if ($may_agents && function_exists('ws_assistant_abilities')) {
        $tools = call_user_func_array('array_merge', array_values(ws_assistant_abilities()));
    }

    pg_api_panel_require('scopes');
    pg_api_panel_require('schema');

    return pg_drawing_3d_page_places($tools, api_schema(), $may_agents ? pg_settings_link($category, 'pgset-ws-ai') : '', $may_api ? 'api_settings.php' : '');
}

/**
 * The page's cards, in the shape connections_service_page() draws: "Status"
 * from the kept state, "Today", and "Where it is used" with the switch above
 * the places a drawing is made at.
 *
 * @param array $page
 * @param array $places pg_drawing_3d_page_places()
 * @return array
 */
function pg_drawing_3d_page(array $page, array $places)
{
    $facts = pg_drawing_3d_page_facts();
    $asks = !in_array($facts['view']['is'], array('demo', 'no_key', 'off'), true);

    $page['status_extra'] = '
			<div id="drawing3d-status" aria-live="polite">' . pg_drawing_3d_page_status_html($facts) . '</div>'
        . ($asks ? pg_drawing_3d_page_script($facts['state']['asked'] <= (time() - PG_DRAWING_3D_PAGE_AGE)) : '');
    $page['details'] = '
		<div id="drawing3d-today">' . pg_drawing_3d_page_today_html($facts) . '</div>' . pg_drawing_3d_page_share_html($facts, pg_drawing_3d_share());

    if (!$facts['site']['demo']) {
        $page['uses'] .= '
				<form method="post" action="connections.php" class="disable_shortcut pg-set-switch-row px-5">
					' . get_token_field() . '
					<input type="hidden" name="connections_action" value="drawing_3d_switch">
					<input type="hidden" name="connections_return" value="drawing_3d">
					<span class="pg-icon-tile pg-icon-tile-lg pg-tone-violet" aria-hidden="true"><i class="bi bi-box"></i></span>
					<span class="pg-set-fold-text">
						<label class="connections-row-name" for="drawing3d_on">' . h(lang('Offer 3D drawings on this site')) . '</label>
						<span class="pg-text-meta d-block" id="drawing3d_on_line">' . h(lang('Off: nobody on this site can have one made; the drawings already made stay.')) . '</span>
					</span>
					<input type="checkbox" class="pg-switch" role="switch" id="drawing3d_on" name="on" value="1" aria-describedby="drawing3d_on_line" onchange="this.form.submit()"'
                        . ($facts['site']['on'] ? ' checked' : '') . '>
				</form>';
    }

    foreach ($places as $place) {
        $page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h($place[0]) . '">
					<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . $place[2] . '" aria-hidden="true"><i class="bi bi-' . $place[1] . '"></i></span>
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($place[3]) . '</span>
						<span class="pg-text-meta d-block">' . h($place[4]) . '</span>
					</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
    }

    return $page;
}

/**
 * The script that asks: at once when the kept answer is old, and on "Check
 * again". The answer's parts replace the page's.
 *
 * @param bool $due the kept answer is older than PG_DRAWING_3D_PAGE_AGE
 * @return string HTML
 */
function pg_drawing_3d_page_script($due)
{
    return '
			<script>
			document.addEventListener("DOMContentLoaded", function () {
				var status = document.getElementById("drawing3d-status");
				var ask = function (again) {
					var button = status.querySelector("[data-drawing3d-ask]");
					var focused = button && (document.activeElement === button);
					var data = new FormData(document.getElementById("connections_form"));
					data.set("connections_action", "drawing_3d_ask");
					data.set("again", again ? "1" : "");
					if (button) { button.disabled = true; }
					fetch("connections.php", { method: "POST", credentials: "same-origin", headers: { Accept: "application/json" }, body: data }).then(function (answer) {
						if (!answer.ok) { throw new Error(answer.status); }
						return answer.json();
					}).then(function (parts) {
						status.closest("section").querySelector(".pg-kv dd").innerHTML = parts.pill;
						status.innerHTML = parts.status;
						document.getElementById("drawing3d-today").innerHTML = parts.today;
						button = status.querySelector("[data-drawing3d-ask]");
						if (focused && button) { button.focus(); }
					}).catch(function () {
						if (button) { button.disabled = false; }
						if (again) { window.alert(' . json_encode(lang('The answer could not be read. Try again later.'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . '); }
					});
				};
				status.addEventListener("click", function (e) {
					if (e.target.closest("[data-drawing3d-ask]")) { ask(true); }
				});
				' . ($due ? 'ask(false);' : '') . '
			});
			</script>';
}
