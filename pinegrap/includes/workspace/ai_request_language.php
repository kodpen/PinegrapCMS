<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the language a request is answered in: read from the words of
 * the request alone, by its common words and endings, with no call to a
 * provider. The panel's language says nothing about it, and stands in only
 * where no person wrote anything.
 *
 * Turkish and English are told apart by name. Anything else, and a text the
 * words leave in doubt, is left to the model, which reads it better: the
 * line then says "the language of the request".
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
 * The characters of a request read for its language: a long pasted text
 * tells nothing its first lines do not.
 */
const WS_REQUEST_LANGUAGE_READ = 2000;

/**
 * What stands after "Answer in" for a request: "Turkish" or "English" when
 * its words tell, else the language of the request, unnamed. With no words
 * of its own a message (a tag, a picture) is answered in the language the
 * person last wrote in, and a job nobody wrote (a report, a summary) in the
 * panel's language.
 *
 * @param string $text
 * @param bool   $message a person sent it as a message
 * @param string $panel   the panel's language by name
 * @return string
 */
function ws_request_language_told($text, $message, $panel)
{
    $text = ws_request_language_site_text_out(ws_request_language_words($text));

    if (!preg_match('/\p{L}{2}/u', $text)) {
        return $message ? 'the language the person last wrote in (' . $panel . ' if they wrote nothing yet)' : $panel;
    }

    // A request that names a language may ask for its answer in it.
    if (preg_match('/(?<!\p{L})(turkish|english|german|french|spanish|italian|dutch|portuguese|russian|arabic|azerbaijani|(turk|ingiliz|alman|fransiz|ispanyol|italyan|rus|arap|azeri|portekiz)c[ea]\p{L}*)(?!\p{L})/u', ws_request_language_fold($text))) {
        return 'the language of the request, or the one it asks for';
    }

    $sure = ws_request_language_sure($text);

    return ($sure !== '') ? $sure : 'the language of the request';
}

/**
 * The line that ends a step's tool answers: their sentences are the site's
 * English, and what stands last is what a model writes on from.
 *
 * @param string $language ws_request_language_told(), '' for none
 * @return string
 */
function ws_request_language_reminder($language)
{
    return ((string) $language === '') ? '' : 'Write to the person in ' . $language . ', in your own words.';
}

/**
 * The conversation with the reminder under the last tool answer of a step.
 * It is stored with the answer, so the next step sends the same bytes again
 * and a provider's prompt cache still holds. Pure.
 *
 * @param array $state
 * @return array
 */
function ws_request_language_remind($state)
{
    $line = ws_request_language_reminder($state['language'] ?? '');
    $last = count((array) ($state['messages'] ?? array())) - 1;

    if (($line === '') || ($last < 0) || (($state['messages'][$last]['role'] ?? '') !== 'tool') || !is_string($state['messages'][$last]['content'] ?? null)) {
        return $state;
    }

    $state['messages'][$last]['content'] .= "\n" . $line;

    return $state;
}

/**
 * A request without the line the Assistant column writes behind the
 * person's words, "(Orders · Period: This month)": it is in the panel's
 * language. The line ends a message, but a recording's words or the next
 * message of the person may follow it. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_request_language_screen_line_out($text)
{
    $pieces = preg_split('/(\r\n|\r|\n|(?=\[voice message, (?:not transcribed|machine transcript)))/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: array($text);

    foreach ($pieces as $index => $piece) {
        if (ws_talk_screen_line_parts($piece)) {
            $piece = rtrim($piece);
            $pieces[$index] = substr($piece, 0, -strlen('(' . ws_talk_screen_line_text($piece) . ')')) . ' ';
        }
    }

    return implode('', $pieces);
}

/**
 * The words without the texts the site sends in the person's name, in the
 * panel's language: a button that is the whole message ("Go on"), and the
 * line that counts the notes of a canvas sent without a message, their own
 * texts under it. Known in the request's language and in English; the other
 * languages are not read, an answering application's call has no memory
 * left for them.
 *
 * @param string $text ws_request_language_words()
 * @return string
 */
function ws_request_language_site_text_out($text)
{
    $lines = preg_split('/\R/u', $text, 2) ?: array($text);
    $first = trim($lines[0]);

    if (count($lines) === 1 && in_array($first, array('Go on', lang('Go on'), 'Fix what is found', lang('Fix what is found')), true)) {
        return '';
    }

    $notes = array('1 note on the canvas', lang('1 note on the canvas'));

    if (preg_match('/[0-9]+/', $first, $count)) {
        $notes[] = $count[0] . ' notes on the canvas';
        $notes[] = lang(array('string' => '{var:1} notes on the canvas', 'vars' => $count[0]));
    }

    return in_array($first, $notes, true) ? (string) ($lines[1] ?? '') : $text;
}

