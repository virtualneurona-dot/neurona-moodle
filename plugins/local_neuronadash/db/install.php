<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_neuronadash_install() {
    // Download the location database on the next cron run, so nobody has to upload anything.
    \core\task\manager::queue_adhoc_task(new \local_neuronadash\task\download_geodb(), true);
    return true;
}
