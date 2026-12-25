<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access: Connect for an agent in a channel. Where the agent
 * runs (on a computer, woken by a knock; in the cloud, polling), the steps of
 * each way beside a sketch of the agent application's "New environment"
 * dialog, and one button that copies the start text of the chosen way.
 * The choice is not stored: it changes what is shown and copied. The switch
 * between the two ways is in assets/js/api_app_new.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

// The host an agent's environment has to allow, of the Site API's address:
// array('host', 'reachable'). Not reachable from a cloud: an address without
// https, localhost, a name only a local network knows, a private or reserved
// IP address. Pure.
function api_app_agent_host($address) {

	$parts = parse_url((string)$address);

	$host = (is_array($parts) && isset($parts['host'])) ? strtolower($parts['host']) : '';

	$https = is_array($parts) && isset($parts['scheme']) && (strtolower($parts['scheme']) === 'https');

	$ip = trim($host, '[]');

	if (filter_var($ip, FILTER_VALIDATE_IP)) {
		$public = (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);
	} else {
		$public = (strpos($host, '.') !== false) && !preg_match('/\.(?:localhost|local|lan|internal|intranet|home|test|invalid|example)$/', rtrim($host, '.'));
	}

	return array('host' => $host, 'reachable' => $https && $public);

}

// The two ways an agent runs, in reading order, the first one chosen:
//   label    the segment's words
//   line     one sentence that says why
//   warning  what stands in the way, '' for nothing
//   steps    api_app_guide_step() rows; the last one is the start text's
//   rows     the sketch's rows (api_app_agent_sketch_html()): the step the
//            row belongs to (0 for none), its label, its value, and hint for
//            a value that is optional or left empty
//   start    the start text ('' without the Workspace)
//   copies   the start text button's line, which names the way
// $texts are ws_agent_start_text()'s by way, or array(). Pure but for lang().
function api_app_agent_ways($api, $texts) {

	$at = api_app_agent_host($api);

	$row = function ($step, $label, $value, $hint = false) {
		return array('step' => $step, 'label' => $label, 'value' => $value, 'hint' => $hint);
	};

	$token_step = function ($id) {
		return api_app_guide_step(lang('Put the token in the environment'),
			lang('An environment variable of this name; its value is the application\'s one token. The agent never prints it.'), 'PINEGRAP_TOKEN', $id);
	};

	$start_title = lang('Start a session with the start text');

	$no_start = lang('The start text comes with the Workspace: switch it on to give an agent a channel.');

	$start = function ($way) use ($texts) {
		return isset($texts[$way]) ? (string)$texts[$way] : '';
	};

	return array(
		'computer' => array(
			'label'   => lang('On my computer · knock'),
			'line'    => lang('A session on your computer can keep listening, so the site knocks and the agent wakes at once.'),
			'warning' => '',
			'steps'   => array(
				api_app_guide_step(lang('Make an environment on your computer'),
					lang('In the agent application open New environment, choose your computer and give it a name.')),
				api_app_guide_step(lang('Choose folders if the agent needs them'),
					lang('Answering in a channel needs none. Add a folder only when the agent should work in it.')),
				$token_step('agent_env_computer'),
				api_app_guide_step($start_title, ($start('computer') !== '')
					? lang('Copy it below as the first message. The agent sets up its listener and tells you what to enter for the Push door on the AI agent tab; until then it polls.')
					: $no_start)
			),
			'rows'    => array(
				$row(1, lang('Where it runs'), lang('Your computer')),
				$row(1, lang('Name'), 'pinegrap'),
				$row(2, lang('Folders'), lang('Optional'), true),
				$row(3, lang('Environment variables'), 'PINEGRAP_TOKEN')
			),
			'start'   => $start('computer'),
			'copies'  => lang('For an agent on your computer, woken by a knock')
		),
		'cloud'    => array(
			'label'   => lang('In the cloud · polling'),
			'line'    => lang('A cloud environment with limited network cannot be knocked, so the agent asks the site at intervals.'),
			'warning' => $at['reachable'] ? '' : lang('An agent in the cloud cannot reach this site: its address has no https, or only this computer or network knows it.'),
			'steps'   => array(
				api_app_guide_step(lang('Make an environment in the cloud'),
					lang('In the agent application open New environment, choose the cloud and give it a name. Add a repository only when the agent should work in it.')),
				api_app_guide_step(lang('Allow this site and nothing more'),
					lang('Set network access to limited and add this domain. The set-up script stays empty.'), $at['host'], 'agent_host'),
				$token_step('agent_env_cloud'),
				api_app_guide_step($start_title, ($start('cloud') !== '')
					? lang('Copy it below as the first message. The agent reads its instructions from the site and starts to ask for its requests.')
					: $no_start)
			),
			'rows'    => array(
				$row(1, lang('Where it runs'), lang('Cloud')),
				$row(1, lang('Name'), 'pinegrap'),
				$row(1, lang('Repositories'), lang('Optional'), true),
				$row(2, lang('Network access'), lang('Limited')),
				$row(2, lang('Allowed domains'), $at['host']),
				$row(0, lang('Set-up script'), lang('Leave empty'), true),
				$row(3, lang('Environment variables'), 'PINEGRAP_TOKEN')
			),
			'start'   => $start('cloud'),
			'copies'  => lang('For an agent in the cloud, which polls')
		)
	);

}

