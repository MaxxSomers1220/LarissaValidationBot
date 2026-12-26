<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/** One response policy for evidence, profiles and validation documents. */
final class Download
{
    public const TYPES = ['json'=>'application/json', 'csv'=>'text/csv', 'html'=>'text/html'];

    public static function send(string $id, string $format, string $body, bool $printable = true): void
    {
        if (!isset(self::TYPES[$format]) || !preg_match('/^[A-Za-z0-9-]+$/D', $id)) {
            throw new \InvalidArgumentException('Invalid report name or format.');
        }
        $mode = $printable && $format === 'html' ? 'inline' : 'attachment';
        header('Content-Type: ' . self::TYPES[$format] . '; charset=utf-8');
        header('Content-Disposition: ' . $mode . '; filename="larissa-' . $id . '.' . $format . '"');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo $body;
    }
}
