# Deploy a gce.com.py (CloudPanel, servidor "mail" 64.23.176.222)

## 1. Primer deploy (manual, por SSH/Terminal del sitio en CloudPanel)

```bash
cd /home/gce
git clone https://github.com/2972462/gce-web.git
cd gce-web

composer install --no-dev --optimize-autoloader
npm ci
npm run build

cp .env.example .env
php artisan key:generate
# Editar .env con los valores reales:
#   - DB_* (o dejar sqlite si alcanza)
#   - AUX_DB_* (usuario de solo lectura de la base "auxiliar", ver mas abajo)
#   - RECAPTCHA_SITE_KEY / RECAPTCHA_SECRET_KEY
#   - DEPLOY_WEBHOOK_SECRET (generar con: openssl rand -hex 32)
#   - APP_URL=https://gce.com.py
#   - APP_ENV=production
#   - APP_DEBUG=false

php artisan migrate --seed --force
```

Si `DB_CONNECTION=sqlite`, asegurarse de que `database/database.sqlite`
exista y sea escribible por el usuario del sitio (`gce`):

```bash
touch database/database.sqlite
chmod 664 database/database.sqlite
```

## 2. Apuntar CloudPanel a la carpeta `public/`

En CloudPanel, sitio `gce.com.py` > pestaña **Configuración** > **Directorio
Root**: cambiar de `gce.com.py` a `gce-web/public` (es relativo a
`/home/gce/htdocs/`, así que el clone en el paso 1 debería hacerse dentro
de `htdocs`, no en `/home/gce` directo — ajustar el `cd` de arriba a
`/home/gce/htdocs` si corresponde a como esta armado el sitio actual).

**Importante**: nunca apuntar el Directorio Root a la raíz del proyecto
(`gce-web/`) — eso expondría `.env`, `app/`, `vendor/` directamente por
HTTP. Siempre tiene que ser la subcarpeta `public/`.

## 3. Webhook de deploy automático (mismo patrón que erp.gce.com.py)

Este proyecto no usa un script PHP suelto como listener: el webhook es
una ruta de la propia app (`POST /deploy-webhook`, ver
`app/Http/Controllers/DeployWebhookController.php`), protegida con la
firma HMAC que manda GitHub. Al recibir un push a `main` corre
`deploy.sh` (pull + composer/npm install + build + migrate + cache).

En GitHub (`github.com/2972462/gce-web/settings/hooks` → *Add webhook*):

- **Payload URL**: `https://gce.com.py/deploy-webhook`
- **Content type**: `application/json`
- **Secret**: el mismo valor que `DEPLOY_WEBHOOK_SECRET` en el `.env` del
  servidor
- **Which events**: *Just the push event*

## 4. Base auxiliar de RUC (solo lectura)

La base "auxiliar" vive en el servidor del ERP (`stock-gce`,
`143.110.227.152`), **no** en el servidor de gce-web. Se conecta por red
desde gce-web (`mail`, `64.23.176.222`).

En `stock-gce`, como root de MySQL (`sudo mysql`):

```sql
CREATE USER 'gce_web_ro'@'64.23.176.222' IDENTIFIED BY 'CAMBIAR_POR_UNA_CLAVE_FUERTE';
GRANT SELECT, EXECUTE ON auxiliar.* TO 'gce_web_ro'@'64.23.176.222';
FLUSH PRIVILEGES;
```

MySQL en `stock-gce` estaba restringido a `127.0.0.1` por
`/etc/mysql/mysql.conf.d/99-bind-localhost.cnf`. Para aceptar la conexion
remota de gce-web, ese archivo se cambio a `bind-address = 0.0.0.0` (hay
que reiniciar MySQL: `sudo systemctl restart mysql`), y se agrego una
regla de `ufw` para no exponer el puerto a cualquiera:

```
sudo ufw allow from 64.23.176.222 to any port 3306 proto tcp comment 'MySQL auxiliar - solo gce-web'
```

El usuario de MySQL solo puede conectarse desde esa IP y solo tiene
SELECT/EXECUTE sobre `auxiliar`, asi que aunque el puerto 3306 ya no es
puramente local, el acceso real queda acotado a gce-web en modo lectura.

Completar en gce-web `AUX_DB_HOST=143.110.227.152` y `AUX_DB_USERNAME`/
`AUX_DB_PASSWORD` con esas credenciales, despues `php artisan config:clear`
(o `config:cache` de nuevo si se habia cacheado).

## 5. Content-Security-Policy y Alpine.js

El CSP real de gce.com.py no esta en este repo ni en el nginx del host:
lo agrega Mailu (el proxy que realmente atiende el puerto 443 publico)
desde `/mailu/overrides/nginx-http/gce_web.conf` en el servidor "mail".

