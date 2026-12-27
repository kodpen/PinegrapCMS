<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's 3d topic (includes/fn/agent_guide.php): how an application
 * makes a picture with the look of a 3D render over the API and lays it under
 * the words of a file. The registry lists it only while the site can make 3D
 * drawings. How a recipe is written is the drawing service's own guide,
 * GET /files/drawings/3d-guide, never copied here. The routes are no MCP
 * tools, so they are named by their address; tests/api_drawing_3d_test.php
 * holds that each of them is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

function pg_agent_guide_3d_sections() {

	return array(

		array(
			'id'      => 'what',
			'heading' => 'What a 3D drawing is for',
			'lines'   => array(
				'Things, scenes and covers. A chart, a diagram or an icon of one colour stays an svg of {tool:files.drawings.create}.',
				'It is made from a recipe, a small JSON text that names things, places and colours. No word, price or number is asked of a drawing: they are texts laid over it, which the site translates.'
			)
		),

		array(
			'id'      => 'steps',
			'heading' => 'How one is made',
			'lines'   => array(
				'1. {tool:files.drawings.3d_guide}, once: how a recipe is written, the ready things, and with for (what the picture is for) the two nearest examples.',
				'2. {tool:files.drawings.3d_drafts.create} with scene, the recipe as a JSON text. size in it is the picture\'s size in pixels.',
				'3. Look at it: over MCP the picture comes with the answer, else {tool:files.drawings.3d_drafts.picture}. Read its notes. While state is running, ask {tool:files.drawings.3d_drafts.get} again.',
				'4. Mend it at most twice: {tool:files.drawings.3d_drafts.create} with from (its id) and change, only what is new.',
				'5. {tool:files.drawings.create} with drawing (its id) and layers or svg: a file whose words stay texts. The full size is drawn by itself. What stands on a thing, a price on its tag, goes into operations: {"op":"add","type":"text","text":"-20 %","on":{"drawing":"<id>","item":"tag"}}; dry_run answers in laid where it would stand. Such a thing has "blank": true in the recipe.'
			)
		),

		array(
			'id'      => 'channel',
			'heading' => 'On a channel\'s canvas',
			'lines'   => array(
				array('text' => 'New: {tool:workspace.channels.canvases.create} with drawing, an svg over it if you like, and operations for what stands on a thing, written as for a file.', 'module' => 'workspace'),
				array('text' => 'Changed ("make the box green"): {tool:files.drawings.3d_drafts.create} with message_id, from (the layer) and a small change, then {tool:workspace.messages.canvas.edit} with {"op":"redraw","layer":"<layer>","drawing":"<id>"}: its place and the words on it stay.', 'module' => 'workspace')
			)
		),

		array(
			'id'      => 'rules',
			'heading' => 'Rules',
			'lines'   => array(
				'A title goes into room, the empty space beside the things in the pixels of board; leave width and height out, so that the file is as large as board. What you say of free space comes from free and room.',
				'An svg over a drawing paints no ground of its own.',
				'Every draft counts in the day\'s number of the site\'s licence; left_today in its answer says how many are left. 429 quota_exceeded: stop until resets_at. 422: the message names the place of the recipe to mend.',
				'A draft is kept for two days, for the application that made it alone.'
			)
		)

	);

}
