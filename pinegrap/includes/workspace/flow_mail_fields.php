<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ^^fields^^ of a flow's e-mail box that are built as the
 * mail is sent, from the record that started the run: what a campaign
 * profile of the same moment fills. They are the mail's alone, given to no
 * other box, start value or webhook. Each family of events has a file of its
 * own (flow_mail_fields_<family>.php); this one says which family an event
 * is of, and gives the editor their names.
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
 * The families, each event under one. A family names two functions of its
 * file: `build` ($event, $payload, $owner, $to, $now) answers fields,
 * unless_named and not_due (ws_flow_mail_family()); `words` ($event) answers
 * the names "Add value" offers (ws_flow_mail_family_words()). Pure.
 *
 * @return array event => array file, build, words
 */
function ws_flow_mail_families()
{
    $subscription = array(
        'file'  => 'flow_mail_fields_subscription.php',
        'build' => 'ws_flow_mail_subscription_build',
        'words' => 'ws_flow_mail_subscription_words',
    );
    $review = array(
        'file'  => 'flow_mail_fields_review.php',
        'build' => 'ws_flow_mail_review_build',
        'words' => 'ws_flow_mail_review_words',
    );
    $access = array(
        'file'  => 'flow_mail_fields_access.php',
        'build' => 'ws_flow_mail_access_build',
        'words' => 'ws_flow_mail_access_words',
    );
    $cart = array(
        'file'  => 'flow_mail_fields_cart.php',
        'build' => 'ws_flow_mail_cart_build',
        'words' => 'ws_flow_mail_cart_words',
    );
    $credit = array(
        'file'  => 'flow_mail_fields_credit.php',
        'build' => 'ws_flow_mail_credit_build',
        'words' => 'ws_flow_mail_credit_words',
    );

    return array(
        'subscription.renewed'       => $subscription,
        'subscription.failed'        => $subscription,
        'subscription.cancelled'     => $subscription,
        'subscription.price_changed' => $subscription,
        'subscription.updated'       => $subscription,
        'order.review_due'           => $review,
        'access.ending'              => $access,
        'order.abandoned'            => $cart,
        'credit.issued'              => $credit,
        'credit.expiring'            => $credit,
        'credit.expired'             => $credit,
    );
}

/**
 * What the run's family builds for one mail, from the record as it stands
 * now, a box after a Wait included, in the language the mail is written in.
 *
 * A field with `link` opens something for whoever holds the mail. Its value
 * is filled in the body alone: the run keeps the subject it sent
 * (ws_flow_mail_subject_fields()).
 *
 * @param array $action the box's action, its sender normalized
 * @param array $owner  the flow's owner
 * @param array $run    ws_flow_runs row, an empty array for none
 * @param array $person ws_flow_mail_person() for a box that writes to the
 *                      record's person, else an empty array
 * @param int   $now
 * @return array fields (replace_variables() fields, `link` on some),
 *               unless_named (names put at the body's end when its text
 *               leaves them out), not_due (why nothing is sent, '' when the
 *               mail goes)
 */
function ws_flow_mail_family($action, $owner, $run, $person, $now)
{
    $none = array('fields' => array(), 'unless_named' => array(), 'not_due' => '');
    $context = !empty($run) ? ws_flow_run_context($run) : array();
    $event = (string) ($context['event'] ?? '');
    $family = ws_flow_mail_families()[$event] ?? null;

    if ($family === null) {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $family['file']);

    // The record's person alone, with no copy to anybody else.
    $to = array(
        'person' => ((string) ($person['email'] ?? '') !== ''),
        'copied' => ((string) ($action['sender']['bcc'] ?? '') !== ''),
    );
    $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();

    return ws_flow_mail_in_language($action, function () use ($family, $event, $payload, $owner, $to, $now) {
        return call_user_func($family['build'], $event, $payload, $owner, $to, $now);
    }) + $none;
}

/**
 * Why the person of a run's record is not written to now, by any message:
 * what the e-mail box of its family asks before the customer's mail goes
 * (not_due of ws_flow_mail_family()), for the SMS and WhatsApp boxes, which
 * have no fields of their own.
 *
 * @param array $owner the flow's owner
 * @param array $run   ws_flow_runs row
 * @return string '' while they may be written to, and for a run of no family
 */
function ws_flow_record_not_due($owner, $run)
{
    return (string) ws_flow_mail_family(array(), $owner, $run, array('email' => '-'), time())['not_due'];
}

/**
 * The fields as a mail's subject takes them: a link empty, so a [[...||...]]
 * block takes its else part and no link reaches the run's kept result. Pure.
 *
 * @param array $fields
 * @return array
 */
function ws_flow_mail_subject_fields($fields)
{
    return array_map(function ($field) {
        return !empty($field['link']) ? array('data' => '') + $field : $field;
    }, (array) $fields);
}

/**
 * The fields the editor offers in "Add value" for each start: a short name
 * for the chip and what the field holds, in the profile form's words.
 *
 * @return array event => array of array key, label, word
 */
function ws_flow_mail_family_words()
{
    $words = array();

    foreach (ws_flow_mail_families() as $event => $family) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $family['file']);
        $words[$event] = (array) call_user_func($family['words'], $event);
    }

    return $words;
}
