<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The main menu's counts that are the same for everybody who may see them
 * (orders to ship, products out of stock): worked out by one request a minute
 * for the whole site and kept in config_text, where every web server of the
 * site reads them. What is kept holds no name and no right: the caller asks
 * for a count only inside its row's gate.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long a count is drawn before it is worked out again, and how long a
// count that failed is left alone, in seconds.
define('PG_MENU_COUNT_KEEP', 60);

// The form of the kept text; a text of another form is not read.
define('PG_MENU_COUNT_FORM', 1);

/**
 * A kept text as an array. Pure.
 *
 * @param mixed $text not a text: nothing is kept
 * @return array count (int, null when none was ever kept), oldest, older (how
 *               many of them are from before the dashboard's window), at (when
 *               it was counted), tried (when a count was last begun)
 */
function pg_menu_count_parse($text)
{
    $kept = is_string($text) ? json_decode($text, true) : null;

    if (!is_array($kept) || (($kept['form'] ?? null) !== PG_MENU_COUNT_FORM)) {
        $kept = array();
    }

    return array(
        'count'  => isset($kept['count']) ? (int) $kept['count'] : null,
        'oldest' => (int) ($kept['oldest'] ?? 0),
        'older'  => (int) ($kept['older'] ?? 0),
        'at'     => (int) ($kept['at'] ?? 0),
        'tried'  => (int) ($kept['tried'] ?? 0),
    );
}

/**
 * The text of a kept count. Pure.
 *
 * @param array $kept as pg_menu_count_parse() gives it
 * @return string
 */
function pg_menu_count_text(array $kept)
{
    return (string) json_encode(array('form' => PG_MENU_COUNT_FORM) + $kept);
}

/**
 * Whether the count has to be worked out: neither counted nor begun within
 * the last minute. A moment ahead of now (the clock was set back) counts as
 * long ago. Pure.
 *
 * @param array $kept as pg_menu_count_parse() gives it
 * @param int   $now
 * @return bool
 */
function pg_menu_count_due(array $kept, $now)
{
    foreach (array($kept['at'], $kept['tried']) as $moment) {
        if (($moment > ($now - PG_MENU_COUNT_KEEP)) && ($moment <= $now)) {
            return false;
        }
    }

    return true;
}

/**
 * What the menu draws of a kept count; nothing kept yet draws as zero, which
 * is no number. Pure.
 *
 * @param array $kept as pg_menu_count_parse() gives it
 * @return array count, oldest, older
 */
function pg_menu_count_answer(array $kept)
{
    return array('count' => (int) $kept['count'], 'oldest' => (int) $kept['oldest'], 'older' => (int) $kept['older']);
}

/**
 * Where the counts are kept: four callables, each given the count's name.
 * The time comes with the kept text from the database, so two web servers
 * whose clocks differ agree on its age.
 *
 * @return array read: array(text or null, now), null when it cannot be read;
 *               lock: 1 taken, 0 held by another request, null refused;
 *               write (name, text): bool; release
 */
function pg_menu_count_store()
{
    // GET_LOCK names belong to the whole database server, hence the database.
    $lock_name = "CONCAT(?, MD5(DATABASE()))";

    return array(
        'read' => function ($name) {
            if (!pg_schema_has('config_text')) {
                return null;
            }

            $result = db_q('SELECT (SELECT value FROM config_text WHERE name = ?) AS value, UNIX_TIMESTAMP() AS now', array('menu_count_' . $name));
            $row = $result ? mysqli_fetch_row($result) : null;

            return is_array($row) ? array($row[0], (int) $row[1]) : null;
        },
        'lock' => function ($name) use ($lock_name) {
            $result = db_q('SELECT GET_LOCK(' . $lock_name . ', 0)', array('pg_menu_' . $name . '_'));
            $row = $result ? mysqli_fetch_row($result) : null;

            return isset($row[0]) ? (int) $row[0] : null;
        },
        'write' => function ($name, $text) {
            return pg_config_text_save('menu_count_' . $name, $text);
        },
        'release' => function ($name) use ($lock_name) {
            db_q('SELECT RELEASE_LOCK(' . $lock_name . ')', array('pg_menu_' . $name . '_'));
        },
    );
}

