<?php

namespace App\Models\Labels\Tapes\Custom;

use App\Helpers\Helper;
use App\Models\Labels\Label;
use Illuminate\Support\Collection;
use TCPDF;

/**
 * Zebra ZT411 @ 300 dpi, 60 x 30 mm die-cut label (one label per page).
 *
 * Page 60 x 30 mm with a 55.88 x 24.89 mm printable area, built for a 300 dpi thermal head:
 *  - every barcode module is a WHOLE number of printer dots (1 dot = 0.0847 mm),
 *    so bars print sharp and scan reliably instead of being stretched to fit;
 *  - text uses a heavy sans (Helvetica Bold) and shrinks/ellipsises to fit
 *    instead of being horizontally squashed;
 *  - layout matches DefaultLabel: QR left, title + fields centred, logo right,
 *    full-width 1D barcode along the bottom.
 */
class ZT411_60x30mm_300dpi extends Label
{
    private const DOT = 25.4 / 300;          // mm per printer dot

    private const PAGE_W = 60.0;
    private const PAGE_H = 30.0;

    private const MARGIN_LEFT = 2.286;
    private const MARGIN_TOP = 4.318;
    private const MARGIN_RIGHT = 1.836;
    private const MARGIN_BOTTOM = 0.792;

    private const BARCODE1D_H = 5.0;
    private const GAP = 0.9;
    private const LOGO_MAX_W = 10.5;
    private const TITLE_PT = 8.0;
    private const FIELD_PT = 7.5;
    private const LINE_GAP = 0.45;

    public function getUnit() { return 'mm'; }
    public function getWidth() { return self::PAGE_W; }
    public function getHeight() { return self::PAGE_H; }
    public function getMarginTop() { return self::MARGIN_TOP; }
    public function getMarginBottom() { return self::MARGIN_BOTTOM; }
    public function getMarginLeft() { return self::MARGIN_LEFT; }
    public function getMarginRight() { return self::MARGIN_RIGHT; }
    public function getSupportAssetTag() { return true; }
    public function getSupport1DBarcode() { return true; }
    public function getSupport2DBarcode() { return true; }
    public function getSupportFields() { return 3; }
    public function getSupportLogo() { return true; }
    public function getSupportTitle() { return true; }

    public function preparePDF(TCPDF $pdf): void
    {
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(1.0);
    }

