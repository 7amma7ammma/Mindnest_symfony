<?php

namespace App\Service;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

class SessionQrCodeService
{
    public function generateSvg(string $content): string
    {
        $writer = new SvgWriter();
        $qrCode = new QrCode(
            data: $content,
            size: 300,
            margin: 10,
        );

        return $writer->write($qrCode, options: [
            SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true,
        ])->getString();
    }
}
