# Fonctionnalités récentes

Période : du 15 septembre 2026 au 15 novembre 2026 (historique git hors merges, premier commit le 24 septembre 2026, dernier le 15 novembre 2026).

## Authentification et comptes

- Vérification de l'adresse email à l'inscription, avec activation et limitation des renvois
- Réinitialisation du mot de passe
- Vérification des documents du médecin à l'inscription et lors de la validation du compte
- Validation des numéros de téléphone au format international (backend et frontend)
- Inscription des médecins indépendants, avec lien depuis la page Professionnels
- Attribution des rôles avec complétion obligatoire du profil
- Gestion de l'inactivité des comptes : liste, avertissements par email, suivi de la dernière connexion
- Impersonation : un superadmin peut se connecter en tant qu'un utilisateur, avec bannière et historique

## Administration (superadmin et directeur)

- Gestion des établissements avec masquage et liste des médecins rattachés
- Un médecin masqué n'est plus proposé à la recherche et ne peut plus recevoir de rendez-vous
- Import d'établissements depuis CSV ou Excel, avec analyse, détection de doublons et import tout-ou-rien
- Changement de rattachement d'un utilisateur à un établissement, avec historique
- Gestion du personnel par établissement
- Gestion des utilisateurs, des rôles, des spécialités et des antécédents
- Vue des rendez-vous et des consultations de tous les établissements, avec filtres et export
- Page Personnel du directeur, avec filtre par rôle

## Rendez-vous et planning

- Recherche de médecins avec autocomplétion (ville et médecin)
- Consultation des horaires d'un médecin dans une modale calendrier
- Sélecteur de créneaux pour la prise et la modification de rendez-vous
- Validation des rendez-vous en attente, avec compteur sur le tableau de bord médecin
- Gestion des statuts de rendez-vous (en attente, confirmé, annulé, terminé) depuis une modale de modification
- Planning avec rafraîchissement, sélecteur de période et filtrage des événements
- Planning par médecin pour le directeur, le gestionnaire et la secrétaire
- Vue de tous les rendez-vous de l'établissement pour le directeur
- Agenda journalier ou hebdomadaire sur le tableau de bord médecin
- Planification d'un rendez-vous directement depuis le tableau de bord médecin
- Notifications email à la création, la confirmation et l'annulation d'un rendez-vous, avec journal dédié
- Messages dédiés lorsqu'une prise de rendez-vous concerne un médecin masqué

## Consultations et dossier patient

- Démarrage d'une consultation depuis le tableau de bord, avec liste et filtres des consultations
- Ordonnances structurées (lignes et commentaires)
- Mise en attente d'une consultation
- Décision explicite sur l'ordonnance et la facture (générée ou non générée) avant la fin de la consultation
- Antécédents du patient consultables pendant la consultation
- Détail de la consultation depuis les rendez-vous
- Dossier patient côté client : consultations et documents, avec indicateur de documents non vus
- Liste des consultations pour le directeur, le gestionnaire et la secrétaire, avec export

## Documents et modèles PDF

- Éditeur de modèles PDF (texte, variables, signature, tableau, image) et liste des modèles
- Gestion des modèles PDF pour le superadmin et pour le directeur
- Bibliothèque de logos et d'images partagée par établissement
- Support de la signature dans les modèles PDF
- Téléchargement des documents générés (ordonnances, factures)

## Statistiques et exports

- Tableau de bord médecin alimenté par des cartes de chiffres calculées par le serveur
- Statistiques médecin : rendez-vous, consultations, documents et factures, avec graphiques et export PNG
- Statistiques pour le directeur, le gestionnaire et la secrétaire
- Sélecteur de période commun aux pages de statistiques, d'export et de rendez-vous
- Exports CSV, Excel et PDF des consultations et du planning, avec filtre de période et fuseau horaire
- Montants affichés en XOF dans les exports

## Site public et navigation

- Page Statistiques publique et suivi des visites
- Barre de navigation utilisateur, avec lien vers le tableau de bord
- Mise à jour des coordonnées de contact et du pied de page

## Emails et infrastructure

- Intégration Brevo pour l'envoi d'emails, avec simulation et redirection en local
- Commandes de rappel des rendez-vous en attente et de gestion des comptes inactifs
- Journaux dédiés : notifications de rendez-vous, rattachements et impersonation
- Déploiement : workflow de staging et fichiers d'environnement backend et frontend
