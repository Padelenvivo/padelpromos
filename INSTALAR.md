# PadelPromos · cómo instalarlo en cPanel

La web nueva es PHP + MySQL, funciona en cualquier hosting cPanel con PHP 8.1 o superior.

## Qué hay en el paquete

```
public_html/          → va dentro de public_html del hosting (la web)
  index.html          web pública
  app/                panel del club        (padelpromos.es/app/)
  admin/              panel de administración (padelpromos.es/admin/)
  c/                  página pública de cada club (padelpromos.es/c/nombre-del-club)
  api/                API que usan los paneles
  install.php         instalador: se usa una vez y se borra
  media/              logos que suben los clubs
padelpromos_app/      → va FUERA de public_html (al lado), nunca accesible desde la web
  config.sample.php   plantilla de configuración
  lib/  cron/  sql/  vendor/
```

En el servidor debe quedar así:

```
/home/TU_USUARIO/public_html/...
/home/TU_USUARIO/padelpromos_app/...
```

## Pasos

1. **Copia de seguridad.** La web actual está en Vercel, no en cPanel, así que no se pierde nada al subir esta. No borres el proyecto de Vercel hasta que la nueva funcione (paso 9).
2. **Base de datos.** cPanel → *Bases de datos MySQL*: crea una base (`padelpromos`), un usuario con contraseña larga, y añade el usuario a la base con *Todos los privilegios*.
> **Si el hosting obliga a que la carpeta web del dominio esté dentro de `public_html`** (por ejemplo `public_html/padelpromos.es`), deja la web ahí y pon `padelpromos_app` en tu carpeta de inicio (`/home/TU_USUARIO/padelpromos_app`), fuera de `public_html`. La web la busca sola subiendo carpetas, y los logos se guardan en `media/` dentro de la carpeta web. No hace falta tocar nada en `config.php`.

3. **Sube los archivos.** cPanel → *Administrador de archivos*: sube el zip a `/home/TU_USUARIO/`, pulsa *Extraer*. Mueve el contenido de `public_html` del zip a tu `public_html` y deja `padelpromos_app` al lado.
4. **Configura.** Dentro de `padelpromos_app`, copia `config.sample.php` como `config.php` y rellénalo con el editor de cPanel:
   - `db`: nombre de base, usuario y contraseña del paso 2 (en cPanel llevan delante tu usuario: `usuario_padelpromos`).
   - `app_key`: 40+ caracteres al azar. **No la cambies después.**
   - `setup_token`: otra cadena al azar, solo para el instalador.
   - `anthropic_api_key`: la clave de la API de Claude (console.anthropic.com → API keys). Sin ella todo funciona menos el pack de torneos y la lectura de carteles.
   Este archivo no se pega nunca en un chat ni se sube a GitHub.
5. **Instala.** Abre `https://TU_DOMINIO/install.php`, pon el `setup_token`, tu email y una contraseña. Crea las tablas y tu usuario de administrador. **Después borra `install.php`.**
6. **Tarea programada.** cPanel → *Trabajos de cron* → cada 10 minutos (`*/10 * * * *`):
   ```
   php /home/TU_USUARIO/padelpromos_app/cron/sync.php >/dev/null 2>&1
   ```
   Lee Playtomic de todos los clubs y pausa las pruebas caducadas. Aunque falle el cron, cada panel lee Playtomic al abrirse si han pasado más de 10 minutos.
7. **HTTPS.** cPanel → *SSL/TLS Status* → activa AutoSSL para el dominio.
8. **Prueba.** Entra en `/admin/`, crea un club, crea su acceso (te da una contraseña para enviarle), y entra con ella en `/app/`.
9. **Cambia el dominio.** Cuando todo funcione en cPanel, cambia los DNS de `padelpromos.es` (registros A y `www`) para que apunten a la IP del hosting en vez de a Vercel. Cuando ya cargue la nueva, quita el dominio del proyecto de Vercel y, si quieres, borra el proyecto.

## Playtomic

