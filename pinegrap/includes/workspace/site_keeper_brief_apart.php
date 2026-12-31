<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How the Site keeper is given texts that somebody else may have written:
 * as a tool's answer, never as the words of the person's side of a
 * conversation that carries tools. Loaded only where a request of the
 * keeper's job is met.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** The call whose answer holds what a run is given at its start. */
const WS_KEEPER_GIVEN_CALL = 'read_given';

/**
 * A text and its data blocks (pg_ai_data_block()) apart: each block's place
 * says where it is read. The blocks of the site's own settings stay. One
 * that never closes goes to its end with the others, and so does what follows
 * a line that begins as a block does and could not be read. Pure.
 *
 * @param string $text
 * @return array text, blocks: the blocks as they stood, in their order
 */
function ws_keeper_blocks_apart($text)
{
    $kept = array();
    $blocks = array();
    $end = '';

    foreach (explode("\n", (string) $text) as $line) {
        $read = true;
        $match = (($end === '') && (strpos($line, '<<<') === 0)) ? ws_keeper_reading('match', '/^<<<(?!end )([a-z0-9 ]+)>>>$/D', $line, $read) : array();

        if ($end !== '') {
            $blocks[count($blocks) - 1] .= "\n" . $line;
            $end = ($line === $end) ? '' : $end;
        } elseif (!$read) {
            $kept[] = '(The text that follows is in the answer of ' . WS_KEEPER_GIVEN_CALL . '.)';
            $blocks[] = $line;
            // No line is this one, so nothing closes it.
            $end = "\n";
        } elseif ($match && !in_array($match[1], array('duty', 'voice', 'content rules'), true)) {
            $kept[] = '(The text "' . $match[1] . '" is in the answer of ' . WS_KEEPER_GIVEN_CALL . '.)';
            $blocks[] = $line;
            $end = '<<<end ' . $match[1] . '>>>';
        } else {
            $kept[] = $line;
        }
    }

    return array('text' => implode("\n", $kept), 'blocks' => $blocks);
}

/**
 * The start of a conversation of the keeper's, with the data blocks of the
 * person's side moved into the answer of one call that is made already. Pure.
 *
 * @param array $start ws_ai_start(): ok, error, state
 * @return array
 */
function ws_keeper_brief_apart($start)
{
    $messages = array();

    foreach ((array) ($start['state']['messages'] ?? array()) as $message) {
        $apart = ((($message['role'] ?? '') === 'user') && is_string($message['content'] ?? null)) ? ws_keeper_blocks_apart($message['content']) : array('blocks' => array());

        if (!$apart['blocks']) {
            $messages[] = $message;
            continue;
        }

        $messages[] = array('content' => $apart['text']) + $message;
        $messages[] = array('role' => 'assistant', 'content' => '', 'tool_calls' => array(
            array('id' => WS_KEEPER_GIVEN_CALL, 'type' => 'function', 'function' => array('name' => WS_KEEPER_GIVEN_CALL, 'arguments' => '{}')),
        ));
        $messages[] = array('role' => 'tool', 'tool_call_id' => WS_KEEPER_GIVEN_CALL, 'content' => implode("\n\n", $apart['blocks']));
    }

    if ($messages) {
        $start['state']['messages'] = $messages;
    }

    return $start;
}
