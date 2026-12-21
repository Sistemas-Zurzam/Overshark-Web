<?php

namespace Tests\Support;

/** Lee el XML de la hoja de un .xlsx (App\Support\XlsxWriter) para revisar su contenido en los tests. */
trait ReadsXlsx
{
    protected function xlsxSheet(string $binary): string
    {
        $offset = 0;
        while (($at = strpos($binary, "PK\x03\x04", $offset)) !== false) {
            $header = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vsize/Vlength/vname/vextra', substr($binary, $at + 4, 26));
            $name = substr($binary, $at + 30, $header['name']);
            $data = substr($binary, $at + 30 + $header['name'] + $header['extra'], $header['size']);
            if ($name === 'xl/worksheets/sheet1.xml') {
                return $header['method'] === 8 ? gzinflate($data) : $data;
            }
            $offset = $at + 30 + $header['name'] + $header['extra'] + $header['size'];
        }
        $this->fail('El archivo no trae la hoja de Excel.');
    }
}
