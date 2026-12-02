#!/bin/bash
# MISE EN LIGNE du tri du dépôt et de l'analyse par Claude (01/12) — À NE LANCER QU’APRÈS L’ACCORD D’EMMANUEL. « bash poser.sh --controle » n’écrit rien.
# Le lancement de l'analyse sur tous les propriétaires se fait À PART ; le bouton de la page ne lance que le propriétaire ouvert.
set -euo pipefail
cd "$(dirname "$0")"
H=maboximmo-v2
D=/root/depot-pose/tri-$(date +%Y%m%d-%H%M)
# fichiers NOUVEAUX (ils ne doivent pas exister) puis fichiers MODIFIÉS ; l'ordre compte : les classes d'abord, la page, le script et le contrôleur en dernier
NOUVEAUX="src/Depot/Absences.php src/Depot/EtatAnalyse.php src/Depot/AnalyseClaude.php bin/depot_analyser_claude.php"
MODIFIES="src/Ged/PiecesAuto.php src/Depot/Confirmation.php src/Depot/Candidats.php src/Depot/Ocr.php src/Depot/Analyses.php src/Depot/Analyseur.php src/Ui/PiecesGestionVue.php src/Depot/depot.js src/Depot/Page.php src/Depot/Controleur.php"
somme() { md5sum "$1" | cut -d' ' -f1; }
somme_la() { ssh $H "md5sum $1" | cut -d' ' -f1; }
for f in $MODIFIES; do
  if [ "$(somme original/$f)" != "$(somme_la /opt/mbi/$f)" ]; then echo "ARRET : $f a change sur le serveur. Rien n'est pose."; exit 1; fi
done
for f in $NOUVEAUX; do
  if ssh $H "test -e /opt/mbi/$f"; then echo "ARRET : $f existe deja sur le serveur. Rien n'est pose."; exit 1; fi
done
if [ "${1:-}" = "--controle" ]; then echo "Controle bon : rien n'a ete ecrit."; exit 0; fi
ssh $H "mkdir -p $D && cd /opt/mbi && cp -p --parents $MODIFIES $D/"
for f in $NOUVEAUX $MODIFIES; do ssh $H "cat > /opt/mbi/$f" < nouveau/$f; done
for f in $NOUVEAUX $MODIFIES; do
  if [ "$(somme nouveau/$f)" != "$(somme_la /opt/mbi/$f)" ]; then echo "ECART apres pose : $f"; exit 1; fi
  case "$f" in *.php) ssh $H "docker exec mbi-web php -l /var/www/html/$f";; esac
done
echo "Pose terminee. Retour arriere : cd /opt/mbi && rm -f $NOUVEAUX && cp -rp $D/src /opt/mbi/ ."
