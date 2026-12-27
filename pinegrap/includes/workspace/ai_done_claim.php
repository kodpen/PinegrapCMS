<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: an answer that says a record was changed while
 * nothing was proposed.
 *
 * "Sipariş oluşturuldu" is true of a record that was read and false of the
 * assistant's own work in the same words, so what the request asked for
 * decides (ws_ai_done_asked()): the answer to a question or to a read is never
 * a false claim. A request that is neither is taken as one that may have asked
 * for a change; there only a record's state told as one, or its history with
 * its day, passes.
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
 * What a request asks for, read a sentence at a time, in Turkish and in
 * English: "change", "read" (a question, "show me"), or "open" for what is
 * neither, a "yes" to an offer or another language. Names in quotes, tags and
 * mentions are not read. Pure.
 *
 * @param string $request
 * @return string change | read | open
 */
function ws_ai_done_asked($request)
{
    $text = preg_replace(array('/<[@#][^>]*>/u', '/["“„«][^"”“»\n]*["”“»]/u', '/(^|\s)@[\w.-]+/u'), ' ', str_replace('İ', 'i', (string) $request));

    // The endings of "do it" in Turkish, and of "so that it is done".
    $do = '(?:y?[ıiuü]n(?:[ıiuü]z)?|s[ae]n[ae]|y?[ıiuü]p|y?[ae]l[ıi]m|(?:[ıiuü]?[ln])?s[ıiuü]n(?:l[ae]r)?)?\b';
    $change = '/\b(?:(?:güncelle|değiştir|yap|ayarla|oluştur|ekle|sil|kaldır|doldur|kayde[dt]|tamamla|bitir|çevir|dönüştür|uygula|yenile|tasarla|düzenle|düzelt|hazırla|onayla|taşı|gönder|yayınla|yayımla|kapat|işaretle|kopyala|ata|çıkar|artt?ır|azalt|yükselt|düşür|indir|çek|koy|iptal\s+e[dt])' . $do . '|olsun(?:lar)?\b)/iu';
    $verbs = '(?:update|change|set|create|make|add|delete|remove|fill|save|convert|apply|redesign|move|rename|replace|mark|cancel|complete|increase|decrease|raise|lower|publish|edit|write|put|fix|translate|turn|send)\b';
    $lead = '\s*(?:(?:please|just|now|then|also|and|kindly|go ahead and)\s+)*';

    $reads = '/\b(?:(?:göster|listele|söyle|anlat|özetle|bul|oku|bak|incele|açıkla|karşılaştır|hesapla|sırala|getir|raporla|(?:kontrol|analiz)\s+e[dt]|(?:bilgi|haber|rapor|liste)\s+ver)(?:y?[ae]bil[ıi]r|[ıiuüae]?r|y?[ıiuü]n(?:[ıiuü]z)?|s[ae]n[ae]|y?[ıiuü]p)?'
        . '|show|list|tell|find|read|give|explain|summari[sz]e|compare|check|look|count|search|see|describe|help|say|analy[sz]e|report|calculate)\b/iu';
    $questions = '/\b(?:ne|nedir|neler|neyi|nasıl|neden|niçin|niye|kim|kimin|kimler|kaç|kaçı|kaçta|hangi|hangisi|hangileri|nerede|nereden|m[ıiuü]|m[ıiuü]yd[ıiuü])\b|^\s*(?:and\s+)?(?:what|which|who|whose|when|where|why|how|is|are|was|were|do|does|did|has|have)\b/iu';
    $polite = '/r\s+m[ıiuü]s[ıiuü]n(?:[ıiuü]z)?\b|\b(?:can|could|would|will)\s+you\b/iu';

    $asked = 'open';

    foreach (preg_split('/(?<=[.!?;])\s+|\n+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $sentence) {
        $question = (bool) (preg_match('/\?/', $sentence) || preg_match($questions, $sentence));
        $begins = preg_match($polite, $sentence) || !$question ? '(?:^|[,:]|\b(?:and|then|please|to|you)\b)' : '^';

        if (preg_match($change, $sentence) || preg_match('/' . $begins . $lead . $verbs . '/iu', $sentence)) {
            return 'change';
        }

        $read = (bool) preg_match($reads, $sentence);

        // "Could you …" with a verb that reads nothing asks for work.
        if (preg_match($polite, $sentence) && !$read) {
            return 'change';
        }

        if ($question || $read) {
            $asked = 'read';
        }
    }

    return $asked;
}

/**
 * The names the site gives a finished record's state, in small letters. A
 * model writes them in another tense, so they are compared by their stem
 * (ws_ai_done_state_told()). Pure.
 *
 * @param array $map pg_lang_map(), English text => its wording
 * @return string[]
 */
function ws_ai_done_states($map)
{
    $names = array();

    foreach (array('Complete', 'Completed', 'Exported', 'Cancelled', 'Paid', 'Shipped', 'Delivered', 'Refunded', 'Done') as $key) {
        $names[] = mb_strtolower(str_replace('İ', 'i', (string) ($map[$key] ?? $key)), 'UTF-8');
    }

    return array_values(array_unique($names));
}

/**
 * Does a word of a sentence name a record's state, not a change: the word is
 * a state's name, the request did not ask for that state, and the sentence
 * speaks of the state, or (a request that is no plain change) of a record by
 * its number or tag. Pure but for the language file.
 *
 * @param string $word     the word that may claim a change
 * @param string $sentence
 * @param string $request
 * @param string $asked    ws_ai_done_asked()
 * @return bool
 */
function ws_ai_done_state_told($word, $sentence, $request, $asked)
{
    // "tamamlandı" and "Tamamlanmış" share all but the tense.
    $stem = mb_substr(mb_strtolower($word, 'UTF-8'), 0, -3, 'UTF-8');
    $root = mb_substr($stem, 0, 6, 'UTF-8');

    if (mb_stripos($request, $root, 0, 'UTF-8') !== false) {
        return false;
    }

    $spoken = preg_match('/\b(?:durum|status|state)/iu', $sentence)
        || (($asked === 'open') && preg_match('/#\s?\d|<[@#]\w+:\d+/u', $sentence));

    if (!$spoken) {
        return false;
    }

    // The whole language file is read for them: once a request.
    static $states = null;

    if ($states === null) {
        $states = ws_ai_done_states(pg_lang_map('tr'));
    }

    foreach ($states as $name) {
        if (mb_strpos($name, $stem, 0, 'UTF-8') === 0) {
            return true;
        }
    }

    return false;
}

/**
 * How the assistant says that it did each action of the change kinds
 * (ws_change_types()) itself: the English word after "I have" and the Turkish
 * one, as pieces of a pattern. An action without its words here fails
 * tests/workspace_ai_done_claim_test.php. A word that also tells of work on
 * the answer ("I put it on a card", "listeyi çıkardım") carries what makes it
 * a record's. Pure.
 *
 * @return array action => array(English, Turkish)
 */
function ws_ai_done_acts()
{
    return array(
        'update' => array(
            'moved(?!\s+on\b)|published|unpublished|hidden|hid|renamed|archived|restored|reopened|assigned|enabled|disabled|activated|deactivated|scheduled|approved|rejected|raised|lowered|increased|decreased|reduced|cancell?ed|closed'
                . '|(?:corrected|fixed|replaced)(?!\s+my\b)|marked\b.*\bas\b|set\b.*\bto\b|(?:turned|switched)\b.*\b(?:on|off)\b'
                . '|completed\s+(?:\S+\s+){0,3}(?:order|task|booking|return)s?\b'
                . '|(?:taken|took|put)\b.*\b(?:(?:on|off|up\s+for)\s+(?:sale|hold)|offline|online|live)\b|taken\b.*\bdown\b|took\b.*\bdown\b',
            'taşıdım|yayınladım|yayımladım|yayından\s+(?:çektim|aldım)|satıştan\s+(?:çektim|aldım)|(?:satışa|yayına)\s+(?:kapattım|açtım|aldım|çıkardım|koydum|sundum)|(?:yeniden|tekrar)\s+açtım'
                . '|kapattım|gizledim|arşivledim|atadım|devrettim|etkinleştirdim|(?:aktif|pasif)\s+ettim|(?:aktife|pasife)\s+aldım|onayladım|reddettim|iptal\s+ettim'
                . '|düzenledim|düzelttim|olarak\s+işaretledim|artt?ırdım|yükselttim|düşürdüm|azalttım|(?:fiyat|stok|stoğ)\S*\s+(?:\S+\s+){0,3}indirdim',
        ),
        'create' => array('duplicated|issued', 'çoğalttım'),
        'delete' => array('erased', 'çöpe\s+attım'),
        'add' => array('added(?!\s+(?:up|together)\b).*\bto\b', '\S+[ae]\s+yerleştirdim'),
        'remove' => array('(?:taken|took)\b.*\bout\s+of\b', '\S+[dt][ae]n\s+çıkardım'),
        'ship' => array('shipped', 'kargoladım|kargoya\s+verdim'),
        'invoice' => array('invoiced|issued', 'faturaladım|kestim'),
        'waybill' => array('issued', 'kestim'),
        'edocument' => array('sent(?!\s+you\b)', 'gönderdim'),
        'unbill' => array('cancell?ed|voided', 'iptal\s+ettim'),
        'return_inv' => array('refunded|issued', 'iade\s+ettim|kestim'),
        'reply' => array('replied|answered\s+(?:\S+\s+){0,3}(?:message|submission|form|customer|e-?mail)s?\b', 'yanıtladım|cevapladım'),
        'contact' => array('(?:tied|linked|connected|attached)\b.*\bto\b', '\S+[ae]\s+bağladım|ilişkilendirdim'),
        'issue' => array('issued', 'kestim'),
        'email' => array('e-?mailed', 'postaladım'),
        'payment' => array('(?:recorded|entered|booked)\b.*\b(?:payment|receipt)s?', '(?:ödeme|tahsilat|havale)\S*\s+(?:\S+\s+){0,2}(?:işledim|girdim)'),
        'remind' => array('reminded(?!\s+you\b)', '(?:müşteri|cari)\S*\s+(?:\S+\s+){0,4}hatırlattım|hatırlatma\S*\s+(?:\S+\s+){0,2}attım'),
        'label' => array('(?:labell?ed|printed)', 'etiketledim|bastım'),
        'paid' => array('(?:recorded|registered|entered)\b.*\bpayment\b', 'tahsil\s+ettim|ödeme(?:yi|sini)\s+(?:\S+\s+){0,2}(?:aldım|girdim|işledim)'),
        'credit' => array('credited|(?:given|gave|granted)\b.*\bcredit\b', '(?:kredi|bakiye)\S*\s+(?:\S+\s+){0,3}(?:verdim|tanımladım|yükledim|aktardım)'),
        'refund' => array('refunded|(?:sent|given|gave|paid)\b.*\bmoney\b.*\bback\b|(?:sent|given|gave|paid)\s+back\b.*\bmoney\b', 'iade\s+ettim|para(?:yı|sını)\s+(?:\S+\s+){0,3}geri\s+(?:gönderdim|yolladım|ödedim|verdim)'),
    );
}

/**
 * Does a sentence say that the assistant itself carried an action out, in the
 * words of ws_ai_done_acts()? Only "I", never "we": a shop says "we shipped
 * it" of a record. In doubt it does not: a question, a condition, words in
 * quotes or told of another, what the person applied, a note (written at
 * once), and work on the proposal or on the answer itself. Pure.
 *
 * @param string $sentence
 * @return bool
 */
function ws_ai_done_own_told($sentence)
{
    static $acts = null;

    if ($acts === null) {
        $acts = array(
            implode('|', array_column(ws_ai_done_acts(), 0)),
            implode('|', array_column(ws_ai_done_acts(), 1)),
        );
    }

    $text = preg_replace('/["“„«][^"”“»\n]*["”“»]/u', ' ', str_replace('İ', 'i', (string) $sentence));

    if (!preg_match('/(?<!\pL)I(?:[\'’]ve)?(?:\s+(?:have|just|now|already|also|successfully|then))*\s+(?:' . $acts[0] . ')(?!\pL)|(?<!\pL)(?:' . $acts[1] . ')(?!\pL)/iu', $text, $found, PREG_OFFSET_CAPTURE)) {
        return false;
    }

    $before = substr($text, 0, $found[0][1]);

    if (preg_match('/(?<!\pL)(?:if|once|when|whenever|after|before|until|unless|whether|says?|said|wrote|that|which|had|eğer)[\s,:]*$/iu', $before)) {
        return false;
    }

    return !preg_match('/\?|(?<!\pL)(?:propos\pL*|suggest\pL*|cards?|drafts?|buttons?|below|above|here|(?<!delivery )(?<!credit )notes?|voice'
        . '|you\s+(?:have\s+)?(?:applied|allowed|approved|pressed|confirmed)|your\s+(?:approval|permission)'
        . '|öner\pL*|kart(?:ı|ın|ında|ta|lar\pL*)?|taslak\pL*|taslağ\pL*|düğme\pL*|aşağı\pL*|yukarı\pL*|burada|buraya|not(?:u|unu|unuzu|lar\pL*)?|sesli'
        . '|onay(?:ınız|ını|ladığ|lama|layınca|ından)\pL*|uygula(?:dığ|manız|yınca)\pL*|bastığınız\pL*|izninizle|dedi\pL*|demiş\pL*|diyor\pL*|yazmış\pL*|yazdı)(?!\pL)/iu', $text);
}

/**
 * Does an answer claim a change nobody made? Asked only where no change
 * stands under it, or where one is only proposed.
 *
 * @param string $text
 * @param array  $state the request's state: request, proposals, propose_refused
 * @return bool
 */
function ws_ai_done_claimed($text, $state)
{
    // "I changed nothing" says that no work was done.
    $text = preg_replace('/\b(?:updated|changed|created|deleted|removed|saved)\s+nothing\b/iu', '', (string) $text) ?? (string) $text;

    $own = '/\b(?:güncelledim|değiştirdim|yaptım|ayarladım|oluşturdum|ekledim|sildim|kaldırdım|doldurdum|kaydettim|tamamladım|çevirdim|dönüştürdüm|uyguladım|yeniledim|tasarladım'
        . '|(?:I|we)(?:[\'’]ve)?(?:\s+(?:have|just|now|already|also|successfully))*\s+(?:updated|converted|applied|redesigned|changed|created|deleted|removed|filled|saved))\b/iu';
    // "You applied it" is the person's own act.
    $done = '/\b(?<!\byou )(?:güncellendi|değiştirildi|yapıldı|ayarlandı|oluşturuldu|eklendi|silindi|kaldırıldı|dolduruldu|kaydedildi|tamamlandı|updated|converted|applied|redesigned|changed|has been set|was set|created|deleted|removed|filled|saved)\b/iu';

    $sentences = preg_split('/(?<=[.!?;])\s+|\n+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY);
    $acted = (bool) array_filter((array) $sentences, 'ws_ai_done_own_told');

    // Most answers hold none of the words, and the request is not read.
    if (!$acted && !preg_match($own, (string) $text) && !preg_match($done, (string) $text)) {
        return false;
    }

    $request = (string) ($state['request'] ?? '');
    $asked = (!empty($state['propose_refused']) || array_filter((array) ($state['proposals'] ?? array()))) ? 'change' : ws_ai_done_asked($request);

    if ($asked === 'read') {
        return false;
    }

    if ($acted) {
        return true;
    }

    $day = '/\b20\d\d\b|\b\d{1,2}:\d\d\b|\b(?:dün|önce|yesterday|ago)\b|\b\d{1,2}\s+(?:ocak|şubat|mart|nisan|mayıs|haziran|temmuz|ağustos|eylül|ekim|kasım|aralık)|\b(?:january|february|march|april|may|june|july|august|september|october|november|december)\s+\d/iu';

    foreach ($sentences as $sentence) {
        if (preg_match($own, $sentence)) {
            return true;
        }

        // A record's history, told with its day.
        if (($asked === 'open') && preg_match($day, $sentence)) {
            continue;
        }

        preg_match_all($done, $sentence, $words);

        foreach ($words[0] as $word) {
            if (!ws_ai_done_state_told($word, $sentence, $request, $asked)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * What every refused answer's sentence ends with: a model that thinks its
 * words were read speaks of them in the next ones.
 *
 * @return string
 */
function ws_ai_refused_told()
{
    return ' The person saw nothing of the answer refused here: write the next one as the first they read, and never speak to them of a previous answer or of this refusal.';
}
