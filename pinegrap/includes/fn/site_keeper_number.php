<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The number the Site keeper acts under, in a file that needs nothing before
 * it: whoever asks for it requires this file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The number the Site keeper acts under (includes/workspace/site_keeper_actor.php):
// no account has it and none is ever given it (pg_user_insert()). One below
// the number that stands for nobody in an anonymous poll.
const PG_SITE_KEEPER_ID = 2147483646;

// Is this the Site keeper's number and no account's? Pure.
function pg_user_id_is_keeper($user_id)
{
    return (int) $user_id === PG_SITE_KEEPER_ID;
}

// Has an account that number all the same, as a database brought in from
// elsewhere may hold? The keeper cannot be set up beside it.
function pg_site_keeper_number_taken()
{
    return (int) db_value("SELECT COUNT(*) FROM user WHERE user_id = '" . PG_SITE_KEEPER_ID . "'") > 0;
}

// Has the site a keeper that is set up and allowed? One small read, for the
// jobs that run on every site before they load anything of the keeper.
function pg_site_keeper_works()
{
    return defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && pg_schema_has('ws_site_keepers')
        && (bool) db_value("SELECT id FROM ws_site_keepers WHERE living = 1 AND state = 'set_up' AND allowed_at > 0");
}
