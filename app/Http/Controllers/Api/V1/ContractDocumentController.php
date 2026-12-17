<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\BillingPlan;
use App\Models\ContractDocument;
use App\Models\StorageContract;
use App\Models\User;
use App\Models\VehicleLease;
use App\Services\Photos\DocumentPhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Papiers des contrats (contrat signé, avenant, bon de commande, résiliation) : contrats de distribution et de MAD,
 * contrats de stockage, locations de véhicule. Ceux qui gèrent le contrat ajoutent et suppriment ; le client voit
 * dans son espace les papiers de ses contrats qui lui sont montrés.
 */
class ContractDocumentController extends Controller
{
    public function index(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        $contract = $this->contract($type, $id);
        abort_unless($this->canView($user, $contract), 403);

        $documents = $contract->documents()->with('uploader')
            ->when($user->merchant_id !== null, fn ($q) => $q->where('client_visible', true))
            ->orderByDesc('signed_on')->orderByDesc('id')->get();

        return response()->json([
            'data' => $documents->map(fn (ContractDocument $d) => $this->document($d, $user))->values(),
            'can_manage' => $this->canManage($user, $contract),
            'kinds' => collect(ContractDocument::KINDS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        $contract = $this->contract($type, $id);
        abort_unless($this->canManage($user, $contract), 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ContractDocument::KINDS))],
            'label' => ['nullable', 'string', 'max:80'],
            'signed_on' => ['nullable', 'date'],
            'client_visible' => ['nullable', 'boolean'],
            'file' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,pdf'],
            'file_original' => ['nullable', 'image', 'max:15360'],
            'file_meta' => ['nullable', 'string', 'max:2000'],
        ], [], ['kind' => 'papier', 'label' => 'nom du papier', 'signed_on' => 'date de signature', 'file' => 'fichier']);

        $stored = app(DocumentPhoto::class)->store($user->company, $request->file('file'), $request->file('file_original'), $data['file_meta'] ?? null, "contracts/{$type}/{$contract->getKey()}");
        $document = ContractDocument::create([
            'company_id' => $contract->company_id,
            'contract_type' => $type,
            'contract_id' => $contract->getKey(),
            'kind' => $data['kind'],
            'label' => $data['label'] ?? null,
            'signed_on' => $data['signed_on'] ?? null,
            // Location de véhicule : pas de client
            'client_visible' => $type !== 'lease' && ($data['client_visible'] ?? true),
            'file_path' => $stored['path'],
            'file_mime' => $stored['mime_type'],
            'original_path' => $stored['original_path'],
            'file_meta' => $stored['meta'],
            'uploaded_by' => $user->id,
        ]);

        return response()->json(['data' => $this->document($document, $user)], 201);
    }

    /** Fichier du papier ; ?original=1 : la photo d'origine, avant le scanner (équipe seulement) */
    public function file(Request $request, ContractDocument $document): StreamedResponse
    {
        $user = $request->user();
        $contract = $document->contract();
        abort_if($contract === null, 404);
        abort_unless($this->canView($user, $contract), 403);
        abort_if($user->merchant_id !== null && (! $document->client_visible || $request->boolean('original')), 404);

        $path = $request->boolean('original') ? $document->original_path : $document->file_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function destroy(Request $request, ContractDocument $document): JsonResponse
    {
        $contract = $document->contract();
        abort_if($contract === null, 404);
        abort_unless($this->canManage($request->user(), $contract), 403);
        $document->delete();

        return response()->json(null, 204);
    }

    /** Le contrat, dans l'entreprise et le périmètre (activités) de l'utilisateur */
    private function contract(string $type, int $id): Model
    {
        return (ContractDocument::TYPES[$type] ?? abort(404))::query()->findOrFail($id);
    }

    /** Équipe : ceux qui voient le contrat. Client : ses contrats, pour les comptes qui voient ses montants. */
    private function canView(User $user, Model $contract): bool
    {
        if ($user->merchant_id !== null) {
            return ! $contract instanceof VehicleLease && $contract->merchant_id === $user->merchant_id && $user->can(Permission::FinanceView->value);
        }

        return match (true) {
            $contract instanceof BillingPlan => $user->can(Permission::MerchantsView->value) && $user->seesActivity($contract->activity),
            $contract instanceof StorageContract => $user->canAny([Permission::StockManage->value, Permission::FinanceView->value, Permission::SettingsManage->value]),
            $contract instanceof VehicleLease => $user->can(Permission::FleetManage->value),
            default => false,
        };
    }

    /** Ajouter, supprimer : les mêmes droits que pour gérer le contrat */
    private function canManage(User $user, Model $contract): bool
    {
        if ($user->merchant_id !== null) {
            return false;
        }

        return match (true) {
            $contract instanceof BillingPlan => $user->can(Permission::RatesManage->value) && $user->seesActivity($contract->activity),
            $contract instanceof StorageContract => $user->canAny([Permission::SettingsManage->value, Permission::FinanceManage->value]),
            $contract instanceof VehicleLease => $user->can(Permission::FleetManage->value) && $user->can(Permission::FinanceManage->value),
            default => false,
        };
    }

    /** @return array<string, mixed> */
    private function document(ContractDocument $d, User $user): array
    {
        $staff = $user->merchant_id === null;

        return [
            'id' => $d->id,
            'kind' => $d->kind,
            'kind_label' => ContractDocument::KINDS[$d->kind] ?? $d->kind,
            'label' => $d->label,
            'name' => $d->name(),
            'signed_on' => $d->signed_on?->toDateString(),
            'is_pdf' => $d->file_mime === 'application/pdf',
            'added_on' => $d->created_at?->toDateString(),
            ...($staff ? [
                'client_visible' => $d->client_visible,
                'has_original' => $d->original_path !== null,
                'added_by' => $d->uploader?->name,
            ] : []),
        ];
    }
}
