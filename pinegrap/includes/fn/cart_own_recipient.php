<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shopper's own recipient in a cart. A recipient is stored by its name
 * (ship_tos.ship_to_name), and the shopper's own is stored as lang('myself')
 * says it in the language of the page that opened it. A cart outlives a change
 * of the site's language and a visit to the site in another one, so the
 * shopper is recognised by the word of every language. Loaded by its callers.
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
 * The words a shopper's own recipient is stored under, in lower case: the
 * English key and its wording in every language file. Only that one key: the
 * wording of "Me" is a person's name in another language ("Ben").
 *
 * @return string[]
 */
function pg_own_recipient_words()
{
    static $words = null;

    if ($words === null) {
        $words = array('myself');

        foreach (array_keys(pg_software_languages()) as $code) {
            $word = lang(array('string' => 'myself', 'language' => (string) $code, 'if_known' => true));

            if (is_string($word) && (trim($word) !== '')) {
                $words[] = mb_strtolower(trim($word));
            }
        }

        $words = array_values(array_unique($words));
    }

    return $words;
}

/**
 * Whether a recipient's name is the word for the shopper in some language.
 * The whole name, in any case: a name that holds the word is a person.
 *
 * @param mixed $ship_to_name
 * @return bool
 */
function pg_own_recipient_is($ship_to_name)
{
    return in_array(mb_strtolower(trim((string) $ship_to_name)), pg_own_recipient_words(), true);
}

/**
 * The shopper's own recipient among an order's: the one under $current, else
 * the first under the word of another language, else 0.
 *
 * @param array  $rows    id, ship_to_name of the order's recipients
 * @param string $current the word of the page's language
 * @return int
 */
function pg_own_recipient_pick($rows, $current)
{
    $current = mb_strtolower(trim((string) $current));
    $found = 0;

    foreach ((array) $rows as $row) {
        if (!pg_own_recipient_is($row['ship_to_name'] ?? '')) {
            continue;
        }

        if (mb_strtolower(trim((string) $row['ship_to_name'])) === $current) {
            return (int) $row['id'];
        }

        if ($found === 0) {
            $found = (int) $row['id'];
        }
    }

    return $found;
}

/**
 * Whom an order was for, from its recipients' names: 'S' the shopper, 'G'
 * somebody else, 'B' both. An order without a recipient has nothing to ship
 * and counts as the shopper's own.
 *
 * @param array $names ship_tos.ship_to_name of the order
 * @return string
 */
function pg_own_recipient_mix($names)
{
    $names = (array) $names;
    $own = count(array_filter($names, 'pg_own_recipient_is'));

    if ($own === count($names)) {
        return 'S';
    }

    return ($own > 0) ? 'B' : 'G';
}
