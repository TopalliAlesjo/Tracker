<?php

// I messaggi inglesi arrivano da Laravel: qui solo quelli che vogliamo diversi
// e i nomi dei campi (gli altri sono già leggibili così come sono).
return [
    'current_password' => 'The password is not correct.',
    'date_format' => 'The :attribute field must be a date in the YYYY-MM-DD format (e.g. 2026-11-30).',
    'exists' => 'The selected :attribute no longer exists.',
    'in' => 'The value of :attribute is not valid.',
    'required_without' => 'Enter :attribute or :values.',
    'url' => 'The :attribute field must be a full address, for example https://example.com.',

    'attributes' => [
        'name' => 'full name',
        'login' => 'username or email',
        'token' => 'installation code',
        // Parametri degli strumenti MCP: come in lang/it, restano col loro nome.
        'updated_since' => 'updated_since',
        'updated_before' => 'updated_before',
        'time_minutes' => 'time_minutes',
        'content_base64' => 'content_base64',
        'include_last_note' => 'include_last_note',
        'include_history' => 'include_history',
        'assign_to' => 'assign_to',
        'other_id' => 'other_id',
    ],
];
