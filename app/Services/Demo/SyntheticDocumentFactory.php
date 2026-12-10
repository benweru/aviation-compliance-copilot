<?php

namespace App\Services\Demo;

use GdImage;
use Illuminate\Support\Carbon;

/**
 * Draws clearly-fake demo documents (PNG) with PHP's GD library.
 * Every value printed is passed in $fields, so the seeder can store the
 * ground truth next to the image ("known fields") for offline mode.
 */
class SyntheticDocumentFactory
{
    private const W = 1000;

    private const H = 1300;

    private GdImage $img;

    public function medicalCertificate(array $f): string
    {
        $this->paper('Medical assessment certificate', 'Class '.$f['medical_class'].' · Form PL/MED/01');

        $rows = [
            'Holder name' => mb_strtoupper($f['holder_name']),
            'Date of birth' => $this->date($f['date_of_birth']),
            'Licence applied for' => 'PPL(A)',
            'Medical class' => 'CLASS '.$f['medical_class'],
            'Date of exam' => $this->date($f['exam_date']),
            'Valid until' => $this->date($f['valid_until']),
            'Limitations' => 'NONE',
            'AME reference' => $f['ame_reference'] ?? 'AME-NBO-117',
        ];
        $y = 300;
        foreach ($rows as $label => $value) {
            $this->text(80, $y, mb_strtoupper($label), 15, '#6B7280');
            $this->text(400, $y, $value, 22, '#1F2937', mono: true);
            imageline($this->img, 80, $y + 22, 920, $y + 22, $this->color('#D9D3C3'));
            $y += 78;
        }

        $this->text(80, $y + 50, 'EXAMINER SIGNATURE', 15, '#6B7280');
        $this->signature(100, $y + 130);
        $this->stamp(760, $y + 110, 'AME');

        return $this->finish();
    }

    public function logbookPage(array $f): string
    {
        $this->paper('Pilot logbook: summary page', 'Holder: '.$f['holder_name']);

        $headers = ['Date', 'Aircraft', 'Route', 'Dual', 'Solo', 'PIC', 'XC'];
        $x = [60, 190, 330, 560, 660, 760, 860];
        foreach ($headers as $i => $h) {
            $this->text($x[$i], 290, mb_strtoupper($h), 14, '#6B7280');
        }

        $y = 335;
        foreach ($f['flights'] as $row) {
            $cells = [$this->date($row['date'], 'd/m/y'), $row['aircraft'], $row['route'],
                $this->num($row['dual']), $this->num($row['solo']), $this->num($row['pic']), $this->num($row['xc'])];
            foreach ($cells as $i => $cell) {
                $this->text($x[$i], $y, $cell, 16, '#1F2937', mono: true);
            }
            imageline($this->img, 60, $y + 14, 940, $y + 14, $this->color('#E5DFCF'));
            $y += 46;
        }

        $y += 30;
        imagefilledrectangle($this->img, 50, $y - 30, 950, $y + 150, $this->color('#F1ECDD'));
        $this->text(70, $y, 'TOTALS CARRIED FORWARD (all pages)', 15, '#6B7280');
        $this->text(70, $y + 50, 'Total flight time', 18, '#1F2937');
        $this->text(330, $y + 50, $this->num($f['total_hours']).' h', 22, '#1F2937', mono: true);
        $this->text(560, $y + 50, 'Pilot in command', 18, '#1F2937');
        $this->text(800, $y + 50, $this->num($f['pic_hours']).' h', 22, '#1F2937', mono: true);
        $this->text(70, $y + 110, 'Solo', 18, '#1F2937');
        $this->text(330, $y + 110, $this->num($f['solo_hours']).' h', 22, '#1F2937', mono: true);
        $this->text(560, $y + 110, 'Solo cross-country', 18, '#1F2937');
        $this->text(800, $y + 110, $this->num($f['cross_country_hours']).' h', 22, '#1F2937', mono: true);

        $this->text(70, $y + 210, 'Instructor endorsement', 15, '#6B7280');
        $this->signature(90, $y + 280);

        return $this->finish();
    }

