# CLAUDE.md — Fidelo

Mémoire technique du projet **Fidelo** (carte de fidélité digitale pour commerces
indépendants — cafés, restaurants, boulangeries, salons, commerces). SaaS multi-
tenant en PHP pur, sans framework. Domaine live : **fidelo.site**. Propriétaire :
AK DEV / Hammou-Boutrig Abdelkader (même personne que le studio DentWebPro, voir
le CLAUDE.md racine — projets totalement indépendants, ne jamais mélanger).

## ⭐ Déploiement — RÈGLE CAPITALE

Le site live **n'est PAS auto-déployé depuis git**. Deux canaux distincts :
- **Fichiers applicatifs PHP** (`lib.php`, `api.php`, `index.php`, `carte.php`,
  `console.php`, `push.php`, etc.) : `git push` sur `claude/session-yk6nza` pour
  la traçabilité, **PUIS** toujours fournir un zip à l'utilisateur
  (`SendUserFile`) pour l'upload manuel via cPanel File Manager
  (`public_html/` = racine du site, PAS de sous-dossier `fidelo/` sur le
  serveur — `fidelo.site/index.php` sert directement depuis `public_html/`).
- **Design marketing v3-light** (`accueil.php`, `tarifs.php`, `contact.php`,
  `confidentialite.php`, `mentions-legales.php`, `accueil3.js`,
  `fidelo3-scene.js`, `fidelo3-textures.js`, `vendor/three.module.min.js`…) :
  **JAMAIS commité dans git** — uniquement livré en zip. Raison : évite tout
  risque de régression du rendu 3D en passant par un pipeline de build.
- Après chaque upload, rappeler : hard refresh (Cmd+Shift+R), le Service
  Worker (`sw.js`) est **network-first** (ne sert le cache que si le fetch
  échoue) donc ne devrait pas bloquer les mises à jour — si un bug de cache
  persiste malgré un hard refresh, suspecter d'abord un vrai bug de scroll/
  layout (vécu : `.sheet .card` sans `overflow-y`/`max-height` → contenu
  hors-vue, pas du cache) avant d'accuser le cache.

## ⭐ Secrets — RÈGLE CAPITALE

Le repo `hellboykader-code/Oral` est **PUBLIC**. Ne JAMAIS écrire une vraie
clé/secret dans un fichier commité :
- `ADMIN_KEY` (clé de secours console.php `?k=`) : le code ne définit QUE un
  fallback **vide** (`lib.php`, bloc `if (!defined('ADMIN_KEY'))`). La vraie
  valeur est donnée au propriétaire **en chat uniquement**, à coller à la main
  dans `lib.php` **sur le serveur seulement** (jamais dans un fichier livré ni
  dans git). Un garde-fou anti-exfiltration a bloqué une tentative de l'écrire
  automatiquement dans un zip de livraison — c'est le comportement voulu, ne
  pas contourner.
- Stripe (`sk_live_…`) : jamais dans un fichier. Configuré via l'UI
  (console.php → bouton Stripe → `stripe_set`), stocké dans
  `db.json → settings.stripe`, jamais exposé côté client.
- Google Wallet (service-account JSON) : même principe, via `gw_set`.

## Architecture des fichiers (`fidelo/`)

**Cœur applicatif**
- `lib.php` — tout le modèle de données + helpers partagés (session, DB, auth,
  sécurité). Voir détail des fonctions ci-dessous.
- `api.php` — API JSON du commerçant connecté (session `fidelo_sid`). Toutes
  les actions sont cloisonnées via `$ref = &shop_ref($db, current_shop_id())`
  — jamais un id de commerce venu de la requête (vérifié anti-IDOR).
- `console.php` — panneau du PROPRIÉTAIRE de la plateforme (toutes les
  commerces). Accès par mot de passe (porte normale) ou clé de secours `?k=`
  (dépannage). Session admin séparée (`$_SESSION['admin']`, CSRF `acsrf`).
- `push.php` — Web Push VAPID (PHP pur, sans payload chiffré — le SW relit le
  texte via `?a=peek`). Gratuit, pas de dépendance externe.
- `stripe.php` / `stripe-webhook.php` — Checkout Sessions + vérification
  webhook HMAC-SHA256 (fenêtre anti-rejeu 5 min, dédup par event id).
- `gwallet.php` — JWT Google Wallet (RS256, `openssl_sign`).

**Pages commerçant / client**
- `index.php` — espace commerçant (SPA légère, pas de framework — tout le JS
  est inline dans `<script>`, fonctions globales). Onglets : Accueil, Clients,
  Scanner, Cadeaux, Stats. Sheets modales (`sheet()`/`closeSheet()`) pour
  Réglages, ajout client, broadcast, historique, etc.
- `carte.php` — la carte client publique (vue par QR/NFC). Affiche points,
  récompenses, bannière de bienvenue, messagerie vers le commerçant.
- `inscription.php` — inscription commerçant (public, piège à robots,
  rate-limit, code promo/parrain).
- `rejoindre.php` — un client scanne le QR du commerce → rejoint le programme.
- `affiche.php`, `cartesvierges.php` — supports imprimables (affichette QR,
  lot de cartes vierges pré-imprimées).
- `brand.php` — sert le logo du commerce (upload ou généré).
- `manifest.php`, `sw.js` — PWA (installable, notif push).

**Marketing (v3-light, jamais en git — voir règle déploiement)**
`accueil.php`, `tarifs.php`, `contact.php`, `confidentialite.php`,
`mentions-legales.php`, `legal-ui.php`, `nav.php`, `Nav.dc.html`,
`Footer.dc.html`, `support.js`, `fidelo-scene.js`, `fidelo-textures.js`,
`vendor/` (React/Babel/Three.js self-hébergés).

## Modèle de données

Fichiers JSON sous `fidelo/data/` (jamais accessible directement :
`data/.htaccess` = `Require all denied`).

- `data/db.json` — index : `shops[]` (métadonnées commerce, SANS clients ni
  events — voir sharding), `settings` (promos, Stripe, Google Wallet,
  `announcements[]`), rate-limit (`_rl`).
- `data/shops/<shopId>.json` — shard par commerce : `clients[]`, `events[]`.
  Chargé/fusionné par `db_load($hydrate)` uniquement pour le commerce courant
  (isolation + perf — un gros commerce ne ralentit pas les autres).
- `data/cards.json` — index global token de carte → `{shopId, clientId}`
  (recherche O(1) depuis `carte.php` sans charger tous les shards).
- `data/backups/` — backups quotidiens auto, gz.

