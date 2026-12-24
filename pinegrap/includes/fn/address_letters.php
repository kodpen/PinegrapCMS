<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The letters of an address: how a title in Cyrillic, Greek, Armenian or
 * Georgian, or in a Latin alphabet with marks, is written in plain Latin
 * letters for an address name or a file name, and which name a record saved
 * before this table keeps.
 *
 * Addresses and file names only. A comparison, a sort or a search reads
 * pg_transliterate_to_ascii() (content.php), whose table knows the Latin
 * letters alone: with these letters in it a Cyrillic value would compare
 * equal to a Latin one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The longest address name made of a title: address_name is varchar(255), and
// the number of a name that is taken goes after it.
define('PG_ADDRESS_NAME_MAX', 245);

/**
 * The letters of pg_transliterate_ascii_table() and, after them, those that
 * only an address needs, as letter => plain. An entry of two letters comes
 * before the letters it is made of: the entries are replaced in this order,
 * here and in the product screen's preview.
 *
 * The standard of each script, its marks and apostrophes dropped and its
 * rules that hang on a letter's place in the word left out:
 * - Cyrillic, Armenian, Georgian: BGN/PCGN (Russian 1947, Armenian 1981,
 *   Georgian 2009, which is Georgia's own of 2002). A sign several languages
 *   share has its Russian value, whatever the language: a title does not say
 *   it. A letter Russian lacks has the value of the language that has it. The
 *   hard sign is read by the letter after it: before е, ё, ю and я, the only
 *   places Russian writes it, it is dropped; elsewhere it is the Bulgarian
 *   vowel, "a".
 * - Greek: ISO 843:1997, letter by letter (ELOT 743, type 1).
 *
 * Arabic, Hebrew, Chinese, Japanese, Korean, Thai and the Indic scripts are
 * not here on purpose: they leave out vowels or are read by the word, so a
 * table would write a wrong name. Such a record opens by its number.
 *
 * @return array
 */
