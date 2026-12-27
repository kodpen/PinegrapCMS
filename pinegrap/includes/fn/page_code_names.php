<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The variables a checkout page's own code (Pre-Save Hook Code, Post-Save
 * Hook Code) can no longer read. The code runs inside submit_order() and saw
 * every variable of it; since the checks before the payment are functions of
 * their own, the names of their loops and queries are gone, or hold what
 * another query answered. PHP says nothing of it on the site, so the Site Log
 * does, once a day a page.
 *
 * Found by reading the code, which is neither run nor changed here. What is
 * not seen: a name made at run time ($$name, compact(), extract()), one the
 * code writes in a branch before it reads it, and one handed to a function of
 * the site's own that fills it, which reads as a read.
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
 * The names, as they stood in submit_order().
 *
 * @return string[]
 */
function pg_page_code_gone_names()
{
    return array('product_description', 'tax_rule_notice', 'over_line_id', 'over_line_error', 'form_field_name', 'form_field_error', 'index', 'over',
        'lines_in_order', 'required_product', 'free_line', 'sql_fax', 'sql_tax', 'sql_opt_in', 'contact_old_email', 'audit_before', 'query', 'result', 'row');
}

/**
 * The functions that write into a variable they are given, and which
 * argument it is, counted from 0: code that hands them a name only fills it.
 *
 * @return array function => position
 */
function pg_page_code_fillers()
{
    return array('preg_match' => 2, 'preg_match_all' => 2, 'exec' => 1, 'parse_str' => 1, 'mb_parse_str' => 1, 'similar_text' => 2,
        'openssl_sign' => 1, 'openssl_private_encrypt' => 1, 'openssl_public_encrypt' => 1, 'getimagesize' => 1, 'curl_multi_exec' => 1);
}

/**
 * Which of the names a code reads before it writes them, and which it
 * writes. Pure.
 *
 * @param string   $code   with or without its opening tag
 * @param string[] $names
 * @return array read, written (lists of names, in the order they are met)
 */
function pg_page_code_names_used($code, array $names)
{
    $used = array('read' => array(), 'written' => array());

    if (!function_exists('token_get_all')) {
        return $used;
    }

    $code = (string) $code;
    $tokens = array();

    foreach (@token_get_all((stripos(ltrim($code), '<?php') === 0) ? ltrim($code) : '<?php ' . $code) as $token) {
        if (!is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
            $tokens[] = is_array($token) ? $token : array(0, $token);
        }
    }

    pg_page_code_names_walk($tokens, 0, count($tokens), $names, $used);

    return array('read' => array_keys($used['read']), 'written' => array_keys($used['written']));
}

/**
 * Walks tokens[$at] to tokens[$end - 1] in the order the code runs them: what
 * is right of an equals sign before the name left of it.
 *
 * @param array    $tokens
 * @param int      $at
 * @param int      $end
 * @param string[] $names
 * @param array    $used  read, written: name => true
 * @return void
 */
