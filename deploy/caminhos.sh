#!/usr/bin/env bash
# Publica os Caminhos que faltam e carrega os POIs do OpenStreetMap à volta de cada um.
# Arranca em segundo plano no fim do deploy (ploi-deploy.sh) e escreve em ~/caminhos.log.
# O que já está feito não se repete: para refazer os POIs de um Caminho, apagar
# ~/.caminhos-pois/{slug} e fazer deploy.
cd "$(dirname "$0")/.." || exit 1

# Um de cada vez: se o anterior ainda está a correr, continua ele.
exec 9> ~/.caminhos.lock
flock -n 9 || exit 0

exec > ~/caminhos.log 2>&1
mkdir -p ~/.caminhos-pois

# Os mais percorridos primeiro.
CAMINHOS="portugues-central portugues-da-costa frances ingles primitivo norte portugues-de-lisboa
  finisterra-e-muxia via-da-prata sanabres inverno portugues-interior geira-e-arrieiros"

publicado() {
  psql -d james -Atc "select 1 from caminhos where slug = '$1'" | grep -q 1
}

for CAMINHO in $CAMINHOS; do
  publicado "$CAMINHO" && continue
  if php -d memory_limit=1G artisan james:caminho "$CAMINHO" --no-ansi > ~/caminho.tmp 2>&1; then
    echo "$(date '+%F %T') $CAMINHO publicado"
  else
    echo "$(date '+%F %T') $CAMINHO FALHOU: $(grep -v '^ *$' ~/caminho.tmp | tail -n 3 | tr '\n' ' ')"
  fi
  sleep 10
done

# Só pelo Overpass, que é feito para isto; a API principal do OSM não serve para tantos pedidos.
# O Central já tem os POIs, do primeiro import.
[ -f ~/pois-osm.log ] && touch ~/.caminhos-pois/portugues-central
for CAMINHO in $CAMINHOS; do
  [ -f ~/.caminhos-pois/"$CAMINHO" ] && continue
  publicado "$CAMINHO" || continue
  ROTA=$(psql -d james -Atc "select i.slug from itineraries i join caminhos c on c.id = i.caminho_id where c.slug = '$CAMINHO' and i.mode = 'foot'")
  for TENTATIVA in 1 2 3; do
    if php -d memory_limit=1G artisan james:pois-osm "$ROTA" --fonte=overpass --no-ansi > ~/caminho.tmp 2>&1; then
      touch ~/.caminhos-pois/"$CAMINHO"
      echo "$(date '+%F %T') POIs $CAMINHO: $(tail -n 1 ~/caminho.tmp)"
      break
    fi
    echo "$(date '+%F %T') POIs $CAMINHO, tentativa $TENTATIVA falhou: $(grep -v '^ *$' ~/caminho.tmp | tail -n 1)"
    sleep $((TENTATIVA * 120))
  done
  sleep 30
done
rm -f ~/caminho.tmp
echo "$(date '+%F %T') fim"
