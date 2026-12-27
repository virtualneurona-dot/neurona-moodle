<?php
/**
 * Public page: checks whether a certificate is authentic. No login needed.
 */
require(__DIR__ . '/../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing

use local_neuronadash\local\brand;

$code = core_text::strtoupper(trim(optional_param('code', '', PARAM_ALPHANUMEXT)));
$c = 'local_neuronacert';
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/neuronacert/verify.php', $code !== '' ? ['code' => $code] : []));
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('verify', $c));
$PAGE->set_heading(get_string('verify', $c));

$rec = $code !== '' ? $DB->get_record('local_neuronacert_issue', ['code' => $code, 'kind' => 'own']) : null;
$v = $rec ? (json_decode((string) $rec->data, true) ?: []) : [];
// The ID number is public only in part.
$id = (string) ($v['cedula'] ?? '');
$masked = strlen($id) > 5 ? substr($id, 0, 2) . str_repeat('•', strlen($id) - 5) . substr($id, -3) : '';
$row = fn($k, $x) => ['label' => get_string($k, $c), 'value' => $x];
$data = [
    'action' => (new moodle_url('/local/neuronacert/verify.php'))->out(false), 'code' => $code,
    'asked' => $code !== '', 'found' => (bool) $rec, 'valid' => $rec && !$rec->revoked, 'revoked' => $rec && $rec->revoked,
    'rows' => $rec ? array_values(array_filter([
        $row('v_name', $v['nombre'] ?? ''), $row('v_id', $masked), $row('v_course', $v['curso'] ?? ''),
        $row('v_hours', $v['horas'] ?? ''), $row('v_date', $v['fecha_emision'] ?? ''), $row('v_center', $v['centro'] ?? ''),
    ], fn($r) => $r['value'] !== '')) : [],
] + brand::context();
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronacert/verify', $data);
echo $OUTPUT->footer();
