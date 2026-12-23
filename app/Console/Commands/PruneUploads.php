<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Attachment;
use App\Support\Tickets\AttachmentStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Elimina le immagini incollate nell'editor ma mai salvate con un ticket o una nota.
 */
#[Signature('tracker:prune-uploads {--hours=24 : Età minima dei caricamenti da eliminare}')]
#[Description('Elimina gli allegati caricati e mai collegati a un ticket')]
final class PruneUploads extends Command
{
    public function handle(AttachmentStore $store): int
    {
        $count = 0;

        Attachment::query()
            ->whereNull('ticket_id')
            ->where('created_at', '<', now()->subHours(max(1, (int) $this->option('hours'))))
            ->eachById(function (Attachment $attachment) use ($store, &$count): void {
                $store->delete($attachment);
                $count++;
            });

        $this->components->info("Caricamenti eliminati: $count.");

        return self::SUCCESS;
    }
}
