<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\ContractDocument;
use App\Models\Merchant;
use App\Models\StorageContract;
use App\Models\User;
use App\Models\VehicleLease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Papiers des contrats (contrat signé, avenant…) : distribution et MAD, stockage, location de véhicule. Ceux qui
 * gèrent le contrat ajoutent et suppriment ; le client voit dans son espace les papiers qui lui sont montrés.
 */
class ContractDocumentTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->travelTo('2026-11-10 10:00:00');
        Storage::fake('local');
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function plan(string $formula = 'mad_contract'): BillingPlan
    {
        $id = $this->as($this->admin)->postJson("/api/v1/merchants/{$this->merchant->id}/billing-plans", [
            'formula' => $formula, 'monthly_fee' => 150000, 'included_quantity' => 100, 'overage_price' => 800,
            'delivery_delay' => '48h', 'starts_on' => '2026-11-01',
        ])->assertCreated()->json('data.id');

        return BillingPlan::findOrFail($id);
    }

    private function pdf(string $name = 'contrat.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 40, 'application/pdf');
    }

    public function test_team_attaches_papers_to_a_mad_contract(): void
    {
        $plan = $this->plan();
        $url = "/api/v1/contracts/billing_plan/{$plan->id}/documents";

        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('can_manage', true)->assertJsonPath('kinds.0.value', 'signed');
        // Fichier obligatoire, formats acceptés : photo ou PDF
        $this->postJson($url, ['kind' => 'signed'])->assertJsonValidationErrors('file');
        $this->postJson($url, ['kind' => 'signed', 'file' => UploadedFile::fake()->create('contrat.exe', 10, 'application/octet-stream')])->assertJsonValidationErrors('file');

        $signed = $this->postJson($url, ['kind' => 'signed', 'label' => 'Contrat n° 2026-014', 'signed_on' => '2026-10-28', 'file' => $this->pdf()])
            ->assertCreated()->assertJsonPath('data.name', 'Contrat n° 2026-014')->assertJsonPath('data.client_visible', true)
            ->assertJsonPath('data.is_pdf', true)->assertJsonPath('data.added_by', $this->admin->name)->json('data.id');
        // Photo passée au scanner : l'original est gardé (réglage par défaut)
        $amendment = $this->post($url, ['kind' => 'amendment', 'client_visible' => '0', 'file' => UploadedFile::fake()->image('avenant.jpg'),
            'file_original' => UploadedFile::fake()->image('original.jpg'), 'file_meta' => json_encode(['scanned' => true])], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.name', 'Avenant')->assertJsonPath('data.client_visible', false)->assertJsonPath('data.has_original', true)->json('data.id');

        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->get("/api/v1/contract-documents/{$signed}/file")->assertOk();
        $this->get("/api/v1/contract-documents/{$amendment}/file?original=1")->assertOk();
        // La liste des contrats compte les papiers
        $this->getJson('/api/v1/billing-plans')->assertOk()->assertJsonPath('data.0.documents_count', 2);
        $this->getJson("/api/v1/merchants/{$this->merchant->id}/billing-plans")->assertOk()->assertJsonPath('data.0.documents_count', 2);

        // Le dispatch voit le contrat mais ne le gère pas : ni ajout, ni suppression
        $this->as($this->dispatcher)->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('can_manage', false);
        $this->postJson($url, ['kind' => 'signed', 'file' => $this->pdf()])->assertForbidden();
        $this->deleteJson("/api/v1/contract-documents/{$signed}")->assertForbidden();
        // Un livreur : rien
        $this->as($this->courierA->user)->getJson($url)->assertForbidden();
        $this->get("/api/v1/contract-documents/{$signed}/file", ['Accept' => 'application/json'])->assertForbidden();

        // Suppression : le fichier est effacé
        $path = ContractDocument::findOrFail($signed)->file_path;
        Storage::disk('local')->assertExists($path);
        $this->as($this->admin)->deleteJson("/api/v1/contract-documents/{$signed}")->assertNoContent();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(1, ContractDocument::count());
    }

    public function test_client_sees_the_papers_shown_to_them(): void
    {
        $plan = $this->plan('distribution_contract');
        $url = "/api/v1/contracts/billing_plan/{$plan->id}/documents";
        $shown = $this->postJson($url, ['kind' => 'signed', 'file' => $this->pdf()])->assertCreated()->json('data.id');
        $internal = $this->post($url, ['kind' => 'other', 'label' => 'Note interne', 'client_visible' => '0', 'file' => UploadedFile::fake()->image('note.jpg'),
            'file_original' => UploadedFile::fake()->image('original.jpg')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        ContractDocument::whereKey($shown)->update(['original_path' => ContractDocument::findOrFail($internal)->original_path]);

        // Le client : ses papiers visibles, sans les informations de l'équipe, en lecture seule
        $this->as($this->merchantUser)->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $shown)
            ->assertJsonPath('can_manage', false)->assertJsonMissingPath('data.0.added_by')->assertJsonMissingPath('data.0.client_visible');
        $this->get("/api/v1/contract-documents/{$shown}/file")->assertOk();
        $this->get("/api/v1/contract-documents/{$shown}/file?original=1", ['Accept' => 'application/json'])->assertNotFound();
        $this->get("/api/v1/contract-documents/{$internal}/file", ['Accept' => 'application/json'])->assertNotFound();
        $this->postJson($url, ['kind' => 'signed', 'file' => $this->pdf()])->assertForbidden();
        $this->deleteJson("/api/v1/contract-documents/{$shown}")->assertForbidden();

        // Compte du client qui ne voit pas ses montants : pas de contrat non plus
        $this->as($this->userWithRole(Role::MerchantViewer, ['merchant_id' => $this->merchant->id]))->getJson($url)->assertForbidden();
        // Un autre client : rien
        $other = Merchant::factory()->create(['company_id' => $this->company->id]);
        $this->as($this->userWithRole(Role::MerchantOwner, ['merchant_id' => $other->id]))->getJson($url)->assertForbidden();
        $this->get("/api/v1/contract-documents/{$shown}/file", ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_storage_contracts_and_vehicle_leases_receive_papers(): void
    {
        $storage = StorageContract::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'billing_type' => 'monthly_flat', 'price' => 5000, 'starts_on' => '2026-11-01']);
        $url = "/api/v1/contracts/storage/{$storage->id}/documents";
        $this->as($this->admin)->postJson($url, ['kind' => 'signed', 'file' => $this->pdf()])->assertCreated();
        $this->postJson($url, ['kind' => 'order', 'client_visible' => false, 'file' => $this->pdf('bon.pdf')])->assertCreated();
        $this->getJson('/api/v1/storage-contracts')->assertOk()->assertJsonPath('data.0.documents_count', 2);
        // Le client : son contrat de stockage, les papiers qui lui sont montrés
        $this->as($this->merchantUser)->getJson('/api/v1/storage-contracts')->assertOk()->assertJsonPath('data.0.documents_count', 1);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');

        // Location de véhicule : jamais montrée à un client ; gérée avec le parc et la caisse
        $moto = $this->as($this->admin)->postJson('/api/v1/vehicles', ['type' => 'moto', 'plate' => 'AB-1234-CI'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/vehicles/{$moto}/leases", ['courier_id' => $this->courierA->id, 'kind' => 'rental', 'amount' => 2000, 'period' => 'day', 'payment' => 'cash'])->assertOk();
        $lease = VehicleLease::sole();
        $leaseUrl = "/api/v1/contracts/lease/{$lease->id}/documents";
        $paper = $this->postJson($leaseUrl, ['kind' => 'signed', 'client_visible' => true, 'file' => $this->pdf()])->assertCreated()->assertJsonPath('data.client_visible', false)->json('data.id');
        $this->as($this->userWithRole(Role::FleetManager))->getJson($leaseUrl)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('can_manage', false);
        $this->postJson($leaseUrl, ['kind' => 'signed', 'file' => $this->pdf()])->assertForbidden();
        $this->as($this->merchantUser)->getJson($leaseUrl)->assertForbidden();
        $this->as($this->courierA->user)->get("/api/v1/contract-documents/{$paper}/file", ['Accept' => 'application/json'])->assertForbidden();

        // Type inconnu, contrat inconnu
        $this->as($this->admin)->getJson('/api/v1/contracts/order/1/documents')->assertNotFound();
        $this->getJson('/api/v1/contracts/storage/999999/documents')->assertNotFound();
    }

    public function test_papers_follow_their_contract_and_stay_in_the_company(): void
    {
        $plan = $this->plan();
        $id = $this->postJson("/api/v1/contracts/billing_plan/{$plan->id}/documents", ['kind' => 'signed', 'file' => $this->pdf()])->assertCreated()->json('data.id');
        $path = ContractDocument::findOrFail($id)->file_path;

        // Une autre entreprise ne voit ni le contrat ni le papier
        $elsewhere = Company::factory()->create();
        $this->as($this->userWithRole(Role::Admin, [], $elsewhere))->getJson("/api/v1/contracts/billing_plan/{$plan->id}/documents")->assertNotFound();
        $this->get("/api/v1/contract-documents/{$id}/file", ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson("/api/v1/contract-documents/{$id}")->assertNotFound();

        // Contrat supprimé : ses papiers et leurs fichiers aussi
        $this->as($this->admin)->deleteJson("/api/v1/billing-plans/{$plan->id}")->assertNoContent();
        $this->assertSame(0, ContractDocument::count());
        Storage::disk('local')->assertMissing($path);
    }
}
