<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answer a shipped design template's files (includes/design_templates/)
 * build their shop links by. A file is read as the site is; when an operator
 * opens a template whose Publish switches the shop on, it is read once more
 * as the site will be, so the links its header, footer and account pages
 * carry open with the shop pages.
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
 * Whether the design being built has the shop: what a template file asks in
 * place of ECOMMERCE. True on a site whose shop is on, and while a template
 * is read by the callable form, which answers "on" to every file read in it.
 *
 * @param callable|null $read function (): mixed, run with the shop as on
 * @return mixed bool, or what $read returned
 */
function pg_design_template_shop_on($read = null)
{
    static $opening = false;

    if ($read === null) {
        return $opening || _pg_tpl_requirement_met('ecommerce');
    }

    $before = $opening;
    $opening = true;

    try {
        return call_user_func($read);
    } finally {
        $opening = $before;
    }
}

/**
 * A template as it opens for $user: read again with the shop on when the
 * shop is off and this template's Publish switches it on
 * (pg_design_template_requirement_met()), else $tpl as it is. A template
 * made from a design is stored whole and is never read again.
 *
 * @param array    $tpl  a template (pg_design_template())
 * @param array    $user the user opening it
 * @param callable $met pg_design_template_requirement_met()
 * @return array
 */
function pg_design_template_opened($tpl, $user, $met = 'pg_design_template_requirement_met')
{
    if (empty($tpl['builtin']) || pg_design_template_shop_on()) {
        return $tpl;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

    if (!call_user_func($met, $tpl, 'ecommerce', $user)) {
        return $tpl;
    }

    $file = PG_FUNCTIONS_DIR . '/includes/design_templates/' . $tpl['id'] . '.php';
    $opened = pg_design_template_shop_on(function () use ($file) {
        return pg_design_template_for_store(_pg_tpl_builtin_load($file));
    });

    return $opened ? $opened : $tpl;
}
