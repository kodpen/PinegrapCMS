<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content part of an e-mail campaign (New campaign, Edit Campaign): the
 * subject, then the body as a design (a page drawn as an e-mail), HTML
 * pasted from another tool, or plain text, with a wide and a phone preview
 * of what will be sent. Drawn as the Communication area's drawing has it:
 * the subject and the mail on the left, how the body is made on the right.
 *
 * The body kind is chosen with radio buttons that come before the card's
 * grid, so CSS alone shows the chosen kind's parts and raises its segment;
 * the phone preview is a checkbox the same way. Nothing needs a script but
 * the design's frame, which follows the chosen page.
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
 * The body kinds in the segmented control's order, with their labels.
 *
 * @return array kind => English label
 */
function pg_campaign_content_kinds()
{
    return array(
        'design' => 'Design',
        'html'   => 'Paste HTML',
        'text'   => 'Plain text',
    );
}

/**
 * A stored campaign's body kind: plain text, a body drawn from a page, or
 * HTML stored without a page (pasted).
 *
 * @param string     $format  plain_text or html
 * @param int|string $page_id
 * @return string design, html or text
 */
function pg_campaign_content_kind($format, $page_id)
{
    if ((string) $format !== 'html') {
        return 'text';
    }

    return ((int) $page_id > 0) ? 'design' : 'html';
}

/**
 * The kind a form posted, or null when it is not one of the kinds.
 *
 * @param array $post
 * @return string|null
 */
function pg_campaign_content_posted_kind($post)
{
    $kind = (isset($post['body_kind']) && is_string($post['body_kind'])) ? $post['body_kind'] : '';

    return array_key_exists($kind, pg_campaign_content_kinds()) ? $kind : null;
}

/**
 * The format column's value for a kind.
 *
 * @param string $kind
 * @return string html or plain_text
 */
function pg_campaign_content_format($kind)
{
    return ($kind === 'text') ? 'plain_text' : 'html';
}

/**
 * A stored HTML body without the fixed campaign footer
 * (div.software_email_footer, which holds no other div), so a pasted body
 * edited again gets it once.
 *
 * @param string $html
 * @return string
 */
function pg_campaign_content_without_footer($html)
{
    return (string) preg_replace('#<div class="software_email_footer"[^>]*>.*?</div>#is', '', (string) $html);
}

/**
 * Whether the design was changed after the body was taken from it.
 *
 * @param int $page_timestamp   the page's last change
 * @param int $stored_timestamp when the body was taken (pg_campaign_content_taken_at())
 * @return bool
 */
function pg_campaign_content_design_changed($page_timestamp, $stored_timestamp)
{
    return ((int) $page_timestamp > 0) && ((int) $page_timestamp > (int) $stored_timestamp);
}

/**
 * The mark that keeps, at the end of a stored body, when it was drawn from
 * its design.
 *
 * @param int $time
 * @return string an HTML comment
 */
function pg_campaign_content_taken_mark($time)
{
    return '<!--pg-design-taken:' . (int) $time . '-->';
}

/**
 * When a stored body was drawn from its design: its mark, or for one stored
 * without a mark the campaign's last save. The last save alone hid that the
 * design is newer once anything else on the campaign was saved. Pure.
 *
 * @param string $body
 * @param int    $last_saved
 * @return int
 */
function pg_campaign_content_taken_at($body, $last_saved)
{
    return preg_match('/<!--pg-design-taken:(\d+)-->/', (string) $body, $match) ? (int) $match[1] : (int) $last_saved;
}

/**
 * The preview: a frame of the mail, on the phone preview 375 px wide.
 *
 * @param string $src   the frame's address ('' for none yet)
 * @param string $empty what shows while there is nothing to preview
 * @return string
 */
