<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work that waits for a person who is gone: the account was
 * deleted, disabled or taken out of the team. The e-mail conversations they
 * hold go back to nobody, so the rest of the team sees them as free, and an
 * approval request only they could still settle says so in its channel and to
 * whoever asked. Called where their channels pass on (channel_gone.php).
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
 * Lets go of the e-mail conversations a gone person holds: nobody holds them
 * after. A closed one keeps the name of whoever answered it while the
 * account exists; a deleted account lets go of those too, as a customer who
 * writes again would reach an account that is not there.
 *
 * @param int  $user_id
 * @param bool $deleted the account is deleted, not only out of the team
 * @return int how many conversations were let go
 */
function ws_gone_mail_release($user_id, $deleted)
{
    if (((int) $user_id <= 0) || !function_exists('ws_mail_ready') || !ws_mail_ready()) {
        return 0;
    }

    $held = (array) db_items("SELECT id, message_id FROM ws_mail_conversations
        WHERE assignee_id = '" . (int) $user_id . "'" . ($deleted ? '' : " AND status <> 'closed'"));

    foreach ($held as $row) {
        db("UPDATE ws_mail_conversations SET assignee_id = 0, updated_at = '" . time() . "'
            WHERE id = '" . (int) $row['id'] . "' AND assignee_id = '" . (int) $user_id . "'");

        // The card is drawn again for everybody reading the channel.
        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }
    }

    return count($held);
}
