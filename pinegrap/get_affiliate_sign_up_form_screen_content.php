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

function get_affiliate_sign_up_form_screen_content($properties)
{
    $current_page_id = $properties['current_page_id'];
    $terms_page_id = $properties['terms_page_id'];
    $terms_page_name = get_page_name($terms_page_id);
    $submit_button_label = $properties['submit_button_label'];
    $next_page_id = $properties['next_page_id'];

    include_once('liveform.class.php');
    $liveform = new liveform('affiliate_sign_up_form');
    
    // get user information to find contact
    //
    // Nobody is signed in while the search index is updated, or when a visitor
    // who has not signed in opens the page. There is then no user and no
    // contact, so every field starts blank, as it always did. The account is
    // found by the session's user id: the session's username is a copy taken
    // at sign-in that a rename in another browser leaves stale.
    $query = "SELECT user_id, user_email, user_contact FROM user WHERE user_id = ?";
    $result = db_q($query, array((string) pg_session_user_id($_SESSION))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    if (is_array($row) == false) {
        $row = array('user_id' => null, 'user_contact' => null);
    }

    $user_id = $row['user_id'];
    $contact_id = $row['user_contact'];

    // get contact information
    $query = "SELECT
                first_name,
                last_name,
                business_address_1,
                business_address_2,
                business_city,
                business_state,
                business_zip_code,
                business_country,
                business_phone,
                business_fax,
                email_address,
                affiliate_name,
                company,
                website,
                affiliate_code,
                affiliate_approved
             FROM contacts
             WHERE id = ?";
    $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // A user without a contact record (an administrator created in the control
    // panel) has nothing to prefill, so every field starts blank. Null keeps the
    // fields exactly as a missing value always printed them.
    if (is_array($row) == false) {
        $row = array_fill_keys(array(
            'first_name',
            'last_name',
            'business_address_1',
            'business_address_2',
            'business_city',
            'business_state',
            'business_zip_code',
            'business_country',
            'business_phone',
            'business_fax',
            'email_address',
            'affiliate_name',
            'company',
            'website',
            'affiliate_code',
            'affiliate_approved'), null);
    }

    $row['affiliate_earned'] = pg_aff_code_earned($row['affiliate_code']);

    // An application that waits is told so, unless a refused send is, and its
    // button changes it.
    $waiting = pg_aff_is_waiting($row);
    $output_waiting = '';

    if ($waiting) {
        $submit_button_label = lang('Update application');

        if ($liveform->check_form_errors() == false) {
            $waiting_form = new liveform('affiliate_sign_up_waiting');
            $waiting_form->add_notice(pg_aff_waiting_notice());
            $output_waiting = $waiting_form->output_notices();
            $waiting_form->remove();
        }
    }

    // if form has not been submitted yet, then populate fields with data
    if ($liveform->field_in_session('submit') == false) {
        // assign form values
        $liveform->assign_field_value('first_name', $row['first_name']);
        $liveform->assign_field_value('last_name', $row['last_name']);
        $liveform->assign_field_value('address_1', $row['business_address_1']);
        $liveform->assign_field_value('address_2', $row['business_address_2']);
        $liveform->assign_field_value('city', $row['business_city']);
        $liveform->assign_field_value('state', $row['business_state']);
        $liveform->assign_field_value('zip_code', $row['business_zip_code']);
        $liveform->assign_field_value('country', $row['business_country']);
        $liveform->assign_field_value('phone_number', $row['business_phone']);
        $liveform->assign_field_value('fax_number', $row['business_fax']);
        $liveform->assign_field_value('email_address', $row['email_address']);
        $liveform->assign_field_value('affiliate_name', pg_aff_name_box($row['affiliate_name'], $row['company']));
        // The box opens with the stored code (pg_aff_kept_code()).
        $liveform->assign_field_value('affiliate_code', pg_aff_kept_code('', $row['affiliate_code'], $row['affiliate_approved'], $row['affiliate_earned']));
        
        // Never a bare scheme: the box is a URL box, and the browser refuses to
        // send a form that holds one.
        $liveform->assign_field_value('affiliate_website', pg_aff_website_box($row['website']));
    }

    // if country is blank, set default country
    if (!$liveform->get_field_value('country')) {
        $query = "SELECT code FROM countries WHERE default_selected = 1";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        // if a default country was found, set default country
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $liveform->assign_field_value('country', $row['code']);
        }
    }

    $system = '';
    
    // set blank to be the first option of the country selection drop-down
    $country_options[''] = '';

    // get countries for country selection
    $countries =
        db_items("SELECT name, code, zip_code_required AS zip FROM countries ORDER BY name",
            'code');

    foreach ($countries as $country) {
        $country_options[$country['name']] = $country['code'];
    }

    $states = db_items(
        "SELECT
            states.name,
            states.code,
            countries.code AS country_code
        FROM states
        LEFT JOIN countries ON countries.id = states.country_id
        ORDER BY states.name");

    // Loop through the states in order to add them to countries.
    foreach ($states as $state) {
        $countries[$state['country_code']]['states'][] = array(
            'name' => $state['name'],
            'code' => $state['code']);
    }

    $system .=
        '<script>
            software.countries = ' . encode_json($countries) . ';
            software.init_country({
                country_id: "country",
                state_text_box_id: "state_text_box",
                state_pick_list_id: "state_pick_list",
                zip_code_id: "zip_code"' . pg_address_labels_init_props('city') . '});
        </script>';

    $output_terms = '';

    // if a terms page is selected for this page then prepare output for terms checkbox
    if ($terms_page_name) {
        $output_terms = '<div style="margin-bottom: 15px">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'terms_and_conditions', 'name'=>'terms_and_conditions', 'class'=>'software_input_checkbox')) . '<label for="terms_and_conditions"> ' . lang(array('string' => 'I agree to the {var:1}.', 'vars' => '<a href="' . OUTPUT_PATH . $terms_page_name . '" target="_blank">' . lang('terms and conditions') . '</a>')) . '</label></div>';
    }
    
    // if a submit button label was entered for the page, then use that
    if ($submit_button_label) {
        $output_submit_button_label = h($submit_button_label);
    
    // else a submit button label could not be found, so use a default label
    } else {
        $output_submit_button_label = h(lang('Sign Up'));
    }
    
    // we are limiting the affiliate code to 50 characters because the key code database field only supports 50 characters (group offer feature will put affiliate code in key code)

    $output =
        $liveform->output_errors() . $output_waiting . '
        <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/affiliate_sign_up_form.php" method="post">
            ' . get_token_field() . '
            <input type="hidden" name="current_page_id" value="' . $current_page_id . '" />
            <input type="hidden" name="next_page_id" value="' . $next_page_id . '" />
            <table style="margin-bottom: 15px">
                <tr>
                    <td>' . lang('First Name') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'first_name', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Last Name') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'last_name', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Address 1') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'address_1', 'maxlength'=>pg_address_line_length(), 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Address 2') . '</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'address_2', 'maxlength'=>pg_address_line_length(), 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td><label for="city">' . lang('City') . '*</label></td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'id'=>'city', 'name'=>'city', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Country') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'select', 'name'=>'country', 'id'=>'country', 'options'=>$country_options, 'class'=>'software_select')) . '</td>
                </tr>
                <tr>
                    <td>
                        <label for="state_text_box">
                            ' . lang('State / Province') . '
                        </label>

                        <label for="state_pick_list" style="display: none">
                            ' . lang('State / Province') . '*
                        </label>
                    </td>
                    <td>' .
                        $liveform->output_field(array('type'=>'text', 'id'=> 'state_text_box', 'name'=> 'state', 'maxlength'=>'50', 'class'=>'software_input_text')) .

                        $liveform->output_field(array('type'=>'select', 'id'=> 'state_pick_list', 'name'=> 'state', 'class'=>'software_select')) . '
                    </td>
                </tr>
                <tr>
                    <td>' . lang('Zip / Postal Code') . '<span id="zip_code_required" style="display: none">*</span></td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'id' => 'zip_code', 'name'=>'zip_code', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Phone') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'tel', 'name'=>'phone_number', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Fax') . '</td>
                    <td>' . $liveform->output_field(array('type'=>'tel', 'name'=>'fax_number', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Email') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'email', 'name'=>'email_address', 'size'=>'30', 'maxlength'=>'100', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Affiliate / Company Name') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'affiliate_name', 'size'=>'30', 'maxlength'=>'100', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td>' . lang('Affiliate Website') . '</td>
                    <td>' . $liveform->output_field(array('type'=>'url', 'name'=>'affiliate_website', 'size'=>'40', 'maxlength'=>'255', 'class'=>'software_input_text')) . '</td>
                </tr>
                <tr>
                    <td colspan="2">' . lang('Create your own Affiliate Code to share with others.') . '</td>
                </tr>
                <tr>
                    <td>' . lang('Affiliate Code') . '*</td>
                    <td>' . $liveform->output_field(array('type'=>'text', 'name'=>'affiliate_code', 'size'=>'30', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                </tr>
            </table>
            ' . $output_terms . '
            <div style="text-align: left">
                <input type="submit" name="submit" value="' . $output_submit_button_label . '" class="software_input_submit_primary submit_button" />
            </div>
            ' . $system . '
        </form>';

    return $output;
}