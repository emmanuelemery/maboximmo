# Dépôt de documents : retours de l'équipe (07/12/2026)
EN LIGNE sur le VPS (/opt/mbi/src), sauvegarde des anciens fichiers : /opt/backups/depot_retours_equipe_20261207/.
Retour arrière : recopier la sauvegarde et supprimer Depot/Statuts.php et Depot/Locataires.php.

1. Mandat, RIB, titre, taxe foncière jamais verts : l'équipe ne lisait pas ces documents (métier transaction, espaces RIB et taxe réservés).
   `PiecesGestion::pour(..., $existence)` lit l'ÉTAT avec le compte 113 (`Reglages::LECTURE_ETAT`), sans nommer ni ouvrir (`cache`).
   Taxe et titre rattachés à l'immeuble / aux lots du propriétaire.
2. Un seul « Dossier de candidature » par locataire (`Groupe::dossierUnique`). Supprimer / ajouter un locataire ou colocataire : `Locataires`, route `/depot/locataire`.
3. Statuts de pièce : pas en notre possession, pas à jour (comptent effectués), pas nécessaire (hors pourcentage) : `Statuts`, route `/depot/statut`, trace dans /depot/suivi.
4. Liste, fiche et Pilotage : même taux (`Controleur::tauxDuDossier`).
Les scripts diag*/essai*.php sont les contrôles faits en lecture sur le serveur.
