<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which fixed value an option of an attribute stands for, where the
 * attribute's meaning takes fixed values alone (product_attribute_options
 * .meaning_value): Google's words for a gender and an age group, and
 * PG_ATTRIBUTE_VALUE_NOT_SENT where a person said that the option goes out as
 * none. An empty column says nothing was chosen: the label counts then, where
 * it is one of the words itself. The words shops write such options with are
 * here too, to suggest a value: none is stored that a person did not see.
 *
 * Loaded by what writes an option and by what sends a product out
 * (require_once), not by every page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** product_attribute_options.meaning_value: the option goes out as no value. */
define('PG_ATTRIBUTE_VALUE_NOT_SENT', 'not_sent');

/**
 * The values of the meanings that take fixed ones, as Google's product data
 * specification writes them.
 *
 * @return array meaning => values
 */
function pg_product_attribute_meaning_values()
{
    return array(
        'gender'    => array('male', 'female', 'unisex'),
        'age_group' => array('newborn', 'infant', 'toddler', 'kids', 'adult'),
    );
}

/**
 * What an option of this meaning may hold beside '': its values and "Not
 * sent"; none for a meaning that takes any text. Pure.
 *
 * @param string $meaning
 * @return string[]
 */
function pg_product_attribute_meaning_allowed($meaning)
{
    $values = pg_product_attribute_meaning_values()[$meaning] ?? array();

    return $values ? array_merge($values, array(PG_ATTRIBUTE_VALUE_NOT_SENT)) : array();
}

/**
 * The values in words, with the ages Google reads for an age group.
 *
 * @return array value => text
 */
function pg_product_attribute_meaning_value_words()
{
    return array(
        'male'    => lang('Male'),
        'female'  => lang('Female'),
        'unisex'  => lang('Unisex'),
        'newborn' => lang('Newborn (up to 3 months)'),
        'infant'  => lang('Infant (3 to 12 months)'),
        'toddler' => lang('Toddler (1 to 5 years)'),
        'kids'    => lang('Kids (5 to 13 years)'),
        'adult'   => lang('Adult (13+ years)'),
        PG_ATTRIBUTE_VALUE_NOT_SENT => lang('Not sent'),
    );
}

/**
 * What an option says of a meaning outside the shop: the value it holds, else
 * its label. A value of another meaning is none. Pure.
 *
 * @param string $meaning
 * @param string $label
 * @param string $stored meaning_value
 * @return string
 */
function pg_product_attribute_meaning_said($meaning, $label, $stored)
{
    return in_array((string) $stored, pg_product_attribute_meaning_allowed($meaning), true) ? (string) $stored : (string) $label;
}

/**
 * Why options cannot hold the values they are given, '' when they can. Pure
 * but for its words.
 *
 * @param string $meaning their attribute's
 * @param array  $options label, and meaning_value where one was given
 * @return string plain text
 */
function pg_product_attribute_meaning_values_refusal($meaning, $options)
{
    $allowed = pg_product_attribute_meaning_allowed($meaning);

    foreach ($options as $option) {
        $value = (string) ($option['meaning_value'] ?? '');

        if (($value === '') || in_array($value, $allowed, true)) {
            continue;
        }

        return $allowed
            ? lang(array('string' => 'The meaning_value of the option {var:1} must be one of: {var:2}.', 'vars' => array($option['label'], implode(', ', $allowed))))
            : lang(array('string' => 'The option {var:1} takes no meaning_value: only the options of an attribute whose meaning is gender or age_group have one.', 'vars' => array($option['label'])));
    }

    return '';
}

/**
 * A label's two readings in small letters: "I" is "i" in English and "ı" in
 * Turkish. The form's script has the same (label_keys()). Pure.
 *
 * @param string $label
 * @return string[]
 */
function pg_product_attribute_meaning_label_keys($label)
{
    $label = str_replace('İ', 'i', trim(preg_replace('/[\s\x{00A0}]+/u', ' ', str_replace('’', "'", (string) $label)) ?? ''));

    return array_values(array_unique(array(mb_strtolower($label, 'UTF-8'), mb_strtolower(str_replace('I', 'ı', $label), 'UTF-8'))));
}

