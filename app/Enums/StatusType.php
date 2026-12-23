<?php

declare(strict_types=1);

namespace App\Enums;

enum StatusType: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Aperto'),
            self::Resolved => __('Risolto'),
            self::Closed => __('Chiuso'),
        };
    }
}
