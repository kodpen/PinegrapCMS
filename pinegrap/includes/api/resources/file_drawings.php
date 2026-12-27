<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Files - a picture with words drawn straight into Files
 * (POST /files/drawings): an SVG whose words come apart as text layers
 * (canvas_split_words.php), or texts and shapes over a colour or a picture
 * of the site. It is filed where POST /files files, opens in the Artifact
 * Canvas with its layers, and its words enter the site's translation. The
 * file is written by pg_picture_drawing_write(), as the Studio's
 * draw_picture writes its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/files.php');
require_once(dirname(__FILE__) . '/file_drawings_3d.php');

// What the drawing is built from, loaded only by a call that draws.
function api_file_drawings_load() {

	foreach (array('fn/designer_ai_picture.php', 'fn/image_draw.php', 'workspace/canvas_edit.php', 'workspace/canvas_layer_write.php',
		'workspace/canvas_svg.php', 'workspace/canvas_split_words.php', 'workspace/canvas_split_parts.php', 'workspace/canvas_draw.php') as $file) {

		require_once(PG_FUNCTIONS_DIR . '/includes/' . $file);

	}

}

// The fields a layer takes and their types: those of the Studio's
// draw_picture. The route in schema.php declares the same list.
function api_file_drawing_layer_fields() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');

	$tool = pg_design_ai_picture_tool();

	$items = $tool['function']['parameters']['properties']->layers['items'];

	$fields = array();

	foreach ((array)$items['properties'] as $name => $field) {

		$fields[$name] = (string)$field['type'];

	}

	return $fields;

}

// The first field of a layer that no layer takes, as "layers[0].colour", or
// ''. Pure.
function api_file_drawing_unknown_field($layers, $fields) {

	foreach (array_values((array)$layers) as $i => $layer) {

		foreach (is_array($layer) ? array_keys($layer) : array() as $key) {

			if (!in_array((string)$key, $fields, true)) {

				return 'layers[' . $i . '].' . mb_substr((string)$key, 0, 60);

			}

		}

	}

	return '';

}

// The board of a drawing in pixels: the sides asked for; a side left out
// follows the file's shape, else the default. A file larger than the limit
// is fitted into it. Null when a side is out of range. Pure.
//
// $own is the file's (width, height), or null without one.
function api_file_drawing_board($width, $height, $own) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');

	$min = PG_DESIGN_AI_PICTURE_SIDE_MIN;

	$max = PG_DESIGN_AI_PICTURE_SIDE_MAX;

	foreach (array($width, $height) as $side) {

		if (($side !== null) && (((int)$side < $min) || ((int)$side > $max))) {

			return null;

		}

	}

	$fit = function($side) use ($min, $max) {

		return (int)min($max, max($min, round($side)));

	};

	if ($own && (($width === null) || ($height === null))) {

		list($w, $h) = $own;

		if ($width !== null) {

			$height = $width * $h / $w;

		} elseif ($height !== null) {

			$width = $height * $w / $h;

		} else {

			$k = min(1, $max / max($w, $h));

			$width = $w * $k;

			$height = $h * $k;

		}

	}

	return array(
		$fit(($width !== null) ? $width : PG_DESIGN_AI_PICTURE_WIDTH),
		$fit(($height !== null) ? $height : PG_DESIGN_AI_PICTURE_HEIGHT)
	);

}

// The picture of the site named by file (an id or an address), when the
// files endpoints show it (files:write reads them too): id, url, name, path (its local copy), width and
// height as it is shown. Null for any other, a private one included, so
// the refusal does not tell the two apart.
function api_file_drawing_base($value) {

	$value = trim((string)$value);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_parts.php');
	$found = ctype_digit($value)
		? ws_canvas_split_file_by_id((int)$value, 0, true)
		: ws_canvas_split_file($value, 0, true);

	if (!$found) {

		return null;

	}

	$path = pg_file_local_copy($found['id']);

	$size = ($path !== '') ? @getimagesize($path) : false;

	list($width, $height) = $size ? pg_image_display_size($path) : array(0, 0);

	if (($width <= 0) || ($height <= 0)) {

		return null;

	}

	return array(
		'id'     => (int)$found['id'],
		'url'    => (string)$found['url'],
		'name'   => (string)api_value("SELECT name FROM files WHERE id = '" . (int)$found['id'] . "'"),
		'path'   => $path,
		'width'  => $width,
		'height' => $height
	);

}

// A canvas document with the file laid under everything, covering the
// board. Pure.
function api_file_drawing_with_base($doc, $base) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');

	$doc = json_decode(json_encode($doc));

	$cover = pg_design_ai_picture_cover($base, $doc->artboard->width, $doc->artboard->height);

	array_unshift($doc->layers, (object)(array('id' => 'base', 'name' => 'Picture') + $cover));

	return $doc;

}

