<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SMTP conversation of a PgMailMessage: PHPMailer's, which also keeps what
 * the server answered for each recipient. PHPMailer tells a refused address
 * without the code of the answer, and the code says whether the address may
 * be tried again (4xx) or is refused for good (5xx).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

class PgMailSmtp extends \PHPMailer\PHPMailer\SMTP
{
    /** @var string[] addresses the server took */
    public $taken = array();

    /** @var array[] address => array('code' => int, 'reason' => string) */
    public $refused = array();

    public function recipient($address, $dsn = '')
    {
        if (parent::recipient($address, $dsn)) {
            $this->taken[] = (string) $address;

            return true;
        }

        $error = $this->getError();
        $this->refused[(string) $address] = array(
            'code'   => (int) ($error['smtp_code'] ?? 0),
            'reason' => trim((int) ($error['smtp_code'] ?? 0) . ' ' . trim((string) ($error['detail'] ?? ''))),
        );

        return false;
    }
}