function pg_page_code_names_walk(array $tokens, $at, $end, array $names, array &$used)
{
    for (; $at < $end; $at++) {
        list($kind, $text) = $tokens[$at];
        $before = ($at > 0) ? $tokens[$at - 1][1] : '';

        // A function has variables of its own; it takes the page's by use().
        if ($kind === T_FUNCTION) {
            $at = pg_page_code_skip_function($tokens, $at, $end, $names, $used);
            continue;
        }

        // An import, and a class with its own variables, say nothing of the page's.
        if (($kind === T_USE) || (($kind === T_CLASS) && ($before !== '::'))) {
            $at = ($kind === T_USE) ? pg_page_code_until($tokens, $at, $end, ';') : pg_page_code_close($tokens, pg_page_code_until($tokens, $at, $end, '{'), $end, 0);
            continue;
        }

        // fn ($a) => … reads the page's variables, but for its own parameters.
        if ((strtolower($text) === 'fn') && (($tokens[$at + 1][1] ?? '') === '(') && !in_array($before, array('->', '::'), true)) {
            $close = pg_page_code_close($tokens, $at + 1, $end, 0);
            $own = array();

            for ($i = $at + 2; $i < $close; $i++) {
                $own[] = ($tokens[$i][0] === T_VARIABLE) ? substr($tokens[$i][1], 1) : '';
            }

            $stop = pg_page_code_statement_end($tokens, $close + 1, $end);
            pg_page_code_names_walk($tokens, $close + 1, $stop, array_values(array_diff($names, $own)), $used);
            $at = $stop - 1;
            continue;
        }

        // list($a, $b) = …, [$a, $b] = …, foreach (… as …), global, static, catch (E $e), unset().
        if (in_array($kind, array(T_GLOBAL, T_STATIC), true) && (($tokens[$at + 1][0] ?? 0) === T_VARIABLE)) {
            $close = pg_page_code_until($tokens, $at, $end, ';');
            pg_page_code_all_written($tokens, $at, $close, $names, $used);
            $at = $close;
            continue;
        }

        if (in_array($kind, array(T_AS, T_CATCH, T_UNSET), true)) {
            // The bracket "as" stands in is open already.
            $close = pg_page_code_close($tokens, ($kind === T_AS) ? $at : $at + 1, $end, ($kind === T_AS) ? 1 : 0);
            pg_page_code_all_written($tokens, $at, $close, $names, $used);
            $at = $close;
            continue;
        }

        if (($kind === T_LIST) || (($text === '[') && !pg_page_code_is_index($tokens, $at))) {
            $close = pg_page_code_close($tokens, ($kind === T_LIST) ? $at + 1 : $at, $end, 0);

            if (($tokens[$close + 1][1] ?? '') === '=') {
                $stop = pg_page_code_statement_end($tokens, $close + 2, $end);
                pg_page_code_names_walk($tokens, $close + 2, $stop, $names, $used);
                pg_page_code_all_written($tokens, $at, $close, $names, $used);
                $at = $stop - 1;
            }

            continue;
        }

        if (($kind !== T_VARIABLE) || ($before === '::')) {
            continue;
        }

        $name = substr($text, 1);
        $after = $at + 1;

        // $name['x'] = … writes into the name as $name = … does.
        while ((($tokens[$after][1] ?? '') === '[') && ($after < $end)) {
            $close = pg_page_code_close($tokens, $after, $end, 0);
            pg_page_code_names_walk($tokens, $after + 1, $close, $names, $used);
            $after = $close + 1;
        }

        if ((($tokens[$after][1] ?? '') === '=') && ($before !== '$')) {
            $stop = pg_page_code_statement_end($tokens, $after + 1, $end);
            pg_page_code_names_walk($tokens, $after + 1, $stop, $names, $used);
            pg_page_code_note($name, 'written', $names, $used);
            $at = $stop - 1;
            continue;
        }

        pg_page_code_note($name, pg_page_code_is_filled($tokens, $at) ? 'written' : 'read', $names, $used);
        $at = $after - 1;
    }
}

/**
 * Notes a use; only the first use of a name counts.
 */
function pg_page_code_note($name, $use, array $names, array &$used)
{
    if (in_array($name, $names, true) && !isset($used['read'][$name]) && !isset($used['written'][$name])) {
        $used[$use][$name] = true;
    }
}

/**
 * Notes every variable of a stretch as written.
 */
function pg_page_code_all_written(array $tokens, $at, $end, array $names, array &$used)
{
    for (; $at < $end; $at++) {
        if ($tokens[$at][0] === T_VARIABLE) {
            pg_page_code_note(substr($tokens[$at][1], 1), 'written', $names, $used);
        }
    }
}

/**
 * The place of the bracket that closes the one at $at, $depth brackets being
 * open before it.
 *
 * @return int  $end when there is none
 */
function pg_page_code_close(array $tokens, $at, $end, $depth)
{
    for (; $at < $end; $at++) {
        if (in_array($tokens[$at][1], array('(', '[', '{', '${'), true) || (($tokens[$at][0] === T_CURLY_OPEN))) {
            $depth++;
        } elseif (in_array($tokens[$at][1], array(')', ']', '}'), true) && (--$depth <= 0)) {
            return $at;
        }
    }

    return $end;
}

/**
 * The place of a sign outside any bracket.
 *
 * @return int  $end when there is none
 */
function pg_page_code_until(array $tokens, $at, $end, $sign)
{
    while (($at < $end) && ($tokens[$at][1] !== $sign)) {
        $at++;
    }

    return $at;
}

/**
 * Where the value of an assignment ends: at the sign after it that stands in
 * no bracket of its own.
 *
 * @return int
 */
function pg_page_code_statement_end(array $tokens, $at, $end)
{
    $depth = 0;

    for (; $at < $end; $at++) {
        $text = $tokens[$at][1];

        if (in_array($text, array('(', '[', '{', '${'), true) || ($tokens[$at][0] === T_CURLY_OPEN)) {
            $depth++;
        } elseif (in_array($text, array(')', ']', '}'), true) && (--$depth < 0)) {
            return $at;
        } elseif (($depth === 0) && in_array($text, array(';', ','), true)) {
            return $at;
        }
    }

    return $end;
}

