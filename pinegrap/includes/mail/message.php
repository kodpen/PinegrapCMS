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
 * It also knows who has the message. A server may refuse one recipient and
 * take the others; PHPMailer hands the message over to those and then reports
 * a failure, and a message sent again after it would reach them once more.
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

    /** @var string[] lower-case addresses that have the message already */
    private $passedBy = array();

    /**
     * Addresses that stay in the headers and are not sent to again.
     *
     * @param string[] $addresses
     */
    public function passBy(array $addresses)
    {
        $this->passedBy = array_map('strtolower', array_map('strval', $addresses));
    }

    /**
     * The addresses the server took at the last sending.
     *
     * @return string[]
     */
    public function takenRecipients()
    {
        return ($this->smtp instanceof PgMailSmtp) ? $this->smtp->taken : array();
    }

    /**
     * The addresses it refused: address => array('code', 'reason').
     *
     * @return array[]
     */
    public function refusedRecipients()
    {
        return ($this->smtp instanceof PgMailSmtp) ? $this->smtp->refused : array();
    }

    public function getSMTPInstance()
    {
        if (!is_object($this->smtp)) {
            require_once __DIR__ . '/smtp.php';
            $this->smtp = new PgMailSmtp();
        }

        return $this->smtp;
    }

    /**
     * Sends to those who do not have the message yet. It is sent when one of
     * its main recipients has it, whoever else was refused
     * (refusedRecipients()); when none has, the failure stands.
     */
    protected function smtpSend($header, $body)
    {
        $smtp = $this->getSMTPInstance();

        if ($smtp instanceof PgMailSmtp) {
            $smtp->taken = array();
            $smtp->refused = array();
        }

        $everybody = array($this->to, $this->cc, $this->bcc, $this->all_recipients);
        $waiting = function ($person) {
            return !in_array(strtolower($person[0]), $this->passedBy, true);
        };

        if ($this->passedBy) {
            $this->to = array_values(array_filter($this->to, $waiting));
            $this->cc = array_values(array_filter($this->cc, $waiting));
            $this->bcc = array_values(array_filter($this->bcc, $waiting));
            $this->all_recipients = array_diff_key($this->all_recipients, array_flip($this->passedBy));
        }

        $main = array_column($this->to, 0);

        try {
            return parent::smtpSend($header, $body);
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            // Any other failure than of single recipients: nobody has it.
            if ($e->getCode() !== self::STOP_CONTINUE) {
                if ($smtp instanceof PgMailSmtp) {
                    $smtp->taken = array();
                }

                throw $e;
            }

            if (array_intersect($main, $this->takenRecipients())) {
                return true;
            }

            throw $e;
        } finally {
            list($this->to, $this->cc, $this->bcc, $this->all_recipients) = $everybody;
        }
    }
}
