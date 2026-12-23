<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Mail\InboundMail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /mail/inbound: messaggio grezzo (MIME) nel corpo, token nell'header
 * X-Tracker-Token. Per i servizi che inoltrano le email via HTTP.
 */
final class InboundMailController extends Controller
{
    public function __invoke(Request $request, InboundMail $mail): JsonResponse
    {
        $token = (string) config('tracker.mail.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->header('X-Tracker-Token')), 404);
        abort_if(strlen($request->getContent()) > 25 * 1024 * 1024, 413);

        try {
            $result = $mail->handle($request->getContent());
        } catch (AuthorizationException|ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Risposta automatica: ricevuta e scartata, il servizio non deve riprovare.
        if ($result['ticket'] === null) {
            return response()->json(['action' => $result['action']]);
        }

        return response()->json(['action' => $result['action'], 'issue' => ['id' => $result['ticket']->id]], 201);
    }
}
