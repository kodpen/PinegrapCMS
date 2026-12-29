<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what no memory keeps (channel_memory.php): a password said in a
 * sentence, a token or an API key, a private key and a card number; in the
 * memories others read an e-mail address and a phone number too.
 * ws_memory_secret_kind() names the kind of thing found and never the value,
 * so that no answer, log line or test repeats it. Loaded by its callers with
 * require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

/**
 * The words a password stands after, in the panel's languages and a few
 * neighbours. An alternation of a /iu pattern.
 */
define('WS_MEMORY_SECRET_PASSWORD_WORDS',
    '(?:[a-z]{1,20}(?=pass(?:word|wd|wort)))?pass(?:words?|wd|code|phrase|wort|wörter)|pwd'
    . '|kennwort|kennwörter|wachtwoord'
    . '|[şs]ifre(?:si|m|n|miz|niz|ler|leri|lerimiz)?|parola(?:s[ıi]|m|n|m[ıi]z|n[ıi]z|lar|lar[ıi])?'
    . '|contrase[ñn]as?|senha|mots? de passe|mdp');

/**
 * The words a key or a token stands after.
 */
define('WS_MEMORY_SECRET_KEY_WORDS',
    '(?:api|access|secret|auth|private)[ _-]?(?:key|token)|client[ _-]?secret|secret|token|jeton'
    . '|api[ _-]?anahtar[ıi]|gizli anahtar[ıi]?|erişim anahtar[ıi]'
    . '|(?:api|zugriffs|geheim)[ _-]?schlüssel|clé (?:api|secrète|d[\'’]api)|clave (?:api|de api|secreta)');

/**
 * What stands after such a word and is no password: a rule, a state, a
 * column's type, a method, a password keeper.
 */
define('WS_MEMORY_SECRET_NOT_A_PASSWORD',
    '/^(?:required|mandatory|optional|none|never|empty|blank|unset|unknown|unchanged|changed|same|private|secret|hidden|expired|reset|forgotten|lost|missing|invalid|wrong|correct|weak|strong|confidential'
    . '|true|false|null|string|text|varchar.*|char.*|hash|hashed|encrypted|vault|yes|no|todo|tbd|daily|weekly|monthly|yearly|manual|automatic'
    . '|zorunlu|gerekli|yok|var|boş|gizli|değişti|değişmedi|değiştirildi|sıfırlandı|unutuldu|bilinmiyor|aynı|kasada|şifreli|evet|hayır|aylık|haftalık|sorulur|sorulmaz|verilmez|yazılmaz|paylaşılmaz'
    . '|erforderlich|pflicht|keine|keins|leer|unbekannt|geheim|vergessen|geändert|ja|nein|verschlüsselt|abgelaufen'
    . '|obligatori[ao]|requerid[ao]|ningun[ao]|vací[ao]|desconocid[ao]|olvidad[ao]|opcional|secret[ao]|cifrad[ao]|sí'
    . '|obligatoire|requis|aucun|vide|inconnu|oublié|optionnel|facultatif|chiffré|modifié|oui|non'
    . '|1password|keepass(?:xc|2)?|bitwarden|lastpass|dashlane|passkeys?'
    . '|sha-?\d.*|md5|pbkdf2.*|argon2.*|bcrypt|scrypt|aes-?\d.*|rsa-?\d.*|oauth-?\d.*|[2m]fa|base64|utf-?\d+|rfc-?\d+|iso-?\d+|v\d[\d.]*|php-?\d[\d.]*)$/iu');

/**
 * What a text holds that a memory does not keep: the kind of thing, never
 * the value. Pure.
 *
 * Left alone on purpose: a password without a digit or a sign after "is" (it
 * reads as any other word of a sentence), a passphrase of several words, and
 * a long value with no word or provider's prefix that says what it is (a
 * checksum and a commit look the same).
 *
 * @param string $text
 * @param bool   $contacts an e-mail address and a phone number too: true for
 *                         a memory others read, false for a person's own
 * @return string '' | private_key | key | password | card | email | phone
 */
