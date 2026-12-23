<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use League\CommonMark\Node\Inline\AbstractInline;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Menzione «@nomeutente» di un utente esistente.
 */
final class UserMention extends AbstractInline implements NodeRendererInterface
{
    public function __construct(public readonly string $username = '')
    {
        parent::__construct();
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        $username = $node instanceof self ? $node->username : '';

        return '<span class="mention">@'.e($username).'</span>';
    }
}
