<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $c = 'local_neuronadash';
    $ADMIN->add('reports', new admin_externalpage(
        $c,
        get_string('pluginname', $c),
        new moodle_url('/local/neuronadash/index.php'),
        'local/neuronadash:viewsite'
    ));

    $settings = new admin_settingpage('local_neuronadash_settings', get_string('settingspage', $c));
    $check = function(string $name, int $default = 1) use ($settings, $c) {
        $settings->add(new admin_setting_configcheckbox("$c/$name", get_string($name, $c), get_string($name . '_desc', $c), $default));
    };

    $settings->add(new admin_setting_heading("$c/h_look", get_string('h_look', $c), ''));
    $settings->add(new admin_setting_configtext("$c/dashtitle", get_string('dashtitle', $c), get_string('dashtitle_desc', $c), '', PARAM_TEXT));
    $settings->add(new admin_setting_configselect("$c/palette", get_string('palette', $c), get_string('palette_desc', $c), 'blue', [
        'blue' => get_string('palette_blue', $c), 'turquoise' => get_string('palette_turquoise', $c),
        'sky' => get_string('palette_sky', $c), 'violet' => get_string('palette_violet', $c),
        'theme' => get_string('palette_theme', $c),
    ]));
    foreach (['color1', 'color2', 'color3', 'color4'] as $name) {
        $settings->add(new admin_setting_configcolourpicker("$c/$name", get_string($name, $c), get_string($name . '_desc', $c), ''));
    }
    $check('sitelogo');
    $settings->add(new admin_setting_configselect("$c/creditposition", get_string('creditposition', $c), get_string('creditposition_desc', $c), 'br', [
        'br' => get_string('credit_br', $c), 'bl' => get_string('credit_bl', $c), 'tr' => get_string('credit_tr', $c),
    ]));

    $settings->add(new admin_setting_heading("$c/h_sections", get_string('h_sections', $c), ''));
    $check('menulink');
    $check('enablemanage');
    $check('requireid', 0);
    $check('enableattendance');
    $check('enablecalendar');
    $check('enablededication');

    $settings->add(new admin_setting_heading("$c/h_data", get_string('h_data', $c), ''));
    $settings->add(new admin_setting_configtext("$c/onlineminutes",
        get_string('onlineminutes', $c), get_string('onlineminutes_desc', $c), 5, PARAM_INT));
    $settings->add(new admin_setting_configtext("$c/teacherroles",
        get_string('teacherroles', $c), get_string('teacherroles_desc', $c), 'editingteacher,teacher', PARAM_TEXT));
    $settings->add(new admin_setting_configtext("$c/sessiongap",
        get_string('sessiongap', $c), get_string('sessiongap_desc', $c), 30, PARAM_INT));
    $check('showlocation');
    $check('autogeodb');
    $settings->add(new admin_setting_description("$c/geodbstatus",
        get_string('geodbstatus', $c), \local_neuronadash\local\geodb::status()));

    $ADMIN->add('localplugins', $settings);
}
