<?php
/**
 * Sample PDF of a template.
 */
require(__DIR__ . '/../../config.php');

use local_neuronacert\local\issuer;
use local_neuronacert\local\pdf;
use local_neuronacert\local\template;

require_login(null, false);
require_capability('local/neuronacert:manage', context_system::instance());
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/neuronacert/preview.php'));
$t = template::get(required_param('id', PARAM_INT));
$s = fn($k) => get_string('sample_' . $k, 'local_neuronacert');
$values = ['nombre' => $s('name'), 'apellidos_nombres' => $s('surname'), 'cedula' => '1700000000', 'curso' => $s('course'),
    'horas' => (string) $t->hours, 'modalidad' => get_string('virtual', 'local_neuronacert'), 'enfoque' => $s('approach'),
    'ciudad' => 'Quito', 'fecha_inicio' => issuer::date(time() - 30 * DAYSECS), 'fecha_fin' => issuer::date(time()),
    'fecha_emision' => issuer::longdate(time()), 'nota' => '95%', 'centro' => html_entity_decode(format_string($SITE->fullname), ENT_QUOTES, 'UTF-8'),
    'codigo' => 'MUESTRA'];
$out = pdf::render($t, $values, issuer::verify_url('MUESTRA'));
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="muestra.pdf"');
header('Cache-Control: private, no-store');
echo $out;
