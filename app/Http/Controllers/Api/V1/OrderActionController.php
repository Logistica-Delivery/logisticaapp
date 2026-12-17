<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentType;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\TransitionOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\Courier;
use App\Models\IncidentReason;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Services\Orders\Cancellations;
use App\Services\Orders\OrderDecisions;
use App\Services\Orders\OrderDispatcher;
use App\Services\Orders\OrderFollowUps;
use App\Services\Orders\OrderJournal;
use App\Services\Orders\OrderLosses;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderWorkflow;
use App\Services\Photos\DocumentPhoto;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderActionController extends Controller
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly OrderDispatcher $dispatcher,
        private readonly OrderService $orders,
        private readonly OrderJournal $journal,
        private readonly OrderDecisions $decisions,
        private readonly OrderLosses $losses,
    ) {}

    public function transition(TransitionOrderRequest $request, Order $order): OrderResource
    {
        $data = $request->validated();

        $to = OrderStatus::from($data['status']);
        // Annulation, refus : motif obligatoire, et la course garde qui l'a fait
        $order = in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)
            ? Cancellations::cancel($this->workflow, $request->user(), $order, $to, $data)
            : $this->workflow->transition($request->user(), $order, $to, $data);

        return $this->detail($request, $order);
    }

    /**
     * Suite donnée à un colis non livré : relivrer, retourner au client, remettre en stock.
     */
    /**
     * Demande d'un agent : le chef de son service (ou le gérant du client) la valide ou la refuse.
     */
    public function approval(Request $request, Order $order, OrderService $orders): OrderResource
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['reason' => 'motif']);

        return OrderResource::make($orders->decideApproval($request->user(), $order, $data['approve'], $data['reason'] ?? null)->load(OrderController::loadDetailRelations($request)));
    }

    /**
     * Note de suivi de l'équipe (null : levée).
     */
    public function followUp(Request $request, Order $order, OrderFollowUps $followUps): OrderResource
    {
        $user = $request->user();
        abort_unless($user->merchant_id === null && ! $user->isCourier()
            && $user->canAny([Permission::OrdersDispatch->value, Permission::OrdersCreate->value]), 403);
        $data = $request->validate([
            'reason_id' => ['present', 'nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'date' => ['nullable', 'date'],
        ], [], ['reason_id' => 'note de suivi']);

        return OrderResource::make($followUps->set($user, $order, $data['reason_id'], $data['note'] ?? null, $data['date'] ?? null)
            ->load(OrderController::loadDetailRelations($request)));
    }

    /**
     * Reconduire la course : nouvelle course identique, à une autre date.
     */
    public function renew(Request $request, Order $order, OrderFollowUps $followUps): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can(Permission::OrdersCreate->value) && ($user->merchant_id === null ? ! $user->isCourier() : $user->merchant_id === $order->merchant_id), 403);
        $data = $request->validate([
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['date' => 'date de livraison']);
        $renewed = $followUps->renew($user, $order, $data['date'] ?? null, $data['note'] ?? null);

        return OrderResource::make($renewed->load(OrderController::loadDetailRelations($request)))->response()->setStatusCode(201);
    }

    public function decide(Request $request, Order $order): OrderResource
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'decision' => ['required', Rule::in([OrderDecisions::REDELIVER, OrderDecisions::RETURN, OrderDecisions::RESTOCK])],
            'date' => ['required_if:decision,redeliver', 'nullable', 'date', 'after_or_equal:today'],
            'courier_id' => ['nullable', 'integer', Rule::exists('couriers', 'id')->where('company_id', $request->user()->company_id)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['decision' => 'décision', 'date' => 'date de livraison', 'courier_id' => 'livreur']);

        return $this->detail($request, $this->decisions->decide($request->user(), $order, $data));
    }

    /**
     * Colis perdu : indemnité au client, retenue éventuelle sur la paie du livreur.
     */
    public function declareLost(Request $request, Order $order): OrderResource
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'compensation' => ['required', 'integer', 'min:0', 'max:100000000'],
            'courier_deduction' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'responsible_courier_id' => ['nullable', 'integer', Rule::exists('couriers', 'id')->where('company_id', $request->user()->company_id)],
        ], [], ['reason' => 'circonstances', 'compensation' => 'indemnité', 'courier_deduction' => 'retenue', 'responsible_courier_id' => 'livreur responsable']);

        return $this->detail($request, $this->losses->declare($request->user(), $order, $data));
    }

    public function assign(Request $request, Order $order): OrderResource
    {
        Gate::authorize('dispatch', Order::class);

        $data = $this->validateAssignment($request);

        $this->dispatcher->assign(
            $request->user(),
            $order,
            AssignmentType::from($data['type']),
            Courier::findOrFail($data['courier_id']),
        );

        return $this->detail($request, $order);
    }

    /**
     * Retire le livreur d'une mission : la course attend un autre livreur.
     */
    public function unassign(Request $request, Order $order): OrderResource
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'type' => ['required', Rule::enum(AssignmentType::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['type' => 'type de mission', 'reason' => 'motif']);

        $this->dispatcher->unassign($request->user(), $order, AssignmentType::from($data['type']), $data['reason'] ?? null);

        return $this->detail($request, $order);
    }

    /**
     * Retire le livreur de plusieurs courses (type facultatif : étape en cours de chaque course).
     */
    public function bulkUnassign(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
            'type' => ['nullable', Rule::enum(AssignmentType::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['type' => 'type de mission', 'reason' => 'motif']);

        $result = $this->dispatcher->unassignMany(
            $request->user(),
            $data['order_ids'],
            isset($data['type']) ? AssignmentType::from($data['type']) : null,
            $data['reason'] ?? null,
        );

        return response()->json(['data' => $result]);
    }

    public function bulkAssign(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $data = $this->validateAssignment($request, [
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
        ]);

        $result = $this->dispatcher->assignMany(
            $request->user(),
            $data['order_ids'],
            AssignmentType::from($data['type']),
            Courier::findOrFail($data['courier_id']),
        );

        return response()->json(['data' => $result]);
    }

    /**
     * Validation groupée des courses en attente (comme l'assignation groupée) :
     * chaque course est validée seule ; les refus sont renvoyés course par course.
     */
    public function bulkConfirm(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
        ]);

        $result = ['confirmed' => [], 'errors' => []];

        foreach (Order::whereIn('id', $data['order_ids'])->orderBy('id')->get() as $order) {
            if ($order->status !== OrderStatus::Pending) {
                $result['errors'][$order->id] = "Déjà « {$order->statusLabel()} » : pas à valider.";

                continue;
            }

            try {
                $this->workflow->transition($request->user(), $order, OrderStatus::Confirmed);
                $result['confirmed'][] = $order->id;
            } catch (BusinessRuleException|AuthorizationException $e) {
                $result['errors'][$order->id] = $e->getMessage();
            }
        }

        foreach (array_diff($data['order_ids'], $result['confirmed'], array_keys($result['errors'])) as $missing) {
            $result['errors'][$missing] = 'Course introuvable.';
        }

        return response()->json(['data' => $result]);
    }

    /**
     * Sélection de la liste : même jour de livraison, même créneau ou même lieu de livraison pour plusieurs courses.
     * Chaque course suit les règles de la modification (refusée une à une si elle est partie ou terminée).
     */
    public function bulkEdit(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $zone = Rule::exists('zones', 'id')->where('company_id', $request->user()->company_id)->where('is_active', true);
        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
            'delivery_scheduled_date' => ['sometimes', 'required', 'date', 'after_or_equal:today'],
            'delivery_time_slot' => ['sometimes', 'nullable', 'string', 'max:20'],
            'delivery_zone_id' => ['sometimes', 'required', 'integer', $zone],
        ], [], ['delivery_scheduled_date' => 'jour de livraison', 'delivery_zone_id' => 'lieu de livraison']);

        $changes = Arr::except($data, 'order_ids');
        if ($changes === []) {
            throw new BusinessRuleException('Indiquez ce qui change : le jour, le créneau ou le lieu de livraison.', 'order_ids');
        }
        if (isset($changes['delivery_scheduled_date'])) {
            $changes['delivery_scheduled_date'] = Carbon::parse($changes['delivery_scheduled_date'])->toDateString();
        }

        $result = ['updated' => [], 'errors' => []];
        foreach (Order::whereIn('id', $data['order_ids'])->orderBy('id')->get() as $order) {
            try {
                $this->orders->update($request->user(), $order, $changes);
                $result['updated'][] = $order->id;
            } catch (BusinessRuleException|AuthorizationException $e) {
                $result['errors'][$order->id] = $e->getMessage();
            }
        }
        foreach (array_diff($data['order_ids'], $result['updated'], array_keys($result['errors'])) as $missing) {
            $result['errors'][$missing] = 'Course introuvable.';
        }

        return response()->json(['data' => $result]);
    }

    /**
     * Courses non traitées : nouvelle date de livraison pour plusieurs courses d'un coup (le livreur pourra les faire
     * ce jour-là). Les courses déjà parties en livraison ou terminées sont refusées une à une.
     */
    public function bulkReschedule(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
            'date' => ['required', 'date', 'after_or_equal:today'],
        ], [], ['date' => 'nouvelle date']);

        $result = ['rescheduled' => [], 'errors' => []];
        foreach (Order::whereIn('id', $data['order_ids'])->orderBy('id')->get() as $order) {
            try {
                $this->orders->update($request->user(), $order, ['delivery_scheduled_date' => Carbon::parse($data['date'])->toDateString()]);
                $result['rescheduled'][] = $order->id;
            } catch (BusinessRuleException|AuthorizationException $e) {
                $result['errors'][$order->id] = $e->getMessage();
            }
        }
        foreach (array_diff($data['order_ids'], $result['rescheduled'], array_keys($result['errors'])) as $missing) {
            $result['errors'][$missing] = 'Course introuvable.';
        }

        return response()->json(['data' => $result]);
    }

    /** Courses non traitées : annuler plusieurs courses d'un coup (droit d'annuler, avant le départ en livraison) */
    public function bulkCancel(Request $request): JsonResponse
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:200'],
            'order_ids.*' => ['integer', 'distinct'],
            'reason_code' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        // Un seul motif (obligatoire) pour toutes les courses choisies
        $context = Cancellations::context($request->user(), $data['reason_code'] ?? null, $data['reason'] ?? null);

        $result = ['cancelled' => [], 'errors' => []];
        foreach (Order::whereIn('id', $data['order_ids'])->orderBy('id')->get() as $order) {
            try {
                $this->workflow->transition($request->user(), $order, OrderStatus::Cancelled, $context);
                $result['cancelled'][] = $order->id;
            } catch (BusinessRuleException|AuthorizationException $e) {
                $result['errors'][$order->id] = $e->getMessage();
            }
        }
        foreach (array_diff($data['order_ids'], $result['cancelled'], array_keys($result['errors'])) as $missing) {
            $result['errors'][$missing] = 'Course introuvable.';
        }

        return response()->json(['data' => $result]);
    }

    public function note(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('addNote', $order);

        $data = $request->validate([
            'note' => ['required_without:incident_reason_id', 'nullable', 'string', 'max:2000'],
            // Événement de la liste (« Le client demande un créneau »…) : simple information, la course continue
            'incident_reason_id' => ['nullable', 'integer'],
            // Heure donnée par le client (« 17:30 ») : heure de livraison ou heure de rappel selon l'événement
            'time' => ['nullable', 'date_format:H:i'],
            'visible_to_merchant' => ['sometimes', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ], [], ['incident_reason_id' => 'événement']);

        $reason = null;
        if (isset($data['incident_reason_id'])) {
            $reason = IncidentReason::availableTo($order->company_id)->find($data['incident_reason_id']);
            if ($reason === null || ! $reason->isNote() || ! $reason->forActivity($order->activity)) {
                throw new BusinessRuleException('Cet événement ne se signale pas comme une note : utilisez « Signaler » sur la course.', 'incident_reason_id');
            }
            if ($reason->requires_note && blank($data['note'] ?? null)) {
                throw new BusinessRuleException("« {$reason->label} » : ".($reason->note_hint ? mb_strtolower($reason->note_hint).' à préciser.' : 'précisez dans la note.'), 'note');
            }
            if ($reason->asks === 'delivery_time' && blank($data['time'] ?? null)) {
                throw new BusinessRuleException("« {$reason->label} » : indiquez l'heure.", 'time');
            }

            $this->orders->addInformation($request->user(), $order, $reason, $data['note'] ?? null, $data['time'] ?? null, $data['lat'] ?? null, $data['lng'] ?? null);

            return response()->json(['message' => 'Information envoyée.'], 201);
        }

        $this->orders->addNote(
            $request->user(),
            $order,
            filled($data['note'] ?? null) ? $data['note'] : null,
            $reason ? (bool) $reason->visible_to_client : ($data['visible_to_merchant'] ?? true),
            $data['lat'] ?? null,
            $data['lng'] ?? null,
            $reason,
        );

        return response()->json(['message' => 'Note ajoutée.'], 201);
    }

    /**
     * Livraison faite hors connexion avec un code client incorrect : vérifiée auprès du destinataire.
     */
    public function verifyDeliveryCode(Request $request, Order $order): OrderResource
    {
        Gate::authorize('dispatch', Order::class);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        if ($order->delivery_code_unverified_at === null) {
            throw new BusinessRuleException('Cette livraison n\'est pas à vérifier.', 'status');
        }

        DB::transaction(function () use ($request, $order, $data) {
            $order->forceFill(['delivery_code_unverified_at' => null])->save();
            $this->journal->record($order, $request->user(), OrderEventType::Note, [
                'note' => 'Livraison vérifiée auprès du destinataire (code saisi hors connexion incorrect)'.(filled($data['note'] ?? null) ? ' : '.$data['note'] : '.'),
                'visible_to_merchant' => false,
            ]);
        });

        return $this->detail($request, $order);
    }

    public function requestReturn(Request $request, Order $order): OrderResource
    {
        Gate::authorize('requestReturn', $order);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $this->orders->requestReturn($request->user(), $order, $data['note'] ?? null);

        return $this->detail($request, $order);
    }

    /**
     * Photo de preuve (ramassage, livraison, incident) prise par le livreur ou le personnel : version traitée
     * par le scanner, photo d'origine gardée à côté (réglage), informations de la prise. Renvoyée après une
     * coupure avec le même identifiant (client_ref), elle n'est gardée qu'une fois.
     */
    public function storeAttachment(Request $request, Order $order, DocumentPhoto $photos): JsonResponse
    {
        Gate::authorize('addAttachment', $order);

        $data = $request->validate([
            ...DocumentPhoto::rules('file'),
            'type' => ['required', Rule::in(['photo_pickup', 'photo_delivery', 'photo_incident', 'document'])],
            'note' => ['nullable', 'string', 'max:500'],
            'client_ref' => ['nullable', 'string', 'max:64'],
        ], [], ['file' => 'photo', 'file_original' => 'photo d\'origine']);

        $existing = filled($data['client_ref'] ?? null)
            ? $order->attachments()->where('client_ref', $data['client_ref'])->first() : null;

        $attachment = $existing ?? DB::transaction(function () use ($request, $order, $data, $photos) {
            $event = $this->journal->record($order, $request->user(), OrderEventType::ProofAdded, [
                'note' => $data['note'] ?? null,
                'meta' => ['attachment_type' => $data['type']],
            ]);

            $stored = $photos->store($order->company, $request->file('file'), $request->file('file_original'), $data['file_meta'] ?? null, "orders/{$order->id}");

            return OrderAttachment::create([
                ...$stored,
                'order_id' => $order->id,
                'event_id' => $event->id,
                'type' => $data['type'],
                'disk' => 'local',
                'client_ref' => $data['client_ref'] ?? null,
                'uploaded_by' => $request->user()->id,
            ]);
        });

        return response()->json(['data' => [
            'id' => $attachment->id,
            'type' => $attachment->type,
            'url' => route('v1.orders.attachments.show', [$order->id, $attachment->id], false),
        ]], $existing ? 200 : 201);
    }

    /**
     * Photo d'une course ; ?original=1 : la photo d'origine, avant le scanner (équipe seulement).
     */
    public function showAttachment(Request $request, Order $order, OrderAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $order);
        abort_unless($attachment->order_id === $order->id, 404);

        // Pièce jointe d'une étape interne : jamais pour le client ni pour un autre livreur
        $user = request()->user();
        if ($user->merchant_id !== null || $user->isCourier()) {
            $event = $attachment->event;
            abort_if($event !== null && ! $event->visible_to_merchant
                && ! ($event->actor_type === 'user' && (int) $event->actor_id === $user->id), 404);
        }

        if ($request->boolean('original')) {
            abort_unless($request->user()->merchant_id === null && $attachment->original_path !== null, 404);

            return Storage::disk($attachment->disk)->response($attachment->original_path);
        }

        return Storage::disk($attachment->disk)->response($attachment->path);
    }

    private function validateAssignment(Request $request, array $extra = []): array
    {
        return $request->validate([
            ...$extra,
            'type' => ['required', Rule::enum(AssignmentType::class)],
            'courier_id' => ['required', 'integer', Rule::exists('couriers', 'id')->where('company_id', $request->user()->company_id)],
        ], [], ['courier_id' => 'livreur', 'type' => 'type de mission']);
    }

    private function detail(Request $request, Order $order): OrderResource
    {
        return OrderResource::make($order->fresh()->load(OrderController::loadDetailRelations($request)));
    }
}
