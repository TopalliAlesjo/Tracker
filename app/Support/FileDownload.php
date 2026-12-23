<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File scaricabili di qualunque dimensione, senza tenerli in memoria.
 */
final class FileDownload
{
    /**
     * Prima si prepara il file per intero (oltre 2 MB su disco), poi si invia: un
     * errore a metà dà una pagina di errore, non un file troncato.
     *
     * @param  iterable<string>  $parts
     */
    public static function fromParts(iterable $parts, string $type, string $filename): StreamedResponse
    {
        $file = fopen('php://temp', 'w+b');
        if ($file === false) {
            throw new RuntimeException(__('Impossibile creare il file temporaneo dell\'esportazione.'));
        }
        foreach ($parts as $part) {
            if (fwrite($file, $part) !== strlen($part)) {
                throw new RuntimeException(__('Spazio insufficiente per il file temporaneo dell\'esportazione.'));
            }
        }
        $size = ftell($file);
        rewind($file);

        return response()->stream(static function () use ($file): void {
            fpassthru($file);
            fclose($file);
        }, 200, ['Content-Type' => $type, 'Content-Length' => (string) $size, 'Content-Disposition' => 'attachment; filename="'.$filename.'"']);
    }
}
