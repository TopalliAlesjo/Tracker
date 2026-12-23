<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Salvataggio degli allegati sul disco privato (storage/app/private/attachments).
 */
final class AttachmentStore
{
    /**
     * Disco degli allegati (config/filesystems.php): «local» o, per esempio,
     * «s3» con TRACKER_ATTACHMENTS_DISK=s3 e le variabili AWS_* nel .env.
     */
    public static function disk(): string
    {
        return (string) config('tracker.fields.attachments_disk', 'local');
    }

    /**
     * Regole di validazione per un file caricato.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['file', 'max:'.(int) config('tracker.fields.attachment_max_kb', 10240)];
    }

    /**
     * Controlla estensione e dimensione senza salvare nulla: con più file si
     * controllano tutti prima, così un rifiuto non lascia file orfani su disco.
     */
    public static function assertAcceptable(UploadedFile $file): void
    {
        $name = self::safeName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        /** @var list<string> $blocked */
        $blocked = config('tracker.fields.attachment_blocked_extensions', []);
        if (in_array($extension, $blocked, true)) {
            throw ValidationException::withMessages(['file' => __('Non puoi caricare file di questo tipo (:name).', ['name' => $name]).' '.__('Estensioni vietate: :list.', ['list' => implode(', ', (array) config('tracker.fields.attachment_blocked_extensions'))])]);
        }

        // Anche qui, non solo nella validazione: vale per ogni via di caricamento.
        $maxBytes = (int) config('tracker.fields.attachment_max_kb', 10240) * 1024;
        if ((int) $file->getSize() > $maxBytes || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => __('Il file è troppo grande. Dimensione massima: :max KiB.', ['max' => Locales::number($maxBytes / 1024)]).' ('.$name.')']);
        }

    }

    public function store(UploadedFile $file, User $user, ?Ticket $ticket = null, ?TicketNote $note = null): Attachment
    {
        self::assertAcceptable($file);
        $name = self::safeName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        $path = $file->storeAs('attachments/'.now()->format('Y/m'), Str::uuid()->toString().($extension !== '' ? '.'.$extension : ''), self::disk());
        if ($path === false) {
            throw new RuntimeException('Impossibile salvare l\'allegato sul disco «'.self::disk().'».');
        }
        self::removeOnRollback($path);

        return Attachment::query()->create([
            'ticket_id' => $ticket?->id,
            'note_id' => $note?->id,
            'user_id' => $user->id,
            'filename' => $name,
            'path' => $path,
            'size' => (int) $file->getSize(),
            'mime' => $file->getMimeType(),
        ]);
    }

    /**
     * Salva un contenuto già letto (import dal vecchio tracker).
     */
    public function storeContent(string $content, string $filename, string $relative): string
    {
        Storage::disk(self::disk())->put($relative, $content);

        return $relative;
    }

    /** Il file si cancella solo a eliminazione confermata: se il salvataggio fallisce resta dov'era. */
    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
        DB::afterCommit(static fn () => Storage::disk(self::disk())->delete($attachment->path));
    }

    /** Copia riga e file su un'altra anomalia; null se il file non c'è più su disco. */
    public function copy(Attachment $attachment, Ticket $ticket, ?int $noteId): ?Attachment
    {
        $disk = Storage::disk(self::disk());
        $extension = strtolower(pathinfo($attachment->path, PATHINFO_EXTENSION));
        $path = 'attachments/'.now()->format('Y/m').'/'.Str::uuid()->toString().($extension !== '' ? '.'.$extension : '');
        if (! $disk->exists($attachment->path) || ! $disk->copy($attachment->path, $path)) {
            return null;
        }
        self::removeOnRollback($path);

        $copy = (new Attachment)->forceFill(['ticket_id' => $ticket->id, 'note_id' => $noteId, 'path' => $path]
            + Arr::only($attachment->getAttributes(), ['user_id', 'filename', 'size', 'mime', 'created_at', 'updated_at']));
        $copy->save();

        return $copy;
    }

    /** Se la transazione in corso viene annullata, il file appena scritto non deve restare orfano. */
    private static function removeOnRollback(string $path): void
    {
        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(static fn () => Storage::disk(self::disk())->delete($path));
        }
    }

    public static function safeName(string $name): string
    {
        $name = trim(str_replace(['/', '\\', "\0"], '_', $name));

        return Str::limit($name !== '' ? $name : 'file', 200, '');
    }
}
