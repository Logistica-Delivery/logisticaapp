# Passation : accès, clés et mots de passe

Ce document permet à un autre développeur de reprendre l'application quand le développeur principal n'est pas
disponible, et à l'entreprise Logistica de garder la maîtrise de ses accès. Il dit **quels** secrets existent,
**où** ils se trouvent et **comment** les ranger. **Il ne contient aucune valeur** et ne doit jamais en contenir :
les valeurs vont dans le coffre-fort de mots de passe décrit plus bas, jamais dans le dépôt, un e-mail, WhatsApp ou
une conversation avec une IA.

---

## 1. Les trois secrets à ne jamais perdre

| Secret | Où | Si on le perd |
|---|---|---|
| `APP_KEY` | `/opt/logistica/.env` | Les données chiffrées en base deviennent illisibles : jetons WhatsApp, secrets des webhooks des e-commerçants, clé FNE, codes de livraison, demandes de report. Toutes les sessions sont fermées. |
| Phrase de chiffrement des sauvegardes (rclone) | Coffre-fort uniquement (le `.env.offsite` n'en garde qu'une version « masquée ») | Les sauvegardes stockées chez Cloudflare R2 sont **définitivement illisibles**. Si le serveur tombe en panne le même jour, tout est perdu. |
| Accès au compte GitHub propriétaire du dépôt | Coffre-fort + codes de secours de la double authentification | Plus personne ne peut fusionner, mettre en production ni régler le dépôt. |

Ces trois éléments vont dans le coffre-fort **et** dans le kit d'urgence papier (section 5).

---

## 2. Inventaire complet

Pour chaque ligne, créer une fiche dans le coffre-fort (modèle en section 4).

### 2.1 Comptes de services (propriétaire : l'entreprise)

| Service | Sert à | Ce qu'il faut ranger |
|---|---|---|
| **GitHub** (organisation `Logistica-Delivery`, dépôt `logisticaapp`) | Code, contrôles, mises en ligne | Identifiant, mot de passe, codes de secours 2FA. Voir 6.1 pour transférer les dépôts à une organisation au nom de Logistica. |
| **Hébergeur du serveur** `45.147.98.44` | Machine qui fait tourner production et préproduction | Accès au panneau client, mot de passe root ou console de secours, facturation. |
| **LWS** (domaine `logisticadelivery.com`) | DNS (`app`, `preprod`), renouvellement du domaine | Identifiant, mot de passe, 2FA, date d'échéance du domaine. |
| **Cloudflare** (R2) | Copie chiffrée des sauvegardes hors du serveur | Compte, 2FA, nom du bucket, Account ID, jeton API R2 (lecture et écriture, limité au bucket). |
| **Meta Business / WhatsApp Cloud API** | Messages WhatsApp aux clients et livreurs | Accès au Business Manager (ajouter au moins deux administrateurs), ID de l'app, ID du numéro, ID WABA, utilisateur système et son jeton permanent. |
| **Numéro WhatsApp des alertes** (QR code) | Alertes des administrateurs | Téléphone et carte SIM réservés à cet usage, et la personne qui les garde. |
| **Twilio** (si `SMS_DRIVER=twilio`) | SMS de secours | Compte, `TWILIO_SID`, `TWILIO_TOKEN`, numéro d'envoi. |
| **Fournisseur d'e-mails** (SMTP, Resend ou Postmark selon `MAIL_*`) | E-mails (alertes, invitations) | Compte et identifiants SMTP ou clé d'API. |
| **Sentry** | Erreurs de production | Compte et DSN du projet. |
| **Healthchecks.io** | Alerte quand la sauvegarde de la nuit ne passe pas | Compte et adresse de ping. |
| **UptimeRobot** (ou Better Stack) | Alerte quand le site ne répond plus | Compte et contacts d'alerte. |
| **Anthropic** (facultatif) | Lecture des commandes WhatsApp écrites librement | Compte et clé d'API. |
| **FNE** (facturation électronique) | Saisie dans *Réglages* de l'application | Accès au portail FNE ; la clé elle-même est en base, chiffrée par `APP_KEY`. |
| **Apple Developer / Google Play Console** | Applications mobiles, publiées au nom de Logistica | Comptes au nom de Logistica (D-U-N-S demandé par Apple pour une entreprise), 2FA, et plus tard les fichiers de signature (keystore Android + mot de passe, certificats iOS). **Un keystore Android perdu empêche toute mise à jour de l'application sur le Play Store.** |
| **Boutiques en ligne reliées par l'API publique** | Commandes envoyées par les e-commerçants (`/api/public/v1`) | Rien à ranger côté Logistica : chaque e-commerçant garde sa clé ; elles se créent et se révoquent dans *Réglages › API et webhooks*. |

### 2.2 Serveur

