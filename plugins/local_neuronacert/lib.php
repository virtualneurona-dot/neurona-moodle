<?php
defined('MOODLE_INTERNAL') || die();

/** Serves the PDFs (owner or managers) and the images of the templates (managers). */
function local_neuronacert_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    if ($context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }
    require_login(null, false);
    $itemid = (int) array_shift($args);
    $manage = has_capability('local/neuronacert:manage', $context);
    if ($filearea === 'pdf') {
        $rec = $DB->get_record('local_neuronacert_issue', ['id' => $itemid]);
        if (!$rec || (!$manage && ($rec->userid != $USER->id || $rec->revoked))) {
            return false;
        }
    } else if (!$manage || !in_array($filearea, ['inbox', 'background', 'logo', 'sign1', 'sign2'], true)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_neuronacert', $filearea, $itemid, '/', (string) array_pop($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
}

/** "My certificates" in the profile page. */
function local_neuronacert_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if (isguestuser($user) || (!$iscurrentuser && !has_capability('local/neuronacert:manage', context_system::instance()))) {
        return;
    }
    $url = new moodle_url('/local/neuronacert/mine.php', $iscurrentuser ? [] : ['userid' => $user->id]);
    $tree->add_node(new \core_user\output\myprofile\node('miscellaneous', 'local_neuronacert',
        get_string($iscurrentuser ? 'mycertificates' : 'certificates', 'local_neuronacert'), null, $url));
}
