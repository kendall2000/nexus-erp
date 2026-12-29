# Respaldo de Claude Code para Nexus ERP

Respaldo hecho el 2026-12-29, antes de formatear la computadora de desarrollo. Aquí están las conversaciones con Claude Code sobre este proyecto, su memoria y la configuración (MCP, skills, agentes, hooks y ajustes).

> Antes de subirlas se ocultaron la IP del servidor de producción (`<IP-SERVIDOR>`) y un hash de contraseña (`<HASH-OCULTO>`). No hay contraseñas reales.

## Contenido

| Carpeta | Qué tiene |
|---|---|
| `conversaciones/` | Cada sesión en dos formatos: `.md` (para leer: mensajes y herramientas usadas, sin las salidas) y `.jsonl` (el registro completo de Claude Code, para retomar la sesión). |
| `memoria/` | La memoria persistente del proyecto (`MEMORY.md` es el índice). `anterior-57D9-29451/` es una versión vieja que difiere de la actual. |
| `config/settings.json` | `~/.claude/settings.json`: modelo, hooks de codebase-memory-mcp y reglas del modo automático. |
| `config/mcp-servers.json` | Los servidores MCP (sección `mcpServers` de `~/.claude.json`). |
| `config/agents/`, `config/hooks/` | Agentes y hooks de `~/.claude/` (los instaló codebase-memory-mcp). |
| `config/skills/` | Skills instaladas a mano en `~/.claude/skills/`. |
| `config/known_marketplaces.json` | Marketplaces de plugins (`claude-plugins-official`). |

### Conversaciones

| Sesión | Fecha | Tema |
|---|---|---|
| `de130735-…` | 2026-12-01 | Cuando el proyecto estaba en el disco externo (`laragon/nexus-erp`): anonimizar datos (empresas, clientes y empleados inventados), error `usuario_rol` en la BD de la nube, exportar la BD a MySQL. |
| `009dd831-…` | 2026-12-02 | Indexar el proyecto con codebase-memory-mcp. |
| `1cc0bb4a-…` | 2026-12-29 | Commit y push del proyecto. |
| `64d0b032-…` | 2026-12-29 | El respaldo antes de formatear (el `.jsonl` no incluye los últimos mensajes; el `.md` sí). |
| `ca949a51-…` | 2026-12-29 | Revisión final del respaldo (solo `.md`). **Donde nos quedamos.** |

## Lo que no está en git

Copiar a mano a un disco externo antes de formatear:

- **`.env`**: contraseñas de la BD, `APP_KEY` y claves de Contabo.
- **La BD local de lerd (`nexus_erp`)**, si tiene datos que conservar.

## Restaurar en la computadora nueva

1. Instalar Claude Code y clonar el repositorio en la misma ruta (`~/proyectos/nexus-erp`) para que las sesiones se asocien al proyecto.
2. Configuración:
   ```bash
   mkdir -p ~/.claude
   cp docs/claude/config/settings.json ~/.claude/
   cp -r docs/claude/config/agents docs/claude/config/hooks docs/claude/config/skills ~/.claude/
   ```
3. MCP:
   - **codebase-memory-mcp**: instalar el binario en `~/.local/bin/codebase-memory-mcp` (su instalador vuelve a crear hooks y agentes) y registrarlo con `claude mcp add --scope user codebase-memory-mcp ~/.local/bin/codebase-memory-mcp`. Luego reindexar el proyecto.
   - **rider**: el MCP de JetBrains Rider (`http://127.0.0.1:64482/stream`); se activa desde Rider (Settings → Tools → MCP Server). El puerto puede cambiar.
4. Memoria y conversaciones (la carpeta se llama como la ruta del proyecto, con `-` en lugar de `/`):
   ```bash
   P=~/.claude/projects/-home-kmoreno-proyectos-nexus-erp
   mkdir -p $P/memory
   cp docs/claude/memoria/*.md $P/memory/
   cp docs/claude/conversaciones/*.jsonl $P/
   ```
   Después, `claude --resume` dentro del proyecto lista las sesiones para retomarlas.
5. Las skills de la cuenta de claude.ai (docx, pdf, pptx, xlsx, deep-research, skill-creator, etc.) y los conectores (Gmail, Drive, Notion…) se sincronizan solos al iniciar sesión: no hace falta respaldarlos.
