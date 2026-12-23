<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Allegati: visualizzazione (immagini nel testo), scaricamento e caricamento
 * delle immagini incollate nell'editor. Ogni accesso controlla i permessi del ticket.
 */
final class AttachmentController extends Controller
{
    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        $this->authorizeView($request, $attachment);

        // Inline solo le immagini raster: tutto il resto si scarica (niente HTML/SVG eseguibile).
        // Il nome lo scrive Laravel (filename ASCII + filename* UTF-8), così vanno anche gli accenti.
        return Storage::disk(AttachmentStore::disk())->response($attachment->path, $attachment->filename, [
            'Content-Type' => $attachment->isImage() ? (string) $attachment->mime : 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ], $attachment->isImage() ? 'inline' : 'attachment');
    }

    /**
     * Anteprima nel popup (immagini, PDF, video): inline, incorporabile solo da
     * Tracker stesso e senza poter eseguire script. Da disco locale con supporto
     * alle richieste parziali (Range), così i video si possono scorrere.
     */
    public function preview(Request $request, Attachment $attachment): Response
    {
        $this->authorizeView($request, $attachment);
        $kind = $attachment->previewKind();
        abort_unless(in_array($kind, ['image', 'pdf', 'video'], true), 404);

        $headers = [
            'Content-Type' => (string) $attachment->mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'",
        ];
        $disk = Storage::disk(AttachmentStore::disk());
        if ($disk->getAdapter() instanceof LocalFilesystemAdapter) {
            $response = new BinaryFileResponse($disk->path($attachment->path), 200, $headers, false);

            return $response->setContentDisposition(HeaderUtils::DISPOSITION_INLINE, $attachment->filename, str_replace('%', '', Str::ascii($attachment->filename)) ?: 'file');
        }

        return $disk->response($attachment->path, $attachment->filename, $headers, 'inline');
    }

    /** Testo di un file di codice per il popup (solo come dati: lo mostra il browser come testo). */
    public function source(Request $request, Attachment $attachment): JsonResponse
    {
        $this->authorizeView($request, $attachment);
        abort_unless($attachment->previewKind() === 'code', 404);

        $content = (string) Storage::disk(AttachmentStore::disk())->get($attachment->path);
        abort_if(str_contains($content, "\0"), 404);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return response()->json([
            'filename' => $attachment->filename,
            'language' => $attachment->codeLanguage(),
            'content' => $content,
        ]);
    }

    public function download(Request $request, Attachment $attachment): StreamedResponse
    {
        $this->authorizeView($request, $attachment);

        return Storage::disk(AttachmentStore::disk())->download($attachment->path, $attachment->filename, [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    /**
     * Immagine o file incollato nell'editor: resta «in attesa» finché il ticket o
     * la nota non vengono salvati (poi TicketService lo collega).
     */
    public function upload(Request $request, AttachmentStore $store): JsonResponse
    {
        $request->validate(['file' => ['required', ...AttachmentStore::rules()]]);
        $user = $request->user();
        assert($user instanceof User);

        $attachment = $store->store($request->file('file'), $user);
        $label = str_replace([']', '['], '', pathinfo($attachment->filename, PATHINFO_FILENAME));

        return response()->json([
            'id' => $attachment->id,
            'url' => $attachment->url(),
            'filename' => $attachment->filename,
            'markdown' => $attachment->isImage()
                ? '!['.$label.']('.route('attachments.show', $attachment, false).')'
                : '['.$attachment->filename.']('.route('attachments.download', $attachment, false).')',
        ], 201);
    }

    /** bug_file_delete.php */
    public function destroy(Request $request, Attachment $attachment, AttachmentStore $store, TicketService $tickets): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        $this->authorizeView($request, $attachment);
        $ticketId = $attachment->ticket_id;
        $tickets->deleteAttachment($user, $attachment, $store);

        return $ticketId !== null
            ? redirect()->to(route('tickets.show', $ticketId).'#attachments')->with('status', __('Operazione completata con successo.'))
            : back();
    }

    private function authorizeView(Request $request, Attachment $attachment): void
    {
        $user = $request->user();
        assert($user instanceof User);

        if ($attachment->ticket_id === null) {
            abort_unless($attachment->user_id === $user->id, 404);

            return;
        }

        $allowed = $attachment->note_id !== null && $attachment->note !== null
            ? ProjectPermissions::canViewNote($user, $attachment->note)
            : $attachment->ticket !== null && ProjectPermissions::canViewTicket($user, $attachment->ticket);

        abort_unless($allowed, 404);
    }
}
