=== Gallery Vault ===
Version: 2.7.1

== Description ==
Plugin de galerías privadas con link enmascarado para compartir.
Soporta imágenes y videos. Upload chunked paralelo (3 slots).
Control de permisos con edit_token para galerías públicas.

== Tabla de galerías (wp_gv_galleries) ==
- share_token (8 chars) — URL pública de solo lectura
- edit_token  (32 chars) — token secreto guardado en localStorage del creador

== Shortcode ==
[gallery_vault]

== AJAX público (frontend) ==
Todos requieren nonce gv_pub_nonce.
Operaciones destructivas requieren edit_token:
- gv_pub_create_gallery     — crea galería, devuelve share_token + edit_token
- gv_pub_upload_chunk       — sube chunk; si edit_token presente, valida propiedad
- gv_pub_check_upload       — consulta chunks recibidos (resume)
- gv_pub_cancel_upload      — borra chunks del servidor
- gv_pub_bulk_delete_images — elimina items; requiere edit_token válido
- gv_pub_gallery_data       — lectura pública, no requiere edit_token

== AJAX admin (backend) ==
Todos requieren nonce gv_nonce + manage_options:
- gv_create_gallery
- gv_upload_chunk / gv_upload_image
- gv_check_upload / gv_cancel_upload
- gv_delete_gallery / gv_delete_image / gv_bulk_delete_images

== Directorios ==
- wp-content/uploads/gallery/{slug}/   — archivos finales
- wp-content/uploads/gv-chunks/{id}/   — chunks temporales (auto-limpieza 1h)

== Changelog ==
2.6.0 — edit_token para seguridad de edición en frontend
2.5.0 — Edición de galerías: checkboxes, bulk delete, add-more files
2.4.0 — CHUNK_SIZE aumentado a 5MB (fix límite LiteSpeed ~100 req/sesión)
2.3.0 — Parallel uploads (3 slots) + botón cancel en admin
2.2.0 — Parallel uploads (3 slots) + botón cancel en frontend
2.1.0 — Chunks en uploads/gv-chunks/ en vez de /tmp (fix cuota 100MB)
2.0.0 — Logging debug, fix xhr.onload distingue error red vs error servidor
1.9.0 — Resume desde chunk correcto tras reconexión (check_upload)
1.8.0 — Retry automático 5min + botón Reintentar manual + badge velocidad
1.7.0 — Backoff exponencial + visibilitychange keep-alive
1.6.0 — Chunked upload (1MB chunks → 5MB)
1.5.0 — Progreso % por archivo + no crear galería si todo falla
1.4.0 — Menú Settings: límites MB configurables por tipo
1.3.0 — Soporte video en shortcode (lightbox video)
1.2.0 — Shortcode frontend público [gallery_vault]
1.0.0 — Release inicial
