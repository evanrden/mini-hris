<?php

namespace App\Services\Concerns;

use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * Writing .xlsx exports safely: text cells that can't turn into formulas, a bold header row, and
 * a temporary file that is removed if writing fails. The class needs a SpreadsheetReader in
 * $this->reader (for the temporary path).
 */
trait WritesXlsx
{
    /**
     * User text as a plain string cell. OpenSpout's Cell::fromValue() turns any string that
     * starts with "=" into a live formula, so an employee named =HYPERLINK(...) would run in
     * HR's Excel (formula injection). A StringCell is always stored as text.
     */
    private function safeText(?string $value): StringCell
    {
        return new StringCell((string) $value, null);
    }

    /** @param list<string> $labels */
    private function headerRow(array $labels): Row
    {
        return Row::fromValuesWithStyle($labels, new Style(fontBold: true, backgroundColor: 'E4E4E7'));
    }

    /**
     * Write an .xlsx under storage/app/tmp and return its path. The file is removed again
     * if writing fails; the controller deletes it after sending.
     *
     * @param  callable(XlsxWriter): void  $fill
     * @param  array<positive-int, float>  $widths  column number (1 = A) => width
     */
    private function writeXlsx(callable $fill, array $widths): string
    {
        $path = $this->reader->tempPath('xlsx');

        $options = new XlsxOptions;
        foreach ($widths as $column => $width) {
            $options->setColumnWidth($width, $column);
        }

        $writer = new XlsxWriter($options);

        // A PHP time-limit stop can't be caught; this still removes the half-written file.
        $guard = new class
        {
            public bool $done = false;
        };
        register_shutdown_function(function () use ($guard, $path) {
            if (! $guard->done) {
                @unlink($path);
            }
        });

        try {
            $writer->openToFile($path);
            $fill($writer);
            $writer->close();
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        $guard->done = true;

        return $path;
    }
}
