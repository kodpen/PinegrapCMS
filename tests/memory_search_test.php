<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of tools/memory_search.php: the words a text is
 * searched by, a memory file's searched parts and the ranking.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The tool returns before its command line part when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/memory_search.php');

function test_memory_search_words_split_code_names_and_drop_stop_words()
{
	pg_assert_same(array('wait', 'box'), memory_search_words('The Wait box'));
	pg_assert_same(array('ws', 'recurrence', 'run', 'wsrecurrencerun'), memory_search_words('ws_recurrence_run()'));
	pg_assert_same(array('screen', 'screen', 'class'), memory_search_words('screens screen class'), 'a plural s goes, a double s stays');
	pg_assert_same(array('ışık', 'çağrı'), memory_search_words('ışık Çağrı'), 'letters beyond ASCII are kept and lowered');
}

function test_memory_search_document_parts()
{
	$document = memory_search_document('flows-wait-box', "---\nname: flows-wait-box\ndescription: The Wait box of a flow\n---\n\n## Where does it wait?\n- Owner (2026-11-10): at most 90 days.\n\nRelated: docs/memory/ui/other.md\n");

	pg_assert_same('The Wait box of a flow', $document['description']);
	pg_assert_true($document['decision'], 'a dated owner line is a decision');
	pg_assert_true(!isset($document['terms']['other']), 'the Related line is not searched');
	pg_assert_true($document['terms']['wait'] > $document['terms']['days'], 'a word in the name and description weighs more than one in the body');
	pg_assert_true(memory_search_document('decisions-made-product-9', "---\nname: x\ndescription: y\n---\n")['decision'], 'a decisions part is marked');
	pg_assert_false(memory_search_document('plain', "---\nname: plain\ndescription: y\n---\n- Owner asked for it.\n")['decision'], 'an undated mention is none');
}

function test_memory_search_rank_prefers_files_holding_every_word()
{
	$documents = array(
		'a/flows-wait-box.md' => memory_search_document('flows-wait-box', "---\ndescription: The Wait box of a flow\n---\n- A flow waits.\n"),
		'a/screen-list.md' => memory_search_document('screen-list', "---\ndescription: A list screen\n---\n- wait wait wait wait wait\n"),
		'a/other.md' => memory_search_document('other', "---\ndescription: Nothing alike\n---\n- Text.\n"),
	);

	$ranked = memory_search_rank($documents, 'wait box', 5);

	pg_assert_same('a/flows-wait-box.md', $ranked[0][0]);
	pg_assert_same(2, count($ranked), 'a file holding no query word is not listed');
	pg_assert_same(array(), memory_search_rank($documents, 'the of', 5), 'stop words alone match nothing');
	pg_assert_same(1, count(memory_search_rank($documents, 'wait', 1)), 'the limit holds');
}

function test_memory_search_line_reads_as_an_index_line()
{
	$document = memory_search_document('x', "---\ndescription: " . str_repeat('word ', 80) . "\n---\n- Owner (2026-11-10): yes.\n");
	$line = memory_search_line('ui/x.md', $document);

	pg_assert_true(strncmp($line, 'ui/x.md: word word', 18) === 0);
	pg_assert_true(strlen($line) <= MEMORY_SEARCH_LINE + strlen(' [decision]'));
	pg_assert_true(substr($line, -11) === ' [decision]');
}
