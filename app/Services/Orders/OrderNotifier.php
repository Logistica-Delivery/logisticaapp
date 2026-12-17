<?php

namespace App\Services\Orders;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderProposal;
use App\Models\User;
use App\Notifications\OrderAlert;
use App\Services\Departments\Departments;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Décide qui alerter pour chaque action sur une course. L'auteur de l'action
 * n'est jamais notifié de sa propre action.
 */
class OrderNotifier
{
    public function notify(Order $order, OrderEvent $event, ?User $actor): void
    {
        $order->loadMissing('merchant');
        $code = $order->tracking_code;
        $merchantName = $order->merchant->business_name;
        $reason = $event->incidentReason?->label;
        $note = $event->note ? ' « '.$event->note.' »' : '';
        $actorIsMerchant = $actor?->merchant_id !== null;

        $toMerchant = null;
        $toStaff = null;

        switch ($event->type) {
            case OrderEventType::Created:
                $toStaff = ['new_order', "Nouvelle course {$code}", "{$merchantName} → {$order->deliveryZone?->name}"];
                break;

            case OrderEventType::Assigned:
                $courierUser = User::find($event->meta['courier_user_id'] ?? null);
                if ($courierUser) {
                    // Acceptée d'office : le livreur n'a rien à répondre, il y va
                    $this->send(collect([$courierUser]), $actor, $order, 'new_mission',
                        'Nouvelle mission : '.($event->meta['type_label'] ?? ''), "{$code} · {$merchantName}".(! empty($event->meta['accepted']) ? ' · confiée d\'office' : ''),
                        extra: ['assignment_id' => $event->assignment_id]);
                }
                break;

            case OrderEventType::Unassigned:
                // Mission retirée par le dispatch : le livreur est prévenu de ne pas y aller
                $courierUser = User::find($event->meta['courier_user_id'] ?? null);
                if ($courierUser) {
                    $this->send(collect([$courierUser]), $actor, $order, 'mission_removed',
                        'Mission retirée : '.($event->meta['type_label'] ?? ''), "{$code} · {$merchantName} : n'y allez pas.".$note);
                }
                break;

            case OrderEventType::AssignmentRefused:
                $toStaff = ! empty($event->meta['impediment'])
                    ? ['mission_refused', "Empêchement sur {$code}", ($event->actor_name ?? 'Le livreur').' ne peut pas faire la mission.'.$note]
                    : ['mission_refused', "Mission refusée {$code}", ($event->actor_name ?? 'Le livreur').' a refusé la mission.'.$note];
                break;

            case OrderEventType::Note:
                // Événement de la liste (« Le client demande un créneau ») : son libellé, puis la précision
                if ($reason !== null) {
                    $note = ' '.$reason.($event->note ? ' « '.$event->note.' »' : '');
                }
                if ($actorIsMerchant) {
                    $toStaff = ['note', "Note du client sur {$code}", $merchantName.' :'.$note];
                } else {
                    if ($event->visible_to_merchant) {
                        $toMerchant = ['note', "Note sur votre colis {$code}", trim(($event->actor_name ?? '').' :'.$note)];
                    }
                    // Note d'un livreur : toujours signalée au dispatch, même invisible pour le client
                    if ($actor?->isCourier()) {
                        $toStaff = ['note', "Note du livreur sur {$code}", trim(($event->actor_name ?? '').' :'.$note)];
                    }
                }
                break;

            case OrderEventType::ExpenseAdded:
                if ($event->visible_to_merchant) {
                    $toMerchant = ['expense', "Frais sur votre colis {$code}", (string) $event->note];
                }
                if ($actor?->isCourier()) {
                    $toStaff = ['expense', "Frais déclarés sur {$code}", trim(($event->actor_name ?? '').' : '.$event->note)];
                }
                break;

            case OrderEventType::ReturnRequested:
                $toStaff = $actorIsMerchant
                    ? ['return_requested', "Décision du client {$code}", $merchantName.' demande le retour du colis.'.$note]
                    : ['return_requested', "Retour demandé pour {$code}", ($event->actor_name ?: 'L\'agence').' a demandé le retour du colis.'.$note];
                // Retour décidé par l'agence : le client l'apprend, avec la raison
                if (! $actorIsMerchant) {
                    $toMerchant = ['return_requested', "Retour du colis {$code}", ($order->return_cause?->merchantLabel() ?? 'Le colis vous sera retourné').'.'.$note];
                }
                break;

            case OrderEventType::StatusChanged:
            case OrderEventType::Incident:
                // Report ou retour signalé par le livreur, à valider (avant ou après le départ)
                $proposal = $event->type === OrderEventType::Incident
                    ? OrderProposal::withoutGlobalScopes()->where('order_event_id', $event->id)->first() : null;
                [$toMerchant, $toStaff] = $proposal !== null ? [
                    ['proposal', "À confirmer : {$code}", "Le livreur indique : {$reason}.{$note} {$proposal->summary()} : confirmez-le ou refusez-le dans le suivi du colis."],
                    ['proposal', "À valider : {$code}", trim("{$reason}{$note}")." · {$proposal->summary()} demandé par le livreur."],
                ] : $this->forStatus($order, $event, $actorIsMerchant, $reason, $note);
                break;

            default:
                break;
        }

        // Course envoyée par une application qui prévient elle-même le client (Jibiat Marchand) : pas de doublon
        if ($toMerchant && ! $order->merchant_alerts_muted) {
            $this->send($this->merchantUsers($order), $actor, $order, ...$toMerchant);
        }

        if ($toStaff) {
            $this->send($this->dispatchers($order), $actor, $order, ...$toStaff, extra: $this->fieldReport($event, $actor));
        }
    }

