<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Excel (.xlsx) mínimo sin librerías ni la extensión zip: una hoja con encabezado fijo, filtros en cada columna
 * (autofiltro), anchos de columna, números como números (S/ 0.00) y fechas como fechas. El .xlsx es un zip de XML;
 * el zip se arma aquí con deflate (zlib).
 *
 * Columnas: [['title' => 'Total', 'width' => 12, 'type' => 'text'|'money'|'int'|'datetime']]. Filas: listas de valores
 * en el mismo orden. Una fecha va como DateTimeInterface.
 */
class XlsxWriter
{
    /** @param list<array{title: string, width?: int, type?: string}> $columns */
    public static function make(string $sheetName, array $columns, iterable $rows): string
    {
        $files = [
            '[Content_Types].xml' => self::contentTypes(),
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::esc(mb_substr($sheetName, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">%FILTER%</definedName></definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => self::styles(),
        ];

        [$sheet, $lastRow] = self::sheet($columns, $rows);
        $range = 'A1:'.self::col(count($columns) - 1).max(1, $lastRow);
        $sheetRef = "'".str_replace("'", "''", mb_substr($sheetName, 0, 31))."'!\$A\$1:\$".self::col(count($columns) - 1).'$'.max(1, $lastRow);
        $files['xl/workbook.xml'] = str_replace('%FILTER%', self::esc($sheetRef), $files['xl/workbook.xml']);
        $files['xl/worksheets/sheet1.xml'] = str_replace('%FILTER%', $range, $sheet);

        return self::zip($files);
    }

    private static function sheet(array $columns, iterable $rows): array
    {
        $cols = '';
        foreach ($columns as $i => $column) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($column['width'] ?? 14).'" customWidth="1"/>';
        }

        $xml = '<row r="1">';
        foreach ($columns as $i => $column) {
            $xml .= '<c r="'.self::col($i).'1" t="inlineStr" s="1"><is><t>'.self::esc($column['title']).'</t></is></c>';
        }
        $xml .= '</row>';

        $r = 1;
        foreach ($rows as $row) {
            $r++;
            $xml .= '<row r="'.$r.'">';
            foreach (array_values($row) as $i => $value) {
                $ref = self::col($i).$r;
                $type = $columns[$i]['type'] ?? 'text';
                if ($value === null || $value === '') {
                    continue;
                }
                if ($value instanceof DateTimeInterface) {
                    // Fecha de Excel: días desde 1899-12-30, con la hora como fracción.
                    $serial = ($value->getTimestamp() + $value->getOffset()) / 86400 + 25569;
                    $xml .= '<c r="'.$ref.'" s="3"><v>'.round($serial, 6).'</v></c>';
                } elseif (in_array($type, ['money', 'int'], true) && is_numeric($value)) {
                    $xml .= '<c r="'.$ref.'" s="'.($type === 'money' ? 2 : 4).'"><v>'.(0 + $value).'</v></c>';
                } else {
                    $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) $value).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.$cols.'</cols><sheetData>'.$xml.'</sheetData><autoFilter ref="%FILTER%"/></worksheet>';

        return [$sheet, $r];
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;S/&quot; #,##0.00"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF171515"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    }

    /** Letra de columna: 0 → A, 25 → Z, 26 → AA. */
    private static function col(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    private static function esc(string $text): string
    {
        // Sin caracteres de control (Excel no abre el archivo si aparecen).
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Zip con deflate, sin la extensión zip de PHP. */
    private static function zip(array $files): string
    {
        $data = '';
        $central = '';
        $time = 0;
        $date = (1 << 5) | 1; // 1980-01-01
        foreach ($files as $name => $content) {
            $deflated = gzdeflate($content, 6);
            $crc = crc32($content);
            $offset = strlen($data);
            $header = pack('vvvvvVVVvv', 20, 0x0800, 8, $time, $date, $crc, strlen($deflated), strlen($content), strlen($name), 0);
            $data .= "PK\x03\x04".$header.$name.$deflated;
            $central .= "PK\x01\x02".pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, 8, $time, $date, $crc, strlen($deflated), strlen($content), strlen($name), 0, 0, 0, 0, 0, $offset).$name;
        }

        return $data.$central."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($data), 0);
    }
}
