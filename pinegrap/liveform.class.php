<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');

class liveform {

    var $form;
    var $index;
    // Set per output_field() call: the field's look comes from its wrapper.
    var $error_style_off = false;

    // Fields whose value lives only in the request that posted it: the
    // session (a record kept on the server) holds '' for them, and a form
    // drawn later draws them empty. The card security code is never stored.
    // Nor is the form token: a sign-in gives the session a new one, and only
    // the present one may be drawn. The '' left for it still says that the
    // form was sent (field_in_session('token')).
    private static $request_only_fields = array('card_verification_number', 'token');

    // Hidden fields that say which page, record or drawing the form belongs
    // to. Drawn with a value they keep it: the last send may have been of
    // another page, recipient or address. Drawn without one they are filled.
    private static $drawn_fields = array(
        'page_id', 'next_page_id', 'folder_id', 'send_to', 'current_url', 'action',
        'id', 'sig', 'ship_to_id', 'product_id', 'item_id', 'item_type', 'calendar_event_id', 'recurrence_number',
        'opt_in_displayed', 'update_contact_displayed', 'office_use_only',
        'connect_to_contact', 'add_watcher', 'add_watcher_page_id',
        'pg_form_issued', 'pg_form_drawing'
    );

    // Forms kept under one name for every record they edit, with the field
    // that names the record; a page of theirs has the same name in its query.
    // Values typed for one record are not offered on the page of another.
    private static $record_fields = array(
        'shipping_address_and_arrival' => 'ship_to_id', 'shipping_method' => 'ship_to_id',
        'update_address_book' => 'id', 'email_preferences' => 'id',
        'edit_commission' => 'id', 'edit_email_campaign_profile' => 'id', 'edit_gift_card' => 'id',
        'edit_product_attribute' => 'id', 'edit_recurring_commission_profile' => 'id',
        'edit_short_link' => 'id', 'edit_theme_file' => 'id',
        'view_order' => 'id', 'view_order_report' => 'id', 'view_visitor_report' => 'id'
    );

    // The same for forms whose record is known by the address of its page
    // alone: a product, a commented item.
    private static $record_addresses = array(
        'catalog_detail' => 'current_url', 'add_comment' => 'send_to', 'add_question' => 'send_to'
    );

    // This request's values of the request-only fields, by form, index, field.
    private static $request_values = array();

    // Whether the field's value is kept for this request only.
    static function is_request_only($field) {
        return in_array((string) $field, self::$request_only_fields, true);
    }

    // A typed card number as the session keeps it: sealed with the site's key.
    // Without a key it is kept as typed: the seal of an empty key is '', which
    // would lose the number.
    private static function card_number_sealed($value) {
        return (defined('ENCRYPTION_KEY') && ((string) ENCRYPTION_KEY !== '') && extension_loaded('openssl'))
            ? encrypt_credit_card_number($value, ENCRYPTION_KEY)
            : $value;
    }

    // The card number behind card_number_sealed(). A number the session took
    // before the site had a key is not sealed and reads as it is; every sealed form
    // has letters in it.
    private static function card_number_opened($value) {
        if (!is_string($value) || preg_match('/^[0-9 .-]*$/D', $value)) {
            return $value;
        }

        return (defined('ENCRYPTION_KEY') && extension_loaded('openssl'))
            ? decrypt_credit_card_number($value, ENCRYPTION_KEY)
            : $value;
    }

    // Drops the request-only values; the next request starts without them.
    static function forget_request_values() {
        self::$request_values = array();
    }

