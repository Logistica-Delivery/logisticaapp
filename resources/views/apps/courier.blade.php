@php
    $published = $release && $release['published_at'] ? rescue(fn () => \Illuminate\Support\Carbon::parse($release['published_at'])->timezone(config('app.timezone'))->translatedFormat('j F Y'), null, false) : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $color }}">
    <title>Application livreur · {{ $company }}</title>
    <style>
        :root { color-scheme: light; --brand: {{ $color }}; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.5; }
        main { max-width: 30rem; margin: 0 auto; padding: 2rem 1rem 3rem; }
        header { text-align: center; margin-bottom: 1.5rem; }
        header img { max-height: 64px; max-width: 200px; }
        h1 { font-size: 1.5rem; margin: .75rem 0 .25rem; }
        .muted { color: #64748b; font-size: .9rem; margin: 0; }
        .card { background: #fff; border-radius: 1rem; padding: 1.25rem; box-shadow: 0 1px 3px rgb(0 0 0 / .08); margin-bottom: 1rem; }
        .button { display: block; text-align: center; background: var(--brand); color: #fff; font-weight: 600; font-size: 1.1rem; padding: .9rem; border-radius: .75rem; text-decoration: none; }
        .secondary { display: block; text-align: center; color: var(--brand); font-weight: 600; padding: .75rem; text-decoration: none; }
        h2 { font-size: 1.05rem; margin: 0 0 .5rem; }
        ol { margin: 0; padding-left: 1.25rem; }
        li { margin: .35rem 0; color: #334155; }
    </style>
</head>
<body>
<main>
    <header>
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $company }}">
        @endif
        <h1>Application des livreurs</h1>
        <p class="muted">{{ $company }}@if (app()->environment('staging')) · <strong>préproduction</strong>@endif</p>
    </header>

    @if ($release)
        <div class="card">
            <a class="button" href="{{ route('courier-app.download', [], false) }}">Télécharger l'application</a>
            <p class="muted" style="text-align:center;margin-top:.6rem">
                Android · version {{ $release['version_name'] }}@if ($published) · du {{ $published }}@endif
            </p>
        </div>

        <div class="card">
            <h2>Installer</h2>
            <ol>
                <li>Appuyez sur <strong>Télécharger l'application</strong>.</li>
                <li>Ouvrez le fichier téléchargé (notification ou dossier « Téléchargements »).</li>
                <li>Si Android le demande, autorisez l'installation depuis cette source (« Installer des applications inconnues »), puis revenez en arrière.</li>
                <li>Appuyez sur <strong>Installer</strong>, ouvrez l'application et connectez-vous avec votre numéro.</li>
            </ol>
            <p class="muted" style="margin-top:.75rem">Une ancienne version déjà installée ? Si l'installation est refusée, désinstallez-la d'abord, puis recommencez.</p>
        </div>
    @else
        <div class="card">
            <h2>Bientôt disponible</h2>
            <p class="muted">L'application Android n'est pas encore publiée. En attendant, utilisez l'application dans le navigateur : elle s'installe aussi sur l'écran d'accueil.</p>
        </div>
    @endif

    <a class="secondary" href="/livreur">Ouvrir l'application dans le navigateur</a>
    <p class="muted" style="text-align:center">Sur iPhone : ouvrez ce lien dans Safari, puis « Partager » › « Sur l'écran d'accueil ».</p>
</main>
</body>
</html>
