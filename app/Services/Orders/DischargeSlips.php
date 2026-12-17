<?php

namespace App\Services\Orders;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Courier;
use App\Models\DischargeSlip;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;
use App\Services\Photos\DocumentPhoto;
use App\Support\SignatureImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Décharges à rendre aux clients (distribution, MAD) : le client remet la décharge au livreur au ramassage, le
 * destinataire la signe, le livreur la photographie pour valider la livraison et la rapporte. L'agence regroupe
 * les décharges signées d'un client sur un bon de remise, confié à un livreur (ou remis à l'agence) ; le client
 * signe le bon à la remise.
 */
class DischargeSlips
{
    public function __construct(private readonly OrderJournal $journal) {}

    /**
     * Courses livrées dont la décharge signée n'est pas encore rendue au client ni sur un bon.
     *
     * @return Collection<int, Order>
     */
    public function candidates(?int $merchantId = null, ?string $activity = null): Collection
    {
        return Order::query()
            ->where('requires_discharge', true)
            ->where('status', OrderStatus::Delivered->value)
            ->whereNull('discharge_slip_id')
            ->whereNull('discharge_returned_at')
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))
            ->when($activity, fn ($q) => $q->where('activity', $activity))
            ->with(['merchant.pickupZone', 'deliveryZone:id,name', 'deliveryCourier.user'])
            ->orderBy('merchant_id')->orderBy('delivered_at')->orderBy('id')
            ->get();
    }

    /**
     * Bon de remise des décharges d'un client : les décharges cochées, rapportées par le livreur choisi
     * (aucun : le client vient les chercher à l'agence).
     *
     * @param  list<int>  $orderIds
     */
    public function create(User $actor, Merchant $merchant, ?Courier $courier, array $orderIds, ?string $notes = null): DischargeSlip
    {
        $orderIds = array_values(array_unique($orderIds));

        return DB::transaction(function () use ($actor, $merchant, $courier, $orderIds, $notes) {
            $orders = Order::query()->whereIn('id', $orderIds)->where('merchant_id', $merchant->id)->lockForUpdate()->get();

            if ($orders->count() !== count($orderIds)) {
                throw new BusinessRuleException('Certaines courses sont introuvables ou n\'appartiennent pas à ce client.', 'order_ids');
            }

            foreach ($orders as $order) {
                if (! $order->requires_discharge) {
                    throw new BusinessRuleException("{$order->tracking_code} : pas de décharge demandée pour cette course.", 'order_ids');
                }
                if ($order->status !== OrderStatus::Delivered) {
                    throw new BusinessRuleException("{$order->tracking_code} : la course n'est pas encore livrée.", 'order_ids');
                }
                if ($order->discharge_slip_id !== null || $order->discharge_returned_at !== null) {
                    throw new BusinessRuleException("{$order->tracking_code} : décharge déjà sur un bon ou déjà rendue.", 'order_ids');
                }
            }

            $slip = DischargeSlip::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'courier_id' => $courier?->id,
                'reference' => 'TMP-'.Str::random(20),
                'status' => DischargeSlip::OPEN,
                'created_by' => $actor->id,
                'notes' => $notes,
            ]);
            $slip->forceFill(['reference' => sprintf('BD-%s-%05d', now()->format('ymd'), $slip->id)])->save();

            Order::whereKey($orders->modelKeys())->update(['discharge_slip_id' => $slip->id]);

            return $slip;
        });
    }

    /**
     * Remise des décharges au client : par le livreur du bon, ou à l'agence par l'équipe. Nom de la personne qui
     * reçoit, signature et/ou photo du bon signé. Les décharges décochées sortent du bon et restent à rendre.
     *
     * @param  list<int>|null  $orderIds  décharges effectivement remises (toutes par défaut)
     */
    public function handOver(User $actor, DischargeSlip $slip, string $receivedBy, ?string $signature, ?UploadedFile $photo, ?array $orderIds = null, ?float $lat = null, ?float $lng = null): DischargeSlip
    {
        if ($slip->status !== DischargeSlip::OPEN) {
            throw new BusinessRuleException('Ce bon de remise des décharges n\'est plus en cours.', 'status');
        }

        if ($actor->isCourier() && $actor->courier?->id !== $slip->courier_id) {
            throw new BusinessRuleException('Ce bon est confié à un autre livreur.', 'status');
        }

        $signatureData = SignatureImage::decode($signature);

        if ($signatureData === null && $photo === null) {
            throw new BusinessRuleException('Faites signer le client ou prenez une photo du bon signé.', 'signature');
        }

        DB::transaction(function () use ($actor, $slip, $receivedBy, $signatureData, $photo, $orderIds, $lat, $lng) {
            $orders = $slip->orders()->lockForUpdate()->get();
            $handed = $orderIds === null ? $orders : $orders->whereIn('id', $orderIds);

            if ($handed->isEmpty()) {
                throw new BusinessRuleException('Cochez au moins une décharge remise.', 'order_ids');
            }

            Order::whereKey($handed->modelKeys())->update(['discharge_returned_at' => now()]);
            foreach ($handed as $order) {
                $this->journal->record($order, $actor, OrderEventType::Note, [
                    'note' => "Décharge signée rendue au client (bon {$slip->reference}), reçue par {$receivedBy}",
                    'visible_to_merchant' => true,
                ]);
            }

            // Décharges non remises : elles sortent du bon et restent à rendre
            $missing = $orders->diff($handed);
            if ($missing->isNotEmpty()) {
                Order::whereKey($missing->modelKeys())->update(['discharge_slip_id' => null]);
                foreach ($missing as $order) {
                    $this->journal->record($order, $actor, OrderEventType::Note, [
                        'note' => "Décharge non remise avec le bon {$slip->reference} : reste à rendre au client",
                        'visible_to_merchant' => false,
                    ]);
                }
            }

            $dir = "discharge-slips/{$slip->id}";
            $stored = $photo ? app(DocumentPhoto::class)->store($slip->company, $photo, null, null, $dir) : null;
            $slip->forceFill([
                'status' => DischargeSlip::HANDED,
                'handed_at' => now(),
                'handed_by' => $actor->id,
                'received_by_name' => $receivedBy,
                'signature_path' => $signatureData !== null ? tap("{$dir}/signature.png", fn ($p) => Storage::disk('local')->put($p, $signatureData)) : null,
                'photo_path' => $stored['path'] ?? null,
                'lat' => $lat,
                'lng' => $lng,
            ])->save();
        });

        return $slip->refresh();
    }

    /**
     * Bon annulé avant la remise : les décharges sortent du bon et restent à rendre.
     */
    public function cancel(DischargeSlip $slip): DischargeSlip
    {
        if ($slip->status !== DischargeSlip::OPEN) {
            throw new BusinessRuleException('Seul un bon en cours peut être annulé.', 'status');
        }

        DB::transaction(function () use ($slip) {
            $slip->orders()->update(['discharge_slip_id' => null]);
            $slip->forceFill(['status' => DischargeSlip::CANCELLED])->save();
        });

        return $slip->refresh();
    }
}