El `script-src` de ese CSP necesita **`'unsafe-eval'`** ademas de
`'unsafe-inline'`, porque Alpine.js (usado en `welcome.blade.php` para
el menu movil y las calculadoras embebidas) compila las expresiones de
sus directivas (`x-show`, `x-text`, `:value`, etc.) con `new Function()`
en tiempo de ejecucion. Sin `'unsafe-eval'` esas directivas fallan en
silencio (el campo se ve bien pero no calcula nada) — el error solo
aparece en la consola del navegador como `EvalError: ... 'unsafe-eval'
is not an allowed source`.

Si se regenera o resetea ese archivo de Mailu, hay que volver a agregar
`'unsafe-eval'` al `script-src` y recargar: `docker exec mailu_front_1
nginx -s reload`.

## 6. Correo del formulario de contacto (home)

El formulario "Enviar consulta" de la home ya no usa FormSubmit.co (fallaba
silenciosamente porque nunca se activo esa casilla con ese proveedor).
Ahora lo maneja `ContactoController@enviar` (`POST /contacto`), que manda
un correo real via `Mail::to(config('services.contacto.to'))` (variable
`CONTACTO_EMAIL`, por defecto `corporativogce@gmail.com`).

En produccion el `.env` trae `MAIL_MAILER=log` por defecto -- hay que
configurarlo para que realmente envie, apuntando al SMTP de Mailu que ya
corre en el mismo servidor "mail". Configuracion real que quedo probada
y funcionando (9-dic-2026):

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.gce.com.py
MAIL_PORT=465
MAIL_USERNAME=noreply@gce.com.py
MAIL_PASSWORD=<generada con: openssl rand -base64 24>
MAIL_FROM_ADDRESS="noreply@gce.com.py"
MAIL_FROM_NAME="GCE"
```

Detalles importantes de por que es *exactamente* esta combinacion y no
otra (se descartaron varias por el camino):

- **Puerto 465, no 587.** El nginx de `mailu_front_1` (el que atiende los
  puertos de correo publicamente) nunca quedo configurado para escuchar
  en 587 -- `docker exec mailu_front_1 awk '$4=="0A" {print $2}' /proc/net/tcp`
  no lo lista. Si en el futuro se agrega soporte a 587 en Mailu, ahi si
  se podria usar `MAIL_SCHEME=null` + `MAIL_PORT=587` (STARTTLS) en vez
  de SMTPS implicito.
- **Host `mail.gce.com.py`, no la IP.** Conectando por la IP publica
  (`64.23.176.222`) el TLS falla: `Peer certificate subjectAltName did
  not match expected name`, porque el certificado de Mailu es para el
  hostname, no para la IP.
- **Casilla dedicada `noreply@gce.com.py`**, creada con:
  `docker exec mailu_admin_1 flask mailu user noreply gce.com.py '<password>'`.
- Hubo que abrir en ufw los puertos 465 y 587 sin restringirlos a `lo`
  (antes solo estaban `ALLOW IN Anywhere on lo`, pero el host no logra
  conectarse a su propia IP publica en esos puertos via loopback en este
  entorno -- `sudo ufw allow 465/tcp` y `sudo ufw allow 587/tcp`). Es un
  cambio razonable para un mail server real (clientes de correo externos
  tambien se conectan a esos puertos), no es un riesgo nuevo.

Despues de cualquier cambio en el `.env`: `php artisan config:clear` (o
`config:cache` de nuevo si estaba cacheado). Para probar sin pasar por el
formulario web:

```
php artisan tinker --execute="Mail::raw('prueba', function(\$m){ \$m->to('corporativogce@gmail.com')->subject('Prueba SMTP'); });"
```

El form ya no necesita `https://formsubmit.co` en el `form-action` del CSP
de Mailu (seccion 5) -- se puede sacar la proxima vez que se edite ese
archivo; dejarlo no rompe nada.

## 7. Certificado SSL de gce.com.py (vencio 8-dic-2026, corregido)

El certificado de Let's Encrypt vencio porque el `webroot_path` de certbot
(`/etc/letsencrypt/renewal/gce.com.py.conf`) apuntaba a la carpeta del
sitio estatico viejo (`/home/gce/htdocs/gce.com.py`), abandonada desde la
migracion a Laravel, en vez de a `/home/gce/htdocs/gce-web/public` (la que
realmente sirve nginx). El challenge HTTP-01 devolvia 404 siempre y la
renovacion automatica (`certbot.timer`, activo, corre 2x/dia) fallaba en
silencio desde la migracion.

Corregido:
- `webroot_path` y `webroot_map` actualizados a `/home/gce/htdocs/gce-web/public`.
- Creado `/etc/letsencrypt/renewal-hooks/deploy/gce.sh` (no existia ninguno
  para este dominio) que copia el cert renovado a
  `/mailu/certs/gce.com.py.{crt,key}` y reinicia `mailu_front_1` -- mismo
  patron que ya usaba `consultas.sh` para `consultas.gce.com.py`.

Con esto la proxima renovacion automatica (cert emitido 9-dic-2026, vence
9-mar-2027) deberia funcionar sola.
