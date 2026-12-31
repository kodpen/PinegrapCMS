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
 * the names "Add value" offers (ws_flow_mail_family_words()). `fields`
 * ($event) gives the fields it builds, each empty; `copied` says its links go
 * in a mail with a copy too (ws_flow_mail_family_names()). Pure.
 *
 * @return array event => array file, build, words, fields, copied
 */
function ws_flow_mail_families()
{
    $subscription = array(
        'file'  => 'flow_mail_fields_subscription.php',
        'build' => 'ws_flow_mail_subscription_build',
        'words' => 'ws_flow_mail_subscription_words',
        'fields' => function ($event) {
            return ws_flow_mail_subscription_empty_fields($event);
        },
        'copied' => false,
    );
    $review = array(
        'file'  => 'flow_mail_fields_review.php',
        'build' => 'ws_flow_mail_review_build',
        'words' => 'ws_flow_mail_review_words',
        'fields' => function ($event) {
            return ws_flow_mail_review_fields(array());
        },
        'copied' => true,
    );
    $access = array(
        'file'  => 'flow_mail_fields_access.php',
        'build' => 'ws_flow_mail_access_build',
        'words' => 'ws_flow_mail_access_words',
        'fields' => function ($event) {
            return ws_flow_mail_access_fields(pg_access_ending_fields(array()), array());
        },
        'copied' => false,
    );
    $cart = array(
        'file'  => 'flow_mail_fields_cart.php',
        'build' => 'ws_flow_mail_cart_build',
        'words' => 'ws_flow_mail_cart_words',
        'fields' => function ($event) {
            return ws_flow_mail_cart_fields(0, '');
        },
        'copied' => false,
    );
    $credit = array(
        'file'  => 'flow_mail_fields_credit.php',
        'build' => 'ws_flow_mail_credit_build',
        'words' => 'ws_flow_mail_credit_words',
        'fields' => function ($event) {
            return ws_flow_mail_credit_fields(pg_credit_mail_fields(array()), array());
        },
        'copied' => false,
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

/**
 * The names of the fields an event's family builds, whatever the record says:
 * what a campaign profile's text may hold to read the same in a flow
 * (campaign_profile_flow.php). Pure but for lang().
 *
 * @param string $event
 * @return array name => '' for a plain field, 'person' for a link only the
 *               record's person gets, 'copied' for one a copy of that mail
 *               keeps; a link the event never fills is a plain field
 */
function ws_flow_mail_family_names($event)
{
    $family = ws_flow_mail_families()[(string) $event] ?? null;
    $names = array();

    if ($family === null) {
        return $names;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $family['file']);
    $filled = array_column((array) call_user_func($family['words'], $event), 'key');

    foreach (call_user_func($family['fields'], $event) as $field) {
        $link = !empty($field['link']) && in_array($field['name'], $filled, true);
        $names[(string) $field['name']] = $link ? ($family['copied'] ? 'copied' : 'person') : '';
    }

    return $names;
}
