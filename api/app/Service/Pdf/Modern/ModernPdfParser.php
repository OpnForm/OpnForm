<?php

namespace App\Service\Pdf\Modern;

use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\PdfParser\CrossReference\CrossReference;

class ModernPdfParser extends PdfParser
{
    /**
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function getCrossReference(): CrossReference
    {
        if ($this->xref === null) {
            $this->xref = new ModernCrossReference($this, $this->resolveFileHeader());
        }

        return $this->xref;
    }
}