| Élément | Où | Remarque |
|---|---|---|
| Connexion SSH root | Clé de chaque personne dans `/root/.ssh/authorized_keys` | Une clé **par personne**, jamais de clé ni de mot de passe root partagé (voir 6.2). |
| Clé de déploiement GitHub (si le dépôt devient privé) | `/root/.ssh/logistica` | Lecture seule, propre au serveur. |
| Certificats HTTPS | Let's Encrypt (certbot), renouvelés automatiquement | Rien à ranger : l'e-mail utilisé à l'installation reçoit les alertes d'expiration. |

### 2.3 Fichier `/opt/logistica/.env` (production)

Le fichier entier est sauvegardé dans le coffre-fort (pièce jointe sécurisée), mis à jour à chaque changement.
Même chose pour `/opt/logistica-preprod/.env` (moins sensible, à part).

| Variables | Créées par | Rôle |
|---|---|---|
| `APP_KEY` | `deploy/install.sh` | Chiffrement des données et des sessions (section 1). |
| `DB_PASSWORD` (base `logistica`) | `deploy/install.sh` | Base PostgreSQL du conteneur. |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET` | `deploy/install.sh` | Temps réel. Si on les change : `bash deploy/update.sh` (clé compilée dans l'interface). |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | `deploy/install.sh` | Notifications push. Si on les change, les livreurs doivent réactiver les notifications. |
| `WHATSAPP_VERIFY_TOKEN` | `deploy/install.sh` | Vérification du webhook côté Meta. |
| `WHATSAPP_QR_API_KEY` | `install.sh` / `update.sh` | Lien entre l'application et le conteneur `whatsapp-qr`. |
| `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_SIGNUP_CONFIG_ID`, `WHATSAPP_SYSTEM_USER_ID`, `WHATSAPP_SYSTEM_USER_TOKEN` | Copiées depuis Meta | WhatsApp Cloud API. |
| `TWILIO_SID`, `TWILIO_TOKEN`, `TWILIO_FROM` | Copiées depuis Twilio | SMS. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` (ou `RESEND_API_KEY` / `POSTMARK_API_KEY`) | Fournisseur d'e-mails | E-mails. |
| `SENTRY_LARAVEL_DSN`, `BACKUP_PING_URL` | Sentry, Healthchecks.io | Surveillance. |
| `ANTHROPIC_API_KEY` | Console Anthropic | Facultatif. |
| `PREPROD_ACCESS_CODE` | `install.sh` (préproduction seulement) | Code d'accès à la préproduction, à donner aux personnes qui essaient. |

### 2.4 Fichier `/opt/logistica/.env.offsite`

Jeton Cloudflare R2 (`ACCESS_KEY_ID`, `SECRET_ACCESS_KEY`, endpoint, bucket) et mot de passe de chiffrement
« masqué ». **Le masquage par rclone n'est pas un chiffrement** : garder dans le coffre-fort la phrase d'origine
**et** une copie du fichier.

### 2.5 Comptes dans l'application

| Compte | Remarque |
|---|---|
| Premier administrateur (créé par `app:install`) | Au moins **deux administrateurs nominatifs** côté Logistica, pour ne pas dépendre d'une seule personne. |
| Mot de passe oublié | Sur le serveur : `docker compose exec -u www-data app php artisan user:password 07XXXXXXXX`. |

---

## 3. Où ranger : un coffre-fort de mots de passe d'équipe

**Recommandation : Bitwarden Teams** (environ 4 $ par utilisateur et par mois ; chiffrement de bout en bout,
partage par collection, journal des accès, application mobile). Équivalents : 1Password Business, ou Vaultwarden
auto-hébergé (déconseillé ici : le coffre ne doit pas tomber en panne en même temps que le serveur).

À ne **pas** utiliser pour des secrets : e-mail, WhatsApp, Google Docs ou Drive en clair, fichier Excel, notes du
téléphone, dépôt GitHub, conversation avec une IA.

### Organisation du coffre

L'**organisation** Bitwarden est créée **au nom de Logistica**, avec une adresse e-mail de l'entreprise
(par ex. `it@…`, pas une adresse personnelle). Collections :

| Collection | Contenu | Accès |
|---|---|---|
| `1 - Critique` | `APP_KEY`, phrase des sauvegardes, compte GitHub propriétaire, hébergeur, LWS, Cloudflare | Direction de Logistica + développeur principal |
| `2 - Production` | Copie des `.env` et `.env.offsite`, Meta, Twilio, e-mails, signature des applications mobiles | Développeurs autorisés |
| `3 - Surveillance` | Sentry, Healthchecks, UptimeRobot, Anthropic | Développeurs |
| `4 - Préproduction` | `.env` de préproduction, code d'accès, comptes de test | Développeurs, testeurs |

