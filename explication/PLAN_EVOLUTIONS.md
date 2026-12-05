# Plan d'évolution Mediconnect : CMU/CNAM, Ordre des médecins, application bureau, application mobile

Ce document présente, pour chacune des quatre évolutions envisagées, les possibilités, les technologies utilisables et les conséquences sur le projet actuel.

> **Limites de ce document**
>
> - « CPU » a été compris comme **CMU** (Couverture Maladie Universelle), le régime géré par la **CNAM** (Caisse Nationale d'Assurance Maladie de Côte d'Ivoire). À corriger si un autre organisme était visé.
> - Les sites de la CNAM et de l'Ordre des médecins n'ont pas pu être consultés pendant la rédaction. L'existence, le contenu et les conditions d'accès de leurs API **ne sont donc pas vérifiés**. Tout ce qui les concerne est à confirmer directement auprès d'eux.
> - Les points juridiques (protection des données, hébergement) sont des pistes à faire valider par un juriste, pas un avis juridique.

---

## 1. Point de départ : ce que le projet permet aujourd'hui

Constats tirés du code, qui conditionnent les quatre sujets.

| Sujet | État actuel | Pourquoi c'est important |
|-------|-------------|--------------------------|
| Frontend | SPA React 19 + Vite, React Router | Réutilisable tel quel dans une application bureau ou mobile « enveloppée » |
| Backend | API REST Laravel 11, rôles Spatie | Une seule API peut servir le web, le bureau et le mobile |
| Authentification | Session par cookie (garde `web`, Sanctum en mode « stateful »). Le modèle `User` n'a pas `HasApiTokens` | Les cookies fonctionnent mal hors navigateur : c'est le principal chantier pour le bureau et le mobile |
| CORS | Liste fixe d'origines dans `config/cors.php` | Une application installée a une autre origine (`capacitor://localhost`, `tauri://localhost`, etc.) |
| Bibliothèques chargées par CDN | Tailwind, jQuery, DataTables et Bootstrap Icons sont chargés depuis Internet dans `frontend/index.html` | Une application installée ne doit pas dépendre d'un CDN (hors ligne, sécurité, validation des stores) |
| Tableaux | jQuery DataTables (`window.$`) sur les pages d'administration | Peu adapté aux petits écrans tactiles |
| PDF | Générés dans le navigateur (pdf-lib), éditeur de modèles avec Konva | Fonctionne dans une application « enveloppée », pas dans une application native réécrite |
| Tâches longues | `QUEUE_CONNECTION=sync` : tout est fait pendant la requête | Un appel à une API externe lente bloquerait l'utilisateur |
| Emails | API Brevo via `MailService`, avec mode simulation | Bon modèle à reproduire pour les API externes (mode simulé en local) |
| Profil médecin | Pas de champ « numéro d'inscription à l'Ordre ». Validation manuelle par un administrateur avec justificatif (`justificatif_validite`, `isVerified`) | À compléter pour le lien avec l'Ordre |
| Patient | Pas de champ d'assurance ni de numéro CMU | À créer pour le lien CMU/CNAM |
| Localisation | Fuseau `Europe/Paris` utilisé à plusieurs endroits, heures des emails en UTC, hébergement actuel sur un domaine français | La Côte d'Ivoire est en UTC+0 (`Africa/Abidjan`), monnaie XOF, téléphones en +225 |

---

## 2. Lien avec la CMU / CNAM

### 2.1 Ce qu'il faut savoir

- La CNAM gère la CMU : immatriculation des assurés, cotisations, conventionnement des établissements et des professionnels, remboursement des soins.
- Le principe général est une prise en charge partielle par la CMU, le reste (ticket modérateur) étant payé par le patient. Les taux, le panier de soins et la liste des médicaments remboursables sont à récupérer auprès de la CNAM.
- **Aucune API publique documentée n'est connue à ce jour.** L'accès passe très probablement par une convention ou un partenariat avec la CNAM. C'est la première chose à vérifier, car tout le reste en dépend.

### 2.2 Fonctionnalités possibles

1. Enregistrer le numéro CMU du patient dans son dossier.
2. Vérifier les droits d'un assuré (numéro valide, droits ouverts) à la prise de rendez-vous ou au début de la consultation.
3. Calculer sur la facture la part CMU et la part patient.
4. Produire la feuille de soins ou le bon de prise en charge (PDF, ou envoi électronique si la CNAM le permet).
5. Indiquer sur les pages publiques qu'un médecin ou un établissement est conventionné CMU.
6. Signaler dans l'ordonnance les médicaments remboursables.
7. Suivre les remboursements dus à l'établissement (statistiques directeur et gestionnaire).

