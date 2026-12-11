<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Finds the memory files that answer a question, best first, so a session
 * opens a few files instead of reading every INDEX.md line a word matches:
 * a common word ("screen", "save", "order") matches hundreds of index lines,
 * each about 200 characters, before the right file is seen.
 *
 * Every docs/memory/<folder>/<file>.md is read (the generated INDEX.md,
 * README.md, DECISIONS.md and core/fn-modules.md are not) and scored with
 * BM25 over its words, a word in the file name counting most, then the
 * description, then the `## ` question headings, then the body. Each result
 * is one line as an INDEX.md line reads ("folder/file.md: description"),
 * with "[decision]" when the file records a dated owner or architect
 * decision or is a decisions part.
 *
 * Usage:  php tools/memory_search.php [--limit=N] [--folder=NAME] <words…>
 *         --limit   results printed, 12 by default
 *         --folder  only that memory folder (ui, workflow, …)
 * Exit:   0 with results; 1 when nothing matches; 2 on usage.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

// The weight of a word by where it stands in a file.
define('MEMORY_SEARCH_WEIGHT_NAME', 6.0);
define('MEMORY_SEARCH_WEIGHT_DESCRIPTION', 4.0);
define('MEMORY_SEARCH_WEIGHT_HEADING', 2.0);
define('MEMORY_SEARCH_WEIGHT_BODY', 1.0);

// BM25's term frequency saturation and length normalisation.
define('MEMORY_SEARCH_K1', 1.2);
define('MEMORY_SEARCH_B', 0.75);

define('MEMORY_SEARCH_LIMIT', 12);
define('MEMORY_SEARCH_LINE', 220);

/**
 * Words too common in memory to tell files apart.
 * @return array word => true
 */
function memory_search_stop_words()
{
	static $words = null;

	if ($words === null) {
		$words = array_flip(array(
			'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from', 'has', 'how', 'if',
			'in', 'into', 'is', 'it', 'its', 'no', 'not', 'of', 'on', 'one', 'or', 'so', 'that', 'the', 'their', 'them',
			'then', 'there', 'these', 'they', 'this', 'to', 'was', 'what', 'when', 'where', 'which', 'who', 'why',
			'with', 'md', 'docs', 'memory',
		));
	}

	return $words;
}

/**
 * The words of a text as searched: lower case, letters and digits (an
 * underscore or a hyphen splits a code name into its parts, which are kept
 * beside the whole), stop words left out, a plural "s" taken off a word of
 * five letters or more.
 * @param string $text
 * @return array list of words, in order, repeated as often as they stand
 */
function memory_search_words($text)
{
	$stop = memory_search_stop_words();
	$text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
	$words = array();

	preg_match_all('/[\p{L}\p{N}]+(?:[_-][\p{L}\p{N}]+)*/u', $text, $matches);

	foreach ($matches[0] as $token) {
		$parts = preg_split('/[_-]/', $token);

		if (count($parts) > 1) {
			$parts[] = str_replace(array('_', '-'), '', $token);
		}

		foreach ($parts as $part) {
			if (($part === '') || isset($stop[$part])) {
				continue;
			}

			$words[] = memory_search_stem($part);
		}
	}

	return $words;
}

/**
 * A word's searched form: "screens" and "screen" are one word.
 * @param string $word
 * @return string
 */
function memory_search_stem($word)
{
	if ((strlen($word) >= 5) && (substr($word, -1) === 's') && (substr($word, -2) !== 'ss')) {
		return substr($word, 0, -1);
	}

	return $word;
}

/**
 * The parts of a memory file that are searched.
 * @param string $name     the file name without .md
 * @param string $content  the whole file
 * @return array 'description', 'decision' (bool), 'terms' (word => weighted count), 'length' (weighted words)
 */
function memory_search_document($name, $content)
{
	$content = str_replace("\r", '', (string) $content);
	$description = '';
	$body = $content;

	if (preg_match('/\A---\n(.*?)\n---\n?/s', $content, $match)) {
		$body = (string) substr($content, strlen($match[0]));

		if (preg_match('/^description:\s*(.*)$/m', $match[1], $found)) {
			$description = trim($found[1]);
		}
	}

	$headings = array();
	$rest = array();

	foreach (explode("\n", $body) as $line) {
		if (strncmp($line, '## ', 3) === 0) {
			$headings[] = substr($line, 3);
		} elseif (strncmp($line, 'Related:', 8) !== 0) {
			$rest[] = $line;
		}
	}

	$terms = array();
	$length = 0.0;
	$fields = array(
		array($name, MEMORY_SEARCH_WEIGHT_NAME),
		array($description, MEMORY_SEARCH_WEIGHT_DESCRIPTION),
		array(implode("\n", $headings), MEMORY_SEARCH_WEIGHT_HEADING),
		array(implode("\n", $rest), MEMORY_SEARCH_WEIGHT_BODY),
	);

	foreach ($fields as $field) {
		foreach (memory_search_words($field[0]) as $word) {
			$terms[$word] = (isset($terms[$word]) ? $terms[$word] : 0.0) + $field[1];
			$length += $field[1];
		}
	}

	$decision = (strncmp($name, 'decisions-made', 14) === 0)
		|| (bool) preg_match('/\b(?:owner|architect)(?: decision| decided| approved)?(?: on)?,? \(?\d{4}-\d{2}-\d{2}\b/i', $body);

	return array('description' => $description, 'decision' => $decision, 'terms' => $terms, 'length' => $length);
}

