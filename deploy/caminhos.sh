#!/usr/bin/env bash
# Publica os Caminhos e as Grandes Rotas que faltam e carrega os POIs do OpenStreetMap à volta de cada um.
# Arranca em segundo plano no fim do deploy (ploi-deploy.sh) e escreve em ~/caminhos.log.
# O que já está feito não se repete: para refazer os POIs de um Caminho, apagar
# ~/.caminhos-pois/{slug} e fazer deploy.
cd "$(dirname "$0")/.." || exit 1

# Um de cada vez: espera até uma hora que o anterior acabe; se não acabar, continua ele.
exec 9> ~/.caminhos.lock
flock -w 3600 9 || exit 0

exec > ~/caminhos.log 2>&1
mkdir -p ~/.caminhos-pois

# Os mais percorridos primeiro.
CAMINHOS="portugues-central portugues-da-costa frances ingles primitivo norte portugues-de-lisboa
  finisterra-e-muxia via-da-prata sanabres inverno portugues-interior geira-e-arrieiros
  gr11-rota-vicentina gr50-peneda-geres gr13-via-algarviana gr22-aldeias-historicas gr45-vale-do-coa gr33-zezere
  gr15-guadiana"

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
# O Overpass passa horas a recusar ligações: quem falha volta a tentar na ronda seguinte,
# e só pede as etapas que ainda não recebeu (OsmPoiSource guarda as outras).
RONDAS=16
for RONDA in $(seq "$RONDAS"); do
  FALTAM=""
  for CAMINHO in $CAMINHOS; do
    [ -f ~/.caminhos-pois/"$CAMINHO" ] && continue
    publicado "$CAMINHO" || continue
    ROTA=$(psql -d james -Atc "select i.slug from itineraries i join caminhos c on c.id = i.caminho_id where c.slug = '$CAMINHO' and i.mode = 'foot'")
    if php -d memory_limit=1G artisan james:pois-osm "$ROTA" --fonte=overpass --no-ansi > ~/caminho.tmp 2>&1; then
      touch ~/.caminhos-pois/"$CAMINHO"
      echo "$(date '+%F %T') POIs $CAMINHO: $(tail -n 1 ~/caminho.tmp)"
    else
      FALTAM="$FALTAM $CAMINHO"
      echo "$(date '+%F %T') POIs $CAMINHO, ronda $RONDA falhou: $(grep -v '^ *$' ~/caminho.tmp | tail -n 4 | tr -s ' \n' ' ' | cut -c1-250)"
    fi
    sleep 30
  done
  [ -z "$FALTAM" ] && break
  [ "$RONDA" -lt "$RONDAS" ] && sleep 1800
done
[ -n "$FALTAM" ] && echo "POIs por carregar:$FALTAM"
rm -f ~/caminho.tmp
echo "$(date '+%F %T') fim"
