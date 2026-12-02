# bash essai.sh original|nouveau chemin/script.php : le script tourne sur une COPIE du code en ligne dans /tmp du conteneur (« nouveau » ajoute la correction). La page en ligne n'est pas touchée.
set -e
cd "$(dirname "$0")"
H=maboximmo-v2; R=${RACINE:-/tmp/verif_tri}
ssh $H "docker exec -u www-data mbi-web sh -c 'rm -rf $R && mkdir -p $R/tests $R/reg $R/nouveau && cp -r /var/www/html/src $R/nouveau/ && cp /var/ged/_depot_seul/registre.json $R/reg/'" < /dev/null
N=${NOUVEAU:-nouveau}
if [ "$1" = nouveau ]; then tar -C $N -cf - src bin | ssh $H "docker exec -i -u www-data mbi-web tar -C $R/nouveau -xf -"; fi
tar -C test -cf - . | ssh $H "docker exec -i -u www-data mbi-web tar -C $R/tests -xf -"
ssh $H "docker exec -u www-data mbi-web sh -c 'cd $R/tests && MBI_DEPOT_REGISTRE=$R/reg timeout 550 env $3 php $2'" < /dev/null