### 2.3 Trois scénarios selon ce que la CNAM propose

| Scénario | Principe | Avantages | Inconvénients |
|----------|----------|-----------|---------------|
| A. API officielle | Appels en temps réel depuis Laravel | Vérification immédiate, moins d'erreurs de saisie | Dépend d'un accord, d'une homologation, et de la disponibilité de leur service |
| B. Échange de fichiers | Envoi et réception de lots (CSV, XML) par dépôt sécurisé, de façon planifiée | Courant avec les organismes publics, robuste | Pas de temps réel, traitement des rejets à prévoir |
| C. Sans connexion | Saisie manuelle du numéro, calcul local, documents imprimables | Réalisable tout de suite, sans dépendance | Aucune vérification des droits, tarifs à maintenir à la main |

Le scénario C peut être fait en premier : il prépare le modèle de données, et les scénarios A ou B viennent ensuite s'y brancher.

### 2.4 Technologies

- **Client HTTP Laravel** (`Http::`, Guzzle est déjà installé) dans un service dédié, par exemple `App\Services\CnamService`.
- **Interface + pilote simulé** : même principe que la simulation des emails, pour développer et tester sans appeler la CNAM.
- **File d'attente** (`database` ou Redis) avec reprises automatiques, à la place de `sync`.
- **Cache** des réponses de vérification de droits, avec une durée courte.
- **Planificateur Laravel** pour les lots du scénario B.
- **Chiffrement des champs sensibles** (cast `encrypted` d'Eloquent) pour le numéro CMU.
- **Journal dédié** (canal de log), comme pour `rattachements` et `impersonation`.
- Authentification imposée par la CNAM : probablement clé d'API, OAuth2 ou certificat client. À confirmer.

### 2.5 Conséquences sur le projet

- **Base de données** : numéro CMU du patient, statut de conventionnement des établissements et des médecins, référentiel des actes et tarifs, historique des vérifications et des demandes de prise en charge.
- **Factures** : nouvelles lignes (part CMU, part patient). Un nouveau type de variable PDF doit être ajouté aux quatre endroits déjà synchronisés (`PdfTemplateValidator.php`, `layout.js`, `generatePdf.js`, `PdfTemplateEditor.jsx`). Les modèles PDF déjà enregistrés ne seront pas mis à jour automatiquement.
- **Parcours de consultation** : nouvelle étape ou décision au moment de la facture (avec ou sans CMU), comme les décisions ordonnance et facture existantes.
- **Disponibilité** : si le service CNAM est en panne, la consultation doit pouvoir continuer (mode dégradé, vérification différée).
- **Tests** : toujours simuler le service externe, comme c'est exigé pour `MailService`.
- **Juridique** : le numéro d'assuré et les données de soins sont des données sensibles. La loi ivoirienne n° 2013-450 sur les données personnelles et l'autorité ARTCI sont à prendre en compte (déclaration ou autorisation, hébergement et transfert hors du pays). À faire valider.
- **Rôles** : décider qui peut voir le numéro CMU. Les listes de consultations des directeurs, gestionnaires et secrétaires sont aujourd'hui volontairement sans contenu médical.

---

## 3. Lien avec l'Ordre des médecins de Côte d'Ivoire

### 3.1 Ce qu'il faut savoir

- L'Ordre National des Médecins tient le tableau des médecins autorisés à exercer.
- **Aucune API publique n'est connue à ce jour.** À confirmer auprès de l'Ordre.

### 3.2 Fonctionnalités possibles

1. Champ « numéro d'inscription à l'Ordre » à l'inscription du médecin.
2. Vérification automatique ou assistée du numéro avant validation du compte.
3. Mention « inscription vérifiée » sur la fiche publique du médecin.
4. Contrôle périodique : un médecin suspendu ou radié est masqué (`users.hide`) et signalé au superadmin.
5. Numéro d'Ordre imprimé sur les ordonnances et les factures.

### 3.3 Scénarios

| Scénario | Principe | Avantages | Inconvénients |
|----------|----------|-----------|---------------|
| A. API ou partenariat | Vérification en temps réel du numéro | Fiable et automatique | Dépend d'un accord avec l'Ordre |
| B. Import périodique du tableau | L'Ordre fournit un fichier (Excel, CSV), importé par le superadmin | Réutilise le mécanisme d'import des établissements (`HopitalImportService`) | Données à jour seulement à chaque import |
| C. Vérification manuelle renforcée | Numéro obligatoire + justificatif, contrôle par l'administrateur | Possible immédiatement, prolonge la validation existante | Charge de travail humaine, pas de détection des radiations |
| D. Lecture automatique du site de l'Ordre | Extraction des données d'un annuaire en ligne | Aucun accord nécessaire en apparence | **Déconseillé** : fragile, et juridiquement risqué sans autorisation |

Le scénario C est le socle. B ou A s'y ajoutent selon ce que l'Ordre accepte.

### 3.4 Technologies

- Mêmes briques que pour la CNAM : service dédié avec interface et pilote simulé, file d'attente, journal.
- Import : exceljs côté navigateur et validation côté Laravel, déjà en place pour les établissements.
- Commande planifiée pour le contrôle périodique.

### 3.5 Conséquences sur le projet

- **Base de données** : colonnes sur `medecin_profiles` (numéro d'Ordre, statut de vérification, date du dernier contrôle, source).
- **Inscription et validation** : `AuthController` (inscription), `AdminUserController::verifyUser` (validation) et la règle « médecin inscrit = masqué » sont concernés. Il faut décider si une vérification réussie lève automatiquement le masquage.
- **Médecins déjà inscrits** : ils n'ont pas de numéro. Prévoir une campagne de régularisation et une période de tolérance.
- **Médecins hors Côte d'Ivoire** : si la plateforme reste ouverte à d'autres pays, le numéro et sa vérification doivent dépendre du pays.
- **PDF** : nouvelle variable « numéro d'Ordre », avec la même synchronisation en quatre fichiers.
- **Homonymes** : la correspondance doit se faire sur le numéro, jamais sur le nom seul.

---

## 4. Application bureau (Windows, macOS, Linux)

### 4.1 Options

| Option | Principe | Réutilisation du code actuel | Points forts | Points faibles |
|--------|----------|------------------------------|--------------|----------------|
| PWA (application web installable) | Le site devient installable depuis le navigateur | Totale | Très peu de travail, mises à jour instantanées, aucun store | Accès limité au matériel, installation moins « classique » |
| Tauri | Le frontend React dans une fenêtre native légère (Rust) | Presque totale | Installateur léger, faible consommation mémoire | Rendu variable selon le moteur web de chaque système, quelques notions de Rust |
| Electron | Le frontend React avec un navigateur Chromium embarqué | Presque totale | Rendu identique partout, écosystème très mûr | Installateur lourd, consommation mémoire élevée |
| Fenêtre vers le site en ligne | Tauri ou Electron qui affiche simplement l'URL du site | Totale | Aucun problème de cookies ni de CORS, toujours à jour | Rien sans Internet, apport limité par rapport à une PWA |
| Natif ou Flutter | Réécriture complète de l'interface | Aucune (seule l'API est réutilisée) | Performances et intégration maximales | Coût très élevé, deux interfaces à maintenir |

### 4.2 Ce qu'une application bureau apporte vraiment

À vérifier avant d'investir, car une PWA couvre déjà l'icône sur le bureau et la fenêtre dédiée :

- Impression directe (ordonnances, factures) sans boîte de dialogue.
- Accès à du matériel : lecteur de carte, lecteur d'empreinte, scanner. Utile seulement si la CMU ou l'établissement l'exige (à confirmer).
- Fonctionnement partiel hors ligne.
- Démarrage automatique, notifications système.

### 4.3 Conséquences sur le projet

- **CDN** : Tailwind, jQuery, DataTables et Bootstrap Icons doivent être installés par npm et intégrés au build. Le script `cdn.tailwindcss.com` n'est de toute façon pas prévu pour la production.
- **Authentification** : avec Tauri ou Electron en mode embarqué, l'origine n'est plus celle du site. Les cookies de session ne sont plus envoyés normalement. Deux solutions : passer aux jetons Sanctum (voir section 6) ou utiliser l'option « fenêtre vers le site en ligne ».
- **CORS** : ajouter les origines des applications dans `config/cors.php`.
- **Navigation** : les redirections par `window.location.href` et le routeur doivent être vérifiés hors d'un serveur web.
- **Téléchargements** : les exports (CSV, Excel, PDF, PNG) passent par un lien de téléchargement du navigateur. Avec Tauri, il faut utiliser l'API fichiers de l'application.
- **Signature des installateurs** : sans signature, Windows et macOS affichent un avertissement de sécurité. Windows demande un certificat de signature payant, macOS un compte Apple Developer (99 USD par an) et une notarisation.
- **Compilation macOS** : nécessite un Mac ou un service d'intégration continue avec machines macOS.
- **Mises à jour** : mécanisme de mise à jour automatique à prévoir, et gestion d'anciennes versions encore installées (voir versionnement de l'API, section 8).
- **Hors ligne** : stocker des données médicales sur le poste impose un chiffrement local et une politique en cas de vol ou de poste partagé. À éviter au départ.

