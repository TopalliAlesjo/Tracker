<?php

use App\Models\Attachment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true]);
    $this->ticket = openTicket($this->dev, $this->project);
    $this->file = function (string $name, string $mime, string $content = 'contenuto'): Attachment {
        $path = 'attachments/'.$name;
        Storage::disk('local')->put($path, $content);

        return Attachment::query()->create(['ticket_id' => $this->ticket->id, 'user_id' => $this->dev->id, 'filename' => $name, 'path' => $path, 'size' => strlen($content), 'mime' => $mime]);
    };
});

it('sceglie l\'anteprima giusta e nessuna per gli eseguibili', function () {
    expect(($this->file)('foto.png', 'image/png')->previewKind())->toBe('image')
        ->and(($this->file)('manuale.pdf', 'application/pdf')->previewKind())->toBe('pdf')
        ->and(($this->file)('demo.mp4', 'video/mp4')->previewKind())->toBe('video')
        ->and(($this->file)('index.php', 'text/x-php')->previewKind())->toBe('code')
        ->and(($this->file)('pagina.html', 'text/html')->previewKind())->toBe('code')
        ->and(($this->file)('setup.exe', 'application/x-dosexec')->previewKind())->toBeNull()
        ->and(($this->file)('avvio.sh', 'text/x-shellscript')->previewKind())->toBeNull()
        ->and(($this->file)('archivio.zip', 'application/zip')->previewKind())->toBeNull();
});

it('mostra il pulsante occhio o codice solo dove serve', function () {
    ($this->file)('manuale.pdf', 'application/pdf');
    ($this->file)('index.php', 'text/x-php');
    ($this->file)('setup.exe', 'application/x-dosexec');

    $html = $this->actingAs($this->dev)->get("/tickets/{$this->ticket->id}")->assertOk()->getContent();
    expect(substr_count($html, 'data-attachment-preview="pdf"'))->toBe(1)
        ->and(substr_count($html, 'data-attachment-preview="code"'))->toBe(1)
        ->and($html)->not->toContain('Apri anteprima di setup.exe')
        ->and($html)->not->toContain('Leggi il codice di setup.exe');
});

it('serve l\'anteprima inline, incorporabile solo da Tracker', function () {
    $pdf = ($this->file)('manuale è.pdf', 'application/pdf', '%PDF-1.4');
    $response = $this->actingAs($this->dev)->get("/attachments/{$pdf->id}/preview")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->toContain("default-src 'none'");

    // Il codice non si apre come pagina e gli eseguibili non hanno anteprima.
    $this->get('/attachments/'.($this->file)('index.php', 'text/x-php')->id.'/preview')->assertNotFound();
    $this->get('/attachments/'.($this->file)('setup.exe', 'application/x-dosexec')->id.'/preview')->assertNotFound();
});

it('restituisce il codice come testo e solo a chi vede l\'anomalia', function () {
    $php = ($this->file)('index.php', 'text/x-php', "<?php echo '<script>alert(1)</script>';");

    $this->actingAs($this->dev)->getJson("/attachments/{$php->id}/source")->assertOk()
        ->assertJsonPath('language', 'php')
        ->assertJsonPath('content', "<?php echo '<script>alert(1)</script>';");
    $this->getJson('/attachments/'.($this->file)('manuale.pdf', 'application/pdf')->id.'/source')->assertNotFound();

    $outsider = clientOf(Project::query()->create(['name' => 'Altro']));
    $this->actingAs($outsider)->getJson("/attachments/{$php->id}/source")->assertNotFound();
    $this->actingAs($outsider)->get("/attachments/{$php->id}/preview")->assertNotFound();
});
