<?php
/**
 * Auto-refresh of the "connected users" widget (returns JSON with the rendered HTML).
 */
define('AJAX_SCRIPT', true);
require(__DIR__ . '/../../config.php');

require_login(null, false);
require_sesskey();
require_capability('local/neuronadash:viewsite', context_system::instance());
$PAGE->set_context(context_system::instance());

$dash = new \local_neuronadash\local\dashboard($USER);
$online = $dash->online();
echo json_encode([
    'count' => $online['count'],
    'html' => $OUTPUT->render_from_template('local_neuronadash/online', $online),
]);
