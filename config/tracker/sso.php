<?php

/*
 * Accesso singolo con OpenID Connect (Microsoft Entra ID, Google Workspace,
 * Keycloak, Okta, Authentik…). Nel provider registra come indirizzo di ritorno
 * APP_URL/login/sso/callback. Si entra solo con un account di Tracker già
 * esistente e attivo con la stessa email (verificata dal provider); la verifica
 * in due passaggi di Tracker, se attiva, viene chiesta comunque.
 */
return [
    // Vuoto = accesso singolo disattivato.
    'issuer' => env('TRACKER_SSO_ISSUER'),
    'client_id' => env('TRACKER_SSO_CLIENT_ID'),
    'client_secret' => env('TRACKER_SSO_CLIENT_SECRET'),
    // Testo del pulsante nella pagina di accesso.
    'label' => env('TRACKER_SSO_LABEL', 'Accedi con l\'account aziendale'),
    'scopes' => 'openid email profile',
    // Il provider non invia «email_verified» (es. Microsoft Entra ID): metti true
    // solo se è un tenant aziendale singolo che garantisce le email dei suoi utenti.
    'trust_unverified_email' => (bool) env('TRACKER_SSO_TRUST_EMAIL', false),
];
