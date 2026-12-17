<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Activity;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\DischargeSlip;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\DischargeSlips;
use App\Services\Photos\DocumentPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Décharges signées à rendre aux clients (distribution, MAD) : regroupées par client sur un bon de remise.
 */
class DischargeSlipController extends Controller
{
    public function __construct(private readonly DischargeSlips $slips) {}

    /**
     * Décharges à rendre par client, bons en cours et bons des 30 derniers jours.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeDispatch($request);
        $activity = $this->activity($request);

        $candidates = $this->slips->candidates(null, $activity)->groupBy('merchant_id')->map(fn ($orders) => [
            'merchant' => $this->merchantData($orders->first()->merchant),
            'orders' => $orders->map(fn (Order $o) => $this->orderData($o))->values(),
        ])->values();

        $slips = DischargeSlip::with(['merchant', 'courier.user'])->withCount('orders')
            ->when($activity, fn ($q) => $q->whereHas('orders', fn ($o) => $o->where('activity', $activity)))
            ->where(fn ($q) => $q->where('status', DischargeSlip::OPEN)->orWhere('updated_at', '>=', now()->subDays(30)))
            ->latest('id')->limit(100)->get();

        return response()->json([
            'candidates' => $candidates,
            'data' => $slips->map(fn (DischargeSlip $s) => $this->slipData($s)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeDispatch($request);
        $companyId = $request->user()->company_id;

        $data = $request->validate([
            'merchant_id' => ['required', 'integer', Rule::exists('merchants', 'id')->where('company_id', $companyId)],
            'courier_id' => ['nullable', 'integer', Rule::exists('couriers', 'id')->where('company_id', $companyId)],
            'order_ids' => ['required', 'array', 'min:1', 'max:500'],
            'order_ids.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['merchant_id' => 'client', 'courier_id' => 'livreur', 'order_ids' => 'décharges']);

        $slip = $this->slips->create(
            $request->user(),
            Merchant::findOrFail($data['merchant_id']),
            isset($data['courier_id']) ? Courier::findOrFail($data['courier_id']) : null,
            $data['order_ids'],
            $data['notes'] ?? null,
        );

        return response()->json(['data' => $this->detail($slip)], 201);
    }

    public function show(Request $request, DischargeSlip $dischargeSlip): JsonResponse
    {
        $this->authorizeView($request->user(), $dischargeSlip);

        return response()->json(['data' => $this->detail($dischargeSlip)]);
    }

    /**
     * Bons en cours confiés au livreur connecté.
     */
    public function mine(Request $request): JsonResponse
    {
        $courier = $request->user()->courier;
        abort_if($courier === null, 403);

        $slips = DischargeSlip::with(['merchant', 'courier.user'])->withCount('orders')
            ->where('courier_id', $courier->id)->where('status', DischargeSlip::OPEN)
            ->latest('id')->get();

        return response()->json(['data' => $slips->map(fn (DischargeSlip $s) => $this->slipData($s))]);
    }

    /**
     * Remise au client : par le livreur du bon, ou par l'équipe quand le client vient à l'agence.
     */
    public function handOver(Request $request, DischargeSlip $dischargeSlip): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isCourier() || ($user->merchant_id === null && $user->can(Permission::OrdersDispatch->value)), 403);

        $data = $request->validate([
            'received_by_name' => ['required', 'string', 'max:120'],
            'signature' => ['nullable', 'string', 'max:800000'],
            ...DocumentPhoto::rules('photo', false),
            'order_ids' => ['nullable', 'array'],
            'order_ids.*' => ['integer'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ], [], ['received_by_name' => 'nom de la personne qui reçoit']);

        $slip = $this->slips->handOver(
            $user,
            $dischargeSlip,
            trim($data['received_by_name']),
            $data['signature'] ?? null,
            $request->file('photo'),
            $data['order_ids'] ?? null,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
        );

        return response()->json(['data' => $this->detail($slip)]);
    }

    public function cancel(Request $request, DischargeSlip $dischargeSlip): JsonResponse
    {
        $this->authorizeDispatch($request);

        return response()->json(['data' => $this->detail($this->slips->cancel($dischargeSlip))]);
    }

    /**
     * Signature ou photo de la remise.
     */
    public function proof(Request $request, DischargeSlip $dischargeSlip, string $kind): StreamedResponse
    {
        $this->authorizeView($request->user(), $dischargeSlip);

        $path = $kind === 'signature' ? $dischargeSlip->signature_path : $dischargeSlip->photo_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    private function authorizeDispatch(Request $request): void
    {
        $user = $request->user();
        abort_unless($user->merchant_id === null && $user->can(Permission::OrdersDispatch->value), 403);
    }

    private function authorizeView(User $user, DischargeSlip $slip): void
    {
        abort_unless(match (true) {
            $user->merchant_id !== null => $user->merchant_id === $slip->merchant_id,
            $user->isCourier() => $user->courier?->id === $slip->courier_id,
            default => $user->can(Permission::OrdersView->value),
        }, 403);
    }

    private function detail(DischargeSlip $slip): array
    {
        $slip->load(['merchant.pickupZone', 'courier.user', 'creator', 'orders' => fn ($q) => $q->with(['deliveryZone:id,name', 'deliveryCourier.user'])->orderBy('id')]);

        return [
            ...$this->slipData($slip),
            'company' => $slip->company?->name,
            'created_by' => $slip->creator?->name,
            'notes' => $slip->notes,
            'orders' => $slip->orders->map(fn (Order $o) => $this->orderData($o))->values(),
            'signature_url' => $slip->signature_path ? "/api/v1/discharge-slips/{$slip->id}/proof/signature" : null,
            'photo_url' => $slip->photo_path ? "/api/v1/discharge-slips/{$slip->id}/proof/photo" : null,
        ];
    }

    private function slipData(DischargeSlip $slip): array
    {
        return [
            'id' => $slip->id,
            'reference' => $slip->reference,
            'status' => $slip->status,
            'status_label' => $slip->statusLabel(),
            'merchant' => $this->merchantData($slip->merchant),
            'courier' => $slip->courier ? ['id' => $slip->courier->id, 'name' => $slip->courier->user?->name, 'phone' => $slip->courier->user?->phone] : null,
            'orders_count' => $slip->orders_count ?? $slip->orders()->count(),
            'created_at' => $slip->created_at,
            'handed_at' => $slip->handed_at,
            'received_by_name' => $slip->received_by_name,
        ];
    }

    private function merchantData(?Merchant $merchant): ?array
    {
        return $merchant ? [
            'id' => $merchant->id,
            'business_name' => $merchant->business_name,
            'phone' => $merchant->phone,
            'zone' => $merchant->pickupZone?->name,
            'address' => $merchant->pickup_address,
        ] : null;
    }

    private function orderData(Order $o): array
    {
        return [
            'id' => $o->id,
            'tracking_code' => $o->tracking_code,
            'recipient_name' => $o->recipient_name,
            'recipient_phone' => $o->recipient_phone,
            'zone' => $o->deliveryZone?->name,
            'delivered_at' => $o->delivered_at,
            'received_by_name' => $o->received_by_name,
            'discharge_note' => $o->discharge_note,
            'discharge_returned_at' => $o->discharge_returned_at,
            'delivery_courier' => $o->deliveryCourier ? ['id' => $o->deliveryCourier->id, 'name' => $o->deliveryCourier->user?->name] : null,
        ];
    }

    /** Activité choisie dans les écrans Courses (vide : toutes) */
    private function activity(Request $request): ?string
    {
        return $request->validate(['activity' => ['nullable', Rule::enum(Activity::class)]])['activity'] ?? null;
    }
}
