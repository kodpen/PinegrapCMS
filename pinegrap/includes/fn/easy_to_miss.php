<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The register of features easy to miss: a thing the software can do, said in
 * one line at the place where a person or an AI agent decides, to a viewer
 * who may use it and on a site that has it. The guide's topic "Easy to miss"
 * (includes/fn/agent_guide_easy_to_miss.php) gives the same rows.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// The places a line may stand at, by id, named for the guide with the English
// labels of the screen.
function pg_easy_to_miss_places() {

	return array(
		'upload_window' => 'the File Manager\'s "Upload Files or Folders" window',
		'picker_upload' => 'under a picture sent with "Upload" in the window that picks a file'
	);

}

// The rows, in the order they are looked at: a place shows the first of its
// rows whose test says yes.
//
//   id      [a-z_], the section's id in the guide's topic
//   places  ids of pg_easy_to_miss_places()
//   shown   the function that says whether a user (validate_user()) sees it:
//           the feature's own test of the right and the site's state, never a
//           second list of either
//   line    one sentence, at most 200 characters, saying what the thing gives
//           and ordering nobody; English here, shown through lang()
//   recipe  the guide's topic or sub-topic with the steps
//   link    array('label' => English, 'url' => address) of a screen, or null
function pg_easy_to_miss() {

	return array(
		array(
			'id'     => 'translated_picture',
			'places' => array('upload_window', 'picker_upload'),
			'shown'  => 'pg_easy_to_miss_translated_picture',
			'line'   => 'Letters that are part of a picture stay the same in every language; words added as text layers in the Artifact Canvas are translated with the site.',
			'recipe' => 'content/translated-picture',
			'link'   => null
		)
	);

}

// Text layers translated with the site: a target language a picture is drawn
// in, as the Text tool's note asks, for a user who may edit a file in the
// Artifact Canvas. A site of one language never loads the picture files.
function pg_easy_to_miss_translated_picture($user) {

	if (count(pg_tr_languages()) === 0) {

		return false;

	}

	pg_picture_load();

	return pg_image_editor_text_languages() && pg_image_editor_files_edit($user);

}

// The rows of $rows (the register's when null) that $user sees; none while
// nobody is signed in.
function pg_easy_to_miss_shown($user, $rows = null) {

	$shown = array();

	if (!is_array($user) || empty($user['id'])) {

		return $shown;

	}

	foreach (($rows === null) ? pg_easy_to_miss() : $rows as $row) {

		if (call_user_func($row['shown'], $user)) {

			$shown[] = $row;

		}

	}

	return $shown;

}

// The one row $user sees at $place, or null.
function pg_easy_to_miss_row($place, $user, $rows = null) {

	$here = array();

	foreach (($rows === null) ? pg_easy_to_miss() : $rows as $row) {

		if (in_array($place, $row['places'], true)) {

			$here[] = $row;

		}

	}

	$shown = pg_easy_to_miss_shown($user, $here);

	return $shown ? $shown[0] : null;

}

// The help line of $place for $user (validate_user()) as HTML, '' without a
// row. The guide's topics are worked out only once there is one.
function pg_easy_to_miss_line_html($place, $user) {

	$row = pg_easy_to_miss_row($place, $user);

	if ($row === null) {

		return '';

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');

	return pg_easy_to_miss_html($row, pg_easy_to_miss_listed($user));

}

// The topics the guide lists for $user, kept in the session for ten minutes:
// working them out loads the whole API schema, too much for every load of a
// screen. A changed role or right of the account, module or version is worked
// out at once; a right kept elsewhere when the ten minutes are over. It only
// decides whether the link is drawn: agent_guide.php asks the rights itself.
function pg_easy_to_miss_listed($user) {

	$rights = array(defined('VERSION') ? VERSION : '', pg_agent_guide_modules_on());

	foreach ($user as $name => $value) {

		if (in_array($name, array('id', 'role'), true) || (strpos((string)$name, 'manage_') === 0)) {

			$rights[$name] = (string)$value;

		}

	}

	$key = md5(json_encode($rights));
	$kept = isset($_SESSION['pg_easy_to_miss_topics']) ? $_SESSION['pg_easy_to_miss_topics'] : null;

	if (is_array($kept) && isset($kept['key'], $kept['until'], $kept['listed']) && ($kept['key'] === $key) && ($kept['until'] > time())) {

		return $kept['listed'];

	}

	$listed = pg_agent_guide_panel_listed($user);
	$_SESSION['pg_easy_to_miss_topics'] = array('key' => $key, 'until' => time() + 600, 'listed' => $listed);

	return $listed;

}

// A row as one help line: its sentence, the way to the recipe when its topic
// is one of $listed (ids of topics), then the row's own link.
function pg_easy_to_miss_html($row, $listed) {

	$parts = array(h(lang($row['line'])));

	if (in_array(pg_agent_guide_split($row['recipe'])[0], $listed, true)) {

		$parts[] = '<a href="' . h(pg_agent_guide_url($row['recipe'])) . '" target="_blank" rel="noopener">' . h(lang('How it is done')) . '</a>';

	}

	if ($row['link']) {

		$parts[] = '<a href="' . h($row['link']['url']) . '">' . h(lang($row['link']['label'])) . '</a>';

	}

	return '<p class="form-text pg-easy-to-miss">' . implode(' ', $parts) . '</p>';

}