**Champ client notable** (dans `clients[]` d'un shard) :
`id, name, tel, points, visits, last, card, push[], created, bday (MM-DD
uniquement, jamais l'année), bdayLastYear, msg{title,body,at} (dernier message
affiché sur la carte), notif{...} (push en attente), blank (carte vierge pas
encore activée), corbeille (soft-delete 30j)`.

**Fonctions clés de `lib.php`** (non exhaustif, voir le fichier) :
`db_load/db_save/db_lock`, `shard_read/shard_write`, `shop_ref` (référence
modifiable), `client_ref`, `client_by_card`, `real_clients` (exclut les cartes
`blank`), `shop_public` (vue exposable au client JS), `auth_login/auth_pin
/auth_logout`, `device_known/device_valid`, `csrf_token/csrf_check`,
`rate_hit/rate_reset`, `client_segment($c,$t)` → `champions|fideles|nouveaux
|endormis` (règles : inactif >14j → endormis ; sinon ≥20pts champions, ≥10pts
fideles, sinon nouveaux — **seule source de vérité**, réutilisée par
`api.php` stats ET `push.php` broadcast ciblé, ne jamais dupliquer la
logique), `shop_broadcast_set/shop_broadcast_log`, `admin_announce`,
`bday_norm/bday_gifts_process`, `plan_of/plan_illimite/essai_actif
/quota_restant`, `promo_check/promo_apply`, `parrain_code/parrain_link`,
`vapid_ensure`, `brand_colors/monogram` (identité visuelle auto par commerce).

**Plans/tarifs** : premier mois offert (`MOIS_OFFERT = 30` jours), `PLAN_FREE_MAX = 20` clients au plus, puis abonnement obligatoire (voir « Premier mois offert »).
`TARIFS = ['mensuel'=>29, 'annuel'=>250, 'avie'=>525, 'domaine'=>50]`. L'à-vie
est un paiement UNIQUE (jamais du MRR récurrent — piège corrigé cette
session, voir Registre).

## Authentification

- **Commerçant** : email+mot de passe (`auth_login`) → session `fidelo_sid`
  + cookie `fidelo_dev` (appareil de confiance, 120j) → ensuite code PIN 4
  chiffres (`auth_pin`) ou WebAuthn (empreinte/visage, `wa_*`) sur cet
  appareil. `fidelo_card` = cookie d'identification CLIENT (pas commerçant),
  posé à chaque vue de carte valide.
- **Propriétaire** : mot de passe (porte normale, `admin_login`) OU clé de
  secours `?k=ADMIN_KEY` (dépannage, voir règle Secrets). TTL session 8h.

## Actions API (référence rapide)

`api.php` (commerçant connecté, CSRF obligatoire sauf `login/pin/me/logout
/wa_aopts/wa_auth`) : `me, login, pin, logout, wa_aopts, wa_auth, wa_ropts,
wa_reg, home, clients, client_get, client_add, client_edit, client_del,
add_point, adjust, redeem, relance, rewards_set, settings_set, inbox,
broadcast_history, announcements, stats, parrain, export, trash,
trash_restore, dedup, devices, device_revoke, pass_set, pin_set, logo_set,
blank_batch, blank_activate, stripe_checkout`.

`console.php` (propriétaire) : `add, reset, status, plan, promos, promo_set,
promo_del, announce, parrainages, backups, backup_now, restore, audit,
demo_clean, signup_set, admin_set, shop_edit, shop_del, shop_clients,
impersonate, gw_set, gw_test, stripe_set, stripe_prices`.

`push.php` (public/mixte) : `peek` (SW client), `keygen`/`send` (admin ou
commerçant relançant SON client), `broadcast` (commerçant, session + CSRF,
segment optionnel).

`carte.php` (public, identifié par cookie/token carte) : `get, gwsave,
msgseen, subscribe, client_msg`, + endpoint GET `?nfc=<shopId>` (ancien lien
fixe : ouvre seulement la carte, plus aucun point depuis le 31/12/2026).

## Sécurité — audit fait cette session (tout corrigé, voir Registre)

- **CRITIQUE** : `ADMIN_KEY` hardcodée en fallback → corrigée (vide par
  défaut).
- **CRITIQUE** : XSS stocké dans `console.php openShop()` (nom/email commerce
  non échappés) → corrigé (`escH()`).
- **MEDIUM** : XSS stocké dans `carte.php` (libellé de récompense) → corrigé
  (`esc()` JS).
- `client_ip()` ignore `X-Forwarded-For` sauf proxy de confiance défini
  (jamais défini) → anti-spoofing IP confirmé.
- `shop_by_join()` → `hash_equals()`.
- Connu mais non corrigé (communiqué au propriétaire, son choix) : pas de
  rate-limit GET sur lookup promo/join par shortcode, brute-force protection
  IP-only (pas de verrou par compte), WebAuthn sans compteur de signature.

### Scan OWASP ZAP (propriétaire, 9 oct 2026) — 10 alertes passées en revue

- **Corrigé** (`.htaccess`) : en-tête `X-Powered-By` (version PHP) retiré
  globalement (`Header unset`), y compris sur les 4 pages marketing qui
  n'incluent pas `lib.php`. `Cache-Control: no-store, private` ajouté sur
  `carte.php` et `index.php` (données personnelles/business, jamais en cache
  navigateur/proxy partagé) — même esprit que `console.php`, déjà protégée.
- **Déjà voulu, pas un bug** : CSP `unsafe-eval` — scopé **uniquement** aux 5
  pages marketing (`accueil/tarifs/contact/confidentialite/mentions-legales
  .php`, Babel standalone côté navigateur) ; le reste du site (app
  commerçant, carte, console, API) garde une CSP stricte sans `unsafe-eval`.
  `unsafe-inline` (script+style) reste nécessaire tant que l'architecture est
  en un fichier par page (pas de nonce/refactor prévu). Clé `?k=` de
  `console.php` : déjà redirigée instantanément vers une URL propre (ne reste
  jamais dans la barre d'adresse) — ZAP la voit forcément une fois dans sa
  propre requête de scan, c'est inhérent à tout lien magique de secours.
- **Non actionnable / faux positif probable** : SRI (Sub Resource Integrity)
  manquante sur les `<link>` Google Fonts — Google sert un CSS différent par
  User-Agent, un hash SRI casserait le chargement pour une partie des
  visiteurs ; Google déconseille officiellement le SRI sur son Fonts API.
  Aucun autre script/style tiers chargé (vérifié : seul Google Fonts CSS).
- **Informationnel, aucune action** : « Authentication Request Identified »,
  « Session Management Response Identified » (ZAP signale juste qu'il a vu un
  formulaire de connexion / des cookies de session — normal).
- **À vérifier avec le détail exact de l'alerte** (pas encore vu) :
  « User Controllable HTML Element Attribute (Potential XSS) ». Revue de code
  faite sur tous les `$_GET`/`$_POST` reflétés en HTML (`promo`, `p`, `c`,
  `s`, `j`, `ids`…) : tous filtrés par allow-list regex et/ou échappés via
  `e()` avant affichage — rien trouvé de concrètement exploitable, mais le
  scan passif de ZAP marque toute réflexion même échappée. Demander à
  l'export ZAP (Rapport → HTML/XML) l'URL + paramètre exact pour confirmer.

## Conventions de travail (établies, à respecter)

- **Toujours tester en isolation** avant de livrer : copier `fidelo/` dans
  `scratchpad/`, `data/` VIDE (`echo '{"shops":[]}' > data/db.json`), `php -S
  127.0.0.1:<port>`, créer un commerce de test via `inscription.php`, injecter
  des données synthétiques si besoin (jamais modifier de vraies données),
  vérifier par `curl`/Playwright, **puis seulement** nettoyer et livrer.
- `php -l` sur chaque fichier modifié avant tout.
- Une modification = un commit descriptif + push, PUIS zip des fichiers
  changés envoyé par `SendUserFile` (jamais l'inverse, jamais oublier l'un
  des deux).
- Toujours rappeler l'étape manuelle d'upload cPanel + hard refresh.
- Français partout (UI, commentaires, messages commit) — le propriétaire
  parle arabe algérien, communiquer avec lui dans sa langue en chat.
- Appliquer une correction à TOUTES les occurrences (ex. un bouton dupliqué
  entre `index.php` et une sheet) — leçon du studio DentWebPro (voir CLAUDE.md
  racine section rétrospective), vaut aussi ici.

## Registre des fonctionnalités livrées (session claude/session-yk6nza)

Dans l'ordre, chaque entrée = testée en isolation (curl + Playwright) avant
commit+push+zip :

1. **Quota/plan** : champ `plan` + sélecteur Formule dans console.php (le bug
   "quota ne se lève jamais" venait de l'absence de ce champ).
2. **Stripe** : Checkout (mensuel/annuel=subscription, à vie=payment) +
   webhook sécurisé. Testé signature/rejeu/dédup/3 types d'event.
3. **Design v3-light** : refonte marketing complète (palette crème/terracotta
   /vert, Young Serif/Figtree/IBM Plex Mono, métaphore de culture/croissance)
   — fallback Canvas-2D instantané + film Three.js en progressive enhancement
   (résout définitivement le bug "écran noir sur iPhone"). Livré en zip
   uniquement (jamais git).
4. **Audit sécurité complet** (2 sub-agents en parallèle) → voir section
   Sécurité ci-dessus.
5. **NFC tap-to-point + bannière de bienvenue + avis Google + messagerie
   client→commerçant** : `carte.php?nfc=<shopId>` (carte NFC statique, SANS
   protection cryptographique — **choix explicite et éclairé du
   propriétaire**, seul garde-fou = cooldown 120s anti-double-scan réutilisé).
   Bannière (`?bienvenue=1` nouveau client / `?pt=1` point NFC) avec lien
   avis Google configurable (`shop.googleReview`, Réglages commerçant) et
   formulaire message→commerçant (`client_msg` → `inbox`).
6. **Fix scroll Réglages** : `.sheet .card` sans `max-height`/`overflow-y` →
   contenu (ex. nouveau champ avis Google) hors-vue selon position de scroll
   héritée. Corrigé : `max-height:88vh;overflow-y:auto` + reset
   `scrollTop=0` à chaque ouverture de `sheet()`. **Symptôme pour diagnostic
   futur** : "un champ que je viens d'ajouter à une sheet n'apparaît pas" →
   suspecter CE bug avant le cache.
7. **Broadcast ciblé par segment** : `push.php?a=broadcast` accepte
   `segment` (all/champions/fideles/nouveaux/endormis), filtre clients via
   `client_segment()`. UI : `<select>` dans la sheet "Message groupé"
   (renommée depuis "Message à tous mes clients").
8. **Historique broadcast** : `shop_broadcast_log()` (30 derniers/commerce),
   action `broadcast_history`, écran dédié accessible depuis la sheet
   broadcast.
9. **Cadeau anniversaire auto** : `bday` (MM-DD seulement, jamais l'année) sur
   le client, `bday_gifts_process()` appelé une fois/jour (même garde que
   `today_reset`, dans l'action `home`) → +1 point + message, contrôlable par
   commerce (`ref['birthdayGift']`, Réglages, activé par défaut).
10. **Dashboard revenus console** (`shop_mrr()`) : MRR réel par formule
    (mensuel=plein tarif, annuel=tarif/12, à vie=0 car hors MRR + cumulé
    séparément). Panneau "Répartition par formule". Avant : comptait tout
    commerce actif au même tarif flat (faux dès qu'un commerce annuel/à vie
    passait actif) — corrigé.
11. **Alerte churn** : `shop_last_active()` = max(lastLogin, max(devices[*]
    .at)) — ne pas se fier à `lastLogin` seul (un commerçant qui n'utilise
    que le code PIN ne le met jamais à jour). Panneau "Commerces inactifs"
    (14j+, hors commerces déjà annulés).
12. **Annonce plateforme → tous les commerçants** : `admin_announce()`
    (global, `settings.announcements[]`, 20 dernières), action `announcements`
    côté commerçant (marque lu via `ref['annReadAt']`). Bouton enveloppe
    header (renommé "Annonces et messages") affiche annonces + messages
    clients dans un seul panneau à deux sections.

## ⭐⭐ Google Wallet — changement de compte + bug 403 résolu (saga complète, 4-6 oct 2026)

**État final : 100% fonctionnel, vérifié de bout en bout contre l'API Google
réelle.** `gw_test` → `{"ok":true,"name":"Fidelo"}`. Issuer : **Fidelo**
(`3388000000023209432`). Compte de service : `fidelo@fidelo-508713.iam
.gserviceaccount.com` (rôle **Développeur** dans pay.google.com/business/console,
à côté de `kaderhb33@gmail.com` en **Administrateur**). `settings.gw.live = true`
dans Fidelo (checké dans console.php → panneau Google Wallet).

**Demande initiale** : le propriétaire a changé de compte Google → "ajoute un
nouveau compte, supprime l'ancien". Instruction explicite : **"انت رح تفعل كل
شيء"** (fais tout toi-même) → tout ce qui suit a été fait en autonomie (curl
direct sur console.php en prod, avec confirmation régulière au propriétaire).

**Étapes traversées (dans l'ordre, pour ne pas revivre les mêmes fausses
pistes si un futur compte Wallet doit être reconfiguré)** :
1. Nouveau compte de service créé par le propriétaire sur Google Cloud Console
   (PAS pay.google.com — piège : il avait d'abord envoyé le JSON d'exemple
   officiel Google "Baconrista", reconnu immédiatement comme non-réel).
2. **Bloqué par l'Org Policy** `iam.disableServiceAccountKeyCreation` (héritée,
   bouton grisé) → la vraie cause était l'absence du rôle IAM **"Administration
   des règles de l'organisation"** (`orgpolicy.policyAdmin`) au niveau
   **Organisation** (pas Projet) sur le compte du propriétaire. Ajouté via
   console.cloud.google.com/cloud-resource-manager → clic sur l'organisation →
   IAM. Résolu.
3. Clé JSON générée, transmise à Fidelo via `gw_set` (curl direct, clé passée
   en `--data-urlencode sa@<fichier>` pour ne jamais la retaper en clair).
   `gw_set` → `ready:true`. Mais `gw_test` → `{"error":"access"}` pendant
   **~2 jours**, malgré un compte Développeur correctement ajouté (vérifié
   par capture : bon email, bon rôle, dès le début).
4. Découvert ensuite : le compte Wallet Business Console était en **"Mode
   démo"**, checklist 3 étapes ("Obtenir l'accès en publication") :
   Créer une classe / Finaliser la fiche d'établissement / Demander l'accès
   en publication. Complétées une à une (classe jetable `Fidelo_test_class`,
   type "Carte de fidélité", champs requis remplis avec des valeurs simples ;
   cas d'usage décrit en détail dans la demande d'accès en publication).
   Email de confirmation Google reçu : *"Fidelo is approved to access Google
   Wallet API"*. **`gw_test` toujours `error:access` après.**
5. **⭐⭐ VRAIE cause (celle qui comptait) — totalement différente de tout ce
   qui précède.** Diagnostic en contournant Fidelo : script PHP autonome qui
   rejoue `gw_token()` + `GET /issuer/<id>` avec la même clé, pour lire le
   **corps d'erreur complet** de Google (que `console.php` simplifie en un
   hint générique "ajoutez l'utilisateur Developer" pour TOUT code 403, quelle
   que soit la vraie raison). Le vrai message Google :
   > *"Google Wallet API has not been used in project 806302982027 before or
   > it is disabled. Enable it by visiting
   > console.developers.google.com/apis/api/walletobjects.googleapis.com/
   > overview?project=806302982027…"*

   Autrement dit : l'**API Google Wallet n'était simplement pas activée**
   (`Enable`) sur le projet Google Cloud — une étape GCP basique et
   **totalement indépendante** du Mode démo / Developer user / publish access
   (sur lesquels tout le monde, propriétaire et moi, avait passé 2 jours).
   Une fois l'API cliquée sur "Enable" (bouton simple dans Google Cloud
   Console → API et services), tout a marché **instantanément**.
6. **Test de bout en bout fait directement contre l'API Google réelle**
   (bypass complet de Fidelo, scripts PHP jetables avec la même clé de
   service) : jeton OAuth ✅ → `POST /loyaltyClass` (avec un vrai logo
   public `https://fidelo.site/apple-touch-icon.png`) ✅ `reviewStatus:
   approved` instantané ✅ → `POST /loyaltyObject` ✅ `state: active` ✅ →
   génération du JWT "Add to Google Wallet" ✅. Objet de test ensuite repassé
   en `state:inactive` (nettoyage, laisse une classe de test inoffensive
   `fidelo_TESTSHOP3` sous l'issuer réel — jamais vue par un vrai client).

**⭐ Leçon n°1 (diagnostic 403 Wallet futur)** : un code 403 de
`walletobjects.googleapis.com` peut vouloir dire AU MOINS 3 choses différentes
(API non activée sur le projet GCP / utilisateur Developer manquant dans
Wallet Business Console / restriction Mode démo), et `console.php` ne
distingue QUE le 2ᵉ cas dans son message d'erreur. **Ne jamais se fier au hint
simplifié** — en cas de blocage > quelques minutes, rejouer l'appel en brut
(JWT + curl direct avec la clé de service) pour lire le `message`/`reason`
exact renvoyé par Google (`SERVICE_DISABLED` vs autre) AVANT de creuser une
piste.

**⭐ Leçon n°2 (test local Wallet impossible)** : Google doit pouvoir
télécharger le logo/hero depuis une URL **publique** pour créer une
`loyaltyClass` — un test en isolation sur `127.0.0.1` échoue TOUJOURS
(`"Image cannot be loaded"`), ce n'est PAS un bug de code. Pour tester la
création de classe/objet Wallet, soit utiliser une image publique réelle
(ex. `https://fidelo.site/apple-touch-icon.png`) dans un script de diagnostic
à part, soit tester directement en production avec prudence (jamais sur de
vraies données client — utiliser un `classId`/`objectId` de test distinct,
et le repasser en `inactive` après).

**Si un jour un nouveau compte Google Wallet doit être reconfiguré**, suivre
dans l'ordre : (1) compte de service + clé JSON (Google Cloud Console, pas
pay.google.com) → `gw_set`, (2) ajouter l'email du compte de service comme
Développeur dans pay.google.com/business/console → Users, (3) compléter la
checklist Mode démo (3 étapes) si elle apparaît, (4) **vérifier que l'API
Google Wallet est "Enabled"** sur le projet GCP
(`console.developers.google.com/apis/api/walletobjects.googleapis.com/overview?project=<id>`)
— **étape la plus facile à oublier et la vraie cause la plus probable d'un
403 persistant**, (5) `gw_test`.

## Pistes explorées, non implémentées (discussion en cours)

Comparatif concurrents (Zerosix, Loyeo, Snapss, BonusQR, LittleBill) a
identifié des idées pas encore construites, par ordre de facilité :
cashback/cagnotte en euros, paliers VIP nommés visibles par le client (vs nos
segments internes), WhatsApp Business API pour le marketing, SMS, scan de
ticket par IA, intégration caisse/POS, facture dématérialisée (AGEC). Aucune
décision prise — à reprendre si le propriétaire relance le sujet.

## ⭐⭐ `fidelo-merchant-app/` — client mobile React Native (objectif Play Store)

Dossier **frère** de `fidelo/`, dans ce même dépôt, **committé normalement**
(contrairement à Koko/City Phone qui ne vit que sur cPanel) — leçon tirée
d'une session précédente où l'app avait été livrée en zip hors Git et
**perdue** au changement de conteneur. Plus jamais : tout code source de ce
projet passe par `git commit` + `git push`, jamais seulement par
`SendUserFile`.

- **Stack** : Expo (SDK 58) + React Native + TypeScript, `@react-navigation`
  (native-stack + bottom-tabs), `expo-camera` (scan QR), `expo-secure-store`
  + `expo-local-authentication` (déverrouillage empreinte), aucune gestion
  manuelle de cookies : le moteur réseau natif de React Native persiste les
  cookies de session comme un navigateur (`PHPSESSID`, `fidelo_dev`) — ni
  librairie ni code supplémentaire nécessaire pour ça.
- **Build/publication** : EAS Build (cloud, pas besoin d'Android Studio/Xcode
  en local). `bundleIdentifier`/`package` réglés sur `site.fidelo.merchant`
  dans `app.json`.
- **⭐ Contrat API vérifié ligne par ligne dans `fidelo/api.php` et `lib.php`
  AVANT d'écrire le moindre écran** (la v1, jamais commitée, avait deviné
  faux sur plusieurs points — ne pas répéter) :
  - Auth : `login` (email+mdp) → session + cookie `fidelo_dev` (appareil de
    confiance 120 j) ; `pin` (code 4 chiffres) exige ce cookie déjà présent
    (`auth_pin`, lib.php). Pas de vrai WebAuthn côté mobile (API navigateur,
    non portable) : le "déverrouillage empreinte" est une commodité **locale**
    — `expo-local-authentication` déverrouille un PIN mis en cache dans le
    Keychain/Keystore (`expo-secure-store`), qui est ensuite envoyé tel quel
    à `/pin`. Le serveur ne voit jamais de différence.
  - `add_point` accepte `card` (jeton scanné) **ou** `cid` directement, pas
    besoin de `client_get` avant. Erreurs à gérer : `blank` (carte vierge
    jamais remise → écran `blank_activate` avec nom), `recent` (re-scan
    < 90 s → proposer `force:true`), `notfound`.
  - `client_get`/`adjust`/`client_edit`/`client_del` prennent tous `cid`
    (jamais `id`). `redeem` prend `rw` = coût en points de la récompense
    choisie (jamais un index) ; le catalogue complet des récompenses est
    dans `shop.rewards` (renvoyé par `me`/`login`/`pin`, via `shop_public()`)
    — pas besoin d'un endpoint séparé.
  - QR de la carte client = texte littéral `FIDELO:<jeton>` (vérifié dans
    `index.php`/`carte.php`) — même préfixe à vérifier côté scanner mobile,
    avec le même fallback de saisie manuelle que le web.
