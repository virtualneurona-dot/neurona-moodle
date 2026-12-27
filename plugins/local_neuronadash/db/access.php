<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    // See the platform panel: connected users, access log with IP and approximate location.
    'local/neuronadash:viewsite' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
    // Create users, enrol / suspend and duplicate courses from the dashboard.
    'local/neuronadash:manage' => [
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM | RISK_XSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];
