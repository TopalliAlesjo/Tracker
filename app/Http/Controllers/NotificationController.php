<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notifiche in app (campanella): elenco, apertura (segna come letta) e «tutte lette».
 */
final class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user($request);

        return view('notifications.index', [
            'title' => __('Notifiche'),
            'notifications' => $user->notifications()->latest()->limit(100)->get(),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $found = $this->user($request)->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();
        $data = $found->data;
        $ticket = (int) ($data['ticket_id'] ?? 0);

        return redirect()->to(route('tickets.show', $ticket).(! empty($data['note_id']) ? '#c'.(int) $data['note_id'] : ''));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