function ws_memory_secret_kind($text, $contacts = true)
{
    $text = ws_memory_secret_plain($text);

    if (trim($text) === '') {
        return '';
    }

    // The key itself, not a sentence that names its first line.
    if (preg_match('/-----BEGIN [A-Z0-9 ]*PRIVATE KEY(?: BLOCK)?-----[\s\S]{0,400}?[A-Za-z0-9+\/=]{32}|PuTTY-User-Key-File-\d:/', $text)) {
        return 'private_key';
    }

    if (ws_memory_secret_key_found($text)) {
        return 'key';
    }

    if (ws_memory_secret_password_found($text)) {
        return 'password';
    }

    // The digits of an address are an id of a record there, not a card or a
    // phone; one that dials says so itself.
    $numbers = (string) preg_replace('~\b(?:https?|ftp)://(?!wa\.me/|api\.whatsapp\.com/)\S+~i', ' ', $text);

    if (ws_memory_secret_card_found($numbers)) {
        return 'card';
    }

    if ($contacts && ws_memory_secret_email_found($text)) {
        return 'email';
    }

    return ($contacts && ws_memory_secret_phone_found($numbers)) ? 'phone' : '';
}

/**
 * A text as the patterns read it: valid UTF-8, no invisible characters
 * between the letters, plain blanks and dashes, Arabic digits as 0-9, and a
 * dotted capital I as i, which a case-insensitive pattern does not fold. Pure.
 *
 * @param mixed $text
 * @return string
 */
function ws_memory_secret_plain($text)
{
    $text = mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
    $text = str_replace(array("\u{0130}", "i\u{0307}", "\r\n"), array('i', 'i', "\n"), $text);
    $text = (string) preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]+/u', '', $text);
    $text = (string) preg_replace('/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{3000}]/u', ' ', $text);
    $text = (string) preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $text);

    // Arabic, Persian and full width digits.
    foreach (array('٠١٢٣٤٥٦٧٨٩', '۰۱۲۳۴۵۶۷۸۹', '０１２３４５６７８９') as $digits) {
        $text = str_replace(preg_split('//u', $digits, -1, PREG_SPLIT_NO_EMPTY), range('0', '9'), $text);
    }

    return $text;
}

/**
 * A token or a key: by the shape its provider gives it, or a long value of
 * letters and digits after a word that says it is one. Pure.
 *
 * @param string $text ws_memory_secret_plain()
 * @return bool
 */
