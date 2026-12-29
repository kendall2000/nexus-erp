---
name: plan-seguridad-y-auditoria
description: "Estado al 2026-11-03 del plan de corrección tras la auditoría de seguridad y de flujos de dinero de Nexus ERP; qué está hecho, qué falta y en qué orden"
metadata:
  node_type: memory
  type: project
  originSessionId: e06a4eae-07ce-4c20-a281-e8cdc66a5f5d
  modified: 2026-11-03T22:31:46.152Z
---

Auditoría hecha el 2026-11-03 (dos revisiones: flujos/dinero y permisos/seguridad). El usuario aprobó corregir por pasos.

**Paso 1 — HECHO, commit 82fd897 y push a dev (2026-11-04):**
- Rol con acento = admin: `Rol::normalizarNombre` (sin acentos, espacios ni invisibles) usado por `esNombreDeAccesoTotal` y por `Usuario::esAdministrador` (ahora compara en PHP, no con LOWER en SQL).
- XSS: `window.NexusHtml.escapar` en `public/assets/js/app-vue.js` (toasts, panel de bitácora, botón de confirmación).
- Rol superior: `RolController::tienePermisosAjenos` impide desactivarlo o quitarle 2FA; `MatrizPermisos::idsParaGestion` cuenta roles desactivados en `puedeGestionar`.
- `bitacora.rapido` con `permiso:bitacora.ver`; botón «Bitácora» oculto sin permiso en 4 vistas show.
- Pruebas: `tests/Feature/SeguridadEscaladaTest.php` (4 pruebas; fallan con el código viejo). Suite: 250 pasan.
- Mensaje de commit propuesto: `fix(seguridad): escalada por nombres de rol, XSS en avisos y bitácora, roles superiores y bitácora rápida`.
- Sugerido y no hecho: agregar `?v=` a los JS en `partials/scripts.blade.php` (ahí hay una línea WIP del usuario, sortablejs).

**Paso 2 — HECHO, commits 9e98306, 120be61, 10d0519 y 1ccf0df, push a dev el 2026-11-04 (falta desplegar con migración):**
- Auth: `Seguridad::normalizarLogin` (quita invisibles), `llaveIntentos` por id de usuario + IP, bloqueo de cuenta en todas las IPs (`fallidoDeCuenta`, doble de intentos, `bloqueado_hasta`; se ve y se quita en Seguridad y accesos con IP «Todas»), `LimitarRecuperacion` (10/IP y 3/correo por 15 min), RESET_THROTTLED responde igual que éxito, `TRUSTED_PROXIES` (defecto redes privadas), contraseña actual al cambiar la propia contraseña/usuario/correo, «recordar» 30 días (`auth.guards.web.remember`).
- Presupuesto: tabla `ejecucion_presupuesto` (migración 2026_11_04_000001, ya aplicada en la BD local y en el schema dump); revertir resta lo anotado; documentos viejos sin registro se revierten como antes. `presupuesto:resync` reescrito (anota los viejos en presupuestos APROBADO/CERRADO y recalcula desde el registro). Dry-run en local: 5 documentos, presupuesto #1 2,839.29 → 2,829.29 (no aplicado: decide el usuario).
- Bloqueos: update/destroy de OC, update/enviar de factura con lockForUpdate; `StockBodega::bloqueado` en el hook del kardex; recepciones ordenadas por producto.
- Dashboard: montos/gráficas/tarjetas solo con el permiso del módulo (`$ver`).
- Tests: `SeguridadAccesoCuentaTest` (11), más en OrdenesCompraTest y FacturasTest.
- Commits propuestos (después del de paso 1): seguridad de acceso / presupuesto por documento / bloqueos de concurrencia / dashboard. Al desplegar: migrar y confirmar que la IP del proxy está en TRUSTED_PROXIES.
- Pint `--dirty` reformateó `OportunidadController.php` del usuario (import de JsonResponse): avisado; no correr Pint con `--dirty`, solo sobre archivos propios.
- Faltan de los bajos: documentos de empleados en bucket público y CSP (necesitan decisión del usuario).

**Paso 3 — PENDIENTE (aprobado por el usuario: «ambas cosas»):** cambiar de empresa + reportes consolidados. Cada organización tiene su propio link y BD; dentro puede haber varias empresas (hoy 4: Can Am, Adinser, ADESA, Grupo Rolsa). Diseño propuesto: empresa activa en sesión aplicada por middleware al usuario sin guardarla; acceso según roles por empresa (`rol.id_empresa`); `codigosPermiso` debe filtrar roles por empresa activa (hoy suma todos); selector en la barra superior. Falta preguntar qué reportes consolidados (ventas, compras, cobros, presupuesto). Hacer junto con: `ConfiguracionSistema` es global y el admin de cualquier empresa la cambia para todas.

**Why:** el usuario pidió guardar la conversación para continuar después.
**How to apply:** al retomar, preguntar si ya desplegó (migración + TRUSTED_PROXIES) y si aplica `presupuesto:resync`; luego el paso 3. Ver [[preferencias-trabajo-nexus]].