    /**
     * Livraison : montant encaissé incomplet, ou paiement annoncé « reçu par l'entreprise » à retrouver sur le relevé.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function moneyAlert(Order $order, string $note): ?array
    {
        $code = $order->tracking_code;
        if ((int) $order->collected_amount < (int) $order->cod_amount) {
            return ['collected_short', "Montant incomplet {$code}", 'Encaissé '.Money::format((int) $order->collected_amount).' sur '.Money::format((int) $order->cod_amount).'.'.$note];
        }
        $collection = $order->cashCollection()->first();
        if ($collection?->awaitsConfirmation()) {
            return ['payment_to_confirm', "Paiement à confirmer {$code}", $collection->method->label().' de '.Money::format((int) $collection->amount_collected)
                .' annoncé reçu par l\'entreprise (réf. '.$collection->transaction_ref.'). Vérifiez le relevé puis confirmez-le à la caisse.'];
        }

        return null;
    }

    /**
     * @return array{0: ?array, 1: ?array}
     */
    private function forStatus(Order $order, OrderEvent $event, bool $actorIsMerchant, ?string $reason, string $note): array
    {
        $code = $order->tracking_code;
        $why = $reason ? " Motif : {$reason}." : '';
        $date = $event->rescheduled_to?->format('d/m/Y');

        return match ($event->to_status) {
            OrderStatus::PickedUp => [['picked_up', "Colis {$code} récupéré", 'Votre colis a été récupéré par notre livreur.'
                .($order->handed_by_name ? " Remis par {$order->handed_by_name}".($order->handed_by_role ? " ({$order->handed_by_role})" : '').'.' : '')], null],
            OrderStatus::OutForDelivery => [['out_for_delivery', "Colis {$code} en chemin", 'Votre colis est en cours de livraison.'], null],
            OrderStatus::Delivered => $order->is_shipping
                ? [['delivered', "Colis {$code} expédié", "Déposé chez {$order->shipping_carrier}. Frais d'expédition : ".Money::format((int) $order->shipping_fee).'.'], null]
                : [['delivered', "Colis {$code} livré", 'Votre colis a été livré.'
                    .($order->received_by_name ? " Reçu par {$order->received_by_name}".($order->received_by_role ? " ({$order->received_by_role})" : '').'.' : '')], $this->moneyAlert($order, $note)],
            // Report ou retour signalé par le livreur, à valider : le client confirme ou refuse dans son espace
            OrderStatus::DeliveryFailed => [
                ['incident', "Échec de livraison {$code}", "La livraison n'a pas pu être effectuée.{$why}{$note}"
                    // Refusé ou tentatives épuisées : le colis repart chez le client
                    .($order->return_requested && $order->return_cause ? ' '.$order->return_cause->merchantLabel().'.' : '')],
                ['incident', "Échec de livraison {$code}", trim("{$reason}{$note}")],
            ],
            OrderStatus::Rescheduled => [
                $actorIsMerchant ? null : ['rescheduled', "Livraison reportée {$code}", "Livraison reportée au {$date}.{$why}{$note}"],
                $actorIsMerchant
                    ? ['rescheduled', "Décision du client {$code}", "{$order->merchant->business_name} : relivrer le {$date}.{$note}"]
                    : ['rescheduled', "Livraison reportée {$code}", "Reportée au {$date}.{$why}{$note}"],
            ],
            OrderStatus::Confirmed => $event->from_status === OrderStatus::Pending
                ? [! empty($event->meta['auto'])
                    // Validée automatiquement à l'enregistrement
                    ? ['confirmed', "Course {$code} reçue et validée", $this->receivedLine($order, $event->meta['postponed'] ?? null)]
                    : ['confirmed', "Course {$code} validée", 'Votre course a été validée. Le livreur passe bientôt.'], null]
                : [null, ['pickup_failed', "Échec du ramassage {$code}", trim("{$reason}{$note}")]],
            OrderStatus::Returned => [['returned', "Colis {$code} retourné", 'Le colis vous a été retourné.'], null],
            OrderStatus::Rejected => [['rejected', "Course {$code} refusée", 'La course a été refusée'.Cancellations::byWhom($order).'.'.$note], null],
            OrderStatus::Cancelled => $actorIsMerchant
                ? [null, ['cancelled', "Course {$code} annulée", 'Le client a annulé la course.'.$note]]
                : [['cancelled', "Course {$code} annulée", 'La course a été annulée'.Cancellations::byWhom($order).'.'.$note], null],
            default => [null, null],
        };
    }

