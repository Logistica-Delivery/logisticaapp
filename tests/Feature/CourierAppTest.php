<?php

namespace Tests\Feature;

use App\Services\CourierApp\CourierAppReleases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Application Android des livreurs : APK envoyé par GitHub (clé d'envoi), rangé sur le serveur et proposé sur la
 * page de téléchargement /application-livreur.
 */
class CourierAppTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const TOKEN = 'cle-envoi-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Storage::fake('local');
        config(['platform.courier_apk_upload_token' => self::TOKEN, 'platform.app_version' => '']);
    }

    private function apk(string $content = "PK\x03\x04 contenu de l'apk"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('app-release.apk', $content);
    }

    private function upload(int $code, string $commit, ?UploadedFile $apk = null, string $token = self::TOKEN)
    {
        return $this->withToken($token)->postJson('/api/internal/courier-app', [
            'apk' => $apk ?? $this->apk(),
            'version_code' => $code,
            'version_name' => "1.$code",
            'commit' => $commit,
        ]);
    }

    public function test_github_sends_the_apk_and_drivers_download_it(): void
    {
        $this->get('/application-livreur')->assertOk()->assertSee('Bientôt disponible');
        $this->get('/application-livreur/telecharger')->assertRedirect(route('courier-app'));

        $this->upload(84, str_repeat('a', 40))->assertCreated()->assertJsonPath('data.apk', 'jibiat-livreur-1.84.apk');

        $this->get('/application-livreur')->assertOk()
            ->assertSee('Télécharger l\'application', false)->assertSee('version 1.84')
            ->assertSee('/application-livreur/telecharger', false);
        $response = $this->get('/application-livreur/telecharger')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertDownload('jibiat-livreur-1.84.apk');
        $this->assertStringStartsWith("PK\x03\x04", file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_only_github_can_send_an_apk(): void
    {
        $this->upload(1, str_repeat('a', 40), token: 'faux')->assertUnauthorized();
        $this->postJson('/api/internal/courier-app')->assertUnauthorized();
        // Autre chose qu'un APK
        $this->upload(1, str_repeat('a', 40), $this->apk('<?php echo 1;'))->assertUnprocessable();
        $this->upload(1, 'pas-un-commit')->assertUnprocessable()->assertJsonValidationErrors('commit');

        // Sans clé configurée : l'adresse n'existe pas
        config(['platform.courier_apk_upload_token' => '']);
        $this->upload(1, str_repeat('a', 40), token: '')->assertNotFound();

        $this->assertSame([], app(CourierAppReleases::class)->all());
    }

    public function test_the_apk_of_the_installed_commit_is_offered(): void
    {
        $this->upload(80, 'abc1234'.str_repeat('0', 33))->assertCreated();
        $this->upload(84, 'def5678'.str_repeat('0', 33))->assertCreated();

        // Production pas encore installée (la nuit) : l'APK de son propre code
        config(['platform.app_version' => 'abc1234']);
        $this->get('/application-livreur/telecharger')->assertDownload('jibiat-livreur-1.80.apk');

        // Commit sans APK : la plus récente
        config(['platform.app_version' => '9999999']);
        $this->get('/application-livreur/telecharger')->assertDownload('jibiat-livreur-1.84.apk');
    }

    public function test_only_the_last_five_versions_are_kept(): void
    {
        foreach (range(1, 7) as $code) {
            $this->upload($code, str_repeat((string) $code, 40))->assertCreated();
        }

        $this->assertSame([7, 6, 5, 4, 3], array_column(app(CourierAppReleases::class)->all(), 'version_code'));
        Storage::disk('local')->assertMissing('courier-app/jibiat-livreur-1.1.apk');
        Storage::disk('local')->assertMissing('courier-app/jibiat-livreur-1.2.apk');
        Storage::disk('local')->assertExists('courier-app/jibiat-livreur-1.3.apk');
    }

    public function test_the_upload_passes_the_preprod_gate(): void
    {
        config(['platform.preprod_access_code' => 'mangue-2026']);

        $this->upload(3, str_repeat('b', 40))->assertCreated();
        // La page, elle, reste derrière le code
        $this->get('/application-livreur')->assertUnauthorized();
    }
}
