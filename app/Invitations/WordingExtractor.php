<?php

namespace App\Invitations;

use App\Services\SpreadsheetRows;

/**
 * Pulls invitation wording out of an uploaded document as paragraphs
 * ({text, heading}). DOCX keeps paragraph breaks and heading styles; TXT is
 * split on blank lines; CSV/XLSX give one paragraph per non-empty row.
 * PDF and images are read in the browser (pdf.js / OCR), not here.
 */
class WordingExtractor
{
    public const MAX_PARAGRAPHS = 300;

    /** @return array<int, array{text: string, heading: bool}> */
    public static function extract(string $path, string $extension): array
    {
        $paragraphs = match ($extension) {
            'docx' => self::docx($path),
            'csv', 'tsv', 'xlsx' => array_map(fn ($row) => ['text' => implode(' ', array_filter(array_map('trim', $row), 'strlen')), 'heading' => false], SpreadsheetRows::read($path)),
            default => self::text((string) file_get_contents($path)),
        };

        return array_slice(array_values(array_filter(array_map(
            fn ($p) => ['text' => mb_substr(trim(preg_replace("/[ \t]+/", ' ', $p['text'])), 0, 2000), 'heading' => $p['heading']],
            $paragraphs
        ), fn ($p) => $p['text'] !== '')), 0, self::MAX_PARAGRAPHS);
    }

    private static function text(string $raw): array
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $raw));

        return array_map(fn ($block) => ['text' => $block, 'heading' => false], preg_split("/\n\s*\n/", $raw));
    }

    private static function docx(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Not a valid .docx file.');
        }
        $stat = $zip->statName('word/document.xml');
        $xml = $stat && $stat['size'] < 20 * 1024 * 1024 ? $zip->getFromName('word/document.xml') : false;
        $zip->close();
        if ($xml === false) {
            throw new \RuntimeException('The document has no readable text.');
        }

        $dom = new \DOMDocument;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('The document could not be read.');
        }
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $out = [];
        foreach ($xp->query('//w:body//w:p') as $p) {
            $text = '';
            foreach ($xp->query('.//w:t | .//w:tab | .//w:br', $p) as $node) {
                $text .= match ($node->localName) { 'tab' => ' ', 'br' => "\n", default => $node->textContent };
            }
            $style = (string) $xp->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);
            $out[] = ['text' => $text, 'heading' => (bool) preg_match('/^(heading|title|subtitle)/i', $style)];
        }

        return $out;
    }
}