    // Keeps a request-only value for this request and '' in the session.
    private function keep_request_value($field, $value) {
        // A one-value field: an array (?name[]=x) holds no usable code.
        self::$request_values[$this->form][$this->index][$field] = is_array($value) ? '' : (string) $value;
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] = '';
    }

    // The forms the session held when the request's first liveform was made:
    // name => true, false for none.
    private static $forms_before = null;

    // Modern PHP constructor — PHP 4-style `function liveform()` was the only
    // initializer for years, but PHP 8 dropped support for class-name
    // constructors entirely. Without this, `new liveform('catalog_detail')`
    // on PHP 8+ would leave $this->form / $this->index unset, so every
    // mark_error() / add_notice() landed under blank session keys
    // ([''][''][...]) and the messages renderer never found them.
    function __construct($form, $index = 0) {
        $this->form = $form;
        $this->index = $index;

        if (self::$forms_before === null) {
            $kept = $_SESSION['software']['liveforms'] ?? null;
            self::$forms_before = is_array($kept) ? array_fill_keys(array_keys($kept), true) : false;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $this->forget_other_record();
        }
    }

    // PHP 4-style alias kept as a regular method so any (rare) code that
    // calls $obj->liveform('X') after construction still works.
    function liveform($form, $index = 0) {
        $this->form = $form;
        $this->index = $index;
    }

    // A select's option label, group label or value as HTML text. Callers pass
    // some already escaped (&nbsp; indents, h() names) and some as stored, so
    // an entity that is there is kept and everything else is escaped.
    private function option_text($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
    }

    function output_field($attributes) {


    $type = '';
    $field = '';
    $id = '';
    $value = '';
    $size = '';
    $maxlength = '';
    $checked = '';
    $rows = '';
    $cols = '';
    $multiple = '';
    $options = '';
    $class = '';
    $style = '';
    $readonly = '';
    $onchange = '';
    $onclick = '';
    $onfocus = '';
    $onblur = '';
    $min = '';
    $step = '';
    $max = '';
    $title = '';
    $placeholder = '';
    $required = '';
    $data_bs_target = '';
    $inputmode = '';
    $data_inputmask_alias = '';
    $data_inputmask_placeholder = '';
    $datalist = '';





        if(isset($attributes['type'])){
            $type = $attributes['type'];
        }
        if(isset($attributes['name'])){
            $field = $attributes['name'];
        }
        if(isset($attributes['id'])){
            $id = $attributes['id'];
        }
        // A field given no id prints none: an empty id="" on several fields
        // of one page is a duplicate id, and no label can point at it.
        $output_id_attribute = ((string) $id !== '') ? ' id="' . h($id) . '"' : '';
        if(isset($attributes['value'])){
            $value = $attributes['value'];
        }
        if(isset($attributes['size'])){
            $size = $attributes['size'];
        }
        if(isset($attributes['maxlength'])){
            $maxlength = $attributes['maxlength'];
        }
        if(isset($attributes['checked'])){
            $checked = $attributes['checked'];
        }
        if(isset($attributes['rows'])){
            $rows = $attributes['rows'];
        }
        if(isset($attributes['cols'])){
            $cols = $attributes['cols'];
        }
        if(isset($attributes['multiple'])){
            $multiple = $attributes['multiple'];
        }
        if(isset($attributes['options'])){
            $options = $attributes['options'];
        }
        if(isset($attributes['class'])){
            $class = $attributes['class'];
        }
        if(isset($attributes['style'])){
            $style = $attributes['style'];
        }
        if(isset($attributes['readonly'])){
            $readonly = $attributes['readonly'];
        }
        if(isset($attributes['onchange'])){
            $onchange = $attributes['onchange'];
        }
        if(isset($attributes['onclick'])){
            $onclick = $attributes['onclick'];
        }
        if(isset($attributes['onfocus'])){
            $onfocus = $attributes['onfocus'];
        }
        if(isset($attributes['onblur'])){
            $onblur = $attributes['onblur'];
        }
        if(isset($attributes['min'])){
            $min = $attributes['min'];
        }
        if(isset($attributes['max'])){
            $max = $attributes['max'];
        }
        // step belongs with min and max: a number field that takes bounds but
        // drops the increment rejects every fractional value the bounds allow.
        if(isset($attributes['step'])){
            $step = $attributes['step'];
        }
        if(isset($attributes['title'])){
            $title = $attributes['title'];
        }
        if(isset($attributes['placeholder'])){
            $placeholder = $attributes['placeholder'];
        }
        if(isset($attributes['required'])){
            $required = $attributes['required'];
        }
        if(isset($attributes['data-bs-target'])){
            $data_bs_target = $attributes['data-bs-target'];
        }
        if(isset($attributes['inputmode'])){
            $inputmode = $attributes['inputmode'];
        }
        if(isset($attributes['data-inputmask-alias'])){
            $data_inputmask_alias = $attributes['data-inputmask-alias'];
        }
        if(isset($attributes['data-inputmask-placeholder'])){
            $data_inputmask_placeholder = $attributes['data-inputmask-placeholder'];
        }
        if(isset($attributes['datalist'])){
            $datalist = $attributes['datalist'];
        }

        // A browser check of a text field: its pattern, and the title the
        // browser shows when the value does not match.
        $output_pattern = '';
        if (isset($attributes['pattern']) && is_scalar($attributes['pattern']) && ((string) $attributes['pattern'] !== '')) {
            $output_pattern = ' pattern="' . h((string) $attributes['pattern']) . '"';
            if ($title != '') {
                $output_pattern .= ' title="' . h($title) . '"';
            }
        }


        // If this is not a hidden or submit field, then prepare required value.
        if (($type != 'hidden') && ($type != 'submit')) {
            $output_required = '';

            if ($required != '') {
                $output_required = ' required';
            }
        }

        // render aria-invalid directly when the server already knows the field
        // failed validation. This avoids a flash-of-unannounced-error before the JS
        // injector (backend.src.js pgInjectAriaAndRequiredMarkers) runs.
        $output_aria_invalid = '';
        $output_inline_feedback = '';
        $output_feedback_id = '';

        // An option of a group (radio buttons, check boxes) whose caller
        // prints the group's one message after its last option label
        // (field_feedback()) names that message and prints none of its own:
        // printed after the box, it came between the box and its label, and
        // once for every radio button. Its error is read by the name without
        // the [] of a check box group.
        $group_feedback_id = (isset($attributes['feedback_id']) && is_scalar($attributes['feedback_id'])) ? (string) $attributes['feedback_id'] : '';
        $error_field = (($group_feedback_id !== '') && (mb_substr((string) $field, -2) == '[]')) ? mb_substr((string) $field, 0, -2) : $field;

        if (($type != 'hidden') && ($type != 'submit') && $error_field !== '' && $this->check_field_error($error_field)) {
            $output_aria_invalid = ' aria-invalid="true"';

            // render the per-field error message inline next to the input. Mirrors the
            // JS bridge (window.__pgFieldErrors + pgInjectAriaAndRequiredMarkers) so the message
            // is present in the initial HTML response — no FOUC.
            if ($this->feedback_text($error_field) !== '') {
                if ($group_feedback_id !== '') {
                    $output_feedback_id = $group_feedback_id;
                } else {
                    // The text gets an id the control names in aria-describedby,
                    // so a screen reader reads it with the field.
                    $output_feedback_id = (((string) $id !== '') ? (string) $id : 'pg-field-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $field)) . '-feedback';
                    $output_inline_feedback = $this->field_feedback($error_field, $output_feedback_id);
                }
            }
        }

        $autofocus = '';

        if (isset($attributes['autofocus']) && $attributes['autofocus']) {
            $autofocus = ' autofocus';
        }
        $autocomplete = '';

        if (isset($attributes['autocomplete']) && $attributes['autocomplete']) {
            $autocomplete = ' autocomplete="' . h($attributes['autocomplete']) . '"';
        }

        // A field with no visible label (an invoice line's quantity, a notes
        // box under a card heading) is named by the aria-label it is given.
        $output_aria_label = '';

        if (isset($attributes['aria-label']) && is_scalar($attributes['aria-label']) && (string) $attributes['aria-label'] !== '') {
            $output_aria_label = ' aria-label="' . h((string) $attributes['aria-label']) . '"';
        }

        // Required while it is shown: the server refuses an empty one, and the
        // browser would hold back a form whose hidden box is required.
        if (($attributes['aria-required'] ?? '') === 'true') {
            $output_aria_label .= ' aria-required="true"';
        }

        // A hint printed under the field is tied to it by its id.
        $described_by = (isset($attributes['aria-describedby']) && is_scalar($attributes['aria-describedby'])) ? trim((string) $attributes['aria-describedby']) : '';
        if ($output_feedback_id !== '') {
            $described_by = trim($described_by . ' ' . $output_feedback_id);
        }
        if ($described_by !== '') {
            $output_aria_label .= ' aria-describedby="' . h($described_by) . '"';
        }

        $spellcheck = '';

        if (isset($attributes['spellcheck']) && $attributes['spellcheck']) {
            $spellcheck = ' spellcheck="' . h($attributes['spellcheck']) . '"';
        }

        // Printed only when given (an IBAN asks for "characters", an e-mail
        // list for "off"), so site forms keep the browser default.
        if (isset($attributes['autocapitalize']) && is_scalar($attributes['autocapitalize']) && (string) $attributes['autocapitalize'] !== '') {
            $spellcheck .= ' autocapitalize="' . h((string) $attributes['autocapitalize']) . '"';
        }
        
        $output_inputmode = '';
        if ($inputmode) {
            $output_inputmode = ' inputmode="' . h($inputmode) . '"';
        }

        $output_data_inputmask_alias = '';
        if ($data_inputmask_alias) {
            $output_data_inputmask_alias = ' data-inputmask-alias="' . h($data_inputmask_alias) . '"';
        }

        $output_data_inputmask_placeholder = '';
        if ($data_inputmask_placeholder) {
            $output_data_inputmask_placeholder = ' data-inputmask-placeholder="' . h($data_inputmask_placeholder) . '"';
        }

        // Forward every other Inputmask option the caller passes, such as the
        // decimal and thousands separators from pg_money_mask_attributes().
        // An empty value is kept: an empty groupSeparator means no grouping,
        // while a missing one falls back to the alias default (",").
        $output_data_inputmask_extra = '';
        foreach ($attributes as $attribute_name => $attribute_value) {
            if (
                !is_string($attribute_name)
                || strpos($attribute_name, 'data-inputmask-') !== 0
                || $attribute_name === 'data-inputmask-alias'
                || $attribute_name === 'data-inputmask-placeholder'
                || $attribute_value === null
                || !is_scalar($attribute_value)
            ) {
                continue;
            }

            if (is_bool($attribute_value)) {
                $attribute_value = $attribute_value ? 'true' : 'false';
            }

            $output_data_inputmask_extra .= ' ' . h($attribute_name) . '="' . h((string) $attribute_value) . '"';
        }

        // Field widget hooks (data-pg-date, data-pg-combobox, ...) that
        // assets/js/pg_fields.js draws; an empty value is a bare hook.
        $output_data_pg = '';
        foreach ($attributes as $attribute_name => $attribute_value) {
            if (
                !is_string($attribute_name)
                || !preg_match('/^data-pg-[a-z0-9-]+$/', $attribute_name)
                || $attribute_value === null
                || !is_scalar($attribute_value)
            ) {
                continue;
            }

            $output_data_pg .= ' ' . $attribute_name . ((string) $attribute_value === '' ? '' : '="' . h((string) $attribute_value) . '"');
        }

        $output_data_bs_target = '';
        if ($data_bs_target) {
            $output_data_bs_target = ' data-bs-target="' . h($data_bs_target) . '"';
        }
        
        $output_datalist = '';
        if ($datalist) {
            $output_datalist = ' list="' . h($datalist) . '"';
        }

        // ── Bootstrap 5 default class injection ──────────────────────────
        // When the caller does NOT already opt into a Bootstrap form class
        // (form-control / form-select / form-check-input), we add the
        // appropriate one based on $type so legacy code paths that only
        // pass "software_input_text" (or no class at all) still render with
        // Bootstrap form styling. Existing callers that supply form-control
        // explicitly are untouched (no duplicate class). Opt-out: pass
        // 'class' => 'no-bs' to keep the input fully unstyled.
        $_pg_has_bs = function ($cls) {
            $tokens = preg_split('/\s+/', (string)$cls);
            foreach (array('form-control', 'form-select', 'form-check-input',
                           'check', 'radio', 'btn', 'no-bs') as $marker) {
                if (in_array($marker, $tokens, true)) return true;
            }
            return false;
        };
        if (!$_pg_has_bs($class)) {
            $_pg_bs_default = '';
            switch ($type) {
                case 'text': case 'email': case 'url': case 'tel': case 'number':
                case 'password': case 'search': case 'date': case 'time':
                case 'datetime-local': case 'month': case 'week': case 'color':
                case 'textarea':
                    $_pg_bs_default = 'form-control'; break;
                case 'select':
                    $_pg_bs_default = 'form-select'; break;
                case 'checkbox': case 'radio':
                    $_pg_bs_default = 'form-check-input'; break;
            }
            if ($_pg_bs_default !== '') {
                $class = trim(($class !== '' ? $class . ' ' : '') . $_pg_bs_default);
            }
        }
        // A check box with the opt-out token is a panel switch, drawn inside a
        // .switch wrapper. A pg-switch and a pg-checkbox have no wrapper.
        $_pg_class_tokens = preg_split('/\s+/', (string) $class);
        $_pg_wrapped_switch = ($type === 'checkbox')
            && in_array('no-bs', $_pg_class_tokens, true)
            && !array_intersect(array('pg-switch', 'pg-checkbox'), $_pg_class_tokens);
        // Strip the opt-out token so it doesn't leak into rendered HTML.
        if ($class !== '') {
            $class = trim(preg_replace('/\bno-bs\b/', '', $class));
        }
        // A form-ghost input sits borderless inside a form-adorn wrapper,
        // which draws the invalid frame from the input's is-invalid class,
        // as a panel switch's wrapper does; the inline red border drew a
        // second frame inside it.
        $this->error_style_off = $_pg_wrapped_switch || in_array('form-ghost', $_pg_class_tokens, true);

        // A request-only field is drawn empty, even in the request that
        // posted it: its value never goes into the page.
        switch ($type) {
            case 'text' :
            case 'email' :
            case 'url':
            case 'tel':
            case 'number':
                if (!self::is_request_only($field) && ($this->field_in_session($field) == true)) {
                    $value = $this->get_field_value($field);
                    
                    // if value is an array, then this field was previously a multi-selection field, so we will use the first value in the array
                    if (is_array($value) == true) {
                        $value = $this->first_value($value);
                    }
                }
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_readonly = ($readonly) ? ' readonly="' . $readonly . '"' : '';
                $output_onchange = ($onchange) ? ' onchange="' . $onchange . '"' : '';
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';
                $output_onblur = ($onblur) ? ' onblur="' . $onblur . '"' : '';

                $output_min = '';

                // If there is a min, then output it.
                if ($min != '') {
                    $output_min = ' min="' . $min . '"';
                }

                $output_max = '';

                // If there is a max, then output it.
                if ($max != '') {
                    $output_max = ' max="' . $max . '"';
                }

                $output_step = '';

                // If there is a step, then output it.
                if ($step != '') {
                    $output_step = ' step="' . $step . '"';
                }

                $output_placeholder = '';

                if ($placeholder != '') {
                    $output_placeholder = ' placeholder="' . h($placeholder) . '"';
                }

                $output_maxlength = '';

                if (($maxlength != '') && self::takes_text_length($type)) {
                    $output_maxlength = ' maxlength="' . h($maxlength) . '"';
                }
                $output_size = '';
                if (($size != '') && self::takes_text_length($type)) {
                    $output_size = ' size="' . h($size) . '"';
                }
                return "<input type=\"$type\" name=\"" . h($field) . "\"" . $output_id_attribute . " value=\"" . h($value) . "\"  class=\"$class\" style=\"$style\"$output_readonly$output_onchange$output_onclick$output_onfocus$output_onblur$output_min$output_max$output_step " . $output_datalist . $output_placeholder . $output_size . $output_required . $output_pattern . $output_aria_label . $output_aria_invalid . $output_maxlength . $autocomplete . $autofocus . $spellcheck . $output_inputmode . $output_data_inputmask_alias . $output_data_inputmask_extra . $output_data_inputmask_placeholder . $output_data_pg . $output_data_bs_target . ">" . $output_inline_feedback;
                break;

            case 'checkbox':
                $field_name = $field;
                
                // if the field has brackets in the name, then remove them
                if (mb_substr($field, -2) == '[]') {
                    $field = mb_substr($field, 0, -2);
                }
                
                if ($value != '') {
                    $output_value = ' value="' . h($value) . '"';
                } else {
                    $output_value = '';
                }
                
                // if check box was checked
                if (
                    ($this->get_field_value($field) == 'on')
                    || ($value && ($this->get_field_value($field) == $value))
                    || ((is_array($this->get_field_value($field)) == true) && (in_array($value, $this->get_field_value($field)) == true))
                    ) {
                        $checked = ' checked="checked"';
                } elseif (($this->field_in_session($field) == true) || $this->was_posted()) {
                    // An unticked box sends nothing: once the form was posted,
                    // a box missing from it was unticked, not left at its default.
                    $checked = '';
                } elseif ($checked == 'checked') {
                    $checked = ' checked="checked"';
                } else {
                    $checked = '';
                }
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';
                
                return "<input type=\"checkbox\" name=\"" . h($field_name) . "\"" . $output_id_attribute . "$output_value$checked class=\"$class\" style=\"$style\"$output_onclick$output_onfocus" . $output_required . $output_aria_label . $output_aria_invalid . $autofocus . $output_inputmode . $output_data_inputmask_alias . $output_data_inputmask_extra . $output_data_inputmask_placeholder . $output_data_pg . $output_data_bs_target . ">" . $output_inline_feedback;
                break;

            case 'radio':
                
                if ($this->get_field_value($field) == $value) {
                    $checked = ' checked="checked"';
                } elseif ($this->field_in_session($field) == TRUE) {
                    $checked = '';
                } elseif ($checked == 'checked') {
                    $checked = ' checked="checked"';
                } else {
                    $checked = '';
                }
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';
                
                return "<input type=\"radio\" name=\"" . h($field) . "\"" . $output_id_attribute . " value=\"" . h($value) . "\"$checked class=\"$class\" style=\"$style\"$output_onclick$output_onfocus" . $output_required . $output_aria_label . $output_aria_invalid . $autofocus . $output_inputmode . $output_data_inputmask_alias . $output_data_inputmask_extra . $output_data_inputmask_placeholder . $output_data_pg . $output_data_bs_target . ">" . $output_inline_feedback;
                break;

            case 'select':
                $field_name = $field;
                
                // if the field has brackets in the name, then remove them
                if (mb_substr($field, -2) == '[]') {
                    $field = mb_substr($field, 0, -2);
                }
                
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                if ($multiple == 'multiple') {
                    $multiple = 'multiple="multiple"';
                } else {
                    $multiple = '';
                }
                $output_size = '';
                if($size != ''){
                    $output_size = ' size="' . h($size) . '"';
                }
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';
                
                $output = "<select name=\"" . h($field_name) . "\"" . $output_id_attribute . " $multiple class=\"$class\" style=\"$style\" onchange=\"$onchange\"$output_onclick$output_onfocus" . $output_size . $output_required . $output_aria_label . $output_aria_invalid . $autocomplete . $autofocus . $output_data_pg . $output_data_bs_target . ">";

                // If options were not directly passed into this function,
                // then check for options in session.
                if (!$options) {
                    $options = $this->get($field, 'options');
                }

                if (is_array($options) == true) {
                    foreach ($options as $option_name => $option_value) {
                        // if the option is a starting optgroup, then prepare starting optgroup
                        if ($option_value == '<optgroup>') {
                            $output .= '<optgroup label="' . $this->option_text($option_name) . '">';
                        
                        // else if option is an ending optgroup, then prepare ending optgroup
                        } elseif ($option_value == '</optgroup>') {
                            $output .= '</optgroup>';
                        
                        // else option is a standard option, so prepare standard option
                        } else {
                            // If option value is an array, then attributes were passed in an array, so deal with them.
                            if (is_array($option_value) == true) {
                                // If there is a label in the array, then use that for the option name.
                                // We sometimes pass the label in the array instead of the key in cases where there may be multiple options
                                // with the same label/name. This can happen if there are multiple product groups with the same name.
                                if (isset($option_value['label']) == TRUE) {
                                    $option_name = $option_value['label'];
                                }
                            
                                // Safely check if default_selected exists
                                $default_selected = isset($option_value['default_selected']) ? $option_value['default_selected'] : 0;
                                $option_value = $option_value['value'];
                            
                            // else option value is not an array, so default selected values were not passed
                            } else {
                                $default_selected = 0;
                            }
                        
                            if (
                                ($this->get_field_value($field) == $option_value)
                                || ((is_array($this->get_field_value($field)) == true) && (in_array($option_value, $this->get_field_value($field)) == true))
                                ) {
                                $selected = ' selected="selected"';
                            } elseif ($this->field_in_session($field) == true) {
                                $selected = '';
                            } elseif (($default_selected == 1) || ($value == $option_value)) {
                                $selected = ' selected="selected"';
                            } else {
                                $selected = '';
                            }
                        
                            // The value is escaped here, as every field type's value is; the
                            // label may come raw or escaped (option_text()).
                            $output .= '<option value="' . h($option_value) . '"' . $selected . '>' . $this->option_text($option_name) . '</option>';
                        }
                    }
                }

                $output .= "</select>";
                return $output . $output_inline_feedback;
                break;

            case 'textarea':
                if (!self::is_request_only($field) && ($this->field_in_session($field) == true)) {
                    $value = $this->get_field_value($field);
                    
                    // if value is an array, then this field was previously a multi-selection field, so we will use the first value in the array
                    if (is_array($value) == true) {
                        $value = $this->first_value($value);
                    }
                }
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';

                $output_readonly = '';

                // If there is a readonly value, then output it.
                if ($readonly != '') {
                    $output_readonly = ' readonly="' . $readonly . '"';
                }

                $output_placeholder = '';

                if ($placeholder != '') {
                    $output_placeholder = ' placeholder="' . h($placeholder) . '"';
                }

                $output_maxlength = '';

                if ($maxlength != '') {
                    $output_maxlength = ' maxlength="' . h($maxlength) . '"';
                }
                
                // An empty rows or cols is no size at all; the browser's two rows stay.
                $output_rows_cols = ((string) $rows !== '' ? ' rows="' . h($rows) . '"' : '') . ((string) $cols !== '' ? ' cols="' . h($cols) . '"' : '');

                return "<textarea name=\"" . h($field) . "\"" . $output_id_attribute . $output_rows_cols . " class=\"$class\" style=\"$style\"$output_onclick$output_onfocus$output_readonly" . $output_placeholder . $output_required . $output_aria_label . $output_aria_invalid . $output_maxlength . $autocomplete . $autofocus . $spellcheck . $output_inputmode . $output_data_inputmask_alias . $output_data_inputmask_extra . $output_data_inputmask_placeholder . $output_data_pg . $output_data_bs_target . ">" . h($value) . "</textarea>" . $output_inline_feedback;
                break;

            case 'password':
                if (!self::is_request_only($field) && ($this->field_in_session($field) == true)) {
                    $value = $this->get_field_value($field);
                    
                    // if value is an array, then this field was previously a multi-selection field, so we will use the first value in the array
                    if (is_array($value) == true) {
                        $value = $this->first_value($value);
                    }
                }
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';

                $output_maxlength = '';

                if ($maxlength != '') {
                    $output_maxlength = ' maxlength="' . h($maxlength) . '"';
                }
                $output_size = '';
                if($size != ''){
                    $output_size = ' size="' . h($size) . '"';
                }

                $output_placeholder = ($placeholder != '') ? ' placeholder="' . h($placeholder) . '"' : '';

                return "<input type=\"password\" name=\"" . h($field) . "\"" . $output_id_attribute . " value=\"" . h($value) . "\" class=\"$class\" style=\"$style\"$output_onclick$output_onfocus" . $output_size . $output_placeholder . $output_required . $output_aria_label . $output_aria_invalid . $output_maxlength . $autocomplete . $autofocus . $spellcheck . ">" . $output_inline_feedback;
                break;
                
            case 'hidden':
                if (!self::is_request_only($field) && !self::keeps_drawn_value($field, $value) && ($this->field_in_session($field) == true)) {
                    $value = $this->get_field_value($field);
                    
                    // if value is an array, then this field was previously a multi-selection field, so we will use the first value in the array
                    if (is_array($value) == true) {
                        $value = $this->first_value($value);
                    }
                }

                $output_class = '';

                // If the class is not blank, then output class.
                if ($class != '') {
                    $output_class = ' class="' . h($class) . '"';
                }

                return "<input type=\"hidden\" name=\"" . h($field) . "\"" . $output_id_attribute . " value=\"" . h($value) . "\"$output_class>";
                break;
                
            case 'file':
                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);
                
                $output_onclick = ($onclick) ? ' onclick="' . $onclick . '"' : '';
                $output_onfocus = ($onfocus) ? ' onfocus="' . $onfocus . '"' : '';
                // The picker offers only the types the screen takes.
                $output_accept = isset($attributes['accept']) ? ' accept="' . h($attributes['accept']) . '"' : '';
                
                return '<input type="file" name="' . h($field) . '"' . $output_id_attribute . ' size="' . $size . '" class="' . $class . '" style="' . $style . '"' . $output_accept . $output_onclick . $output_onfocus . $output_required . $output_aria_label . $output_aria_invalid . $autofocus . $output_data_pg . '>' . $output_inline_feedback;
                break;

            case 'submit':
                $output_name = '';

                // If the name is not blank, then output name.
                if ($field != '') {
                    $output_name = ' name="' . h($field) . '"';
                }

                $output_id = '';

                // If the id is not blank, then output id.
                if ($id != '') {
                    $output_id = ' id="' . h($id) . '"';
                }

                $output_value = '';

                // If a value was passed, then output value.
                // We treat this property differently from the others because we might want to pass a blank value.
                if (isset($attributes['value']) == true) {
                    $output_value = ' value="' . h($attributes['value']) . '"';
                }

                $output_class = '';

                // If the class is not blank, then output class.
                if ($class != '') {
                    $output_class = ' class="' . h($class) . '"';
                }

                $style = $this->create_error_style($field, $style);
                $class = $this->create_error_class($field, $class);

                $output_style = '';

                // If the style is not blank, then output style.
                if ($style != '') {
                    $output_style = ' style="' . h($style) . '"';
                }

                $output_title = '';

                // If the title is not blank, then output title.
                if ($title != '') {
                    $output_title = ' title="' . h($title) . '"';
                }

                return '<input type="submit"' . $output_name . $output_id . $output_value . $output_class . $output_style . $output_title . $autofocus . '>';

                break;
        }
    }

    // Shorter alias function for output_field().
    function field($attributes) {
        return $this->output_field($attributes);
    }

    // A field that holds one value shows the first value of an array value.
    // An array without a plain first value (?name[a]=x, ?name[0][]=x) counts as
    // no value: reading the missing key warned and h() refused a nested array.
    function first_value($value) {
        if (isset($value[0]) && !is_array($value[0])) {
            return $value[0];
        }

        return '';
    }

    function field_in_session($field)
    {
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]) && $_SESSION['software']['liveforms'][$this->form][$this->index][$field]) {
            return TRUE;
        } else {
            return FALSE;
        }
    }

    // Whether this form's fields were taken from a posted form
    // (add_fields_to_session()) and have not been removed since.
    private function was_posted()
    {
        return ($_SESSION['software']['liveforms'][$this->form][$this->index]['__posted'] ?? false) === true;
    }

    // Whether the values kept from a send are of another record than the one
    // this request is about.
    private function kept_for_other_record()
    {
        if (!$this->was_posted()) {
            return false;
        }

        if (isset(self::$record_fields[$this->form])) {
            $field = self::$record_fields[$this->form];
            $kept = $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] ?? '';
            $asked = $_REQUEST[$field] ?? '';

            // No id and 0 are both a new record.
            return is_scalar($kept) && is_scalar($asked)
                && ((((string) $kept === '0') ? '' : (string) $kept) !== ((trim((string) $asked) === '0') ? '' : trim((string) $asked)));
        }

        if (isset(self::$record_addresses[$this->form])) {
            $field = self::$record_addresses[$this->form];
            $kept = $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] ?? '';

            // The router may have changed the address the page is known by.
            $asked = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')
                ? array($_REQUEST[$field] ?? '')
                : array($_SERVER['REQUEST_URI'] ?? '', defined('REQUEST_URL') ? REQUEST_URL : '');

            $asked = array_filter($asked, function ($address) {
                return is_string($address) && ($address !== '');
            });

            return is_string($kept) && ($kept !== '') && $asked
                && !in_array(self::address_record($kept), array_map(array(__CLASS__, 'address_record'), $asked), true);
        }

        return false;
    }

    // What names the record in an address: its path, and the reference code
    // or id of an item page. Other parameters (a sort, a chosen option) do not.
    private static function address_record($address)
    {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);

        return array((string) parse_url($address, PHP_URL_PATH), $query['r'] ?? '', $query['id'] ?? '');
    }

    // Drops the values and errors kept for another record. Notices stay: they
    // tell what was done, and are not about the values.
    private function forget_other_record()
    {
        if (!$this->kept_for_other_record()) {
            return;
        }

        $messages = array_intersect_key($_SESSION['software']['liveforms'][$this->form][$this->index], array('notices' => 1, 'warnings' => 1));
        unset($_SESSION['software']['liveforms'][$this->form][$this->index]);

        if ($messages) {
            $_SESSION['software']['liveforms'][$this->form][$this->index] = $messages;
        }
    }

    // Whether a hidden field keeps the value it is drawn with.
    private static function keeps_drawn_value($field, $value)
    {
        return is_scalar($value) && ((string) $value !== '') && in_array((string) $field, self::$drawn_fields, true);
    }

    // A posted value that is an e-mail address, without the invisible marks it
    // was pasted with (pg_email_address_pasted()); an e-mail field filled by a
    // link gets back the + the query string turned into a space. A password is
    // never changed.
    private function pasted_value($field, $value) {
        if ((strpos($value, '@') === false) || (stripos((string) $field, 'password') !== false)) {
            return $value;
        }

        if ((stripos((string) $field, 'mail') !== false) && isset($_GET[$field]) && !isset($_POST[$field])) {
            return pg_email_address_from_query($value);
        }

        return pg_email_address_pasted($value);
    }

    function add_fields_to_session($properties = array()) {

        if (isset($properties['trim'])) {
            $trim = $properties['trim'];
        } else {
            $trim = true;
        }

        $this->forget_other_record();

        // if there are fields in this session, loop through all fields in session, in order to clear values
        // we must do this in order to clear values for check boxes and pick lists because they do not pass POST values when nothing is selected
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index]) && $_SESSION['software']['liveforms'][$this->form][$this->index]) {
            foreach ($_SESSION['software']['liveforms'][$this->form][$this->index] as $field => $value) {
                // Only field entries are arrays; the '__prefill' marker set
                // below is a plain boolean and has no value to clear.
                if (is_array($value)) {
                    unset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value']);
                }
            }
        }
        
        // loop through all data that was submitted in order to add it to the session
        foreach ($_REQUEST as $field => $value) {
            // These keys name this form's own message buckets, not form fields:
            // 'notices' and 'warnings' hold the lists add_notice()/add_warning()
            // fill (through defuse_message()), '__prefill' and '__posted' are flags and
            // '_form_error_N' holds a form-level error. A posted field by one of
            // these names would land in a message list unfiltered, so it is not
            // taken as a field value.
            if (($field === 'notices') || ($field === 'warnings') || ($field === '__prefill') || ($field === '__posted')
                || (is_string($field) && (strpos($field, '_form_error_') === 0))
            ) {
                continue;
            }

            if (self::is_request_only($field)) {
                $this->keep_request_value($field, (($trim && is_string($value)) ? trim($value) : $value));
                continue;
            }

            // if value for field is an array (i.e. check boxes or pick list with multiple answers)
            if (is_array($value) == true) {
                foreach ($value as $key => $value_2) {
                    // If the value is an array (unusual), or trim is disabled,
                    // then just set it and do not trim it.
                    // we added the array check because, for some reason, array data could appear at this level
                    // which would cause the following error:
                    // Warning: trim() expects parameter 1 to be a string, array given...
                    if (is_array($value_2) or !$trim) {
                        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'][$key] = $value_2;

                    // else the value is not an array (usual), so trim and set it
                    } else {
                        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'][$key] = trim($value_2);
                    }
                }
            
            // else value for field is not an array
            } else {
                // If trim is enabled, then remove white-space from beginning and end.
                if ($trim) {
                    $value = $this->pasted_value($field, trim($value));
                }
                
                // if this field is a credit card number field and encryption is enabled, then encrypt value before it is added to session,
                // so that credit card number does not appear in session file unencrypted
                if ($field == 'card_number') {
                    $value = self::card_number_sealed($value);
                }
                
                $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] = $value;
            }
        }

        // Remember that the form should not be prefilled because it has now been submitted
        $_SESSION['software']['liveforms'][$this->form][$this->index]['__prefill'] = false;

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $_SESSION['software']['liveforms'][$this->form][$this->index]['__posted'] = true;
        }
    }

    function assign_field_value($field, $value)
    {
        if (self::is_request_only($field)) {
            $this->keep_request_value($field, $value);
            return;
        }

        // if this field is a credit card number field and encryption is enabled, then encrypt value before it is added to session,
        // so that credit card number does not appear in session file unencrypted
        if ($field == 'card_number') {
            $value = self::card_number_sealed($value);
        }
        
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] = $value;
    }

    // Used for setting the value of a field, or the value of a different attribute.
    // Examples:
    // set('first_name', 'John')
    // set('first_name', 'required', true)

    function set($field, $argument_2, $argument_3 = null) {

        // If the 3rd argument was not passed, then assume that we should set
        // the value attribute to the value that was passed in the 2nd argument.
        if (($argument_3 === null) && self::is_request_only($field)) {
            $this->keep_request_value($field, $argument_2);

        } elseif (($argument_2 === 'value') && self::is_request_only($field)) {
            $this->keep_request_value($field, $argument_3);

        } elseif ($argument_3 === null) {
            
            $value = $argument_2;

            // if this field is a credit card number field and encryption is enabled, then encrypt value before it is added to session,
            // so that credit card number does not appear in session file unencrypted
            if ($field == 'card_number') {
                $value = self::card_number_sealed($value);
            }

            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'] = $value;

        // Otherwise the 3rd argument was passed, so assume that we should set
        // the attribute that was passed in the 2nd argument to the value that
        // that was passed in the 3rd argument.
        } else {
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field][$argument_2] = $argument_3;
        }

    }

    // Used for setting/replacing all the attributes for a field by passing an entire array.

    function set_field($field, $attributes) {
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field] = $attributes;

        if (self::is_request_only($field) && is_array($attributes) && array_key_exists('value', $attributes)) {
            $this->keep_request_value($field, $attributes['value']);
        }
    }

    // A request-only field's value posted in this request, or null.
    private function request_value($field) {
        if (isset(self::$request_values[$this->form][$this->index][$field])) {
            return self::$request_values[$this->form][$this->index][$field];
        }

        return null;
    }

    function get($field, $attribute = '') {

        // If an attribute was not passed, then return the field value.
        if ((($attribute === '') || ($attribute === 'value')) && self::is_request_only($field)) {
            return $this->request_value($field);

        } elseif ($attribute === '') {
            if(isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'])){
                $value = $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'];

                // if this field is a credit card number field and encryption is enabled, then decrypt value
                if ($field == 'card_number') {
                    $value = self::card_number_opened($value);
                }

                return $value;
            }
        // Otherwise an attribute was passed, so return that attribute's value.
        } else {
            if(isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field][$attribute])){
                return $_SESSION['software']['liveforms'][$this->form][$this->index][$field][$attribute];
            }
        }

    }

    function get_field($field) {
        if(isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field])){
            return $_SESSION['software']['liveforms'][$this->form][$this->index][$field];
        }
        
    }

    function get_field_value($field)
    {
        if (self::is_request_only($field)) {
            return $this->request_value($field);
        }

        if(isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'])){
            
            $value = $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['value'];
            
            // if this field is a credit card number field and encryption is enabled, then decrypt value
            if ($field == 'card_number') {
                $value = self::card_number_opened($value);
            }

            return $value;
        }
    }

    function validate_required_field($field, $error_message = '')
    {
        // assume that a value does not exist until we find out otherwise
        $value_exists = false;
        
        // if value for field is an array (i.e. check boxes or pick list with multiple answers)
        if (is_array($this->get_field_value($field)) == true) {
            
            foreach ($this->get_field_value($field) as $value) {
                if ($value != '') {
                    $value_exists = true;
                    break;
                }
            }
        
        // else value for field is not an array
        } else {
            // if a value was entered for the field
            if ($this->get_field_value($field) != '') {
                $value_exists = true;
            }
        }
        
        // if a value was entered for the field
        if ($value_exists == true) {
            // do not mark the field with an error
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] = false;
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_message'] = '';
        // else a value was not entered for the field
        } else {
            // mark the field with an error
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] = true;
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_message'] = $this->defuse_message($error_message);
        }
    }

    function check_form_errors()
    {
        if (!empty($_SESSION['software']['liveforms'][$this->form][$this->index])) {
            foreach ($_SESSION['software']['liveforms'][$this->form][$this->index] as $field) {
                if (isset($field['error']) && $field['error'] == TRUE) {
                    return TRUE;
                }
            }
        }
    }

    // The fields that failed validation, by name, each with its message as
    // plain text ('' when it has none). The message is alert HTML; its
    // readers print it in a text context and escape it themselves.
    function field_error_texts()
    {
        $out = array();
        if (empty($_SESSION['software']['liveforms'][$this->form][$this->index])
            || !is_array($_SESSION['software']['liveforms'][$this->form][$this->index])) {
            return $out;
        }
        foreach ($_SESSION['software']['liveforms'][$this->form][$this->index] as $field_name => $field_data) {
            if ((string) $field_name === '' || !is_array($field_data)) continue;
            if (!isset($field_data['error']) || $field_data['error'] != TRUE) continue;
            if (!isset($field_data['error_message']) || (string) $field_data['error_message'] === '') {
                $out[$field_name] = '';
                continue;
            }
            $out[$field_name] = function_exists('pg_liveform_message_text')
                ? pg_liveform_message_text($field_data['error_message'])
                : (string) $field_data['error_message'];
        }
        return $out;
    }

    // The message of a field that failed validation, as plain text; '' when
    // the field passed or has no message. The message is alert HTML; the
    // feedback under a field is a text context.
    private function feedback_text($field)
    {
        if (!$this->check_field_error($field)) {
            return '';
        }

        $session_field = $_SESSION['software']['liveforms'][$this->form][$this->index][$field];

        if (!isset($session_field['error_message']) || ((string) $session_field['error_message'] === '')) {
            return '';
        }

        return (string) (function_exists('pg_liveform_message_text')
            ? pg_liveform_message_text($session_field['error_message'])
            : $session_field['error_message']);
    }

    // The message of a field that failed validation as the block printed
    // under it, with the id its controls name in aria-describedby; '' when
    // the field passed or has no message. output_field() prints it after the
    // control; a group of radio buttons or check boxes prints it once after
    // its last option label, its options given the id as feedback_id.
    function field_feedback($field, $id)
    {
        $text = $this->feedback_text($field);

        if ($text === '') {
            return '';
        }

        return '<div id="' . h($id) . '" class="invalid-feedback d-block pg-inline-feedback" data-pg-source="liveform">'
            . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }

    function check_field_error($field)
    {
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error']) && $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] == TRUE) {
            return TRUE;
        } else {
            return FALSE;
        }
    }

    function create_error_style($field, $style)
    {
        if ($this->error_style_off) {
            return $style;
        }

        // if field has error
        if ($this->check_field_error($field)) {
            if ($style == '') {
                return $style . 'border: red 1px solid';
            } else {
                return $style . '; border: red 1px solid';
            }
        // else field does not have error
        } else {
            return $style;
        }
    }
    
    function create_error_class($field, $class)
    {
        // if field has error
        if ($this->check_field_error($field)) {
            if ($class == '') {
                return $class . 'is-invalid';
            } else {
                return $class . ' is-invalid';
            }
        // else field does not have error
        } else {
            return $class;
        }
    }


    function add_error_style_to_tag($field, $tag) {
        if ($this->check_field_error($field)) {
            $error_style = 'border: red 2px solid';

            // If the style attribute exists in the tag already, then replace it.
            if (preg_match('/\sstyle="(.*?)"/is', $tag, $style_match)) {
                $old_style_html = trim($style_match[0]);
                $style = trim($style_match[1]);

                if ($style != '') {
                    if (mb_substr($style, -1) != ';') {
                        $style .= ';';
                    }

                    $style .= ' ';
                }

                $style .= $error_style;

                return str_replace($old_style_html, ' style="' . $style . '"', $tag);
             
            // Otherwise the style attribute does not exist, so add it to the end of the tag.
            } else {
                return str_replace('>', ' style="' . $error_style . '">', $tag);
            }

        } else {
            return $tag;
        }
    }

    // The form's entry without the messages the page's own Messages element
    // has printed in this request (pg_messages_not_shown()): a visitor reads
    // each once. An e-mail or a background draw prints the entry as it is.
    private function entry_to_print()
    {
        $entry = $_SESSION['software']['liveforms'][$this->form][$this->index] ?? array();

        if (!is_array($entry)) {
            return array();
        }

        if (!function_exists('pg_messages_not_shown') || pg_sw_messages_held_back()) {
            return $entry;
        }

        return pg_messages_not_shown($this->form, $this->index, $entry);
    }

    function output_errors()
    {
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index]) && $_SESSION['software']['liveforms'][$this->form][$this->index]) {
            $error_exists = FALSE;
            $error_heading = FALSE;
            $error_messages = array();

            foreach ($this->entry_to_print() as $field) {
                // if there is an error then remember that and determine if there is an error message to store
                if (isset($field['error']) && $field['error'] == TRUE) {
                    $error_exists = TRUE;
                    $error_heading = $error_heading || !isset($field['error_heading']);
                    
                    // if there is an error message, then add it to array
                    if ($field['error_message'] != '') {
                        $error_messages[] = $field['error_message'];
                    }
                }
            }
            
            // The same sentence from two fields is read once (see get_errors()).
            $error_messages = array_values(array_unique($error_messages));

            $output = '';
            
            // if there is at least one error, then output message
            if ($error_exists == TRUE) {
                $output_error_messages = '';
                $panel = self::panel_output();
                $error_icon = self::alert_icon('bi-exclamation-triangle-fill', $panel);

                // if every error is a plain refusal, then output the sentences alone
                if (!$error_heading) {
                    foreach ($error_messages as $error_message) {
                        $output_error_messages .= '<p class="error mb-0">' . $error_icon . $error_message . '</p>';
                    }

                // else if there is not an error message, then just prepare description
                } else if (count($error_messages) == 0) {
                    $output_error_messages = '<h5 class="alert-heading description">' . $error_icon . lang('An error occurred') . ':</h5>';

                // else if there is 1 error message, then output description and error message
                } else if (count($error_messages) == 1) {
                    $output_error_messages = '<h5 class="alert-heading description">' . $error_icon . lang('An error occurred') . ':</h5> <p class="error mb-0">' . $error_messages[0] . '</p>';

                // else there is more than 1 error message, so output description and list of error messages
                } else {
                    $output_error_messages =
                        '<h5 class="alert-heading">' . $error_icon . lang('An error occurred') . ':</h5>';

                    // loop through the error messages in order to output them
                    foreach ($error_messages as $error_message) {
                        $output_error_messages .= '<p class="error mb-0">' . $error_message . '</p>';
                    }
                }
                
                $output = self::alert_box('software_error', 'danger', $output_error_messages, $panel);
            }

            // The fields' own marks do not depend on who printed the sentence.
            if ($this->check_form_errors()) {
                // expose per-field error messages so the JS auto-injector can render
                // inline <div class="invalid-feedback"> next to .is-invalid inputs.
                $field_errors_for_js = array_filter($this->field_error_texts(), 'strlen');
                if ($field_errors_for_js) {
                    $output .= '<script>window.__pgFieldErrors=Object.assign(window.__pgFieldErrors||{},'
                        . json_encode($field_errors_for_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
                        . ');if(window.pgInjectAriaAndRequiredMarkers)window.pgInjectAriaAndRequiredMarkers();</script>';
                }
            }

            return $output;
        }
    }

    // An error of a field that holds a refused e-mail address also names the
    // letters at fault (pg_email_address_error_text()). A password is never
    // read: its letters must not be printed.
    // $heading false: a plain refusal, printed without "An error occurred:"
    // while no other error stands beside it.
    function mark_error($field, $error_message = '', $heading = true) {
        if (is_string($error_message) && ($error_message !== '') && !self::is_request_only($field)
            && (stripos((string) $field, 'password') === false) && function_exists('pg_email_address_error_text')) {
            $error_message = pg_email_address_error_text($error_message, $this->get_field_value($field));
        }

        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] = TRUE;
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_message'] = $this->defuse_message($error_message);

        if ($heading) {
            unset($_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_heading']);
        } else {
            $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_heading'] = false;
        }
    }

    function unmark_error($field) {
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] = FALSE;
        $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_message'] = '';
    }

    function unmark_errors() {
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index]) && $_SESSION['software']['liveforms'][$this->form][$this->index]) {
            foreach ($_SESSION['software']['liveforms'][$this->form][$this->index] as $field => $value) {
                if (!is_array($value)) continue;
                $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error'] = FALSE;
                $_SESSION['software']['liveforms'][$this->form][$this->index][$field]['error_message'] = '';
            }
        }
    }
    
    /**
     * A form-level error: something went wrong that no single field owns.
     *
     * Nine places across the software called this and it did not exist, so
     * every one of them was a blank HTTP 500 — and they are all the FAILURE
     * paths (config file unreadable, import rejected, designer save refused),
     * which is why nobody caught it: the reply is only reached once something
     * has already gone wrong, and instead of the reason the operator got an
     * empty page.
     *
     * Stored under a synthetic field key rather than in a list of its own,
     * because output_errors() walks the form's entries looking for `error`
     * and would never see a separate array. Numbered so several errors can be
     * shown at once — mark_error() on one shared key keeps only the last.
     */
    function add_error($error_message = '') {
        $i = 0;
        do {
            $key = '_form_error_' . $i;
            $i++;
        } while (isset($_SESSION['software']['liveforms'][$this->form][$this->index][$key]));

        $_SESSION['software']['liveforms'][$this->form][$this->index][$key] = array(
            'error'         => TRUE,
            'error_message' => $this->defuse_message($error_message),
        );
    }

    function add_notice($notice) {
        $_SESSION['software']['liveforms'][$this->form][$this->index]['notices'][] = $this->defuse_message($notice);
    }

    function add_warning($warning) {
        $_SESSION['software']['liveforms'][$this->form][$this->index]['warnings'][] = $this->defuse_message($warning);
    }

    // A message is stored as it will be printed: the pages that show it place
    // it before the page is run through PHP and its markers are expanded
    // (pg_defuse_page_message()). The function check keeps the class usable
    // where the function modules are not loaded.
    function defuse_message($message) {
        if (!is_string($message) || !function_exists('pg_defuse_page_message')) {
            return $message;
        }

        return pg_defuse_page_message($message);
    }

    /**
     * The errors this form is carrying, as plain strings.
     *
     * output_errors() returns them already wrapped in an alert, which is what a
     * page wants. A caller that answers in JSON -- the settings modal, which
     * shows what a tool left in the form on its way to it -- needs the messages
     * themselves.
     *
     * @return array
     */
    function get_errors()
    {
        if (!isset($_SESSION['software']['liveforms'][$this->form][$this->index])) {
            return array();
        }

        $messages = array();
        $marked   = FALSE;

        foreach ($_SESSION['software']['liveforms'][$this->form][$this->index] as $field) {

            if ((!is_array($field)) || (!isset($field['error'])) || ($field['error'] != TRUE)) {
                continue;
            }

            $marked = TRUE;

            if ($field['error_message'] != '') {
                $messages[] = $field['error_message'];
            }
        }

        // A field can be marked without a sentence of its own, and
        // output_errors() answers that with a heading rather than with nothing.
        if (($marked == TRUE) && (count($messages) == 0)) {
            $messages[] = lang('An error occurred');
        }

        // Two fields can fail for the same reason and say so in the same
        // words (the billing and the shipping first name when one is taken
        // from the other): the visitor reads the sentence once.
        return array_values(array_unique($messages));
    }

    /**
     * The notices this form is carrying, as plain strings.
     *
     * output_notices() returns them already wrapped in an alert, which is what
     * a page wants. A caller that answers in JSON -- the settings modal saves
     * without rendering a page -- needs the messages themselves.
     *
     * @return array
     */
    function get_notices()
    {
        if (!isset($_SESSION['software']['liveforms'][$this->form][$this->index]['notices'])) {
            return array();
        }

        return (array) $_SESSION['software']['liveforms'][$this->form][$this->index]['notices'];
    }

    function output_notices()
    {
        $output = '';
        $notices = $this->entry_to_print()['notices'] ?? array();
        $panel = self::panel_output();
        $notice_icon = self::alert_icon('bi-check-circle-fill', $panel);

        // if there is at least one notice, then output message
        if ($notices) {
            $output_notices = '';

            // if there is 1 notice, then output description and notice
            if (count($notices) == 1) {
                $output_notices = '<h5 class="alert-heading description">' . $notice_icon . lang('Notice') . ':</h5> <p class="notice mb-0">' . $notices[0] . '</p>';

            // else there is more than 1 notice, so output description and list of notices
            } else {
                $output_notices =
                    '<h5 class="alert-heading description">' . $notice_icon . lang('Notices') . ':</h5>';

                // loop through the notices in order to output them
                foreach ($notices as $notice) {
                    $output_notices .= '<p class="notice mb-0">' . $notice . '</p>';
                }
            }
            
            $output = self::alert_box('software_notice', 'success', $output_notices, $panel);
        }

        return $output;
    }

    /**
     * The warnings this form is carrying, as plain strings.
     *
     * get_warnings() returns them already wrapped in an alert; the visual
     * designer shows them in its own toasts and needs the messages themselves.
     *
     * @return array
     */
    function get_warning_messages()
    {
        if (!isset($_SESSION['software']['liveforms'][$this->form][$this->index]['warnings'])) {
            return array();
        }

        return (array) $_SESSION['software']['liveforms'][$this->form][$this->index]['warnings'];
    }

    function get_warnings()
    {
        $output = '';
        $warnings = $this->entry_to_print()['warnings'] ?? array();
        $panel = self::panel_output();

        // The panel colours the text through theme-warning; site output takes
        // the alert's own ink, which follows the page's colour mode, and the
        // dark brown where the page's framework has none.
        $warning_style = $panel ? '' : ' style="color:var(--bs-warning-text-emphasis,#664d03);"';

        if ($panel) {
            $warning_icon = self::alert_icon('bi-exclamation-circle-fill', true);
        } else {
            $warning_icon = '<img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_warning.png" alt="" title="" class="icon" style="display: inline-block;margin-right: 0.5em;min-width: 18px;min-height: 16px;">';
        }

        // If there is at least one warning, then output message.
        if ($warnings) {
            $output_warnings = '';

            // if there is 1 warning, then output description and warning
            if (count($warnings) == 1) {
                $output_warnings = '<h5 class="alert-heading description">' . $warning_icon . lang('Warning') . ':</h5> <p class="warning"' . $warning_style . '>' . $warnings[0] . '</p>';

            // else there is more than 1 warning, so output description and list of warnings
            } else {
                $output_warnings =
                    '<h5 class="alert-heading description">' . $warning_icon . lang('Warnings') . ':</h5>';

                // loop through the warnings in order to output them
                foreach ($warnings as $warning) {
                    $output_warnings .= '<p class="warning"' . $warning_style . '>' . $warning . '</p>';
                }
            }

            $output = self::alert_box('software_warning', 'warning', $output_warnings, $panel);
        }

        return $output;
    }

    /**
     * Whether the messages print as panel markup (Bootstrap 6) or as site
     * markup (Bootstrap 5.3.8). The panel frame and the secure frame
     * (includes/fn/output.php) define PG_PANEL_OUTPUT before the screen's
     * messages are printed; every other request is site output.
     *
     * @return bool
     */
    static function panel_output()
    {
        return defined('PG_PANEL_OUTPUT') && PG_PANEL_OUTPUT;
    }

    /**
     * The icon in front of an alert's heading.
     *
     * @param string $icon  Bootstrap Icons class (bi-…)
     * @param bool   $panel Panel markup (Bootstrap 6 spacing) or site markup
     * @return string
     */
    static function alert_icon($icon, $panel)
    {
        return '<i class="bi ' . $icon . ' ' . ($panel ? 'me-3' : 'me-2') . '" aria-hidden="true"></i>';
    }

    /**
     * The alert around a list of errors, warnings or notices.
     *
     * Panel: Bootstrap 6's alert component, a theme-<tone> flex row whose
     * content comes first and whose close button sits at the end of the row
     * (v6 has no alert-<tone> or alert-dismissible). Site: Bootstrap 5's
     * alert-<tone> alert-dismissible, its close button hidden until
     * frontend/backend script shows it.
     *
     * @param string $class   software_error, software_warning or software_notice
     * @param string $tone    danger, warning or success
     * @param string $content The heading and message paragraphs (HTML)
     * @param bool   $panel   Panel markup or site markup
     * @return string
     */
    static function alert_box($class, $tone, $content, $panel)
    {
        $close = h(lang('Close'));

        if ($panel) {
            return
                '<div class="' . $class . ' alert theme-' . $tone . ' d-flex align-items-start gap-3" role="alert">
                    <div class="flex-grow-1 min-w-0">' . $content . '</div>
                    <button type="button" class="btn-close no-popover ms-auto flex-shrink-0" title="' . $close . '" data-bs-dismiss="alert" aria-label="' . $close . '"></button>
                </div>';
        }

        return
            '<div class="' . $class . ' alert alert-' . $tone . ' alert-dismissible show" role="alert">
                <button type="button" style="display:none;" class="btn-close no-popover" title="' . $close . '" data-bs-dismiss="alert" aria-label="' . $close . '"></button>
                ' . $content . '
            </div>';
    }

    function check_form_notices()
    {
        if (!empty($_SESSION['software']['liveforms'][$this->form][$this->index]['notices'])) {
            return true;
        } else {
            return false;
        }
    }
    
    function clear_notices() {
        unset($_SESSION['software']['liveforms'][$this->form][$this->index]['notices']);
    }

    function clear_warnings() {
        unset($_SESSION['software']['liveforms'][$this->form][$this->index]['warnings']);
    }
    
    function remove_form() {
        unset($_SESSION['software']['liveforms'][$this->form][$this->index]);
        $this->leave_no_empty_form();
    }

    // A form that a page only drew and took away leaves the session as the
    // page found it: an empty entry of its name would read as a form somebody
    // sent, and end the page cache for the visit
    // (pg_page_cache_session_anonymous()). After a post the entry stays.
    private function leave_no_empty_form()
    {
        if ((($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') || isset(self::$forms_before[$this->form])) {
            return;
        }

        if (($_SESSION['software']['liveforms'][$this->form] ?? null) === array()) {
            unset($_SESSION['software']['liveforms'][$this->form]);
        }

        if ((self::$forms_before === false) && (($_SESSION['software']['liveforms'] ?? null) === array())) {
            unset($_SESSION['software']['liveforms']);
        }
    }

    // Same function as above but shorter name.
    function remove() {
        $this->remove_form();
    }

    function remove_forms() {
        unset($_SESSION['software']['liveforms']);
    }

    // This function is a short-hand to get all errors, notices, and warnings.
    function get_messages() {
        return
            $this->output_errors() .
            $this->get_warnings() .
            $this->output_notices();
    }

    // Whether an input of this type takes maxlength and size. A number, a date
    // or a range is limited by min and max; on it both are invalid and no
    // browser reads them.
    private static function takes_text_length($type)
    {
        return !in_array(strtolower((string) $type), array('number', 'range', 'date', 'datetime-local', 'month', 'week', 'time', 'color'), true);
    }

    // This function will scan a chunk of content for form fields,
    // and update them so they contain the correct value, selected option, and etc.
    // $form_id allows you to only update fields within one form that has a certain id.
    // This is useful for screens with multiple forms.
    function prepare($content, $form_id = '') {

        // If a form id was passed, then try to find a form in the content with the id.
        if ($form_id) {

            preg_match('/<form\s+[^>]*id="' . preg_quote($form_id, '/'). '".*?<\/form>/is',
                $content, $match);

            // If no form was found with the id, then something is wrong, so just return the content.
            if (!$match) {
                return $content;
            }

            // Remember the original full content, so we have it later.
            $full_content = $content;

            // Remeber the old form content, before we update the form's content, so later we can
            // use that content to search and replace.
            $old_form_content = $match[0];

            // Set content to the old form content, so the code below will just update fields
            // in that content.
            $content = $old_form_content;

        }

        // Each tag is replaced where it was found and the content is put together
        // once per kind of field: a search of the whole content for every tag made
        // the time grow with the fields times the size of the page.
        preg_match_all('/<input\s.*?>/is', $content, $input_matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $filled = '';
        $filled_to = 0;

        foreach ($input_matches as $input_match) {
            list($old_tag, $old_offset) = $input_match[0];

            $new_tag = $old_tag;

            // Not every input tag has a name attribute, in which case there is no match here.
            preg_match('/\sname="(.*?)"/is', $new_tag, $name_match);
            $name = isset($name_match[1]) ? trim($name_match[1]) : '';

            // If the field has brackets on the end of the name, then remove them.
            // Fields like checkboxes, that allow for multiple values, have brackets.
            if (mb_substr($name, -2) == '[]') {
                $name = mb_substr($name, 0, -2);
            }

            // The form token stays as drawn, whatever the session keeps by its name.
            if ($name === 'token') {
                continue;
            }

            $field = $this->get_field($name);

            // If we don't have any info for this field,
            // then just ignore this field and continue to the next one.
            if (!$field) {
                continue;
            }

            // An input without a double-quoted type attribute is a text field.
            preg_match('/\stype="(.*?)"/is', $new_tag, $type_match);
            $type = isset($type_match[1]) ? trim($type_match[1]) : '';

            if (($type === 'hidden') && isset($field['value'])
                && preg_match('/\svalue="(.*?)"/is', $new_tag, $value_match) && self::keeps_drawn_value($name, $value_match[1])
            ) {
                unset($field['value']);
            }

            // If the type is radio or checkbox and there is a value set in the session,
            // then prepare to check the field if it matches that value.
            if (
                (($type == 'radio') || ($type == 'checkbox'))
                &&  (isset($field['value']))
            ) {
                // A box without a double-quoted value attribute compares as ''.
                preg_match('/\svalue="(.*?)"/is', $new_tag, $value_match);
                $value = isset($value_match[1]) ? trim($value_match[1]) : '';

                if (
                    ($value == $field['value'])
                    ||
                    (
                        ($type == 'checkbox')
                        && is_array($field['value'])
                        && in_array($value, $field['value'])
                    )
                ) {
                    $field['checked'] = true;

                } else {
                    $field['checked'] = false;
                }

                // Remove the value attribute because we don't want
                // to replace the radio button or checkbox value in the code below,
                // like we do for text fields.
                unset($field['value']);
            }

            // A field that holds one value counts a value sent as an array
            // (?name[]=x) as not given, so the tag keeps the value it was written
            // with: h() refused the array with an error page.
            if (isset($field['value']) && is_array($field['value'])) {
                unset($field['value']);
            }

            // Remove options attribute, because sometimes options are set for a field that might
            // end of being a hidden input or select (e.g. the field that stores a selected option
            // for an attribute for product attributes).  This prevents a PHP error where it is not
            // valid to output the options array as if it was a scalar value.  Because this is for
            // an input field, we know we don't need to deal with options.
            unset($field['options']);

            foreach ($field as $attribute => $value) {
                if ($attribute == 'error' || $attribute == 'error_message') {
                    continue;
                }

                // A length set for the field is left out of a tag that takes
                // none; a length written in the tag itself stays.
                if ((($attribute === 'maxlength') || ($attribute === 'size')) && !self::takes_text_length($type)) {
                    continue;
                }

                // If this is a boolean attribute then prepare attribute html
                // without the equal sign and quote value (e.g. <input required>).
                if (is_bool($value)) {
                    if ($value) {
                        $new_attribute_html = ' ' . h($attribute);
                    } else {
                        $new_attribute_html = '';
                    }

                // Otherwise, this is not a boolean attribute, so prepare attribute html
                // with the equal sign and quote value (e.g. <input class="example">).
                } else {

                    // if this field is a credit card number field and encryption is enabled, then decrypt value
                    if (($attribute == 'value') && ($name == 'card_number')) {
                        $value = self::card_number_opened($value);
                    }

                    $new_attribute_html = ' ' . h($attribute) . '="' . h($value) . '"';
                }

                // If the attribute exists in the tag already, then replace it.
                if (preg_match('/\s' . preg_quote($attribute) . '(=".*?")?/is', $new_tag, $attribute_match)) {
                    $old_attribute_html = $attribute_match[0];
                    $new_tag = str_replace($old_attribute_html, $new_attribute_html, $new_tag);
                 
                // Otherwise the attribute does not exist, so add it to the end of the tag.
                } else {
                    $new_tag = str_replace('>', $new_attribute_html . '>', $new_tag);
                }
            }

            $new_tag = $this->add_error_style_to_tag($name, $new_tag);

            $filled .= substr($content, $filled_to, $old_offset - $filled_to) . $new_tag;
            $filled_to = $old_offset + strlen($old_tag);
        }

        $content = $filled . substr($content, $filled_to);

        preg_match_all('/(<select\s.*?>).*?<\/select>/is', $content, $select_matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $filled = '';
        $filled_to = 0;

        foreach ($select_matches as $select_match) {
            list($old_tag, $old_offset) = $select_match[0];
            $old_start_tag = $select_match[1][0];

            $new_tag = $old_start_tag;

            // Not every input tag has a name attribute, in which case there is no match here.
            preg_match('/\sname="(.*?)"/is', $new_tag, $name_match);
            $name = isset($name_match[1]) ? trim($name_match[1]) : '';

            // If the field has brackets on the end of the name, then remove them.
            // If a pick list supports multi-selection, then it has brackets in the name.
            if (mb_substr($name, -2) == '[]') {
                $name = mb_substr($name, 0, -2);
            }

            $field = $this->get_field($name);

            // If we don't have any info for this field,
            // then just ignore this field and continue to the next one.
            if (!$field) {
                continue;
            }

            // Remember the selected value and then remove the value attribute
            // because we don't want to add a value attribute to the select tag
            // like we do for text fields.

            if (isset($field['value'])) {
                $set_value = $field['value'];
                unset($field['value']);

            } else {
                unset($set_value);
            }

            // Check if 'options' key exists before accessing it
            if (isset($field['options'])) {
                // Remember the options and then remove the options attribute
                // because we don't want to add an options attribute to the select tag.
                $options = $field['options'];
                unset($field['options']);
            } else {
                // If 'options' is not set, default to an empty array
                $options = array();
            }

            foreach ($field as $attribute => $value) {
                if ($attribute == 'error' || $attribute == 'error_message') {
                    continue;
                }

                // If this is a boolean attribute then prepare attribute html
                // without the equal sign and quote value (e.g. <select required>).
                if (is_bool($value)) {
                    if ($value) {
                        $new_attribute_html = ' ' . h($attribute);
                    } else {
                        $new_attribute_html = '';
                    }

                // Otherwise, this is not a boolean attribute, so prepare attribute html
                // with the equal sign and quote value (e.g. <select class="example">).
                } else {
                    $new_attribute_html = ' ' . h($attribute) . '="' . h($value) . '"';
                }

                // If the attribute exists in the tag already, then replace it.
                if (preg_match('/\s' . preg_quote($attribute) . '(=".*?")?/is', $new_tag, $attribute_match)) {
                    $old_attribute_html = $attribute_match[0];
                    $new_tag = str_replace($old_attribute_html, $new_attribute_html, $new_tag);
                 
                // Otherwise the attribute does not exist, so add it to the end of the tag.
                } else {
                    $new_tag = str_replace('>', $new_attribute_html . '>', $new_tag);
                }
            }

            $options_html = '';

            if (is_array($options)) {
                foreach ($options as $option_name => $option_value) {
                    // if the option is a starting optgroup, then prepare starting optgroup
                    if ($option_value == '<optgroup>') {
                        $options_html .= '<optgroup label="' . $this->option_text($option_name) . '">';
                        
                    // else if option is an ending optgroup, then prepare ending optgroup
                    } elseif ($option_value == '</optgroup>') {
                        $options_html .= '</optgroup>';
                        
                    // else option is a standard option, so prepare standard option
                    } else {
                        // A value may come raw or escaped (option_text()). An
                        // option that asks for it ('escape' => true) has a raw
                        // value: every character of it is then escaped.
                        $escape_value = false;

                        // If option value is an array, then attributes were passed in an array, so deal with them.
                        if (is_array($option_value)) {
                            // If there is a label in the array, then use that for the option name.
                            // We sometimes pass the label in the array instead of the key in cases where there may be multiple options
                            // with the same label/name. This can happen if there are multiple product groups with the same name.
                            if (isset($option_value['label'])) {
                                $option_name = $option_value['label'];
                            }

                            $default_selected = isset($option_value['default_selected']) ? $option_value['default_selected'] : 0;
                            $escape_value = !empty($option_value['escape']);
                            $option_value = $option_value['value'];
                            
                        // else option value is not an array, so default selected values were not passed
                        } else {
                            $default_selected = 0;
                        }
                        // if $set_value is not set,set it empty for php warnings
                        if(!isset($set_value)){
                            $set_value = '';
                        }
                        if (
                            ($set_value == $option_value)
                            ||
                            (
                                is_array($set_value)
                                && in_array($option_value, $set_value)
                            )
                        ) {
                            $selected = ' selected';

                        } else {
                            $selected = '';
                        }
                        
                        $options_html .= '<option value="' . ($escape_value ? h((string) $option_value) : $this->option_text($option_value)) . '"' . $selected . '>' . $this->option_text($option_name) . '</option>';
                    }
                }
            }

            $new_tag = $this->add_error_style_to_tag($name, $new_tag);

            $filled .= substr($content, $filled_to, $old_offset - $filled_to) . $new_tag . $options_html . '</select>';
            $filled_to = $old_offset + strlen($old_tag);
        }

        $content = $filled . substr($content, $filled_to);

        preg_match_all('/(<textarea\s.*?>)(.*?)<\/textarea>/is', $content, $textarea_matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $filled = '';
        $filled_to = 0;

        foreach ($textarea_matches as $textarea_match) {
            list($old_tag, $old_offset) = $textarea_match[0];
            $old_start_tag = $textarea_match[1][0];
            $old_content = $textarea_match[2][0];

            $new_tag = $old_start_tag;

            // Not every input tag has a name attribute, in which case there is no match here.
            preg_match('/\sname="(.*?)"/is', $new_tag, $name_match);
            $name = isset($name_match[1]) ? trim($name_match[1]) : '';

            $field = $this->get_field($name);

            // If we don't have any info for this field,
            // then just ignore this field and continue to the next one.
            if (!$field) {
                continue;
            }

            // Remember the stored value and then remove the value attribute
            // because we don't want to add a value attribute to the textarea tag
            // like we do for text fields.

            if (isset($field['value'])) {
                $set_value = $field['value'];
                unset($field['value']);

            } else {
                unset($set_value);
            }

            foreach ($field as $attribute => $value) {
                if ($attribute == 'error' || $attribute == 'error_message') {
                    continue;
                }
                
                // If this is a boolean attribute then prepare attribute html
                // without the equal sign and quote value (e.g. <textarea required>).
                if (is_bool($value)) {
                    if ($value) {
                        $new_attribute_html = ' ' . h($attribute);
                    } else {
                        $new_attribute_html = '';
                    }

                // Otherwise, this is not a boolean attribute, so prepare attribute html
                // with the equal sign and quote value (e.g. <textarea class="example">).
                } else {
                    $new_attribute_html = ' ' . h($attribute) . '="' . h($value) . '"';
                }

                // If the attribute exists in the tag already, then replace it.
                if (preg_match('/\s' . preg_quote($attribute) . '(=".*?")?/is', $new_tag, $attribute_match)) {
                    $old_attribute_html = $attribute_match[0];
                    $new_tag = str_replace($old_attribute_html, $new_attribute_html, $new_tag);
                 
                // Otherwise the attribute does not exist, so add it to the end of the tag.
                } else {
                    $new_tag = str_replace('>', $new_attribute_html . '>', $new_tag);
                }
            }

            $new_tag = $this->add_error_style_to_tag($name, $new_tag);

            // If there was a value set for this field in the session, then use for the content.
            // A value sent as an array (?name[]=x) counts as not given, so the textarea keeps
            // the content it was written with: h() refused the array with an error page.
            if (isset($set_value) && !is_array($set_value)) {
                $new_content = h($set_value);
            } else {
                $new_content = $old_content;
            }

            $filled .= substr($content, $filled_to, $old_offset - $filled_to) . $new_tag . $new_content . '</textarea>';
            $filled_to = $old_offset + strlen($old_tag);
        }

        $content = $filled . substr($content, $filled_to);

        // If a form id was passed, then inject the update content for just that one form
        // into the original full content.
        if ($form_id) {
            $content = str_replace($old_form_content, $content, $full_content);
        }

        return $content;
    }

    // Used in order to determine if values should be prefilled in a form
    // that has not been submitted by the visitor yet.
    
    function is_empty() {
        if (isset($_SESSION['software']['liveforms'][$this->form][$this->index])) {
            return false;
        } else {
            return true;
        }
    }

    // Check if we should prefill form or not.  We consider that the form should be prefilled, if 
    // add_fields_to_session has not not been called yet. We initially added is_empty function above
    // to accomplish this but that function has issues where if a notice is added then the form is
    // considered to be not empty, however this creates issues, because we still want to prefill
    // fields. We should eventually remove is_empty function above.

    function prefill() {

        // If the prefill value has not been set or it is true, then return true.
        if (
            !isset($_SESSION['software']['liveforms'][$this->form][$this->index]['__prefill'])
            or $_SESSION['software']['liveforms'][$this->form][$this->index]['__prefill']
        ) {
            return true;

        // Otherwise add_fields_to_session has set it to false, so return false.
        } else {
            return false;
        }
    }
}