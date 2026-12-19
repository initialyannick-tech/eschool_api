<?php

namespace Modules\Core\Services;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports tabulaires (§10.5) au format CSV ou Excel, sans dépendance externe.
 * Le format Excel produit un classeur XML (SpreadsheetML) lisible par Excel et LibreOffice.
 */
class TabularExport
{
    public const FORMATS = ['csv', 'excel'];

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function download(string $title, array $headers, iterable $rows, string $format = 'csv', string $module = 'Reporting'): StreamedResponse
    {
        $slug = Str::slug($title).'-'.now()->format('Ymd-His');
        AuditLogger::log('export', $module, "Export {$format} : {$title}");

        if ($format === 'excel') {
            return response()->streamDownload(function () use ($title, $headers, $rows): void {
                echo self::spreadsheetXml($title, $headers, $rows);
            }, $slug.'.xls', ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($output, array_map(fn ($value) => is_bool($value) ? ($value ? 'Oui' : 'Non') : $value, $row), ';');
            }
            fclose($output);
        }, $slug.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function spreadsheetXml(string $title, array $headers, iterable $rows): string
    {
        $cell = function ($value, bool $header = false): string {
            if (is_bool($value)) {
                $value = $value ? 'Oui' : 'Non';
            }
            $style = $header ? ' ss:StyleID="h"' : '';
            if (is_int($value) || is_float($value)) {
                return "<Cell{$style}><Data ss:Type=\"Number\">{$value}</Data></Cell>";
            }

            return "<Cell{$style}><Data ss:Type=\"String\">".htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</Data></Cell>';
        };
        $sheet = htmlspecialchars(Str::limit($title, 28, ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<?mso-application progid="Excel.Sheet"?>'
            .'<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            .'<Styles><Style ss:ID="h"><Font ss:Bold="1"/><Interior ss:Color="#E9F6F1" ss:Pattern="Solid"/></Style></Styles>'
            ."<Worksheet ss:Name=\"{$sheet}\"><Table>"
            .'<Row>'.implode('', array_map(fn ($header) => $cell($header, true), $headers)).'</Row>';
        foreach ($rows as $row) {
            $xml .= '<Row>'.implode('', array_map(fn ($value) => $cell($value), $row)).'</Row>';
        }

        return $xml.'</Table></Worksheet></Workbook>';
    }
}
