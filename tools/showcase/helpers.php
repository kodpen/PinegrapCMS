<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Helpers of the showcase seed (tools/showcase/seed.php): writing rows,
 * the state file, random picks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The mark on every order and product the seed writes (custom_field_1).
define('SC_TAG', 'SHOWCASE');

function sc_say($text)
{
    print $text . "\n";
}

/**
 * Runs one statement and stops the run with the database's message when it
 * fails: db() would end in the panel's error page, which says nothing on a
 * command line.
 *
 * @param string $sql
 * @return mysqli_result|bool
 */
function sc_sql($sql)
{
    $result = @mysqli_query(db::$con, $sql);

    if ($result === false) {
        fwrite(STDERR, 'Query failed: ' . mysqli_error(db::$con) . "\n" . substr($sql, 0, 600) . "\n");
        exit(1);
    }

    return $result;
}

/**
 * Inserts one row and answers its id. A value given as array('raw' => sql)
 * is written as it is; null as NULL; everything else escaped and quoted.
 *
 * @param string $table
 * @param array  $row    column => value
 * @param string $ending text after the VALUES list (ON DUPLICATE KEY …)
 * @return int
 */
function sc_insert($table, array $row, $ending = '')
{
    $values = array();

    foreach ($row as $value) {
        if (is_array($value)) {
            $values[] = $value['raw'];
        } elseif ($value === null) {
            $values[] = 'NULL';
        } elseif (is_int($value) || is_float($value)) {
            $values[] = (string) $value;
        } else {
            $values[] = "'" . e($value) . "'";
        }
    }

    sc_sql('INSERT INTO `' . $table . '` (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', $values) . ') ' . $ending);

    return (int) mysqli_insert_id(db::$con);
}

function sc_table_exists($table)
{
    return (bool) db_value("SHOW TABLES LIKE '" . e($table) . "'");
}

function sc_state_file()
{
    return getcwd() . '/data/showcase_seed.json';
}

function sc_state_all()
{
    $file = sc_state_file();
    $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : array();

    return is_array($state) ? $state : array();
}

function sc_state_get($key, $default = null)
{
    $state = sc_state_all();

    return isset($state[$key]) ? $state[$key] : $default;
}

function sc_state_set($key, $value)
{
    $state = sc_state_all();
    $state[$key] = $value;

    file_put_contents(sc_state_file(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function sc_rand($min, $max)
{
    return mt_rand((int) $min, (int) $max);
}

function sc_chance($percent)
{
    return mt_rand(1, 100) <= $percent;
}

function sc_pick(array $list)
{
    $list = array_values($list);

    return $list[mt_rand(0, count($list) - 1)];
}

/**
 * One value of a list of array(value, weight) pairs.
 *
 * @param array $pairs
 * @return mixed
 */
function sc_weighted(array $pairs)
{
    $total = 0;

    foreach ($pairs as $pair) {
        $total += $pair[1];
    }

    $roll = mt_rand(1, max(1, $total));

    foreach ($pairs as $pair) {
        $roll -= $pair[1];

        if ($roll <= 0) {
            return $pair[0];
        }
    }

    return $pairs[0][0];
}

function sc_slug($text)
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
}

function sc_reference_code()
{
    do {
        $code = '';

        for ($i = 0; $i < 10; $i++) {
            $code .= substr('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', mt_rand(0, 31), 1);
        }
    } while (db_value("SELECT id FROM orders WHERE reference_code = '" . e($code) . "' LIMIT 1"));

    return $code;
}

/**
 * A moment of a day $days_back days ago, at a time of day people are awake.
 *
 * @param int $days_back
 * @return int
 */
function sc_moment($days_back)
{
    $hour = sc_weighted(array(array(8, 4), array(9, 7), array(10, 9), array(11, 10), array(12, 9), array(13, 9), array(14, 10), array(15, 9),
        array(16, 8), array(17, 7), array(18, 7), array(19, 8), array(20, 9), array(21, 8), array(22, 5), array(23, 2), array(7, 2), array(2, 1)));

    $time = strtotime('today') - ($days_back * 86400) + ($hour * 3600) + mt_rand(0, 3599);

    return min($time, time() - 60);
}

// The id of a seeded team member by first name ('maya'); 0 when the team
// section has not run.
function sc_member($key)
{
    $team = sc_state_get('team', array());

    return isset($team[$key]) ? (int) $team[$key] : 0;
}

// The administrator the pictures are taken as: the oldest role 0 account.
function sc_admin_id()
{
    return (int) db_value("SELECT user_id FROM user WHERE user_role = 0 ORDER BY user_id LIMIT 1");
}