    public function write(TCPDF $pdf, Collection $record)
    {
        $pa = $this->getPrintableArea();
        $x0 = $pa->x1;
        $y0 = $pa->y1;
        $W = $pa->w;
        $H = $pa->h;

        // 1D barcode: full-width band along the bottom, integer dots per module
        $bottomUsed = 0;
        $bc1 = $record->get('barcode1d');
        if ($bc1 && ! empty($bc1->content)) {
            if ($this->crisp1D($pdf, $bc1->content, $bc1->type, $x0, $y0 + $H - self::BARCODE1D_H, $W, self::BARCODE1D_H)) {
                $bottomUsed = self::BARCODE1D_H + self::GAP;
            }
        }
        $topH = $H - $bottomUsed;

        // 2D barcode: square on the left of the top area
        $textX = $x0;
        $bc2 = $record->get('barcode2d');
        if ($bc2 && ! empty($bc2->content)) {
            $size = $this->crisp2D($pdf, $bc2->content, $bc2->type, $x0, $y0, $topH);
            if ($size > 0) {
                $textX = $x0 + $size + max(1.4, 3 * ($size / max(1, $this->lastQrCols)));
            }
        }
        // Logo: right side of the top area, vertically centred (same layout as DefaultLabel)
        $textRight = $x0 + $W;
        $logo = $record->get('logo');
        if ($logo && is_readable($logo)) {
            $boxW = min(self::LOGO_MAX_W, $W * 0.26);
            $boxH = $topH;
            $lx = $x0 + $W - $boxW;
            try {
                $pdf->Image($logo, $lx, $y0, $boxW, $boxH, '', '', '', true, 300, '', false, false, 0, 'RM');
                $textRight = $lx - 1.2;
            } catch (\Throwable $e) {
                // unreadable/unsupported image: print the label without it
            }
        }
        $textW = $textRight - $textX;
        $bottom = $y0 + $topH;

        // Text block: title, then the configured fields in order (name, S: serial, asset tag),
        // all in a heavy sans that a 300 dpi thermal head reproduces cleanly
        $lines = [];
        if ($record->get('title')) {
            $lines[] = [$record->get('title'), self::TITLE_PT];
        }
        foreach ($record->get('fields') ?? [] as $field) {
            $value = trim((string) ($field['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $lines[] = [(! empty($field['label']) ? $field['label'].' ' : '').$value, self::FIELD_PT];
        }

        // centre the block vertically next to the QR code, like the reference layout
        $blockH = 0;
        foreach ($lines as $i => [$t, $pt]) {
            $blockH += $this->ptToMm($pt) * 1.08 + ($i ? self::LINE_GAP : 0);
        }
        $y = $y0 + max(0, ($topH - $blockH) / 2);
        foreach ($lines as $i => [$t, $pt]) {
            $lineH = $this->ptToMm($pt) * 1.08;
            if ($y + $lineH > $bottom + 0.2) {
                break;
            }
            $y += $this->fitText($pdf, $t, $textX, $y, $textW, $pt, 5.0) + self::LINE_GAP;
        }
    }

    /* ------------------------------------------------------------------ */

    private int $lastQrCols = 25;

    private function ptToMm(float $pt): float
    {
        return $pt * 25.4 / 72;
    }

    private function snap(float $mm): float
    {
        return round($mm / self::DOT) * self::DOT;
    }

    private function fontFor(string $text): string
    {
        if (Helper::isCjk($text)) {
            return 'cid0cs';
        }
        // Helvetica (core font) covers Latin-1 + common typographic marks; otherwise FreeSans
        return preg_match('/[^\x{0000}-\x{00FF}\x{2013}\x{2014}\x{2018}-\x{201E}\x{2022}\x{2026}\x{20AC}\x{2122}]/u', $text)
            ? 'freesans' : 'helvetica';
    }

    /** Write one line in bold, shrinking (never squashing) to fit; returns the line height used. */
    private function fitText(TCPDF $pdf, string $text, float $x, float $y, float $w, float $maxPt, float $minPt): float
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $font = $this->fontFor($text);
        $size = $maxPt;
        $pdf->SetFont($font, 'B', $size);
        while ($size > $minPt && $pdf->GetStringWidth($text) > $w) {
            $size -= 0.25;
            $pdf->SetFont($font, 'B', $size);
        }
        if ($pdf->GetStringWidth($text) > $w) {
            while (mb_strlen($text) > 1 && $pdf->GetStringWidth($text.'...') > $w) {
                $text = mb_substr($text, 0, -1);
            }
            $text = rtrim($text).'...';
        }
        $h = $this->ptToMm($size) * 1.08;
        $pdf->SetFontStretching(100);
        $pdf->SetFontSpacing(0);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $h, $text, 0, 0, 'L', false, '', 0, false, 'T', 'T');

        return $h;
    }

    /** Code 128 etc. with each module an integer number of dots, centred in the band. */
    private function crisp1D(TCPDF $pdf, string $code, string $type, float $x, float $y, float $w, float $h): bool
    {
        try {
            $bc = new \TCPDFBarcode($code, $type);
            $arr = $bc->getBarcodeArray();
        } catch (\Throwable $e) {
            return false;
        }
        if (empty($arr) || empty($arr['maxw'])) {
            return false;
        }
        $modules = (int) $arr['maxw'] + 20;                   // + 10-module quiet zone each side
        $dots = (int) floor($w / ($modules * self::DOT));
        if ($dots < 1) {
            $modules = (int) $arr['maxw'];                   // too long: drop the quiet zone
            $dots = max(1, (int) floor($w / ($modules * self::DOT)));
        }
        $dots = min($dots, 4);                               // 4 dots = 0.34 mm, plenty
        $xres = $dots * self::DOT;
        $bw = (int) $arr['maxw'] * $xres;
        $bx = $this->snap($x + ($w - $bw) / 2);
        $pdf->write1DBarcode($code, $type, $bx, $this->snap($y), $bw, $h, $xres, [
            'stretch' => false, 'fitwidth' => false, 'border' => false, 'padding' => 0,
            'fgcolor' => [0, 0, 0], 'bgcolor' => false, 'text' => false,
        ], 'N');

        return true;
    }

    /** QR / DataMatrix sized to an integer number of dots per module; returns side length (mm). */
    private function crisp2D(TCPDF $pdf, string $code, string $type, float $x, float $y, float $max): float
    {
        try {
            $bc = new \TCPDF2DBarcode($code, $type);
            $arr = $bc->getBarcodeArray();
        } catch (\Throwable $e) {
            return 0;
        }
        if (empty($arr) || empty($arr['num_cols'])) {
            return 0;
        }
        $cols = (int) $arr['num_cols'];
        $this->lastQrCols = $cols;
        $dots = max(1, (int) floor($max / ($cols * self::DOT)));
        $size = $cols * $dots * self::DOT;
        $pdf->write2DBarcode($code, $type, $this->snap($x), $this->snap($y), $size, $size, [
            'border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false,
            'module_width' => 1, 'module_height' => 1,
        ], 'N', false);

        return $size;
    }
}
