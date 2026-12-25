<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ActivityPub inbox (ap_inbox.php): what other servers deliver to the
 * site's actor. A delivery is checked in this order: the sender is not
 * blocked (ap_blocks, by actor or domain, before any key is fetched), the
 * HTTP Signature verifies (pg_ap_verify()), and the key belongs to the
 * activity's actor. Then pg_ap_inbox_plan() reads the activity into actions
 * and pg_ap_inbox_apply() carries them out:
 *
 *   Follow of the actor     an ap_followers row and an Accept queued in ap_outbox
 *   Undo Follow             the row removed
 *   Like, Announce          one ap_reactions row per actor, kind and object
 *   Undo Like / Announce    that row removed
 *   Delete of the actor     its follower row, reactions and comments removed
 *   Create(Note) replying   handed to pg_ap_reply_receive() when it exists,
 *     to one of our objects  only a public or unlisted note
 *   Update(Note) of a reply handed to pg_ap_reply_updated(): the same checks,
 *                           only the comment's text changes
 *   Delete of a note        handed to pg_ap_reply_deleted() when it exists
 *
 * Anything else is answered 202 and written to the inbox log. Every action
 * is idempotent, so a repeated delivery (a retry, or a replayed request
 * inside the signature window) changes nothing and queues no second Accept.
 *
 * The planner is a pure function of the activity and the actor's addresses,
 * so the tests check it without a database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

// The largest delivery the inbox reads; a Mastodon activity is a few KB.
if (!defined('PG_AP_INBOX_MAX_BODY')) {
    define('PG_AP_INBOX_MAX_BODY', 262144);
}

// The inbox log is moved aside to inbox.log.1 above this size.
if (!defined('PG_AP_INBOX_LOG_MAX')) {
    define('PG_AP_INBOX_LOG_MAX', 524288);
}

/**
 * The address an ActivityPub value names: the string itself, or the id of
 * an embedded object.
 *
 * @param mixed $value
 * @return string '' when there is none
 */
function pg_ap_id($value)
{
    if (is_string($value)) {
        return $value;
    }

    if (is_array($value) && isset($value['id']) && is_string($value['id'])) {
        return $value['id'];
    }

    return '';
}

/**
 * An activity's or object's type when it is one name; '' when it is
 * missing or given as a list, which none of the types read here is.
 *
 * @param mixed $value the activity or object
 * @return string
 */
function pg_ap_inbox_type($value)
{
    return (is_array($value) && isset($value['type']) && is_string($value['type'])) ? $value['type'] : '';
}

/**
 * The inbox log's line for a delivery, cut to a bounded length: the actor's
 * address comes from the sender and may be as long as the body.
 *
 * @param int    $status
 * @param array  $activity
 * @param string $actor
 * @param array  $done     pg_ap_inbox_apply()
 * @return string
 */
function pg_ap_inbox_log_line($status, $activity, $actor, $done)
{
    $type = pg_ap_inbox_type($activity);
    $line = (int) $status . ' ' . (($type !== '') ? $type : '?') . ' ' . (string) $actor . ': ' . implode(', ', array_map('strval', (array) $done));

    return (strlen($line) > 1000) ? substr($line, 0, 997) . '...' : $line;
}

/**
 * The host of an address, lower-case, without the root's trailing dot:
 * `spam.example.` resolves to the same server as `spam.example`, so a
 * domain block must cover both.
 *
 * @param string $url
 * @return string
 */
function pg_ap_host($url)
{
    return rtrim(strtolower((string) parse_url((string) $url, PHP_URL_HOST)), '.');
}

/**
 * An actor address in the form an actor block compares: the scheme and the
 * host lower-case (pg_ap_address()), the path as it is, without its
 * fragment, the host's trailing dot or the scheme's default port. A server
 * that writes its actor's host in capitals, with a dot or with :443 names
 * the same account; two paths that differ in a letter's case or accent are
 * two accounts.
 *
 * @param string $url
 * @return string
 */
function pg_ap_actor_block_form($url)
{
    $url = pg_ap_address(preg_replace('/#.*$/', '', trim((string) $url)));

    if (!preg_match('~^(https?)://([^/?#]*)(.*)$~s', $url, $match)) {
        return $url;
    }

    $authority = preg_replace('~^[^@]*@~', '', $match[2]);
    $port = '';

    if (preg_match('~^(.*):([0-9]+)$~', $authority, $parts)) {
        $authority = $parts[1];
        $port = (($match[1] === 'https') && ($parts[2] === '443')) || (($match[1] === 'http') && ($parts[2] === '80')) ? '' : ':' . (int) $parts[2];
    }

    return $match[1] . '://' . rtrim($authority, '.') . $port . $match[3];
}

