<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the grants of the database user allow on one database, read from the
 * lines of SHOW GRANTS as MySQL 5.7 to 8.4 and MariaDB 10.3 to 11.4 write
 * them. The upgrade screen's "Database privileges" line asks it
 * (install_check_grants(), includes/migrations/runner.php).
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
 * Whether a grant's database name covers a database, compared as the server
 * does: % is any text and _ any one byte, a backslash makes the next
 * character itself. Pure.
 *
 * @param string $pattern  the name as SHOW GRANTS writes it, without quotes
 * @param string $database
 * @param bool   $fold     lower_case_table_names is on: case does not count
 * @param bool   $literal  partial_revokes is on: no character is special
 * @return bool
 */
function pg_install_grant_covers($pattern, $database, $fold = false, $literal = false)
{
    $pattern = (string) $pattern;
    $database = (string) $database;

    if ($fold) {
        $pattern = mb_strtolower($pattern, 'UTF-8');
        $database = mb_strtolower($database, 'UTF-8');
    }

    if ($literal) {
        return ($pattern === $database);
    }

    $expression = '';

    for ($i = 0, $length = strlen($pattern); $i < $length; $i++) {
        if (($pattern[$i] === '\\') && ($i + 1 < $length)) {
            $i++;
            $expression .= preg_quote($pattern[$i], '/');
        } elseif ($pattern[$i] === '%') {
            $expression .= '.*';
        } elseif ($pattern[$i] === '_') {
            $expression .= '.';
        } else {
            $expression .= preg_quote($pattern[$i], '/');
        }
    }

    return (preg_match('/\A' . $expression . '\z/s', $database) === 1);
}

/**
 * Whether a grant's database name holds a wildcard. Pure.
 *
 * @param string $pattern
 * @return bool
 */
function pg_install_grant_wildcard($pattern)
{
    return (preg_match('/\A(?:\\\\.|[^\\\\%_])*+[%_]/s', (string) $pattern) === 1);
}

/**
 * One line of SHOW GRANTS that gives or takes rights on everything or on a
 * whole database; null for any other (a table, a routine, PROXY, a role).
 * Pure.
 *
 * @param string $line
 * @return array|null 'revoke' => bool, 'privileges' => upper case names,
 *                    'database' => null for *.*, 'to' => the account
 */
function pg_install_grant_line($line)
{
    $name = '`(?:[^`]|``)+`|"(?:[^"]|"")+"|[^\s`"\'.]+';

    if (!preg_match('/\A(GRANT|REVOKE)\s+(.+?)\s+ON\s+(' . $name . ')\.\*\s+(?:TO|FROM)\s+(\S+)/is', (string) $line, $match)) {
        return null;
    }

    $database = $match[3];

    if ($database === '*') {
        $database = null;
    } elseif (($database[0] === '`') || ($database[0] === '"')) {
        $quote = $database[0];
        $database = str_replace($quote . $quote, $quote, substr($database, 1, -1));
    }

    return array(
        'revoke' => (strtoupper($match[1]) === 'REVOKE'),
        'privileges' => preg_split('/\s*,\s*/', strtoupper(trim($match[2]))),
        'database' => $database,
        'to' => $match[4],
    );
}

/**
 * Whether the lines of SHOW GRANTS give every right of $required on a
 * database. Rights on *.* count together with those on the database, but of
 * several database names of one account that cover it the server uses one:
 * the name without a wildcard, else a pattern that MySQL and MariaDB choose
 * differently. Where the choice decides the answer, the state is unknown.
 * Pure.
 *
 * @param array  $lines
 * @param string $database
 * @param array  $required upper case names
 * @param bool   $fold     lower_case_table_names is on
 * @param bool   $literal  partial_revokes is on
 * @return array 'state' => ok|warning|unknown, 'missing' => names
 */
function pg_install_grants_state(array $lines, $database, array $required, $fold = false, $literal = false)
{
    $all = (1 << count($required)) - 1;
    $everywhere = 0;
    $revoked = 0;
    $role = false;
    $accounts = array();

    foreach ($lines as $line) {
        $line = (string) $line;

        // GRANT `role`@`%` TO …, or `role` alone on MariaDB: what the role may
        // do is listed only while the role is active.
        if (preg_match('/\AGRANT\s+(?!.*\sON\s).+\sTO\s/is', $line)) {
            $role = true;
            continue;
        }

        $grant = pg_install_grant_line($line);

        if ($grant === null) {
            continue;
        }

        $rights = 0;

        foreach ($required as $bit => $privilege) {
            if (in_array($privilege, $grant['privileges'], true) || in_array('ALL PRIVILEGES', $grant['privileges'], true) || in_array('ALL', $grant['privileges'], true)) {
                $rights |= (1 << $bit);
            }
        }

        if ($grant['database'] === null) {
            if (!$grant['revoke']) {
                $everywhere |= $rights;
            }
        } elseif (pg_install_grant_covers($grant['database'], $database, $fold, $literal || $grant['revoke'])) {
            if ($grant['revoke']) {
                $revoked |= $rights;
            } else {
                $accounts[$grant['to']][] = array($literal || !pg_install_grant_wildcard($grant['database']), $rights);
            }
        }
    }

    // Every set of rights the user may have, by the name the server uses for
    // each account (the user, and on MariaDB a role and PUBLIC). MySQL 8 puts
    // a role's names among the user's, and then uses another than its own rule.
    $possible = array(($everywhere & ~$revoked) => true);

    foreach ($accounts as $names) {
        foreach ($names as $entry) {
            if ($entry[0] && !$role) {
                $names = array($entry);
                break;
            }
        }

        $next = array();

        foreach (array_keys($possible) as $rights) {
            foreach ($names as $entry) {
                $next[$rights | $entry[1]] = true;
            }
        }

        $possible = $next;
    }

    if (array_keys($possible) === array($all)) {
        return array('state' => 'ok', 'missing' => array());
    }

    // What no choice gives.
    $any = 0;

    foreach (array_keys($possible) as $rights) {
        $any |= $rights;
    }

    $missing = array();

    foreach ($required as $bit => $privilege) {
        if (($any & (1 << $bit)) === 0) {
            $missing[] = $privilege;
        }
    }

    return array('state' => ($role || (count($possible) > 1)) ? 'unknown' : 'warning', 'missing' => $missing);
}

/**
 * The rights a new installation cannot do without. The upgrade's list names
 * INDEX too; an installation adds its indexes by CREATE TABLE and ALTER. Pure.
 *
 * @return array
 */
function pg_install_grants_needed()
{
    return array('SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER');
}

/**
 * Why the installation is not started with this database user, '' when it may
 * be: only a right that is surely missing refuses. Plain text.
 *
 * @param array  $grants   pg_install_grants_state()
 * @param string $username
 * @param string $database
 * @return string
 */
function pg_install_grants_refusal(array $grants, $username, $database)
{
    if (($grants['state'] !== 'warning') || (count($grants['missing']) === 0)) {
        return '';
    }

    return lang(array(
        'string' => 'The database user {var:1} lacks rights that the installation needs in the database {var:2}: {var:3}. In the database section of your hosting panel, give this user all privileges on this database, then try again.',
        'vars' => array($username, $database, implode(', ', $grants['missing'])),
    ));
}
