<?php

namespace App\Http\Middleware;

use App\Models\AccessRole;
use App\Models\BillingPlan;
use App\Models\InteriorRate;
use App\Models\Merchant;
use App\Models\PricingGrid;
use App\Models\SecurityEvent;
use App\Services\Security\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Note dans le journal de sécurité les tarifs et les droits réellement modifiés, une fois la modification acceptée.
 */
class LogSensitiveChange
{
    /** Champs d'un contrat qui en changent le prix ou la durée (les notes ou les livreurs n'y sont pas) */
    private const PLAN_TERMS = ['formula', 'monthly_fee', 'included_quantity', 'overage_price', 'cheque_price', 'extra_kg_price', 'lot_price', 'lot_quantity', 'starts_on', 'ends_on'];

    public function __construct(private readonly SecurityLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $response->isSuccessful() && ($line = $this->line($request)) !== null) {
            $this->log->change($request->user(), ...$line);
        }

        return $response;
    }

    /** @return array{0: string, 1: string}|null */
    private function line(Request $request): ?array
    {
        $name = str((string) $request->route()->getName())->after('v1.')->toString();
        $grid = $request->route('pricing_grid');
        $grid = $grid instanceof PricingGrid ? $grid->name : (string) $request->input('name');
        $plan = $request->route('billingPlan');

        $text = match ($name) {
            'pricing-grids.store' => "Grille de tarifs créée : {$grid}",
            'pricing-grids.update' => $request->hasAny(['base_price', 'is_default']) ? "Grille de tarifs modifiée : {$grid}" : null,
            'pricing-grids.destroy' => "Grille de tarifs supprimée : {$grid}",
            'pricing-grids.rules' => "Prix des trajets modifiés : {$grid}",
            'pricing-grids.surcharges' => "Suppléments modifiés : {$grid}",
            'distribution-rates.update' => 'Tarifs de distribution modifiés : '.$this->client($request),
            'interior-rates.store', 'interior-rates.update', 'interior-rates.destroy' => 'Tarifs de l\'intérieur modifiés : '.$this->client($request),
            'interior-rates.import' => 'Tarifs de l\'intérieur importés : '.$this->client($request),
            'merchants.billing-plans.store' => 'Contrat créé : '.$this->client($request),
            'billing-plans.update' => $plan instanceof BillingPlan && $plan->wasChanged(self::PLAN_TERMS) ? 'Prix ou durée d\'un contrat modifiés : '.$this->client($request) : null,
            'billing-plans.destroy' => 'Contrat supprimé : '.$this->client($request),
            default => null,
        };
        if ($text !== null) {
            return [SecurityEvent::RATES, $text];
        }

        return match ($name) {
            'roles.store' => [SecurityEvent::RIGHTS, 'Rôle créé : '.$this->role($request)],
            'roles.update' => [SecurityEvent::RIGHTS, 'Droits d\'un rôle modifiés : '.$this->role($request)],
            'roles.destroy' => [SecurityEvent::RIGHTS, 'Rôle supprimé : '.$this->role($request)],
            default => null,
        };
    }

    private function role(Request $request): string
    {
        $role = $request->route('role');

        return $role instanceof AccessRole ? (string) $role->label : (string) $request->input('label');
    }

    private function client(Request $request): string
    {
        $merchant = $request->route('merchant');
        $plan = $request->route('billingPlan');
        $rate = $request->route('interiorRate');
        $id = match (true) {
            $merchant instanceof Merchant => $merchant->id,
            $plan instanceof BillingPlan => $plan->merchant_id,
            $rate instanceof InteriorRate => $rate->merchant_id,
            default => $request->integer('merchant_id') ?: null,
        };

        return $id === null ? 'grille commune' : (Merchant::find($id)?->business_name ?? 'un client');
    }
}