/**
 * The words of a request the person wrote: without the screen's line, tags
 * and the names the site puts before them, links, addresses, code, file
 * names and the site's own words around a recording. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_request_language_words($text)
{
    // Before the cut, which would open a line's brackets.
    $text = mb_substr(ws_request_language_screen_line_out((string) $text), 0, WS_REQUEST_LANGUAGE_READ);
    $name = '\p{Lu}[^\s<>:;,.!?]*';
    $joint = '(?:of|and|for|the|with|ve|ile|için|&|-)';

    $steps = array(
        '/\[voice message, not transcribed[^\]]*\]/u'                           => ' ',
        '/\[voice message, machine transcript: (.*)\]/su'                       => '$1',
        '/```.*?(?:```|$)/su'                                                   => ' ',
        '/`[^`]*`/u'                                                            => ' ',
        '~(?:https?://|www\.)\S+~iu'                                            => ' ',
        '/[^\s<>@]+@[^\s<>]+/u'                                                => ' ',
        // A tag written by hand, and the command a request opens with.
        '~(?<![\p{L}\p{N}_<])@[\p{L}\p{N}_\-]+|^\s*/\p{L}+(?!\S)~u'                => ' ',
        '/[\p{L}\p{N}_\-]+(?:\.[\p{L}\p{N}_\-]+)*\.(?:php|js|css|html?|json|pdf|png|jpe?g|webp|svg|gif|docx?|xlsx?|csv|txt|zip|mp[34]|com|net|org|tr)(?!\p{L})/iu' => ' ',
    );

    foreach ($steps as $pattern => $with) {
        $text = (string) preg_replace($pattern, $with, $text);
    }

    // A tag with the record's name before it ("Blue Mug <#product:3>"), and a
    // title of capitals joined by small words ("Tea for the Office"). An
    // order that opens the run ("Show Blue Mug <#product:3>") stays.
    $names = array(
        '/(?:' . $name . '(?:\s+(?:' . $joint . '\s+)*|\s*(?=<)))*<[@#][a-z_]+:[0-9]+>/u',
        '/' . $name . '(?:(?:\s+' . $joint . '){1,2}\s+' . $name . ')+/u',
    );

    return trim((string) preg_replace_callback($names, function ($match) {
        $first = (string) preg_replace('/\s.*$/su', '', $match[0]);

        return (preg_match('/^(the|new|last|next|good|our|my|yeni|bir|bu)$/iu', $first) || ($first === $match[0]) || (ws_request_language_piece($first) === '')) ? ' ' : $first . ' ';
    }, $text));
}

/**
 * Turkish or English when the words tell, '' in doubt. What is quoted does
 * not count, and a request whose lines are in two languages (an order over
 * a pasted text) is in doubt. Pure.
 *
 * @param string $text ws_request_language_words()
 * @return string
 */
function ws_request_language_sure($text)
{
    $text = (string) preg_replace(array('/^\s*>.*$/mu', '/"[^"]*"|“[^”]*”|«[^»]*»|„[^“”]*[“”]/u', "/(?<![\\p{L}\\p{N}])['‘][^'’\\n]{2,}['’](?!\\p{L})/u"), ' ', (string) $text);
    $found = '';

    foreach (preg_split('/\R+|:\s+/u', $text) ?: array() as $index => $piece) {
        $words = preg_match_all('/\p{L}+/u', $piece);

        if (!$words) {
            continue;
        }

        $language = ws_request_language_piece($piece);

        if ($language === '') {
            // The order itself is not known: what follows it may be pasted.
            if (($found === '') && ($words > 1)) {
                return '';
            }

            continue;
        }

        if (($found !== '') && ($found !== $language)) {
            return '';
        }

        $found = $language;
    }

    return $found;
}

/**
 * One line's language: the common words of each are counted, and one has to
 * have twice the other's. Pure.
 *
 * @param string $piece
 * @return string Turkish | English | ''
 */
