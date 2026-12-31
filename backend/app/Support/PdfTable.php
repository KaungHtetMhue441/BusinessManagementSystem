<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * A titled table as a PDF. mPDF picks a font per script, so Burmese names are shaped correctly.
 */
class PdfTable
{
    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function render(string $title, array $headers, iterable $rows): string
    {
        $cells = fn (array $values, string $tag): string => '<tr>'.implode('', array_map(
            fn (mixed $value): string => "<{$tag}>".e(self::text($value))."</{$tag}>",
            $values,
        )).'</tr>';

        $body = '';

        foreach ($rows as $row) {
            $body .= $cells($row, 'td');
        }

        $pdf = new Mpdf([
            'format' => 'A4-L',
            'tempDir' => storage_path('framework/cache/mpdf'),
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $pdf->SetTitle($title);
        $pdf->setFooter('{PAGENO} / {nbpg}');
        $pdf->WriteHTML(
            '<style>table { border-collapse: collapse; width: 100%; font-size: 9pt; }'
            .' th, td { border: 0.2mm solid #999; padding: 1.5mm; text-align: left; } th { background: #eee; }</style>'
            .'<h3>'.e($title).'</h3>'
            .'<table><thead>'.$cells($headers, 'th').'</thead><tbody>'.$body.'</tbody></table>'
        );

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    private static function text(mixed $value): string
    {
        return $value instanceof DateTimeInterface
            ? Carbon::instance($value)->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i')
            : (string) $value;
    }
}