function pg_campaign_content_preview($src, $empty)
{
    return '<div class="pg-campaign-preview">'
        . '<iframe class="pg-campaign-frame" id="body_preview_iframe" title="' . h(lang('Body Preview')) . '" data-base="' . h(defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . '" src="' . h(($src !== '') ? $src : 'about:blank') . '"' . (($src === '') ? ' hidden' : '') . '></iframe>'
        . '<p class="pg-campaign-preview-empty pg-text-2"' . (($src !== '') ? ' hidden' : '') . '>' . h($empty) . '</p>'
        . '</div>';
}

/**
 * The content card.
 *
 * Options:
 *   mode        add (the kind is chosen), edit (the kind is the stored
 *               one) or read (a completed campaign: nothing is a field)
 *   kind        design, html or text
 *   subject     the subject
 *   page_field  the page picker field of the design (add; kind page_view,
 *               posted as page_id)
 *   page_name   the design's page name (edit, read)
 *   edit_url    where the design is edited ('' when the user may not)
 *   html        the pasted HTML (html kind)
 *   text        the plain text (text kind)
 *   preview     the preview frame's address ('' for none yet)
 *   changed     the design changed after the body was stored (edit)
 *   fields_help the fields that work in the text (add, edit;
 *               pg_campaign_fields_help())
 *   test        "Send a test to me" (edit): own (the user's address),
 *               samples (sample photos left in the stored body,
 *               pg_campaign_test_sample_photos()), addresses (the field's
 *               text, as typed before a refused save); null for none
 *
 * @param array $o
 * @return string
 */
function pg_campaign_content_card($o)
{
    $o += array('mode' => 'add', 'kind' => 'design', 'subject' => '', 'page_field' => '', 'page_name' => '', 'edit_url' => '', 'html' => '', 'text' => '', 'preview' => '', 'changed' => false, 'new_design' => false, 'fields_help' => '', 'test' => null);
    $mode = $o['mode'];
    $kinds = pg_campaign_content_kinds();
    $kind = array_key_exists($o['kind'], $kinds) ? $o['kind'] : 'design';
    $read = ($mode === 'read');

    // The kinds offered: all three on add, the stored one after.
    $offered = ($mode === 'add') ? array_keys($kinds) : array($kind);

    $radios = '';
    $segments = '';

    foreach ($offered as $key) {
        $radios .= '<input type="radio" class="pg-campaign-kind" name="body_kind" value="' . $key . '" id="body_kind_' . $key . '"' . (($key === $kind) ? ' checked' : '') . '>';
        $segments .= '<label class="pg-seg-item" for="body_kind_' . $key . '">' . h(lang($kinds[$key])) . '</label>';
    }

    $subject = $read
        ? '<p class="pg-text-2 mb-0">' . h($o['subject']) . '</p>'
        : '<input class="pg-input" type="text" name="subject" id="subject" maxlength="255" required value="' . h($o['subject']) . '" placeholder="' . h(lang('Subject')) . '">';

    // Left: the subject, then the mail as it will look (design), or the
    // field the body is written in (pasted HTML, plain text).
    $main = '<div class="pg-campaign-field">'
        . ($read ? '<div class="pg-field-label">' . h(lang('Subject')) . '</div>' : '<label class="pg-field-label" for="subject">' . h(lang('Subject')) . '</label>')
        . $subject . '</div>';

    if (in_array('design', $offered, true)) {
        $main .= '<div class="pg-campaign-part is-design"><div class="pg-field-label">' . h(lang('E-mail')) . '</div>'
            . pg_campaign_content_preview(($kind === 'design') ? $o['preview'] : '', lang('Choose the page the e-mail is drawn from.')) . '</div>';
    }

    if (in_array('html', $offered, true)) {
        $main .= '<div class="pg-campaign-part is-html">'
            . '<label class="pg-field-label" for="html_body">' . h(lang('HTML')) . '</label>'
            . '<textarea class="pg-input pg-campaign-code" name="html_body" id="html_body" spellcheck="false"' . ($read ? ' readonly' : '') . ' placeholder="' . h(lang('Paste the e-mail\'s HTML here')) . '">' . h($o['html']) . '</textarea>'
            . ((($mode !== 'add') && ($o['preview'] !== '')) ? '<div class="pg-field-label mt-4">' . h(lang('E-mail')) . '</div>' . pg_campaign_content_preview($o['preview'], '') : '')
            . '</div>';
    }

    if (in_array('text', $offered, true)) {
        $main .= '<div class="pg-campaign-part is-text">'
            . '<label class="pg-field-label" for="email_body">' . h(lang('Body')) . '</label>'
            . '<textarea class="pg-input pg-campaign-text" name="body" id="email_body"' . ($read ? ' readonly' : '') . ' placeholder="' . h(lang('Type E-mail body here')) . '...">' . h($o['text']) . '</textarea>'
            . '</div>';
    }

    // Right: how the body is made.
    // Once stored, the kind is a value headed "Format": headed "Body", a
    // plain-text campaign read "Body" twice, over the kind and its text area.
    $side = '<div class="pg-field-label">' . h(($mode === 'add') ? lang('Body') : lang('Format')) . '</div>'
        . (($mode === 'add') ? '<div class="pg-seg pg-campaign-kinds" role="radiogroup" aria-label="' . h(lang('Body')) . '">' . $segments . '</div>' : '<p class="pg-text-2 mb-3">' . h(lang($kinds[$kind])) . '</p>');

    if (in_array('design', $offered, true)) {
        $side .= '<div class="pg-campaign-part is-design">';

        if ($mode === 'add') {
            $side .= '<label class="pg-field-label" for="page_id">' . h(lang('Page')) . '</label>' . $o['page_field'];

            // A new e-mail design opens in the visual editor beside this
            // screen; once saved it is picked here like any page.
            if ($o['new_design']) {
                $side .= '<a class="pg-button pg-button-quiet pg-button-sm pg-campaign-new-design" target="_blank" rel="noopener" href="add_system_style.php?start=email"><i class="bi bi-envelope-plus" aria-hidden="true"></i>' . h(lang('New e-mail design')) . '</a>';
            }
        } else {
            $side .= '<p class="pg-text-2 mb-0"><span class="pg-text-meta">' . h(lang('Page')) . '</span><br>' . h($o['page_name']) . '</p>';
        }

        $side .= '<a class="pg-button pg-button-fill pg-campaign-edit" id="body_design_edit" target="_blank" rel="noopener" href="' . h(($o['edit_url'] !== '') ? $o['edit_url'] : '#') . '"' . (($o['edit_url'] === '') ? ' hidden' : '') . '><i class="bi bi-brush" aria-hidden="true"></i>' . h(lang('Edit the design')) . '</a>';

        if ($o['changed'] && ($mode === 'edit')) {
            $side .= '<div class="pg-campaign-changed" role="status"><span class="pg-text-2">' . h(lang('The design was changed after this e-mail was stored. The stored e-mail is what will be sent.')) . '</span>'
                . '<button type="submit" class="pg-button pg-button-quiet pg-button-sm" name="take_design" value="1"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Take the design again')) . '</button></div>';
        }

        $side .= '</div>';
    }

    if (in_array('html', $offered, true)) {
        $side .= '<p class="pg-campaign-part is-html pg-campaign-hint">' . h(lang('Cleaned when saved: scripts, forms, frames and outside style sheets are taken out; inline styles, phone rules and https pictures stay.')) . '</p>';
    }

    if (in_array('text', $offered, true)) {
        $side .= '<p class="pg-campaign-part is-text pg-campaign-hint">' . h(lang('Sent as plain text, without pictures or links that are not written out.')) . '</p>';
    }

    // The phone preview: the frame narrows to a phone's width. On create
    // only a design has a frame; after it every stored HTML body has one.
    $phone = '<label class="pg-button pg-button-quiet pg-campaign-phone" for="body_preview_phone"><i class="bi bi-phone" aria-hidden="true"></i>' . h(lang('Preview on a phone')) . '</label>';

    if ($mode === 'add') {
        // Nothing to look at on a phone until a page is chosen: the button
        // waits, as the frame does (pg_campaign_content_script()).
        if ($o['preview'] === '') {
            $phone = str_replace('class="pg-button pg-button-quiet pg-campaign-phone"', 'class="pg-button pg-button-quiet pg-campaign-phone disabled" aria-disabled="true"', $phone);
        }
        $side .= '<div class="pg-campaign-part is-design">' . $phone . '</div>';
    } elseif ($o['preview'] !== '') {
        $side .= $phone;
    }

    if (in_array('design', $offered, true)) {
        $side .= '<p class="pg-campaign-part is-design pg-campaign-hint">' . h(lang('The page is drawn as an e-mail when the campaign is saved; what is saved is what will be sent.')) . '</p>';
    }

    if (!$read && ($o['fields_help'] !== '')) {
        $side .= '<p class="pg-campaign-hint text-break">' . h($o['fields_help']) . '</p>';
    }

    // A ready design's sample photos would go out as they are: said with
    // the design, where "Edit the design" is the way to change them.
    if (($mode === 'edit') && is_array($o['test']) && (int) ($o['test']['samples'] ?? 0) > 0) {
        $side .= '<div class="pg-campaign-samples" role="status"><i class="bi bi-image" aria-hidden="true"></i><span class="pg-text-2">'
            . h(lang(array('string' => 'The e-mail still holds {var:1} sample photo(s) of a ready design: put your own pictures in the design before it is sent.', 'vars' => array((int) $o['test']['samples']))))
            . '</span></div>';
    }

    // "Send a test to me": the stored e-mail to the user and up to five more
    // addresses, after the campaign is saved (pg_campaign_test_send()).
    if (($mode === 'edit') && is_array($o['test'])) {
        $own = (string) ($o['test']['own'] ?? '');
        $side .= '<div class="pg-campaign-test">'
            . '<label class="pg-field-label" for="test_addresses">' . h(lang('Test e-mail')) . '</label>'
            . '<input class="pg-input" type="text" name="test_addresses" id="test_addresses" value="' . h((string) ($o['test']['addresses'] ?? '')) . '" autocomplete="off" placeholder="' . h(lang('Up to five more addresses, separated by commas')) . '">'
            . '<p class="pg-campaign-hint">' . h(($own !== '')
                ? lang(array('string' => 'Goes to you ({var:1}) and the addresses above; the campaign is saved first. A test is never counted in the campaign.', 'vars' => array($own)))
                : lang('Goes to the addresses above; the campaign is saved first. A test is never counted in the campaign.')) . '</p>'
            . '<button type="submit" class="pg-button pg-button-quiet" name="send_test" value="1"><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send a test')) . '</button>'
            . '</div>'
            // Return in "Test e-mail" sends the test; elsewhere in the form it
            // saves (the edit form's hidden first submit button).
            . '<script>(function () {'
            . 'var field = document.getElementById("test_addresses");'
            . 'if (!field) { return; }'
            . 'field.addEventListener("keydown", function (event) {'
            . 'if ((event.key !== "Enter") || event.isComposing || !field.form) { return; }'
            . 'var button = field.form.querySelector("button[name=\\"send_test\\"]");'
            . 'if (button) { event.preventDefault(); button.click(); }'
            . '});'
            . '})();</script>';
    }

    return '<div class="col-12"><section class="pg-card pg-campaign-content mb-7" data-kind="' . h($kind) . '">'
        . '<h2 class="pg-title-section">' . h(lang('Content')) . '</h2>'
        . $radios
        . '<input type="checkbox" class="pg-campaign-phone-switch" id="body_preview_phone"' . ((($mode === 'add') && ($o['preview'] === '')) ? ' disabled' : '') . '>'
        . '<div class="pg-campaign-grid"><div class="pg-campaign-main">' . $main . '</div><div class="pg-campaign-side">' . $side . '</div></div>'
        . '</section></div>';
}

