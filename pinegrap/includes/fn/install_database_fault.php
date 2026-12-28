<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the installer says when data/config.php names a database and the
 * connection to it fails: what happened, as far as the connection's error
 * tells it, what to do about it, and why config.php stays as it is. Loaded by
 * install/index.php when that happens.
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
 * What a connection's error says. Pure.
 *
 * MySQL answers 1044 in place of 1049 to a user without rights beyond their
 * own databases, so 1044 does not say whether the database is there.
 *
 * @param int $errno mysqli_connect_errno()
 * @return string server (no answer), busy (no connection free), login,
 *                database (not there), access (not there or not allowed), other
 */
function pg_install_database_fault_kind($errno)
{
    $kinds = array(
        2002 => 'server', 2003 => 'server', 2005 => 'server', 2006 => 'server', 2013 => 'server', 1053 => 'server',
        1040 => 'busy', 1203 => 'busy', 1226 => 'busy',
        1045 => 'login', 1698 => 'login',
        1049 => 'database',
        1044 => 'access',
    );

    return isset($kinds[(int) $errno]) ? $kinds[(int) $errno] : 'other';
}

/**
 * The sentences of the page, plain text: what happened, what to do, and what
 * data/config.php is kept for. The page is public: none of them holds a
 * connection detail or the server's own message.
 *
 * @param string $kind pg_install_database_fault_kind()
 * @return array happened, todo, keep
 */
function pg_install_database_fault_words($kind)
{
    switch ($kind) {
        case 'server':
            $happened = lang('The database server did not answer.');
            $todo = lang('Try again in a few minutes. If that does not help, check that the database server is running and that the connection details in the data/config.php file on the server are right.');
            break;

        case 'busy':
            $happened = lang('The database server answered, but it takes no new connection right now.');
            $todo = lang('Try again in a few minutes. If that does not help, ask your hosting company about the connection limit of the database.');
            break;

        case 'login':
            $happened = lang('The database server refused the user name or the password this site signs in to it with.');
            $todo = lang('Check the connection details in the data/config.php file on the server: the password of the database user may have been changed. Then try again.');
            break;

        case 'database':
            $happened = lang('The database server answered, but it has no database with the name this site uses.');
            $todo = lang('Check the connection details in the data/config.php file on the server, and whether the database was deleted or renamed. Then try again.');
            break;

        case 'access':
            $happened = lang('The database server answered, but the database of this site is not there, or its user may not open it.');
            $todo = lang('Check the connection details in the data/config.php file on the server, and whether the database was deleted or renamed. Then try again.');
            break;

        default:
            $happened = lang('The connection to the database could not be opened.');
            $todo = lang('Try again in a few minutes. If that does not help, check the connection details in the data/config.php file on the server.');
    }

    return array(
        'happened' => $happened,
        'todo' => $todo,
        'keep' => lang('Do not empty data/config.php to get past this screen: it holds the key that opens the encrypted data of this site, and without that key the data cannot be read again. The file is emptied only to install a new site here, and only after a copy of it is kept somewhere else.'),
    );
}

/**
 * The same as one line for the command line and for a cron that asks for the
 * upgrade by its address, in English as their other last lines are. Pure.
 *
 * @param string $kind pg_install_database_fault_kind()
 * @return string
 */
function pg_install_database_fault_line($kind)
{
    $happened = array(
        'server' => 'the database server did not answer',
        'busy' => 'the database server takes no new connection right now',
        'login' => 'the database server refused the user name or the password',
        'database' => 'the database server has no database with that name',
        'access' => 'the database is not there, or its user may not open it',
    );

    return 'the database that data/config.php names cannot be reached: '
        . (isset($happened[$kind]) ? $happened[$kind] : 'the connection could not be opened')
        . '. Nothing was changed. '
        . (in_array($kind, array('login', 'database', 'access'), true) ? 'Check the connection details in data/config.php, then run it again.' : 'Run it again in a few minutes, or check the connection details in data/config.php.')
        . ' Do not empty that file: it holds the key that opens the encrypted data of the site.';
}

/**
 * Which answer the request can read. Pure.
 *
 * @param string $sapi    PHP_SAPI
 * @param array  $request $_REQUEST
 * @param array  $post    $_POST
 * @return string text (command line), cron (the upgrade asked for with its
 *                key), json (a call of the screen's script), frame (the form
 *                posted into the screen's hidden frame) or page
 */
function pg_install_database_fault_answer($sapi, array $request, array $post)
{
    if ($sapi === 'cli') {
        return 'text';
    }

    if (isset($request['automated_upgrade'], $request['secret']) && ($request['automated_upgrade'] === 'true')) {
        return 'cron';
    }

    if (isset($post['update_rollback_call'])
        || (isset($post['install_action']) && in_array($post['install_action'], array('test_database', 'upgrade_step', 'backup_database'), true))) {
        return 'json';
    }

    return (isset($post['submit']) && pg_install_posted_from_screen($post)) ? 'frame' : 'page';
}