// The words of a refusal of pg_design_ai_picture_doc(), with the layer it
// is about.
function api_file_drawing_refusal($made) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');

	switch ($made['code']) {

		case 'background':

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');

			return ws_canvas_from_svg_error_text('background');

		case 'layers':

			return lang(array('string' => 'layers is a list of at most {var:1} texts and shapes.', 'vars' => PG_DESIGN_AI_PICTURE_LAYERS));

		case 'kept':

			return lang('The layers cannot be kept: a text may not hold a data: address.');

		case 'type':

			$text = lang('A layer is of type text or shape.');
			break;

		default:

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
			$text = ws_canvas_edit_error_text($made['code']);

	}

	return 'layers[' . (int)$made['at'] . ']: ' . $text;

}

// Reads the call into a canvas document. Every refusal of the drawing ends
// the request here.
//
// Answers doc, words (texts, texts_left, pictures_left), photo (the photo
// whose format is kept, or null), ground (the 3D draft that goes under
// everything, or null) and laid (what stands on its things).
function api_file_drawing_read($params) {

	$svg = isset($params['svg']) ? (string)$params['svg'] : '';

	$layers = $params['layers'] ?? null;

	$operations = $params['operations'] ?? array();

	$drawing = (string)($params['drawing'] ?? '');

	if ($operations && ($drawing === '')) {

		api_fail_validation(lang('operations goes with drawing: it says what is made on the new canvas.'), 'operations');

	}

	// What stands on the things of a drawing may be all there is over it.
	if (($svg !== '') ? !empty($layers) : (empty($layers) && !$operations)) {

		api_fail_validation(lang('Send either svg or layers, not both and not neither.'), 'svg');

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
	$background = ws_canvas_svg_background($params['background'] ?? null);

	if ($background === null) {

		api_fail_validation(ws_canvas_from_svg_error_text('background'), 'background');

	}

	$base = null;

	if (isset($params['file']) && (trim((string)$params['file']) !== '')) {

		$base = api_file_drawing_base($params['file']);

		if (!$base) {

			api_fail_validation(lang('file is a picture of the site that GET /files lists, by its id or its address.'), 'file');

		}

	}

	$ground = null;

	if ($drawing !== '') {

		if ($base) {

			api_fail_validation(lang('Send either file or drawing, not both.'), 'drawing');

		}

		api_file_drawing_3d_open();

		$ground = api_file_drawing_3d_ground($drawing, api_current_app());

		if (is_string($ground)) {

			api_fail_validation($ground, 'drawing');

		}

	}

	$width = isset($params['width']) ? (int)$params['width'] : null;

	$height = isset($params['height']) ? (int)$params['height'] : null;

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_parts.php');

	pg_picture_load();

	if ($svg !== '') {

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
		$made = ws_canvas_from_svg(pg_picture_drawing_svg($svg, $width, $height), $background, 'words', ws_canvas_split_resolver(0, true));

		if ($made['error'] !== '') {

			$inline = ($made['error'] === 'not_kept') && preg_match('#data:[a-z]+/[a-z0-9.+-]+;base64,#i', $svg);

			api_fail_validation($inline
				? lang('A picture is written inside the SVG, so its layers cannot be kept: send the picture with POST /files and name its address in the image.')
				: (($made['error'] === 'not_kept') ? lang('The layers cannot be kept: the drawing is larger than 1 MB.') : ws_canvas_from_svg_error_text($made['error'])), 'svg');

		}

		$doc = $made['doc'];

		$words = $made['words'];

		if ($ground) {
			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
		}

		if ($ground && ws_canvas_design3d_hidden($svg, $doc->artboard)) {

			api_fail_validation(ws_canvas_design3d_hidden_text(), 'svg');

		}

		// The writer says itself whether the picture waits.
		unset($doc->picture);

	} else {

		$unknown = api_file_drawing_unknown_field($layers, array_keys(api_file_drawing_layer_fields()));

		if ($unknown !== '') {

			api_fail_validation(lang(array(
				'string' => '{var:1} is no field of a layer. A layer takes: {var:2}.',
				'vars'   => array($unknown, implode(', ', array_keys(api_file_drawing_layer_fields())))
			)), 'layers');

		}

		$board = api_file_drawing_board($width, $height, $base ? array($base['width'], $base['height']) : ($ground ? $ground['board'] : null));

		if ($board === null) {

			api_fail_validation(lang(array('string' => 'width and height are {var:1} to {var:2} pixels.', 'vars' => array(PG_DESIGN_AI_PICTURE_SIDE_MIN, PG_DESIGN_AI_PICTURE_SIDE_MAX))), 'width');

		}

		$made = pg_design_ai_picture_doc($board[0], $board[1], '#ffffff', null, $layers, ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts());

		if ($made['error'] !== '') {

			api_fail_validation(api_file_drawing_refusal($made), 'layers');

		}

		$doc = json_decode(json_encode($made['doc']));

		$doc->artboard->background = $background;

		$words = array('texts' => $made['texts'], 'texts_left' => array(), 'pictures_left' => array());

	}

	$photo = null;

	if ($base) {

		// Words over the file alone stay in its format. A colour asked for
		// under a picture that may be see-through makes it a canvas.
		$photo = pg_picture_drawing_over_photo(json_decode(json_encode($doc->layers), true)) ? pg_picture_drawing_photo_of($base['path']) : null;

		if ($photo && isset($params['background']) && ($params['background'] !== '') && ($photo['type'] !== IMAGETYPE_JPEG)) {

			$photo = null;

		}

		if (!$photo) {

			$doc = api_file_drawing_with_base($doc, $base);

		}

	}

	$laid = array();

	if ($operations) {

		$made = api_file_drawing_3d_laid($doc, $drawing, $operations, api_current_app(), ws_canvas_write_file_resolver(0, true));

		if (isset($made['error'])) {

			api_fail_validation($made['error'], $made['field']);

		}

		$doc = $made['doc'];

		$laid = $made['laid'];

		$ground['op'] = null;

		$words['texts'] += count(array_keys(array_column($laid, 'type'), 'text', true));

	}

	return array('doc' => $doc, 'words' => $words, 'photo' => $photo, 'ground' => $ground, 'laid' => $laid);

}

function api_file_drawings_create($params) {

	$app = api_current_app();

	pg_picture_load();

	// The layers live in the file's versions: without the table only flat
	// pixels would be saved.
	if (!pg_file_versions_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));

	}

	$folder = api_files_upload_folder();

	if (!pg_folder_edit_access($folder, $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	api_file_drawings_load();

	$read = api_file_drawing_read($params);

	$name = pg_image_editor_export_name(
		pg_image_editor_canvas_file_name(isset($params['name']) ? (string)$params['name'] : '', 'png', lang('Picture')),
		$read['photo'] ? $read['photo']['format'] : 'png'
	);

	if (pg_upload_name_blocked($name)) {

		api_fail_validation(pg_upload_blocked_message($name), 'name');

	}

	$doc = $read['doc'];

	api_dry_run_stop('created', 'file', array(
		'name'   => $name,
		'width'  => (int)$doc->artboard->width,
		'height' => (int)$doc->artboard->height
	) + $read['words'] + array('laid' => $read['laid']));

	$laid = null;

	if ($read['ground']) {

		$laid = pg_picture_drawing_3d_ground($doc, $read['ground'], $folder, (int)$app['owner']['id'], api_file_drawing_3d_context());

		if (!$laid) {

			api_fail(503, 'service_unavailable', lang('This 3D draft\'s picture could not be fetched. Nothing was made. Try again later.'));

		}

		$doc = $laid['doc'];

	}

	$written = pg_picture_drawing_write((int)$app['owner']['id'], $doc, array(
		'folder'      => $folder,
		'name'        => $name,
		'description' => isset($params['description']) ? (string)$params['description'] : '',
		'photo'       => $read['photo'],
		'own'         => $laid ? pg_picture_drawing_3d_paths($laid) : array(),
		'panel'       => true,
		// Only a file any visitor may fetch is drawn into the picture.
		'paths'       => function($src) {

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');

			return ws_canvas_draw_picture_path($src, 0, 0);

		}
	));

	if ($written['error'] !== '') {

		if ($laid) {

			pg_picture_drawing_3d_forget($laid);

		}

		api_fail_server($written['error']);

	}

	$id = $written['file_id'];

	log_activity(lang(array(
		'string' => 'File ({var:1}) was drawn through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($written['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_announce('file.created', array('id' => $id, 'name' => $written['name']), array('listeners' => false));

	api_ok(array('file' => api_file_present(api_row(api_file_select() . " WHERE files.id = '" . $id . "' LIMIT 1"))) + $read['words'] + array(
		'laid'        => $read['laid'],
		'drawing'     => $laid ? ($laid['full'] ? 'full' : 'draft') : '',
		'pending'     => $written['pending'],
		'layers_kept' => $written['kept'],
		'layers_why'  => pg_image_editor_canvas_why_text($written['why'])
	), 201);

}
