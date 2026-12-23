<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * HTML scritto a mano nel testo: viene sempre mostrato come testo, tranne i tag
 * semplici consentiti (senza attributi), come faceva il vecchio tracker.
 */
final readonly class AllowedHtmlRenderer implements NodeRendererInterface
{
    /**
     * @param  list<string>  $tags
     */
    public function __construct(private array $tags) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        $literal = $node instanceof HtmlBlock || $node instanceof HtmlInline ? $node->getLiteral() : '';

        return self::restoreTags(e($literal, false), $this->tags);
    }

    /**
     * Ripristina in un testo già codificato i tag consentiti, solo nella forma
     * senza attributi: «&lt;b&gt;» → «<b>», «&lt;br /&gt;» → «<br>».
     *
     * @param  list<string>  $tags
     */
    public static function restoreTags(string $escaped, array $tags): string
    {
        if ($tags === []) {
            return $escaped;
        }

        $names = implode('|', array_map(static fn (string $tag): string => preg_quote($tag, '/'), $tags));

        return (string) preg_replace_callback(
            '/&lt;(\/?)('.$names.')\s*\/?&gt;/i',
            static fn (array $m): string => '<'.$m[1].strtolower($m[2]).'>',
            $escaped,
        );
    }
}