function ws_request_language_piece($piece)
{
    static $english = null;
    static $turkish = null;
    static $other = null;

    if ($english === null) {
        // Words of the other language's spelling are left out: "on", "at",
        // "in", "her", "once" and "son" are words of both.
        $english = array_flip(explode(' ', 'the is are was were am be been what which who whose how why when where do does did can could would should will may please show list make create add change delete remove update write give tell find get explain summarize summarise translate prepare draw send open close check look need want i me my we us our you your it its he she they them their this that these those and or but of for with from to by about into have had many much all any every some not there here if then than hello hi hey thanks thank yes today yesterday tomorrow now last next new good morning latest between only also price prices order orders product products customer customers sales page task'));
        $turkish = array_flip(explode(' ', 've bir bu su sunu bunu sunun bunun ne nedir neler neden nasil hangi hangisi hangileri kac kim kimin nerede nereye neyi niye icin ile mi mu misin musun miyim midir mudur var yok olan olarak olsun gibi daha cok tum butun hepsi ama fakat veya bana bize benim bizim senin sana yap yapar yaz yazar goster listele ekle cikar sil degistir guncelle hazirla olustur ver soyle bul kapat gonder ozetle cevir acikla anlat bak kontrol lutfen merhaba selam gunaydin tesekkur tesekkurler sagol evet hayir tamam urun urunun urunu siparis siparisler fiyat fiyati fiyatini stok musteri gorev sayfa bugun dun yarin hafta ay simdi sonra kadar sadece yeni ayni baska toplam kisa iyi peki devam et ciz degil'));
        // Enough of others to leave their requests to the model.
        $other = array_flip(explode(' ', 'der die das und für mit ist nicht ein eine einen wie sind wir ich sie bitte zeige le la les des est une pour avec dans combien quel quelle je vous el los las una que por para cuántos cuál il gli che sono per di del della quanti het een van niet voor hoeveel os uma não com quantos'));
    }

    $score = array('Turkish' => 0, 'English' => 0, '' => 0);
    $count = 0;

    // PinegrapCMS'in, Ali'nin; Ali's, don't.
    $piece = (string) preg_replace_callback("/(\\p{L}+)['’](\\p{L}+)/u", function ($match) use (&$score, &$count) {
        $end = ws_request_language_fold($match[2]);

        if (in_array($end, array('s', 't', 're', 'll', 've', 'm', 'd'), true)) {
            $score['English']++;
            $count++;
        } elseif (preg_match('/^(n?[iu]n|[ny]?[iuea]|[dt][ea]n?|n[dt][ea]n?|[ny]?l[ea]|s[iu]|l[ea]r\p{L}*|[dt]?[ae]ki|si?z?|y[iu])$/u', $end)) {
            $score['Turkish']++;
            $count++;
        }

        return ' ';
    }, $piece);

    preg_match_all('/\p{L}+/u', $piece, $words);

    foreach ($words[0] as $word) {
        $count++;
        $lower = mb_strtolower(str_replace(array('İ', 'I'), 'i', $word));
        $folded = ws_request_language_fold($word);

        if (isset($english[$lower])) {
            $score['English']++;
        } elseif (isset($other[$lower])) {
            $score['']++;
        } elseif (isset($turkish[$folded])
            // Letters only Turkish has, in a word that is no name.
            || (preg_match('/[ğış]/u', $word) && preg_match('/^\p{Ll}/u', $word))
            || ((strlen($folded) > 5) && preg_match('/([iu]yor(um|sun|uz|sunuz|lar)?|[ae]c[ae][kg]\p{L}{0,4}|l[ae]r(i|in|ini|inin|ina|ine|a|e|da|de|dan|den|imiz|imizi|imizin)|l[ae]nd[iu]|[ae]bilir(m[iu]|misin)?|m[iu]sin|m[iu]s(un)?uz|[dt][iu]g[iu]\p{L}{0,3}|[ns][iu]n[iu]n?|s[iu]n[dt][ae]n?|[iu]n[iu]n|[aeiu]s[iu]|m[ae]l[iu])$/u', $folded))
        ) {
            $score['Turkish']++;
        }
    }

    $best = ($score['Turkish'] > $score['English']) ? 'Turkish' : 'English';
    $rest = max($score[''], $score[($best === 'Turkish') ? 'English' : 'Turkish']);

    return (($score[$best] > 0) && ($score[$best] >= 2 * $rest) && ($score[$best] * 10 >= $count)) ? $best : '';
}

/**
 * A word in small plain letters, as many write Turkish: "Nasıl" and "nasil"
 * are one word. Pure.
 *
 * @param string $word
 * @return string
 */
function ws_request_language_fold($word)
{
    return mb_strtolower(strtr((string) $word, array(
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ç' => 'c', 'ç' => 'c',
        'Ö' => 'o', 'ö' => 'o', 'Ü' => 'u', 'ü' => 'u', 'Â' => 'a', 'â' => 'a', 'Î' => 'i', 'î' => 'i',
    )));
}