/**
 * The value a label is a known word for, '' for none: the whole label, never
 * a word of it. Pure.
 *
 * @param string $meaning
 * @param string $label
 * @return string
 */
function pg_product_attribute_meaning_known($meaning, $label)
{
    foreach (pg_product_attribute_meaning_label_keys($label) as $key) {
        foreach (pg_product_attribute_meaning_words()[$meaning] ?? array() as $value => $words) {
            if (($key === (string) $value) || in_array($key, $words, true)) {
                return (string) $value;
            }
        }
    }

    return '';
}

/**
 * The options of an attribute whose meaning takes fixed values that are tied
 * to none: nothing was chosen and the label is none of the values itself. Each
 * with the value its label is a known word for, for a person to say yes to.
 * Pure.
 *
 * @param string $meaning
 * @param array  $options id, label, no_value, meaning_value
 * @return array list of id, label, suggestion (null for none)
 */
function pg_product_attribute_meaning_open($meaning, $options)
{
    $values = pg_product_attribute_meaning_values()[$meaning] ?? array();
    $open = array();

    foreach ($values ? $options : array() as $option) {
        $said = pg_product_attribute_meaning_said($meaning, trim((string) $option['label']), $option['meaning_value'] ?? '');

        if (empty($option['no_value']) && ($said !== PG_ATTRIBUTE_VALUE_NOT_SENT) && !in_array(strtolower($said), $values, true)) {
            $known = pg_product_attribute_meaning_known($meaning, $option['label']);
            $open[] = array('id' => (int) ($option['id'] ?? 0), 'label' => (string) $option['label'], 'suggestion' => ($known === '') ? null : $known);
        }
    }

    return $open;
}

/**
 * The words shops write a gender or an age group with, in small letters. They
 * only fill in a list a person sees, or are suggested; a word that
 * names two values in two languages is left out. A baby is an infant, a girl
 * and a boy are kids.
 *
 * @return array meaning => value => words
 */
