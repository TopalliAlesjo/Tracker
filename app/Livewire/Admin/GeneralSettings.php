<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\EditsSystemSettings;
use App\Support\Audit;
use App\Support\System\SystemSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Gestisci → Impostazioni: i valori chiesti dall'installazione, modificabili dopo.
 */
#[Layout('layouts.app')]
#[Title('Impostazioni')]
final class GeneralSettings extends Component
{
    use EditsSystemSettings;

    public function mount(): void
    {
        $this->authorize('config.set');
        $this->fillSystemSettings();

        $mail = SystemSettings::mail();
        if ($mail === null) {
            $this->mailMode = SystemSettings::envSendsMail() ? 'env' : 'none';

            return;
        }
        $this->mailMode = $mail['mode'];
        $this->mailHost = $mail['host'] ?? '';
        $this->mailPort = (string) ($mail['port'] ?? 587);
        $this->mailEncryption = $mail['encryption'] ?? 'starttls';
        $this->mailUsername = $mail['username'] ?? '';
        $password = $mail['password'] ?? '';
        $this->mailSecret = $password === '' ? '' : Crypt::encryptString($password);
        $this->mailFromAddress = $mail['from_address'] ?? '';
        $this->mailFromName = $mail['from_name'] ?? '';
    }

    public function saveSite(): void
    {
        $this->authorize('config.set');
        $site = $this->validateSite();
        SystemSettings::saveSite($site['siteUrl'], $site['timezone'], $site['language']);
        $this->saved(['url' => $site['siteUrl']]);
        session()->now('site-status', __('Impostazioni salvate.'));
    }

    public function saveMail(): void
    {
        $this->authorize('config.set');
        $mail = $this->validateMail();
        $this->connectMail($mail);
        SystemSettings::saveMail($mail);
        $this->saved(['server' => $mail['host'] ?? $mail['mode']]);
        session()->now('mail-status', __('Email salvate.'));
    }

    public function testMail(): void
    {
        $this->authorize('config.set');
        $this->sendTestMail((string) Auth::user()?->email);
    }

    public function render(): View
    {
        return view('livewire.admin.general-settings', $this->systemSettingsViewData() + ['fromEnv' => (bool) config('tracker.general.settings_from_env')]);
    }

    /** @param  array<string, mixed>  $details */
    private function saved(array $details): void
    {
        Audit::log('settings.updated', null, $details);
        // Il servizio «worker» legge le impostazioni solo all'avvio.
        Artisan::call('queue:restart');
    }
}
