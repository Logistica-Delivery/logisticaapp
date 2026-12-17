<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SupplyMovementType;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\SupplyItem;
use App\Models\SupplyLevel;
use App\Models\SupplyLocation;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Services\Supplies\SupplyRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Magasin (Équipe › Véhicules et atelier › Magasin) : articles (pièces, consommables, équipements des livreurs,
 * téléphones, outillage), entrées, sorties, pertes, inventaire, journal des mouvements ; dotations (remise d'articles
 * à un mécanicien, un livreur ou un membre de l'équipe, retour au magasin). Droit « Magasin ».
 */
class SupplyController extends Controller
{
    private const MOVEMENT_RELATIONS = ['item', 'user', 'location.user', 'counterpart.user'];

    public function __construct(private readonly SupplyRoom $room) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->room->store($request->user()->company_id);
        $quantities = SupplyLevel::where('supply_location_id', $store->id)->pluck('quantity', 'supply_item_id');
        $held = $this->heldTotals();
        $items = SupplyItem::query()->orderBy('name')->get()
            ->map(fn (SupplyItem $item) => $this->present($item, (int) ($quantities[$item->id] ?? 0), (int) ($held[$item->id] ?? 0)));
        $active = $items->where('is_active', true);

        return response()->json([
            'data' => $items->values(),
            'summary' => [
                'items' => $active->count(),
                'low' => $active->where('is_low', true)->where('quantity', '>', 0)->count(),
                'out' => $active->where('is_low', true)->where('quantity', '<=', 0)->count(),
                'value' => (int) $active->sum('value'),
                // Valeur de ce qui est remis aux mécaniciens et aux livreurs
                'held_value' => (int) $active->sum(fn (array $i) => $i['held'] * $i['unit_cost']),
            ],
            'categories' => SupplyItem::CATEGORIES,
            'units' => SupplyItem::UNITS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        // Stock de départ : une première entrée au prix indiqué
        $initial = (int) ($request->validate(['quantity' => ['nullable', 'integer', 'min:0', 'max:1000000']], [], ['quantity' => 'quantité'])['quantity'] ?? 0);
        $item = SupplyItem::create([...$data, 'company_id' => $request->user()->company_id]);
        if ($initial > 0) {
            $this->room->receive($request->user(), $item, $initial, $item->unit_cost ?: null, null, 'Stock de départ');
        }

        return response()->json(['data' => $this->present($item->fresh(), $initial, 0)], 201);
    }

    public function update(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $supplyItem->update($this->validated($request, $supplyItem));

        return response()->json(['data' => $this->presentFresh($supplyItem)]);
    }

    /** Entrée, sortie, perte ou inventaire d'un article */
    public function move(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(SupplyMovementType::class)],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            // Perte ou inventaire dans la dotation de cette personne (sinon : au magasin)
            'user_id' => ['nullable', 'integer'],
        ], [], ['quantity' => 'quantité', 'unit_cost' => 'prix d\'achat', 'supplier' => 'fournisseur', 'note' => 'motif', 'receipt' => 'facture']);
        $user = $request->user();
        $note = $data['note'] ?? null;
        $holder = isset($data['user_id']) ? $this->person($request, $data['user_id']) : null;

        $movement = match (SupplyMovementType::from($data['type'])) {
            SupplyMovementType::Receipt => $this->room->receive($user, $supplyItem, $data['quantity'], $data['unit_cost'] ?? null, $data['supplier'] ?? null, $note, $request->file('receipt')),
            SupplyMovementType::Issue => $this->room->issue($user, $supplyItem, $data['quantity'], $note),
            SupplyMovementType::Loss => $this->room->lose($user, $supplyItem, $data['quantity'], $note, $holder),
            SupplyMovementType::Adjustment => $this->room->count($user, $supplyItem, $data['quantity'], $note, $holder),
            default => abort(422, 'Ce mouvement se fait depuis les dotations.'),
        };

        return response()->json([
            'data' => $this->presentFresh($supplyItem),
            // Inventaire sans écart : aucun mouvement
            'movement' => $movement ? $this->presentMovement($movement->load(self::MOVEMENT_RELATIONS)) : null,
        ], 201);
    }

    /** Remise à une personne (mécanicien, livreur, équipe) : du magasin vers sa dotation */
    public function handOver(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $data = $this->transferData($request);
        $this->room->handOver($request->user(), $supplyItem, $this->person($request, $data['user_id']), $data['quantity'], $data['note'] ?? null);

        return response()->json(['data' => $this->presentFresh($supplyItem)], 201);
    }

    /** Retour au magasin d'un article remis à une personne */
    public function takeBack(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $data = $this->transferData($request);
        $this->room->takeBack($request->user(), $supplyItem, $this->person($request, $data['user_id']), $data['quantity'], $data['note'] ?? null);

        return response()->json(['data' => $this->presentFresh($supplyItem)], 201);
    }

    /**
     * Dotations : ce que détient chaque personne, et les personnes à qui on peut remettre un article.
     */
    public function holders(Request $request): JsonResponse
    {
        $people = User::query()->where('company_id', $request->user()->company_id)->whereNull('merchant_id')
            ->where('status', UserStatus::Active)->with('roles')->orderBy('name')->get();
        $locations = SupplyLocation::query()->where('kind', SupplyLocation::HOLDER)->whereNotNull('user_id')
            ->with(['user.roles', 'levels' => fn ($q) => $q->where('quantity', '>', 0)->with('item')])->get()
            ->filter(fn (SupplyLocation $l) => $l->user !== null && $l->levels->isNotEmpty());

        return response()->json([
            'data' => $locations->map(function (SupplyLocation $location) {
                $lines = $location->levels->filter(fn (SupplyLevel $l) => $l->item !== null)->map(fn (SupplyLevel $l) => [
                    'item_id' => $l->supply_item_id,
                    'name' => $l->item->name,
                    'category_label' => SupplyItem::CATEGORIES[$l->item->category] ?? $l->item->category,
                    'unit' => $l->item->unit,
                    'quantity' => $l->quantity,
                    'value' => $l->quantity * $l->item->unit_cost,
                ])->sortBy('name')->values();

                return [
                    'user_id' => $location->user_id,
                    'name' => $location->user->name,
                    'role_label' => $location->user->roleLabel(),
                    'is_active' => $location->user->status === UserStatus::Active,
                    'lines' => $lines,
                    'value' => (int) $lines->sum('value'),
                ];
            })->sortBy('name')->values(),
            'people' => $people->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role_label' => $u->roleLabel()])->values(),
        ]);
    }

    public function movements(Request $request): JsonResponse
    {
        $type = SupplyMovementType::tryFrom((string) $request->query('type'));
        $movements = SupplyMovement::query()->with(self::MOVEMENT_RELATIONS)
            ->when($request->query('item'), fn ($q, $id) => $q->where('supply_item_id', (int) $id))
            ->when($request->query('user'), fn ($q, $id) => $q->whereHas('location', fn ($l) => $l->where('user_id', (int) $id)))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->latest('id')->paginate(50);

        return response()->json([
            'data' => collect($movements->items())->map(fn (SupplyMovement $m) => $this->presentMovement($m))->values(),
            'meta' => ['current_page' => $movements->currentPage(), 'last_page' => $movements->lastPage(), 'total' => $movements->total()],
            'types' => collect(SupplyMovementType::cases())->mapWithKeys(fn (SupplyMovementType $t) => [$t->value => $t->label()]),
        ]);
    }

    public function receipt(SupplyMovement $supplyMovement): StreamedResponse
    {
        abort_unless($supplyMovement->receipt_path !== null, 404);

        return Storage::disk('local')->response($supplyMovement->receipt_path);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SupplyItem $item = null): array
    {
        $companyId = $request->user()->company_id;
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupplyItem::CATEGORIES))],
            'name' => ['required', 'string', 'max:120', Rule::unique('supply_items', 'name')->where('company_id', $companyId)->ignore($item?->id)],
            'reference' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', Rule::in(SupplyItem::UNITS)],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.unique' => 'Un article porte déjà ce nom.'], [
            'category' => 'catégorie', 'name' => 'nom', 'reference' => 'référence', 'unit' => 'unité', 'unit_cost' => 'prix d\'achat',
            'low_stock_threshold' => 'seuil d\'alerte',
        ]);
        $data['unit_cost'] = (int) ($data['unit_cost'] ?? 0);

        return $data;
    }

    /** @return array<string, mixed> */
    private function transferData(Request $request): array
    {
        return $request->validate([
            'user_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['user_id' => 'personne', 'quantity' => 'quantité', 'note' => 'précisions']);
    }

    /** Une personne de l'entreprise (mécanicien, livreur, équipe), jamais un compte client */
    private function person(Request $request, int $id): User
    {
        return User::query()->where('company_id', $request->user()->company_id)->whereNull('merchant_id')->findOrFail($id);
    }

    /** @return array<int, int> quantité remise aux personnes, par article */
    private function heldTotals(?int $itemId = null): array
    {
        return SupplyLevel::query()
            ->whereHas('location', fn ($q) => $q->where('kind', SupplyLocation::HOLDER))
            ->when($itemId, fn ($q) => $q->where('supply_item_id', $itemId))
            ->groupBy('supply_item_id')->selectRaw('supply_item_id, SUM(quantity) AS quantity')
            ->pluck('quantity', 'supply_item_id')->map(fn ($q) => (int) $q)->all();
    }

    /** @return array<string, mixed> */
    private function presentFresh(SupplyItem $item): array
    {
        $inStore = (int) SupplyLevel::where('supply_item_id', $item->id)
            ->where('supply_location_id', $this->room->store($item->company_id)->id)->value('quantity');

        return $this->present($item->fresh(), $inStore, $this->heldTotals($item->id)[$item->id] ?? 0);
    }

    /** @return array<string, mixed> */
    private function present(SupplyItem $item, int $quantity, int $held): array
    {
        return [
            ...$item->only(['id', 'category', 'name', 'reference', 'unit', 'unit_cost', 'low_stock_threshold', 'notes', 'is_active']),
            'category_label' => SupplyItem::CATEGORIES[$item->category] ?? $item->category,
            'quantity' => $quantity,
            // Remis aux mécaniciens et aux livreurs (hors magasin)
            'held' => $held,
            'value' => $quantity * $item->unit_cost,
            'is_low' => $item->isLow($quantity),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMovement(SupplyMovement $m): array
    {
        return [
            'id' => $m->id,
            'item_id' => $m->supply_item_id,
            'item' => $m->item?->name,
            'unit' => $m->item?->unit,
            'type' => $m->type->value,
            'type_label' => $m->type->label(),
            'quantity_change' => $m->quantity_change,
            'quantity_after' => $m->quantity_after,
            'unit_cost' => $m->unit_cost,
            'amount' => $m->unit_cost !== null ? abs($m->quantity_change) * $m->unit_cost : null,
            'supplier' => $m->supplier,
            // Où le mouvement a lieu (magasin ou personne) et, pour une remise ou un retour, l'autre côté
            'location' => $m->location?->label(),
            'counterpart' => $m->counterpart?->label(),
            'repair_id' => $m->repair_id,
            'note' => $m->note,
            'user' => $m->user?->name,
            'receipt_url' => $m->receipt_path ? "/api/v1/supplies/movements/{$m->id}/receipt" : null,
            'created_at' => $m->created_at,
        ];
    }
}
