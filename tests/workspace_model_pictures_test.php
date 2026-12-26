<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures and PDFs of a model assistant's conversation in the form its
 * provider takes (includes/workspace/model_pictures.php), through
 * ws_model_payload().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');

/**
 * What a provider is sent for a turn with a text, a picture and a PDF.
 *
 * @param string $provider
 * @param string $picture
 * @return array the body
 */
function workspace_model_pictures_sent($provider, $picture = 'data:image/png;base64,AAAA')
{
	return ws_model_payload($provider, 'm', array('messages' => array(
		array('role' => 'system', 'content' => 'Rules'),
		array('role' => 'user', 'content' => array(
			array('type' => 'text', 'text' => 'See:'),
			array('type' => 'image_url', 'image_url' => array('url' => $picture)),
			array('type' => 'file', 'file' => array('filename' => 'a.pdf', 'file_data' => 'data:application/pdf;base64,BBBB')),
		)),
	)));
}

function test_workspace_model_pictures_kept_where_the_api_takes_them()
{
	$parts = array(
		array('type' => 'text', 'text' => 'See:'),
		array('type' => 'image_url', 'image_url' => array('url' => 'data:image/png;base64,AAAA')),
		array('type' => 'file', 'file' => array('filename' => 'a.pdf', 'file_data' => 'data:application/pdf;base64,BBBB')),
	);

	foreach (array('custom', 'azure', 'openrouter', 'perplexity') as $id) {
		pg_assert_same($parts, workspace_model_pictures_sent($id)['messages'][1]['content'], $id . ' is sent what it always was');
	}

	pg_assert_same(array('input_text', 'input_image', 'input_file'), array_column(workspace_model_pictures_sent('openai')['input'][1]['content'], 'type'));
}

function test_workspace_model_pictures_a_pdf_not_taken_is_said()
{
	foreach (array('alibaba', 'deepseek', 'gemini') as $id) {
		$sent = workspace_model_pictures_sent($id)['messages'][1]['content'];
		pg_assert_same(array('text', 'image_url', 'text'), array_column($sent, 'type'), $id);
		pg_assert_contains('a.pdf could not be shown', $sent[2]['text'], $id);
	}

	$sent = workspace_model_pictures_sent('xai')['input'][1]['content'];
	pg_assert_same(array('input_text', 'input_image', 'input_text'), array_column($sent, 'type'));

	pg_assert_same(
		array('type' => 'document_url', 'document_url' => 'data:application/pdf;base64,BBBB', 'document_name' => 'a.pdf'),
		workspace_model_pictures_sent('mistral')['messages'][1]['content'][2]
	);
}

function test_workspace_model_pictures_an_address_where_only_the_picture_goes()
{
	$sent = workspace_model_pictures_sent('gemini', 'https://site.example/a.png')['messages'][1]['content'];
	pg_assert_contains('picture could not be shown', $sent[1]['text']);
	pg_assert_same('image_url', workspace_model_pictures_sent('mistral', 'https://site.example/a.png')['messages'][1]['content'][1]['type']);
}

function test_workspace_model_pictures_as_anthropic_takes_them()
{
	pg_assert_same(array(
		array('type' => 'text', 'text' => 'See:'),
		array('type' => 'image', 'source' => array('type' => 'base64', 'media_type' => 'image/png', 'data' => 'AAAA')),
		array('type' => 'document', 'source' => array('type' => 'base64', 'media_type' => 'application/pdf', 'data' => 'BBBB')),
	), array_map(function ($block) {
		return array_diff_key($block, array('cache_control' => 1));
	}, workspace_model_pictures_sent('anthropic')['messages'][0]['content']));

	pg_assert_same(array('type' => 'url', 'url' => 'https://site.example/a.png'), workspace_model_pictures_sent('anthropic', 'https://site.example/a.png')['messages'][0]['content'][1]['source']);

	// A type it refuses would fail the whole request.
	$sent = workspace_model_pictures_sent('anthropic', 'data:image/tiff;base64,AAAA')['messages'][0]['content'];
	pg_assert_same(array('text', 'document'), array_column($sent, 'type'));
	pg_assert_contains("See:\nThe picture could not be shown", $sent[0]['text']);
}

function test_workspace_model_pictures_after_a_tool_result()
{
	$sent = ws_model_payload('anthropic', 'm', array(
		'tools' => array(array('type' => 'function', 'function' => array('name' => 'view_image'))),
		'messages' => array(
			array('role' => 'user', 'content' => 'Look'),
			array('role' => 'assistant', 'content' => null, 'tool_calls' => array(array('id' => 'c1', 'function' => array('name' => 'view_image', 'arguments' => '{}')))),
			array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => '{"ok":1}'),
			array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => 'It follows'), array('type' => 'image_url', 'image_url' => array('url' => 'data:image/jpeg;base64,AAAA')))),
		),
	));

	pg_assert_same(array('tool_result', 'text', 'image'), array_column($sent['messages'][2]['content'], 'type'), 'one user turn, the result first');
}

function test_workspace_model_pictures_words_alone_as_before()
{
	$words = array(array('type' => 'text', 'text' => 'One'), array('type' => 'text', 'text' => 'Two'));

	foreach (array($words, "One\nTwo") as $content) {
		$sent = ws_model_payload('anthropic', 'm', array('messages' => array(array('role' => 'user', 'content' => $content))));
		pg_assert_same("One\nTwo", $sent['messages'][0]['content'][0]['text']);
		pg_assert_same(1, count($sent['messages'][0]['content']));
	}
}

function test_workspace_model_pictures_read_file_refuses_a_pdf_not_taken()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
	pg_assert_true(ws_ai_file_pdf_taken(), 'the site\'s own assistant');

	foreach (array('anthropic' => true, 'custom' => true, 'mistral' => true, 'openai' => true, 'alibaba' => false, 'deepseek' => false, 'gemini' => false, 'xai' => false) as $id => $taken) {
		ws_model_running(array('id' => 1, 'provider' => $id));
		$found = ws_ai_file_pdf_taken();
		ws_model_running(null);
		pg_assert_same($taken, $found, $id);
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
	pg_assert_true(strpos($source, 'if (!ws_ai_file_pdf_taken())') < strpos($source, "\$state['file_pdfs'] = array_merge("), 'asked before the PDF is put in the conversation');
}
