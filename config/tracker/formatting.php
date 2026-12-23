<?php

/*
 * Formattazione dei testi (descrizioni, note), compatibile con il plugin
 * formattazione del vecchio tracker con «process_markdown» attivo: i testi
 * importati dal vecchio tracker si vedono come prima.
 */
return [
    // Markdown: **grassetto**, *corsivo*, `codice`, ```blocchi```, elenchi,
    // tabelle, ~~barrato~~, citazioni, titoli («# Titolo», con lo spazio).
    // Con false il testo viene mostrato così com'è, con i soli a capo.
    'markdown' => true,

    // Indirizzi web ed email scritti nel testo diventano link.
    'urls' => true,

    // #123 diventa un link al ticket 123, ~456 alla nota 456.
    'ticket_links' => true,
    'ticket_url' => '/tickets/{id}',
    'note_url' => '/notes/{id}',

    // @nomeutente evidenziato se l'utente esiste.
    'mentions' => true,

    // Tag HTML scritti a mano accettati nel testo, senza attributi (come
    // $g_html_valid_tags nel vecchio tracker). Ogni altro HTML viene mostrato come testo.
    'html_tags' => ['p', 'li', 'ul', 'ol', 'br', 'pre', 'i', 'b', 'u', 'em', 'strong'],

    // Versione per i testi su una riga (es. riassunto).
    'html_tags_single_line' => ['i', 'b', 'u', 'em', 'strong'],
];