Rôles : la direction de Logistica est **propriétaire** de l'organisation ; le développeur principal est
**administrateur** ; un développeur de remplacement est **utilisateur** des collections 2 à 4 seulement, et ne reçoit
la collection 1 qu'en cas de besoin (section 7).

Activer : double authentification obligatoire pour tous les membres, **« Accès d'urgence »** (Emergency Access)
du compte du développeur principal vers un dirigeant de Logistica, avec un délai d'attente de 48 h.

---

## 4. Modèle de fiche (une par service)

```
Nom           : Cloudflare (sauvegardes R2)
Adresse       : https://dash.cloudflare.com
Identifiant   : it@…
Mot de passe  : (généré, 20 caractères ou plus)
2FA           : application TOTP (graine dans le champ TOTP de Bitwarden) + codes de secours en pièce jointe
Propriétaire  : Logistica (facturation au nom de l'entreprise)
Usage         : bucket logistica-sauvegardes, jeton R2 « serveur » lecture/écriture limité au bucket
Utilisé dans  : /opt/logistica/.env.offsite
Rotation      : changer le jeton au départ d'une personne ayant eu accès
Dernière vérif: 2026-11-29
```

---

## 5. Remettre la clé à Logistica : le kit d'urgence

Le mot de passe principal du coffre ne se partage pas. Ce qu'on remet à Logistica, c'est **un moyen sûr d'y
entrer si le développeur principal n'est plus joignable**.

1. **Le dirigeant de Logistica crée son propre compte Bitwarden** (son mot de passe principal, que lui seul connaît,
   et sa double authentification). Il devient propriétaire de l'organisation.
2. **Kit d'urgence papier**, imprimé (pas de fichier conservé sur un ordinateur), contenant :
   - l'adresse du coffre et l'identifiant du compte propriétaire de l'organisation ;
   - le **code de récupération** de la double authentification Bitwarden du propriétaire ;
   - la **phrase de chiffrement des sauvegardes** et `APP_KEY` (les deux secrets irremplaçables) ;
   - les codes de secours 2FA du compte GitHub propriétaire ;
   - les contacts : développeur principal, développeur de remplacement, hébergeur, LWS.
3. Le kit est mis **sous enveloppe scellée et signée** sur le rabat, rangé dans le **coffre de l'entreprise ou un
   coffre bancaire**. Une seconde copie peut être confiée à un notaire ou à un deuxième dirigeant.
   Une enveloppe ouverte = tous les secrets qu'elle contient sont changés, puis un nouveau kit est fait.
4. **Remise en main propre**, avec une feuille datée et signée par les deux parties (« remis le …, enveloppe n° …,
   scellée »). Jamais par envoi postal ni par photo.
5. Le mot de passe principal du kit, s'il y en a un, n'est **jamais écrit sur le même support** que le reste :
   par exemple, le kit dans le coffre et le mot de passe connu par cœur du seul dirigeant.

Un test une fois par an : un dirigeant ouvre le coffre avec ses propres accès (sans le kit) et vérifie que les
fiches de la collection `1 - Critique` sont à jour.

---

## 6. Accès d'un autre développeur (sans partager les comptes)

Le principe : **chacun a ses propres accès**, qu'on peut retirer sans changer ceux des autres.

### 6.1 GitHub

- Le dépôt appartient à l'**organisation GitHub de Logistica**, `Logistica-Delivery` (transfert du 21 décembre
  2026 depuis le compte personnel du développeur). Les anciennes adresses sont redirigées par GitHub, mais les clones
  du serveur doivent pointer sur la nouvelle :
  `git -C /opt/logistica remote set-url origin https://github.com/Logistica-Delivery/logisticaapp.git`
  (et pareil pour `/opt/logistica-preprod`). Le code commun est dans `packages/socle` : aucun autre dépôt n'est
  nécessaire pour installer Logistica.
- Ne jamais recréer un dépôt `logisticaapp` sous l'ancien compte : cela casserait les redirections.
- L'organisation doit avoir au moins deux propriétaires, dont un dirigeant.
- Le développeur de remplacement est ajouté avec **son propre compte**, rôle *Write* (il ouvre des PR ; les règles de
  `main` et `production` imposent PR et contrôles verts, voir `docs/DEPLOIEMENT.md`).
- Rôle *Admin* seulement pour la personne qui doit pouvoir fusionner vers `production` en l'absence du propriétaire.

### 6.2 Serveur

Le développeur envoie sa **clé publique** SSH (`ssh-keygen -t ed25519`, fichier `.pub`). On l'ajoute :

```bash
echo 'ssh-ed25519 AAAA… prenom-nom-2026' >> /root/.ssh/authorized_keys
```

Le commentaire en fin de ligne permet de la retrouver et de la retirer à son départ. Une clé privée ne s'envoie
jamais ; un mot de passe root ne se partage pas.

