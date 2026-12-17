<?php

namespace App\Http\Controllers;

use App\Services\CourierApp\CourierAppReleases;
use App\Support\Appearance;
use App\Support\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Application Android des livreurs, hors Play Store : page de téléchargement (lien envoyé aux livreurs par
 * WhatsApp) et fichier APK, servi par le site (envoyé par GitHub, voir CourierAppUploadController).
 */
class CourierAppController extends Controller
{
    public function __construct(private readonly CourierAppReleases $releases) {}

    public function show(): View
    {
        $company = rescue(fn () => Branding::company(), null, false);

        return view('apps.courier', [
            'company' => $company?->name ?? config('app.name'),
            'logo' => rescue(fn () => Branding::logoUrl($company), null, false),
            'color' => rescue(fn () => Appearance::for($company)['spaces']['livreur']['color'], Appearance::DEFAULTS['livreur']['color'], false),
            'release' => $this->releases->current(),
        ]);
    }

    public function download(): BinaryFileResponse|RedirectResponse
    {
        $release = $this->releases->current();
        if ($release === null || ! is_file($path = $this->releases->path($release))) {
            return redirect()->route('courier-app');
        }

        return response()->download($path, $release['apk'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-store',
        ]);
    }
}
