<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Export;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

/**
 * Writes report rows to CSV, XLSX (needs phpoffice/phpspreadsheet) or PDF (needs dompdf/dompdf).
 */
class ReportWriter
{
    private const PDF_MAX_ROWS = 2000;

    /**
     * @param list<array<string, scalar|null>> $rows
     * @param array<string, string>            $meta shown above the table in PDF and in the XLSX properties
     *
     * @return array{filename: string, mime: string, content: string}
     */
    public function write(string $format, string $title, array $rows, array $meta = []): array
    {
        $base = self::filename($title);

        return match ($format) {
            'csv' => ['filename' => $base . '.csv', 'mime' => 'text/csv; charset=UTF-8', 'content' => $this->csv($rows)],
            'xlsx' => ['filename' => $base . '.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'content' => $this->xlsx($title, $rows, $meta)],
            'pdf' => ['filename' => $base . '.pdf', 'mime' => 'application/pdf', 'content' => $this->pdf($title, $rows, $meta)],
            default => throw new ValidationException(sprintf('Unknown report format "%s".', $format)),
        };
    }

    public static function supports(string $format): bool
    {
        return match ($format) {
            'csv' => true,
            'xlsx' => class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class),
            'pdf' => class_exists(\Dompdf\Dompdf::class),
            default => false,
        };
    }

    /** A value from an object as one cell. */
    public static function cell(mixed $value): string|int|float|null
    {
        return match (true) {
            $value === null, \is_int($value), \is_float($value) => $value,
            \is_bool($value) => $value ? 'Yes' : 'No',
            \is_array($value) && \array_key_exists('value', $value) => trim($value['value'] . ' ' . ($value['unit'] ?? '')),
            \is_array($value) => implode(', ', array_map(static fn ($v) => (string) self::cell($v), $value)),
            default => (string) $value,
        };
    }

    public static function filename(string $title): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-'));

        return ($slug !== '' ? substr($slug, 0, 60) : 'report') . '-' . date('Y-m-d-His');
    }

    /** @param list<array<string, scalar|null>> $rows */
    private function csv(array $rows): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), ',', '"', '');
        }
        foreach ($rows as $row) {
            // Leading = + - @ would run as a formula in Excel.
            fputcsv($out, array_map(static function ($v) {
                $v = self::cell($v);

                return \is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
            }, array_values($row)), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * @param list<array<string, scalar|null>> $rows
     * @param array<string, string>            $meta
     */
    private function xlsx(string $title, array $rows, array $meta): string
    {
        if (!self::supports('xlsx')) {
            throw new ValidationException('Excel export needs the phpoffice/phpspreadsheet package. Ask your admin to install it, or use CSV.');
        }
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getProperties()->setTitle($title)->setDescription(implode(' | ', array_map(static fn ($k, $v) => "$k: $v", array_keys($meta), $meta)));
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr((string) preg_replace('#[\\\\/?*\[\]:]#', ' ', $title), 0, 31) ?: 'Report');
        if ($rows !== []) {
            $sheet->fromArray(array_keys($rows[0]), null, 'A1');
            $r = 2;
            foreach ($rows as $row) {
                $c = 1;
                foreach ($row as $value) {
                    // Set as text so values that look like formulas are never evaluated.
                    $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c++) . $r;
                    \is_string($value)
                        ? $sheet->setCellValueExplicit($coordinate, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
                        : $sheet->setCellValue($coordinate, $value);
                }
                ++$r;
            }
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
        }
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param list<array<string, scalar|null>> $rows
     * @param array<string, string>            $meta
     */
    private function pdf(string $title, array $rows, array $meta): string
    {
        if (!self::supports('pdf')) {
            throw new ValidationException('PDF export needs the dompdf/dompdf package. Ask your admin to install it, or use CSV.');
        }
        if (\count($rows) > self::PDF_MAX_ROWS) {
            throw new ValidationException(sprintf('A PDF can hold at most %d rows. Narrow the filters or use CSV or Excel.', self::PDF_MAX_ROWS));
        }
        $e = static fn ($v): string => htmlspecialchars((string) $v, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $wide = $rows !== [] && \count($rows[0]) > 6;

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            . '@page{margin:28px 30px}body{font-family:"DejaVu Sans",sans-serif;font-size:' . ($wide ? '8' : '9.5') . 'px;color:#0f172a}'
            . 'h1{font-size:17px;margin:0 0 4px;color:#1d4ed8}.meta{color:#5d6c82;margin:0 0 14px}'
            . 'table{width:100%;border-collapse:collapse}th{background:#eef3fd;color:#0f172a;text-align:left;font-weight:bold}'
            . 'th,td{border-bottom:1px solid #e2e8f0;padding:4px 5px;vertical-align:top}tr:nth-child(even) td{background:#f8fafc}'
            . '.foot{position:fixed;bottom:-12px;left:0;right:0;color:#5d6c82;font-size:8px}</style></head><body>'
            . '<h1>' . $e($title) . '</h1><p class="meta">'
            . implode(' &middot; ', array_map(static fn ($k, $v) => $e($k) . ': ' . $e($v), array_keys($meta), $meta)) . '</p>';
        if ($rows === []) {
            $html .= '<p>No objects matched.</p>';
        } else {
            $html .= '<table><thead><tr>' . implode('', array_map(static fn ($h) => '<th>' . $e($h) . '</th>', array_keys($rows[0]))) . '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>' . implode('', array_map(static fn ($v) => '<td>' . $e($v) . '</td>', array_values($row))) . '</tr>';
            }
            $html .= '</tbody></table>';
        }
        $html .= '<div class="foot">Catlyn</div></body></html>';

        $options = new \Dompdf\Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $wide ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
