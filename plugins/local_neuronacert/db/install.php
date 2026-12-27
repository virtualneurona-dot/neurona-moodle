<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_neuronacert_install() {
    \local_neuronacert\local\template::create(get_string('tpl_default', 'local_neuronacert'), 'P');
    \local_neuronacert\local\template::create(get_string('tpl_defaultl', 'local_neuronacert'), 'L');
    return true;
}