function pg_address_ascii_table()
{
    static $table = null;

    if ($table !== null) {
        return $table;
    }

    // Latin letters with marks the common table lacks: Vietnamese, Polish,
    // Czech, Hungarian, Romanian, the Baltic languages, Icelandic, Maltese,
    // Welsh, Azerbaijani and others, by their plain letter.
    $latin = array(
        'a' => 'ăąǎǟǡǻȁȃȧḁạảấầẩẫậắằẳẵặ',
        'A' => 'ĂĄǍǞǠǺȀȂȦḀẠẢẤẦẨẪẬẮẰẲẴẶ',
        'b' => 'ḃḅḇ',
        'B' => 'ḂḄḆ',
        'c' => 'ĉċḉ',
        'C' => 'ĈĊḈ',
        'd' => 'ðḋḍḏḑḓ',
        'D' => 'ÐḊḌḎḐḒ',
        'e' => 'əĕėęěȅȇȩḕḗḙḛḝẹẻẽếềểễệ',
        'E' => 'ĔĖĘĚƏȄȆȨḔḖḘḚḜẸẺẼẾỀỂỄỆ',
        'f' => 'ḟ',
        'F' => 'Ḟ',
        'g' => 'ĝġģǧǵḡ',
        'G' => 'ĜĠĢǦǴḠ',
        'h' => 'ĥħȟḣḥḧḩḫẖ',
        'H' => 'ĤĦȞḢḤḦḨḪ',
        'i' => 'ĩĭįǐȉȋḭḯỉị',
        'I' => 'ĨĬĮǏȈȊḬḮỈỊ',
        'j' => 'ĵǰ',
        'J' => 'Ĵ',
        'k' => 'ķĸǩḱḳḵ',
        'K' => 'ĶǨḰḲḴ',
        'l' => 'ĺļľŀḷḹḻḽ',
        'L' => 'ĹĻĽĿḶḸḺḼ',
        'm' => 'ḿṁṃ',
        'M' => 'ḾṀṂ',
        'n' => 'ņŉǹṅṇṉṋ',
        'N' => 'ŅǸṄṆṈṊ',
        'o' => 'ŏőơǒǫǭȍȏȫȭȯȱṍṏṑṓọỏốồổỗộớờởỡợǿ',
        'O' => 'ŎŐƠǑǪǬȌȎȪȬȮȰṌṎṐṒỌỎỐỒỔỖỘỚỜỞỠỢǾ',
        'p' => 'ṕṗ',
        'P' => 'ṔṖ',
        'r' => 'ŕŗȑȓṙṛṝṟ',
        'R' => 'ŔŖȐȒṘṚṜṞ',
        's' => 'ŝſșṡṣṥṧṩ',
        'S' => 'ŜȘṠṢṤṦṨ',
        't' => 'ţŧțṫṭṯṱẗ',
        'T' => 'ŢŦȚṪṬṮṰ',
        'u' => 'ŭůűųưǔǖǘǚǜȕȗṳṵṷṹṻụủứừửữự',
        'U' => 'ŬŮŰŲƯǓǕǗǙǛȔȖṲṴṶṸṺỤỦỨỪỬỮỰ',
        'v' => 'ṽṿ',
        'V' => 'ṼṾ',
        'w' => 'ŵẁẃẅẇẉẘ',
        'W' => 'ŴẀẂẄẆẈ',
        'x' => 'ẋẍ',
        'X' => 'ẊẌ',
        'y' => 'ŷȳẏẙỳỵỷỹ',
        'Y' => 'ŶŸȲẎỲỴỶỸ',
        'z' => 'ẑẓẕ',
        'Z' => 'ẐẒẔ',
    );

    $letters = array(
        // A letter and a combining mark that together are another letter:
        // й, ї, ў, and a Greek υ that a diaeresis takes out of its pair.
        "и\u{0306}" => 'y', "И\u{0306}" => 'Y', "і\u{0308}" => 'yi', "І\u{0308}" => 'Yi', "у\u{0306}" => 'w', "У\u{0306}" => 'W',
        "αυ\u{0308}" => 'ay', "ευ\u{0308}" => 'ey', "ηυ\u{0308}" => 'iy', "ου\u{0308}" => 'oy',

        // Latin letters written with two.
        'þ' => 'th', 'Þ' => 'Th', 'ŋ' => 'ng', 'Ŋ' => 'Ng', 'ẞ' => 'SS', 'ĳ' => 'ij',
        'Ĳ' => 'IJ', 'ǽ' => 'ae', 'Ǽ' => 'AE',

        // The Russian hard sign and the letter after it.
        'ъе' => 'ye', 'ЪЕ' => 'YE', 'ъё' => 'ye', 'ЪЁ' => 'YE',
        'ъю' => 'yu', 'ЪЮ' => 'YU', 'ъя' => 'ya', 'ЪЯ' => 'YA',
        // Russian
        'а' => 'a', 'А' => 'A', 'б' => 'b', 'Б' => 'B', 'в' => 'v', 'В' => 'V',
        'г' => 'g', 'Г' => 'G', 'д' => 'd', 'Д' => 'D', 'е' => 'e', 'Е' => 'E',
        'ё' => 'e', 'Ё' => 'E', 'ж' => 'zh', 'Ж' => 'Zh', 'з' => 'z', 'З' => 'Z',
        'и' => 'i', 'И' => 'I', 'й' => 'y', 'Й' => 'Y', 'к' => 'k', 'К' => 'K',
        'л' => 'l', 'Л' => 'L', 'м' => 'm', 'М' => 'M', 'н' => 'n', 'Н' => 'N',
        'о' => 'o', 'О' => 'O', 'п' => 'p', 'П' => 'P', 'р' => 'r', 'Р' => 'R',
        'с' => 's', 'С' => 'S', 'т' => 't', 'Т' => 'T', 'у' => 'u', 'У' => 'U',
        'ф' => 'f', 'Ф' => 'F', 'х' => 'kh', 'Х' => 'Kh', 'ц' => 'ts', 'Ц' => 'Ts',
        'ч' => 'ch', 'Ч' => 'Ch', 'ш' => 'sh', 'Ш' => 'Sh', 'щ' => 'shch', 'Щ' => 'Shch',
        'ъ' => 'a', 'Ъ' => 'A', 'ы' => 'y', 'Ы' => 'Y', 'ь' => '', 'Ь' => '',
        'э' => 'e', 'Э' => 'E', 'ю' => 'yu', 'Ю' => 'Yu', 'я' => 'ya', 'Я' => 'Ya',
        // Ukrainian, Belarusian
        'ґ' => 'g', 'Ґ' => 'G', 'є' => 'ye', 'Є' => 'Ye', 'і' => 'i', 'І' => 'I',
        'ї' => 'yi', 'Ї' => 'Yi', 'ў' => 'w', 'Ў' => 'W',
        // Serbian, Macedonian, Bulgarian
        'ђ' => 'd', 'Ђ' => 'D', 'ј' => 'j', 'Ј' => 'J', 'љ' => 'lj', 'Љ' => 'Lj',
        'њ' => 'nj', 'Њ' => 'Nj', 'ћ' => 'c', 'Ћ' => 'C', 'џ' => 'dz', 'Џ' => 'Dz',
        'ѓ' => 'g', 'Ѓ' => 'G', 'ќ' => 'k', 'Ќ' => 'K', 'ѕ' => 'dz', 'Ѕ' => 'Dz',
        'ѐ' => 'e', 'Ѐ' => 'E', 'ѝ' => 'i', 'Ѝ' => 'I',
        // Kazakh, Kyrgyz, Mongolian
        'ә' => 'a', 'Ә' => 'A', 'ғ' => 'gh', 'Ғ' => 'Gh', 'қ' => 'q', 'Қ' => 'Q',
        'ң' => 'ng', 'Ң' => 'Ng', 'ө' => 'o', 'Ө' => 'O', 'ұ' => 'u', 'Ұ' => 'U',
        'ү' => 'u', 'Ү' => 'U', 'һ' => 'h', 'Һ' => 'H',
        // Tajik, Tatar, Bashkir
        'ҳ' => 'h', 'Ҳ' => 'H', 'ҷ' => 'j', 'Ҷ' => 'J', 'җ' => 'j', 'Җ' => 'J',
        'ӣ' => 'i', 'Ӣ' => 'I', 'ӯ' => 'u', 'Ӯ' => 'U', 'ҡ' => 'q', 'Ҡ' => 'Q',
        'ҙ' => 'z', 'Ҙ' => 'Z', 'ҫ' => 's', 'Ҫ' => 'S',

        // Greek, its pairs with υ first
        'αυ' => 'au', 'Αυ' => 'Au', 'ΑΥ' => 'AU', 'αύ' => 'au', 'Αύ' => 'Au', 'ΑΎ' => 'AU',
        'ευ' => 'eu', 'Ευ' => 'Eu', 'ΕΥ' => 'EU', 'εύ' => 'eu', 'Εύ' => 'Eu', 'ΕΎ' => 'EU',
        'ηυ' => 'iu', 'Ηυ' => 'Iu', 'ΗΥ' => 'IU', 'ηύ' => 'iu', 'Ηύ' => 'Iu', 'ΗΎ' => 'IU',
        'ου' => 'ou', 'Ου' => 'Ou', 'ΟΥ' => 'OU', 'ού' => 'ou', 'Ού' => 'Ou', 'ΟΎ' => 'OU',
        'α' => 'a', 'Α' => 'A', 'ά' => 'a', 'Ά' => 'A', 'β' => 'v', 'Β' => 'V',
        'γ' => 'g', 'Γ' => 'G', 'δ' => 'd', 'Δ' => 'D', 'ε' => 'e', 'Ε' => 'E',
        'έ' => 'e', 'Έ' => 'E', 'ζ' => 'z', 'Ζ' => 'Z', 'η' => 'i', 'Η' => 'I',
        'ή' => 'i', 'Ή' => 'I', 'θ' => 'th', 'Θ' => 'Th', 'ι' => 'i', 'Ι' => 'I',
        'ί' => 'i', 'Ί' => 'I', 'ϊ' => 'i', 'Ϊ' => 'I', 'κ' => 'k', 'Κ' => 'K',
        'λ' => 'l', 'Λ' => 'L', 'μ' => 'm', 'Μ' => 'M', 'ν' => 'n', 'Ν' => 'N',
        'ξ' => 'x', 'Ξ' => 'X', 'ο' => 'o', 'Ο' => 'O', 'ό' => 'o', 'Ό' => 'O',
        'π' => 'p', 'Π' => 'P', 'ρ' => 'r', 'Ρ' => 'R', 'σ' => 's', 'Σ' => 'S',
        'τ' => 't', 'Τ' => 'T', 'υ' => 'y', 'Υ' => 'Y', 'ύ' => 'y', 'Ύ' => 'Y',
        'ϋ' => 'y', 'Ϋ' => 'Y', 'φ' => 'f', 'Φ' => 'F', 'χ' => 'ch', 'Χ' => 'Ch',
        'ψ' => 'ps', 'Ψ' => 'Ps', 'ω' => 'o', 'Ω' => 'O', 'ώ' => 'o', 'Ώ' => 'O',
        'ΐ' => 'i', 'ΰ' => 'y', 'ς' => 's',

        // Armenian
        'ու' => 'u', 'Ու' => 'U', 'ՈՒ' => 'U', 'և' => 'ev',
        'ա' => 'a', 'Ա' => 'A', 'բ' => 'b', 'Բ' => 'B', 'գ' => 'g', 'Գ' => 'G',
        'դ' => 'd', 'Դ' => 'D', 'ե' => 'e', 'Ե' => 'E', 'զ' => 'z', 'Զ' => 'Z',
        'է' => 'e', 'Է' => 'E', 'ը' => 'y', 'Ը' => 'Y', 'թ' => 't', 'Թ' => 'T',
        'ժ' => 'zh', 'Ժ' => 'Zh', 'ի' => 'i', 'Ի' => 'I', 'լ' => 'l', 'Լ' => 'L',
        'խ' => 'kh', 'Խ' => 'Kh', 'ծ' => 'ts', 'Ծ' => 'Ts', 'կ' => 'k', 'Կ' => 'K',
        'հ' => 'h', 'Հ' => 'H', 'ձ' => 'dz', 'Ձ' => 'Dz', 'ղ' => 'gh', 'Ղ' => 'Gh',
        'ճ' => 'ch', 'Ճ' => 'Ch', 'մ' => 'm', 'Մ' => 'M', 'յ' => 'y', 'Յ' => 'Y',
        'ն' => 'n', 'Ն' => 'N', 'շ' => 'sh', 'Շ' => 'Sh', 'ո' => 'o', 'Ո' => 'O',
        'չ' => 'ch', 'Չ' => 'Ch', 'պ' => 'p', 'Պ' => 'P', 'ջ' => 'j', 'Ջ' => 'J',
        'ռ' => 'rr', 'Ռ' => 'Rr', 'ս' => 's', 'Ս' => 'S', 'վ' => 'v', 'Վ' => 'V',
        'տ' => 't', 'Տ' => 'T', 'ր' => 'r', 'Ր' => 'R', 'ց' => 'ts', 'Ց' => 'Ts',
        'ւ' => 'v', 'Ւ' => 'V', 'փ' => 'p', 'Փ' => 'P', 'ք' => 'k', 'Ք' => 'K',
        'օ' => 'o', 'Օ' => 'O', 'ֆ' => 'f', 'Ֆ' => 'F',

        // Georgian, and its capitals
        'ა' => 'a', 'Ა' => 'A', 'ბ' => 'b', 'Ბ' => 'B', 'გ' => 'g', 'Გ' => 'G',
        'დ' => 'd', 'Დ' => 'D', 'ე' => 'e', 'Ე' => 'E', 'ვ' => 'v', 'Ვ' => 'V',
        'ზ' => 'z', 'Ზ' => 'Z', 'თ' => 't', 'Თ' => 'T', 'ი' => 'i', 'Ი' => 'I',
        'კ' => 'k', 'Კ' => 'K', 'ლ' => 'l', 'Ლ' => 'L', 'მ' => 'm', 'Მ' => 'M',
        'ნ' => 'n', 'Ნ' => 'N', 'ო' => 'o', 'Ო' => 'O', 'პ' => 'p', 'Პ' => 'P',
        'ჟ' => 'zh', 'Ჟ' => 'Zh', 'რ' => 'r', 'Რ' => 'R', 'ს' => 's', 'Ს' => 'S',
        'ტ' => 't', 'Ტ' => 'T', 'უ' => 'u', 'Უ' => 'U', 'ფ' => 'p', 'Ფ' => 'P',
        'ქ' => 'k', 'Ქ' => 'K', 'ღ' => 'gh', 'Ღ' => 'Gh', 'ყ' => 'q', 'Ყ' => 'Q',
        'შ' => 'sh', 'Შ' => 'Sh', 'ჩ' => 'ch', 'Ჩ' => 'Ch', 'ც' => 'ts', 'Ც' => 'Ts',
        'ძ' => 'dz', 'Ძ' => 'Dz', 'წ' => 'ts', 'Წ' => 'Ts', 'ჭ' => 'ch', 'Ჭ' => 'Ch',
        'ხ' => 'kh', 'Ხ' => 'Kh', 'ჯ' => 'j', 'Ჯ' => 'J', 'ჰ' => 'h', 'Ჰ' => 'H',

        // The marks of a letter sent as a letter and a mark ("e" and an
        // accent, as macOS names files): the letter stays.
        "\u{0300}" => '', "\u{0301}" => '', "\u{0302}" => '', "\u{0303}" => '', "\u{0304}" => '', "\u{0306}" => '',
        "\u{0307}" => '', "\u{0308}" => '', "\u{0309}" => '', "\u{030A}" => '', "\u{030B}" => '', "\u{030C}" => '',
        "\u{030F}" => '', "\u{0311}" => '', "\u{031B}" => '', "\u{0323}" => '', "\u{0324}" => '', "\u{0325}" => '',
        "\u{0326}" => '', "\u{0327}" => '', "\u{0328}" => '', "\u{032D}" => '', "\u{032E}" => '', "\u{0330}" => '',
        "\u{0331}" => '', "\u{0342}" => '',
    );

    $table = pg_transliterate_ascii_table();

    foreach ($latin as $plain => $marked) {
        $table += array_fill_keys(preg_split('//u', $marked, -1, PREG_SPLIT_NO_EMPTY), $plain);
    }

    $table += $letters;

    return $table;
}

