<?php

use App\Models\User;
use App\Support\Formatting\TextFormatter;
use Illuminate\Support\Facades\Blade;

function md(string $text): string
{
    return (string) app(TextFormatter::class)->toHtml($text);
}

it('applica il Markdown come il vecchio tracker', function (string $input, string $expected) {
    expect(md($input))->toContain($expected);
})->with([
    'grassetto' => ['**importante**', '<strong>importante</strong>'],
    'grassetto con underscore' => ['__importante__', '<strong>importante</strong>'],
    'corsivo' => ['*forse*', '<em>forse</em>'],
    'barrato' => ['~~vecchio~~', '<del>vecchio</del>'],
    'codice in linea' => ['usa `composer test`', '<code>composer test</code>'],
    'blocco di codice' => ["```php\necho 1;\n```", '<pre><code class="language-php">echo 1;'],
    'elenco' => ["- uno\n- due", "<ul>\n<li>uno</li>"],
    'elenco numerato' => ["1. uno\n2. due", "<ol>\n<li>uno</li>"],
    'titolo' => ['## Passi', '<h2>Passi</h2>'],
    'citazione' => ['> testo', "<blockquote>\n<p>testo</p>"],
    'tabella' => ["| a | b |\n|---|---|\n| 1 | 2 |", '<td>1</td>'],
    'a capo singolo' => ["riga uno\nriga due", "riga uno<br>\nriga due"],
]);

it('non tratta #123 a inizio riga come titolo ma come link al ticket', function () {
    expect(md('#123 da controllare'))
        ->toContain('<a href="/tickets/123">#123</a>')
        ->not->toContain('<h1>');
});

it('collega ticket e note ma non dentro parole, codice o barrato', function () {
    expect(md('vedi #12 e ~34'))->toContain('<a href="/tickets/12">#12</a>')->toContain('<a href="/notes/34">~34</a>')
        ->and(md('colore#12'))->not->toContain('<a')
        ->and(md('`#12`'))->toBe('<p><code>#12</code></p>')
        ->and(md('~~#12 rimosso~~'))->toContain('<del><a href="/tickets/12">#12</a> rimosso</del>');
});

it('non crea link ai ticket quando è disattivato', function () {
    config(['tracker.formatting.ticket_links' => false]);

    expect(md('vedi #12'))->toBe('<p>vedi #12</p>');
});

it('trasforma indirizzi ed email in link sicuri', function () {
    config(['app.url' => 'https://tracker.example']);

    expect(md('apri https://example.org/docs'))
        ->toContain('href="https://example.org/docs"')
        ->toContain('rel="nofollow noopener noreferrer"')
        ->and(md('https://tracker.example/tickets/1'))->not->toContain('nofollow')
        ->and(md('scrivi a mario@example.com'))->toContain('href="mailto:mario@example.com"')
        ->and(md('[clic](javascript:alert(1))'))->not->toContain('javascript:')
        ->and(md('![clic](javascript:alert(1))'))->not->toContain('href="javascript:')
        ->and(md('![x](data:text/html;base64,PHNjcmlwdD4=)'))->not->toContain('href="data:')
        ->and(md('![logo](https://example.com/logo.png)'))->toContain('href="https://example.com/logo.png"');
});

it('mostra l’HTML come testo, tranne i tag semplici consentiti', function () {
    expect(md('<script>alert(1)</script>'))->toContain('&lt;script&gt;')->not->toContain('<script>')
        ->and(md('<img src=x onerror=alert(1)>'))->toContain('&lt;img')->not->toContain('<img')
        ->and(md('testo <b>forte</b> e <u>sottolineato</u>'))->toContain('<b>forte</b>')->toContain('<u>sottolineato</u>')
        ->and(md('<b onclick="x()">no</b>'))->toContain('&lt;b onclick=')
        ->and(md("```\n<b>dentro il codice</b>\n```"))->toContain('&lt;b&gt;dentro il codice&lt;/b&gt;');
});

it('evidenzia le menzioni solo di utenti esistenti', function () {
    User::factory()->create(['username' => 'mario.rossi']);

    expect(md('grazie @mario.rossi.'))->toContain('<span class="mention">@mario.rossi</span>.')
        ->and(md('ciao @nessuno'))->toBe('<p>ciao @nessuno</p>')
        ->and(md('mario.rossi@example.com'))->not->toContain('mention');
});

it('formatta i testi su una riga senza paragrafi', function () {
    $formatter = app(TextFormatter::class);

    expect((string) $formatter->inline("Errore **bloccante**\nin #5"))
        ->toBe('Errore <strong>bloccante</strong> in <a href="/tickets/5">#5</a>')
        ->and((string) $formatter->inline('# non è un titolo'))->not->toContain('<h1>');
});

it('senza Markdown mostra il testo con i soli a capo e i tag consentiti', function () {
    config(['tracker.formatting.markdown' => false]);

    expect(md("**a**\n<b>b</b> <i onclick=x>c</i>"))
        ->toBe("**a**<br>\n<b>b</b> &lt;i onclick=x&gt;c</i>");
});

it('restituisce vuoto per testi vuoti', function () {
    expect(md(''))->toBe('')->and((string) app(TextFormatter::class)->toHtml(null))->toBe('');
});

it('si usa nelle viste con il componente formatted', function () {
    expect(Blade::render('<x-formatted :text="$t" />', ['t' => '**ok**']))
        ->toContain('<div class="formatted"><p><strong>ok</strong></p></div>')
        ->and(Blade::render('<x-formatted inline :text="$t" />', ['t' => '*ok*']))
        ->toContain('<span class="formatted formatted-inline"><em>ok</em></span>');
});
