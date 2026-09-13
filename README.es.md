# Gallery Vault

> Plugin de WordPress — Galerías privadas de imágenes y video con links enmascarados, subida en paralelo por chunks y administración completa.

**Autor:** Rexdevai  
**Versión:** 2.7.1  
**Requiere:** WordPress 6.0+ · PHP 7.4+  
**Licencia:** GPL v2 o posterior

---

## ¿Qué hace?

Gallery Vault permite crear galerías privadas de medios que se comparten mediante URLs cortas y enmascaradas — sin necesidad de login de WordPress para los visitantes. El creador recibe un token secreto de edición para gestionar o eliminar archivos después. Cada galería vive detrás de un token aleatorio como `/g/aX7kPm2q`, manteniendo la ruta real de almacenamiento completamente oculta.

---

## Características principales

**Galerías**
- Crear galerías privadas ilimitadas desde el admin de WordPress
- Cada galería obtiene una URL enmascarada única (`/g/{token}`) — sin rutas de archivo expuestas
- Token secreto de edición para gestión post-subida (eliminar/agregar archivos sin cuenta)
- Slugs auto-generados con soporte de transliteración de acentos

**Subidas**
- Sistema de subida en chunks en paralelo para archivos grandes (evita los límites de `upload_max_filesize` de PHP)
- Soporte de reanudación — las subidas interrumpidas continúan desde el último chunk exitoso
- Limpieza automática de chunks huérfanos de sesiones fallidas
- Límites de tamaño configurables para imágenes y videos (desde el admin)
- Tipos soportados: JPEG, PNG, GIF, WebP · MP4, WebM, OGG, QuickTime

**Descargas**
- Descarga individual de archivo con nombre original preservado
- Descarga ZIP masiva de la galería completa
- Descargas servidas via PHP (los archivos nunca son accesibles directamente por URL)

**Modo shortcode**
- `[gallery_vault]` embebe una interfaz completa de subida + gestión en cualquier página
- Subida pública con límite de velocidad por IP (20 galerías/hora por IP)
- Token de edición guardado en el navegador para gestionar tu propia galería después
- No se requiere login para visitantes

**Panel de administración**
- Lista de galerías con conteos de imágenes y links de compartir
- Vista detallada de galería con eliminación individual y masiva
- Página de configuración para límites de tamaño de imagen/video

---

## Instalación

1. Sube la carpeta `gallery-vault/` a `/wp-content/plugins/`.
2. Activa desde **WordPress → Plugins**.
3. Ve a **Gallery Vault → Nueva Galería** para crear tu primera galería.

**Shortcode opcional:**  
Agrega `[gallery_vault]` a cualquier página para un formulario de subida público.

---

## Shortcode

```
[gallery_vault]
[gallery_vault title="Mi Galería" max_files="50" max_size_mb="10"]
```

| Atributo | Default | Descripción |
|----------|---------|-------------|
| `title` | (vacío) | Título pre-llenado de galería |
| `max_files` | `50` | Máximo de archivos por galería |
| `max_size_mb` | `10` | Tamaño máximo de archivo en MB (solo visual — aplica límite del servidor) |

---

## Estructura de URLs

| URL | Descripción |
|-----|-------------|
| `/g/{token}` | Vista pública de galería |
| `/g/{token}/download/{image_id}` | Descarga forzada de un archivo |
| `/g/{token}/download-all` | Descarga ZIP masiva de todos los archivos |

---

## Seguridad

- Las carpetas de galería tienen el listado de directorio deshabilitado (`.htaccess: Options -Indexes`)
- Las carpetas temporales de chunks están protegidas (`Deny from all`)
- Las descargas se sirven via PHP — las rutas de almacenamiento nunca se exponen al navegador
- Las operaciones de edición requieren un token secreto de 32 caracteres
- Los tipos MIME de subida se validan en el servidor contra una lista blanca estricta
- Los nombres de archivo de descarga se sanitizan para prevenir inyección de headers
- Las acciones de admin requieren capacidad `manage_options` y verificación de nonce
- Las acciones públicas usan nonce + límite de velocidad por IP

---

## Estructura de archivos

```
gallery-vault/
├── gallery-vault.php                 Archivo principal (constantes, loader, hooks)
├── includes/
│   ├── class-gv-database.php         Tablas personalizadas, CRUD, generación de slug/token
│   ├── class-gv-chunked-upload.php   Guardar/ensamblar/reanudar/limpiar chunks
│   ├── class-gv-uploader.php         Handlers AJAX de subida para admin
│   ├── class-gv-admin.php            Menú admin, páginas, assets, handlers de eliminación
│   ├── class-gv-frontend.php         Vista pública de galería via rewrite /g/{token}
│   ├── class-gv-download.php         Handler de descarga individual y ZIP
│   ├── class-gv-settings.php         Wrapper de configuración (límites de tamaño)
│   └── class-gv-shortcode.php        Shortcode [gallery_vault] + AJAX público
├── templates/
│   ├── admin-gallery-list.php        Admin: lista de galerías con paginación
│   ├── admin-gallery-detail.php      Admin: galería individual con grid de imágenes
│   ├── admin-new-gallery.php         Admin: creación de nueva galería + UI de subida
│   ├── admin-settings.php            Admin: formulario de límites de tamaño
│   ├── frontend-gallery.php          Plantilla de vista pública de galería
│   └── shortcode.php                 UI embebida del shortcode
└── assets/
    ├── css/admin.css                 Estilos del admin
    ├── css/frontend.css              Estilos de galería pública
    ├── css/shortcode.css             Estilos del shortcode embebido
    ├── js/admin.js                   JS de subida admin (chunks, paralelo, reanudación)
    ├── js/frontend.js                Lightbox y UI de descarga pública
    └── js/shortcode.js               JS de subida y gestión de galería para shortcode
```

---

## Compatibilidad

- WordPress 6.0+
- PHP 7.4+ con extensión `ZipArchive` (para descargas ZIP masivas)
- No requiere Gutenberg ni page builders
- Compatible con Cloudflare y proxies inversos (detección de IP maneja `HTTP_CF_CONNECTING_IP`)

---

## Créditos

Desarrollado por **Rexdevai** usando buenas prácticas de WordPress y flujos de desarrollo asistidos por IA. Todas las decisiones de producto, arquitectura y diseño de funcionalidades fueron definidas por el autor.

---

*[EN] English version available at [README.md](./README.md)*
