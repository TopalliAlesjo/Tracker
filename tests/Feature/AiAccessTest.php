<?php

use App\Livewire\Account\AiAccess;
use App\Models\User;
use App\Support\Mcp\McpSettings;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(fn () => installTracker());

it('è riservata ai ruoli con il permesso mcp.use', function () {
    $this->actingAs(User::factory()->create(['role' => 'reporter']))->get('/account/ai')->assertForbidden();
    $this->actingAs(User::factory()->role('developer')->create())->get('/account/ai')->assertOk()->assertSee('/mcp');
});

it('crea un token per MCP e lo mostra una sola volta', function () {
    $user = User::factory()->role('developer')->create();

    $component = Livewire::actingAs($user)->test(AiAccess::class)
        ->set('name', 'Claude portatile')
        ->set('days', 30)
        ->call('create')
        ->assertHasNoErrors();

    $plain = $component->get('plainToken');
    $token = PersonalAccessToken::findToken($plain);

    expect($token->tokenable->is($user))->toBeTrue()
        ->and($token->abilities)->toBe(['mcp', 'api'])
        ->and($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and($token->token)->not->toBe($plain);

    $component->call('dismissToken')->assertSet('plainToken', null)->assertDontSee($plain);
});

it('rifiuta nomi doppi e durate non previste', function () {
    $user = User::factory()->role('developer')->create();
    $user->createToken('Claude', ['mcp']);

    Livewire::actingAs($user)->test(AiAccess::class)
        ->set('name', 'Claude')->call('create')->assertHasErrors('name')
        ->set('name', 'Altro')->set('days', 10000)->call('create')->assertHasErrors('days');

    expect($user->tokens()->count())->toBe(1);
});

it('revoca solo i propri token', function () {
    $user = User::factory()->role('developer')->create();
    $other = User::factory()->role('developer')->create();
    $mine = $user->createToken('mio', ['mcp'])->accessToken;
    $theirs = $other->createToken('suo', ['mcp'])->accessToken;

    Livewire::actingAs($user)->test(AiAccess::class)
        ->call('revoke', $theirs->id)
        ->call('revoke', $mine->id);

    expect(PersonalAccessToken::find($mine->id))->toBeNull()
        ->and(PersonalAccessToken::find($theirs->id))->not->toBeNull();
});

it('considera uguali nomi che differiscono solo per gli spazi', function () {
    $user = User::factory()->role('developer')->create();
    $user->createToken('Claude', ['mcp']);

    Livewire::actingAs($user)->test(AiAccess::class)
        ->set('name', '  Claude ')->call('create')->assertHasErrors('name');

    expect($user->tokens()->count())->toBe(1);
});

it('crea la chiave con un clic, la mette nella configurazione e segnala il primo collegamento', function () {
    $user = User::factory()->role('developer')->create();
    $user->createToken('Claude Code', ['mcp']);

    $page = Livewire::actingAs($user)->test(AiAccess::class)->call('create')->assertHasNoErrors()->assertSet('name', '');
    $plain = $page->get('plainToken');
    $token = PersonalAccessToken::findToken($plain);
    expect($token->name)->toBe('Claude Code 2');
    $page->assertSee('Authorization: Bearer '.$plain)->assertSee('In attesa del primo collegamento')->assertSeeHtml('wire:poll');

    // Una chiave usata altrove non conta: vale solo quella appena creata.
    $token->forceFill(['last_used_at' => now()])->save();
    $page->call('$refresh')->assertSee('Collegato!')->assertDontSeeHtml('wire:poll');
});

it('prepara la configurazione per ogni programma', function (string $client, string $expected) {
    $user = User::factory()->role('developer')->create();
    Livewire::actingAs($user)->test(AiAccess::class)->set('client', $client)->assertSee($expected)->assertSee('LA_TUA_CHIAVE');
})->with([
    ['claude-code', 'claude mcp add --transport http --scope user tracker'], ['claude-desktop', 'mcp-remote'], ['cursor', '~/.cursor/mcp.json'],
    ['vscode', '~/.copilot/mcp-config.json'], ['codex', '[mcp_servers.tracker]'], ['gemini', 'httpUrl'], ['altro', 'Streamable HTTP'], ['inventato', 'claude mcp add'],
]);

it('resta apribile e avvisa se l\'accesso AI è spento', function () {
    McpSettings::setEnabled(false);
    $this->actingAs(User::factory()->role('developer')->create())->get('/account/ai')->assertOk()->assertSee('L\'accesso AI è spento.');
});
