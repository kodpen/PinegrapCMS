<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of the Assistant's draw_picture
 * (includes/fn/designer_ai_picture.php) found: each holds what the fixed
 * code does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');

function test_designer_ai_picture_hunt_doc_that_cannot_be_kept_is_refused()
{
	// A canvas version refuses a document holding a data: address, so the
	// picture would be saved blank and never drawn.
	$made = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'text', 'text' => 'see data:image/png;base64,AAAA')), array('roboto' => 'Roboto'));

	pg_assert_true($made['error'] !== '', 'refused before anything is saved');
	pg_assert_contains('Nothing was drawn', $made['error'], 'the model is told nothing was drawn');
	pg_assert_same(null, $made['doc'], 'no document');

	$fine = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'text', 'text' => "مرحبا \u{1F600}")), array('roboto' => 'Roboto'));
	pg_assert_same('', $fine['error'], 'right-to-left text and emoji are kept');
}
