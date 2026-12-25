<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the bundled libraries call without asking, for a host that disabled it.
 * On PHP 8 such a call ends the request; the libraries themselves stay as
 * they came.
 *
 * PHPMailer sets sendmail_from around mail(): its call finds the function of
 * its own namespace first. The Stripe library (no namespace) names the system
 * in each request's header with php_uname(); from PHP 8 on a disabled
 * function's name is free.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */


namespace PHPMailer\PHPMailer {

    if (!defined('PG_FUNCTIONS_DIR')) {
        exit;
    }

    if (!\function_exists('ini_set')) {
        /**
         * @param string          $name
         * @param string|int|bool $value
         * @return string|false
         */
        function ini_set($name, $value)
        {
            return \pg_ini_set($name, $value);
        }
    }
}

namespace {

    if ((PHP_VERSION_ID >= 80000) && !function_exists('php_uname')) {
        /**
         * The system's family name, all that is known without asking the host.
         *
         * @param string $mode
         * @return string
         */
        function php_uname($mode = 'a')
        {
            return ($mode === 'n') ? '' : PHP_OS;
        }
    }
}
