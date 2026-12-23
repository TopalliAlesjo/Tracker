<?php

declare(strict_types=1);

namespace App\Support\Mcp;

/**
 * Istruzioni per collegare ogni programma al server MCP: passi da seguire e
 * configurazione pronta da copiare, con la chiave già inserita se c'è.
 */
final class ConnectionGuide
{
    public const DEFAULT = 'claude-code';

    public const PLACEHOLDER = 'LA_TUA_CHIAVE';

    /** Domande da provare: la prima serve anche a verificare il collegamento. */
    public const PROMPTS = [
        'Chi sono su Tracker e quali progetti vedo?',
        'Quali anomalie aperte sono assegnate a me, dalla più urgente?',
        'Riassumi l\'anomalia 42 e proponi una risposta',
        'Apri un\'anomalia: il pulsante Salva non risponde su iPhone',
        'Quali anomalie sono in ritardo e chi le sta seguendo?',
    ];

    /**
     * @return array<string, array{name: string, kind: string, icon: string}>
     */
    public static function clients(): array
    {
        return [
            'claude-code' => ['name' => 'Claude Code', 'kind' => __('Un comando nel terminale'), 'icon' => 'fa-terminal'],
            'claude-desktop' => ['name' => 'Claude Desktop', 'kind' => __('App per Mac e Windows'), 'icon' => 'fa-desktop'],
            'cursor' => ['name' => 'Cursor', 'kind' => __('Editor di codice'), 'icon' => 'fa-i-cursor'],
            'vscode' => ['name' => __('VS Code (Copilot)'), 'kind' => __('Editor di codice'), 'icon' => 'fa-code'],
            'codex' => ['name' => 'Codex', 'kind' => __('Assistente di OpenAI'), 'icon' => 'fa-cube'],
            'gemini' => ['name' => 'Gemini CLI', 'kind' => __('Assistente di Google'), 'icon' => 'fa-star-o'],
            'altro' => ['name' => __('Altro programma'), 'kind' => __('Indirizzo e intestazione'), 'icon' => 'fa-plug'],
        ];
    }

    /**
     * @return array{where: string, before: list<string>, after: list<string>, language: string, code: string}
     */
    public static function for(string $client, string $endpoint, ?string $token): array
    {
        $bearer = 'Bearer '.($token ?? __(self::PLACEHOLDER));
        $json = fn (array $config): string => (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $merge = __('Incolla la configurazione e salva. Se il file contiene già altri server, aggiungi solo la parte «tracker».');

        return match ($client) {
            'claude-desktop' => [
                'where' => 'claude_desktop_config.json',
                'before' => [__('Installa Node.js, se non c\'è già: serve a fare da ponte con Tracker.'), __('In Claude apri Impostazioni → Sviluppatore → Modifica configurazione.'), $merge],
                'after' => [__('Chiudi Claude del tutto e riaprilo.')],
                'language' => 'json',
                // Senza spazio dopo i due punti: su Windows gli argomenti con spazi arrivano spezzati.
                'code' => $json(['mcpServers' => ['tracker' => [
                    'command' => 'npx',
                    'args' => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization:${TRACKER_AUTH}', ...(str_starts_with($endpoint, 'http://') ? ['--allow-http'] : [])],
                    'env' => ['TRACKER_AUTH' => $bearer],
                ]]]),
            ],
            'cursor' => [
                'where' => '~/.cursor/mcp.json',
                'before' => [__('Apri il file mcp.json nella cartella .cursor della tua cartella utente. Se non c\'è, crealo.'), $merge],
                'after' => [__('Riavvia Cursor e controlla che «tracker» sia attivo tra i server MCP nelle impostazioni.')],
                'language' => 'json',
                'code' => $json(['mcpServers' => ['tracker' => ['url' => $endpoint, 'headers' => ['Authorization' => $bearer]]]]),
            ],
            'vscode' => [
                'where' => '~/.copilot/mcp-config.json',
                'before' => [__('Apri il file mcp-config.json nella cartella .copilot della tua cartella utente. Se non c\'è, crealo.'), $merge],
                'after' => [__('Riavvia VS Code e apri la chat di Copilot in modalità agente.')],
                'language' => 'json',
                'code' => $json(['mcpServers' => ['tracker' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => $bearer], 'tools' => ['*']]]]),
            ],
            'codex' => [
                'where' => '~/.codex/config.toml',
                'before' => [__('Apri il file config.toml nella cartella .codex della tua cartella utente. Se non c\'è, crealo.'), __('Incolla queste righe in fondo e salva.')],
                'after' => [__('Riavvia Codex e scrivi /mcp: «tracker» deve comparire nell\'elenco.')],
                'language' => 'toml',
                'code' => "[mcp_servers.tracker]\nurl = \"$endpoint\"\nhttp_headers = { \"Authorization\" = \"$bearer\" }",
            ],
            'gemini' => [
                'where' => '~/.gemini/settings.json',
                'before' => [__('Apri il file settings.json nella cartella .gemini della tua cartella utente. Se non c\'è, crealo.'), $merge],
                'after' => [__('Riavvia Gemini e scrivi /mcp: «tracker» deve comparire nell\'elenco.')],
                'language' => 'json',
                'code' => $json(['mcpServers' => ['tracker' => ['httpUrl' => $endpoint, 'headers' => ['Authorization' => $bearer]]]]),
            ],
            'altro' => [
                'where' => __('Dati da inserire'),
                'before' => [__('Nel tuo programma aggiungi un server MCP remoto, di tipo «HTTP» o «Streamable HTTP».'), __('Inserisci l\'indirizzo e l\'intestazione qui sotto.')],
                'after' => [__('Riavvia il programma, se lo richiede.')],
                'language' => 'none',
                'code' => "$endpoint\nAuthorization: $bearer",
            ],
            default => [
                'where' => __('Terminale'),
                'before' => [__('Apri il terminale.'), __('Incolla il comando e premi Invio. Vale per tutte le tue cartelle.')],
                'after' => [__('Apri Claude Code e scrivi /mcp: accanto a «tracker» deve comparire «connected».')],
                'language' => 'bash',
                'code' => "claude mcp add --transport http --scope user tracker $endpoint --header \"Authorization: $bearer\"",
            ],
        };
    }

    /** True se l'indirizzo funziona solo sul computer dove gira Tracker. */
    public static function isLocal(string $endpoint): bool
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');
    }
}
