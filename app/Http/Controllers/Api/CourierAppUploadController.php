<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CourierApp\CourierAppReleases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Réception de l'APK livreur compilé et signé par GitHub (workflow « Applications mobiles ») : clé d'envoi
 * COURIER_APK_UPLOAD_TOKEN (secret GitHub du même nom), jamais d'autre fichier qu'un APK.
 */
class CourierAppUploadController extends Controller
{
    public function store(Request $request, CourierAppReleases $releases): JsonResponse
    {
        $token = (string) config('platform.courier_apk_upload_token');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401, 'Clé d\'envoi incorrecte.');

        $data = $request->validate([
            'apk' => ['required', 'file', 'max:20480'],
            'version_code' => ['required', 'integer', 'min:1'],
            'version_name' => ['required', 'string', 'regex:/^\d+(\.\d+){0,3}$/'],
            'commit' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
        ]);

        // Un APK est une archive zip
        $handle = fopen($data['apk']->getRealPath(), 'rb');
        $magic = $handle ? fread($handle, 4) : '';
        if ($handle) {
            fclose($handle);
        }
        abort_unless($magic === "PK\x03\x04", 422, 'Ce fichier n\'est pas un APK.');

        $release = $releases->add($data['apk'], (int) $data['version_code'], $data['version_name'], $data['commit']);

        return response()->json(['data' => $release], 201);
    }
}
