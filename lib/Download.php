<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/** One response policy for evidence, profiles and validation documents. */
final class Download
{
    public const TYPES = ['json'=>'application/json', 'csv'=>'text/csv', 'html'=>'text/html'];

    public static function send(string $id, string $format, string $body, string $home): void
    {
        if (!isset(self::TYPES[$format]) || !preg_match('/^[A-Za-z0-9-]+$/D', $id)) {
            throw new \InvalidArgumentException('Invalid report name or format.');
        }
        $html = $format === 'html';
        $mode = $html ? 'inline' : 'attachment';
        $ancestors = $html ? "'self'" : "'none'";
        if ($html && $home !== '') {
            $body = self::preview($body, $home);
        }
        header('Content-Type: ' . self::TYPES[$format] . '; charset=utf-8');
        header('Content-Disposition: ' . $mode . '; filename="larissa-' . $id . '.' . $format . '"');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors $ancestors");
        echo $body;
    }

    /** Screen controls belong to the HTTP preview only. Leave archived report renderers unchanged. */
    private static function preview(string $body, string $home): string
    {
        $style = '<style>#lr-print-help{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;'
            . 'padding:12px 16px;background:#153148;color:white;font:14px/1.5 system-ui,sans-serif}'
            . '#lr-print-help a{color:white}@media print{#lr-print-help{display:none}}</style>';
        $nav = '<nav id="lr-print-help" aria-label="Report preview"><a href="'
            . htmlspecialchars($home, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">← Return to dashboard</a>'
            . '<span>Print or save as PDF with Ctrl+P or ⌘P · US Letter</span></nav>';
        $document = preg_replace_callback('~</head>\s*(<body\b[^>]*>)~i',
            static fn($match) => $style . '</head>' . $match[1] . $nav, $body, 1, $count);
        if ($count !== 1 || $document === null) {
            throw new \RuntimeException('Incomplete printable document.');
        }
        return $document;
    }
}
