<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Formatting\TextFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Anteprima dell'editor: lo stesso HTML che vedranno gli altri.
 */
final class MarkdownPreviewController extends Controller
{
    public function __invoke(Request $request, TextFormatter $formatter): JsonResponse
    {
        $data = $request->validate(['text' => ['nullable', 'string', 'max:65000']]);

        return response()->json(['html' => (string) $formatter->toHtml($data['text'] ?? '')]);
    }
}
