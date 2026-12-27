<?php
namespace local_neuronadash\privacy;

defined('MOODLE_INTERNAL') || die();

/**
 * The dashboard only reads data that other components already store; it stores nothing about users.
 */
class provider implements \core_privacy\local\metadata\null_provider {
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}
