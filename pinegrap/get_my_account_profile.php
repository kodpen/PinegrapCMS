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

function get_my_account_profile($properties = array()) {

    // my_account_profile.php draws this screen with no properties when the
    // site has no My Account Profile page.
    $page_id = $properties['page_id'] ?? 0;

    $layout_type = get_layout_type($page_id);

    // get user information to find contact
    //
    // Nobody is signed in while the search index is updated, and a profile
    // page shown in a system region can be reached without signing in. There
    // is then no user and no contact, so every field starts blank, as it
    // always did.
    //
    // The account is the session's user id, which pg_session_signed_in()
    // checks; the session's username is the one of the sign-in and goes stale
    // when the address (and with it the username) changes on another device.
    $query = "SELECT user_contact, timezone FROM user WHERE user_id = ?";
    $result = db_q($query, array((string) (int) ($_SESSION['sessionuserid'] ?? 0))) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);

    if (is_array($row) == false) {
        $row = array('user_contact' => null, 'timezone' => null);
    }

    $contact_id = $row['user_contact'];
    // An old zone name stays selected as its current option.
    $timezone = pg_timezone_list_value($row['timezone']);

    // get contact information
    $query = "SELECT
                salutation,
                first_name,
                last_name,
                suffix,
                title,
                company,
                business_address_1,
                business_address_2,
                business_city,
                business_state,
                business_zip_code,
                business_phone,
                home_phone,
                mobile_phone,
                business_fax,
                business_country,
                tax_number,
                tax_office
             FROM contacts
             WHERE id = ?";
    $result = db_q($query, array((string) $contact_id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);

    // A user without a contact record (an administrator created in the control
    // panel) has nothing to show yet, so every field starts blank. Null keeps the
    // fields exactly as a missing value always printed them.
    if (is_array($row) == false) {
        $row = array_fill_keys(array(
            'salutation',
            'first_name',
            'last_name',
            'suffix',
            'title',
            'company',
            'business_address_1',
            'business_address_2',
            'business_city',
            'business_state',
            'business_zip_code',
            'business_phone',
            'home_phone',
            'mobile_phone',
            'business_fax',
            'business_country',
            'tax_number',
            'tax_office'), null);
    }

    $salutation = $row['salutation'];
    $first_name = $row['first_name'];
    $last_name = $row['last_name'];
    $suffix = $row['suffix'];
    $company = $row['company'];
    $title = $row['title'];
    $business_address_1 = $row['business_address_1'];
    $business_address_2 = $row['business_address_2'];
    $business_city = $row['business_city'];
    $business_state = $row['business_state'];
    $business_zip_code = $row['business_zip_code'];
    $business_phone = $row['business_phone'];
    $business_fax = $row['business_fax'];
    $business_country = $row['business_country'];
    $home_phone = $row['home_phone'];
    $mobile_phone = $row['mobile_phone'];
    $tax_number   = $row['tax_number'];
    $tax_office   = $row['tax_office'];

    $form = new liveform('my_account_profile');

    $show_timezone = false;
    $timezone_options = array();

    // If this PHP version supports user timezones then output timezone row.
    if (version_compare(PHP_VERSION, '5.2.0', '>=')) {

        $show_timezone = true;

        $timezones = get_timezones();

        $timezone_options = array();

        // Get the site's time zone.
        if (TIMEZONE != '') {
            $site_timezone = TIMEZONE;
        } else {
            $site_timezone = SERVER_TIMEZONE;
        }

        // Check to see if the site's timezone is one of the timezones in our pick list
        // and get the label if it exists.
        $site_timezone_label = array_search(pg_timezone_list_value($site_timezone), $timezones);

        // If a label could not be found then just use the actual site's timezone for the label.
        if (!$site_timezone_label) {
            $site_timezone_label = $site_timezone;
        }

        $timezone_options[lang('Default') . ': ' . h($site_timezone_label)] = '';

        $timezone_options = array_merge($timezone_options, $timezones);
    }

    // if form has not been submitted yet, then populate fields with data
    if ($form->field_in_session('salutation') == false) {
        $form->assign_field_value('salutation', $salutation);
        $form->assign_field_value('first_name', $first_name);
        $form->assign_field_value('last_name', $last_name);
        $form->assign_field_value('suffix', $suffix);
        $form->assign_field_value('company', $company);
        $form->assign_field_value('business_address_1', $business_address_1);
        $form->assign_field_value('business_address_2', $business_address_2);
        $form->assign_field_value('business_city', $business_city);
        $form->assign_field_value('business_state', $business_state);
        $form->assign_field_value('business_zip_code', $business_zip_code);
        $form->assign_field_value('business_phone', $business_phone);
        $form->assign_field_value('business_fax', $business_fax);
        $form->assign_field_value('business_country', $business_country);
        $form->assign_field_value('title', $title);
        $form->assign_field_value('home_phone', $home_phone);
        $form->assign_field_value('mobile_phone', $mobile_phone);
        $form->assign_field_value('tax_number', $tax_number);
        $form->assign_field_value('tax_office', $tax_office);

        // if country is blank, set default country
        if (!$form->get_field_value('business_country')) {
            $query = "SELECT code FROM countries WHERE default_selected = 1";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            // if a default country was found, set default country
            if (mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
                $form->assign_field_value('business_country', $row['code']);
            }
        }

        // If we are going to show timezone field then populate timezone field.
        if ($show_timezone) {
            $form->assign_field_value('timezone', $timezone);
        }
    }

    $system = '';

    // set blank to be the first option of the county selection drop-down
    $business_country_options[''] = '';

    // get countries for country selection
    $countries = db_items("SELECT name, code, zip_code_required AS zip FROM countries ORDER BY name", 'code');

    // Named and ordered in the site's language (pg_geo_country_label()); two
    // rows that share a label (a duplicate code in the data) keep both options.
    $country_labels = array();

    foreach ($countries as $country) {
        $country_labels[] = array('code' => $country['code'], 'label' => pg_geo_country_label($country['name'], $country['code']));
    }

    foreach (pg_geo_sort_by_label($country_labels) as $country) {
        $label = isset($business_country_options[$country['label']]) ? $country['label'] . ' (' . $country['code'] . ')' : $country['label'];
        $business_country_options[$label] = $country['code'];
    }

    $states = pg_state_rows();

    // Loop through the states in order to add them to countries,
    // so that we can pass them to the init_country() JS function.
    foreach ($states as $state) {
        $countries[$state['country_code']]['states'][] = array(
            'name' => $state['name'],
            'code' => $state['code']);
    }

    $system .=
        '<script>
            software.countries = ' . encode_json($countries) . ';
            software.init_country({
                country_id: "business_country",
                state_text_box_id: "business_state_text_box",
                state_pick_list_id: "business_state_pick_list",
                zip_code_id: "business_zip_code"' . pg_address_labels_init_props('business_city') . '});
        </script>';

    // If the layout type is system or if there is no my account profile page,
    // and therefore no layout setting, then use system layout.
    if ($layout_type == 'system' || !$layout_type) {

        $output_timezone_row = '';

        // If we are going to show timezone field, then show it.
        if ($show_timezone) {
            $output_timezone_row =
                '<tr>
                    <td>' . lang('Timezone') . '</td>
                    <td>' . $form->output_field(array('type' => 'select', 'name' => 'timezone', 'options' => $timezone_options, 'class' => 'software_select')) . '</td>
                </tr>';
        }

        $output = '';

        // Messages, not only errors: a provider connected from the
        // sign-in section below comes back with its notice.
        $output .=
            $form->get_messages() . '
            <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/my_account_profile.php" method="post" class="software">
                ' . get_token_field() . '
                <table style="margin-bottom: 15px">
                    <tr>
                        <td style="width: 50%; vertical-align: top; padding-right: 20px">       
                            <div class="contact" style="margin-bottom:2em;">
                                <div class="heading" style="margin-bottom: 10px">' . lang('Contact Information') . '</div>
                                <table class="data">
                                    <tr>
                                        <td>' . lang('Salutation') . '</td>
                                        <td>' . $form->output_field(array('type'=>'select', 'name'=>'salutation', 'options'=>get_salutation_options(), 'class'=>'software_select')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('First Name') . '*</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'first_name', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Last Name') . '*</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'last_name', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Suffix') . '</td>
                                        <td>' . $form->output_field(array('type'=>'select', 'name'=>'suffix', 'options'=>get_suffix_options(), 'class'=>'software_select')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Title') . '</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'title', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Main Phone') . '</td>
                                        <td>' . $form->output_field(array('type'=>'tel', 'name'=>'business_phone', 'autocomplete'=>'tel', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Mobile Phone') . '&nbsp;</td>
                                        <td>' . $form->output_field(array('type'=>'tel', 'name'=>'mobile_phone', 'autocomplete'=>'tel', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Home Phone') . '</td>
                                        <td>' . $form->output_field(array('type'=>'tel', 'name'=>'home_phone', 'autocomplete'=>'tel', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>                                <tr>
                                        <td>' . lang('Fax') . '</td>
                                        <td>' . $form->output_field(array('type'=>'tel', 'name'=>'business_fax', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . h(pg_vat_tax_number_label()) . '</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'tax_number', 'maxlength'=>(string) pg_vat_tax_number_width(pg_erp_store_country()), 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Tax Office') . '</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'tax_office', 'maxlength'=>'100', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                </table>
                            </div>
                            <div class="billing" style="margin-bottom: 1em">
                                <div class="heading" style="margin-bottom: 10px">' . lang('Billing / Mailing Address') . '</div>
                                <table class="data">
                                    <tr>
                                        <td>' . lang('Organization') . '</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'company', 'maxlength'=>pg_contact_company_length(), 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Address') . '</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'business_address_1', 'maxlength'=>pg_address_line_length(), 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td></td>
                                        <td>' . $form->output_field(array('type'=>'text', 'name'=>'business_address_2', 'maxlength'=>pg_address_line_length(), 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td><label for="business_city">' . lang('City') . '</label></td>
                                        <td>' . $form->output_field(array('type'=>'text', 'id'=>'business_city', 'name'=>'business_city', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Country') . '</td>
                                        <td>' . $form->output_field(array('type'=>'select', 'name'=>'business_country', 'id'=>'business_country', 'options'=>$business_country_options, 'class'=>'software_select')) . '</td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="business_state_text_box">
                                                ' . lang('State / Province') . '
                                            </label>

                                            <label for="business_state_pick_list" style="display: none">
                                                ' . lang('State / Province') . '
                                            </label>
                                        </td>
                                        <td>' .
                                            $form->output_field(array('type'=>'text', 'id'=> 'business_state_text_box', 'name'=> 'business_state', 'maxlength'=>'50', 'class'=>'software_input_text')) .

                                            $form->output_field(array('type'=>'select', 'id'=> 'business_state_pick_list', 'name'=> 'business_state', 'class'=>'software_select')) . '
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Zip / Postal Code') . '&nbsp;</td>
                                        <td>' . $form->output_field(array('type'=>'text', 'id' => 'business_zip_code', 'name'=>'business_zip_code', 'maxlength'=>'50', 'class'=>'software_input_text')) . '</td>
                                    </tr>
                                    ' . $output_timezone_row . '
                                </table>
                            </div>
                        </td>
                    </tr>
                </table>
                <input type="submit" name="submit" value="' . h(lang('Update')) . '" class="software_input_submit_primary update_button" />&nbsp;&nbsp;&nbsp;<input type="button" name="cancel" value="' . h(lang('Cancel')) . '" onclick="javascript:window.location.href=\'' . h(escape_javascript(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY))) . '\'" class="software_input_submit_secondary cancel_button">
                ' . $system . '
            </form>' . pg_account_security_section();

    // Otherwise the layout is custom.
    } else {

        $attributes =
            'action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/my_account_profile.php" ' .
            'method="post"';

        $form->set('salutation', 'options', get_salutation_options());

        $form->set('first_name', 'maxlength', 50);
        $form->set('first_name', 'required', true);

        $form->set('last_name', 'maxlength', 50);
        $form->set('last_name', 'required', true);

        $form->set('suffix', 'options', get_suffix_options());

        $form->set('title', 'maxlength', 50);

        $form->set('business_phone', 'maxlength', 50);
        $form->set('business_phone', 'autocomplete', 'tel');
        $form->set('mobile_phone', 'maxlength', 50);
        $form->set('mobile_phone', 'autocomplete', 'tel');
        $form->set('home_phone', 'maxlength', 50);
        $form->set('home_phone', 'autocomplete', 'tel');
        $form->set('business_fax', 'maxlength', 50);

        $form->set('company', 'maxlength', pg_contact_company_length());

        $form->set('business_address_1', 'maxlength', pg_address_line_length());
        $form->set('business_address_2', 'maxlength', pg_address_line_length());

        $form->set('business_city', 'maxlength', 50);

        $form->set('business_state', 'maxlength', 50);

        $form->set('business_zip_code', 'maxlength', pg_contact_postcode_length());

        $form->set('business_country', 'options', $business_country_options);

        $form->set('timezone', 'options', $timezone_options);

        $form->set('tax_number', 'maxlength', pg_vat_tax_number_width(pg_erp_store_country()));
        $form->set('tax_office', 'maxlength', 100);

        $system .= get_token_field();

        $account_security = pg_account_security_section();

        $output = render_layout(array(
            'page_id' => $page_id,
            'messages' => $form->get_messages(),
            'form' => $form,
            'attributes' => $attributes,
            'timezone' => $show_timezone,
            'tax_number' => true,
            'tax_office' => true,
            'system' => $system,
            // The system screen appends this after its form; a custom layout
            // has to be able to print it too, or the member's own "sign out of
            // all devices" and "disconnect Google" controls exist only on the
            // default design.
            'account_security' => $account_security,
            'my_account_url' => pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));

        $output = $form->prepare($output);

        // A layout written before the section existed does not print
        // $account_security; the member's own sign-out, Google and two-step
        // controls must still be reachable, so the section follows the
        // layout then.
        if (($account_security !== '') && (strpos($output, 'pg-account-security') === false)) {
            $output .= $account_security;
        }

    }    
        
    $form->remove_form();

    return $output;
}