    public function identityDocument(array $f): string
    {
        $this->img = imagecreatetruecolor(self::W, 640);
        imagefill($this->img, 0, 0, $this->color('#EEF2F8'));
        imagefilledrectangle($this->img, 0, 0, self::W, 90, $this->color('#194271'));
        $this->text(40, 58, 'SPECIMEN IDENTITY CARD · DEMO', 24, '#FFFFFF', bold: true);
        imagefilledrectangle($this->img, 40, 140, 280, 440, $this->color('#C9D3E3'));
        $this->text(110, 300, 'PHOTO', 20, '#7A8BA8');
        $y = 170;
        foreach (['Full name' => mb_strtoupper($f['full_name']), 'Date of birth' => $this->date($f['date_of_birth']), 'ID number' => $f['id_number'], 'Nationality' => mb_strtoupper($f['nationality'] ?? 'Kenyan')] as $label => $value) {
            $this->text(330, $y, mb_strtoupper($label), 14, '#5B6472');
            $this->text(330, $y + 34, $value, 24, '#212934', mono: true);
            $y += 82;
        }
        $this->text(40, 600, 'Specimen for demonstration only. Not an official document.', 15, '#5B6472');

        return $this->png();
    }

    private function paper(string $title, string $subtitle): void
    {
        $this->img = imagecreatetruecolor(self::W, self::H);
        imagefill($this->img, 0, 0, $this->color('#FBF8F0'));
        imagerectangle($this->img, 30, 30, self::W - 30, self::H - 30, $this->color('#E2DCCB'));
        $this->text(80, 110, 'CIVIL AVIATION AUTHORITY · PERSONNEL LICENSING · DEMO', 15, '#6B7280');
        $this->text(80, 170, $title, 32, '#1F2937', bold: true);
        $this->text(80, 215, $subtitle, 17, '#4B5563');
    }

    private function finish(): string
    {
        $this->text(80, self::H - 70, 'Specimen for demonstration only. Not an official document.', 15, '#6B7280');

        return $this->png();
    }

    private function png(): string
    {
        ob_start();
        imagepng($this->img, null, 6);

        return (string) ob_get_clean();
    }

    private function text(int $x, int $y, string $text, int $size, string $hex, bool $bold = false, bool $mono = false): void
    {
        $font = resource_path('fonts/'.($mono ? 'DejaVuSansMono.ttf' : ($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf')));
        imagettftext($this->img, $size * 0.75, 0, $x, $y, $this->color($hex), $font, $text);
    }

    private function signature(int $x, int $y): void
    {
        imagesetthickness($this->img, 3);
        $ink = $this->color('#1E2A4A');
        $px = $x;
        $py = $y;
        for ($i = 1; $i <= 40; $i++) {
            $nx = $x + $i * 6;
            $ny = $y + (int) (sin($i / 2.2) * 22) - (int) ($i % 7 === 0 ? 14 : 0);
            imageline($this->img, $px, $py, $nx, $ny, $ink);
            [$px, $py] = [$nx, $ny];
        }
        imagesetthickness($this->img, 1);
    }

    private function stamp(int $cx, int $cy, string $label): void
    {
        imagesetthickness($this->img, 3);
        $ink = $this->color('#8E4A8E');
        imageellipse($this->img, $cx, $cy, 170, 170, $ink);
        imageellipse($this->img, $cx, $cy, 150, 150, $ink);
        imagesetthickness($this->img, 1);
        $this->text($cx - 30, $cy - 10, $label, 22, '#8E4A8E', bold: true);
        $this->text($cx - 50, $cy + 25, 'NAIROBI', 15, '#8E4A8E');
    }

    private function color(string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocate($this->img, $r, $g, $b);
    }

    private function date(string $value, string $format = 'd / m / Y'): string
    {
        return Carbon::parse($value)->format($format);
    }

    private function num(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1), '0'), '.') ?: '0';
    }
}