/**
 * The script of the add screen's design part: the frame and "Edit the
 * design" follow the page picked in the picker field. The field's hidden
 * input (data-pg-campaign-page) holds the page id and fires change; its
 * text input (id page_id) shows the page's name, which the frame's address
 * is made of, as the campaign profile's preview does. edit_page.php sends a
 * designer page on to the visual editor and refuses a page the user may not
 * edit.
 *
 * @return string
 */
function pg_campaign_content_script()
{
    return '<script>
    (function () {
        // The kind radios come before the grid in the source (CSS shows the
        // chosen kind\'s parts from them), so the keyboard is led in the
        // order the card reads: Subject, the body kind, then the chosen
        // kind\'s first field; Shift+Tab walks it back.
        var firstField = {design: "page_id", html: "html_body", text: "email_body"};

        document.addEventListener("keydown", function (event) {
            if ((event.key !== "Tab") || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }

            var from = event.target;
            var card = (from && from.closest) ? from.closest(".pg-campaign-content") : null;
            var kind = card ? card.querySelector(".pg-campaign-kind:checked") : null;

            if (!kind || (card.querySelectorAll(".pg-campaign-kind").length < 2)) {
                return;
            }

            var subject = document.getElementById("subject");
            var body = document.getElementById(firstField[kind.value] || "");
            var to = null;

            if ((from === subject) && !event.shiftKey) {
                to = kind;
            } else if (from.classList.contains("pg-campaign-kind")) {
                to = event.shiftKey ? subject : body;
            } else if ((from === body) && event.shiftKey) {
                to = kind;
            }

            if (to) {
                event.preventDefault();
                to.focus();
            }
        });

        document.addEventListener("change", function (event) {
            var input = event.target;

            if (!input || !input.matches || !input.matches("input[data-pg-campaign-page]")) {
                return;
            }

            var frame = document.getElementById("body_preview_iframe");
            var name = document.getElementById("page_id");
            var edit = document.getElementById("body_design_edit");
            var picked = (input.value !== "") && name && (name.value !== "");
            var empty = frame ? frame.parentNode.querySelector(".pg-campaign-preview-empty") : null;

            if (frame) {
                frame.src = picked ? frame.getAttribute("data-base") + encodeURIComponent(name.value) + "?edit=no&email=true" : "about:blank";
                frame.hidden = !picked;
            }

            if (empty) {
                empty.hidden = picked;
            }

            if (edit) {
                edit.href = picked ? "edit_page.php?id=" + encodeURIComponent(input.value) : "#";
                edit.hidden = !picked;
            }

            var phone = document.querySelector(".pg-campaign-part.is-design .pg-campaign-phone");
            var phoneSwitch = document.getElementById("body_preview_phone");

            if (phone) {
                phone.classList.toggle("disabled", !picked);
                phone.setAttribute("aria-disabled", picked ? "false" : "true");
            }

            if (phoneSwitch) {
                phoneSwitch.disabled = !picked;
                if (!picked) {
                    phoneSwitch.checked = false;
                }
            }
        });
    })();
    </script>';
}
