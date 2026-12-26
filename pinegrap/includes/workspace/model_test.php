<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether a model assistant passed the ability and security
 * test. A model assistant is offered in a person's talk, a note's question
 * and the daily digest only while its test holds (ws_talk_assistants(),
 * access.php). Pinegrap AI and Claude take no test and are not asked here.
 *
 * Loaded by ws_talk_model_rows(), so on every panel page: it stays small.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!function_exists('ws_model_test_passed')) {
    /**
     * Does the test of a model assistant hold now? Until the test itself is
     * there no model assistant has passed one.
     *
     * With an empty $assistant: has any model assistant passed? Asked first,
     * so a site where none did reads no list of them. The answer is read
     * anew once a running request asks its rights again (ws_person_asks,
     * ws_person_ask_again()), and the read never runs the test.
     *
     * @param string $assistant "model:<id>"; '' for any of them
     * @param string $part      '' the talk as a whole; 'pictures' whether it
     *                          is shown pictures and the screen
     * @return bool
     */
    function ws_model_test_passed($assistant, $part = '')
    {
        return false;
    }
}