function pg_product_attribute_meaning_words()
{
    static $words = null;

    if ($words !== null) {
        return $words;
    }

    // One line a language: English, Turkish, German, French, Spanish,
    // Portuguese, Italian, Dutch, Danish/Norwegian/Swedish, Finnish, Polish,
    // Czech/Slovak, Hungarian, Romanian, Greek, Bulgarian, Russian,
    // Ukrainian, Serbian/Croatian/Slovenian, Albanian, Estonian/Latvian/
    // Lithuanian, Azerbaijani, Arabic, Persian, Hebrew, Hindi, Indonesian,
    // Vietnamese, Thai, Chinese, Japanese, Korean.
    $lists = array(
        'gender' => array(
            'male' => "man|men|men's|mens|for men|for him|boy|boys|boy's|boys'|gentleman|gentlemen
                erkek|erkekler|bay|baylar|erkek çocuk|oğlan|erkek bebek
                mann|männer|herr|herren|männlich|junge|jungen|jungs
                homme|hommes|pour homme|masculin|garçon|garçons
                hombre|hombres|masculino|caballero|caballeros|niño|niños|varón
                homem|homens|menino|meninos
                uomo|uomini|maschile|maschio|bambino|ragazzo|ragazzi
                heren|mannen|mannelijk|jongen|jongens
                mænd|mand|herre|herrer|dreng|drenge|menn|gutt|gutter|män|herrar|pojke|pojkar|kille
                mies|miehet|miesten|poika|pojat|poikien
                mężczyzna|mężczyźni|męski|męskie|męska|dla niego|chłopiec|chłopcy
                muž|muži|mužské|pánské|pánske|pánský|chlapec|chlapci|chlapecké|chlapčenské
                férfi|férfiak|fiú|fiúk
                bărbat|bărbați|bărbătesc|băiat|băieți
                άνδρας|άντρας|άνδρες|άντρες|ανδρικό|ανδρικά|αγόρι|αγόρια
                мъж|мъже|мъжки|момче|момчета
                мужчина|мужчины|мужской|мужское|мужская|мужские|для мужчин|мальчик|мальчики|для мальчиков
                чоловік|чоловіки|чоловічий|чоловіче|чоловіча|чоловічі|хлопчик|хлопчики
                muškarac|muškarci|muški|muško|muška|dječak|dječaci|dečak|dečaci|moški|moško|fant|fantje|мушкарац|мушкарци|мушки|дечак|дечаци
                mashkull|meshkuj|burra|djalë|djem
                mees|mehed|meeste|poiss|poisid|vīrietis|vīrieši|vīriešu|zēns|zēni|zēnu|vyras|vyrai|vyrams|vyriška|berniukas|berniukai|berniukams
                kişilər|oğlanlar
                رجل|رجال|رجالي|للرجال|ذكر|ولد|أولاد|ولادي
                مرد|مردان|مردانه|پسر|پسرانه
                גבר|גברים|לגברים|זכר|בן|בנים|לבנים
                पुरुष|लड़का|लड़के
                pria|laki-laki|lelaki|anak laki-laki
                nam|nam giới|bé trai
                ชาย|ผู้ชาย|เด็กชาย|เด็กผู้ชาย
                男|男性|男士|男款|男装|男裝|男童|男孩|男生
                メンズ|男の子|ボーイズ|紳士
                남성|남자|남|남성용|남아|남자아이",
            'female' => "woman|women|women's|womens|for women|for her|lady|ladies|ladies'|girl|girls|girl's|girls'
                kadın|kadınlar|bayan|bayanlar|kız|kız çocuk|kız çocuğu|kız bebek|hanım
                frau|frauen|damen|weiblich|mädchen
                femme|femmes|pour femme|féminin|fille|filles
                mujer|mujeres|femenino|femenina|señora|señoras|niña|niñas
                mulher|mulheres|feminino|feminina|menina|meninas|senhora
                donna|donne|femminile|femmina|bambina|ragazza|ragazze
                dames|vrouw|vrouwen|vrouwelijk|meisje|meisjes
                dame|damer|kvinde|kvinder|pige|piger|kvinne|kvinner|jente|jenter|kvinna|kvinnor|dam|flicka|flickor|tjej
                nainen|naiset|naisten|tyttö|tytöt|tyttöjen
                kobieta|kobiety|damski|damskie|damska|dla niej|dziewczynka|dziewczynki|dziewczyna
                žena|ženy|ženské|dámské|dámske|dámský|dívka|dívky|dívčí|dievča|dievčatá|dievčenské
                nő|nők|női|lány|lányok
                femeie|femei|damă|fată|fete|fetiță|fetițe
                γυναίκα|γυναίκες|γυναικείο|γυναικεία|κορίτσι|κορίτσια
                жена|жени|дамски|дамско|момиче|момичета
                женщина|женщины|женский|женское|женская|женские|для женщин|девочка|девочки|для девочек
                жінка|жінки|жіночий|жіноче|жіноча|жіночі|дівчинка|дівчатка
                žene|ženski|žensko|ženska|djevojčica|djevojčice|devojčica|devojčice|ženske|dekle|dekleta|deklica|deklice|жене|женски|женско|девојчица|девојчице
                femër|femra|gra|grua|vajzë|vajza
                naine|naised|naiste|tüdruk|tüdrukud|sieviete|sievietes|sieviešu|meitene|meitenes|meiteņu|moteris|moterys|moterims|moteriška|mergaitė|mergaitės|mergaitėms
                qadın|qadınlar|qız|qızlar
                امرأة|نساء|نسائي|للنساء|أنثى|بنت|بنات|بناتي|سيدات
                زن|زنان|زنانه|دختر|دخترانه
                אישה|נשים|לנשים|נקבה|בת|בנות|לבנות
                महिला|महिलाएं|महिलाएँ|स्त्री|लड़की|लड़कियां
                wanita|perempuan|anak perempuan
                nữ|nữ giới|phụ nữ|bé gái
                หญิง|ผู้หญิง|เด็กหญิง|เด็กผู้หญิง
                女|女性|女士|女款|女装|女裝|女童|女孩|女生
                レディース|女の子|ガールズ|婦人
                여성|여자|여|여성용|여아|여자아이",
            'unisex' => "uni|uni-sex|uni sex|for all genders|all genders|gender neutral|gender-neutral|both
                üniseks|uniseks|unisexs|kadın / erkek|kadın/erkek|erkek/kadın|erkek / kadın|kadın erkek|kadın ve erkek
                damen/herren|herren/damen|damen und herren|damen & herren
                mixte|homme/femme|femme/homme
                hombre/mujer|mujer/hombre
                unissex|unissexo|unisexo
                uomo/donna|donna/uomo
                dames/heren|heren/dames
                unisexové
                унисекс|унісекс|γιούνισεξ
                للجنسين|يونيسكس|یونیسکس|יוניסקס
                यूनिसेक्स|ยูนิเซ็กซ์
                男女通用|中性|男女兼用|男女共用|ユニセックス|남녀공용|유니섹스",
        ),
        'age_group' => array(
            'newborn' => "newborns|new born|new-born
                yenidoğan|yeni doğan
                neugeborene|neugeborenes|neugeborener
                nouveau-né|nouveau-nés|nouveau né|naissance
                recién nacido|recién nacidos
                recém-nascido|recém-nascidos|recém nascido
                neonato|neonati
                pasgeboren|pasgeborene|pasgeborenen
                nyfødt|nyfødte|nyfödd|nyfödda
                vastasyntynyt|vastasyntyneet
                noworodek|noworodki
                novorozenec|novorozenci|novorodenec|novorodenci
                újszülött|újszülöttek
                nou-născut|nou-născuți|nou născut
                νεογέννητο|νεογέννητα
                новородено|новородени|новорожденный|новорожденные|новорождённый|новорождённые|для новорожденных|новонароджений|новонароджені
                novorođenče|novorođenčad|novorojenček|novorojenčki
                i porsalindur|vastsündinu|vastsündinud|jaundzimušais|jaundzimušie|naujagimis|naujagimiai|naujagimiams
                yenidoğulmuş
                حديث الولادة|حديثي الولادة|نوزاد|יילוד|יילודים
                नवजात|sơ sinh|trẻ sơ sinh|baru lahir|bayi baru lahir|แรกเกิด|ทารกแรกเกิด
                新生儿|新生兒|新生児|신생아",
            'infant' => "infants|baby|babies|baby's
                bebek|bebekler
                säugling|säuglinge|babys
                bébé|bébés|nourrisson|nourrissons
                bebé|bebés|bebê|bebês|lactante|lactantes
                lattante|lattanti|bimbo
                zuigeling|zuigelingen|baby's
                spædbarn|spædbørn|spedbarn|spädbarn|bebis|bebisar|vauva|vauvat
                niemowlę|niemowlęta|niemowlęce
                kojenec|kojenci|dojča|dojčatá|miminko|miminka
                csecsemő|csecsemők|baba|babák
                bebeluș|bebeluși|sugar
                βρέφος|βρέφη|βρεφικό|βρεφικά|μωρό|μωρά
                бебе|бебета|бебешки|младенец|младенцы|немовля|немовлята
                beba|bebe|dojenče|dojenčki|dojenčad
                foshnjë|foshnja|beebi|imik|imikud|zīdainis|zīdaiņi|mazulis|kūdikis|kūdikiai|kūdikiams
                körpə|körpələr
                رضيع|رضع|بيبي|نوزادی|شیرخوار|תינוק|תינוקות
                शिशु|bayi|em bé|ทารก|婴儿|嬰兒|宝宝|乳児|ベビー|赤ちゃん|아기|영아",
            'toddler' => "toddlers|small child|small children
                küçük çocuk|küçük çocuklar|yürümeye başlayan
                kleinkind|kleinkinder
                tout-petit|tout-petits|petite enfance|jeune enfant
                niño pequeño|niños pequeños|primeros pasos
                criança pequena|crianças pequenas
                bambino piccolo|bambini piccoli|prima infanzia
                peuter|peuters|dreumes|kleuter|kleuters
                småbarn|småbørn|taapero|taaperot
                maluch|maluchy|małe dziecko
                batole|batolata|batoľa|batoľatá
                kisgyermek|kisgyermekek|kisgyerek|totyogó
                copil mic|copii mici
                νήπιο|νήπια|νηπιακό
                малко дете|малки деца|дети ясельного возраста|тоддлер|малюк|малюки
                malčki|malček|mališan|mališani
                väikelaps|väikelapsed|mazbērns|mazbērni|mažylis|mažyliai
                kiçik uşaq
                طفل صغير|أطفال صغار|کودک نوپا|نوپا|פעוט|פעוטות
                balita|trẻ mới biết đi|เด็กวัยหัดเดิน|幼儿|幼兒|幼児|유아",
            'kids' => "kid|kid's|kids'|child|children|children's|childrens|junior|juniors|youth|boy|boys|girl|girls
                çocuk|çocuklar|kız çocuk|erkek çocuk|kız çocuğu|erkek çocuğu
                kind|kinder|jungen|mädchen
                enfant|enfants|garçon|garçons|fille|filles
                niño|niños|niña|niñas|infantil
                criança|crianças|menino|meninos|menina|meninas
                bambino|bambini|bambina|bambine
                kinderen|jongen|jongens|meisje|meisjes
                barn|børn|dreng|drenge|pige|piger|gutt|jente|pojke|flicka
                lapsi|lapset|lasten|poika|tyttö
                dziecko|dzieci|dziecięce|dziecięcy|chłopiec|dziewczynka
                dítě|děti|dětské|dieťa|deti|detské|chlapec|dívka|dievča
                gyermek|gyermekek|gyerek|gyerekek|fiú|lány
                copil|copii|băiat|fată
                παιδί|παιδιά|παιδικό|παιδικά|αγόρι|κορίτσι
                дете|деца|детски|детско|момче|момиче|ребенок|ребёнок|дети|детский|детское|детская|детские|для детей|мальчик|девочка|дитина|діти|дитячий|дитяче|дитячі
                dijete|djeca|dječji|dječje|deca|dečiji|dečije|otrok|otroci|otroški|otroško
                fëmijë|fëmijët|laps|lapsed|laste|bērns|bērni|bērnu|vaikas|vaikai|vaikams|vaikiška
                uşaq|uşaqlar
                طفل|أطفال|اطفال|للأطفال|ولادي|بناتي|بچه|بچگانه|کودک|کودکان|ילד|ילדה|ילדים|לילדים
                बच्चा|बच्चे|anak|anak-anak|trẻ em|bé trai|bé gái|เด็ก|เด็กชาย|เด็กหญิง
                儿童|兒童|小孩|男童|女童|キッズ|子供|子ども|こども|ジュニア|아동|어린이|키즈|주니어",
            'adult' => "adults|adult's|grown-up|grown-ups|man|men|woman|women|men's|women's|teen|teens|teenager|teenagers
                yetişkin|yetişkinler|kadın|erkek|bay|bayan
                erwachsene|erwachsener|damen|herren
                adulte|adultes|homme|femme|hommes|femmes
                adulto|adultos|adulta|adultas|hombre|mujer|homem|mulher
                adulti|uomo|donna
                volwassene|volwassenen|heren|dames
                voksen|voksne|vuxen|vuxna|herre|dame|aikuinen|aikuiset|aikuisten
                dorosły|dorośli|dla dorosłych|dospělý|dospělí|dospelý|dospelí
                felnőtt|felnőttek|ενήλικας|ενήλικες|ενήλικοι
                възрастен|възрастни|взрослый|взрослые|для взрослых|дорослий|дорослі|для дорослих
                odrasli|odrasla osoba|одрасли|i rritur|të rritur
                täiskasvanu|täiskasvanud|pieaugušais|pieaugušie|suaugęs|suaugusieji|suaugusiems
                böyüklər
                بالغ|بالغين|بالغون|للكبار|كبار|بزرگسال|بزرگسالان|מבוגר|מבוגרים|למבוגרים
                वयस्क|dewasa|người lớn|ผู้ใหญ่|成人|大人|成年人|おとな|성인|어른",
        ),
    );

    $words = array_map(function ($values) {
        return array_map(function ($list) {
            return array_values(array_unique(array_filter(array_map('trim', preg_split('/[|\n]/u', $list)), 'strlen')));
        }, $values);
    }, $lists);

    return $words;
}
