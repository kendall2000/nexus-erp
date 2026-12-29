---
name: preferencias-trabajo-nexus
description: "Cómo le gusta trabajar al usuario en Nexus ERP (commits, archivos en curso, verificación visual, idioma)"
metadata:
  node_type: memory
  type: feedback
  originSessionId: e06a4eae-07ce-4c20-a281-e8cdc66a5f5d
  modified: 2026-11-03T22:31:52.892Z
---

- Responder y escribir todo en español (código, commits, mensajes).
- Commit y push solo cuando el usuario lo pide; un commit por tema y mostrar antes qué entra.
- El usuario tiene cambios propios sin commit (`OportunidadController.php`, `asistencia/index`, `oportunidades/index` y la línea de sortablejs en `partials/scripts.blade.php`): nunca incluirlos en mis commits; si un archivo mezcla ambos, subir solo mi parte (`git hash-object -w` + `git update-index --cacheinfo`).
- Formatear con `vendor/bin/pint <archivos míos>`, nunca `pint --dirty`: toca también los archivos en curso del usuario (pasó con OportunidadController el 2026-11-04).
- Valora que se compruebe en el navegador (Chrome headless con capturas) además de las pruebas: reclamó cuando los selects con buscador rompieron el diseño de los filtros de los listados. Y prefiere el componente nuevo arreglado antes que volver al viejo.
- La BD del `.env` ya es local (MariaDB de lerd, `nexus_erp`), no producción. PHP corre en un contenedor de lerd: no ve `/tmp` ni variables del shell; usar `storage/app/` para archivos temporales y `config()` en tinker para conexiones de prueba.
- Puede abrir `public/Plantilla/public` solo para consultar HTML de componentes (autorizado para los selects); nunca archivos de configuración o credenciales.

**Why:** lo pidió o corrigió durante la sesión del 2026-11-03.
**How to apply:** en cada cambio de Nexus ERP. Ver [[plan-seguridad-y-auditoria]].
