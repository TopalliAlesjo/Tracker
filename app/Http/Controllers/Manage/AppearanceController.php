<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Projects\ProjectPermissions;
use App\Support\Settings;
use App\Support\Ui\Appearance;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * manage_config_appearance_page.php: palette di colori per tutti gli utenti.
 */
final class AppearanceController extends Controller
{
    public function edit(Request $request): View
    {
        return view('manage.appearance', [
            'title' => __('Aspetto'),
            'palette' => Appearance::palette(),
            'saved' => $request->boolean('saved'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['palette' => ['required', Rule::in(Appearance::PALETTES)]]);
        $old = Appearance::palette();
        Settings::put('ui_palette', $data['palette']);
        ProjectPermissions::flush();
        Audit::log('appearance.updated', null, ['palette' => [$old, $data['palette']]]);

        return redirect()->route('manage.appearance', ['saved' => 1]);
    }
}
