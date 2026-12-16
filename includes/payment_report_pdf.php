<?php

function simkosPdfLiteral(string $text): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function simkosPdfEscape(string $text): string
{
    $encoded = function_exists('iconv')
        ? iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text)
        : $text;
    if ($encoded === false) $encoded = '';
    $encoded = preg_replace('/[^\x20-\x7E\x80-\xFF]/', '?', $encoded) ?? '';
    return simkosPdfLiteral($encoded);
}

function simkosPaymentReportPdf(array $rows, float $total, string $periodLabel): string
{
    $columns = [
        ['label' => 'Nama Penghuni', 'width' => 230, 'key' => 'nama_penghuni', 'limit' => 38],
        ['label' => 'No. Kamar', 'width' => 100, 'key' => 'nomor_kamar', 'limit' => 16],
        ['label' => 'Status Pembayaran', 'width' => 210, 'key' => 'status_pembayaran', 'limit' => 34],
        ['label' => 'Uang Masuk (Rp)', 'width' => 240, 'key' => 'uang_masuk_label', 'limit' => 35],
    ];
    $pageRows = array_chunk($rows, 14);
    if (!$pageRows) $pageRows = [[]];
    $pageCount = count($pageRows);
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $pageIds = [];

    foreach ($pageRows as $pageIndex => $rowsOnPage) {
        $pageId = 5 + ($pageIndex * 2);
        $contentId = $pageId + 1;
        $pageIds[] = $pageId . ' 0 R';
        $content = "0.10 0.16 0.23 rg\nBT /F2 17 Tf 32 552 Td (SIMKOS - LAPORAN PEMBAYARAN) Tj ET\n";
        $content .= "0.25 0.29 0.35 rg\nBT /F1 10 Tf 32 534 Td (Periode: " . simkosPdfEscape($periodLabel) . ") Tj ET\n";

        $x = 32;
        $tableTop = 506;
        $headerHeight = 32;
        foreach ($columns as $column) {
            $content .= sprintf("0.10 0.16 0.23 rg %.2f %.2f %.2f %.2f re f\n", $x, $tableTop - $headerHeight, $column['width'], $headerHeight);
            $content .= sprintf("1 1 1 rg\nBT /F2 10 Tf %.2f %.2f Td (%s) Tj ET\n", $x + 8, $tableTop - 20, simkosPdfEscape($column['label']));
            $content .= sprintf("0.75 G %.2f %.2f %.2f %.2f re S\n", $x, $tableTop - $headerHeight, $column['width'], $headerHeight);
            $x += $column['width'];
        }

        $rowTop = $tableTop - $headerHeight;
        $rowHeight = 25;
        if (!$rowsOnPage && $pageCount === 1) {
            $content .= sprintf("0.96 0.96 0.98 rg 32 %.2f 780 %.2f re f\n", $rowTop - $rowHeight, $rowHeight);
            $content .= sprintf("0.70 G 32 %.2f 780 %.2f re S\n", $rowTop - $rowHeight, $rowHeight);
            $content .= sprintf("0.30 0.32 0.37 rg\nBT /F1 10 Tf 42 %.2f Td (Tidak ada data penghuni pada periode ini.) Tj ET\n", $rowTop - 16);
            $rowTop -= $rowHeight;
        } else {
            foreach ($rowsOnPage as $rowIndex => $row) {
                $rowY = $rowTop - $rowHeight;
                $fill = ($rowIndex % 2 === 0) ? '0.97 0.97 0.98' : '1 1 1';
                $content .= $fill . " rg 32 " . number_format($rowY, 2, '.', '') . " 780 " . number_format($rowHeight, 2, '.', '') . " re f\n";
                $x = 32;
                foreach ($columns as $column) {
                    $content .= sprintf("0.78 G %.2f %.2f %.2f %.2f re S\n", $x, $rowY, $column['width'], $rowHeight);
                    $value = (string) ($row[$column['key']] ?? '-');
                    if (function_exists('iconv')) {
                        $plain = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
                        if ($plain !== false) $value = $plain;
                    }
                    if (strlen($value) > $column['limit']) $value = substr($value, 0, $column['limit'] - 3) . '...';
                    $value = simkosPdfLiteral($value);
                    $color = ($column['key'] === 'status_pembayaran' && $row['status_pembayaran'] === 'Belum bayar')
                        ? '0.45 0.20 0.20'
                        : '0.12 0.14 0.18';
                    $content .= $color . " rg\nBT /F1 10 Tf " . number_format($x + 8, 2, '.', '') . ' ' . number_format($rowY + 8, 2, '.', '') . " Td (" . $value . ") Tj ET\n";
                    $x += $column['width'];
                }
                $rowTop = $rowY;
            }
        }

        if ($pageIndex === $pageCount - 1) {
            $totalY = $rowTop - 28;
            $content .= sprintf("0.94 0.88 0.89 rg 32 %.2f 540 28 re f\n", $totalY);
            $content .= sprintf("0.78 G 32 %.2f 540 28 re S\n", $totalY);
            $content .= sprintf("0.10 0.16 0.23 rg\nBT /F2 11 Tf 42 %.2f Td (TOTAL PENDAPATAN) Tj ET\n", $totalY + 9);
            $content .= sprintf("0.94 0.88 0.89 rg 572 %.2f 240 28 re f\n", $totalY);
            $content .= sprintf("0.78 G 572 %.2f 240 28 re S\n", $totalY);
            $totalLabel = 'Rp ' . number_format($total, 0, ',', '.');
            $content .= sprintf("0.10 0.16 0.23 rg\nBT /F2 11 Tf 582 %.2f Td (%s) Tj ET\n", $totalY + 9, simkosPdfEscape($totalLabel));
        }

        $content .= sprintf("0.42 0.45 0.50 rg\nBT /F1 8 Tf 760 20 Td (Halaman %d/%d) Tj ET\n", $pageIndex + 1, $pageCount);
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
    }

    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageIds) . '] /Count ' . $pageCount . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $objectCount = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($objectCount + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= $objectCount; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
    }
    $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}
