<?php
namespace local_neuronacert\local;

defined('MOODLE_INTERNAL') || die();

use local_neuronadash\local\brand;

/**
 * Draws a certificate from a template and the values to print.
 */
class pdf {

    /** Key => [regular, bold] font files shipped with the plugin, or null for a font of the PDF standard. */
    const FONTS = ['manrope' => 'Manrope', 'dmsans' => 'DM Sans', 'helvetica' => 'Helvetica', 'times' => 'Times'];

    public static function render(\stdClass $t, array $values, string $verifyurl): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        [$pw, $ph] = template::size($t->orientation);
        $pdf = new \pdf($t->orientation, 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('Moodle');
        $pdf->SetTitle(get_string('certificate', 'local_neuronacert') . ' ' . $values['codigo']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetCellPadding(0);
        $pdf->SetAutoPageBreak(false);
        if (in_array($t->font, ['manrope', 'dmsans'], true)) {
            $dir = dirname(__DIR__, 2) . '/fonts/';
            $pdf->AddFont($t->font, '', $dir . $t->font . '.php');
            $pdf->AddFont($t->font, 'B', $dir . $t->font . 'b.php');
        }
        $pdf->AddPage();
        [$main, $dark] = self::colors($t->color);
        $rgb = fn($h) => [hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2))];

        if ($bg = template::image($t->id, 'background')) {
            $pdf->Image('@' . $bg->get_content(), 0, 0, $pw, $ph, '', '', '', false, 300);
        } else {
            self::base_design($pdf, $t->orientation, $rgb($main), $rgb($dark), $rgb(brand::mix($main, '#ffffff', 0.88)));
        }

        foreach ($t->elements as $key => $e) {
            if (!$e['on']) {
                continue;
            }
            [$x, $y, $w] = [$e['x'], $e['y'], $e['w']];
            if ($key === 'qr') {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->write2DBarcode($verifyurl, 'QRCODE,M', $x, $y, $w, $w,
                    ['border' => 0, 'padding' => 1, 'fgcolor' => [20, 24, 32], 'bgcolor' => [255, 255, 255]], 'N');
                continue;
            }
            if ($key === 'logo') {
                self::image($pdf, template::image($t->id, 'logo'), $x, $y, $w, 24, $e['align']);
                continue;
            }
            if ($key === 'sign1' || $key === 'sign2') {
                self::image($pdf, template::image($t->id, $key), $x, $y, $w, 18, 'C');
                $pdf->SetLineStyle(['width' => 0.3, 'color' => $rgb($dark)]);
                $pdf->Line($x, $y + 19, $x + $w, $y + 19);
                $y += 20.5;
            }
            $color = in_array($key, ['title', 'name'], true) ? $rgb($dark) : [47, 54, 66];
            $pdf->SetTextColor(...$color);
            $pdf->SetFont($t->font, $e['bold'] ? 'B' : '', $e['size']);
            $pdf->setCellHeightRatio(1.35);
            if ($key === 'name' || $key === 'title') {
                self::fit($pdf, self::plain($e['text'], $values), $t->font, $e);
            }
            $pdf->writeHTMLCell($w, 0, $x, $y, self::html($e['text'], $values), 0, 1, false, true, $e['align']);
        }
        return $pdf->Output('', 'S');
    }

    /** Colour of the template, or the one of the dashboard. */
    public static function colors(string $color): array {
        if ($color) {
            $main = brand::readable($color);
            return [$main, brand::mix($main, '#000000', 0.38)];
        }
        return array_slice(brand::colors(), 0, 2);
    }

    /** Long names use a smaller size instead of breaking into two lines. */
    protected static function fit(\TCPDF $pdf, string $text, string $font, array $e): void {
        $size = $e['size'];
        while ($size > 10 && $pdf->GetStringWidth($text, $font, $e['bold'] ? 'B' : '', $size) > $e['w'] - 1) {
            $size -= 0.5;
        }
        $pdf->SetFontSize($size);
    }

    protected static function image(\TCPDF $pdf, ?\stored_file $f, float $x, float $y, float $w, float $h, string $align): void {
        if ($f) {
            $pdf->Image('@' . $f->get_content(), $x, $y, $w, $h, '', '', '', false, 300, '', false, false, 0,
                ($align === 'R' ? 'R' : ($align === 'C' ? 'C' : 'L')) . 'M');
        }
    }

    public static function plain(string $text, array $values): string {
        $map = [];
        foreach (template::VARS as $v) {
            $map['{' . $v . '}'] = (string) ($values[$v] ?? '');
        }
        return str_replace('**', '', strtr($text, $map));
    }

    /** Escapes everything, then turns **text** into bold. Variables cannot add markup. */
    protected static function html(string $text, array $values): string {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', s($text));
        $map = [];
        foreach (template::VARS as $v) {
            $map['{' . $v . '}'] = s((string) ($values[$v] ?? ''));
        }
        return nl2br(strtr($text, $map));
    }

    /** Clean design used while the template has no background image. */
    protected static function base_design(\TCPDF $pdf, string $o, array $main, array $dark, array $tint): void {
        [$pw, $ph] = template::size($o);
        if ($o === 'P') {
            $pdf->Rect(0, 0, $pw, 12, 'F', [], $dark);
            $pdf->Rect(0, 12, $pw, 2, 'F', [], $main);
            $pdf->Rect(0, $ph - 8, $pw, 8, 'F', [], $dark);
        } else {
            $pdf->Rect(0, 0, 14, $ph, 'F', [], $dark);
            $pdf->Rect(14, 0, 2.2, $ph, 'F', [], $main);
            $pdf->Polygon([$pw - 78, 0, $pw, 0, $pw, 78], 'F', [], $tint);
            $pdf->Polygon([$pw - 34, 0, $pw, 0, $pw, 34], 'F', [], $main);
        }
    }
}
