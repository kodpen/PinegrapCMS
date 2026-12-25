<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines of a stock count (erp_stock_count.php) on a phone: the
 * sentences about a line stand under the product's name over the whole width,
 * the four figures on one row under it, and the headings still sort.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_erp_stock_count_phone_notes_stand_under_the_name()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock_count.php');

	pg_assert_contains("\$notes .= '<div class=\"pg-text-2 fg-secondary\">' . h(\$text) . '</div>';", $screen, 'a note is a line of its own');
	pg_assert_contains("</div>' : '') . \$notes . '</td>", $screen, 'after the product\'s name and code');
	pg_assert_contains("<td class=\"text-end\" data-sort=\"' . \$system . '\">' . h(erp_quantity_text(\$system)) . '</td>", $screen, 'the Stock cell holds the number alone');
	pg_assert_contains("(int) \$row['system'] . '\">' . ((\$row['system'] === null) ? '&ndash;' : h(erp_quantity_text(\$row['system']))) . '</td>", $screen, 'a deleted product\'s line too');
}

function test_erp_stock_count_phone_layout()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('erp-count-table', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock_count.php'));
	pg_assert_same(1, preg_match('/@media \(max-width: 575\.98px\) \{\s*\.erp-list-table\.erp-count-table > :is\(thead, tbody\) > tr:not\(\[data-pg-sort-fixed\]\) \{[^}]*display: grid;/', $css), 'one grid for the headings and the lines');
	pg_assert_same(1, preg_match('/\.erp-list-table\.erp-count-table > :is\(thead, tbody\) > tr > :first-child \{[^}]*grid-column: 1 \/ -1;/', $css), 'the name takes the whole width');
	pg_assert_false((bool) preg_match('/\.erp-count-table > thead \{[^}]*(display: none|clip)/', $css), 'the headings stay and sort');
}

// "Zur Zählung hinzufügen" ran out of both sides of its button.
function test_erp_stock_count_phone_add_button_wraps()
{
	pg_assert_contains("w-100 text-wrap\">' . lang('Add to the count')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock_count.php'), 'a long label takes a second line');
}