/**
 * The files that match the query, best first. Every query word counts; a
 * file that holds more of them ranks above one that holds a single word
 * many times.
 * @param array $documents  key => memory_search_document()
 * @param string $query
 * @param int $limit
 * @return array list of array(key, score)
 */
function memory_search_rank(array $documents, $query, $limit)
{
	$words = array_values(array_unique(memory_search_words($query)));

	if (!$words || !$documents) {
		return array();
	}

	$count = count($documents);
	$total = 0.0;
	$frequency = array_fill_keys($words, 0);

	foreach ($documents as $document) {
		$total += $document['length'];

		foreach ($words as $word) {
			if (isset($document['terms'][$word])) {
				$frequency[$word]++;
			}
		}
	}

	$average = max(1.0, $total / $count);
	$scores = array();

	foreach ($documents as $key => $document) {
		$score = 0.0;
		$held = 0;

		foreach ($words as $word) {
			if (!isset($document['terms'][$word])) {
				continue;
			}

			$held++;
			$tf = $document['terms'][$word];
			$idf = log(1 + ($count - $frequency[$word] + 0.5) / ($frequency[$word] + 0.5));
			$norm = MEMORY_SEARCH_K1 * (1 - MEMORY_SEARCH_B + MEMORY_SEARCH_B * $document['length'] / $average);
			$score += $idf * ($tf * (MEMORY_SEARCH_K1 + 1)) / ($tf + $norm);
		}

		if ($held) {
			// The share of the query words a file holds weighs the score.
			$scores[$key] = $score * $held / count($words);
		}
	}

	arsort($scores);
	$ranked = array();

	foreach (array_slice($scores, 0, max(1, (int) $limit), true) as $key => $score) {
		$ranked[] = array($key, $score);
	}

	return $ranked;
}

/**
 * One result line, as an INDEX.md line reads.
 * @param string $key  folder/file.md
 * @param array $document
 * @return string
 */
function memory_search_line($key, array $document)
{
	$line = $key . ': ' . $document['description'];

	if (strlen($line) > MEMORY_SEARCH_LINE) {
		$line = rtrim(substr($line, 0, MEMORY_SEARCH_LINE - 3)) . '...';
	}

	return $line . ($document['decision'] ? ' [decision]' : '');
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER')) {
	return;
}

$limit = MEMORY_SEARCH_LIMIT;
$folder = '';
$query = array();

foreach (array_slice($argv, 1) as $arg) {
	if (strncmp($arg, '--limit=', 8) === 0) {
		$limit = max(1, (int) substr($arg, 8));
	} elseif (strncmp($arg, '--folder=', 9) === 0) {
		$folder = trim(substr($arg, 9), '/');
	} else {
		$query[] = $arg;
	}
}

if (!$query || (($folder !== '') && !preg_match('/^[a-z0-9_-]+$/', $folder))) {
	fwrite(STDERR, "Usage: php tools/memory_search.php [--limit=N] [--folder=NAME] <words...>\n");
	exit(2);
}

$root = dirname(__DIR__) . '/docs/memory';
$documents = array();

foreach (glob($root . '/' . ($folder !== '' ? $folder : '*') . '/*.md') as $path) {
	$file = basename($path);
	$key = basename(dirname($path)) . '/' . $file;

	if (in_array($file, array('INDEX.md', 'README.md', 'DECISIONS.md'), true) || ($key === 'core/fn-modules.md')) {
		continue;
	}

	$documents[$key] = memory_search_document(substr($file, 0, -3), (string) file_get_contents($path));
}

$ranked = memory_search_rank($documents, implode(' ', $query), $limit);

if (!$ranked) {
	fwrite(STDERR, "No memory file matches.\n");
	exit(1);
}

foreach ($ranked as $result) {
	echo memory_search_line($result[0], $documents[$result[0]]), "\n";
}
