<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The message email() builds: PHPMailer's, whose added headers leave as they
 * were given.
 *
 * PHPMailer writes an added header longer than its line limit (63 characters
 * by PHP mail(), 998 by SMTP) as encoded words. That suits a text such as the
 * subject; in a header that holds addresses or message ids (List-Unsubscribe,
 * In-Reply-To, References) an encoded word may not stand (RFC 2047, section
 * 5), and no mail program finds the address in it. Here a header of plain
 * ASCII is folded at its white space instead (RFC 5322, section 2.2.3). Text
 * that is not ASCII is left to PHPMailer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

class PgMailMessage extends \PHPMailer\PHPMailer\PHPMailer
{
    /**
     * The message's headers. The folded ones stand first; the list of added
     * headers is whole again afterwards, as the DKIM signature reads it.
     *
     * @return string
     */
    public function createHeader()
    {
        $added = $this->CustomHeader;
        $folded = '';
        $left = array();

        foreach ($added as $header) {
            if (preg_match('/[^\x20-\x7E]/', $header[1]) === 1) {
                $left[] = $header;
                continue;
            }

            $line = pg_mail_header_fold($header[0], $header[1], static::$LE);

            if ($line !== '') {
                $folded .= $line . static::$LE;
            }
        }

        $this->CustomHeader = $left;

        try {
            return $folded . parent::createHeader();
        } finally {
            $this->CustomHeader = $added;
        }
    }
}
