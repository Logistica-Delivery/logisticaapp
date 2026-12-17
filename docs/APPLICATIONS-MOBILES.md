# Applications Android et iOS

Deux applications, publiées au nom de Jibiat et communes à toutes les entreprises de livraison :

| Application | Identifiant | Comptes acceptés |
|---|---|---|
| **Jibiat Livreur** | `com.jibiat.livreur` | livreurs |
| **Jibiat Client** | `com.jibiat.ecommercant` | clients (propriétaire et employés) |

Elles reprennent les écrans du site (`resources/js`) avec [Capacitor](https://capacitorjs.com) : une évolution
des écrans profite au site et aux applications.

## Fonctionnement

1. **Premier lancement : code de l'entreprise.** L'utilisateur saisit le code de son entreprise de livraison
   (le début de son adresse, ex. `rapide-express` pour `rapide-express.jibiat.com`). L'application le vérifie
   auprès de la plateforme (`GET https://jibiat.com/api/public/apps/companies/{code}`), qui renvoie le nom, le
   logo et l'adresse du site de l'entreprise (domaine personnalisé s'il est actif).
2. **Ensuite, tout passe par le site de l'entreprise** : connexion, API (`/api/v1`), temps réel, liens de suivi.
   Le code est gardé sur le téléphone ; « Changer d'entreprise » sur la page de connexion permet d'en choisir une autre.
3. **Chaque application n'ouvre que son espace** : un client qui se connecte à l'application livreur
   (ou l'inverse) est renvoyé vers la bonne application ; les pages de l'administration ne s'y ouvrent pas.

Côté serveur : origines des applications autorisées par CORS (`https://localhost` pour Android,
`capacitor://localhost` pour iOS), dans `config/cors.php`.

## Fichiers

- `resources/js/native/` : application en cours (fixée à la compilation), entreprise choisie, adresses absolues.
- `resources/js/views/auth/NativeCompany.vue` : écran « Code de votre entreprise ».
- `mobile/index.html`, `mobile/main.js` : entrée des applications (bouton retour d'Android).
- `vite.mobile.config.js` : compilation des écrans dans `mobile/<application>/www`.
- `mobile/livreur/`, `mobile/ecommercant/` : projets Capacitor, Android (`android/`) et iOS (`ios/`).
- `mobile/assets.py` : icônes et écrans de démarrage, depuis `public/app-icons/*-maskable-512.png`.

## Obtenir une application Android de test (APK)

Pour les livreurs : la page de téléchargement ci-dessous. Pour les essais : à chaque modification fusionnée (ou à la demande : onglet **Actions** → « Applications mobiles » →
**Run workflow**), GitHub compile les deux APK. Dans l'exécution terminée, section **Artifacts** :
`jibiat-livreur-apk` et `jibiat-ecommercant-apk` (fichiers zip contenant `app-debug.apk`, gardés 30 jours).

Installation sur un téléphone Android : copier l'APK sur le téléphone, l'ouvrir, autoriser l'installation
depuis cette source si Android le demande. Ces APK de test ne passent pas par le Play Store.

## Page de téléchargement pour les livreurs (`/application-livreur`)

Les livreurs installent l'application depuis **`https://app.logisticadelivery.com/application-livreur`** : un
bouton « Télécharger l'application » et les étapes d'installation. Le lien s'envoie depuis la fiche d'un livreur
(bouton **Lien de l'application**, par WhatsApp) ; il est aussi sous l'écran de connexion livreur du navigateur.
La préproduction a la sienne (`preprod.logisticadelivery.com/application-livreur`, derrière le code d'accès),
avec l'APK préprod.

Fonctionnement :
1. À chaque commit de `production` (et de `main` pour la préprod), GitHub compile l'APK livreur, le signe avec la
   **clé fixe** (chaque version s'installe par-dessus la précédente, numéro de version croissant `1.<n>`) et
   **l'envoie au site** correspondant (`POST /api/internal/courier-app`, clé d'envoi `COURIER_APK_UPLOAD_TOKEN`).
2. Le site le range dans `storage/app/private/courier-app` (sauvegardé chaque nuit avec les autres fichiers ;
   les 5 dernières versions sont gardées) et le sert lui-même : lien à l'adresse du site, rien chez un tiers.
3. Le site propose l'APK du commit qu'il fait tourner : la production, installée la nuit, ne propose le nouvel APK
   qu'une fois le nouveau code installé (commit sans APK : la version la plus récente).
4. Sans clé de signature ni clé d'envoi, rien n'est envoyé (APK de test seulement dans Actions) et la page affiche
   « Bientôt disponible ».

### Mise en place (une fois)

**Clé de signature** (à garder précieusement : sans elle, plus de mise à jour possible par-dessus l'application
installée). Avec Java (`keytool`) :
```bash
keytool -genkeypair -v -keystore jibiat-livreur.jks -alias jibiat -keyalg RSA -keysize 4096 -validity 10000
base64 -w0 jibiat-livreur.jks > jibiat-livreur.jks.b64
```
Secrets GitHub (Settings › Secrets and variables › Actions) : `ANDROID_KEYSTORE_BASE64` (contenu du `.b64`),
`ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS` (`jibiat`), `ANDROID_KEY_PASSWORD`. Copie du `.jks` et des mots
de passe dans un coffre (gestionnaire de mots de passe), hors du serveur.

**Clé d'envoi** : une longue valeur au hasard (`openssl rand -hex 32`), la même à trois endroits :
1. secret GitHub `COURIER_APK_UPLOAD_TOKEN` ;
2. `COURIER_APK_UPLOAD_TOKEN=…` dans `/opt/logistica/.env` et dans `/opt/logistica-preprod/.env`, puis
   `deploy/update.sh` dans chaque dossier (ou attendre la prochaine mise à jour).

Ensuite : Actions › « Applications mobiles » › Run workflow sur `main` (puis sur `production`) pour envoyer l'APK
tout de suite.

Passage à la clé fixe : les livreurs qui ont un APK de test le désinstallent une fois, puis installent celui de la
page ; ensuite, chaque version s'installe par-dessus.

## Application de préproduction (Jibiat Livreur (préprod))

Une troisième application, **Jibiat Livreur (préprod)** (`com.jibiat.livreur.preprod`), reliée à
`https://preprod.logisticadelivery.com` : elle s'installe à côté de la vraie, pour essayer sur téléphone un
changement fusionné dans `main` avant la mise en production. APK : `jibiat-livreur-preprod-apk`, dans la même
exécution que les autres.

- **Premier lancement : code d'accès de la préproduction** (`PREPROD_ACCESS_CODE` du `.env` de
  `/opt/logistica-preprod`), demandé une seule fois et gardé sur le téléphone. Il n'est pas écrit dans l'APK.
- L'application l'envoie dans chaque appel (en-tête `X-Preprod-Access`, car un cookie est impossible dans
  l'application) ; `PreprodGate` l'accepte comme le cookie, avec les mêmes limites d'essais.
- Si le code change sur le serveur, l'application le redemande.
- Comptes : ceux de la préproduction (données fictives `app:preprod-data` comprises).

Le code de la préproduction est toujours celui de `main` : chaque fusion recompile l'APK préprod, à réinstaller
depuis `preprod.logisticadelivery.com/application-livreur` (ou depuis Actions).

## Compiler soi-même

```bash
npm ci
npm run mobile:livreur        # écrans + synchronisation des projets Android et iOS
cd mobile/livreur/android && ./gradlew assembleDebug   # APK (Android Studio ou SDK Android requis)

npm run mobile:livreur:preprod                        # version de préproduction
cd mobile/livreur/android && ./gradlew assembleDebug -Ppreprod
```

`VITE_APP_URL` (par défaut `https://app.logisticadelivery.com`) désigne le site auquel les applications parlent.

Après avoir changé une icône du site : `python3 mobile/assets.py`.

## iOS

Les projets iOS sont prêts (`mobile/*/ios`). Leur compilation demande un Mac : elle se fera par un service
en ligne (Codemagic ou GitHub Actions macOS) avec le compte Apple Developer de Jibiat SARL.

## Applications installées depuis le navigateur (PWA)

Les applications s'installent aussi depuis Chrome, chacune limitée à son espace. L'application mécanicien n'existe
qu'en PWA (pas de projet Capacitor) :

| Application | Lien d'installation | Portée (`scope`) | Connexion |
|---|---|---|---|
| Livreur | `/livreur` | `/livreur` | `/livreur/connexion` |
| Mécanicien | `/mecanicien` | `/mecanicien` | `/mecanicien/connexion` |
| Client | `/marchand` (ou `/`) | `/marchand` | `/marchand/connexion` (même écran que `/`) |

Les portées ne doivent jamais se recouvrir : une application dont la portée est `/` couvre aussi
`/livreur`, et Chrome affiche alors « application déjà installée » sur le lien de l'autre application.
Une application installée avant ce réglage (portée `/`) se met à jour d'elle-même sous quelques jours ;
pour aller plus vite, la désinstaller puis la réinstaller.

## Étapes suivantes

- Notifications natives (Firebase pour Android, Apple pour iOS) branchées sur les notifications existantes.
- Position du livreur en arrière-plan, appareil photo, ouverture des liens de suivi dans l'application.
- Versions signées pour le Play Store et l'App Store, suppression du compte depuis l'application.
