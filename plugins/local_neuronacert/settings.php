<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $c = 'local_neuronacert';
    $settings = new admin_settingpage('local_neuronacert_settings', get_string('pluginname', $c));
    if ($ADMIN->fulltree) {
        $fields = ['idnumber' => get_string('idnumber'), 'username' => get_string('username')];
        foreach ($DB->get_records('user_info_field', null, 'sortorder', 'id, shortname, name') as $f) {
            $fields['profile_' . $f->shortname] = format_string($f->name);
        }
        $settings->add(new admin_setting_configselect("$c/idfield", get_string('idfield', $c), get_string('idfield_desc', $c),
            'idnumber', $fields));
    }
    $ADMIN->add('localplugins', $settings);
}