    /**
     * @return Collection<int, User>
     */
    private function merchantUsers(Order $order): Collection
    {
        // Employé limité à ses départements : seulement les courses qu'ils envoient ou reçoivent
        $departments = app(Departments::class);

        return User::where('merchant_id', $order->merchant_id)->where('status', 'active')->get()
            ->filter(function (User $user) use ($departments, $order) {
                $scope = $departments->scopeFor($user);

                return $scope === null || in_array((int) $order->department_id, $scope, true) || in_array((int) $order->to_department_id, $scope, true)
                    || (int) $order->created_by === $user->id;
            })->values();
    }

    /**
     * Administrateurs et dispatchers de l'entreprise.
     *
     * @return Collection<int, User>
     */
    private function dispatchers(Order $order): Collection
    {
        return User::forCompany($order->company_id)
            ->where('status', 'active')
            ->role([Role::Admin->value, Role::ActivityManager->value, Role::Dispatcher->value])
            ->get();
    }

    /**
     * @param  Collection<int, User>  $users
     */
    /**
     * Remontée terrain d'un livreur : signalée comme telle (son, journal « Remontées terrain »).
     *
     * @return array<string, mixed>
     */
    private function fieldReport(OrderEvent $event, ?User $actor): array
    {
        if (! $actor?->isCourier() || ! OrderEvent::whereKey($event->id)->fieldReports()->exists()) {
            return [];
        }

        return ['field' => true, 'severity' => $event->fieldKind() === 'note' ? 'note' : 'alert', 'event_id' => $event->id];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function send(Collection $users, ?User $actor, Order $order, string $kind, string $title, string $body, array $extra = []): void
    {
        $users = $users->reject(fn (User $u) => $actor !== null && $u->is($actor));

        if ($users->isNotEmpty()) {
            Notification::send($users, new OrderAlert($order, $kind, $title, $body, $extra));
        }
    }

    /** « Livraison aujourd'hui pour Awa K. (Yopougon). » ou « Livraison le vendredi 6 novembre (…) pour … » */
    private function receivedLine(Order $order, ?string $postponed): string
    {
        $order->loadMissing('deliveryZone');
        $who = trim(($order->recipient_name ?: $order->recipient_phone).($order->deliveryZone ? " ({$order->deliveryZone->name})" : ''));
        $today = CarbonImmutable::now(Company::find($order->company_id)?->timezone ?: config('app.timezone'))->toDateString();
        $day = $order->delivery_scheduled_date;
        $when = $day === null || $day->toDateString() <= $today ? 'aujourd\'hui'
            : 'le '.$day->locale('fr')->isoFormat('dddd D MMMM').($postponed ? " ({$postponed})" : '');

        return "Livraison {$when} pour {$who}. Le livreur passe bientôt chercher le colis.";
    }
}