/**
 * A text with its letters spelled for an address; what the table does not
 * know stays as it is. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_address_to_ascii($text)
{
    static $letters = null;
    static $plain = null;

    if ($letters === null) {
        $letters = array_keys(pg_address_ascii_table());
        $plain = array_values(pg_address_ascii_table());
    }

    return str_replace($letters, $plain, (string) $text);
}

/**
 * Whether a name is one made of $name: itself, or $name numbered because it
 * was taken. A record's number follows a hyphen and counts on from the one
 * $name ends with; a catalog item's stands in brackets. Pure.
 *
 * @param string $stored
 * @param string $name
 * @param bool   $catalog
 * @return bool
 */
function pg_address_name_is_of($stored, $name, $catalog = false)
{
    $stored = (string) $stored;
    $name = (string) $name;

    if (($stored === '') || ($name === '')) {
        return false;
    }

    if ($stored === $name) {
        return true;
    }

    if ($catalog) {
        return preg_match('/^' . preg_quote($name, '/') . '(\[\d+\])+$/D', $stored) === 1;
    }

    $from = 0;

    if (preg_match('/^(.*?)-(\d+)$/D', $name, $end)) {
        $name = $end[1];
        $from = (int) $end[2];
    }

    return (preg_match('/^' . preg_quote($name, '/') . '-(\d+)$/D', $stored, $number) === 1) && ((int) $number[1] > $from);
}

/**
 * Whether a record keeps the name it has: its title is spelled differently by
 * today's table than by the common one ("Обзор iPhone" was "iphone"), and the
 * stored name is the one the common table made of this title, whole or as the
 * column cut it. The save of another field then moves no address. A new title
 * gives a new name. Pure.
 *
 * @param string $stored
 * @param string $title
 * @return bool
 */
function pg_address_name_kept($stored, $title)
{
    $before = pg_address_name_of_ascii(pg_transliterate_to_ascii($title));

    return ($before !== create_address_name($title))
        && (pg_address_name_is_of($stored, $before) || (((string) $stored !== '') && ((string) $stored === substr($before, 0, 255))));
}

/**
 * The same for a catalog item whose name is written again by a file imported
 * once more: "item[3]", made of a name in Cyrillic, is its address on the
 * site and stays. Pure.
 *
 * @param string $stored
 * @param string $name the name as the file writes it
 * @return bool
 */
function pg_catalog_address_name_kept($stored, $name)
{
    $before = pg_catalog_address_of_ascii(pg_transliterate_to_ascii(trim((string) $name)));

    return ($before !== pg_catalog_address_slug($name)) && pg_address_name_is_of($stored, $before, true);
}