/**
 * Whether an actor is blocked: listed itself, or its host is a blocked
 * domain or under one.
 *
 * @param string $actor_id the actor's address (or a key id)
 * @param array  $blocks   rows with kind ('actor' or 'domain') and value
 * @return bool
 */
function pg_ap_blocked($actor_id, $blocks)
{
    $actor_id = preg_replace('/#.*$/', '', (string) $actor_id);
    $host = pg_ap_host($actor_id);
    $actor_form = pg_ap_actor_block_form($actor_id);

    foreach ((array) $blocks as $block) {
        $value = isset($block['value']) ? trim((string) $block['value']) : '';

        if ($value === '') {
            continue;
        }

        if ($block['kind'] === 'actor') {
            if (($actor_form !== '') && (pg_ap_actor_block_form($value) === $actor_form)) {
                return true;
            }
        } else {
            $domain = strtolower(ltrim($value, '.'));

            if (($host !== '') && (($host === $domain) || (substr($host, -strlen($domain) - 1) === '.' . $domain))) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The blocked actors and domains (ap_blocks).
 *
 * @return array
 */
function pg_ap_blocks()
{
    $rows = array();
    $result = db_q("SELECT kind, value FROM ap_blocks");

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * Whether the signing key speaks for the activity's actor: the key's owner,
 * or the key id without its fragment, is the actor.
 *
 * @param array $activity
 * @param array $verified pg_ap_verify()'s answer
 * @return bool
 */
function pg_ap_inbox_authorized($activity, $verified)
{
    $actor = pg_ap_id(isset($activity['actor']) ? $activity['actor'] : '');

    if (($actor === '') || empty($verified['ok'])) {
        return false;
    }

    $signer = ($verified['owner'] !== '') ? $verified['owner'] : preg_replace('/#.*$/', '', (string) $verified['key_id']);

    return $signer === $actor;
}

/**
 * Whether an address is one of the site's own: under its base address.
 *
 * @param string $id
 * @param array  $site pg_ap_site() (base is used)
 * @return bool
 */
function pg_ap_is_ours($id, $site)
{
    $base = (string) $site['base'];

    return ($id !== '') && ($base !== '') && (strpos($id, $base) === 0);
}

/**
 * Whether an object is addressed to the public: the Public collection in its
 * to or cc, as Mastodon sends a public (to) or unlisted (cc) post, in any of
 * the forms JSON-LD allows. A direct or followers-only post has none.
 *
 * @param array $object
 * @return bool
 */
function pg_ap_addressed_to_public($object)
{
    $public = array('https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public');

    foreach (array('to', 'cc') as $field) {
        $values = isset($object[$field]) ? $object[$field] : array();

        foreach ((is_array($values) && !isset($values['id'])) ? $values : array($values) as $value) {
            if (in_array(pg_ap_id($value), $public, true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The key of a reaction: one per kind, actor and object.
 *
 * @param string $kind 'like' or 'announce'
 * @param string $actor_id
 * @param string $object_id
 * @return string sha1
 */
function pg_ap_reaction_key($kind, $actor_id, $object_id)
{
    return sha1($kind . "\n" . $actor_id . "\n" . $object_id);
}

/**
 * The Accept that answers a Follow. Its id follows from the Follow's, so a
 * repeated Follow answers with the same Accept.
 *
 * @param array $follow the Follow as received
 * @param array $site   pg_ap_site()
 * @return array
 */
function pg_ap_accept_activity($follow, $site)
{
    $urls = pg_ap_urls($site);

    return array(
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id'       => $urls['id'] . '#accepts/' . sha1(pg_ap_id($follow)),
        'type'     => 'Accept',
        'actor'    => $urls['id'],
        'object'   => array(
            'id'     => pg_ap_id($follow),
            'type'   => 'Follow',
            'actor'  => pg_ap_id($follow['actor']),
            'object' => $urls['id'],
        ),
    );
}

/**
 * What a verified activity asks the site to do.
 *
 * @param array $activity the delivered activity, its actor already checked
 * @param array $site     pg_ap_site()
 * @return array actions, each with 'do' and its fields:
 *               follow (actor, accept), unfollow (actor),
 *               react (kind, actor, object, activity),
 *               unreact (kind, actor, object, activity),
 *               actor_gone (actor), reply (actor, note),
 *               reply_updated (actor, note),
 *               note_deleted (actor, object), ignore (reason)
 */
function pg_ap_inbox_plan($activity, $site)
{
    $urls = pg_ap_urls($site);
    $type = pg_ap_inbox_type($activity);
    $actor = pg_ap_id(isset($activity['actor']) ? $activity['actor'] : '');
    $object = isset($activity['object']) ? $activity['object'] : null;
    $object_id = pg_ap_id($object);
    $activity_id = pg_ap_id($activity);
    $ignore = function ($reason) {
        return array(array('do' => 'ignore', 'reason' => $reason));
    };

    if ($actor === '') {
        return $ignore('no actor');
    }

    switch ($type) {
        case 'Follow':
            if ($object_id !== $urls['id']) {
                return $ignore('a Follow of another actor');
            }

            // ap_followers.actor_id holds 255 characters; a longer address
            // stored cut short is never found by its Undo or Delete.
            if (strlen($actor) > 255) {
                return $ignore('an actor address too long to store');
            }

            return array(array('do' => 'follow', 'actor' => $actor, 'accept' => pg_ap_accept_activity($activity, $site)));

        case 'Like':
        case 'Announce':
            if (!pg_ap_is_ours($object_id, $site) || ($object_id === $urls['id'])) {
                return $ignore('a ' . $type . ' of another object');
            }

            // The ap_reactions columns hold 255 characters each.
            if ((strlen($actor) > 255) || (strlen($object_id) > 255) || (strlen($activity_id) > 255)) {
                return $ignore('a ' . $type . ' whose addresses are too long to store');
            }

            return array(array('do' => 'react', 'kind' => strtolower($type), 'actor' => $actor, 'object' => pg_ap_object_base($object_id), 'activity' => $activity_id));

        case 'Undo':
            $inner_type = pg_ap_inbox_type($object);

            // A type given as a list names no one activity to undo.
            if (($inner_type === '') && is_array($object) && isset($object['type'])) {
                return $ignore('an Undo of an object whose type is not one name');
            }
            $inner_actor = is_array($object) ? pg_ap_id(isset($object['actor']) ? $object['actor'] : $actor) : $actor;

            if ($inner_actor !== $actor) {
                return $ignore('an Undo of another actor\'s activity');
            }

            if ($inner_type === 'Follow') {
                // Only the end of a Follow of this actor; the sender's Undo of
                // a Follow of another account, passed on here, is not one.
                if (isset($object['object']) && (pg_ap_id($object['object']) !== $urls['id'])) {
                    return $ignore('an Undo of a Follow of another actor');
                }

                return array(array('do' => 'unfollow', 'actor' => $actor));
            }

            if (($inner_type === 'Like') || ($inner_type === 'Announce') || ($inner_type === '')) {
                // Mastodon embeds the undone activity; a bare id still finds
                // the reaction by its activity id.
                $kind = ($inner_type === '') ? '' : strtolower($inner_type);
                $reacted = is_array($object) ? pg_ap_object_base(pg_ap_id(isset($object['object']) ? $object['object'] : '')) : '';

                // Neither an id nor a kind and object names one reaction; an
                // empty id would match every reaction stored without one.
                if (($object_id === '') && (($kind === '') || ($reacted === ''))) {
                    return $ignore('an Undo that names no activity');
                }

                return array(array(
                    'do'       => 'unreact',
                    'kind'     => $kind,
                    'actor'    => $actor,
                    'object'   => $reacted,
                    'activity' => $object_id,
                ));
            }

            return $ignore('an Undo of ' . $inner_type);

        case 'Delete':
            if ($object_id === $actor) {
                return array(array('do' => 'actor_gone', 'actor' => $actor));
            }

            if (($object_id !== '') && (pg_ap_host($object_id) === pg_ap_host($actor))) {
                return array(array('do' => 'note_deleted', 'actor' => $actor, 'object' => $object_id));
            }

            return $ignore('a Delete of another server\'s object');

        case 'Create':
        case 'Update':
            // An edit passes the checks of a new reply; it only ever changes
            // the comment its own note became (pg_ap_reply_updated()).
            $refusal = pg_ap_inbox_reply_refusal($object, $actor, $site);

            if ($refusal !== '') {
                return $ignore(($refusal === 'not public') ? 'a reply not addressed to the public' : 'a ' . $type . ' that answers none of ours');
            }

            return array(array('do' => ($type === 'Create') ? 'reply' : 'reply_updated', 'actor' => $actor, 'note' => $object));
    }

    return $ignore('type ' . ($type !== '' ? $type : 'missing'));
}

/**
 * Why a delivered note is no reply the site keeps, for a Create and an
 * Update alike. Pure. The note must be a Note answering one of our objects,
 * written by the sender and living on the sender's server (a Delete is
 * taken only from there, so any other address could never be removed), and
 * addressed to the public: a comment is shown on the page, and a direct or
 * followers-only note was not written for everyone to read.
 *
 * @param mixed  $object the activity's object
 * @param string $actor  the sender's address
 * @param array  $site   pg_ap_site()
 * @return string '' for a reply, 'not ours' or 'not public'
 */
function pg_ap_inbox_reply_refusal($object, $actor, $site)
{
    if (!is_array($object) || !isset($object['type']) || ($object['type'] !== 'Note')) {
        return 'not ours';
    }

    $object_id = pg_ap_id($object);
    $reply_to = pg_ap_id(isset($object['inReplyTo']) ? $object['inReplyTo'] : '');

    if (!pg_ap_is_ours($reply_to, $site)
        || (pg_ap_id(isset($object['attributedTo']) ? $object['attributedTo'] : $actor) !== $actor)
        || ($object_id === '') || (pg_ap_host($object_id) !== pg_ap_host($actor))) {
        return 'not ours';
    }

    return pg_ap_addressed_to_public($object) ? '' : 'not public';
}

/**
 * Carries out the planned actions.
 *
 * @param array $actions pg_ap_inbox_plan()
 * @param array $site    pg_ap_site()
 * @return array one line per action for the log
 */
function pg_ap_inbox_apply($actions, $site)
{
    $done = array();
    $now = time();

    foreach ($actions as $action) {
        // The form the address columns hold; the document is asked for, and
        // the answer sent, with the address as the sender writes it.
        $address = pg_ap_address(isset($action['actor']) ? $action['actor'] : '');

        switch ($action['do']) {
            case 'follow':
                $remote = pg_ap_remote_actor($action['actor']);

                if (!$remote) {
                    $done[] = 'follow refused: the actor\'s document could not be read';
                    break;
                }

                db_q(
                    "INSERT INTO ap_followers (actor_id, inbox, shared_inbox, name, avatar, followed_at) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE inbox = VALUES(inbox), shared_inbox = VALUES(shared_inbox), name = VALUES(name), avatar = VALUES(avatar)",
                    array($address, $remote['inbox'], $remote['shared_inbox'], $remote['name'], $remote['avatar'], $now)
                );

                pg_ap_queue($action['accept'], $remote['inbox']);
                $done[] = 'follow';
                break;

            case 'unfollow':
                db_q("DELETE FROM ap_followers WHERE actor_id = ?", array($address));
                $done[] = 'unfollow';
                break;

            case 'react':
                // One row per actor, kind and article: a like of the address
                // it was put back under takes the place of an earlier one, so
                // an Undo that names the activity alone still finds it.
                db_q(
                    "INSERT INTO ap_reactions (kind, actor_id, object_id, activity_id, reaction_key, created_at) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE activity_id = VALUES(activity_id)",
                    array($action['kind'], $address, $action['object'], $action['activity'], pg_ap_reaction_key($action['kind'], $address, $action['object']), $now)
                );
                $done[] = $action['kind'];

                // The comments widget shows the counts (pg_comments_widget_reactions()).
                if (function_exists('pg_page_cache_mark_dirty')) {
                    pg_page_cache_mark_dirty();
                }
                break;

            case 'unreact':
                if (($action['kind'] !== '') && ($action['object'] !== '') && ($action['activity'] === '')) {
                    db_q(
                        "DELETE FROM ap_reactions WHERE actor_id = ? AND reaction_key = ?",
                        array($address, pg_ap_reaction_key($action['kind'], $address, $action['object']))
                    );
                } elseif (($action['kind'] !== '') && ($action['object'] !== '')) {
                    db_q(
                        "DELETE FROM ap_reactions WHERE actor_id = ? AND (activity_id = ? OR reaction_key = ?)",
                        array($address, $action['activity'], pg_ap_reaction_key($action['kind'], $address, $action['object']))
                    );
                } else {
                    db_q("DELETE FROM ap_reactions WHERE actor_id = ? AND activity_id = ?", array($address, $action['activity']));
                }

                $done[] = 'undo';

                if (function_exists('pg_page_cache_mark_dirty')) {
                    pg_page_cache_mark_dirty();
                }
                break;

            case 'actor_gone':
                pg_ap_forget_actor($action['actor']);
                $done[] = 'actor deleted';
                break;

            case 'reply':
                if (function_exists('pg_ap_reply_receive')) {
                    $done[] = pg_ap_reply_receive($action['note'], $action['actor'], $site);
                } else {
                    $done[] = 'reply not stored: comments from the Fediverse are not handled yet';
                }
                break;

            case 'reply_updated':
                if (function_exists('pg_ap_reply_updated')) {
                    $done[] = pg_ap_reply_updated($action['note'], $action['actor'], $site);
                } else {
                    $done[] = 'reply not updated: comments from the Fediverse are not handled yet';
                }
                break;

            case 'note_deleted':
                if (function_exists('pg_ap_reply_deleted')) {
                    $done[] = 'note deleted, comments removed: ' . pg_ap_reply_deleted($action['object'], $action['actor']);
                } else {
                    $done[] = 'note deleted';
                }
                break;

            default:
                $done[] = 'ignored: ' . $action['reason'];
        }
    }

    return $done;
}

/**
 * Removes what the site keeps of a remote actor: its follower row, its
 * reactions and its comments (pg_ap_forget_comments(), loaded with
 * activitypub_moderation.php). A Delete of the actor and a block
 * (pg_ap_block_add()) come here.
 *
 * @param string $actor_id
 * @param bool   $exact    match the comments' address byte for byte too
 *                         (pg_ap_actor_condition()); the other two always do
 */
function pg_ap_forget_actor($actor_id, $exact = false)
{
    $address = pg_ap_address($actor_id);

    db_q("DELETE FROM ap_followers WHERE actor_id = ?", array($address));
    db_q("DELETE FROM ap_reactions WHERE actor_id = ?", array($address));

    if (function_exists('pg_ap_forget_comments')) {
        pg_ap_forget_comments($actor_id, $exact);
    }
}

/**
 * A condition that selects one actor's rows by an address column that
 * compares without regard to case (comments.remote_actor); an exact
 * condition also compares the bytes, so a differently cased address selects
 * nothing. The plain equality stays first so the column's index is still
 * used.
 *
 * @param string $column a trusted column name
 * @param string $actor_id
 * @param bool   $exact
 * @return array the condition with ? placeholders, and its values
 */
function pg_ap_actor_condition($column, $actor_id, $exact)
{
    $actor_id = (string) $actor_id;

    if (!$exact) {
        return array($column . ' = ?', array($actor_id));
    }

    return array(
        $column . ' = ? AND CAST(' . $column . ' AS BINARY) = CAST(? AS BINARY)',
        array($actor_id, $actor_id),
    );
}

/**
 * The addresses the site keeps for an actor, as stored: follower rows and
 * reactions, found exactly, and Fediverse comments, found without regard to
 * case (pg_ap_comment_actor_ids(), loaded with activitypub_moderation.php).
 *
 * @param string $actor_id
 * @return string[]
 */
function pg_ap_stored_actor_ids($actor_id)
{
    $ids = array();
    $queries = array(
        "SELECT actor_id AS id FROM ap_followers WHERE actor_id = ?",
        "SELECT actor_id AS id FROM ap_reactions WHERE actor_id = ? LIMIT 50",
    );

    foreach ($queries as $sql) {
        $result = db_q($sql, array(pg_ap_address($actor_id)));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $ids[] = (string) $row['id'];
        }
    }

    if (function_exists('pg_ap_comment_actor_ids')) {
        $ids = array_merge($ids, pg_ap_comment_actor_ids($actor_id));
    }

    return array_values(array_unique($ids));
}

/**
 * Whether an unsigned Delete of a gone actor names an address the site
 * keeps: the host in any letter case, the path byte for byte. Without a
 * signature the address is all there is to go by, and the comments' column
 * would match it without regard to case.
 *
 * @param string   $actor
 * @param string[] $stored_ids pg_ap_stored_actor_ids()
 * @return bool
 */
function pg_ap_inbox_gone_actor_matches($actor, $stored_ids)
{
    if (!is_string($actor) || ($actor === '')) {
        return false;
    }

    foreach ((array) $stored_ids as $id) {
        if (is_string($id) && (pg_ap_address($id) === pg_ap_address($actor))) {
            return true;
        }
    }

    return false;
}

/**
 * The parts of a remote actor document a follower row keeps.
 *
 * @param array $document
 * @return array|false inbox, shared_inbox, name, avatar; false without an
 *                     https inbox
 */
function pg_ap_follower_from_document($document)
{
    if (!is_array($document)) {
        return false;
    }

    $inbox = isset($document['inbox']) && is_string($document['inbox']) ? $document['inbox'] : '';
    $shared = (isset($document['endpoints']['sharedInbox']) && is_string($document['endpoints']['sharedInbox'])) ? $document['endpoints']['sharedInbox'] : '';

    if (!preg_match('#^https://#i', $inbox) || (strlen($inbox) > 255)) {
        return false;
    }

    if (!preg_match('#^https://#i', $shared) || (strlen($shared) > 255)) {
        $shared = '';
    }

    $name = isset($document['name']) && is_string($document['name']) && (trim($document['name']) !== '') ? $document['name']
        : (isset($document['preferredUsername']) && is_string($document['preferredUsername']) ? $document['preferredUsername'] : '');
    $avatar = isset($document['icon']) ? pg_ap_id(isset($document['icon']['url']) ? $document['icon']['url'] : $document['icon']) : '';

    if (!preg_match('#^https://#i', $avatar) || (strlen($avatar) > 255)) {
        $avatar = '';
    }

    $name = function_exists('mb_substr') ? mb_substr(strip_tags($name), 0, 100, 'UTF-8') : substr(strip_tags($name), 0, 100);

    return array('inbox' => $inbox, 'shared_inbox' => $shared, 'name' => $name, 'avatar' => $avatar);
}

/**
 * A remote actor's document, fetched by a signed GET.
 *
 * @param string $actor_id
 * @return array|false pg_ap_follower_from_document()
 */
function pg_ap_remote_actor($actor_id)
{
    $answer = pg_ap_fetch($actor_id);

    if (!$answer['ok']) {
        return false;
    }

    $document = json_decode($answer['body'], true);

    if (!is_array($document) || !isset($document['id']) || ($document['id'] !== $actor_id)) {
        return false;
    }

    return pg_ap_follower_from_document($document);
}

/**
 * A signed GET of an ActivityPub document through pg_curl_run().
 *
 * @param string $url
 * @return array pg_curl_run()'s answer (ok, status, body)
 */
function pg_ap_fetch($url)
{
    if (!preg_match('#^https://#i', (string) $url)) {
        return array('ok' => false, 'status' => 0, 'body' => '');
    }

    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $headers = array('Accept: application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"');
    $signed = pg_ap_sign('GET', $url);

    if ($signed) {
        $headers = array_merge($headers, $signed);
    }

    return pg_curl_run('GET', $url, array(
        'headers'       => $headers,
        'timeout'       => 10,
        'max_size'      => 1048576,
        'check_address' => true,
    ));
}

/**
 * The request's headers, lower-case names, as pg_ap_verify() reads them.
 *
 * @param array $server $_SERVER
 * @return array
 */
function pg_ap_request_headers($server)
{
    $headers = array();

    foreach ($server as $name => $value) {
        if (strpos($name, 'HTTP_') === 0) {
            $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = (string) $value;
        }
    }

    foreach (array('CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length') as $name => $header) {
        if (isset($server[$name]) && !isset($headers[$header])) {
            $headers[$header] = (string) $server[$name];
        }
    }

    return $headers;
}

/**
 * Writes one line to data/cache/ap/inbox.log, moving a full log aside.
 *
 * @param string $line
 */
function pg_ap_inbox_log($line)
{
    $directory = pg_ap_cache_directory();

    if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
        return;
    }

    $file = $directory . '/inbox.log';

    if (is_file($file) && (@filesize($file) > PG_AP_INBOX_LOG_MAX)) {
        @rename($file, $file . '.1');
    }

    @file_put_contents($file, gmdate('Y-m-d H:i:s') . ' ' . str_replace(array("\r", "\n"), ' ', $line) . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Refuses a delivery: logs it in the inbox log, the firewall's log and
 * data/firewall.log, and answers with the status.
 *
 * @param int    $status
 * @param string $rule  the firewall rule id
 * @param string $why
 */
function pg_ap_inbox_refuse($status, $rule, $why)
{
    pg_ap_inbox_log($status . ' ' . $why);

    if (function_exists('waf_log_event')) {
        waf_log_event('block', $rule, 'activitypub', 0, 'ap_inbox.php', $why);
    }

    if (function_exists('waf_text_log') && function_exists('waf_client_ip')) {
        waf_text_log('DENY', waf_client_ip(), array('status' => $status, 'rule' => $rule));
    }

    pg_ap_inbox_answer($status, $why);
}

/**
 * Answers the sender and ends the request.
 *
 * @param int    $status
 * @param string $text
 */
function pg_ap_inbox_answer($status, $text = '')
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit();
}

/**
 * Handles one delivery to the inbox.
 */
function pg_ap_inbox_receive()
{
    if (!pg_ap_enabled()) {
        pg_ap_inbox_answer(404);
    }

    if (!isset($_SERVER['REQUEST_METHOD']) || ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
        header('Allow: POST');
        pg_ap_inbox_answer(405);
    }

    $body = (string) file_get_contents('php://input', false, null, 0, PG_AP_INBOX_MAX_BODY + 1);

    if (strlen($body) > PG_AP_INBOX_MAX_BODY) {
        pg_ap_inbox_answer(413);
    }

    $activity = json_decode($body, true);

    if (!is_array($activity) || !isset($activity['type'])) {
        pg_ap_inbox_answer(400, 'The body is not an activity.');
    }

    $actor = pg_ap_id(isset($activity['actor']) ? $activity['actor'] : '');
    $headers = pg_ap_request_headers($_SERVER);
    $signature = pg_ap_signature_parse(isset($headers['signature']) ? $headers['signature'] : '');
    $key_id = isset($signature['keyid']) ? (string) $signature['keyid'] : '';
    $blocks = pg_ap_blocks();

    // A blocked sender is refused before its key is fetched.
    if (pg_ap_blocked($actor, $blocks) || (($key_id !== '') && pg_ap_blocked($key_id, $blocks))) {
        pg_ap_inbox_refuse(403, 'ap-inbox-blocked', 'blocked: ' . $actor);
    }

    $verified = pg_ap_verify(array(
        'method'  => 'POST',
        'target'  => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
        'headers' => $headers,
        'body'    => $body,
    ));

    $site = pg_ap_site();

    if (!$verified['ok']) {
        // A deleted account's key is gone with it; its Delete is honoured
        // when the actor's own address answers that it no longer exists and
        // the site keeps that address exactly as given.
        if (isset($activity['type']) && ($activity['type'] === 'Delete') && ($actor !== '')
            && (pg_ap_id(isset($activity['object']) ? $activity['object'] : '') === $actor)) {
            $answer = pg_ap_fetch($actor);

            if (in_array((int) $answer['status'], array(404, 410), true)) {
                if (!pg_ap_inbox_gone_actor_matches($actor, pg_ap_stored_actor_ids($actor))) {
                    pg_ap_inbox_log('202 Delete ' . $actor . ': actor gone, not stored as given, kept');
                    pg_ap_inbox_answer(202);
                }

                pg_ap_forget_actor($actor, true);
                pg_ap_inbox_log('202 Delete ' . $actor . ': actor gone');
                pg_ap_inbox_answer(202);
            }

            pg_ap_inbox_log('202 Delete ' . $actor . ': not verified, kept');
            pg_ap_inbox_answer(202);
        }

        pg_ap_inbox_refuse(401, 'ap-inbox-signature', $verified['error'] . ' ' . $verified['key_id']);
    }

    if (pg_ap_blocked($verified['owner'], $blocks)) {
        pg_ap_inbox_refuse(403, 'ap-inbox-blocked', 'blocked: ' . $verified['owner']);
    }

    if (!pg_ap_inbox_authorized($activity, $verified)) {
        pg_ap_inbox_refuse(401, 'ap-inbox-actor', 'the key ' . $verified['key_id'] . ' does not speak for ' . $actor);
    }

    $done = pg_ap_inbox_apply(pg_ap_inbox_plan($activity, $site), $site);

    pg_ap_inbox_log(pg_ap_inbox_log_line(202, $activity, $actor, $done));
    pg_ap_inbox_answer(202);
}