### 4.4 Recommandation

1. PWA d'abord : coût faible, bénéfice immédiat, et elle sert aussi au mobile.
2. Tauri ensuite, seulement si un besoin matériel ou d'impression le justifie.
3. Electron si le rendu identique sur tous les systèmes prime sur le poids.

---

## 5. Application mobile (Android et iOS)

### 5.1 Options

| Option | Principe | Réutilisation du code actuel | Points forts | Points faibles |
|--------|----------|------------------------------|--------------|----------------|
| PWA | Site installable sur l'écran d'accueil | Totale | Aucun store, mises à jour immédiates | Absente des stores, notifications et accès matériel plus limités sur iOS |
| Capacitor | Le frontend React embarqué dans une application native, avec des modules natifs (notifications, caméra, biométrie) | Très forte | Une seule base de code pour web, Android et iOS | Sensation moins native, interface à adapter au tactile |
| React Native (Expo) | Interface réécrite avec des composants natifs, en JavaScript | Partielle : logique et appels API, pas l'interface | Expérience native, même langage que l'existant | Tous les écrans sont à refaire, pas de Konva ni de DataTables |
| Flutter | Réécriture complète en Dart | Aucune (seule l'API) | Très bonnes performances, rendu soigné | Nouveau langage, deuxième base de code |
| Natif (Kotlin + Swift) | Deux applications distinctes | Aucune (seule l'API) | Intégration maximale | Deux équipes ou deux compétences, coût le plus élevé |

### 5.2 Périmètre conseillé

Tous les rôles n'ont pas le même intérêt sur téléphone.

- **Patient** (prioritaire) : recherche de médecin, prise de rendez-vous, « Mes rendez-vous », documents, notifications.
- **Médecin** : planning du jour, validation des rendez-vous, consultation des dossiers.
- **Secrétaire, gestionnaire, directeur** : planning et statistiques en lecture.
- **À laisser sur ordinateur** : éditeur de modèles PDF, imports, administration superadmin.

### 5.3 Conséquences sur le projet

- **Authentification par jeton** : indispensable pour une application native, fortement conseillée avec Capacitor (voir section 6).
- **Notifications push** : Firebase Cloud Messaging (Android) et APNs (iOS). Il faut une table des appareils, un service d'envoi côté Laravel et une file d'attente. Elles complètent les emails de `RendezVousNotificationService`.
- **Interface** : les pages à base de DataTables et les modales larges doivent être revues pour le tactile. Le calendrier FullCalendar demande une vue adaptée (liste ou jour).
- **PDF** : la génération par pdf-lib fonctionne avec Capacitor. Avec React Native ou Flutter, il faut soit générer les PDF côté serveur, soit n'afficher que les documents déjà archivés.
- **Stores** :
  - Google Play : frais d'inscription uniques de 25 USD, déclaration spécifique pour les applications de santé.
  - App Store : 99 USD par an, compilation sur Mac obligatoire, suppression du compte possible depuis l'application, fiche de confidentialité détaillée.
  - Les applications médicales sont examinées plus strictement. Une application qui n'est qu'un site web enveloppé sans apport natif peut être refusée par Apple.
- **Versions multiples** : les utilisateurs ne mettent pas tous à jour. L'API doit rester compatible avec les anciennes versions (voir section 8).
- **Réseau** : la connexion mobile peut être instable. Prévoir des réponses légères, un cache local des données non sensibles, des messages clairs hors connexion.
- **Sécurité** : stockage du jeton dans le coffre sécurisé du téléphone, verrouillage biométrique, aucune donnée médicale en clair sur l'appareil.
- **Contexte local** : notifications par SMS ou WhatsApp souvent plus efficaces que l'email, paiement par mobile money si la facturation en ligne est envisagée (hors périmètre de ce document).

### 5.4 Recommandation

1. PWA : rend le site installable et oblige à corriger l'affichage mobile, travail utile dans tous les cas.
2. Capacitor : publication sur les stores avec notifications push, en réutilisant le frontend.
3. React Native ou Flutter : seulement si l'expérience obtenue avec Capacitor est jugée insuffisante, et d'abord pour le rôle patient.

---

## 6. Prérequis communs

Ces chantiers servent plusieurs évolutions à la fois. Les faire en premier évite de les refaire.

| Chantier | Sert à | Détail |
|----------|--------|--------|
| Authentification par jeton | Bureau, mobile | Ajouter `HasApiTokens` au modèle `User` et un mode de connexion qui renvoie un jeton, en gardant la session pour le web. Attention : les tests utilisent aujourd'hui un utilitaire de session (`SessionAuth`), et l'impersonation repose sur la session |
| Versionnement de l'API | Bureau, mobile | Préfixe du type `/api/v1`, pour faire évoluer l'API sans casser les applications déjà installées. Solution détaillée en section 8 |
| File d'attente réelle | CNAM, Ordre, push | Remplacer `sync` par `database` ou Redis, avec un processus de traitement sur le serveur |
| Suppression des CDN | Bureau, mobile, PWA | Tout intégrer au build Vite |
| Affichage mobile | Mobile, PWA | Revoir les pages prioritaires sur petit écran |
| Services externes simulables | CNAM, Ordre | Interface + pilote simulé + journal dédié |
| Localisation Côte d'Ivoire | Tous | Fuseau horaire par configuration plutôt que `Europe/Paris` en dur, format des téléphones, monnaie |
| Conformité et hébergement | Tous | Démarches ARTCI, lieu d'hébergement des données de santé, politique de confidentialité, consentement du patient |

```mermaid
flowchart LR
    Web[Site web React] --> API
    PWA[PWA installable] --> API
    Bureau[Application bureau Tauri ou Electron] --> API
    Mobile[Application mobile Capacitor] --> API
    API[API Laravel versionnée] --> BDD[(MySQL)]
    API --> File[File d'attente]
    File --> CNAM[Service CNAM / CMU]
    File --> Ordre[Service Ordre des médecins]
    File --> Push[Notifications push]
    File --> Mail[Emails Brevo]
```

---

## 7. Une seule base de code pour le web, le bureau et le mobile

### 7.1 Principe

Tauri et Capacitor ne copient pas le code React. Ils prennent le résultat de `vite build` (le dossier `dist/`) et l'emballent dans une coquille native. Il n'y a donc pas trois dossiers de code presque identiques, mais un seul code et trois emballages.

```
frontend/
  src/                  code React unique (web, bureau, mobile)
  src/platform/         les quelques différences entre plateformes
  dist/                 résultat de vite build, repris par les trois cibles
  src-tauri/            coquille bureau : configuration, icônes, un peu de Rust
  android/              projet natif généré par Capacitor
  ios/                  projet natif généré par Capacitor
  capacitor.config.ts
```

Les dossiers `src-tauri/`, `android/` et `ios/` ne contiennent aucun écran, seulement de la configuration et du code de démarrage. Une correction dans `src/` profite aux trois cibles.

| Cible | Commandes |
|-------|-----------|
| Web | `npm run build`, puis déploiement comme aujourd'hui |
| Mobile | `npm run build`, puis `npx cap sync` et compilation Android/iOS |
| Bureau | `npm run tauri build` |

### 7.2 Différences de comportement

L'interface et la logique restent identiques. Les différences sont techniques.

| Point | Navigateur | Tauri / Capacitor |
|-------|------------|-------------------|
| Connexion | Cookie de session, comme aujourd'hui | Jeton, car les cookies passent mal hors navigateur |
| Mises à jour | Immédiates à chaque déploiement | Le code est embarqué : il faut publier une nouvelle version |
| Téléchargements (CSV, PDF, Excel) | Lien de téléchargement du navigateur | API fichiers ou partage de l'application |
| Liens des emails (vérification, mot de passe) | Ouvrent le site | Ouvrent le navigateur, sauf si des liens profonds sont configurés |
| Navigation | Barre d'adresse, rechargement | Ni l'un ni l'autre ; bouton retour à gérer sur Android |
| Notifications push | Limitées | Possibles avec Capacitor |
| Moteur d'affichage | Celui du navigateur de l'utilisateur | Celui du système (Chromium sur Windows et Android, WebKit sur macOS et iOS) : petits écarts CSS possibles |

### 7.3 Isoler les différences dans le code

Les différences sont regroupées dans un seul module. Le reste de l'application ne sait pas sur quelle plateforme il tourne.

```js
// src/platform/index.js
import { Capacitor } from "@capacitor/core";
import { isTauri } from "@tauri-apps/api/core";

export const estMobile = Capacitor.isNativePlatform();
export const estBureau = isTauri();
export const estWeb = !estMobile && !estBureau;
```

Ce module expose ensuite des fonctions communes, par exemple `enregistrerFichier()` qui choisit entre le lien navigateur et l'API fichiers. Les endroits concernés dans ce projet sont peu nombreux :

- `frontend/src/api/axios.js` pour l'authentification ;
- les utilitaires d'export (`utils/csvExport.js`, `utils/exportTableau.js`, `utils/exportImage.js`) ;
- les redirections par `window.location.href`.

Règle à tenir : la détection de la plateforme se fait uniquement dans `src/platform/`. Les pages et les menus ne testent pas la plateforme eux-mêmes, ils lisent ce que ce module expose.

### 7.4 Faire coexister le site, la PWA, Tauri et Capacitor

Les quatre supports peuvent exister en même temps à partir du même code, avec des comportements différents selon le support.

En pratique, cela fait trois emballages : la PWA n'est pas une cible à part, c'est le site web auquel on ajoute un manifeste et un service worker. Le même déploiement sert donc le site et la PWA.

Les comportements différents se règlent à trois niveaux.

| Niveau | Ce qui varie | Comment |
|--------|--------------|---------|
| Technique | Connexion (cookie ou jeton), téléchargements, notifications | Fonctions communes de `src/platform/` (section 7.3) |
| Fonctionnel | Écrans ou boutons affichés ou masqués selon le support | Liste de fonctions disponibles exposée par `src/platform/`, lue par les routes et les menus |
| Affichage | Disposition selon la taille d'écran | CSS adaptatif, indépendant de la plateforme |

Exemple pour le niveau fonctionnel :

```js
// src/platform/fonctions.js
import { estMobile, estBureau } from "./index";

export const fonctions = {
  editeurModelesPdf: !estMobile,
  notificationsPush: estMobile,
  impressionDirecte: estBureau,
};
```

Un menu affiche alors l'éditeur de modèles PDF si `fonctions.editeurModelesPdf` est vrai, sans savoir pourquoi.

Séparer l'affichage de la plateforme est important : un téléphone qui ouvre le site dans son navigateur doit avoir la même mise en page que l'application Capacitor. La taille d'écran décide de la disposition, la plateforme décide des fonctions disponibles.

Points à prévoir :

- **Service worker** : il sert à la PWA, mais doit être désactivé dans les versions Tauri et Capacitor, où il est inutile et peut servir du contenu périmé. Une variable de build, par exemple `VITE_CIBLE=web|tauri|capacitor`, permet de le régler.
- **Tests** : chaque modification doit être vérifiée sur chaque support. C'est le vrai coût d'avoir plusieurs supports, plus que le développement lui-même.
- **Prérequis** : la connexion par jeton et la suppression des CDN (section 6) doivent être faites avant, sinon Tauri et Capacitor ne fonctionneront pas correctement.
- **Progressivité** : ajouter les supports un par un, dans l'ordre de la section 9 (PWA, puis Capacitor, puis Tauri si un besoin le justifie).

---

## 8. Versionnement de l'API : solution proposée

### 8.1 Le problème

- Le site web et l'API sont déployés ensemble : ils sont toujours accordés.
- Une application installée embarque son code. Un utilisateur peut garder la version 1.0 pendant des mois, et elle continue d'appeler l'API du jour.
- Si l'API renomme ou supprime un champ, cette ancienne application casse, sans que l'utilisateur comprenne pourquoi.

### 8.2 Principe : le moins de versions possible

Copier tous les contrôleurs dans des dossiers `V1`, `V2`, `V3` serait très coûteux ici (plus de soixante contrôleurs). La solution proposée repose sur quatre règles, dans cet ordre.

1. **Évoluer par ajout.** Une nouvelle route, un nouveau champ ou un nouveau paramètre facultatif ne cassent rien et ne demandent pas de nouvelle version.
2. **Applications tolérantes.** Elles ignorent les champs inconnus et affichent un libellé par défaut pour une valeur inconnue (par exemple un nouveau statut de consultation).
3. **Nouvelle version seulement en cas de rupture, et seulement pour les routes concernées.**
4. **Version minimale imposée.** Le serveur peut obliger une application trop ancienne à se mettre à jour.

### 8.3 Ce qui demande une nouvelle version

| Changement | Nouvelle version ? |
|------------|--------------------|
| Ajouter une route | Non |
| Ajouter un champ dans une réponse | Non |
| Ajouter un paramètre facultatif | Non |
| Ajouter une valeur à une liste (statut, type) | Non, si les applications respectent la règle 2 |
| Renommer ou supprimer un champ | Oui |
| Changer le type ou le sens d'un champ | Oui |
| Rendre obligatoire un paramètre | Oui |
| Supprimer ou déplacer une route | Oui |
| Changer un code HTTP ou un `code` d'erreur utilisé par l'application | Oui |

Exemple avec la CMU : plutôt que de transformer le montant de la facture en un objet `{total, part_cmu, part_patient}` (rupture), on garde le champ actuel et on ajoute `part_cmu` et `part_patient` à côté. Aucune nouvelle version n'est nécessaire.

### 8.4 Mise en place en quatre étapes

**Étape 1 : poser le préfixe `v1` avant la première publication d'une application.**

Dans `app/Providers/RouteServiceProvider.php`, le même fichier de routes est exposé sous deux adresses :

```php
Route::middleware('api')
    ->prefix('api')
    ->group(base_path('routes/api.php'));

Route::middleware('api')
    ->prefix('api/v1')
    ->name('v1.')
    ->group(base_path('routes/api.php'));
```

- Les applications installées utilisent `/api/v1` dès leur première version.
- Le site passe à `/api/v1` en changeant seulement `VITE_API_URL`, puisque tous les appels passent par `frontend/src/api/axios.js`.
- `/api` sans version reste en place le temps de la transition, puis est retiré.
- Le `name('v1.')` est nécessaire : les routes de `routes/api.php` sont nommées, et deux routes portant le même nom empêchent `php artisan route:cache`.
- `config/cors.php` couvre déjà `api/*`, donc aussi `api/v1/*`.

**Étape 2 : en cas de rupture, créer une `v2` qui ne contient que les routes modifiées.**

```php
Route::middleware('api')
    ->prefix('api/v2')
    ->name('v2.')
    ->group(function () {
        require base_path('routes/api.php');     // tout ce qui n'a pas changé
        require base_path('routes/api_v2.php');  // seulement les routes modifiées
    });
```

- Une route déclarée dans `api_v2.php` avec la même méthode et la même adresse remplace celle de `api.php`. Ce comportement de Laravel est à vérifier par un test au moment de la mise en place.
- Les contrôleurs modifiés vont dans `App\Http\Controllers\V2\...`. Les contrôleurs d'origine restent en place pour la `v1`.
- La logique métier reste commune dans les services (`ConsultationService`, `RendezVousModificationService`, etc.). Seule la mise en forme de la réponse diffère entre les versions.

**Étape 3 : faire connaître sa version à l'application, et pouvoir forcer la mise à jour.**

- Chaque application envoie deux en-têtes, ajoutés dans `axios.js` : `X-App-Version` (par exemple `1.4.0`) et `X-App-Platform` (`android`, `ios`, `windows`, `macos`).
- Un middleware Laravel compare cette version à une version minimale par plateforme, définie en configuration (`version_compare()` de PHP suffit).
- Si la version est trop ancienne, l'API répond `426 Upgrade Required` avec `code = mise_a_jour_requise` et le lien du store.
- L'intercepteur de réponse d'`axios.js`, qui gère déjà le cas du compte désactivé, affiche alors un écran bloquant « Mise à jour requise ».
- Le site web n'envoie pas ces en-têtes : il n'est jamais bloqué.
- Une route publique `GET /api/v1/app/version` renvoie la version minimale et la dernière version, pour proposer une mise à jour non bloquante au démarrage.
- La version reçue est journalisée, pour savoir combien d'utilisateurs restent sur chaque version.

Cette étape est la plus importante pour une application médicale : elle permet de retirer rapidement une version qui contient une faille ou une erreur.

**Étape 4 : retirer les anciennes versions.**

1. Garder au plus deux versions de l'API en service : la courante et la précédente.
2. Avant de retirer la `v1`, relever la version minimale pour que les applications qui l'utilisent soient obligées de se mettre à jour.
3. Vérifier dans le journal que plus personne n'appelle la `v1`.
4. Supprimer les routes et les contrôleurs de la `v1`.

### 8.5 Retard possible selon la cible

| Cible | Retard de version | Moyen de le réduire |
|-------|-------------------|---------------------|
| Site web | Aucun, sauf un onglet resté ouvert | Rien à faire |
| PWA | Le cache peut servir l'ancienne version jusqu'au rechargement | Message « nouvelle version disponible » à l'ouverture |
| Tauri | Faible | Module de mise à jour automatique, vérification au démarrage |
| Capacitor | Le plus fort : dépend du store et de l'utilisateur | En-tête de version et version minimale (étape 3) |

Pour Capacitor, il existe des services de mise à jour à chaud qui remplacent le code web embarqué sans repasser par les stores. Ils ne couvrent pas le code natif, et leur usage doit respecter les règles d'Apple et de Google. À étudier dans un second temps.

### 8.6 Base de données et tests

- Il n'y a qu'une seule base pour toutes les versions. Une migration ne doit jamais supprimer ou renommer une colonne encore lue par une version en service : on ajoute d'abord, on supprime après le retrait de l'ancienne version.
- Les tests existants (`tests/Feature`) deviennent le contrat de la `v1` : ils doivent continuer à passer tant que la `v1` est en service. Une `v2` ajoute des tests pour ses seules routes modifiées.

### 8.7 À éviter

- Dupliquer tous les contrôleurs à chaque version.
- Créer une version pour un simple ajout.
- Choisir la version par un en-tête `Accept` plutôt que par l'adresse : plus difficile à tester et à lire dans les journaux.
- Publier une application avant d'avoir posé le préfixe `v1` et la version minimale : ces deux mécanismes ne peuvent pas être ajoutés après coup aux versions déjà installées.

---

## 9. Ordre de réalisation proposé

1. **Démarches externes** (à lancer tout de suite, car elles ne dépendent pas du développement) : contacter la CNAM et l'Ordre pour connaître les modes d'échange possibles, engager les vérifications juridiques.
2. **Prérequis techniques** : suppression des CDN, file d'attente, authentification par jeton, versionnement de l'API (étapes 1 et 3 de la section 8), fuseau horaire.
3. **Ordre des médecins, scénario C** : numéro d'Ordre et validation renforcée.
4. **CMU, scénario C** : numéro CMU du patient, part CMU et part patient sur la facture.
5. **PWA et affichage mobile.**
6. **Application mobile Capacitor** avec notifications push, rôle patient d'abord.
7. **Connexions réelles CNAM et Ordre** (scénarios A ou B), selon les réponses obtenues à l'étape 1.
8. **Application bureau Tauri ou Electron**, si un besoin précis le justifie après la PWA.

---

## 10. Risques principaux

| Risque | Conséquence | Parade |
|--------|-------------|--------|
| Pas d'API à la CNAM ou à l'Ordre, ou accès refusé | Fonctionnalités de vérification impossibles | Scénarios C et B, conçus pour fonctionner sans API |
| Délais d'homologation ou de convention | Blocage des connexions réelles | Développer contre un pilote simulé, brancher plus tard |
| Non-conformité sur les données de santé | Sanctions, perte de confiance | Validation juridique avant toute mise en production des données CMU |
| Refus par les stores | Publication retardée | Apport natif réel (push, biométrie), fiche de confidentialité complète |
| Multiplication des bases de code | Maintenance coûteuse | Privilégier PWA et Capacitor, qui réutilisent le frontend existant |
| Panne d'un service externe | Consultation bloquée | Mode dégradé, appels en file d'attente, délais d'attente courts |

---

## 11. Questions à trancher

1. « CPU » désigne-t-il bien la CMU ?
2. La plateforme vise-t-elle uniquement la Côte d'Ivoire, ou plusieurs pays ?
3. Un contact existe-t-il déjà à la CNAM et à l'Ordre des médecins ?
4. Quel besoin précis l'application bureau doit-elle couvrir que le site ne couvre pas (matériel, impression, hors ligne) ?
5. Quels rôles doivent être disponibles sur mobile en premier ?
6. Où les données doivent-elles être hébergées ?
7. Un Mac et des comptes développeur Apple et Google sont-ils disponibles ?