/**
 * Whether the [ at $at reads from what stands before it, rather than opening
 * a list.
 */
function pg_page_code_is_index(array $tokens, $at)
{
    $before = $tokens[$at - 1] ?? array(0, '');

    return in_array($before[0], array(T_VARIABLE, T_STRING, T_CONSTANT_ENCAPSED_STRING, T_STRING_VARNAME), true) || in_array($before[1], array(')', ']', '}'), true);
}

/**
 * Whether the variable at $at is handed to a function that only fills it.
 */
function pg_page_code_is_filled(array $tokens, $at)
{
    $depth = 0;
    $place = 0;

    while (--$at > 0) {
        $text = $tokens[$at][1];

        if (in_array($text, array(')', ']', '}'), true)) {
            $depth++;
        } elseif (in_array($text, array('(', '[', '{'), true)) {
            if ($depth-- === 0) {
                $fillers = pg_page_code_fillers();
                $function = strtolower(ltrim($tokens[$at - 1][1], '\\'));

                return ($text === '(') && isset($fillers[$function]) && ($fillers[$function] === $place);
            }
        } elseif ($depth === 0) {
            if ($text === ';') {
                return false;
            }

            $place += ($text === ',') ? 1 : 0;
        }
    }

    return false;
}

/**
 * Passes over a function: only what its use() takes by value is read.
 *
 * @return int  the place of the function's last token
 */
function pg_page_code_skip_function(array $tokens, $at, $end, array $names, array &$used)
{
    $close = pg_page_code_close($tokens, pg_page_code_until($tokens, $at, $end, '('), $end, 0);

    if (($tokens[$close + 1][0] ?? 0) === T_USE) {
        $stop = pg_page_code_close($tokens, $close + 2, $end, 0);

        for ($i = $close + 2; $i < $stop; $i++) {
            if ($tokens[$i][0] === T_VARIABLE) {
                pg_page_code_note(substr($tokens[$i][1], 1), ($tokens[$i - 1][1] === '&') ? 'written' : 'read', $names, $used);
            }
        }

        $close = $stop;
    }

    // An abstract method ends without a body.
    for ($body = $close + 1; ($body < $end) && ($tokens[$body][1] !== '{'); $body++) {
        if ($tokens[$body][1] === ';') {
            return $body;
        }
    }

    return min(pg_page_code_close($tokens, $body, $end, 0), $end - 1);
}

/**
 * The gone names a page's two codes read, by the place they are read at. The
 * second code sees what the first one wrote. Pure.
 *
 * @param string $before  Pre-Save Hook Code
 * @param string $after   Post-Save Hook Code
 * @return array before, after (lists of names)
 */
function pg_page_code_names_missed($before, $after)
{
    $first = pg_page_code_names_used($before, pg_page_code_gone_names());
    $second = pg_page_code_names_used($after, array_values(array_diff(pg_page_code_gone_names(), $first['written'])));

    return array('before' => $first['read'], 'after' => $second['read']);
}

/**
 * Tells the Site Log, once a day a page, which gone names its own code reads.
 * Reads the codes only when the day has not been marked yet.
 *
 * @param int    $page_id
 * @param string $before  Pre-Save Hook Code
 * @param string $after   Post-Save Hook Code
 * @return void
 */
function pg_page_code_names_tell($page_id, $before, $after)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || (trim($before . $after) === '')) {
        return;
    }

    $mark = 'page_code_names_' . $page_id;
    $told = pg_config_text($mark);
    $today = date('Y-m-d');

    if (($told === $today) || !pg_config_text_claim($mark, $told, $today)) {
        return;
    }

    $missed = pg_page_code_names_missed($before, $after);
    $page = (string) get_page_name($page_id);

    if ($missed['before']) {
        log_activity(pg_log_lang(array(
            'string' => 'The Pre-Save Hook Code of the page "{var:1}" reads {var:2}. Since version 2026.11.0 these variables are empty or hold something else there, so please change the code.',
            'vars'   => array($page, '$' . implode(', $', $missed['before'])))));
    }

    if ($missed['after']) {
        log_activity(pg_log_lang(array(
            'string' => 'The Post-Save Hook Code of the page "{var:1}" reads {var:2}. Since version 2026.11.0 these variables are empty or hold something else there, so please change the code.',
            'vars'   => array($page, '$' . implode(', $', $missed['after'])))));
    }
}
