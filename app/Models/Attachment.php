<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $ticket_id
 * @property int|null $note_id
 * @property int|null $user_id
 * @property string $filename
 * @property string $path
 * @property int $size
 * @property string|null $mime
 * @property Carbon $created_at
 * @property-read Ticket|null $ticket
 * @property-read TicketNote|null $note
 * @property-read User|null $user
 */
#[Fillable(['id', 'ticket_id', 'note_id', 'user_id', 'filename', 'path', 'size', 'mime', 'created_at', 'updated_at'])]
class Attachment extends Model
{
    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<TicketNote, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(TicketNote::class, 'note_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isImage(): bool
    {
        return in_array($this->mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    }

    /** Video che i browser riproducono da soli. */
    private const VIDEO_MIMES = ['video/mp4', 'video/webm', 'video/ogg'];

    /** Eseguibili e script di sistema: niente anteprima, si possono solo scaricare. */
    private const EXECUTABLE_EXTENSIONS = ['exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'sh', 'bash', 'zsh', 'ps1', 'psm1', 'vbs', 'vbe', 'wsf', 'jar', 'apk', 'app', 'dll', 'so', 'dylib', 'bin', 'run', 'deb', 'rpm', 'dmg', 'pkg'];

    /** Estensioni leggibili come codice o testo → linguaggio di Prism. */
    private const CODE_LANGUAGES = [
        'php' => 'php', 'phtml' => 'php', 'html' => 'markup', 'htm' => 'markup', 'xml' => 'markup', 'svg' => 'markup', 'xhtml' => 'markup',
        'js' => 'javascript', 'mjs' => 'javascript', 'cjs' => 'javascript', 'ts' => 'typescript', 'jsx' => 'jsx', 'tsx' => 'tsx', 'vue' => 'markup',
        'css' => 'css', 'scss' => 'scss', 'less' => 'less', 'json' => 'json', 'yml' => 'yaml', 'yaml' => 'yaml', 'toml' => 'toml', 'ini' => 'ini', 'env' => 'bash',
        'md' => 'markdown', 'sql' => 'sql', 'py' => 'python', 'rb' => 'ruby', 'java' => 'java', 'kt' => 'kotlin', 'swift' => 'swift',
        'c' => 'c', 'h' => 'c', 'cpp' => 'cpp', 'hpp' => 'cpp', 'cs' => 'csharp', 'go' => 'go', 'rs' => 'rust', 'cfm' => 'markup', 'cfc' => 'markup',
        'diff' => 'diff', 'patch' => 'diff', 'csv' => 'csv', 'log' => 'log', 'txt' => 'none', 'conf' => 'ini', 'twig' => 'twig', 'blade' => 'php',
    ];

    /** Oltre questa dimensione il codice si scarica e basta. */
    public const SOURCE_MAX_BYTES = 1048576;

    public function extension(): string
    {
        return strtolower(pathinfo($this->filename, PATHINFO_EXTENSION));
    }

    /**
     * Che anteprima si può aprire nel popup: image, pdf, video, code o null
     * (eseguibili, binari, file troppo grandi per essere letti come codice).
     */
    public function previewKind(): ?string
    {
        $extension = $this->extension();
        if (in_array($extension, self::EXECUTABLE_EXTENSIONS, true)) {
            return null;
        }
        if ($this->isImage()) {
            return 'image';
        }
        if ($this->mime === 'application/pdf' && $extension === 'pdf') {
            return 'pdf';
        }
        if (in_array($this->mime, self::VIDEO_MIMES, true)) {
            return 'video';
        }
        if (isset(self::CODE_LANGUAGES[$extension]) && $this->size <= self::SOURCE_MAX_BYTES) {
            return 'code';
        }

        return null;
    }

    public function codeLanguage(): string
    {
        return self::CODE_LANGUAGES[$this->extension()] ?? 'none';
    }

    public function url(): string
    {
        return route('attachments.show', $this);
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
