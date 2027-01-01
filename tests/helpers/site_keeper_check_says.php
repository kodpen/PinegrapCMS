<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stands in for the model that checks a source's facts
 * (includes/workspace/site_keeper_research_check.php): reads its question back
 * out of the messages and answers for every sentence and line of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The sentences and the lines of each item a question holds.
 *
 * @param array[] $messages ws_keeper_research_check_asked()
 * @return array[]|null each with sentences, numbers (theirs) and lines (the numbers of the lines); null where it is another question
 */
function site_keeper_check_asked($messages)
{
	if (strpos((string) $messages[0]['content'], 'You check facts taken from web pages') !== 0) {
		return null;
	}

	$items = array();

	foreach (array_slice(explode('The sentences, ', $messages[1]['content']), 1) as $item) {
		list($sentences, $lines) = explode('The lines of the facts, ', $item);
		preg_match_all('/^\[(\d+)\] (.*)$/m', $sentences, $said);
		preg_match_all('/^(\d+)\. /m', $lines, $numbers);
		$items[] = array('sentences' => $said[2], 'numbers' => array_map('intval', $said[1]), 'lines' => array_map('intval', $numbers[1]));
	}

	return $items;
}

/**
 * The answer: nobody for a sentence that is not named, none speaks of a text,
 * every line a fact.
 *
 * @param array[]  $messages
 * @param string[] $to sentence => letter; '' leaves it out
 * @return array|null as pg_ai_chat(); null where it is another question
 */
function site_keeper_check_says($messages, $to = array())
{
	$items = site_keeper_check_asked($messages);

	if ($items === null) {
		return null;
	}

	$said = array();

	foreach ($items as $at => $item) {
		$letters = array();

		foreach ($item['sentences'] as $place => $text) {
			$letters[$item['numbers'][$place]] = $to[$text] ?? 'n';
		}

		$said[$at + 1] = array('texts' => (object) array_fill_keys(array_keys($letters), 'none'), 'to' => (object) array_filter($letters, 'strlen'), 'facts' => $item['lines'], 'no_facts' => array());
	}

	return array('ok' => true, 'text' => json_encode((count($said) > 1) ? array('items' => (object) $said) : $said[1]));
}
