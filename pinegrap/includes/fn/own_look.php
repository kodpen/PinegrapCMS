<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The signature the site gives an answer it asked itself for. A job that
 * opens a page of the site as a visitor has to know who answered: the site,
 * or a cache, a maintenance page, a front server's own error, another site
 * under the same name. It asks with a fresh value signed with the site's own
 * key; router.php signs the answer to it before anything of the page begins,
 * so a cached page and one that ends in a fatal error carry it too. Anybody
 * else's header is answered with nothing.
 *
 * It is loaded by router.php before functions.php and stands alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Functions and one constant: it stands alone too.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');

/** The header of the question and of the answer. */
define('PG_OWN_LOOK_HEADER', 'X-Pinegrap-Look');

/** Seconds a question may be answered for. */
define('PG_OWN_LOOK_SECONDS', 60);

/**
 * The secret both sides sign with, made from the site's encryption key and
 * its database's name: a copy of the site on the same server keeps the key
 * and is another site. '' without a key of its own. Pure.
 *
 * @param string $key
 * @param string $database
 * @param string $shipped sha256 of the value sites were once shipped with
 * @return string
 */
function pg_own_look_key_of($key, $database, $shipped = PG_ENCRYPTION_KEY_SHIPPED)
{
    return pg_encryption_key_is_own($key, $shipped) ? hash_hmac('sha256', 'own-look:' . $database, $key) : '';
}

/**
 * The secret of this site; '' where it has none.
 *
 * @return string
 */
function pg_own_look_key()
{
    return pg_own_look_key_of(defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '', defined('DB_DATABASE') ? (string) DB_DATABASE : '');
}

/**
 * The value a look asks with: time, a random part, their signature.
 *
 * @param int    $now
 * @param string $key
 * @return string '' without a key
 */
function pg_own_look_ask($now, $key)
{
    if ((string) $key === '') {
        return '';
    }

    $value = (int) $now . '.' . bin2hex(random_bytes(16));

    return $value . '.' . hash_hmac('sha256', 'own-look-ask:' . $value, (string) $key);
}

/**
 * The site's signature for a value; '' for one it did not make itself or
 * that is too old. Pure.
 *
 * @param mixed  $ask
 * @param int    $now
 * @param string $key
 * @return string
 */
function pg_own_look_sign($ask, $now, $key)
{
    if (((string) $key === '') || !is_string($ask) || !preg_match('/^(([0-9]{1,12})\.[0-9a-f]{32})\.([0-9a-f]{64})$/D', $ask, $part)
        || (abs((int) $now - (int) $part[2]) > PG_OWN_LOOK_SECONDS)
        || !hash_equals(hash_hmac('sha256', 'own-look-ask:' . $part[1], (string) $key), $part[3])) {
        return '';
    }

    return hash_hmac('sha256', 'own-look-answer:' . $part[1], (string) $key);
}

/**
 * Whether an answer's headers carry the signature for the value it was asked
 * with. Pure.
 *
 * @param string $headers the raw header block
 * @param string $ask     pg_own_look_ask()
 * @param string $key
 * @return bool
 */
function pg_own_look_signed($headers, $ask, $key)
{
    // The time alone: with the random part it may read as another number.
    $sign = pg_own_look_sign($ask, (int) strstr((string) $ask, '.', true), $key);

    return ($sign !== '') && preg_match('/^' . PG_OWN_LOOK_HEADER . ':[ \t]*([0-9a-f]{64})[ \t]*\r?$/mi', (string) $headers, $given) && hash_equals($sign, $given[1]);
}

/**
 * Signs this answer where the site's own look asked for it.
 */
function pg_own_look_answer()
{
    $sign = pg_own_look_sign($_SERVER['HTTP_X_PINEGRAP_LOOK'] ?? '', time(), pg_own_look_key());

    if ($sign !== '') {
        header(PG_OWN_LOOK_HEADER . ': ' . $sign);
    }
}