// The sketch of a "New environment" dialog: each row's step number, its label
// and what it holds. It names no product and takes no input; the rows are
// data, so a label renamed in the agent application is one edit.
function api_app_agent_sketch_html($rows) {

	$html = '';

	foreach ($rows as $row) {

		$number = (int)$row['step'];

		$html .= '
						<div class="pg-card-inner-row">
							<div class="flex-grow-1 min-w-0">
								<div class="pg-text-meta">' . h($row['label']) . '</div>
								<div class="' . ($row['hint'] ? 'pg-text-meta fst-italic' : 'pg-list-row-title') . ' text-break">' . h($row['value']) . '</div>
							</div>'
							. (($number > 0) ? '
							<span class="pg-code-chip"><span class="visually-hidden">' . h(lang('Step')) . ' </span>' . $number . '</span>' : '') . '
						</div>';

	}

	return '
					<div class="pg-card-inner" role="group" aria-label="' . h(lang('Sketch of the New environment dialog')) . '">
						<div class="pg-card-inner-row">
							<span class="pg-list-row-title text-wrap flex-grow-1 min-w-0">' . h(lang('New environment')) . '</span>
							<span class="pg-pill pg-tone-gray">' . h(lang('Sketch')) . '</span>
						</div>' . $html . '
					</div>
					<p class="pg-text-meta mt-2 mb-0">' . h(lang('The numbers are the steps\'. Your application may name a row differently.')) . '</p>';

}

// The start text's row: what it is for and the button that copies it. The
// text is not printed: it stands hidden, one a way, and is put on show only
// when the browser refuses the copy. $ways: way => array('start', 'copies').
function api_app_agent_start_html($prefix, $ways) {

	$lines = '';

	$texts = '';

	$first = (string)key($ways);

	foreach ($ways as $way => $item) {

		$hidden = ($way === $first) ? '' : ' hidden';

		$lines .= '<span data-way-line="' . h($way) . '"' . $hidden . '>' . h($item['copies']) . '</span>';

		$texts .= '<code class="d-block px-5 pb-5" id="' . $prefix . '_start_' . h($way) . '" data-way-start hidden>' . h($item['start']) . '</code>';

	}

	return '
			<div class="pg-card-inner">
				<div class="pg-card-inner-row flex-wrap">
					<div class="flex-grow-1 min-w-0">
						<div class="pg-list-row-title">' . h(lang('Start text')) . '</div>
						<div class="pg-text-meta" aria-live="polite">' . $lines . '</div>
					</div>
					' . api_settings_copy_button($prefix . '_start_' . $first, '', 'pg-button pg-button-quiet pg-button-sm', lang('Copy the start text')) . '
				</div>
				<div class="api-snippet min-w-0">' . $texts . '</div>
			</div>';

}

// The whole set-up: the choice, each way's sentence, steps and sketch, and
// the one start text button. $prefix keeps the ids of the window, New
// application and the Design examples screen apart.
function api_app_agent_setup_html($ways, $prefix) {

	$buttons = '';

	$panes = '';

	$first = (string)key($ways);

	foreach ($ways as $way => $item) {

		$chosen = ($way === $first);

		$buttons .= '<button type="button" class="pg-seg-item" data-agent-way="' . h($way) . '" aria-pressed="' . ($chosen ? 'true' : 'false') . '">' . h($item['label']) . '</button>';

		$panes .= '
			<div data-way-pane="' . h($way) . '"' . ($chosen ? '' : ' hidden') . '>
				<p class="pg-text-2 mt-3 mb-3">' . h($item['line']) . '</p>'
				. (($item['warning'] !== '') ? '
				<p class="alert theme-warning py-3 px-5 small mb-3"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . h($item['warning']) . '</p>' : '') . '
				<div class="row g-5 mb-5">
					<div class="col-12 md:col-7">
						<ol class="stepper pg-stepper-cards mb-0">' . api_app_guide_steps_html($item['steps'], $prefix) . '
						</ol>
					</div>
					<div class="col-12 md:col-5">' . api_app_agent_sketch_html($item['rows']) . '
					</div>
				</div>
			</div>';

	}

	return '
		<div data-agent-setup="' . h($prefix) . '">
			<div class="pg-list-row-title mb-2" id="' . $prefix . '_ways_label">' . h(lang('Where will the agent run?')) . '</div>
			<div class="pg-seg pg-seg-wrap" role="group" aria-labelledby="' . $prefix . '_ways_label">' . $buttons . '</div>' . $panes
			. (($ways[$first]['start'] !== '') ? api_app_agent_start_html($prefix, $ways) : '') . '
		</div>';

}