/**
 * A count of the menu, kept a minute for the whole site. When it is due one
 * request works it out; every other one draws the last number at once and
 * waits for nothing. A count that fails leaves the last number, and no request
 * begins another for a minute.
 *
 * Where nothing can be kept for the site the count is kept in the session.
 *
 * @param string     $name  a short name in lower case letters and underscores
 * @param callable   $count gives array(count, oldest) and, where it has one,
 *                          older; null when it failed
 * @param array|null $store as pg_menu_count_store() gives it
 * @param bool       $later whether a count that is due is left to a request
 *                          of its own: the last number is given at once, with
 *                          'late' => true beside it
 * @return array count, oldest (Unix time or 0), older
 */
function pg_menu_count_kept($name, $count, $store = null, $later = false)
{
    $store = $store ?: pg_menu_count_store();
    $read = $store['read']($name);

    if ($read === null) {
        return pg_menu_count_in_session($name, $count, time());
    }

    $kept = pg_menu_count_parse($read[0]);

    if (!pg_menu_count_due($kept, $read[1])) {
        return pg_menu_count_answer($kept);
    }

    if ($later) {
        // A site that cannot write its number keeps it in the session.
        $own = pg_menu_count_parse($_SESSION['software']['menu_counts'][$name] ?? null);

        return pg_menu_count_due($own, time())
            ? pg_menu_count_answer(($kept['count'] === null) ? $own : $kept) + array('late' => true)
            : pg_menu_count_answer($own);
    }

    $lock = $store['lock']($name);

    if ($lock === 0) {
        return pg_menu_count_answer($kept);
    }

    // A server that refuses the lock (null) counts without it.
    try {
        // Another request may have counted between the read and the lock.
        $read = $store['read']($name) ?: $read;
        $kept = pg_menu_count_parse($read[0]);

        if (!pg_menu_count_due($kept, $read[1])) {
            return pg_menu_count_answer($kept);
        }

        // Written before the count, so a request that dies in it leaves its
        // mark too.
        $kept['tried'] = $read[1];

        if (!$store['write']($name, pg_menu_count_text($kept))) {
            return pg_menu_count_in_session($name, $count, time());
        }

        $started = microtime(true);
        $counted = $count();

        if ($counted === null) {
            return pg_menu_count_answer($kept);
        }

        // The minute starts when the count ends: one that takes longer than a
        // minute would otherwise be due again at once.
        $kept = array('at' => $read[1] + max(0, (int) (microtime(true) - $started))) + $counted + $kept;
        $store['write']($name, pg_menu_count_text($kept));

        return pg_menu_count_answer($kept);
    } finally {
        if ($lock === 1) {
            $store['release']($name);
        }
    }
}

/**
 * The same count kept a minute in the person's session: for a site whose
 * config_text is missing or cannot be written.
 *
 * @param string   $name
 * @param callable $count as for pg_menu_count_kept()
 * @param int      $now
 * @return array count, oldest, older
 */
function pg_menu_count_in_session($name, $count, $now)
{
    $kept = pg_menu_count_parse($_SESSION['software']['menu_counts'][$name] ?? null);

    if (!pg_menu_count_due($kept, $now)) {
        return pg_menu_count_answer($kept);
    }

    $counted = $count();
    $kept = (($counted === null) ? array('tried' => $now) : ($counted + array('at' => $now))) + $kept;

    if (isset($_SESSION)) {
        $_SESSION['software']['menu_counts'][$name] = pg_menu_count_text($kept);
    }

    return pg_menu_count_answer($kept);
}

/**
 * The first row of a count's query, null when the query failed: the reason
 * goes to the server log and the page is drawn without a new number.
 *
 * @param string $sql
 * @return array|null
 */
function pg_menu_count_row($sql)
{
    $result = db_q($sql);

    if (!$result) {
        error_log('Pinegrap: a count of the main menu failed: ' . (db::$con ? mysqli_error(db::$con) : 'no database connection'));
        return null;
    }

    return mysqli_fetch_assoc($result) ?: null;
}
