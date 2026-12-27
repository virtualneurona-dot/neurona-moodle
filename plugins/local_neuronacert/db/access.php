<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    // Templates, settings, issuing, uploading and revoking.
    'local/neuronacert:manage' => [
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];
