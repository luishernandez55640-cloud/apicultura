<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpaController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse|View|JsonResponse
    {
        if ($request->is('api/*')) {
            return response()->json(['message' => 'Endpoint no encontrado.'], 404);
        }

        $spaIndex = public_path('spa.html');

        if (is_file($spaIndex)) {
            return response()->file($spaIndex, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        }

        return view('welcome');
    }
}
