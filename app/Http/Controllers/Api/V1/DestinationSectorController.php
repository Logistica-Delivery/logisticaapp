<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\Destinations\DestinationSectors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Secteurs d'activité de l'annuaire : liste déroulante des fiches, gérée dans Réglages › Annuaire.
 */
class DestinationSectorController extends Controller
{
    public function __construct(private readonly DestinationSectors $sectors) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);

        return $this->overview($request);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']], [], ['name' => 'secteur']);
        $this->sectors->add($request->user()->company, $data['name']);

        return $this->overview($request);
    }

    /** Renommer un secteur, ou rattacher un ancien secteur saisi à la main : ses fiches suivent */
    public function rename(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['from' => ['required', 'string', 'max:255'], 'to' => ['required', 'string', 'max:255']], [], ['to' => 'secteur']);
        $updated = $this->sectors->rename($request->user()->company, $data['from'], $data['to']);

        return $this->overview($request, ['updated' => $updated]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $this->sectors->remove($request->user()->company, $data['name']);

        return $this->overview($request);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function overview(Request $request, array $extra = []): JsonResponse
    {
        return response()->json(['data' => [...$this->sectors->overview($request->user()->company->fresh()), ...$extra]]);
    }

    /** Comme l'annuaire : le droit « Gérer l'annuaire » seul, sans rien sur les clients */
    private function authorizeStaff(Request $request): void
    {
        $user = $request->user();
        abort_unless($user->merchant_id === null && ! $user->isCourier()
            && $user->can(Permission::DestinationsManage->value), 403);
    }
}
