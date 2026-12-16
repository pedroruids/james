# Preparar o pedro-dev para o james (uma vez, como root)

O PostgreSQL já corre no servidor (usado pelo optia). O james precisa da extensão PostGIS,
de um papel com o nome do utilizador do site (`SITE_USER`, ver no Ploi) e de uma base `james`.
A ligação é por socket com peer auth: sem password em sítio nenhum.

```bash
SITE_USER=james-mpuxm   # utilizador do site no Ploi
PG=$(pg_lsclusters -h | awk 'NR==1{print $1}')
sudo apt-get install -y "postgresql-$PG-postgis-3"
sudo -u postgres createuser "$SITE_USER"
sudo -u postgres createdb -O "$SITE_USER" james
sudo -u postgres psql -d james -c 'CREATE EXTENSION IF NOT EXISTS postgis;'
```

`.env` do site (separador Environment no Ploi), além do que o Ploi já põe:

```
APP_NAME=james
APP_ENV=production
APP_DEBUG=false
APP_URL=https://james.ps.setuptech.dev
APP_LOCALE=pt

DB_CONNECTION=pgsql
DB_HOST=/var/run/postgresql
DB_PORT=5432
DB_DATABASE=james
DB_USERNAME=james-mpuxm
DB_PASSWORD=

DEM_ENABLED=true
BROUTER_URL=
VITE_MAPTILER_KEY=   # a chave "james"; juntar james.ps.setuptech.dev às Allowed HTTP Origins
```

Depois do primeiro deploy, como utilizador do site:

```bash
# primeiro regista-te em https://james.ps.setuptech.dev/register
php artisan james:admin email@exemplo.pt
php artisan james:caminho portugues-central --owner=email@exemplo.pt
php artisan james:pois-osm caminho-portugues-central --fonte=overpass
```
