# Licencia de los clientes en renta

Cada instalación de Nexus tiene una **fecha de vencimiento** (el último día pagado). Si el cliente no paga, el sistema pasa por etapas **visibles** hasta quedar en solo lectura, y vuelve a la normalidad **al instante** cuando se registra el pago.

**Nunca se borra ni se cambia ningún dato.** El cliente siempre puede entrar, consultar y exportar su información.

## Etapas

Los días se cuentan desde el día siguiente al vencimiento. Los valores por defecto se cambian por cliente.

| Etapa | Cuándo (por defecto) | Qué pasa |
|---|---|---|
| **Al día** | Hasta 8 días antes del vencimiento | Normal |
| **Por vencer** | Los 7 días antes del vencimiento (`dias_aviso`) | Aviso amarillo solo a los administradores |
| **Gracia** | Días 1 a 7 de mora (`dias_gracia`) | Aviso amarillo a todos; todo funciona |
| **Restringido** | Días 8 a 15 de mora (`dias_restringido`) | Aviso rojo. No se crean registros nuevos. Sí se puede consultar, editar, exportar, **facturar** y **registrar cobros** |
| **Solo lectura** | Desde el día 16 de mora | Aviso rojo. No se guarda nada; solo consultar y exportar |

- **Facturar en Restringido:** se permite por defecto. Así el cliente puede seguir cobrando y tiene con qué pagarte. La presión fuerte llega con Solo lectura. Con `bloquear_facturacion` se bloquea también la facturación de ese cliente. Los cobros nunca se bloquean antes de Solo lectura.
- **Siempre funcionan:** entrar y salir, cambiar la contraseña, la verificación en dos pasos y cambiar de empresa.
- **Modos manuales:**
  - `FORZAR_ACTIVO` ignora el vencimiento (cliente de confianza, negociación).
  - `SUSPENDIDO` pasa a Solo lectura de inmediato.
- **Sin licencia** (no hay fila en la tabla `licencia`) o **sin vencimiento:** no hay restricción alguna. Es el caso de las instalaciones vendidas y de la original.

## Quién la controla

El **panel de Solutions GT** (`lading-page-solutionsgt`, Panel → Ventas → **Licencias Nexus**) guarda el vencimiento de cada cliente y sus pagos. Al crear la instalación ahí, el panel muestra las cuatro líneas del `.env` (con el token, una sola vez). Cada instalación le pregunta su estado:

1. **Cada 6 horas** (`NEXUS_LICENCIA_HORAS`), después de responder una visita. No depende del programador de tareas.
2. **Al instante,** cuando el panel la avisa (por ejemplo, al registrar un pago).

Si el panel no responde, la instalación se queda con lo último que supo y lo vuelve a intentar a los 15 minutos. **Nunca castiga al cliente por una falla del panel.**

### Emergencia o instalación sin panel
```bash
docker compose exec app php artisan nexus:licencia                       # ver el estado
docker compose exec app php artisan nexus:licencia --hasta=2026-12-31    # pagado hasta
docker compose exec app php artisan nexus:licencia --modo=SUSPENDIDO     # solo lectura ya
docker compose exec app php artisan nexus:licencia --modo=FORZAR_ACTIVO  # activo pase lo que pase
docker compose exec app php artisan nexus:licencia --sin-vencimiento     # instalación vendida
docker compose exec app php artisan nexus:licencia --sincronizar         # preguntar al panel ya
```
Más opciones:
- `--dias-aviso`, `--dias-gracia`, `--dias-restringido`;
- `--bloquear-facturacion=si|no`;
- `--contacto="…"` y `--enlace-pago=https://…`, que se muestran en el aviso;
- `--quitar`.

Si la instalación consulta un panel, su próxima respuesta reemplaza lo que se haya puesto con el comando.

## `.env` de la instalación

```
NEXUS_LICENCIA_URL=https://solutionsgt.com
NEXUS_LICENCIA_ID=acme
NEXUS_LICENCIA_TOKEN=<token de esta instalación, lo da el panel>
NEXUS_LICENCIA_CLAVE_PUBLICA=<clave pública Ed25519 del panel, base64>
```

Si falta cualquiera de las cuatro, la instalación no consulta a nadie.

---

## Protocolo con el panel (implementado en `lading-page-solutionsgt`: `App\Services\Licencias`)

### 1. Consulta de la instalación
```
POST {NEXUS_LICENCIA_URL}/api/nexus/licencia
Authorization: Bearer {NEXUS_LICENCIA_TOKEN}
Accept: application/json
Content-Type: application/json

{"instalacion":"acme","url":"https://acme.tudominio.com","version":"latest",
 "usuarios_activos":12,"empresas_activas":2,"etapa":"AL_DIA"}
```

El panel:
- busca la instalación por el token, guardado como hash;
- rechaza la consulta si `instalacion` no coincide con el token;
- anota la última consulta y los datos de monitoreo.

### 2. Respuesta del panel (200)
```json
{"datos": "<base64 del JSON>", "firma": "<base64 de la firma Ed25519 de esos mismos bytes>"}
```
El JSON que va dentro de `datos`:
```json
{
  "instalacion": "acme",
  "emitido_en": "2026-12-01T10:00:00-06:00",
  "vence_el": "2026-12-31",
  "modo": "NORMAL",
  "dias_aviso": 7, "dias_gracia": 7, "dias_restringido": 8,
  "bloquear_facturacion": false,
  "contacto": "Pagos: 5555-5555 · pagos@solutionsgt.com",
  "enlace_pago": "https://solutionsgt.com/pagar/acme"
}
```

| Campo | Regla |
|---|---|
| `vence_el` | `AAAA-MM-DD`, o `null` (sin vencimiento) |
| `modo` | `NORMAL`, `FORZAR_ACTIVO` o `SUSPENDIDO` |
| `dias_*` | De 0 a 365 |
| `enlace_pago` | Solo se muestra si empieza con `https://` |

La instalación rechaza la respuesta, y se queda con la anterior, si:
- la firma no es del panel;
- `instalacion` no es la suya;
- `emitido_en` es más vieja que la última respuesta aplicada (no se puede reenviar una respuesta antigua);
- `emitido_en` está más de 10 minutos en el futuro.

Firma, del lado del panel, en PHP:
```php
$crudo = json_encode($datos);
$firma = sodium_crypto_sign_detached($crudo, $clavePrivada);
return ['datos' => base64_encode($crudo), 'firma' => base64_encode($firma)];
```

Par de claves, generado una sola vez en el panel:
```php
$par = sodium_crypto_sign_keypair();
base64_encode(sodium_crypto_sign_secretkey($par)); // privada: solo en el .env del panel
base64_encode(sodium_crypto_sign_publickey($par)); // pública: en el .env de cada Nexus
```

### 3. Aviso del panel: «consulta ya»
```
POST https://acme.tudominio.com/licencia/sincronizar
```
- No lleva datos ni requiere sesión.
- Está limitado a 10 por minuto.
- La instalación vuelve a consultar (paso 1) y responde `{"ok": true}` si aplicó una respuesta válida.
- Un aviso falso no cambia nada: solo hace que la instalación pregunte al panel.

### Al registrar un pago
El panel corre `vence_el` un período **a partir del vencimiento anterior**, no del día del pago. Así quien paga tarde no gana días. Después avisa a la instalación (paso 3).
