<?php

namespace App\Services\CourierApp;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * APK de l'application Android des livreurs, envoyés par GitHub après chaque compilation (production depuis la
 * branche production, préproduction depuis main) et rangés dans storage/app/private/courier-app (sauvegardé
 * avec les autres fichiers). Les 5 dernières versions sont gardées.
 */
class CourierAppReleases
{
    public const DIR = 'courier-app';

    public const KEEP = 5;

    private const INDEX = self::DIR.'/releases.json';

    /** @return list<array{version_code: int, version_name: string, apk: string, commit: string, published_at: string}> */
    public function all(): array
    {
        $data = json_decode((string) Storage::disk('local')->get(self::INDEX), true);

        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    /**
     * Version à proposer : celle du commit que le serveur fait tourner (la production n'installe la nuit, l'APK
     * reçu avant ne doit pas être proposé plus tôt), sinon la plus récente.
     */
    public function current(): ?array
    {
        $releases = $this->all();
        $version = (string) config('platform.app_version');
        if (preg_match('/^[0-9a-f]{7,40}$/', $version)) {
            foreach ($releases as $release) {
                if (str_starts_with($release['commit'], $version)) {
                    return $release;
                }
            }
        }

        return $releases[0] ?? null;
    }

    public function path(array $release): string
    {
        return Storage::disk('local')->path(self::DIR.'/'.$release['apk']);
    }

    /** Range un APK reçu ; une version déjà reçue (même numéro) est remplacée */
    public function add(UploadedFile $file, int $versionCode, string $versionName, string $commit): array
    {
        $disk = Storage::disk('local');
        $apk = "jibiat-livreur-{$versionName}.apk";
        $disk->putFileAs(self::DIR, $file, $apk);

        $release = [
            'version_code' => $versionCode,
            'version_name' => $versionName,
            'apk' => $apk,
            'commit' => $commit,
            'published_at' => now()->toIso8601String(),
        ];
        $releases = array_filter($this->all(), fn (array $r) => $r['version_code'] !== $versionCode);
        $releases[] = $release;
        usort($releases, fn (array $a, array $b) => $b['version_code'] <=> $a['version_code']);

        // Anciennes versions : fichiers supprimés
        foreach (array_slice($releases, self::KEEP) as $old) {
            if ($old['apk'] !== $apk) {
                $disk->delete(self::DIR.'/'.$old['apk']);
            }
        }
        $disk->put(self::INDEX, json_encode(array_slice($releases, 0, self::KEEP), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $release;
    }
}