### 6.3 Services externes

Inviter le développeur avec **son propre compte** partout où c'est possible : Meta Business (rôle employé),
Cloudflare (membre, accès limité à R2), Sentry, Healthchecks, UptimeRobot. Le coffre ne sert qu'aux secrets
techniques qui ne s'attribuent pas à une personne (contenu des `.env`, jetons).

### 6.4 Ce que le développeur doit lire en premier

`CLAUDE.md` (règles du projet), `README.md`, `docs/DEPLOIEMENT.md` (serveur, mises à jour, retour arrière,
sauvegardes), `docs/SECURITE.md`, puis ce document. Pour travailler en local, il n'a besoin d'**aucun** secret de
production : `.env.example` + `php artisan app:preprod-data` suffisent.

---

## 7. Procédures

### Absence prévue du développeur principal

1. Vérifier que le développeur de remplacement a GitHub, SSH et les collections 2 à 4 du coffre.
2. Vérifier que les sauvegardes hors serveur passent (`bash deploy/backup.sh --verifier`, Healthchecks au vert).
3. Indiquer à Logistica qui appeler et jusqu'à quand.

### Indisponibilité imprévue (urgence)

1. Le dirigeant de Logistica ouvre le coffre avec **son** compte propriétaire et partage la collection nécessaire
   au développeur de remplacement (ou déclenche l'accès d'urgence Bitwarden).
2. Le kit papier ne sert que si l'accès au coffre lui-même est perdu.
3. Après l'urgence : noter ce qui a été consulté ; si le kit a été ouvert, appliquer la section 8.

### Départ d'une personne (développeur, salarié)

1. Retirer : membre GitHub, ligne SSH dans `authorized_keys`, membre du coffre, comptes Meta, Cloudflare, Sentry…
2. Changer ce qu'elle a pu **voir** (section 8), en commençant par le jeton R2, les jetons Meta et Twilio, et le mot
   de passe de la base.

---

## 8. Changer un secret (rotation)

Toujours : faire la sauvegarde (`bash deploy/backup.sh avant-rotation`), modifier le `.env`, appliquer, vérifier
`/up`, mettre à jour la fiche du coffre.

| Secret | Comment |
|---|---|
| Jetons externes (Meta, Twilio, e-mails, Anthropic, Sentry) | Nouveau jeton chez le fournisseur → `.env` → `docker compose up -d --force-recreate` → révoquer l'ancien. |
| Jeton R2 | Nouveau jeton chez Cloudflare → `.env.offsite` → `bash deploy/backup.sh --verifier` → supprimer l'ancien. |
| `DB_PASSWORD` | `docker compose exec postgres psql -U logistica -c "ALTER USER logistica PASSWORD '…'"`, puis `.env`, puis `docker compose up -d --force-recreate`. |
| `REVERB_APP_KEY` / `SECRET` | `.env` puis `bash deploy/update.sh` (la clé est compilée dans l'interface). |
| `APP_KEY` | **Délicat.** Mettre l'ancienne valeur dans `APP_PREVIOUS_KEYS=` et la nouvelle dans `APP_KEY`, appliquer : Laravel lit encore les anciennes données. Les garder toutes les deux dans le coffre. Ne jamais supprimer l'ancienne tant que des données chiffrées avec elle existent. |
| Phrase des sauvegardes | Nouvelle phrase = nouveau dossier chiffré ; garder l'ancienne phrase tant que les anciennes copies (jusqu'à 12 mois) existent. |
| Clés API des e-commerçants | Dans l'application, *Réglages › API et webhooks* : créer la nouvelle clé, la donner au marchand, révoquer l'ancienne. |

---

## 9. Liste de contrôle de la passation

- [ ] Organisation Bitwarden créée au nom de Logistica, dirigeant propriétaire, 2FA partout
- [ ] Une fiche par ligne de la section 2, avec la date de vérification
- [ ] Copies de `/opt/logistica/.env`, `/opt/logistica/.env.offsite` et `/opt/logistica-preprod/.env` dans le coffre
- [ ] Phrase de chiffrement des sauvegardes **d'origine** dans le coffre, et restauration essayée avec
- [ ] Factures des services au nom de Logistica (hébergeur, LWS, Cloudflare, Meta, Twilio)
- [ ] Deux administrateurs Logistica dans Meta Business et dans l'application
- [ ] Dépôts dans une organisation GitHub de Logistica (ou au moins un second propriétaire)
- [ ] Développeur de remplacement : GitHub, clé SSH, collections 2 à 4, lecture des documents de 6.4
- [ ] Accès d'urgence Bitwarden configuré (48 h)
- [ ] Kit d'urgence imprimé, scellé, remis contre signature, rangé au coffre
- [ ] Rendez-vous annuel : vérification du coffre et essai de restauration d'une sauvegarde
