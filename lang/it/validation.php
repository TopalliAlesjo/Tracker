<?php

// Messaggi di validazione usati dall'applicazione (interfaccia, API REST e MCP).
// Aggiungere qui le regole nuove: un messaggio in inglese a metà frase confonde
// sia le persone sia gli assistenti AI.
return [
    'after_or_equal' => 'Il campo :attribute deve essere una data uguale o successiva a :date.',
    'array' => 'Il campo :attribute deve essere un elenco.',
    'boolean' => 'Il campo :attribute deve essere vero o falso.',
    'current_password' => 'La password non è corretta.',
    'confirmed' => 'La conferma di :attribute non corrisponde.',
    'date' => 'Il campo :attribute deve essere una data valida.',
    // L'unico formato usato è Y-m-d: lo diciamo come lo scrive una persona.
    'date_format' => 'Il campo :attribute deve essere una data nel formato AAAA-MM-GG (es. 2026-11-30).',
    'distinct' => 'Il campo :attribute contiene un valore duplicato.',
    'email' => 'Il campo :attribute deve essere un indirizzo email valido.',
    'enum' => 'Il valore di :attribute non è valido.',
    'exists' => 'Il valore di :attribute non esiste più.',
    'file' => 'Il campo :attribute deve essere un file.',
    'image' => 'Il file :attribute deve essere un\'immagine.',
    'in' => 'Il valore di :attribute non è valido.',
    'integer' => 'Il campo :attribute deve essere un numero intero.',
    'numeric' => 'Il campo :attribute deve essere un numero.',
    'max' => [
        'array' => 'Il campo :attribute può contenere al massimo :max elementi.',
        'numeric' => 'Il campo :attribute non può essere maggiore di :max.',
        'string' => 'Il campo :attribute può contenere al massimo :max caratteri.',
        'file' => 'Il file :attribute non può superare :max KB.',
    ],
    'min' => [
        'array' => 'Il campo :attribute deve contenere almeno :min elementi.',
        'numeric' => 'Il campo :attribute deve essere almeno :min.',
        'string' => 'Il campo :attribute deve contenere almeno :min caratteri.',
    ],
    'not_regex' => 'Il formato di :attribute non è valido.',
    'regex' => 'Il formato di :attribute non è valido.',
    'required' => 'Il campo :attribute è obbligatorio.',
    'required_without' => 'Indica :attribute oppure :values.',
    'same' => 'I campi :attribute e :other non coincidono.',
    'string' => 'Il campo :attribute deve essere un testo.',
    'unique' => 'Il valore di :attribute è già in uso.',
    'uploaded' => 'Il caricamento del file :attribute non è riuscito.',
    'url' => 'Il campo :attribute deve essere un indirizzo completo, per esempio https://esempio.it.',

    'attributes' => [
        'username' => 'nome utente',
        'name' => 'nome completo',
        'email' => 'email',
        'password' => 'password',
        'login' => 'nome utente o email',
        'token' => 'codice di installazione',
        // Parametri degli strumenti MCP: si lasciano col loro nome, che è quello che l'AI deve correggere.
        'updated_since' => 'updated_since',
        'updated_before' => 'updated_before',
        'time_minutes' => 'time_minutes',
        'content_base64' => 'content_base64',
        'include_last_note' => 'include_last_note',
        'include_history' => 'include_history',
        'assign_to' => 'assign_to',
        'other_id' => 'other_id',
        'note_id' => 'note_id',
        'attachment_id' => 'attachment_id',
    ],
];
