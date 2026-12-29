# Bip Simple (PHP 8.4 / ea-php84) — Guía de instalación

Paquete listo para subir a un servidor Apache con **PHP 8.4** (`ea-php84` en cPanel / EasyApache 4).

## 1. Subir los archivos

Sube todo el contenido de esta carpeta a tu directorio público (`public_html/` o una subcarpeta como `public_html/bip/`):

- `index.php`
- `.htaccess`
- `src/`
- `web/`
- `data/` (incluyendo `data/.htaccess`)

> Asegúrate de habilitar la vista de **archivos ocultos** (dotfiles) en tu cliente FTP o en el Administrador de Archivos de cPanel para verificar que `.htaccess` y `data/.htaccess` se hayan subido.

## 2. Configurar PHP 8.4 (`ea-php84`)

1. En **cPanel → MultiPHP Manager**, selecciona **PHP 8.4 (`ea-php84`)** para el dominio o subdominio.
2. Si tu servidor no agrega automáticamente el handler en `.htaccess`, añade al final de `.htaccess`:
   ```apache
   <IfModule mime_module>
     AddHandler application/x-httpd-ea-php84 .php .php8 .phtml
   </IfModule>
   ```

## 3. Configurar credenciales e IP permitida

Tienes dos opciones (elige una):

### Opción A: `config.php` (recomendada en cPanel)
Renombra o copia `config.example.php` como `config.php` y edita los valores:

```php
<?php
declare(strict_types=1);

return [
    'SENDER_USER' => 'tu-usuario',
    'SENDER_PASS' => 'tu-contrasena-segura',
    'ALLOWED_IP' => '203.0.113.10', // IP pública de tu oficina (o '*' solo para probar)
    'TRUST_PROXY' => false,         // true solo si usas Cloudflare u otro proxy inverso delante
    'MESSAGE_FILE' => './data/message.json',
];
```

### Opción B: `.env`
Renombra o copia `.env.example` como `.env` y edita los mismos parámetros.

> **Seguridad:** `.htaccess` bloquea el acceso HTTP directo a `config.php`, `.env`, `data/`, `src/`, `web/` y `README.md`. Si prefieres mayor aislamiento, puedes apuntar `MESSAGE_FILE` a una ruta fuera de `public_html` (por ejemplo `/home/tu_usuario/bip-data/message.json`).

## 4. Permisos

- Carpeta `data/`: permisos `0755` (con permiso de escritura para el usuario PHP/cPanel).

## 5. Activar HTTPS

Activa SSL/HTTPS en cPanel (AutoSSL / Let's Encrypt) para que las credenciales de Basic Auth viajen cifradas.

## 6. Configurar el cliente receptor (Windows)

En el archivo `config.json` del cliente nativo (`bip-client-native.exe`), apunta `server_url` a tu servidor:

```json
{
  "server_url": "https://tu-dominio.com/api/message",
  "interval_seconds": 5,
  "state_file": "last_seen.txt"
}
```

*(Si lo instalaste en una subcarpeta `/bip/`, usa `https://tu-dominio.com/bip/api/message`.)*

## 7. Verificación rápida

1. `GET https://tu-dominio.com/healthz` → debe responder `200` con `{"status":"ok"}`.
2. `GET https://tu-dominio.com/` → debe cargar el panel **Bip — Emisor** y permitirte iniciar sesión con tus credenciales.
3. `GET https://tu-dominio.com/data/.htaccess` o `/src/Config.php` → debe devolver **403 Forbidden** (confirma que `.htaccess` está activo).
4. Desde la IP configurada en `ALLOWED_IP`, `GET https://tu-dominio.com/api/message` → devuelve `404 {"error":"no message yet"}` antes del primer aviso y `200` con el JSON una vez publicada una alerta.
