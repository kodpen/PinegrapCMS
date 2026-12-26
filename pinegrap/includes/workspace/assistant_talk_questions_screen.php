<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words of the questions an assistant asks in a talk
 * (assets/js/pg_assistant_questions.js): the channel stack's own and the
 * talk's. Read by pg_assistant_talk_questions_kit() where a question or the
 * line of an answer is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * @return array key => text, its holes {1}, {2}
 */
function ws_talk_questions_words()
{
    return ws_question_stack_js_strings() + array(
        'aq_title'                   => lang('Agent question'),
        'close'                      => lang('Close'),
        'error_generic'              => lang('Something went wrong. Please try again.'),
        'open_yours'                 => lang('Waiting for you'),
        'poll_multiple'              => lang('Multiple choice'),
        'poll_other_placeholder'     => lang('Write your own answer'),
        'poll_picture_open'          => ws_js_template('Open the picture of {var:1}', 1),
        'poll_pictures_count'        => ws_js_template('{var:1} pictures', 1),
        'poll_question'              => lang('Question'),
        'poll_question_picture_open' => lang('Open the question\'s picture'),
        'poll_recommended'           => lang('Recommended'),
        'send'                       => lang('Send'),
        // The talk's own: one Send for them all.
        'qa_count'                   => ws_js_template('{var:1} of {var:2} questions answered', 2),
        'qa_ready'                   => lang('Every question is answered. Send takes them all.'),
        'qa_skip'                    => lang('Go on without answering'),
    );
}
