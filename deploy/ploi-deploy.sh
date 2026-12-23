# Script de deploy do james no Ploi (servidor pedro-dev, site james.ps.setuptech.dev).
# Cópia do que está no Ploi: ao mudar um, mudar o outro. Corre como o utilizador do site.
cd /home/james-mpuxm/james.ps.setuptech.dev
set -e
set -o pipefail

GIT_SSH_COMMAND="ssh -o StrictHostKeyChecking=accept-new" git pull origin main
echo "commit: $(git rev-parse --short HEAD)"

test -s .env || { echo "ABORT: .env vazio"; exit 1; }
# A chave do MapTiler entra no JavaScript durante o build.
grep -q '^VITE_MAPTILER_KEY=.\+' .env || echo "AVISO: sem VITE_MAPTILER_KEY, o mapa usa o estilo de recurso"

# O edge à frente do servidor fala HTTPS com o nginx: certificado só para esse salto,
# fora do repositório e nunca regenerado (como nos outros sites do servidor).
if [ ! -s ~/edge-tls/privkey.pem ]; then
  mkdir -p ~/edge-tls && chmod 700 ~/edge-tls
  openssl req -x509 -newkey rsa:2048 -nodes -days 825 \
    -keyout ~/edge-tls/privkey.pem -out ~/edge-tls/fullchain.pem \
    -subj "/CN=james.ps.setuptech.dev/C=PT" \
    -addext "subjectAltName=DNS:james.ps.setuptech.dev" 2>/dev/null
  chmod 600 ~/edge-tls/privkey.pem
fi

composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
# O Wayfinder gera as helpers do frontend a partir das rotas: com a cache do deploy
# anterior, rotas e controllers novos ficavam de fora do build.
php artisan optimize:clear
npm ci --no-audit --no-fund
npm run build

# Um build interrompido pode deixar ficheiros vazios e sair com 0.
if find public/build -type f -empty | grep -q .; then echo "ABORT: ficheiros vazios no build"; exit 1; fi

grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

# Cópia da base antes de migrar, quando já há tabelas. Ligação por socket (peer auth).
umask 077
mkdir -p ~/backups
BD=james
if psql -d "$BD" -Atc "select 1 from pg_tables where tablename='migrations'" | grep -q 1; then
  DESTINO=~/backups/james-$(date +%Y%m%d-%H%M%S).dump
  pg_dump -Fc -d "$BD" -f "$DESTINO" || { rm -f "$DESTINO"; echo "ABORT: pg_dump falhou"; exit 1; }
  test -s "$DESTINO" || { echo "ABORT: cópia vazia"; exit 1; }
  echo "backup: $DESTINO"
  ls -1t ~/backups/james-*.dump | tail -n +6 | xargs -r rm -f
fi
umask 022

php artisan migrate --force
php artisan db:seed --class="Database\Seeders\PoiCategorySeeder" --force
php artisan storage:link --force

# Arranque (uma vez, sem contar com a conta do james): o primeiro utilizador registado fica verificado e admin (ainda não há SMTP).
if [ ! -f ~/.james-arranque ]; then
  EMAIL=$(psql -d "$BD" -Atc "select email from users where email <> 'caminhos@james.invalid' order by id limit 1")
  if [ -n "$EMAIL" ]; then
    psql -d "$BD" -c "update users set email_verified_at = now() where email = '$EMAIL' and email_verified_at is null"
    php artisan james:admin "$EMAIL"
    touch ~/.james-arranque
    echo "arranque feito"
  fi
fi

# Caminhos oficiais: na primeira vez descarrega o traçado e cria as etapas; depois só atualiza
# os textos e os pontos, que vivem no repositório. Se o OpenStreetMap falhar, o deploy continua.
for CAMINHO in portugues-central; do
  if psql -d "$BD" -Atc "select 1 from caminhos where slug = '$CAMINHO'" | grep -q 1; then
    php artisan james:caminho "$CAMINHO" --conteudo
  else
    php artisan james:caminho "$CAMINHO" || echo "AVISO: o Caminho $CAMINHO não foi publicado; tenta de novo no próximo deploy"
  fi
done

# POIs do OSM à volta do Caminho, em segundo plano. Se ainda não há nenhum vindo do OSM
# e o import não está a correr, (re)arranca: primeiro o Overpass, senão a API em mosaicos.
OSM=$(psql -d "$BD" -Atc "select count(*) from pois where source = 'osm'" 2>/dev/null || echo 0)
A_CORRER=0
pgrep -u "$(id -u)" -f 'james:pois-osm' >/dev/null && A_CORRER=1
if [ -f ~/.james-arranque ] && [ "$OSM" = "0" ] && [ "$A_CORRER" = "0" ] \
   && psql -d "$BD" -Atc "select 1 from itineraries where slug = 'caminho-portugues-central-a-pe'" | grep -q 1; then
  [ -f ~/pois-osm.log ] && mv ~/pois-osm.log ~/pois-osm.anterior.log
  nohup sh -c 'php artisan james:pois-osm caminho-portugues-central-a-pe --fonte=overpass || php artisan james:pois-osm caminho-portugues-central-a-pe --fonte=api' > ~/pois-osm.log 2>&1 &
  A_CORRER=1
  echo "import de POIs do OSM arrancado em segundo plano"
fi
echo "POIs na base: $(psql -d "$BD" -Atc "select source || '/' || status || '=' || count(*) from pois group by source, status" | tr '\n' ' ')"
echo "import de POIs: $([ "$A_CORRER" = "1" ] && echo a correr || echo parado)"
for LOG in ~/pois-osm.anterior.log ~/pois-osm.log; do
  if [ -f "$LOG" ]; then
    echo "--- fim de $LOG ---"
    tail -n 15 "$LOG" | cut -c1-300
  fi
done

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan queue:restart
echo "" | sudo -S service php8.5-fpm reload
echo "james deployed"
