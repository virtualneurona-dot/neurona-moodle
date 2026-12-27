<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_neuronadash_uninstall() {
    global $CFG;
    // Remove the downloaded location database (about 120 MB).
    remove_dir($CFG->dataroot . '/local_neuronadash');
    return true;
}
