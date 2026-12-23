<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Le immagini nel testo si mostrano solo se sono allegati di Tracker: niente
 * richieste verso siti esterni. Le altre diventano un link.
 */
final class InternalImageRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof Image) {
            return '';
        }

        $url = $node->getUrl();
        $alt = '';
        foreach ($node->children() as $child) {
            $alt .= $child instanceof Text ? $child->getLiteral() : '';
        }

        $path = self::internalPath($url);

        if ($path === null) {
            // Come i link normali: solo indirizzi web o email, mai javascript:/data:.
            if (! self::isSafeLink($url)) {
                return e($alt !== '' ? $alt : $url);
            }

            return '<a href="'.e($url).'" rel="nofollow noopener noreferrer">'.e($alt !== '' ? $alt : $url).'</a>';
        }

        return '<a href="'.e($path).'" class="formatted-image" target="_blank" rel="noopener"><img src="'.e($path).'" alt="'.e($alt).'" loading="lazy"></a>';
    }

    private static function isSafeLink(string $url): bool
    {
        $scheme = parse_url(trim($url), PHP_URL_SCHEME);

        if ($scheme === false) {
            return false;
        }

        // Senza schema è un indirizzo relativo (pagina di Tracker).
        return $scheme === null || in_array(strtolower($scheme), ['http', 'https', 'mailto'], true);
    }

    private static function internalPath(string $url): ?string
    {
        $app = rtrim((string) config('app.url'), '/');

        if ($app !== '' && str_starts_with($url, $app.'/')) {
            $url = substr($url, strlen($app));
        }

        return preg_match('#^/attachments/\d+$#', $url) === 1 ? $url : null;
    }
}