- Cada club crea sus credenciales en **Playtomic Manager → Settings → Developer tools** y las pega en *Mi club* (o las pones tú desde el admin). Necesitas: Tenant ID, Client ID y secreto.
- Es la API oficial para clubs, solo lectura (`POST /api/v1/oauth/token` y `GET /api/v1/bookings`, en `thirdparty.playtomic.io`). Es el mismo sistema que usa Falta Uno.
- El secreto se guarda cifrado con `app_key` y nunca vuelve al navegador.
- Las pistas aparecen solas al leer las reservas (por su `resource_id`). Una pista sin ninguna reserva en los próximos 8 días no aparece hasta que tenga una: se puede añadir a mano con su ID.
- Huecos libres = horario del club − reservas de Playtomic, con la duración de partido del club (60, 90 o 120 min).
- Si el plan de Playtomic del club no incluye la API, la conexión da error y el club sigue pudiendo crear stories marcando los huecos a mano.

## Direcciones antiguas

`.htaccess` redirige a la portada `generador.html`, `pistas-libres.html`, `precios.html`, `agenda.html`, `resultados.html` y `/landings`. Los datos de la web antigua (agenda, resultados, accesos de clubs) no se migran: si algún club ya tenía acceso, créale uno nuevo desde el admin.

## Seguridad incluida

- Contraseñas con `password_hash`, sesión con cookie `HttpOnly` + `SameSite`, protección CSRF en todas las acciones.
- Límite de 8 intentos de acceso cada 15 minutos por IP y por email; formulario de demo con campo trampa y límite.
- Consultas preparadas (PDO), logos validados por contenido real (PNG/JPG/WEBP, 2 MB) en una carpeta donde PHP no se ejecuta.
- `padelpromos_app` (configuración, claves, código) queda fuera de la web.

## Cambiar precios o límites

En `config.php`, bloque `plans`: precio (para el resumen del admin) y packs de torneo al mes (`null` = ilimitados). Los precios de la web pública están en `public_html/index.html`, sección «Precios».

## Actualización 13-dic-2026: Enlaces (multienlace) y Socios (fidelización)

Sube estos archivos a las mismas carpetas, sustituyendo los que ya hay. **No hace falta tocar `config.php` ni volver a pasar `install.php`**: las tablas nuevas se crean solas la primera vez que se usan.

- `padelpromos_app/bootstrap.php`, `padelpromos_app/lib/Links.php`, `padelpromos_app/lib/Loyalty.php`
- Web: `.htaccess` (añade la dirección `/t/CODIGO`), `api/index.php`, `app/index.html`, `app/app.js`, `app/app-plus.js`, `c/index.html`, `t/index.html` (carpeta nueva),
  `assets/css/panel.css`, `assets/js/panel-core.js`, `assets/js/link-icons.js`, `assets/js/jsqr.js`

En el servidor actual la web está en `/home2/oloyyrvl/public_html/padelpromos.es/` y `api/index.php` lleva un arreglo a mano (`dirname(__DIR__, 3)`): el `api/index.php` nuevo ya busca `padelpromos_app` solo subiendo carpetas, así que vale tal cual.

- **Enlaces** (`/app/#enlaces`): la página `/c/club` pasa a ser un multienlace tipo Linktree. Los enlaces que el club tenía en «Mi club» se copian solos la primera vez. Cuenta visitas y clics, y descarga un cartel con QR.
- **Socios** (`/app/#socios`): el club da de alta a sus clientes; cada uno recibe una tarjeta `/t/CODIGO` con su QR (por WhatsApp o en PNG para imprimir). En recepción se escanea con «Escanear tarjeta» o con la cámara del móvil con la sesión del panel abierta, y se suman sellos/puntos o se canjean premios.

## Actualización 13-dic-2026 (2): Apple Wallet

Archivos: `padelpromos_app/bootstrap.php`, `padelpromos_app/lib/Wallet.php` (nuevo), `padelpromos_app/lib/Loyalty.php`, y en la web `.htaccess`, `api/index.php`, `admin/index.html`, `admin/admin.js`, `app/index.html`, `t/index.html`.

Se configura en `/admin/` → **Apple Wallet** (3 pasos, sin terminal ni Mac). Hace falta una cuenta de Apple Developer (99 €/año). La clave privada se crea en el servidor, en `padelpromos_app/wallet/` (fuera de la web, no se sube a GitHub). El certificado de Apple caduca cada año: un mes antes hay que repetir los pasos.
Mientras no esté configurado no cambia nada para los clubs.
