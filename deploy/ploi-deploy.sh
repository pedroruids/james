# Script de deploy do james no Ploi (servidor pedro-dev, site james.ps.setuptech.dev).
# Colar no separador "Deploy script" do site. O Ploi corre-o como o utilizador do site.
cd ~/james.ps.setuptech.dev
set -e
set -o pipefail

git pull origin main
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
npm ci --no-audit --no-fund
npm run build

# Um build interrompido pode deixar ficheiros vazios e sair com 0.
if find public/build -type f -empty | grep -q .; then echo "ABORT: ficheiros vazios no build"; exit 1; fi

grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

# Cópia da base antes de migrar, quando já há tabelas. Ligação por socket (peer auth).
umask 077
mkdir -p ~/backups
BD=$(php artisan tinker --execute='echo config("database.connections.pgsql.database");' | tr -d '[:space:]')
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

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan queue:restart
echo "" | sudo -S service php8.5-fpm reload
echo "james deployed"
