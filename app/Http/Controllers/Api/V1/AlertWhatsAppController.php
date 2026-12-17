<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\Messaging\AlertWhatsApp;
use App\Services\Messaging\MessagesWhatsApp;
use App\Services\Messaging\MessagingException;
use App\Services\Messaging\QrWhatsAppLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * WhatsApp › Connexion : numéros à part, reliés en scannant un QR code. L'un envoie seulement les
 * alertes des administrateurs (/alert-whatsapp), l'autre les messages ordinaires quand la connexion
 * officielle n'est pas branchée (/qr-whatsapp). Essai, déconnexion. Réservé aux responsables de WhatsApp.
 */
class AlertWhatsAppController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $companyId = $this->companyId($request);

        return response()->json(['data' => $this->state($request, $companyId)]);
    }

    public function connect(Request $request): JsonResponse
    {
        $companyId = $this->companyId($request);
        $this->attempt(fn () => $this->line($request)->connect($companyId));

        return response()->json(['data' => $this->state($request, $companyId)]);
    }

    public function test(Request $request): JsonResponse
    {
        $companyId = $this->companyId($request);
        $message = $this->attempt(fn () => $this->line($request)->test($companyId, $request->user()->phone));

        return response()->json(['data' => ['to' => $message->to, 'status' => $message->status]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $companyId = $this->companyId($request);
        $this->attempt(fn () => $this->line($request)->disconnect($companyId));

        return response()->json(['data' => $this->state($request, $companyId)]);
    }

    private function line(Request $request): QrWhatsAppLine
    {
        return $request->route('line') === 'messages' ? app(MessagesWhatsApp::class) : app(AlertWhatsApp::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Request $request, int $companyId): array
    {
        $line = $this->line($request);
        $state = $line->state($companyId);

        // Numéro des messages : utilisé seulement tant que la connexion officielle n'est pas branchée
        if ($line instanceof MessagesWhatsApp) {
            $state['in_use'] = $line->inUse($companyId);
        }

        return $state;
    }

    private function companyId(Request $request): int
    {
        $user = $request->user();
        abort_if($user->merchant_id !== null || $user->company_id === null || ! $user->can(Permission::MessagingManage->value), 403);

        return (int) $user->company_id;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (MessagingException $e) {
            abort(422, $e->getMessage());
        }
    }
}
