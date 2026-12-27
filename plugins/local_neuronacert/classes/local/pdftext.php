<?php
namespace local_neuronacert\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Reads the text of simple PDFs (such as the official certificates) to suggest the student. The file is never changed.
 */
class pdftext {

    const MAXSTREAM = 4194304;

    public static function extract(string $pdf): string {
        $out = '';
        $pos = 0;
        while (preg_match('/stream\r?\n/', $pdf, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $start = $m[0][1] + strlen($m[0][0]);
            $end = strpos($pdf, 'endstream', $start);
            if ($end === false) {
                break;
            }
            $pos = $end + 9;
            $raw = substr($pdf, $start, $end - $start);
            $data = @gzuncompress($raw, self::MAXSTREAM);
            if ($data === false) {
                $data = @gzuncompress(rtrim($raw, "\r\n"), self::MAXSTREAM);
            }
            if ($data === false) {
                $data = $raw;
            }
            if (strpos($data, 'BT') !== false && preg_match('/T[jJ]/', $data)) {
                $out .= self::operators($data) . "\n";
            }
        }
        return trim(preg_replace('/[ \t]+/', ' ', mb_convert_encoding($out, 'UTF-8', 'Windows-1252')));
    }

    protected static function operators(string $s): string {
        $out = '';
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            if ($s[$i] === '(') {
                $depth = 1;
                for ($i++; $i < $n && $depth; $i++) {
                    $c = $s[$i];
                    if ($c === '\\' && $i + 1 < $n) {
                        if (preg_match('/\G[0-7]{1,3}/', $s, $m, 0, $i + 1)) {
                            $out .= chr(octdec($m[0]) & 255);
                            $i += strlen($m[0]);
                        } else {
                            $e = $s[++$i];
                            $out .= ['n' => "\n", 'r' => '', 't' => ' ', "\n" => ''][$e] ?? $e;
                        }
                        continue;
                    }
                    if ($c === '(') {
                        $depth++;
                    } else if ($c === ')') {
                        if (!--$depth) {
                            break;
                        }
                    }
                    $out .= $c;
                }
            } else if ($s[$i] === 'E' && substr($s, $i, 2) === 'ET') {
                $out .= "\n";
            }
        }
        return $out;
    }

    /** Values found in an official certificate. */
    public static function certificate(string $pdf): array {
        $t = self::extract($pdf);
        $flat = preg_replace('/\s+/u', ' ', $t);
        $r = ['cedula' => '', 'holder' => '', 'number' => '', 'hours' => 0];
        if (preg_match('/([\p{Lu} \'.-]{5,120}?)\s*-\s*(\d{10})(?!\d)/u', $flat, $m)) {
            $r['holder'] = trim(preg_replace('/^.*A:\s*/u', '', $m[1]));
            $r['cedula'] = $m[2];
        } else if (preg_match('/(?<!\d)(\d{10})(?!\d)/', $flat, $m)) {
            $r['cedula'] = $m[1];
        }
        if (preg_match('/MDT-OC-\d+/', $flat, $m)) {
            $r['number'] = $m[0];
        }
        if (preg_match('/(\d{1,4})\s*horas/u', $flat, $m)) {
            $r['hours'] = (int) $m[1];
        }
        return $r;
    }
}
