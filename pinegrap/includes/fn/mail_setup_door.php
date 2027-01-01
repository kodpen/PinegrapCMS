<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a warning that an automatic e-mail is not set up leads: to My
 * Campaign Profiles while the site has one, else to the e-mail's ready recipe
 * in the quick setup of the Flows screen.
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

/**
 * The quick setup's recipe for an automatic e-mail, by the campaign profile
 * action it stands for (includes/workspace/flow_recipes/). Pure.
 *
 * @return array action => recipe key
 */
function pg_mail_setup_recipes()
{
    return array(
        'order_shipped'              => 'order_shipped_mail',
        'order_abandoned'            => 'cart_left',
        'order_review_request'       => 'review_due',
        'product_ordered'            => 'product_ordered',
        'credit_expiring'            => 'credit_ending_mail',
        'access_ending'              => 'access_ending',
        'subscription_price_changed' => 'subscription_price',
        'subscription_updated'       => 'subscription_changed',
    );
}

/**
 * The documentation topic of the Flows screen opened on a recipe
 * (workspace_flows.php?quick=<recipe>): the section about the automatic
 * e-mails for theirs, '' for anything else, which leaves the screen its own
 * row in get_help_url.php. Pure.
 *
 * @param mixed $recipe the address's own value
 * @return string "page#anchor" or ''
 */
function pg_mail_setup_help_topic($recipe)
{
    return (is_string($recipe) && in_array($recipe, pg_mail_setup_recipes(), true))
        ? 'campaigns#automatic-sends-store-mails'
        : '';
}

/**
 * The way for a site and a person. Whoever may not open the Flows screen
 * keeps the profiles' address, which goes on to Automatic sends on a site
 * with none (pg_profile_flow_screen_go()). Pure.
 *
 * @param string $action email_campaign_profiles.action
 * @param int    $left   pg_profile_flow_left_count()
 * @param bool   $flows  pg_flows_user_may()
 * @return string a screen of the panel with its query
 */
function pg_mail_setup_door_of($action, $left, $flows)
{
    $recipe = pg_mail_setup_recipes()[(string) $action] ?? '';

    if (((int) $left > 0) || !$flows || ($recipe === '')) {
        return 'view_email_campaign_profiles.php';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_automatic.php');

    return pg_messages_quick_url($recipe);
}

/**
 * pg_mail_setup_door_of() for this site.
 *
 * @param string $action
 * @param array  $user   validate_user()
 * @return string
 */
function pg_mail_setup_door($action, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

    $left = pg_profile_flow_left_count(pg_profile_flow_converted());

    return pg_mail_setup_door_of($action, $left, ($left <= 0) && pg_flows_user_may($user));
}