function ws_memory_secret_key_found($text)
{
    $shapes = array(
        // This software's own: an application's key, its secret, its token.
        'pg_(?:live|test)_[a-z0-9]{32}', 'pgsk_[A-Za-z0-9]{40,}', 'pg(?:at|kt)_[A-Za-z0-9_.-]{40,}',
        // Assistants: OpenAI and Anthropic, Hugging Face, Groq, xAI, Perplexity.
        'sk-(?:ant|proj|svcacct|admin|or)-[A-Za-z0-9_-]{16,}', 'sk-[A-Za-z0-9]{32,}', 'hf_[A-Za-z0-9]{30,}', 'gsk_[A-Za-z0-9]{40,}', 'xai-[A-Za-z0-9]{40,}', 'pplx-[A-Za-z0-9]{32,}',
        // Payment: Stripe's secret keys (a pk_ key is public), its webhooks.
        '(?:sk|rk)_(?:live|test)_[A-Za-z0-9]{16,}', 'whsec_[A-Za-z0-9+\/=]{24,}',
        // Code and packages: GitHub, GitLab, npm, PyPI.
        'gh[opsur]_[A-Za-z0-9]{30,}', 'github_pat_[A-Za-z0-9_]{40,}', 'glpat-[A-Za-z0-9_-]{20,}', 'npm_[A-Za-z0-9]{36}', 'pypi-[A-Za-z0-9_-]{40,}',
        // Clouds: AWS, Google with its refresh token and newer key, DigitalOcean, Dropbox.
        '(?:AKIA|ASIA)[0-9A-Z]{16}', 'AIza[0-9A-Za-z_-]{35}', 'GOCSPX-[A-Za-z0-9_-]{20,}', 'ya29\.[A-Za-z0-9_-]{20,}', 'dop_v1_[a-f0-9]{64}',
        // Of these a number or a path has the beginning too: small and capital letters and a digit.
        '(?:1\/\/|AQ\.|sl\.(?:u\.)?)(?=[A-Z0-9_-]*[a-z])(?=[a-z0-9_-]*[A-Z])(?=[A-Za-z_-]*\d)[A-Za-z0-9_-]{40,}',
        // Design: Figma.
        'figd_[A-Za-z0-9_-]{30,}',
        // Messages and mail: Slack, Telegram, SendGrid, Meta.
        'xox[abeprs]-[A-Za-z0-9-]{10,}', 'xapp-[A-Za-z0-9-]{20,}', '\d{8,10}:AA[A-Za-z0-9_-]{33}', 'SG\.[A-Za-z0-9_-]{16,}\.[A-Za-z0-9_-]{30,}', 'EAA[A-Za-z0-9]{60,}',
        // Shops: Shopify, Amazon.
        'shp(?:at|ss|ca|pa)_[a-fA-F0-9]{32}', 'Atz[ar]\|[A-Za-z0-9_-]{40,}',
        // A JSON Web Token.
        'eyJ[A-Za-z0-9_-]{8,}\.eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}',
    );

    if (preg_match('/(?<![A-Za-z0-9])(?:' . implode('|', $shapes) . ')/', $text)
        // An address that is itself the permission to post.
        || preg_match('~hooks\.slack\.com/services/T\w+/B\w+/\w{16,}|discord(?:app)?\.com/api/webhooks/\d+/[\w-]{40,}~i', $text)) {
        return true;
    }

    $said = '/(?<![\p{L}\p{N}])(?:(?:' . WS_MEMORY_SECRET_KEY_WORDS . ')["\'`*]{0,3}\s*(?::|=>?|\bis\b|\bist\b|\best?\b)\s*["\'`*]{0,3}(?:(?:Bearer|Basic|Token)\s+)?'
        . '|authorization["\']?\s*[:=]\s*["\']?(?:(?:Bearer|Basic|Token)\s+)?|Bearer\s+)([A-Za-z0-9._~+\/=-]{16,})/iu';

    if (preg_match_all($said, $text, $found)) {
        foreach ($found[1] as $value) {
            // Words and numbers joined by dashes or dots name something (a
            // design token, a release); an address or a path is where to look.
            if (preg_match('/[A-Za-z]/', $value) && preg_match('/\d/', $value)
                && !preg_match('/^(?:[A-Za-z]+|\d+)(?:[-_.\/](?:[A-Za-z]+|\d+))+$/', $value)
                && (strpos($value, '/') !== 0)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * A password said in a sentence: after its word and a colon, an equals sign
 * or "is", or right after the word where the value cannot be read as a word.
 * Also the one inside an address (scheme://user:password@host). Pure.
 *
 * @param string $text ws_memory_secret_plain()
 * @return bool
 */
function ws_memory_secret_password_found($text)
{
    if (preg_match_all('~\b[a-z][a-z0-9+.-]*://[^\s/:@]*:([^\s/@]{3,})@~i', $text, $found)) {
        foreach ($found[1] as $value) {
            if (!ws_memory_secret_placeholder($value) && !preg_match('/^(?:' . WS_MEMORY_SECRET_PASSWORD_WORDS . '|pass)$/iu', $value)) {
                return true;
            }
        }
    }

    $quote = '["\'`*_“”„«»‘’]{0,3}';
    // "The password for the depot's panel is …": the words between, short.
    $of = '(?:\s*\([^()\n]{1,40}\)|\s+(?:for|of|to|on|für|von|vom|zum|pour|de|du|del|para)\s[^\n:=.]{1,60}?)?';
    $is = '(?:(?:is|was|has been)\s+)?(?:changed|set|reset)\s+to|(?:is|was|ist|war|lautet|es|est|è|é)(?:\s+(?:now|jetzt|ahora|maintenant))?|art[ıi]k|olarak';
    $pattern = '/(?<![\p{L}\p{N}])(?:' . WS_MEMORY_SECRET_PASSWORD_WORDS . '|(?<pin>pin))' . $quote . '(?:(?<of>' . $of . ')'
        . '(?:(?<colon>\s*(?::|=>?|->|→)(?:\*\*)?\s*)|(?<is>\s+(?:' . $is . ')[ \t]+))|(?<bare>[ \t]+(?:\|[ \t]*)?))(?<open>' . $quote . ')(?=(?<value>\S{1,200}))/iu';

    if (!preg_match_all($pattern, $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return false;
    }

    foreach ($found as $match) {
        $how = (($match['colon'][1] ?? -1) >= 0) ? 'colon' : ((($match['is'][1] ?? -1) >= 0) ? 'is' : 'bare');
        $value = $match['value'][0];
        $after = substr($text, $match['value'][1] + strlen($value), 40);

        if (($match['pin'][1] ?? -1) >= 0) {
            // "PIN" is also a word for a pinned thing and a postal code.
            if (($how !== 'bare') && (($match['of'][0] ?? '') === '') && preg_match('/^\d{4,8}["\'`*.,;!)]*$/', $value)) {
                return true;
            }

            continue;
        }

        if (ws_memory_secret_password_value($value, $after, $how, ($match['of'][0] ?? '') !== '', (bool) preg_match('/["\'`“„«‘]/u', $match['open'][0]))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether what stands after the word is a password. Pure.
 *
 * @param string $raw    up to the next blank
 * @param string $after  the text after it
 * @param string $how    colon | is | bare: what stands between the two
 * @param bool   $far    other words stand between them
 * @param bool   $quoted the value opens with a quotation mark
 * @return bool
 */
function ws_memory_secret_password_value($raw, $after, $how, $far, $quoted)
{
    if (ws_memory_secret_placeholder($raw)) {
        return false;
    }

    // An address or a path says where, a call or a variable is code, an
    // attribute or a parameter of its own follows its own name.
    if (preg_match('~^(?:[a-z][a-z0-9+.-]*://|www\.|/|!?\$\w+(?:$|[`\[;,)\-]))~i', $raw) || preg_match('/^!?[\w\\\\>:$-]+\(/', $raw)
        || (($how !== 'colon') && preg_match('/^[\w-]+=|^\p{L}{0,5}#\d+/u', $raw))) {
        return false;
    }

    $value = (string) preg_replace('/["\'`*_”’»).,;:!?|\]}]+$/u', '', $raw);
    $closed = ($quoted && preg_match('/["\'`”’»“]/u', substr($raw, strlen($value))));
    // A suffix written after an apostrophe is not a part of the word.
    $word = (string) preg_replace('/[\'’]\p{L}{1,5}$/u', '', $value);
    $length = mb_strlen($word);

    if (($length < 4) || preg_match(WS_MEMORY_SECRET_NOT_A_PASSWORD, $word)
        || preg_match('/^(?:' . WS_MEMORY_SECRET_PASSWORD_WORDS . ')\p{L}*$/iu', $word)
        // A length, a term: 8-20, 90-day, 12char.
        || preg_match('/^\d{1,3}(?:[-+]\d{0,3}|-\p{L}+|(?:hrs?|min|char\p{L}*|karakter\p{L}*|zeichen|gün\p{L}*|saat\p{L}*))$/iu', $word)) {
        return false;
    }

    $digit = (bool) preg_match('/\d/', $word);
    $letter = (bool) preg_match('/\p{L}/u', $word);
    $sign = (bool) preg_match('/[!@#$%^*+=~?<>\\\\§€]/u', $word);
    $date = (bool) preg_match('/^\d{1,4}([.\/-])\d{1,2}\1\d{1,4}$/', $word);

    if ($how === 'bare') {
        return ($length >= 6) && !$date && $digit && ($letter || $sign || ctype_digit($word));
    }

    if ($far) {
        return ($length >= 6) && !$date && ($letter || $digit) && (($letter && $digit) || $sign);
    }

    if (($digit && ($letter || $sign || ctype_digit($word))) || ($sign && $letter && ($length >= 5))) {
        return true;
    }

    if ($digit) {
        return ($how === 'colon') || !$date;
    }

    if ($closed) {
        return true;
    }

    // A word alone: the password itself where nothing goes on after it, or
    // only the next thing said ("password: sunshine, user: ali").
    $tail = substr($raw, strlen($value));
    $ends = preg_match('/[.;!|)]/', $tail) || preg_match('/^[ \t]*(?:$|\n|[|\/;)])/', $after)
        || ((strpos($tail, ',') !== false) && preg_match('/^\s*[^\s:=,]+(?: [^\s:=,]+)?\s*[:=]/', $after));

    return $ends && (($how === 'colon') || preg_match('/\p{Ll}\p{Lu}/u', $word));
}

/**
 * Whether a value stands for one: stars, <password>, {password}, [hidden],
 * %s, $PASSWORD. Pure.
 *
 * @param string $value
 * @return bool
 */
function ws_memory_secret_placeholder($value)
{
    return (bool) preg_match('/^(?:[*•.…?_-]{3,}|x{3,}|<\p{L}|\{+\s*[\p{L}$]|\[\p{L}|%\w*%?$|\$\{?[A-Za-z_]+\}?[.,;]?$)/iu', $value);
}

/**
 * A payment card's number: the length and first digits of a card scheme, the
 * check digit, in one piece or in the groups a card is written in. Pure.
 *
 * @param string $text ws_memory_secret_plain(), without addresses
 * @return bool
 */
function ws_memory_secret_card_found($text)
{
    // An account number is written in groups of four too.
    $text = (string) preg_replace_callback('/(?<![A-Za-z0-9])[A-Z]{2}\d{2}(?: ?[A-Z0-9]{1,4}){3,8}(?![A-Za-z0-9])/', function ($match) {
        return pg_bank_iban_valid(pg_bank_iban_letters($match[0])) ? ' ' : $match[0];
    }, $text);

    $groups = '\d{4}(?:[ .-]{1,3}\d{4}){3}(?:[ .-]{1,3}\d{3})?|\d{4}[ .-]{1,3}\d{6}[ .-]{1,3}\d{4,5}';

    if (!preg_match_all('/(?<![\p{L}\d#_\/]|\d[ .,-])(?:\d{14,19}|' . $groups . ')(?![\p{L}\d_]|[ .-]\d{4}(?![\d\/]))/u', $text, $found, PREG_OFFSET_CAPTURE)) {
        return false;
    }

    foreach ($found[0] as $match) {
        $written = $match[0];
        $number = (string) preg_replace('/\D/', '', $written);

        if (!ws_memory_secret_card_scheme($number) || !ws_memory_secret_card_check($number)) {
            continue;
        }

        // Four round numbers in a row are prices; a GTIN-14 has a check digit
        // of its own; one piece said to be an order's or a parcel's is that.
        if ((ctype_digit($written) && ws_memory_secret_other_number($text, $match[1]))
            || preg_match('/^(?:\d{3}0\D+){3}\d{3}0$/', $written) || (ctype_digit($written) && (strlen($written) === 14) && ws_memory_secret_gtin_check($written))) {
            continue;
        }

        return true;
    }

    return false;
}

/**
 * Whether a number begins and is as long as a card's: Visa, Mastercard,
 * American Express, Troy, Discover, JCB, Diners Club, UnionPay, Mir. Pure.
 *
 * @param string $number digits
 * @return bool
 */
function ws_memory_secret_card_scheme($number)
{
    return (bool) preg_match('/^(?:4(?:\d{15}|\d{18})|(?:5[1-5]\d\d|222[1-9]|22[3-9]\d|2[3-6]\d\d|27[01]\d|2720|220[0-4]|9792|6011|64[4-9]\d|65\d\d|35(?:2[89]|[3-8]\d))\d{12}|62(?:\d{14}|\d{17})|3[47]\d{13}|3(?:0[0-5]|[689]\d)\d{11})$/', $number);
}

/**
 * The check digit of a card's number (ISO/IEC 7812, Luhn). Pure.
 *
 * @param string $number digits
 * @return bool
 */
function ws_memory_secret_card_check($number)
{
    $sum = 0;

    foreach (str_split(strrev($number)) as $at => $digit) {
        $digit = (int) $digit * (($at % 2) ? 2 : 1);
        $sum += ($digit > 9) ? ($digit - 9) : $digit;
    }

    return ($sum % 10) === 0;
}

/**
 * The check digit of a GTIN (every second digit three times). Pure.
 *
 * @param string $number digits
 * @return bool
 */
function ws_memory_secret_gtin_check($number)
{
    $sum = 0;

    foreach (str_split(strrev($number)) as $at => $digit) {
        $sum += (int) $digit * (($at % 2) ? 3 : 1);
    }

    return ($sum % 10) === 0;
}

/**
 * An e-mail address of somebody: not an example's, not a picture's name with
 * its density (logo@2x.png), not the address of a code repository. Pure.
 *
 * @param string $text ws_memory_secret_plain()
 * @return bool
 */
function ws_memory_secret_email_found($text)
{
    if (!preg_match_all('/(?<![\p{L}\p{N}._%+-])([\p{L}\p{N}._%+-]{1,64})@((?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,62})\.)+(?:\p{L}{2,24}|xn--[a-z0-9-]{2,60}))(?![\p{L}\p{N}])(:?)/iu', $text, $found, PREG_SET_ORDER)) {
        return false;
    }

    foreach ($found as $match) {
        if (!preg_match('/(?:^|\.)example\.(?:com|net|org)$|\.(?:example|test|invalid|localhost)$|\.(?:png|jpe?g|gif|svg|webp|avif|ico|css|js|json)$/i', $match[2])
            && !((strtolower($match[1]) === 'git') && ($match[3] === ':'))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the words right before a number say it is an order's, a product's,
 * a tax office's or a bank's. Pure.
 *
 * @param string $text ws_memory_secret_plain()
 * @param int    $at   where the number begins, in bytes
 * @return bool
 */
function ws_memory_secret_other_number($text, $at)
{
    // Cut at a letter's start, so that the pattern reads valid UTF-8.
    $before = (string) preg_replace('/^[\x80-\xBF]+/', '', substr($text, max(0, $at - 40), min(40, $at)));

    return (bool) preg_match('/(?<!\p{L})(?:order|invoice|sku|gtin|ean|upc|isbn|barcode|vat|tax|iban|serial|tracking|account|ref|sipariş|fatura|barkod|vergi|vkn|seri|takip|hesap|stok|ürün|bestell|rechnung|ust-?id|steuer|pedido|factura|commande|facture|tva|iva)[^\d\n]{0,20}$/iu', $before)
        && !preg_match('/card|kart|tarjeta|carte|\btel|phone|gsm|mobil/iu', $before);
}

/**
 * A phone number: with its country's code, after a word that says it is one,
 * or in the groups a national number is written in. Digits in one piece with
 * nothing beside them are a phone only in the form of a mobile number that
 * begins with 05 or 07; an order, a product or a tax number is left. Pure.
 *
 * @param string $text ws_memory_secret_plain(), without addresses
 * @return bool
 */
function ws_memory_secret_phone_found($text)
{
    // Said to be one, 7 to 15 digits.
    $said = '/(?:(?<![\p{L}\p{N}])(?:tel(?:efon(?:u|um|umuz|lar[ıi])?|éfono|éphone|efono|ephone)?|phone|fax|faks|gsm|cep|mobile|mobil|handy|móvil|whatsapp|whats app)'
        . '(?:\s*(?:no|nr|num|number|numaras[ıi]|numara|nummer|numéro|número|hatt[ıi]|line|n°))?\.?["\'*]{0,3}\s*(?:[:=]|\bis\b|\bist\b)?\s*["\'*]{0,3}|wa\.me\/|whatsapp\.com\/send\S*phone=)'
        . '(\+?\(?\d(?:[ ().\/-]{0,3}\d){6,14})(?!\d)(?!\s*(?:TL|TRY|EUR|USD|GBP|[₺€$£%]))/iu';

    if (preg_match_all($said, $text, $found)) {
        foreach ($found[1] as $number) {
            if (!preg_match('/^\(?\d{1,2}([.\/-])\d{1,2}\1\d{4}|^\(?\d{4}-\d{2}-\d{2}|^\d{1,3}(?:\.\d{3})+$/', $number)) {
                return true;
            }
        }
    }

    // With the country's code: +90 532 …, 0049 171 …. An amount with a plus
    // before it has points between its thousands or its currency after it.
    if (preg_match_all('/(?<![\p{L}\d+])(?:\+[1-9]|(?<!\d[ .,:-])00 ?[1-9](?=\d?\d?[ ().\/-]))(?:[ ().\/-]{0,3}\d){7,14}(?!\d)(?!\s*(?:TL|TRY|EUR|USD|GBP|[₺€$£%]))/u', $text, $found, PREG_OFFSET_CAPTURE)) {
        foreach ($found[0] as $match) {
            if (!preg_match('/^\+\d{1,3}(?:\.\d{3})+$/', $match[0]) && (($match[0][0] === '+') || !ws_memory_secret_other_number($text, $match[1]))) {
                return true;
            }
        }
    }

    $national = array(
        // 05321234567, 07700900123
        '0[57]\d{9}',
        // 0532 123 45 67, 0(212) 555 12 34, 020 7946 0958, 01632 960 983
        '0 ?\(?[1-9]\d{1,3}\)?(?:[ -]\d{2,4}){2,4}', '0[1-9]\d{1,2}(?:\.\d{2,4}){3}',
        // 06 12 34 56 78, 06.12.34.56.78
        '0[1-9]([ .-])\d{2}(?:\1\d{2}){3}',
        // 532 123 45 67
        '\(?5\d{2}\)? \d{3} \d{2} \d{2}',
        // (212) 555-1234, 212-555-1234, 212.555.1234
        '\([2-9]\d{2}\) ?[2-9]\d{2}[ -]\d{4}', '[2-9]\d{2}([-.])[2-9]\d{2}\2\d{4}',
    );

    if (!preg_match_all('/(?<![\p{L}\d#_\/+]|\d[ .,:-]|[\p{L}\d]-|\b[A-Z]{2} )(?:' . implode('|', $national) . ')(?![\p{L}\d_\/]|[ .,:-]\d|-\p{L})/u', $text, $found, PREG_OFFSET_CAPTURE)) {
        return false;
    }

    foreach ($found[0] as $match) {
        $digits = strlen((string) preg_replace('/\D/', '', $match[0]));

        if (($digits >= 10) && ($digits <= 11) && !ws_memory_secret_other_number($text, $match[1])) {
            return true;
        }
    }

    return false;
}

/**
 * The first field of a memory entry that holds what its memory does not
 * keep. A title that ends in the word for a password speaks of the first
 * thing its text says, so the two are read together too. Pure but for lang().
 *
 * @param array $entry  title, text, project, tags (a list or a comma text)
 * @param bool  $person a person's own memory, which keeps addresses and phones
 * @return array|null field, kind, error
 */
function ws_memory_secret_fault($entry, $person)
{
    $title = trim((string) ($entry['title'] ?? ''));
    $text = trim((string) ($entry['text'] ?? ''));
    $tags = $entry['tags'] ?? '';
    $parts = array(
        array('title', $title),
        array('text', $text),
        array('project', (string) ($entry['project'] ?? '')),
    );

    if (preg_match('/(?<![\p{L}\p{N}])(?:' . WS_MEMORY_SECRET_PASSWORD_WORDS . '|' . WS_MEMORY_SECRET_KEY_WORDS . ')$/iu', ws_memory_secret_plain($title))) {
        $parts[] = array('text', $title . ': ' . $text);
    }

    foreach (is_array($tags) ? $tags : explode(',', (string) $tags) as $tag) {
        $parts[] = array('tags', (string) $tag);
    }

    foreach ($parts as $part) {
        $kind = ws_memory_secret_kind($part[1], !$person);

        if ($kind !== '') {
            return array('field' => $part[0], 'kind' => $kind, 'error' => ws_memory_secret_message($kind));
        }
    }

    return null;
}

/**
 * What whoever wrote such an entry is told: what to take out, never the
 * value. Pure but for lang().
 *
 * @param string $kind ws_memory_secret_kind()
 * @return string
 */
function ws_memory_secret_message($kind)
{
    switch ($kind) {
        case 'card':
            return lang('This looks like a card number. Memory does not keep these.');

        case 'email':
            return lang('This looks like an e-mail address. A memory that others read does not keep these.');

        case 'phone':
            return lang('This looks like a phone number. A memory that others read does not keep these.');
    }

    return lang('This looks like a password or a key. Memory does not keep these.');
}
