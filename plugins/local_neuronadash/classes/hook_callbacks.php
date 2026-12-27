<?php
namespace local_neuronadash;

defined('MOODLE_INTERNAL') || die();

use local_neuronadash\local\brand;
use local_neuronadash\local\dashboard;

/**
 * Adds the dashboard to the main menu of the site, only for the people who can open it.
 */
class hook_callbacks {

    /**
     * Whether the current user gets the link. Checked at most every 5 minutes per session: this runs on every page.
     */
    public static function show_link(): bool {
        global $USER, $SESSION;
        if (during_initial_install() || !isloggedin() || isguestuser() || !brand::enabled('menulink')) {
            return false;
        }
        $cache = $SESSION->local_neuronadash_access ?? null;
        if (!$cache || $cache['user'] != $USER->id || $cache['time'] < time() - 300) {
            $cache = ['user' => $USER->id, 'time' => time(), 'ok' => (new dashboard($USER))->has_access()];
            $SESSION->local_neuronadash_access = $cache;
        }
        return $cache['ok'];
    }

    public static function primary_extend(\core\hook\navigation\primary_extend $hook): void {
        if (self::show_link()) {
            $hook->get_primaryview()->add(brand::title(), new \moodle_url('/local/neuronadash/index.php'),
                \navigation_node::TYPE_CUSTOM, null, 'local_neuronadash');
        }
    }
}