- **Écrans livrés** (testés : `tsc --noEmit`, `eslint`, `expo-doctor` 20/20,
  export Metro réel 902 modules — tous propres, mais **jamais lancé sur un
  appareil/émulateur réel dans cet environnement**, à faire par le
  propriétaire via `npx expo start` ou une build EAS) :
  - Login, Pin (+ empreinte), Dashboard (stats du jour + clients récents).
  - Scan (caméra QR + saisie manuelle + gestion blank/recent/notfound),
    Clients (liste + recherche), ClientDetail (voir/modifier/supprimer, ±1
    point, remise de récompense depuis le vrai catalogue, **relancer**).
  - Onglet **Plus** (4ᵉ onglet, menu façon Koko) → Infos du commerce
    (nom/ville/objectif/avis Google/cadeau anniversaire), Récompenses
    (éditeur du catalogue), Logo (`expo-image-picker`, upload base64),
    Sécurité (changer mot de passe avec option "déconnecter les autres
    appareils", changer le code PIN — efface le PIN en cache biométrique),
    Appareils connectés (liste + révocation un par un ou "tous sauf moi"),
    Cartes vierges (génère un lot, token `FIDELO:<jeton>`, partage texte —
    l'impression de la planche QR reste une tâche web, `cartesvierges.php`),
    Parrainage (lien + copier/partager, compteur filleuls/mois gagnés),
    Messages & annonces (inbox client, composer un envoi groupé par segment
    **via `/push.php` — endpoint différent de `/api.php`, même session/CSRF**,
    historique des envois).
  - Déconnexion (bouton en bas du menu Plus, confirmation).
- **Création de compte (signup) ajoutée** (session suivante) : `inscription.php`
  reste le formulaire web classique (HTML), mais il renvoie du HTML sur
  erreur/succès — inexploitable proprement en JSON. Ajouté `api.php?a=signup`
  (publique, même traitement CSRF que login/pin, réutilise `shop_create()`/
  `promo_apply()`/`parrain_link()`, ouvre la session directement comme login).
  Écran mobile `SignupScreen.tsx` accessible depuis Login ("Créer mon
  commerce"). Testé en isolation (succès, e-mail déjà utilisé, mot de passe
  trop court) avant de livrer.
- **Identité visuelle refaite** (même session) : l'app utilisait la police
  système + emoji + aplats sans relief ("sent" l'app générée). Chargée la
  vraie typo du site (`expo-font` : Young Serif pour titres ET gros chiffres
  de stats — même choix qu'accueil.php pour "30 %"/"91 %" —, Figtree pour le
  texte), logo vectoriel exact du site (`react-native-svg`, mêmes chemins/
  couleurs que le SVG d'accueil.php), boutons en dégradé terracotta + ombre
  (`expo-linear-gradient`), icônes vectorielles (`@expo/vector-icons`/
  Ionicons) au lieu d'emoji pour la tab bar et les en-têtes.
- Pistes restantes si besoin futur : export CSV (le serveur renvoie un
  fichier à télécharger, pas juste du JSON — nécessiterait `expo-file-system`
  + `expo-sharing`), impression réelle de la planche de cartes vierges.
- **Sécurité `ADMIN_KEY`** (évoqué en même temps par le propriétaire) :
  dans **ce dépôt Git**, `fidelo/lib.php` lit déjà `getenv('FIDELO_ADMIN_KEY')
  ?: ''` — vide par défaut, pas de valeur en dur. Si la copie EN LIGNE
  (serveur cPanel, jamais ce dépôt) contient une valeur écrite en dur sur
  cette ligne, c'est conforme à la convention établie (clé de secours réglée
  à la main, uniquement sur le serveur, jamais dans Git) — à distinguer
  d'un vrai passage en variable d'environnement serveur (PHP via `.user.ini`
  ou équivalent cPanel), que le propriétaire peut préférer pour plus de
  propreté mais qui dépend de ce que l'hébergeur autorise.

### Refonte « Cash App » + conformité Google Play (19 déc. 2026)

- **Design** : choisi par le propriétaire parmi 20 maquettes — noir #000,
  vert néon #00d64f (texte noir dessus), police Outfit, boutons pilule 64 px,
  gros chiffres, onglets icônes seules avec bouton Scanner central rond vert.
  Primitives dans `src/components/ui.tsx` (Screen/NavBar/Button/Field/Row/
  Chip/Pill/Toggle/Progress/BigNumber), tokens dans `src/theme/theme.ts`.
  Tous les écrans recodés (Login, Signup, Pin, Dashboard, Scan plein écran
  vert au succès, Clients avec filtres segments, ClientDetail, Inbox,
  Broadcast/BroadcastHistory, Réglages + 7 sous-écrans).
- **Icônes** : les assets étaient encore ceux du MODÈLE Expo (« A » bleu) —
  remplacés par la marque Fidelo (rond vert, F noir, point blanc, fond noir),
  générés par script PIL. Visuels Play prêts dans `fidelo-merchant-app/store/`
  (icône 512, bannière 1024×500).
- **Suppression de compte** (obligatoire Play) : `api.php?a=account_delete`
  (mot de passe + résiliation Stripe `st_cancel_shop` + `shop_delete_account` dans `compte.php` — fichier séparé exprès pour ne jamais devoir ré-uploader `lib.php`, qui porte la vraie ADMIN_KEY sur le serveur —
  qui efface index, shard, cartes, logos), page web publique
  `supprimer-compte.php` (URL à déclarer dans la Play Console), écran app
  Réglages → Supprimer mon compte. Politique de confidentialité complétée
  (section application mobile + suppression).
- **Permissions** : `blockedPermissions` + `recordAudioAndroid:false` →
  manifeste final vérifié par prebuild = CAMERA, INTERNET, USE_BIOMETRIC,
  USE_FINGERPRINT, VIBRATE. ⚠️ Piège vécu : `cameraPermission:false` dans le
  plugin expo-image-picker RETIRE aussi la permission CAMERA du scanner —
  ne jamais le remettre. Le logo passe par le sélecteur photo système (aucune
  permission photos).
- **Paiements** : aucune incitation à payer dans l'app (règles Play
  Payments) — `api.errorText()` remplace les messages serveur « Passez en
  illimité » (codes `quota`/`expired`) par un texte neutre. Ne jamais afficher
  `r.message` brut pour ces codes.
- **Support** : `src/config/support.ts` (tél/WhatsApp/e-mail publics du
  propriétaire) + feuille SupportSheet (Login, Dashboard, Réglages).

## ✅ Notification de proximité Google Wallet — LIVRÉE (21 déc. 2026)

(Anciennement « en attente du bda ».) Phase 1 = Google Wallet ; Apple Wallet
voir la section « Apple » en fin de fichier (code prêt, attend le compte développeur).
- Position = `lat/lng` du commerce, venant de Google Places (`place_set` /
  inscription) — PAS de géocodage Nominatim ni de GPS (l'app ne demande
  aucune permission de localisation).
- `proxMsg` (≤ 120 car.) : Réglages web (`#sProx`) + app (ShopInfo) →
  `settings_set`. `gwallet.php` : `gw_class_extra()` ajoute à la CLASSE
  `merchantLocations [{latitude, longitude}]` + `messages [{id:'prox',…}]` ;
  `gw_ensure_class` compare position + message avant PATCH ;
  `gw_class_refresh_later($sid)` (après la réponse HTTP) est appelé par
  `settings_set`, `place_set`, `place_clear`.
- Le moment/rayon d'affichage est décidé par Google (pas 30 m garantis) :
  à TESTER sur un vrai téléphone Android avec une carte ajoutée à Wallet.

## 🗺️ Feuille de route validée par le propriétaire (20 déc. 2026) — app + site

Toutes ces idées sont VALIDÉES et à ajouter à l'app mobile ET au site
(fidelo.site). La pub vidéo (dossier `fidelo-video/`) les montre déjà, mais
le propriétaire **ne la publiera qu'une fois ces fonctions livrées** (règle :
jamais promettre en pub une fonction qui n'existe pas encore).

1. **Kit NFC (1 badge + 1 carte de comptoir) envoyé à chaque commerçant** :
   - **Badge « Inscription »** (posé sur le comptoir) : le nouveau client
     approche son téléphone → sa carte Fidelo est créée (formulaire
     prénom/tél), sans application.
   - **Badge « Point »** (gardé par le commerçant, rangé en lieu sûr sous le
     comptoir) : à chaque achat, le commerçant l'approche du téléphone du
     client → +1 point sur sa carte (client identifié par le cookie
     `fidelo_card`).
   - ⚠️ Sécurité : un badge NFC « simple » expose une URL fixe que le client
     peut copier et rejouer depuis chez lui. → Utiliser des puces
     **NTAG 424 DNA (SUN/SDM)** : chaque lecture produit une URL signée
     (compteur + CMAC AES) vérifiée côté serveur, non rejouable. Garde-fou en
     plus : 1 point max par client et par jour via le badge (réglable).
   - iPhone (XS+) et Android lisent une URL NFC nativement, sans app.
2. **Notification de proximité** : voir section « EN ATTENTE » ci-dessus
   (Google Wallet `merchantLocations` puis Apple Wallet).
3. **Message « il me reste de la marchandise »** : EXISTE déjà (broadcast push
   ciblé par segment). À mettre en avant (modèles prêts : « Il me reste X …,
   -50 % jusqu'à 19 h »). Ne touche que les clients ayant accepté les
   notifications de leur carte.
4. **Avis Google** : PAS de point/récompense contre un avis (interdit par la
   politique Google — avis incentivés/« review gating » → suppression des
   avis, voire suspension de la fiche — et pratique trompeuse en France,
   DGCCRF). Version légale validée : après chaque point, la carte affiche
   « Vous avez aimé ? Laissez un avis » (lien `googleReview` déjà en place),
   SANS contrepartie. Argument : plus de clients fidèles = plus d'avis.

## 🎨 Demande du propriétaire (20 déc. 2026) — refonte COMPLÈTE du site au design de l'app

« Le site doit être modifié entièrement : même style, même thème que l'app,
même nouveau logo — tout. » Cible = design **Cash** de l'app mobile
(`fidelo-merchant-app/`) : fond noir #000, surfaces #1b1b1b/#111, texte blanc,
gris #8b8b8b, accent vert **#00d64f**, police **Outfit**, gros chiffres, boutons
pilule, nouveau logo (rond vert + « F » noir, voir `fidelo-video/src/Logo.tsx`
et les icônes de l'app). Périmètre : pages marketing (accueil, tarifs, contact,
légales) **et** espace commerçant web (`index.php`) + pages client
(`carte.php`, `rejoindre.php`) + favicon/manifest/PWA. La carte client garde
les couleurs propres à chaque commerce (thème marchand), seul l'habillage change.
⚠️ Les pages marketing v3-light ne sont PAS dans git : demander d'abord le zip
du `public_html/` live (SANS `data/`) avant toute modification.
Vidéo pub v3 validée par le propriétaire (« 3djebni bezzaf ») — publication
seulement après la livraison des fonctionnalités NFC / proximité.

## 🎨 Refonte « Nuit Cash » du site (20 déc. 2026) — LIVRÉE

- **Choix du propriétaire** : garder le film 3D cinématique (mêmes scènes) et
  seulement changer couleurs/logo/police (le projet de page d'accueil « plate »
  a été abandonné : « el site rah cinematic 3d khalih kima rah »).
- **Marketing (jamais en git)** : accueil/tarifs/contact/légales + accueil3.js,
  fidelo3-scene.js, fidelo3-textures.js recolorés (nuit noire, pots/accents
  #00d64f, Outfit auto-hébergée `fonts/outfit-*.woff2` (⚠️ PAS de .ttf : le `.htaccess` bloque l'extension `ttf` → 403 vécu en live), nouveau logo, « 20
  clients » partout). Sources de travail : `scratchpad/site3d/` (éphémère) —
  la vérité reste le live.
- **App (en git)** : `cash-theme.css` (chargé en dernier dans `</head>`)
  redéfinit les tokens (`--em`, `--card`, `--iv`, `--text`…) en clair ET sombre
  → index/inscription/rejoindre/carte/console/supprimer-compte en noir/vert.
  Imprimables (affiche, carteimp, cartesvierges) gardent un fond clair (pas de
  cash-theme). La carte client garde le dégradé du commerçant (`s.c1/s.c2`).
  Icônes PWA/favicon/logo.svg régénérés (rond vert, F noir, point blanc).
- ⚠️ **Le live a du RETARD sur git** (constaté sur le zip du 20 déc.) : le
  `lib.php` serveur n'a pas `client_segment`, `admin_announce`,
  `bday_gifts_process`, `shop_broadcast_log` (registre n° 7-12), et
  `PLAN_FREE_MAX` = 30. Donc ne JAMAIS livrer les `index.php`/`console.php`/
  `api.php`/`push.php` de git sans le `lib.php` correspondant → la livraison
  « Nuit Cash » a recoloré les versions LIVE d'index.php et console.php
  (script déterministe, vérifié identique au résultat sur git). Pour livrer
  les fonctions 7-12 un jour, il faudra mettre `lib.php` à jour sur le serveur
  (le propriétaire recolle sa ligne ADMIN_KEY à la main) — à proposer.

## 📍 Inscription enrichie + panneau de bienvenue + parrainage client (20 déc. 2026)

Demandé par le propriétaire (choix « 1 2 3 4 5 » parmi 8 propositions inspirées
des concurrents) :
- **`config.ini`** (à côté de `lib.php`, JAMAIS en git — `.gitignore` — ni dans
  un zip) porte `ADMIN_KEY = "…"`. `lib.php` le lit avec `parse_ini_file`
  (jamais exécuté) ; le `.htaccess` bloque déjà `.ini`. ⇒ `lib.php` de git est
  désormais livrable tel quel (plus besoin de recoller la clé à la main).
- **Google Places (API New)** : `lieu.php` (fichier séparé). Clé réglée dans
  console.php → bouton « 📍 Google Places » (`places_set`/`places_test`, masquée
  '••••••••', stockée `settings.places.key`). Recherche `lieu.php?a=search`
  (POST + X-CSRF, 25/h/IP) : les résultats restent EN SESSION, le serveur ne
  fait confiance qu'à un `placeId` qu'il a reçu lui-même (`places_pick`).
  `place_fields()` → `placeId, address, lat, lng, googleReview`
  (`https://search.google.com/local/writereview?placeid=<id>`). lat/lng
  serviront aux `merchantLocations` Google Wallet (proximité, en attente).
- **Inscription** : champ obligatoire « Votre nom » (`owner`) + bloc « Votre
  boutique sur Google » (visible seulement si la clé est réglée). `api.php
  signup` accepte `owner`/`placeId` en FACULTATIF (anciennes versions de l'app).
- **Réglages (index.php)** : Votre nom, Ma boutique sur Google (`place_set`/
  `place_clear`), 🎁 Cadeau de bienvenue (`welcomeBonus` 0-3, défaut 0),
  🤝 Parrainage client (`refBonus` 0-3, défaut 1).
- **Panneau de bienvenue (`carte.php`, `?bienvenue=1`)** : feuille noire du bas —
  titre, cadeau de bienvenue, objectif (« Plus que N passages pour … »),
  Ajouter à Google Wallet (Android) / à l'écran d'accueil, Laisser un avis
  Google (SANS contrepartie — jamais de point contre un avis), Inviter un ami
  (`rejoindre.php?s=<joinToken>&par=<rc>`, navigator.share → presse-papier →
  WhatsApp), message au commerçant.
- **Parrainage client** : `client.rc` (code lazy), `refBy` posé à l'inscription
  de l'ami ; à sa 1ʳᵉ visite (`visits` passe à 1 via `add_point` OU point NFC)
  `client_first_visit_rewards()` donne `refBonus` aux DEUX, une seule fois
  (`refPaid`), plafond `REF_MAX_MOIS=10` filleuls récompensés/parrain/mois,
  message « 🎉 Merci pour le parrainage ! » sur la carte du parrain.
- Correctif autofill Chrome (fond bleu) dans `cash-theme.css` (v=3).
- Testé en isolation avec un faux serveur Google (inscription + choix du lieu,
  Réglages, A rejoint → panneau, B rejoint via le lien de A → bonus + chip
  « Invité par », 1er point de B → A +1 et B +1, 2ᵉ point sans re-bonus,
  console : clé bonne/mauvaise, clé jamais renvoyée au HTML).

### ⭐ Clé Google Places — saga du 403 (21 déc. 2026, RÉSOLU)
- Le projet GCP **`fidelo-508713` (Fidelo)** est DANS l'organisation `kaderhb33-org` :
  Places API (New) y renvoie un **403 générique « The caller does not have
  permission »** (sans `reason`) même avec API activée, facturation liée, clé
  restreinte à Places API (New) et aucune restriction d'application — vérifié
  pendant 40 min. Cause non identifiée (organisation).
- **Solution** : clé « Fidelo Places » créée dans le projet **`dentist-find-502508`**
  (« Aucune organisation », déjà utilisé pour la prospection Places) → marche
  immédiatement. Ne plus perdre de temps sur le projet de l'organisation.
- Diagnostic : le bouton « Tester » de la console affiche désormais la raison
  exacte de Google (`places_search(..., $gerr)` + champ `google`).
- Bug console corrigé le même jour : avec un mot de passe déjà défini, aucun
  bouton ne permettait de le changer → « 🔑 Changer mon e-mail / mot de passe »
  dans 🛡️ Sécurité + bandeau « Redéfinir mon accès » après entrée par `?k=`.

## 📖 Menu du restaurant — FACULTATIF (21 déc. 2026)

Demande du propriétaire : « nzidou el menu ta3 l'restaurant ida 7ab ydirou »,
choix : **les deux** (photos OU carte écrite, au choix du commerçant), sur le
**site**, l'**app** et la **carte client** — l'ajout du menu reste optionnel.
- `menu.php` (fichier séparé) : fonctions `menu_view`, `menu_clean_cats`
  (≤ 20 catégories × 60 plats, champs tronqués), `menu_photo_store` (data:URI
  → JPEG ≤ 1600 px via GD, EXIF supprimé, ≤ 6 Mo, 6 photos max) + points
  d'entrée publics GET : `menu.php?s=<shopId>` (page lecture seule, `r=`
  retour vers la carte, validé par regex) et `&f=<photoId>` (photo).
  Photos stockées `data/brand/<shopId>-menu-<id>.jpg` → effacées par
  `shop_delete_account` (glob `<id>-*`). Menu masqué ⇒ page/photos en 404
  pour le public, photos visibles seulement par le commerçant connecté.
- `$shop['menu'] = {on, photos[], cats[{t, items[{n,p,d}]}], at}` ;
  `shop_has_menu()` (lib.php) = `on` ET non vide → `hasMenu` dans
  `shop_public` et dans `carte.php?a=get`.
- api.php : `menu_get`, `menu_set` (on, cats JSON), `menu_photo_add`,
  `menu_photo_del`, `menu_photo_move` (la 1ʳᵉ photo active le menu).
- Web : Réglages → « 📖 Mon menu (facultatif) » (photos réduites dans le
  navigateur avant envoi, éditeur catégories/plats/prix/description).
  Carte client : bouton « Voir le menu » ; rejoindre.php : lien « Voir le menu ».
  Prix « 9.50 » affiché « 9,50 € » ; texte libre (« Prix du jour ») gardé tel quel.
- App : `MenuScreen` (Plus → Mon menu), `expo-image-manipulator` réduit la
  photo à 1600 px avant l'envoi (aucune permission ajoutée).
- Testé : isolation Playwright (2 photos, réordonner, 2 catégories, XSS
  échappé, bouton carte + lien rejoindre, menu masqué → 404 public / 200
  commerçant, traversée `../` → 404) ; app : tsc, eslint, expo-doctor 20/20,
  export Metro Android (1118 modules). Jamais lancé sur un vrai téléphone ici.

## ⭐ Bouton « Nos offres » (21 déc. 2026)

- `index.php` : bouton étoile `#btnOffers` dans l'en-tête → `openOffers()`
  (formule actuelle, essai restant, 3 cartes Mensuel/Annuel/À vie, portail
  Stripe « Gérer mon abonnement · factures »). `showUpgrade()` (quota atteint)
  ouvre la même feuille. `const PLAN_MAX` = `PLAN_FREE_MAX`.
- `stripe-webhook.php` : pose `billing='stripe'` + `stripeCustomer` ; passage
  à vie depuis un abonnement → `st_cancel_shop` de l'ancien (jamais 2
  prélèvements) ; `subscription.deleted` ne rétrograde PAS un commerce à vie
  ni un commerce Google Play.
- `stripe.php` `st_portal_url()` + action `stripe_portal` (le portail client
  doit être activé une fois dans le tableau de bord Stripe).
- `stripe_checkout` refuse : `gplay` (abonné Play), `deja` (à vie),
  `portal_needed` (déjà abonné → seul « à vie » ouvre un paiement).
- `shop_public` expose `billing` (stripe|gplay|''), `portal`, `trialEnds`.

## 🏷️ Badges NFC sécurisés — NTAG 424 DNA / SUN (21 déc. 2026)

- `badge.php` (fichier séparé, fonctions + point d'entrée public) :
  AES-CMAC RFC 4493 maison (`openssl` aes-128-ecb), déchiffrement PICC et
  SDM MAC selon NXP AN12196 (SV2 = 3CC3 0001 0080 ‖ UID ‖ compteur LSB,
  troncature aux octets impairs). **Validé** sur les vecteurs RFC 4493 ET le
  vecteur NXP (clé 0, `EF963FF7…1E88` / `94EED9EE65337086` → UID
  04DE5F1EACC040, compteur 61). Entrée MAC acceptée : vide OU « <p>&m= ».
- Registre `data/badges.json` (verrou `db_lock('badges')`) :
  `{id: {shop, kind: point|inscription, key (hex, point seulement), ctr, uid,
  on, label, n, last}}`. Console → fiche commerce → « 🏷️ Badges NFC » (créer,
  clé affichée une fois + « Voir la clé », copier l'URL, désactiver,
  réinitialiser compteur, supprimer ; option « clé d'usine » 00… pour tests).
- Badge **Point** : `badge.php?b=<id>&p=<PICC 32 hex>&m=<MAC 16 hex>` →
  vérif signature, UID figé à la 1ʳᵉ lecture, un numéro = un point (règle
  complète : « NFC : tous les cas », plus bas), puis `nfc_credit()` sur le client du
  cookie `fidelo_card`. Badge **Inscription** : `badge.php?b=<id>` → carte du
  client s'il a le cookie, sinon `rejoindre.php`.
- **Limite par jour** `nfcDayMax` (1/2/3/5, 0 = sans limite, défaut 1 ;
  Réglages web `#sNfcMax` + app ShopInfo) — jour Europe/Paris, champs client
  `nfcD/nfcN`. -1 = badge désactivé (perdu ou volé).
  Limite atteinte → `carte.php?…&nfcmax=<n>` → toast « à demain ».
- Testé en isolation : 15 cas (lecture OK, rejeu, MAC faux, autre puce,
  mauvaise clé, compteur ancien, badge inconnu/désactivé, sans cookie,
  limite 1 et 2/jour, statique avec/sans limite).
- ⚠️ Programmer la puce (NXP TagWriter / TagXplorer) : URL de la console,
  miroir PICC chiffré à la place des 32 zéros de `p=`, SDM MAC à la place des
  16 zéros de `m=`, même clé pour SDM Meta Read et SDM File Read. Jamais
  testé ici sur une vraie puce.

- **Badge Point sur NTAG213** (30 déc. 2026, demandé car le 424 DNA arrive
  lentement) : `chip:'213'`, pas de clé, URL `badge.php?b=<id>&m=` ; la puce
  ajoute `<UID 14 hex>x<compteur 6 hex>` (miroir ASCII, fiche NXP §8.7.3,
  `nfc213_read()`). UID figé, rechargement par le même client = carte sans point,
  visiteur sans carte = compteur non touché.
  - ⚠️ **Rien n'est signé** : quelqu'un qui sait faire peut écrire un compteur
    inventé. Vrai plafond = `nfcDayMax` ; « sans limite » est ramené à 5/jour
    sur ces puces. Pour une protection forte : 424 DNA, toujours accepté.
  - Saut > `NFC_SAUT` (60) → refus, puis recalage si le MÊME client relit la puce
    dans les 5 min (`cand`) : un badge resté collé à un téléphone ne se bloque
    jamais. `refus` compté et affiché en console.
  - TagWriter : cocher « Add Tag UID (mirror) », « Add Interaction Counter
    (mirror) », « Enable Interaction Counter ». Des utilisateurs signalent
    « Store failed » : tester sur UNE puce avant d'en préparer d'autres.
  - Testé en isolation (27 cas, dont 6 téléphones au même instant).
  - ✅ **Validé sur une vraie puce le 31/12/2026, 100 % à l'iPhone** : point
    crédité, 2ᵉ point refusé (limite 1/jour, voulu). TagWriter iOS refuse l'URL
    (« Please provide a valid URL ») et ne montre pas le miroir → utiliser
    **NFC Tools** (wakdev) : URL terminée par `00000000000000x000000`, puis
    « Commandes NFC avancées » : `A2 2A 10 05 00 00` (compteur) et
    `A2 29 F4 00 0F FF` (miroir page 0F octet 3), réponse `0A` à chacune.
    La console calcule tout (`ntag213Prog()`, « 📱 Programmer avec un iPhone »).
  - ⚠️ Les puces du lot acheté sont des **compatibles** : UID en `53…`, pas `04…`
    (NXP). `nfc213_read()` accepte tout UID de 7 octets ; ne pas remettre `04`.
  - iPhone : l'appui sur la notification est imposé par Apple pour un simple lien web. Un App Clip
    affiche une carte à la place (voir « App Clip » en fin de fichier).
- **Plusieurs cartes par téléphone** (31/12/2026, bug trouvé par le
  propriétaire) : le cookie `fidelo_card` contient désormais TOUTES les cartes du
  téléphone, séparées par « . », la plus récente en tête (20 max, une par
  commerce). Toujours passer par `cookie_cards()`, `cookie_card_for($shopId)` et
  `cookie_card_set($card)` (lib.php), jamais lire `$_COOKIE` directement. Avant,
  ouvrir la carte d'un autre commerce envoyait le client inscrit vers le
  formulaire d'inscription au lieu de créditer son point.
- App (dans git, visible à la prochaine version) : `settings/NfcScreen`, « Badge NFC »
  directement dans Réglages, avec « Désactivé » (-1) et l'aide pour le téléphone du
  client. La version publiée l'a dans « Infos du commerce » et renvoie -1 sans y toucher.

### Fiche commerçant à imprimer (01/01/2027, demandée par le propriétaire)

`fidelo-merchant-app/store/fiche-commercant/` : `node fiche.js` → `fiche-commercant.pdf`
(A4 recto verso ; recto = 4 gestes + barre d'onglets, verso = première fois, badge, soucis).
Les libellés entre « » sont ceux de l'app et `fiche.js` arrête un texte qui déborde : la relire
et la régénérer après tout changement d'écran. Captures = vraie app (aperçu web), commerce et
cliente fictifs, aucune ville. Le réglage du badge y renvoie vers fidelo.site (l'écran
« Badge NFC » de l'app n'arrive qu'après la 1.0.4).
Corrigé en faisant les captures (prochaine version de l'app) : caméra refusée → résultat du
code saisi en plein écran (il passait sous les boutons) ; objectif affiché = dernière
récompense, plus `shop.goal` (« 10 / 40 » au lieu de « 10 / 10 ») ; long nom de cadeau coupé.

### NFC : tous les cas (31/12/2026, demandé par le propriétaire) — EN LIGNE le 01/01/2027

10 fichiers relus identiques sur le serveur. Retour arrière : Mac `sauvegardes/nfc-0101/`
(`envoyer.sh sauvegardes/nfc-0101/<fichier> <fichier>`, `lib.php` en dernier).

- **Bug trouvé** : l'iPhone garde sa notification jusqu'à l'appui, donc les liens
  arrivent dans le désordre. L'ancienne règle « compteur strictement croissant »
  faisait perdre le point au client qui appuyait après le suivant.
- **Règle actuelle** (`badge_lire`) : un numéro vaut UNE fois, le jour même. `ctr` =
  plus grand numéro accepté, `bas` = tout ce qui est à ce niveau ou dessous est
  périmé, `vus` = numéros servis aujourd'hui (→ client). `autre` = UID d'une 2ᵉ puce
  portant le même lien (refusée, signalée en console). La journée change à 5 h.
- Droit du client (`nfc_refus` : 90 s, limite, commerce arrêté, badge coupé) vérifié
  AVANT de consommer le numéro : un numéro refusé reste valable ce jour-là.
- **Jamais de refus muet** : un client qui a sa carte arrive toujours dessus, avec
  `nfcwait`, `nfcmax` ou `nfcinfo=carte|encore|puce|coupe|off` (`nfc_suite` →
  `nfcNote`). Page seule réservée au badge inconnu et à la puce à moitié programmée
  (elle dit quelle étape refaire).
- **Nouveau client sur le badge « Point »** : `rejoindre.php?…&tap=<badge>.<lecture>`
  → inscription → retour à `badge.php` (`nv=`) → 1er point tout de suite.
- **Registre** : `badges.json` est dans les sauvegardes quotidiennes et se reprend
  seul s'il est abîmé (`badges_registre`). Restauration console : n'ajoute que les
  badges manquants, ne recule jamais un compteur.
- **Console** : « Puce déjà programmée » (coller son lien) pour donner une puce
  verrouillée à un autre commerce, ou réenregistrer un badge supprimé. Impossible
  en 424 DNA (clé dans la puce).
- Limite d'inscriptions : 60/h par commerce et adresse, 120/h par adresse (12/h
  avant : le Wi-Fi du magasin bloquait les clients le jour de l'ouverture).
- Trouvés au passage : cadeaux d'anniversaire sautés quand le premier passage du jour
  était un scan ou un badge (`jourHome` + `daily_auto`) ; logo parfois envoyé à moitié
  quand plusieurs téléphones arrivent ensemble, puis gardé un an (`brand_sert`).
- Certificat HTTPS : `ssl_jours`, e-mail quotidien les 14 derniers jours (`cron.php`)
  et ligne dans 🛡️ Sécurité. Toutes les puces et tous les QR mènent à fidelo.site : ne
  jamais laisser expirer le domaine ni changer `badge.php?b=`, `rejoindre.php?s=`.
- Essais : 109 vérifications sur copie isolée (12 sur 33 réussies avant correction) +
  écrans Playwright. Jamais essayé : puce verrouillée, Android, 424 DNA réels.
- **Imposé par Apple** (iPhone XS et suivants) : écran allumé, déverrouillé une fois
  depuis le démarrage, Wallet et appareil photo fermés, appui sur la notification.
- **À dire aux commerçants** : badge jamais sur du métal, ni posé sur un téléphone (son
  compteur avance tout seul) ou sur le terminal de paiement (il peut gêner le sans
  contact) ; « Point » reste chez le commerçant ; perdu ou volé → Réglages → « Badge
  désactivé ».
- **Verrouillage** : définitif, à essayer d'abord sur UNE puce Point. Jamais « Définir
  un mot de passe » dans NFC Tools (écrase la page du compteur).

## ▶️ Google Play Billing (21 déc. 2026)

- Produits Play Console : `fidelo_mensuel`, `fidelo_annuel` (abonnements),
  `fidelo_avie` (produit intégré, achat unique) → même champ `plan` que Stripe,
  `billing='gplay'`, `gplayToken/gplayProduct/gplayExp`.
- `playbilling.php` : compte de service (scope androidpublisher, JWT RS256,
  jeton en cache `data/gplay-token.json`), `gp_check` (subscriptionsv2 /
  products), `gp_ack`, `gp_apply`, `gp_cancel_shop` (suppression de compte),
  + point d'entrée **RTDN** Pub/Sub push `playbilling.php?t=<hook>` (secret
  32 hex créé par la console) : la notification ne sert qu'à savoir QUEL jeton
  relire, l'état vient toujours de Google.
- `api.php gplay_verify` (productId, token) : refuse `account` (identifiant
  masqué ≠ sha256('fidelo-gplay:'+shopId), envoyé par l'app comme
  `obfuscatedAccountId`, exposé `shop.gpAcct`), `used` (jeton rattaché à un
  autre commerce, carte `settings.gplay.tokens[sha1(token)]`), `pending`,
  `inactive`, `stripe` (déjà abonné par carte). Passage abonnement Play →
  à vie : résilie l'ancien abonnement Play.
- Console → « ▶️ Google Play » (`gp_set`/`gp_test`, JSON jamais renvoyé).
- App : `expo-iap` 6.7.3 épinglé sur le Play Store (`app.json` →
  `["expo-iap", {"android": {"store": "play"}}]`, `openiapStore=play`),
  écran `OffersScreen` (Plus → Nos offres) : prix réels du Play Store,
  achat → `gplayVerify` → `finishTransaction` → `refresh`. Abonné Stripe :
  aucun achat proposé. Testé : tsc, eslint, expo-doctor 20/20, prebuild,
  export Android (1142 modules). Serveur testé contre un faux Google
  (14 cas : comptes, jetons, RTDN suspension/rétabli/résilié/expiré,
  remboursement à vie, exclusivité). **Jamais testé avec le vrai Play Store**
  (nécessite l'app publiée au moins en test interne).


## 🪪 Tableau après scan — modèle « En 2 étapes » (21 déc. 2026)

Choisi par le propriétaire parmi 5 maquettes (n° 3). `carte.php`
`maybeShowWelcome()` : ① Gardez votre carte (Google Wallet sur Android si
`M.gw`, sinon écran d'accueil ; masqué en PWA ou si déjà ajouté depuis ce
téléphone lors d'un point — `localStorage fidelo_wl_<card>`), ② avis Google
SANS contrepartie (étoiles décoratives). Étape faite → ✓ et la suivante s'allume.
Déclencheurs : `?bienvenue=1` (inscription), `?pt=1` (point NFC), `?scan=1` /
`?deja=1` (« Re-bonjour »). **Client déjà inscrit qui rescanne le QR du
commerce** : `rejoindre.php` lit le cookie `fidelo_card`, et si la carte est à
CE commerce → redirige vers `carte.php?c=…&scan=1` (plus de formulaire). Lien
« Ce n'est pas vous ? » → `rejoindre.php?s=…&nouveau=1` (force le formulaire).
`carte.php?a=get` expose désormais `shop.join` toujours (déjà public via le QR).

## 💚 Relance auto des absents + bilan mensuel par e-mail (21 déc. 2026)

- `relance.php` (fichier séparé) : `winback_cfg` (wbOn défaut on, wbDays
  21/30/45/60 défaut 30, wbGift 0-3 défaut 1, wbMsg ≤ 160 car. avec
  `{prenom}`/`{commerce}`), `winback_targets` (≥ 1 visite, absent depuis N
  jours mais < 365 j, une seule relance par absence : `wbAt < last`, ni
  vierge ni corbeille, max 150/passage), `winback_process` (cadeau + `msg` +
  `notif` + évènement `winback`, puis push APRÈS la réponse). ⚠️ Le push
  après réponse ne doit NI verrouiller NI écrire (le flock du shard est
  encore tenu pendant les shutdown functions → interblocage).
- **Statistiques mensuelles** `data/shops/<id>.stats.json` : `stats_roll()`
  appelé dans `shard_write` AVANT la troncature des 300 évènements (curseur
  lastAt/lastAtN = pas de double comptage). `wbBack` = clients revenus après
  une relance (1er point après `wbAt`).
- `report_stats/report_html/report_send` : e-mail HTML noir/vert (passages
  vs mois précédent, nouveaux, fidèles, cadeaux, avis ouverts, relancés,
  revenus). `report_due` : le mois précédent, une seule fois (`repSent`),
  pas pour un commerce créé ce mois-ci, désactivable (`repOn`).
- Déclenchement : `daily_auto()` une fois/jour (garde `autoDay`) depuis
  l'action `home` ET `cron.php` (CLI, ou URL `?k=ADMIN_KEY` sinon 403).
  Cron cPanel conseillé : `php /home/<compte>/public_html/cron.php` 1×/jour.
- `pushlib.php` : fonctions VAPID extraites de `push.php` (réutilisées par
  relance.php). api.php : `bilan`, `bilan_mail` (3/h), `relance` devenu RÉEL
  (message + push, `deja` si < 20 h). Carte : action `avis` (clic sur
  « Laisser un avis » compté 1×/jour/carte).
- UI : onglet Stats → panneau « Votre bilan » + feuille « ⚙️ Relance &
  rapport » ; Réglages → « 💚 Relance auto & bilan mensuel ».
- Testé en isolation (5 clients synthétiques : 2 relancés, 3 ignorés à
  raison, 2ᵉ passage idempotent, retour compté). `mail()` non testable ici
  (pas de sendmail) → tester en live avec « Recevoir le bilan maintenant ».

## 🌐 Site : section « Tout est inclus » (21 déc. 2026, zip uniquement)

`accueil.php` : section `#fonctions` insérée APRÈS `#spacer` (le film 3D
calcule sa progression uniquement sur la hauteur de `#spacer` → aucun impact)
et avant `<footer>`, fond noir, `z-index:5` : tableau 2 étapes, NFC, relance
auto, bilan mensuel, proximité Wallet, messages groupés, bienvenue/parrainage/
anniversaire, menu, CTA « Tout ça dès 0 € ». `tarifs.php` : bandeau « Dans
chaque formule » + ligne « Toutes les fonctions » = Incluses. Jamais en git.

## 📦 Kit comptoir 19 € — 1 badge NFC + 1 carte de comptoir NFC (21 déc. 2026)

⭐ Contenu exact (précisé par le propriétaire le 24 déc.) : **1 badge NFC** (le
« Point ») et **1 carte de comptoir NFC** avec QR (l'« Inscription »). Ne plus
écrire « 2 badges ».

Demande du propriétaire : le kit n'est PAS gratuit (il achète lui-même les badges
et cartes) → **19 € TTC, paiement unique, OBLIGATOIRE pour tous les commerçants**
pour démarrer. Deux options : **livraison offerte (La Poste)** ou **retrait à
Créteil** (adresse = `EDITEUR`).
- `kit.php` : `KIT_PRIX=1900`, `kit_checkout_url()` (Stripe Checkout
  `mode=payment`, `metadata.kind=kit`, adresse FR collectée si livraison, téléphone,
  facture Stripe), `kit_from_session()` (idempotent par session, `paid` exigé,
  10 derniers gardés dans `$shop['kits']` — l'index, pas le shard),
  `kit_last()`, `kit_mail()`. Statuts : paye → expedie | pret → remis (| annule).
- `api.php` `kit_checkout {dl: livraison|retrait}` → `{url}` | `deja` | `stripe_off`.
  `shop_public()` expose `kit {id,st,dl,at,track}`.
- `stripe-webhook.php` : branche `kind=kit` AVANT les abonnements
  (`checkout.session.completed` + `async_payment_succeeded`) + e-mail à
  `EDITEUR['inbox']`. ⚠️ Ajouter l'évènement `checkout.session.async_payment_succeeded`
  côté Stripe.
- `console.php` : bouton « 📦 Kits · N à traiter » → statut + n° de suivi ;
  expédié/prêt = e-mail au commerçant (lien suivi La Poste).
- `index.php` : bandeau « Commandez votre kit » sur l'accueil tant qu'aucun kit,
  feuille livraison/retrait → Stripe ; suivi de statut ; Réglages « 📦 Mon kit ».
- App : `KitScreen.tsx` (Plus → « Kit comptoir ») ouvre Stripe dans le navigateur
  (bien physique → autorisé hors Google Play Billing / Apple IAP).
- Pas de blocage dur à ce jour (incitation forte seulement) — à confirmer.
- Vidéo commerçant : scène `CKit` (« Téléchargez l'application… recevez votre
  badge et votre carte de comptoir · 19 € ») ; l'offre finale ne dit plus « sans
  carte bancaire » (contradiction avec le kit).

## 🛡️ Audit sécurité complet du 21 déc. 2026 (live + code)

Déclencheur : le propriétaire ne pouvait plus entrer dans la console avec le
mot de passe qu'il venait de définir.
- **⭐ Cause probable trouvée — course sur l'index** : chaque requête ne
  verrouille que SON commerce (`db_lock($sid)`), mais `db_save()` réécrit tout
  `db.json` → une requête commerçant chargée AVANT un changement de la console
  (mot de passe, clé Stripe…) ou du webhook (kit payé, abonnement) l'écrasait
  en sauvant APRÈS. **Corrigé** : `db_load()` mémorise ce qu'il a lu
  (`$db['_bid']` → `$GLOBALS['FIDELO_DB_BASES']`, jamais écrit sur disque) ;
  `db_save()` relit le disque sous `data/.indexlock` et fusionne à 3 voies
  (`db_merge_index` : réglage par réglage, commerce par commerce, champ par
  champ — seul ce que la requête a modifié est écrit). 14 tests unitaires +
  test HTTP 40 requêtes parallèles. `cards_sync` sous `data/.cardslock`.
- **Rate-limit effaçable** : `_rl` était coupé aveuglément à 500 entrées et
  `carte.php?nfc=<aléatoire>` créait une clé par requête → on pouvait effacer
  le compteur de connexion console (essais illimités). Corrigé : purge des
  compteurs périmés (> 24 h) puis des plus anciens, plafond 3000 ; `?nfc=`
  d'un commerce inconnu n'écrit plus rien.
- `push.php` : `send`/`keygen` sans CSRF + `url` libre (redirection vers un
  site tiers via notification) → CSRF obligatoire, lien forcé vers la carte ;
  `sw.js` n'ouvre que des pages du même domaine.
- Logo/menu : `img_dims_ok()` (≤ 8000 px/côté, ≤ 40 MP) avant décodage GD.
- `X-Powered-By` (LiteSpeed ignorait `Header unset`) → `header_remove` dans lib.php.
- `.htaccess` : kit/compte/relance/pushlib bloqués en accès direct, robots.txt
  autorisé, redirection www → fidelo.site. Livré en « à coller » (ne jamais
  écraser le .htaccess live : cPanel peut y avoir ajouté ses lignes PHP).
- Ajout `robots.txt` + `sitemap.xml` (404 avant).
- **Live, côté propriétaire** : le certificat SSL ne couvre PAS
  `www.fidelo.site` (certificat par défaut `*.web-hosting.com`) → erreur de
  sécurité pour qui tape « www ». À régler : cPanel → SSL/TLS Status →
  inclure www → Run AutoSSL (ou réémission Namecheap, comme pour DentWebPro).
- Vérifié OK en live : data/, config.ini, lib.php, .git, sauvegardes, error_log
  → 403 ; HTTPS forcé ; HSTS, CSP, nosniff, X-Frame-Options présents ; cookies
  de session Secure + HttpOnly + SameSite=Lax.

## 📱 Parité app ↔ espace web — audit complet du 22 déc. 2026

Comparaison action par action (`api.php` ↔ `index.php` ↔ `src/api/client.ts`)
+ libellé par libellé de l'espace web. Ajouté dans l'app (`fidelo-merchant-app`) :
- **Relance auto & bilan** (`settings/BilanScreen`) : bilan du mois (`bilan`),
  réglages `wbOn/wbDays/wbGift/wbMsg/repOn`, `bilan_mail`, clients endormis + Relancer.
- **QR d'inscription** (`QrShareScreen` générique + `config/links.ts`) :
  `rejoindre.php?s=<join>`, `/j/<short>`, `affiche.php` (public) ; bouton dans
  Clients + Réglages. QR dessiné en SVG (`components/QrCode`, lib `qrcode-generator`
  = même que le web).
- **Carte du client** (fiche client « Sa carte » + menu) : `carte.php?c=`,
  `carteimp.php` ; affichée automatiquement après la création d'un client.
- **Statistiques** (`StatsScreen`) : actifs 30 j, courbe 8 j, segments, top 5,
  **export CSV** (`api.php a=export`, fichier via `expo-file-system` + `expo-sharing`).
- **Objectif du jour** (barre) + **bandeau kit 19 €** sur l'accueil (le kit est
  obligatoire) ; relecture du commerce seulement si en ligne.
- **File hors-ligne des scans** (`storage/queue.ts`) : erreur réseau au scan →
  mémorisé, crédité au prochain chargement de l'accueil (comme `flushQueue` web).
- **Cartes vierges** : ouvre `cartesvierges.php?ids=` (public) pour imprimer.
- **Modèles de messages groupés** (feuille de route n° 3, jamais construit
  avant) : 5 modèles (« Il me reste… -50 % jusqu'à 19 h », nouveauté, offre du
  jour, horaires, vous nous manquez) — app (`BroadcastScreen`) ET web (`BC_TPL`).
- Volontairement web-only : paiement Stripe des abonnements (règles Play),
  passkeys WebAuthn (`wa_*`, l'app a le code + empreinte), PWA « écran d'accueil ».
- **Site marketing (zip only)** : « sans carte bancaire » remplacé par le kit
  19 € (accueil/tarifs), FAQ « Dois-je acheter du matériel ? » corrigée (disait
  « Non »), ligne « Kit comptoir » ajoutée au tableau des tarifs. Base : `scratchpad/site4` → `site5`.
- Vérifié : tsc, eslint, expo-doctor 20/20, `expo export` Android OK ; serveur
  isolé : bilan/settings wb/export CSV/stats/join testés, modèles web testés
  Playwright (0 erreur JS). Écrans app jamais vus sur un vrai téléphone.

## 🕵️ Test d'intrusion du 22 déc. 2026 (site + app) — 21 attaques, toutes bloquées

Attaques jouées sur une copie isolée AVANT (21/21 réussies) puis APRÈS
correctif (0/21), + non-régression navigateur (inscription, scan, PIN,
visage/empreinte, NFC, console, suppression de compte). Jamais joué sur le live.
- **E-mail piégé → prise de contrôle de la console** : `FILTER_VALIDATE_EMAIL`
  accepte `"<img…onerror=…>"@x.fr`. → `email_ok()` partout (jamais le filtre PHP
  seul) + `escH()` sur TOUT ce qui entre dans `innerHTML` de console.php +
  `JSON_HEX_TAG` pour tout `json_encode` placé dans un `<script>` (un commerce
  nommé `<!--<script>` rendait la console inutilisable).
- **Sessions révocables** : `sessV` (version par commerce) + `devKill`
  (appareils coupés) vérifiés par `session_shop($db)`. ⚠️ Toujours passer par
  `session_shop()`/`require_shop()` pour un DROIT ; `current_shop_id()` ne sert
  qu'à choisir le verrou/shard. Ouvrir une session = `shop_session_open()`.
  Console : `admin_ok($db)` (durée + mot de passe inchangé).
- **SSRF push** : `push_sub_clean()`/`push_endpoint_ok()` (liste des services
  des navigateurs), revérifié dans `push_one()`.
- **Carte d'autrui par téléphone** (rejoindre.php) : il faut aussi le même
  prénom + nom (`same_person()`), 5 échecs/h/IP.
- **Stripe** : `payment_status=unpaid` n'active plus la formule ; elle l'est à
  `checkout.session.async_payment_succeeded` (évènement à cocher côté Stripe).
- **Force brute par compte** : 20 essais/15 min par e-mail toutes IP confondues,
  sauf appareil de confiance ; temps de réponse identique si l'e-mail n'existe pas.
- NFC statique : ne crédite plus dès que le commerce a un badge « Point »
  sécurisé actif (sinon inchangé, choix du propriétaire → rejouable à distance).
- Mots de passe ≥ 8 + liste noire (`pass_weak`), codes faciles refusés
  (`pin_weak`) ; les anciens mots de passe de 6 caractères marchent toujours.
- Divers : `googleReview` http(s) seulement, CSV neutralisé (`csv_cell`),
  inscription fermée respectée par l'API, champs bornés, tableaux `?c[]=`
  ignorés à l'entrée, Host hors liste → fidelo.site, WebAuthn exige l'identité
  vérifiée, suppression complète (stats, badges, abonnement résilié d'abord),
  quota sur la corbeille, abonnement arrêté = plus de point NFC ni nouvelle
  carte, cartes fusionnées (alias) de nouveau scannables.
- App : file hors-ligne liée au commerce, `allowBackup:false`, exports CSV
  effacés, retour à la connexion si la session est coupée.
- Reste ouvert : codes promo par défaut `PARRAIN`/`QUARTIER` illimités et
  visibles dans ce dépôt public ; `npm audit` = outils de build Expo seulement.

## 🔑 « Le mot de passe changé ne marche pas » — doublons d'e-mail (22 déc. 2026)

Symptôme du propriétaire : mot de passe commerçant (et console) changé plusieurs
fois → « mot de passe incorrect » au login depuis un autre appareil.
- **Cause RÉELLE (reproduite en isolation)** : plusieurs commerces portaient le
  MÊME e-mail (doublons créés avant le contrôle d'unicité à l'inscription).
  `shop_by_email()` renvoyait LE PREMIER de la liste → la réinitialisation
  console modifiait le bon commerce, mais `auth_login` matchait toujours le
  doublon (ancien mot de passe) → échec à chaque essai.
- **Correctif** : `shops_by_email()` (tous les homonymes) ; `auth_login` choisit
  celui dont le mot de passe correspond (pas le premier), avec une vérification
  « à blanc » pour garder un temps de réponse constant (anti-énumération, testé
  59 ms vs 54 ms). Fichier : `lib.php` uniquement.
- **Le propriétaire doit aussi** : dans la console, supprimer le commerce EN
  DOUBLON (garder celui qui a les vrais clients), sinon deux fiches coexistent.
- **Admin console** : `admin_set`/`admin_login` testés OK (changement + login
  depuis un autre appareil). Entrer par `?k=` puis « Redéfinir mon accès » reste
  la voie sûre si le mot de passe admin semble refusé.
- **Bonus même correctif** : WebAuthn (déverrouillage visage/empreinte) exigeait
  l'indicateur UV (0x05) côté serveur → bloquait des passkeys réels (Chrome/
  iCloud sur Mac). Revenu à « présence requise » (0x01) ; l'identité reste exigée
  côté navigateur (userVerification:'required').

## 👑 Logo automatique « Écusson premium » (22 déc. 2026)

Le logo auto (quand le commerçant n'a pas téléversé le sien) était un simple
monogramme sur un disque dégradé — jugé peu pro par le propriétaire. Remplacé par
un **écusson/blason** (choix du propriétaire parmi 5 styles présentés) :
- `brand.php` (branche sans logo téléversé) dessine en GD : bouclier (2 cubiques
  de Bézier échantillonnées + masque), dégradé vertical clair→foncé par type de
  commerce (`brand_colors`), liseré intérieur, **monogramme serif**
  (`fonts/brand-serif.ttf` = Libre Baskerville Bold, OFL, lu côté serveur donc le
  blocage .ttf du .htaccess HTTP ne gêne pas), arc « laurier » + point.
  Rendu **2× puis réduit** (anti-crénelage). Helpers : `poly_fill`/`poly_line`
  (compat PHP 7/≥8.1), `bez_cubic`.
- Cache versionné : `BRAND_VER='e2'` dans le nom de fichier → changer la constante
  régénère tous les logos. `$stamp` forcé ≥ 1 (aligne sur le `v=1` de la carte →
  le cache est réutilisé au lieu de redessiner à chaque affichage).
- Utilisé partout automatiquement : carte client (`#ic` + `#brandMark`), aperçu
  Réglages, image de classe Google Wallet. Logo téléversé par le commerçant =
  prioritaire (branche inchangée). Hero (bandeau) inchangé.
- Livré en zip : `brand.php` + `fonts/brand-serif.ttf` (à mettre dans
  `public_html/` et `public_html/fonts/`).

- **29/12/2026** : le dessin vit dans `ecusson.php` (`ecusson_im($shop)`, 660×660),
  partagé par `brand.php` ET `applewallet.php`. Apple Wallet affichait encore les
  simples initiales (ancien logo refusé) : ne plus jamais dessiner de monogramme à
  part. Changer le nom du commerce renouvelle l'écusson (`brandAt`).

## ⏳ Formule gratuite complète → suspension à 15 jours + suppression d'un commerce (22 déc. 2026)

⚠️ La règle des 15 jours ci-dessous est REMPLACÉE depuis le 26/12/2026 par « Premier mois offert » (fin de ce fichier) ; suppression d'un commerce et correctif `db_save` restent valables.

Demande du propriétaire : un commerçant qui atteint 20 clients et ne paie pas est
suspendu après 15 jours ; et pouvoir supprimer un commerce définitivement.
- **Règle** (`lib.php` : `quota_concerne/quota_stamp/quota_fin/quota_suspendu`) :
  statut `trial` + formule Découverte + essai de 10 j terminé + ≥ `PLAN_FREE_MAX`
  clients → `quotaDepuis` posé par `db_save`. Repasser sous 20 = PAUSE
  (`quotaPris`), pas remise à zéro. Payé ou statut « Actif » (console) = jamais
  suspendu, compteurs effacés. Délai = `settings.quotaJours` (défaut 15, 0 =
  jamais ; console → 🛡️ Sécurité). Le compte de démo Google Play doit être « Actif ».
- **Changement assumé** : l'ancien délai de grâce bloquait TOUT commerce gratuit
  14 j après l'essai, même avec 3 clients (contraire à « gratuit sans limite de
  durée »). `settings.grace` ne concerne plus que les « Impayé ».
- **Suspendu = `shop_readonly`** : connexion, consultation et PAIEMENT restent
  possibles ; plus de points, clients, messages groupés, cadeaux automatiques.
  `shop_alert` → `quota_<jours>` / `quota_off` (bandeau cliquable + « Nos offres »).
- **3 e-mails** (`relance.php quota_rappel`, via `daily_auto`) : au 20e client,
  à J-3, à la suspension (`quotaMail` = dernière étape envoyée).
- **Console** : 🗑 sur chaque ligne ET dans la fiche → `delShop()` (nom exact à
  taper) ; si Stripe/Google Play refuse la résiliation → « Supprimer quand même »
  (`shop_del` + `force=1`, le propriétaire résilie lui-même).
- **⭐ Bug ancien corrigé dans `db_save`** : `$ref = &shop_ref(...)` laisse une
  référence dans `$db['shops']` ; la copie `$index = $db` la partageait, donc le
  `unset(clients)` vidait aussi les clients de l'appelant. Conséquence : relance
  auto et bilan mensuel lancés depuis `home` tournaient sur 0 client (seul
  `cron.php` marchait). Corrigé par recopie `array_map`.
- `tarifs.php` (zip uniquement, base `site5` → `site6`) : FAQ « 20 clients » réécrite.
- Testé en isolation : 15 cas unitaires + 18 vérifications Playwright, 0 erreur JS.

### Conservation des données (23 déc. 2026)
- `backups_purge()` (lib.php, appelée par `db_backup()`) : archives effacées au
  bout de **30 jours** (`BACKUP_JOURS`), copies « avant-restauration » et
  « db.corrompu » comprises. Avant : 14 quotidiennes + une par mois pendant un
  an, ce qui contredisait la politique de confidentialité, la page de
  suppression et l'application. Ne pas rallonger sans corriger ces 4 textes.
- Corbeille des clients : purgée à 30 jours au premier `home` de la journée.
- `confidentialite.php` (version en ligne, livrée en zip, jamais commitée) :
  complétée (anniversaire, photos du menu, messages, appareils/IP, Stripe,
  Google, notifications) ; la mention d'un envoi de SMS, qui n'existe pas dans
  le code, est retirée. Toute nouvelle donnée collectée doit y être ajoutée,
  ainsi que dans « Sécurité des données » de la Play Console.
- Fiche Play Store (textes, captures) : `fidelo-merchant-app/store/`.

## Jeton CSRF périmé après déconnexion (23 déc. 2026)

Trouvé sur le premier test réel Android : après « Se déconnecter », l'app
gardait en mémoire l'ancien jeton → TOUTES les actions suivantes échouaient
(« Recherche indisponible », « Erreur — vérifiez vos informations ») jusqu'au
redémarrage de l'app. Le web n'était pas touché (la page se recharge).
- Serveur : `logout`, `account_delete` et tout refus `csrf` (403) renvoient un
  jeton neuf dans `csrf` ; `auth_logout()` change d'identifiant de session.
- App (1.0.1) : tous les POST passent par `postForm()` (`src/api/client.ts`),
  qui rejoue UNE fois après un refus `csrf`. Ne plus appeler `fetch` en POST
  directement.

## App 1.0.2 — écran « Nos offres » (23 déc. 2026)

Produits créés et actifs sur la Play Console (France, prix TTC 29 / 250 /
525 €, forfaits de base `mensuel` / `annuel`). Écran `OffersScreen` :
- prix absents (produits tout neufs, Play Store muet) → « Prix indisponible »
  + « Réessayer » au lieu d'une attente sans fin (délai 12 s) ;
- reprise d'un achat payé mais jamais confirmé au serveur (`getAvailablePurchases`
  → `gplay_verify`), une fois par ouverture ; jamais pour un abonné Stripe,
  silencieux si l'achat appartient à un autre commerce.
Testé avec un Google Play simulé (11 cas), puis en réel (voir ci-dessous).

## Google Play Billing validé en réel (24 déc. 2026)

- Achat test « Mensuel » (carte test) → `gplay_verify` → commerce passé en
  Mensuel ; résiliation dans le Play Store → à l'échéance, notification RTDN
  (Pub/Sub, sujet `fidelo-play`, abonnement push `fidelo-play-serveur`) →
  commerce revenu seul en Découverte / Annulé. Toute la chaîne fonctionne.
  Le retour en Découverte dépend UNIQUEMENT de ces notifications.
- Testeurs de licence : liste « Fidelo testeur » (Play Console → Gérer le compte
  → Test de licence). N'y mettre aucun vrai client (achats gratuits).
- « À vie » affiché 437,50 € dans l'app : choix du propriétaire pour un mois
  environ, puis retour à 525 € (prix du site, inchangé).
  App Store (29 déc. 2026) : `fidelo_avie` créé à 439 €, même logique ; au retour
  à 525 €, changer aussi App Store Connect et `store/captures-iphone/achats-controle.png`.
  Produits Apple : France seule, « App Store » seul, sans achats multipostes
  (le serveur ne gère qu'un achat par commerce).
- Release de production 1.0.2 (versionCode 3) enregistrée, France visée.

## Console « 🎟️ Codes promo » + tâche planifiée (24 déc. 2026)

- `console.php` : bouton « 🎟️ Codes promo » (`openPromos`) — plafond
  d'utilisations (0 = illimité) et activation de chaque code. Les actions
  serveur `promos`/`promo_set` existaient déjà, sans aucun écran.
  PARRAIN et QUARTIER sont illimités par défaut : à plafonner par le propriétaire.
- Cron cPanel en place et vérifié (`cron.php`, 13 commerces, journal
  `cron-fidelo.log` hors de `public_html`). L'heure du journal est en UTC.

## 🔓 Correctif — déverrouillage après résiliation (24 déc. 2026, audit sécurité)

Trouvé pendant l'audit (déclencheur : « teste achat → résiliation → rachat, et
attaque le site »). **Bug réel** : à l'expiration d'un abonnement, les webhooks
posaient `status = 'annule'`, et `require_shop` renvoie un **403 'suspended'**
pour ce statut → le commerçant était **totalement verrouillé** (écran « Compte
suspendu »), ne pouvait plus voir ses clients, **exporter ses données**, ni **se
réabonner** — en contradiction avec « formule gratuite Découverte sous 20 clients »
et « export à tout moment ».
- **Correctif** (`stripe-webhook.php`, `playbilling.php`) : à l'expiration/
  remboursement/révocation, retour à `status = 'trial'` + `plan = 'decouverte'`
  + `billing = ''` (au lieu de `'annule'`). Le commerçant garde l'accès ; ≤ 20
  clients = plein accès gratuit (bandeau « formule gratuite »), > 20 clients =
  mise en lecture seule après le délai de grâce du quota (`shop_readonly`), mais
  connexion / consultation / export CSV / réabonnement **toujours possibles**.
- `status = 'annule'` n'est désormais produit **que** par une suspension
  **manuelle** du propriétaire dans la console (choix délibéré → verrou dur
  conservé). La suppression de compte reste `shop_delete_account` (effacement).
- Testé en isolation (Google Play expiry → `trial`/`decouverte`, require_shop ne
  bloque plus, ≤20 plein accès, >20 lecture seule, bons bandeaux).
- **⚠️ Action propriétaire** : les commerces déjà passés « Annulé » par une
  ancienne expiration (ex. Franprix) restent verrouillés → dans la console, les
  repasser en **« Essai »** (ou ils se réabonnent) pour les rouvrir.
- **⚠️ `.htaccess` live en retard** : `kit.php`/`compte.php`/`relance.php`/
  `pushlib.php` répondent 200 en direct (fonctions seules, corps vide → pas de
  fuite, risque faible) alors que le `.htaccess` local les bloque. À recoller en
  défense en profondeur (bloc `FilesMatch` lib/gwallet/stripe/kit/compte/relance/
  pushlib) — ne jamais écraser le `.htaccess` live.

## 🛡️ Pentest réel buy→cancel→rebuy (24 déc. 2026) — 2 bugs trouvés & corrigés

Rejoué le scénario du propriétaire (« achète → annule → rachète, puis attaque »)
sur une copie isolée (`php -S`, faux Stripe + faux Google, données vides), par
HTTP comme un vrai client. Validé de bout en bout : Google Play achat →
`gplay_verify` = Mensuel/gplay ; RTDN d'expiration → retour **Découverte/trial**
(accès conservé, espace non verrouillé — confirme le correctif résiliation du
même jour) ; rachat → Mensuel de nouveau. Chaîne OK.

Deux **vrais bugs** trouvés et corrigés (fonctions bas niveau, 1 ligne chacune) :
- **Point NFC sur une carte VIERGE non remise** (`badge.php nfc_credit`) : le
  « tap » statique (`carte.php?nfc=`) et les badges créditaient une carte encore
  en stock (`blank`) → point fantôme + évènement `point` bidon. Corrigé :
  `if (!empty($c['blank'])) return 'nocard';` avant tout crédit. Vérifié : la
  carte vierge reste 0 pt / 0 visite, le tap d'un VRAI client crédite toujours.
- **Commerce « Annulé » encore ouvert quand grace=0** (`lib.php shop_readonly`) :
  l'ordre des tests faisait que `if ($grace<=0) return false;` court-circuitait
  le cas `annule` → avec « Impayé jamais suspendu » (grace=0), un compte résilié
  à la main continuait d'accepter de nouvelles cartes / points NFC via
  rejoindre.php. Corrigé : `annule` → lecture seule TOUJOURS, avant le test grace.
  Vérifié : join sur commerce annulé refusé ; commerces actifs/impayés inchangés.

Revu sans rien trouver d'exploitable : IDOR (add_point/cid cloisonnés au commerce
en session), XSS stocké (inbox nom/texte client → `esc()`), webhook Stripe
(signature HMAC + anti-rejeu), CSRF (toutes actions marchand).

Laissé tel quel (risque faible / choix métier / changement de comportement →
décision propriétaire, non corrigé sans accord) : Stripe `subscription.deleted`
ne compare pas l'id d'abonnement (mitigé : l'UI empêche 2 abonnements récurrents) ;
parrainage/promo sans vérification e-mail, `PARRAIN`/`QUARTIER` illimités ;
NFC statique rejouable (choix assumé) ; pas de 2FA console / seuil de blocage
20 essais (guide : 5) / pas de « mot de passe oublié » self-service / pas
d'alerte sur activité suspecte.

## 🔐 2FA console, 5 essais, mot de passe oublié (24 déc. 2026, demandé par le propriétaire)

- **2FA console (TOTP)** : facultative, activée dans 🛡️ Sécurité → « Changer mon
  e-mail / mot de passe » → « Activer la double authentification » (QR + 8 codes
  de secours à usage unique). Exigée aussi après la clé `?k=`. Secret dans
  `settings.admin.totp` (conservé par `admin_set`). **Dépannage** : ligne
  `ADMIN_2FA_OFF = "1"` dans `config.ini`.
- **5 essais / 15 min** par (compte + adresse IP) pour les commerçants
  (`loginpair:`, l'appareil habituel est exempté ; plafond global 20 inchangé) et
  par IP pour la console.
- **`motdepasse.php`** : lien par e-mail (15 min, usage unique, empreinte seule
  stockée dans `shop.pwReset`, 3 e-mails/h), ferme sessions et appareils. Lien
  depuis l'écran de connexion web. L'app mobile n'a pas encore ce lien.
  ⚠️ Dépend de `mail()` du serveur : à vérifier en réel.
- Pages marketing : `header_remove('X-Powered-By')` en 1ʳᵉ ligne (accueil,
  tarifs, confidentialite, mentions-legales) — zip uniquement.


- **E-mail (24/12)** : la boîte `contact@fidelo.site` n'existait pas dans cPanel ; après sa
  création, l'e-mail « mot de passe oublié » est bien arrivé en boîte de réception (vérifié en
  live par le propriétaire). Ne pas supprimer cette boîte.

## Envoi direct depuis le Mac du propriétaire (25/12, testé)

Quand la session est reliée au dossier `fidelo-pc` (Remote Control) : identifiants FTP dans
`ftp.netrc` (jamais lus ni affichés, jamais dans git), FTPS vers l'hébergeur.
Règles : accord du propriétaire avant chaque envoi ; sauvegarde du fichier en ligne ;
envoi sous un nom provisoire `.php`, comparaison, puis renommage ; jamais `data/`,
`config.ini`, `g-*`. ⚠️ Le curl de macOS échoue à l'envoi (451) sans `--tls-max 1.2`.

## Audit des contenus du 25/12 (corrigé et en ligne)

- Plus aucun envoi de SMS annoncé sur l'accueil ; formule gratuite = « moins de 20
  clients » partout (le compte à rebours démarre au 20e).
- FAQ de l'accueil (`accueil3.js`) : le kit comptoir 19 € est mentionné ; au 20e
  client, 15 jours pour choisir une formule. Les scripts sont appelés avec `?v=2`.
- `.htaccess` : exception `<Files "robots.txt">` (le blocage des `.txt` le masquait).
- `og-fidelo.png` = image d'aperçu (balises og sur l'accueil et les tarifs).
- Sur le Mac : `envoyer.sh <fichier> <nom distant>` (envoi provisoire, comparaison,
  renommage). Sauvegarde d'avant correction : `sauvegardes/avant-audit/`.
- Le mode Auto peut refuser l'envoi de `.htaccess` : le propriétaire lance alors la
  commande lui-même dans Terminal.
- SSL de `www` réglé le 25/12 (plugin cPanel « Namecheap SSL », domaine `fidelo.site` sans
  `www` : le certificat couvre alors les deux).
- Restent ouverts : redirecteur de `contact@` avant de remplacer le
  Gmail affiché, CGV à valider.

## Instagram automatique (demandé le 25/12)

- Demande : 1 post par jour + 1 Reel tous les 3 jours, publiés automatiquement, **sans
  validation post par post**. Contenu en français. Compte : `@fidelo_card`.
- Voie réelle : application Meta « fidelo », **« API setup with Unified login »** (jeton
  d'utilisateur système, `graph.facebook.com`, `instagram_basic` +
  `instagram_content_publish` ; compte via `/me/assigned_instagram_accounts`).
- `instagram.php` (bibliothèque) : file `ig/file.json` + médias `ig/` (JPEG / MP4 publics),
  3 échecs → élément mis de côté, alerte e-mail quand il reste ≤ 5 images.
- Console → « 📸 Instagram » : jeton collé **là uniquement** (vérifié auprès de Meta, jamais
  renvoyé au navigateur), interrupteur, « Publier 1 image ». `cron.php` publie chaque jour.
- **En ligne depuis le 25/12** (`instagram.php`, `console.php`, `cron.php`, `ig/`) ; reste
  au propriétaire de coller le jeton. Contenus : `fidelo-video/instagram-posts.js`.
- « Bosti » (25/12) : le propriétaire veut écrire « poste » à Claude et que ça publie.
  `publier.php` (clé à droits réduits : état + publier le suivant, 6/jour ; seule
  l'empreinte dans `ig/agent.json`, clé gardée sur le Mac). Pas encore en ligne.
- Testé avec un faux serveur Meta (`IG_API` redéfinissable) ; **jamais encore avec le vrai**.
  Non vérifié : faut-il publier l'application Meta pour que les posts soient publics.
- ⚠️ Le propriétaire a collé un jeton dans le chat le 25/12 : il doit le révoquer et en
  générer un nouveau (sans `ads_management` / `ads_read`), saisi uniquement dans la console.

## Contrôle « risques de refus Google Play » (25/12)

- Vérifié : manifeste généré (CAMERA, INTERNET, biométrie, VIBRATE, + BILLING de la
  bibliothèque ; stockage bloqué), targetSdk 36, pages confidentialité / suppression /
  mentions en ligne, fiche et captures.
- Corrigé dans git (prochaine version de l'app, pas de nouvelle release pendant
  l'examen) : « Près de 2 mois offerts » → « Plus de 3 mois » (348 € contre 250 €),
  « Le plus choisi » (aucune donnée) → « Le plus avantageux », liens légaux sur
  « Nos offres ». Même texte corrigé dans `index.php` (à envoyer avec le prochain lot).
- Non vérifiable d'ici (Play Console) : compte d'examen (« Accès à l'application » ;
  commerce en statut « Actif »), « Sécurité des données ».

## Retouches design du site (25-26/12, en ligne)

- Fichiers envoyés : `accueil.php`, `tarifs.php`, `contact.php`, `accueil3.js`,
  `fidelo3-scene.js` (jamais en git). Sur le Mac : ancienne version dans
  `sauvegardes/avant-design/`, nouvelle dans `nouveau-design/`, script reproductible
  `refonte.py <source> <sortie> .php`. **Retour arrière** (accord du propriétaire) :
  `envoyer.sh sauvegardes/avant-design/<fichier> <fichier>` pour les 5 fichiers.
- Téléphone : texte sur fond sombre, carte 3D au-dessus du texte
  (`camera.setViewOffset`), scènes 5/7/8 qui ne passent plus sous l'en-tête (vérifié de
  360×640 à 1280×720). Texte net plus longtemps au défilement, flou presque supprimé.
- En-tête opaque hors du film, icônes SVG maison (`#i-…`) au lieu des emoji, textes
  ≥ 12 px, gris éclaircis. « Le plus choisi » → « Le plus avantageux », « Places
  limitées » et « Réserver ma place » retirés (rien ne les prouvait).
- Film 3D conservé (choix du propriétaire). Scripts appelés avec `?v=4`.

### Film 3D sur téléphone (26/12, en ligne)

- Avant, `accueil3.js` coupait le film sur les téléphones annonçant ≤ 4 cœurs ou ≤ 4 Go
  (Safari iPhone n'annonce pas le vrai nombre de cœurs). Ce test est retiré : le film se
  lance partout, sauf ≤ 2 Go annoncés, économie de données ou « Réduire les animations ».
- Finesse 1,5 → 1,1 → 0,8 si l'appareil peine, puis carte fixe (`onSlow`). Image noire
  détectée → carte fixe. Rendu en pause sous le film. `#stage` en `100lvh`.
- Écran vertical : sujet au-dessus du texte pendant une scène, plein cadre entre deux.
- Sur le Mac : `refonte2.py`, sortie `film-tel/`, version précédente dans
  `sauvegardes/avant-film-tel/` (accueil.php, accueil3.js, fidelo3-scene.js).
- Fluidité non mesurée sur un vrai téléphone.

### Démarrage fluide + nouvelle ouverture du film (26/12/2026, EN LIGNE)
Au chargement, `#stage` montre tout de suite la première image du film
(`film-portrait.webp` / `film-paysage.webp`), la 3D se prépare par petites
tranches puis apparaît en fondu ; l'ancienne carte en papier (`#fallback`) est
cachée sauf échec 3D. Scène 0 = plante en fleur, carte lumineuse, guirlandes.
Si la scène 0 change, refaire les deux images (Mac : `film-dep/affiche.mjs`).
Retour arrière : Mac `sauvegardes/avant-ouverture/`.

### Couleur de carte au choix + « Essayez votre carte » (26/12/2026, EN LIGNE)
- `CARTE_COULEURS` (lib.php, 8 couleurs) ; champ `couleur` du commerce ('' =
  automatique selon le type). `brand_colors()` et `gw_color()` le lisent : carte
  web, logo automatique et Google Wallet suivent. Choix à l'inscription
  (`?nom=…&couleur=…` préremplit) et dans Réglages (`settings_set couleur`,
  `brandAt` avance pour régénérer le logo). App mobile : pas encore d'écran.
- Accueil : section `#essai` + `essai.js` (marketing, hors git), aperçu local,
  rien n'est envoyé. Mêmes valeurs de couleurs que lib.php : changer les deux.

### 🎁 Premier mois offert, 20 clients au plus (26/12/2026, EN LIGNE)
Décision du propriétaire, pour TOUS les commerces : un mois gratuit, 20 clients au
maximum pendant ce mois ; au-delà ou après, il faut payer. Plus de « gratuit sans
limite de durée » ni de « 10 jours en illimité » : ne plus l'écrire nulle part.
- `lib.php` : `offre_fin()` = seule source de la date de fin. Nouveau commerce :
  `offre='mois'` + `trialEnds` à 30 jours. Commerce inscrit avant : son mois part de
  `OFFRE_DEPUIS` (27/12/2026), calculé à la lecture, `data/` jamais modifié.
- 20 clients : impossible d'en ajouter, les points continuent. Fin du mois sans
  formule → `shop_readonly` (consultation, export et paiement restent possibles).
- Cadeaux (parrainage, code promo « jours ») : `offrir_jours()` → `offertFin`, clients
  illimités, et le mois offert recule d'autant.
- Statut « Actif » (console) ou formule payée = jamais suspendu. **Le compte d'examen
  Google Play doit rester « Actif ».** Après une résiliation, le mois ne revient pas.
- E-mails (`quota_rappel`, champ `moisMail`) : 20e client, J-7, suspension.
- `quotaJours`, `quotaDepuis`, `quotaPris`, `quotaMail` ne servent plus.
- Marketing (hors git) : Mac `refonte5.py` puis `refonte6.py` ; retour arrière dans
  `sauvegardes/avant-mois-gratuit/` (PHP compris).
- App (`fidelo-merchant-app`) et fiche Play : textes changés dans git, visibles
  seulement à la prochaine version. Vidéos `fidelo-video` : textes changés, à refaire.

### Contrôle complet boutons / accessibilité / référencement (26/12/2026, EN LIGNE)
Méthode : guides du dépôt ECC, sur une copie isolée, 19 vérifications rejouées avant/après.
- **Scans hors ligne du web** : la file ne marchait jamais (`fetch` rejette sans réseau,
  `api()` ne l'attrapait pas) → le point était perdu. `api()` renvoie maintenant toujours
  un objet (`error:'net'`) et rejoue une fois après un refus `csrf`. File : même carte
  < 90 s ignorée, passages espacés tous crédités (`force`), scans gardés pendant une
  suspension. Même règle dans l'app (`storage/queue.ts`, prochaine version).
- **Retour de Stripe** : `?paid=1&plan=…` → `payReturn()` attend la confirmation et ouvre
  tout sans recharger (avant : le commerçant voyait encore « suspendu »).
- **Webhook Stripe** : `subscription.updated` n'agit que sur un commerce Mensuel/Annuel
  payé par Stripe. Avant, un message en retard rendait le statut « Actif » (jamais
  suspendu) après la fin de l'abonnement, ou mettait un « à vie » en impayé.
- Récompenses au même prix : `redeem` accepte `t` (libellé) ; `dedup` garde les anciennes
  cartes (alias) des deux fiches ; recherche client : la dernière frappe gagne ;
  « Appareils » se rafraîchit ; planche de cartes vierges ouverte par un vrai lien.
- Messages : `errTxt(r)` donne le vrai motif ; ne plus écrire « Erreur » seul.
- Accessibilité : gris éclaircis (`cash-theme.css?v=4`), fenêtres au clavier (Échap,
  focus, `inert`), étiquettes reliées aux champs par `sheet()`.
- Référencement : titres, descriptions, adresse canonique, données structurées. Pages
  marketing (hors git) : Mac `refonte7.py`, sortie `ecc/pret/`, version en ligne `ecc/live/`.
- À décider par le propriétaire : le parrainage offre 60 jours illimités aux deux dès
  l'inscription, sans paiement ni plafond ; `PARRAIN`/`QUARTIER` illimités.
- Mis en ligne le 26/12 (18 fichiers, vérifiés) ; retour arrière : Mac
  `sauvegardes/avant-ecc/`.

### ▶️ Application publiée sur Google Play (constaté le 26/12/2026)
- Fiche publique : https://play.google.com/store/apps/details?id=site.fidelo.merchant
  (bouton « Installer », PEGI 3). L'e-mail « IARC Live Rating Notice » = classement
  d'âge actif, rien à faire.
- La fiche affiche encore l'ancienne offre (« gratuite jusqu'à 20 clients ») : coller le
  paragraphe FORMULES de `fidelo-merchant-app/store/fiche-play-store.txt`.
- L'app publiée (1.0.2) garde les anciens textes d'offre → 1.0.3 ci-dessous.

### App 1.0.3 (versionCode 4) + badge Google Play sur le site — PRÊTS, 26/12/2026
- App : textes « mois offert / 20 clients », alerte d'accueil selon `shop.alert`
  (`trial_N`, `quota_N`, `quota_off`, `impaye`), date de fin dans « Nos offres »,
  couleur de la carte dans « Infos du commerce » (liste = `CARTE_COULEURS`),
  « Mot de passe oublié » ouvre `motdepasse.php`, file hors ligne corrigée,
  `redeem` envoie `t`, gris plus lisibles.
- ⚠️ Signature : Gradle signe la version release avec la clé debug. Avant
  `jarsigner`, TOUJOURS `zip -d` des `META-INF/*.RSA`, `*.SF` et `MANIFEST.MF`,
  puis vérifier qu'il ne reste que `FIDELO-U.*` (sinon double signature).
- Site : badge officiel `google-play.png` (accueil scène 9, tarifs, pied des 3
  pages), script `refonte8.py` sur le Mac. `index.php` : sur Android, le bouton
  d'installation ouvre la fiche Play.
- Reste : envoi du site (accord), dépôt de l'AAB dans la Play Console (propriétaire).

## 🍎 Apple : cartes Wallet + app iPhone (28-29/12/2026) — SERVEUR EN LIGNE, APP À CONSTRUIRE
Compte développeur actif. 14 fichiers PHP + Confidentialité envoyés sur fidelo.site
(retour arrière : `sauvegardes/avant-apple/` sur le Mac). Certificat Wallet `pass.site.fidelo.carte`
installé le 29/12 (expire le 28/01/2028, à renouveler avant), « Tester » : 4/4. Essai d'
une carte sur un vrai iPhone : ajout OK le 29/12.
**Dessin de la carte** : `aw_tons` (couleurs), `aw_entete` (logo + nom), `aw_strip` (photo du
métier fondue dans la couleur + tampons, dernier doré = cadeau). Images `media/wallet-*` :
photos Unsplash (usage commercial permis), icônes Lucide (ISC). Bandeau storeCard = 375×144 pt. Attend : connexion Apple du propriétaire. Jamais essayé sur un vrai iPhone ni avec les vrais serveurs Apple.
- **`applewallet.php`** : fabrique le `.pkpass` (zip, manifeste SHA1, signature PKCS7),
  service web Apple `/v1/…` (PATH_INFO), avis APNs. La clé privée est créée SUR le serveur
  par la console (bouton 🍎 Apple : demande → Apple → `pass.cer`), rangée dans
  `settings.aw`. iPhones inscrits : `data/aw/`. Le bouton client n'apparaît que sur iPhone
  et si `aw_live`. Toute mise à jour passe par `gw_sync_later` / `gw_class_refresh_later`,
  qui appellent aussi `aw_sync_later` : tout fichier qui change points ou message doit
  donc charger `gwallet.php` (oubli trouvé dans `push.php`, corrigé).
- **`appstore.php`** : vérifie les transactions signées (JWS, racine Apple G3) et reçoit
  les notifications serveur V2. Produits `fidelo_mensuel`, `fidelo_annuel`, `fidelo_avie`.
  `shop.billing='apple'`. Apple interdit au serveur de résilier : l'app et la suppression
  de compte le disent au commerçant.
- **App** : achats iPhone dans `OffersScreen`, « Restaurer mes achats », code promo retiré
  sur iPhone (seul le code parrain reste), aucun nom Google/Android à propos des achats
  ou du Wallet sur iPhone. Version affichée = `app.json`.
- **Dossier** `fidelo-merchant-app/store/` : `fiche-app-store.txt`, `captures-iphone/`,
  `guide-apple.html` (étapes pour le propriétaire, en arabe). Construction : EAS (pas de Xcode).
- **Essais** : 49/49 en copie isolée avec une fausse autorité Apple (certificats, cartes,
  points, messages, faux achats, remboursements, suppression) + achats joués à l'écran.
- **Badge Google Play** du site : en ligne le 29/12 (`sauvegardes/avant-google-play/`).
- **Fiche App Store** : `store.config.json`, envoyée par `eas metadata:push` (le script
  `~/Desktop/fidelo-iphone/construire-iphone.command` construit, envoie et remplit la fiche).
- **Construction EAS** : projet Expo « fidelo-merchant-app » (`extra.eas.projectId`), lancé
  depuis le Mac dans `~/Desktop/fidelo-iphone/app` (copie du dossier de l'app, `owner`
  ajouté seulement là) avec `EAS_NO_VCS=1 EAS_PROJECT_ROOT=<dossier>`. Profil `simulateur` =
  sans compte Apple ; profil `production` = App Store (connexion Apple faite par le propriétaire).

### Photo du commerce sur la carte (29/12/2026)
Facultative. `api.php` `photo_get` / `photo_set` (`img` data:URI ou `none`, `y` = cadrage
vertical 0-100) → `{photo, apercu}` ; `apercu` = le vrai bandeau rendu. Fonctions
`aw_photo`, `aw_photo_set` (6 Mo max, réencodée 1125×432, sans EXIF), `aw_apercu` dans
`applewallet.php`. Fichier `data/brand/<sid>-photo.jpg` (effacé avec le compte). Sert au
bandeau Apple Wallet et au hero Google (`brand.php`). Interfaces : Réglages web et
`CardPhotoScreen` dans l'app (Réglages → Photo de la carte).

### App Store Connect : état au 29/12/2026
- Contrat « applications payantes », banque et formulaires fiscaux : actifs. Les prix sont
  apparus dans l'app (TestFlight) moins d'une heure après, sans nouvelle version.
- Achat de test « Mensuel » accepté par Apple (prix affichés : 29 €, 250 €, 439,99 €).
- Brouillon de soumission : groupe + Mensuel + Annuel + À vie. La version 1.0.3 s'ajoute
  en dernier, puis « Envoyer pour vérification ». Mise en vente manuelle.
- Envoyée le 29/12, réponse d'Apple le 30/12 : règle 2.1 « Information Needed » (nouvelle app),
  aucun défaut signalé. À fournir : vidéo sur un vrai iPhone + 6 réponses. Textes prêts :
  `store/reponse-apple.txt` (réponse, et champ Notes à garder pour les versions suivantes).
- **1.0.3 ACCEPTÉE le 01/01/2027** (5 éléments), état « Prête pour la distribution ». Fiche :
  `https://apps.apple.com/fr/app/id6853555309` (France seule). Cinq minutes après l'avis d'Apple,
  elle répondait encore 404 : Apple annonce jusqu'à 24 h. Vérifier avec
  `https://itunes.apple.com/lookup?id=6853555309&country=fr` (`resultCount` 1 = en ligne).
  Ensuite : bouton App Store sur le site, et statut de commerçant (DSA) à contrôler.
- Ne jamais tester un achat avec le compte de démonstration donné à Apple : il doit rester
  en « Mois offert » pour que le contrôleur voie les boutons d'achat.
- `confidentialite.php` (en ligne, hors git) cite l'app iPhone et la photo du commerce.

### Affichette au format des présentoirs de comptoir (30/12/2026)
`affiche.php?s=<join>` : A5 paysage par défaut, imprimé en DEUX exemplaires sur une feuille
A4 à couper en deux (présentoir incliné A5 paysage choisi par le propriétaire). `f=a4` =
A4 paysage, `f=portrait` = ancienne affichette, `nfc=0` = sans la zone NFC. La carte NFC
« Inscription » se place derrière la feuille, au niveau du cadre en pointillés (lecture à
travers le présentoir pas encore essayée en vrai).

### Contrôle site / apps du 30-31/12/2026
- Fichiers PHP en ligne = git (33 comparés) ; tous les appels de l'app rejoués sur une copie isolée
  (63 vérifications, 0 écart). Non essayé : vrais téléphones, vrais paiements.
- Corrigé : avertissements PHP (`inbox` vide, `push.php?a=peek`), exception Apple et adresse d'aide
  sur `supprimer-compte.php`. Marketing (hors git, Mac `controle-3012/refonte9.py`) : Apple Wallet
  cité, plus de badge « signé » (faux avec NTAG213), `accueil3.js?v=7`.
- Écart connu : À vie = 525 € avec site web sur fidelo.site, moins cher et sans site web dans les
  apps. Prix à fixer par le propriétaire.
- ⚠️ Le site caché de City Phone et ses données ne doivent JAMAIS être supprimés (il s'en sert).

## 🧩 App Clip iPhone (demandé le 01/01/2027) — SERVEUR EN LIGNE, CODE ÉCRIT, PAS ENVOYÉ À APPLE
Puce NFC → petite carte en bas de l'écran, sans navigateur (vu chez un concurrent : idée seulement,
ne copier ni textes ni dessin). iPhone seulement ; Android garde la page web et Google Wallet.
- **Serveur** (en ligne le 02/01, retour arrière : Mac `fidelo-pc/avant-clip/`) : `clip.php`
  (POST `a=ouvrir|rejoindre|carte|cartes`, réponses JSON `etat` = carte / inscription / info).
  Mêmes règles que le web : `badge_visite()` dans `badge.php`, `client_inscrire()` et
  `client_parrain()` dans `lib.php`. Ne jamais recopier ces règles ailleurs.
  `/.well-known/apple-app-site-association` est écrit par `clip_association()` depuis
  `settings.aw.team` : le Team ID n'est jamais dans git.
- **Un seul code SwiftUI** : `fidelo-merchant-app/modules/fidelo-client/ios/partage/`
  (`FideloServeur`, `FideloWallet`, `FideloModele`, `FideloEcrans`), compilé deux fois :
  dans l'app (module Expo `FideloClient`, `ouvrirEspaceClient(url?)`) et dans le clip
  (`targets/clip/`, où `expo-target.config.js` le recopie à chaque prebuild, avec les polices
  et `Info.plist` : même numéro de version que l'app, exigé par Apple).
- L'app installée reçoit les puces à la place du clip : `RootNavigator` écoute `Linking`, et
  `LoginScreen` a « Vous êtes client d'un commerce ? Voir mes cartes » (règle 2.5.16 : mêmes fonctions).
- Le clip ne voit pas le cookie de Safari : il envoie les cartes trouvées dans Wallet
  (`passTypeIdentifier` commençant par `pass.site.fidelo`, iOS 17 et plus) et celles gardées sur
  le téléphone. Sous iOS 16, un ancien client retrouve sa carte par nom + téléphone.
- **Voir les écrans sans iPhone** : `modules/fidelo-client/apercu/apercu.sh` (Mac Catalyst, outils de
  ligne de commande). Le bouton Apple Wallet n'y apparaît pas. Piège trouvé ainsi : une image
  `scaledToFill` élargit tout l'écran ; la poser en `overlay` d'un cadre.
- Vérifié : 100/100 essais serveur, construction EAS complète (profil `simulateur`, 02/01) : clip de
  2,3 Mo, rangé dans `Fidelo.app/AppClips`. ⚠️ Dans cet essai sans signature, l'app portait le numéro 1
  et le clip le 2 : avant tout envoi, contrôler que `CFBundleVersion` est IDENTIQUE dans l'IPA
  `production` (Apple refuse sinon).
  **Jamais essayé** sur un vrai iPhone ni avec une vraie puce.
- **02/01** : 1.0.3 en ligne sur l'App Store ; badge App Store officiel (`app-store.svg`) sur accueil,
  tarifs et contact (retour arrière : Mac `fidelo-pc/avant-appstore/`).
- **Version 1.0.5** (versionCode 6) préparée pour les DEUX magasins depuis le même commit : 47 fichiers
  sur 47 identiques. Écarts voulus seulement : paiement (App Store / Google Play), textes liés, App Clip
  et bouton « Voir mes cartes » (iPhone). iPhone : Mac `~/Desktop/fidelo-iphone/construire-iphone.command`
  (dossier `app-1.0.5`), puis `remplir-fiche.command` (`eas metadata:push` remplit aussi la section App Clip).
  ⚠️ À vérifier dans App Store Connect : expérience avancée `badge.php` et adresse d'essai pour Apple.
- **Construction 1.0.5, 1er essai (02/01) refusé par Apple** : « relationship with an invalid value » sur
  l'identifiant `.Clip`. Cause retenue : le droit Wallet (`pass-type-identifiers`), que le portail Apple ne
  propose pas aux App Clips. Retiré de l'App Clip seulement. Un client déjà inscrit y retrouve sa carte avec
  le même nom + téléphone (`client_inscrire`, pas de doublon) ; l'app complète garde la lecture du Wallet.
- **2e essai (02/01)** : « parentBundleId is required » = défaut connu d'eas-cli (issue 2262), il ne sait pas
  activer Associated Domains sur un App Clip. Solution : case cochée à la main sur le portail Apple
  (identifiant `.Clip`) + `EXPO_NO_CAPABILITY_SYNC=1` dans `construire-iphone.command`. Conséquence : tout
  NOUVEAU droit Apple de l'app devra aussi être coché à la main sur le portail.
- **1.0.5 (build 7) construite et acceptée par TestFlight le 02/01/2027**, App Clip compris. Apple a bien
  lu l'association `fidelo.site` ↔ App Clip (CDN vérifié). Essai de l'App Clip : SANS l'application complète
  (elle prend toujours sa place) ; adresse d'essai à saisir dans App Store Connect → TestFlight → build →
  App Clip (3 au plus), puis lancement depuis l'app TestFlight. Pas encore essayé sur un vrai iPhone.
- **Reste** (construction faite) : construction `production` (connexion Apple du
  propriétaire : nouvel identifiant `site.fidelo.merchant.Clip`) → TestFlight → App Store Connect,
  section App Clip : image `store/app-clip-1800x1200.png`, titre 30 caractères, sous-titre 56, expérience avancée sur
  `https://fidelo.site/badge.php` (préfixe : les puces déjà écrites ne changent pas) → vérification.
- Limites Apple : 15 Mo décompressés, pas de publicité, pas de compte obligatoire.

## Visage et empreinte — réparés (2 janv. 2027)

Signalé par le propriétaire : ne marchait ni sur ordinateur, ni iPhone, ni Android.
- **App** : la proposition était affichée par `PinScreen`, démonté à l'instant où `doPin`
  passait à « authed » → jamais vue ; et `doLogout` effaçait le code mémorisé. Maintenant
  `AuthContext.preparerBio()` décide AVANT de changer d'écran, `BioScreen` s'affiche à la
  place de l'espace (code demandé si on ne vient pas de le taper), réglage dans « Mot de
  passe & code ». Code gardé avec l'id du commerce (`secure.ts`) ; une faute de frappe ne
  l'efface plus. « Plus tard » = plus redemandé.
- **Site** : Safari exige un appui juste avant → vrai bouton « Activer », défi demandé
  d'avance (`waPrepare`). Sans clé enregistrée : code directement, plus de faux scan.
  `wa_ropts` donne un identifiant PROPRE à l'appareil (le même partout remplaçait la clé de
  l'iPhone par celle du Mac dans le trousseau iCloud) ; `auth_login` garde la clé et remplace
  l'ancienne entrée d'appareil ; `wa_off` = désactiver (Réglages).
- **Essais** : site avec l'authentificateur virtuel de Chromium (CDP `WebAuthn`) ; app
  exportée pour le web avec de faux modules (`metro.config.js` → `resolveRequest`).
- **Puce + application installée** : ouvrait Safari, faute d'`applinks`. Ajouté dans
  `app.json` et `clip_association()` (badge.php, rejoindre.php, /j/*). Il faut une version
  construite après cette date pour que ça marche ; iOS relit l'association à l'installation.
- Photo de l'App Clip : `clip_shop()` envoie la photo sans texte (`brand.php?t=photo`) ou
  celle du métier ; le bandeau avec le nom était coupé par l'iPhone.
- Versions : 1.0.5 = iOS build 8 attendu, Android versionCode 7 (le 6 ne doit pas sortir).
- Confirmé par le propriétaire (2 janv. 2027) : visage et empreinte marchent partout. Reste : essai réel de
  l'App Clip (application retirée), puis envoi des deux versions en examen.

## App Clip vu sur un vrai iPhone (2 janv. 2027)

- **1.0.5 (8)**, lancé depuis TestFlight avec l'adresse d'une puce « Inscription » : l'écran
  d'inscription du commerce s'affiche sans Safari, photo du métier comprise. TestFlight met du
  temps à prendre une adresse ajoutée (« Extrait d'app » → titre saisi, environ 30 min).
- **Avant la sortie sur l'App Store, une puce ouvre toujours Safari** (TestFlight n'y change rien ;
  seule exception : Réglages → Développeur → Local Experiences, menu qui demande Xcode). Ce n'est
  pas un bug. La puce ne se reprogramme pas : même adresse après la publication.
- Deux puces par commerce : **Inscription** (lien fixe, comptoir) et **Point** (compteur). Un
  téléphone qui a déjà sa carte voit sa carte, pas le formulaire.
- Play Store : 1.0.5 (code 7) envoyée à l'examen en production le 02/01/2027. App Store : build 8 à
  envoyer, publication manuelle ; garder la puce d'essai active pendant la vérification.

## Nouveau client : tableau « Ajouter ma carte » / « Avis Google » (2 janv. 2027)

Demandé par le propriétaire : la puce ne doit plus ouvrir directement le formulaire.
- **Site** : `rejoindre.php` pose un petit tableau (`#ch`) sur la page. Pas de tableau si le commerce
  n'a pas de page d'avis (`googleReview`), pour un ami invité (`par`), après un envoi, avec
  `nouveau=1` ou `carte=1` (repli sans JavaScript).
- **App Clip et app iPhone** : `FideloChoix` (`FideloEcrans.swift`), `modele.formulaire` = choix fait.
  Une fois la carte créée, Apple Wallet est proposé tout seul (`proposerWallet`).
- **Avis sans carte** : `clip.php a=avis s=<joinToken>` → évènement `avis` sans client (5 par jour et
  par réseau), compté dans le bilan mensuel. Jamais de cadeau contre un avis (règles Google).
- iPhone : demande une construction après la 8 ; ne PAS envoyer la 8 à la vérification.
- **02/01/2027 : 1.0.5 (build 9) envoyée à la vérification Apple** (dit par le propriétaire), publication
  manuelle conseillée. Tableau vu sur son iPhone par TestFlight (ouverture directe normale : TestFlight simule
  la lecture avec l'adresse saisie). Garder le commerce et la puce d'essai actifs jusqu'à la réponse. Après
  acceptation : publier, puis essayer la vraie puce (carte du système au lieu de Safari).
- Premier vrai commerce en préparation : kit = puce Inscription + puce Point + affichette + fiche.

## Métier « Boucherie » (2 janv. 2027, demandé par le premier commerce)

`SHOP_TYPES` (lib.php) est la seule liste ; inscription et console la relisent. Ajouter un métier =
`SHOP_TYPES`, `brand_colors`, `gw_color`, émoji dans inscription.php et console.php (2 endroits),
`AW_METIERS` **à la fin**, `media/wallet-<nom>.jpg` (1125×432, Unsplash) et une colonne à la fin de
`wallet-tampons.png` (colonne 5 = cadeau, d'où le `if ($c >= 5) $c++`). Envoyer les images AVANT le PHP.
Dans l'app, « Boucherie » apparaît à l'inscription à la prochaine version.
