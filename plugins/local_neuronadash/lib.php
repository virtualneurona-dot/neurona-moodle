<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Navigation block entry, for themes that do not show the standard main menu (Classic, Adaptable...).
 */
function local_neuronadash_extend_navigation(global_navigation $navigation) {
    if (!\local_neuronadash\hook_callbacks::show_link()) {
        return;
    }
    $navigation->add(\local_neuronadash\local\brand::title(), new moodle_url('/local/neuronadash/index.php'),
        navigation_node::TYPE_CUSTOM, null, 'local_neuronadash', new pix_icon('i/report', ''));
}

/**
 * People without an identity document are taken to the form that asks for it, on whatever page they open.
 */
function local_neuronadash_after_require_login($courseorid = null, $autologinguest = null, $cm = null,
        $setwantsurltome = null, $preventredirect = null) {
    global $SCRIPT, $SESSION, $USER;
    if ($preventredirect || CLI_SCRIPT || AJAX_SCRIPT || WS_SERVER || (defined('NO_DEBUG_DISPLAY') && NO_DEBUG_DISPLAY)) {
        return;
    }
    if (!\local_neuronadash\local\iddoc::pending() || get_user_preferences('auth_forcepasswordchange')) {
        return;
    }
    // Pages the person needs before or instead of the form.
    foreach (['/local/neuronadash/document.php', '/login/', '/user/policy.php', '/admin/tool/policy/', '/admin/tool/mfa/'] as $path) {
        if (strpos((string) $SCRIPT, $path) === 0) {
            return;
        }
    }
    if (empty($SESSION->local_neuronadash_next) && !data_submitted()) {
        $SESSION->local_neuronadash_next = qualified_me();
    }
    redirect(new moodle_url('/local/neuronadash/document.php'));
}
