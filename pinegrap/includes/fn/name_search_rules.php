<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a language writes the marked letters of a name when the keyboard or
 * the form has none: the pairs a passport or an airline ticket carries
 * (ö as oe, å as aa). Read by includes/fn/name_search.php.
 *
 * Only a letter written with two is listed. A letter that merely loses its
 * mark (Turkish ö as o, Spanish ñ as n, Polish ł as l, ø as o) needs no
 * line: the search holds the two for one letter. A language that is not
 * here has no two-letter form the search knows, and is given none.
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
 * The two-letter forms by language. A name follows its person and not the
 * site, so the search asks all of them on every site; the language says
 * whose rule a line is. assets/js/workspace.js holds the same pairs
 * (NAME_PAIRS).
 *
 * @return array language code => array(lower-case letter => two letters)
 */
function pg_name_search_rules()
{
    return array(
        'de' => array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'),
        'da' => array('æ' => 'ae', 'ø' => 'oe', 'å' => 'aa'),
        'no' => array('æ' => 'ae', 'ø' => 'oe', 'å' => 'aa'),
        'sv' => array('ä' => 'ae', 'ö' => 'oe', 'å' => 'aa'),
        'fi' => array('ä' => 'ae', 'ö' => 'oe', 'å' => 'aa'),
        'is' => array('æ' => 'ae', 'þ' => 'th'),
        'fr' => array('œ' => 'oe', 'æ' => 'ae'),
    );
}
